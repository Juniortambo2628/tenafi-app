<?php

namespace App\Http\Controllers;

use App\Models\AccessPoint;
use App\Models\Campaign;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Property;
use App\Models\User;
use App\Services\BusinessInsights;
use App\Services\PropertyStats;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class HostDashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $propertyIds = $user->propertyIds();

        $properties = $user->sites()->withCount(['guests', 'accessPoints'])->get();

        // Nights booked in the last 30 days, as on the Properties page; null without bookings.
        $occupancy = app(PropertyStats::class);

        $properties = $properties->map(function ($property) use ($occupancy) {
            $onlineAps = $property->accessPoints()->where('status', 'online')->count();
            $totalAps = $property->accessPoints_count;
            $property->network_status = $totalAps > 0 && $onlineAps === $totalAps ? 'Online' : ($onlineAps > 0 ? 'Partial' : 'Offline');
            $property->occupancy_rate = $occupancy->occupancy([$property->id]);

            return $property;
        });

        $totalGuests = Guest::forHost($user)->count();
        $onlineAPs = AccessPoint::forHost($user)->where('status', 'online')->count();
        $avgOccupancy = $occupancy->occupancy($properties->pluck('id')->all());

        $totalOrders = Order::forHost($user)->count();
        $totalRevenue = Order::forHost($user)->earned()->sum('total');
        $activeCampaigns = Campaign::where('user_id', $user->id)->where('status', 'Active')->count();

        // Guest trend (compare this week vs last week)
        $thisWeekGuests = Guest::forHost($user)
            ->where('created_at', '>=', Carbon::now()->startOfWeek())
            ->count();
        $lastWeekGuests = Guest::forHost($user)
            ->where('created_at', '>=', Carbon::now()->subWeek()->startOfWeek())
            ->where('created_at', '<', Carbon::now()->startOfWeek())
            ->count();
        $guestTrend = $lastWeekGuests > 0
            ? round((($thisWeekGuests - $lastWeekGuests) / $lastWeekGuests) * 100)
            : ($thisWeekGuests > 0 ? 100 : 0);

        return Inertia::render('Host/Dashboard', [
            'properties' => $properties,
            'stats' => [
                'totalGuests' => $totalGuests,
                'onlineAPs' => $onlineAPs,
                'userName' => $user->first_name ?: $user->username,
                'avgOccupancy' => $avgOccupancy === null ? null : $avgOccupancy.'%',
                'totalProperties' => $properties->count(),
                'totalOrders' => $totalOrders,
                'totalRevenue' => (float) $totalRevenue,
                'activeCampaigns' => $activeCampaigns,
                'guestTrend' => $guestTrend,
            ],
            'analytics' => $this->getAnalytics($user, $propertyIds, $properties),
            // Businesses and events get their own home: visits, repeat customers, reviews, sites side by side.
            'business' => $user->accountDefinition()['type'] === User::ACCOUNT_HOST ? null : app(BusinessInsights::class)->for($user),
        ]);
    }

    private function getAnalytics($user, array $propertyIds, Collection $properties): array
    {
        // Guest growth over last 30 days
        $guestGrowth = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $guestGrowth[] = [
                'name' => $date->format('j M'),
                'guests' => Guest::forHost($user)
                    ->whereDate('created_at', $date)
                    ->count(),
            ];
        }

        // Guest growth by month (last 6 months)
        $guestMonthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = Carbon::now()->subMonths($i);
            $guestMonthly[] = [
                'name' => $date->format('M'),
                'guests' => Guest::forHost($user)
                    ->whereMonth('created_at', $date->month)
                    ->whereYear('created_at', $date->year)
                    ->count(),
            ];
        }

        // Guests per property
        $guestsPerProperty = $propertyIds
            ? Property::whereIn('id', $propertyIds)
                ->withCount('guests')
                ->get()
                ->map(fn ($p) => ['name' => $p->name, 'guests' => $p->guests_count])
                ->toArray()
            : [];

        // Occupancy by property, for those with bookings to go on
        $occupancyData = $properties->whereNotNull('occupancy_rate')
            ->map(fn ($p) => ['name' => $p->name, 'occupancy' => $p->occupancy_rate])
            ->values()->all();

        // Share of nights booked, over the same 30 days as the figure; empty without bookings
        $occupancyDaily = app(PropertyStats::class)->occupancyByDay($properties->pluck('id')->all());

        // Order revenue over last 30 days
        $orderRevenue = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $orderRevenue[] = [
                'name' => $date->format('j M'),
                'revenue' => (float) Order::forHost($user)
                    ->whereDate('created_at', $date)
                    ->earned()
                    ->sum('total'),
                'orders' => Order::forHost($user)->whereDate('created_at', $date)->count(),
            ];
        }

        // Guest source breakdown
        $guestSources = Guest::forHost($user)
            ->whereNotNull('source')
            ->where('source', '!=', '')
            ->select('source', DB::raw('count(*) as count'))
            ->groupBy('source')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($g) => ['name' => $g->source, 'value' => $g->count])
            ->toArray();

        // Campaign performance
        $campaignStats = Campaign::where('user_id', $user->id)
            ->select(
                'type',
                DB::raw('count(*) as count'),
                DB::raw('sum(total_sent) as total_sent'),
                DB::raw('sum(total_opened) as total_opened'),
            )
            ->groupBy('type')
            ->get()
            ->map(fn ($c) => [
                'type' => $c->type,
                'count' => $c->count,
                'sent' => $c->total_sent ?? 0,
                'opened' => $c->total_opened ?? 0,
            ])
            ->toArray();

        return [
            'guestGrowth' => $guestGrowth,
            'guestMonthly' => $guestMonthly,
            'guestsPerProperty' => $guestsPerProperty,
            'occupancyData' => $occupancyData,
            'occupancyDaily' => $occupancyDaily,
            'orderRevenue' => $orderRevenue,
            'guestSources' => $guestSources,
            'campaignStats' => $campaignStats,
        ];
    }
}
