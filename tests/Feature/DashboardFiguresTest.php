<?php

use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use App\Services\PropertyStats;
use Inertia\Testing\AssertableInertia as Assert;

// The charts on the figures' cards (resources/js/lib/figures.js) read these rows.
it('gives the host dashboard a row for each of the last 30 days, oldest first', function () {
    $this->travelTo('2026-12-30 12:00:00');
    $host = User::factory()->create(['role' => 'host']);

    $this->actingAs($host)->get(route('host.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('analytics.guestGrowth', 30)
        ->has('analytics.orderRevenue', 30)
        ->where('analytics.guestGrowth.0.name', '1 Dec')
        ->where('analytics.guestGrowth.29.name', '30 Dec'));
});

it('gives the admin dashboard a row for each of the last six months, oldest first', function () {
    $this->travelTo('2026-12-31 12:00:00');
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('analytics.revenue', 6)
        ->has('analytics.guests', 6)
        ->has('analytics.properties', 6)
        ->has('analytics.hosts', 6)
        ->where('analytics.revenue.0.name', 'Jul')
        ->where('analytics.revenue.5.name', 'Dec'));
});

it('says how many properties were booked on each of the last 30 nights', function () {
    $this->travelTo('2026-12-30 12:00:00');
    $host = User::factory()->create(['role' => 'host']);
    [$a, $b] = Property::factory()->count(2)->create(['user_id' => $host->id]);
    $ids = [$a->id, $b->id];
    $stats = app(PropertyStats::class);

    expect($stats->occupancyByDay($ids))->toBe([]);

    // Two stays overlap at the first property: it is still one property booked.
    Guest::factory()->create(['property_id' => $a->id, 'check_in' => '2026-12-27', 'check_out' => '2026-12-30']);
    Guest::factory()->create(['property_id' => $a->id, 'check_in' => '2026-12-28', 'check_out' => '2026-12-29']);
    Guest::factory()->create(['property_id' => $b->id, 'check_in' => '2026-12-29', 'check_out' => '2027-01-03']);

    $nights = collect($stats->occupancyByDay($ids));
    expect($nights)->toHaveCount(30)
        ->and($nights->first()['name'])->toBe('30 Nov')
        ->and($nights->take(-4)->pluck('occupancy', 'name')->all())->toBe(['26 Dec' => 0, '27 Dec' => 50, '28 Dec' => 50, '29 Dec' => 100]);
});
