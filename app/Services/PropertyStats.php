<?php

namespace App\Services;

use App\Models\AccessPoint;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Headline numbers for a host's properties, from real data.
 */
class PropertyStats
{
    public const OCCUPANCY_DAYS = 30;

    /**
     * @return array{occupancy: ?int, aps_online: int, aps_total: int}
     */
    public function forHost(User $user): array
    {
        $propertyIds = $user->properties()->pluck('id');
        $aps = AccessPoint::whereIn('property_id', $propertyIds);

        return [
            'occupancy' => $this->occupancy($propertyIds->all()),
            'aps_online' => (clone $aps)->where('status', 'online')->count(),
            'aps_total' => $aps->count(),
        ];
    }

    /**
     * Booked nights over the last 30 days as a % of available nights, from
     * PMS bookings. Null when there's no booking data to go on.
     *
     * @param  list<int>  $propertyIds
     */
    public function occupancy(array $propertyIds): ?int
    {
        if (! $propertyIds) {
            return null;
        }

        $from = now()->subDays(self::OCCUPANCY_DAYS)->startOfDay();
        $to = now()->startOfDay();

        $bookings = $this->bookings($propertyIds, $from, $to);

        if ($bookings->isEmpty()) {
            return null;
        }

        $nights = $bookings->sum(function (Guest $b) use ($from, $to) {
            $start = Carbon::parse($b->check_in)->max($from);
            $end = Carbon::parse($b->check_out)->min($to);

            return max(0, (int) $start->diffInDays($end));
        });

        $available = count($propertyIds) * self::OCCUPANCY_DAYS;

        return (int) min(100, round($nights / $available * 100));
    }

    /**
     * The same nights one by one: the % of properties booked on each of the
     * last 30 nights, oldest first. Empty when there's no booking data.
     *
     * @param  list<int>  $propertyIds
     * @return list<array{name: string, occupancy: int}>
     */
    public function occupancyByDay(array $propertyIds): array
    {
        $from = now()->subDays(self::OCCUPANCY_DAYS)->startOfDay();
        $bookings = $propertyIds ? $this->bookings($propertyIds, $from, now()->startOfDay()) : collect();

        if ($bookings->isEmpty()) {
            return [];
        }

        return collect(range(0, self::OCCUPANCY_DAYS - 1))->map(function (int $day) use ($from, $bookings, $propertyIds) {
            $night = $from->copy()->addDays($day);
            $booked = $bookings
                ->filter(fn (Guest $b) => Carbon::parse($b->check_in)->startOfDay() <= $night && Carbon::parse($b->check_out)->startOfDay() > $night)
                ->unique('property_id')->count();

            return ['name' => $night->format('j M'), 'occupancy' => (int) round($booked / count($propertyIds) * 100)];
        })->all();
    }

    /** Stays that touch these nights. */
    private function bookings(array $propertyIds, Carbon $from, Carbon $to): Collection
    {
        return Guest::whereIn('property_id', $propertyIds)
            ->whereNotNull('check_in')->whereNotNull('check_out')
            ->whereDate('check_in', '<', $to)->whereDate('check_out', '>', $from)
            ->get(['property_id', 'check_in', 'check_out']);
    }
}
