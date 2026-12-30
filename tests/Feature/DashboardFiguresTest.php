<?php

use App\Models\User;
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
        ->where('analytics.revenue.0.name', 'Jul')
        ->where('analytics.revenue.5.name', 'Dec'));
});
