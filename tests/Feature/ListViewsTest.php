<?php

use App\Models\AccessPoint;
use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// The side panel's views on the lists the server pages: each shows its own rows,
// and the counts beside them are of everything, not of the page or the search.

beforeEach(function () {
    $this->host = User::factory()->host()->create();
    $this->site = Property::factory()->create(['user_id' => $this->host->id]);
    $this->other = Property::factory()->create();
});

test('the lists show the view picked, with counts of everything the host has', function (string $route, string $model, array $yes, array $no, string $view, string $prop, string $count) {
    $model::factory()->count(2)->create(['property_id' => $this->site->id, ...$yes]);
    $model::factory()->create(['property_id' => $this->site->id, ...$no]);
    $model::factory()->create(['property_id' => $this->other->id, ...$yes]);

    $this->actingAs($this->host)->get(route($route))
        ->assertInertia(fn (Assert $page) => $page->has("$prop.data", 3)->where('counts.all', 3)->where("counts.$count", 2));
    $this->actingAs($this->host)->get(route($route, ['view' => $view]))
        ->assertInertia(fn (Assert $page) => $page->has("$prop.data", 2)->where('counts.all', 3)->where('filters.view', $view));
})->with([
    'access points online' => ['host.access-points.index', AccessPoint::class, ['status' => 'online'], ['status' => 'offline'], 'online', 'accessPoints', 'online'],
    'active amenities' => ['host.amenities.index', Amenity::class, ['is_active' => true], ['is_active' => false], 'active', 'amenities', 'active'],
    'guests who want offers' => ['host.guests.index', Guest::class, ['marketing_opt_in' => true], ['marketing_opt_in' => false], 'offers', 'guests', 'offers'],
]);

test('the users page lists one role, finds people by name and counts the ones new this month', function () {
    $admin = User::factory()->create(['role' => 'admin', 'created_at' => now()->subMonths(2)]);
    User::factory()->create(['role' => 'staff', 'first_name' => 'Wanjiru', 'created_at' => now()->subMonths(2)]);

    $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'staff']))
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 1)->where('users.data.0.first_name', 'Wanjiru')
            // The two hosts made above are this month's.
            ->where('stats.total', 4)->where('stats.hosts', 2)->where('stats.staff', 1)->where('stats.new_month', 2));
    $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'wanj']))
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 1));
});
