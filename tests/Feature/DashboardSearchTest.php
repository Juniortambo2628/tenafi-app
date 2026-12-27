<?php

use App\Models\AccessPoint;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;

function searchTitles($test, User $user, string $route, string $query): array
{
    return collect($test->actingAs($user)->getJson(route($route, ['q' => $query]))->assertOk()->json('results'))
        ->map(fn ($r) => "{$r['type']}: {$r['title']}")->sort()->values()->all();
}

beforeEach(function () {
    $this->host = User::factory()->host()->create(['first_name' => 'Zawadi', 'last_name' => 'Example']);
    $this->property = Property::factory()->create(['user_id' => $this->host->id, 'name' => 'Zawadi House']);
    Guest::factory()->create(['property_id' => $this->property->id, 'first_name' => 'Zawadi', 'last_name' => 'Guest']);
});

it('finds hosts, users, properties and guests for an admin, each once', function () {
    $admin = User::factory()->create(['role' => 'admin', 'first_name' => 'Zawadi', 'last_name' => 'Admin']);

    expect(searchTitles($this, $admin, 'admin.search', 'zawadi'))
        ->toBe(['guest: Zawadi Guest', 'host: Zawadi Example', 'property: Zawadi House', 'user: Zawadi Admin']);

    $host = collect($this->getJson(route('admin.search', ['q' => 'Example']))->json('results'))->firstWhere('type', 'host');
    expect($host['url'])->toBe(route('admin.hosts.show', $this->host));
});

it('finds only a host\'s own guests and properties', function () {
    expect(searchTitles($this, $this->host, 'host.search', 'zawadi'))->toBe(['guest: Zawadi Guest', 'property: Zawadi House'])
        ->and(searchTitles($this, User::factory()->host()->create(), 'host.search', 'zawadi'))->toBe([]);
});

it('finds someone by first and last name together, in any order', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    expect(searchTitles($this, $this->host, 'host.search', 'zawadi guest'))->toBe(['guest: Zawadi Guest'])
        ->and(searchTitles($this, $this->host, 'host.search', 'guest zawadi'))->toBe(['guest: Zawadi Guest'])
        ->and(searchTitles($this, $admin, 'admin.search', 'guest zawadi'))->toBe(['guest: Zawadi Guest'])
        ->and(searchTitles($this, $this->host, 'host.search', 'zawadi nobody'))->toBe([]);
});

it('finds a host\'s own access points, and none of another\'s', function () {
    AccessPoint::factory()->create(['property_id' => $this->property->id, 'name' => 'Lobby']);
    AccessPoint::factory()->create(['property_id' => Property::factory()->create()->id, 'name' => 'Lobby']);

    $found = $this->actingAs($this->host)->getJson(route('host.search', ['q' => 'lobby']))->assertOk()->json('results');

    expect($found)->toHaveCount(1)
        ->and($found[0])->toMatchArray(['type' => 'access_point', 'title' => 'Lobby', 'subtitle' => 'Zawadi House']);
    $this->get($found[0]['url'])->assertOk();
});

it('finds events for event accounts only, and a team member only those at their sites', function () {
    $event = fn (User $owner, Property $venue, string $name) => Event::create([
        'user_id' => $owner->id, 'property_id' => $venue->id, 'name' => $name, 'starts_on' => '2027-01-14', 'ends_on' => '2027-01-14',
    ]);
    $event($this->host, $this->property, 'Example lunch');
    expect(searchTitles($this, $this->host, 'host.search', 'lunch'))->toBe([]);

    $organiser = User::factory()->host()->create(['account_type' => User::ACCOUNT_EVENT]);
    [$garden, $hall] = Property::factory()->count(2)->create(['user_id' => $organiser->id]);
    $event($organiser, $garden, 'Garden lunch');
    $event($organiser, $hall, 'Hall lunch');
    expect(searchTitles($this, $organiser, 'host.search', 'lunch'))->toBe(['event: Garden lunch', 'event: Hall lunch']);

    $member = User::factory()->host()->create(['account_type' => User::ACCOUNT_EVENT, 'team_owner_id' => $organiser->id, 'team_role' => 'manager']);
    $member->staffProperties()->attach($garden->id);
    expect(searchTitles($this, $member, 'host.search', 'lunch'))->toBe(['event: Garden lunch']);
});
