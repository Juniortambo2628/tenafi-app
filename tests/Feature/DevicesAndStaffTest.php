<?php

use App\Models\AccessPoint;
use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Page;

/** A device can move on from a deleted property, and staff can do the work they're shown. */
beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->admin()->create();
    $this->host = User::factory()->host()->create(['account_type' => 'business']);
    $this->property = Property::factory()->create(['user_id' => $this->host->id, 'name' => 'Baobab House']);
    $this->staff = User::factory()->staff()->create();
    $this->staff->staffProperties()->attach($this->property);
});

function orderAt(Property $property, array $with = []): Order
{
    return Order::create([
        'guest_id' => Guest::factory()->create(['property_id' => $property->id])->id, 'property_id' => $property->id,
        'amenity_id' => Amenity::factory()->create(['property_id' => $property->id])->id,
        'status' => 'pending', 'total' => 500, 'payment_status' => 'unpaid', ...$with,
    ]);
}

const MAC = 'aa:bb:cc:dd:ee:01';

it('frees a device when its property is deleted', function (bool $earlier) {
    AccessPoint::factory()->create(['property_id' => $this->property->id, 'mac_address' => MAC]);
    $elsewhere = Property::factory()->create(['user_id' => $this->host->id]);
    if ($earlier) {
        DB::table('properties')->where('id', $this->property->id)->update(['deleted_at' => now()]);
        (require database_path('migrations/2026_12_30_000002_free_devices_of_deleted_properties.php'))->up();
    } else {
        $this->actingAs($this->host)->delete(route('host.properties.destroy', $this->property));
    }

    $this->actingAs($this->host)->post(route('host.access-points.store'), ['property_id' => $elsewhere->id, 'name' => 'Lobby', 'mac_address' => MAC])->assertSessionHasNoErrors();
    expect(AccessPoint::where('mac_address', MAC)->sole()->property_id)->toBe($elsewhere->id);
})->with(['now' => false, 'before this change' => true]);

it('leaves other properties\' devices alone', function () {
    $other = AccessPoint::factory()->create();
    $this->actingAs($this->host)->delete(route('host.properties.destroy', $this->property));
    (require database_path('migrations/2026_12_30_000002_free_devices_of_deleted_properties.php'))->up();
    expect($other->fresh())->not->toBeNull();
});

it('lets staff mark an order done at their own properties only', function () {
    $order = orderAt($this->property);
    $elsewhere = orderAt(Property::factory()->create(['user_id' => $this->host->id]));

    $this->actingAs($this->staff)->patch(route('staff.orders.fulfil', $order))->assertSessionHas('success');
    expect($order->fresh()->status)->toBe('fulfilled');
    $this->patch(route('staff.orders.fulfil', $elsewhere))->assertNotFound();
    expect($elsewhere->fresh()->status)->toBe('pending');

    $this->actingAs(User::factory()->host()->create())->patch(route('staff.orders.fulfil', $elsewhere))->assertForbidden();
});

it('never brings back an order that was cancelled or wasn\'t paid', function (array $with) {
    $order = orderAt($this->property, $with);
    $this->actingAs($this->staff)->patch(route('staff.orders.fulfil', $order), ['status' => 'cancelled'])->assertSessionHas('error');
    expect($order->fresh()->status)->toBe($with['status'] ?? 'pending');
})->with([[['status' => 'cancelled']], [['payment_status' => 'failed']]]);

it('counts every order waiting, oldest first', function () {
    foreach (range(1, 12) as $i) {
        orderAt($this->property)->forceFill(['created_at' => now()->subHours($i)])->save();
    }
    $this->actingAs($this->staff)->get(route('staff.dashboard'))->assertInertia(fn (Page $page) => $page
        ->where('stats.pendingOrders', 12)->has('pendingOrders', 12)->where('pendingOrders.0.id', Order::oldest()->first()->id));
});

it('asks for a property when an admin adds staff', function () {
    $add = fn (array $with = []) => $this->actingAs($this->admin)->post(route('admin.users.store'), ['first_name' => 'Baraka', 'email' => 'baraka@example.com', 'role' => 'staff', ...$with]);

    $this->actingAs($this->admin)->get(route('admin.users.create'))->assertInertia(fn (Page $page) => $page->where('places.0.name', 'Baobab House'));
    $add()->assertSessionHasErrors('property_id');
    expect(User::where('email', 'baraka@example.com')->exists())->toBeFalse();

    $add(['property_id' => $this->property->id])->assertSessionHasNoErrors();
    $baraka = User::firstWhere('email', 'baraka@example.com');
    expect($baraka)->team_owner_id->toBe($this->host->id)->team_role->toBe('staff')->account_type->toBe('business')
        ->and($baraka->propertyIds())->toBe([$this->property->id]);
});

it('asks for a property when an admin makes someone staff, and gives one to staff without', function () {
    $someone = User::factory()->create(['role' => 'guest']);
    $save = fn (User $user, array $with) => $this->actingAs($this->admin)->put(route('admin.users.update', $user), $with);

    $save($someone, ['role' => 'staff'])->assertSessionHasErrors('property_id');
    expect($someone->fresh()->role)->toBe('guest');
    $save($someone, ['role' => 'staff', 'property_id' => $this->property->id])->assertSessionHasNoErrors();
    expect($someone->fresh()->propertyIds())->toBe([$this->property->id]);

    // A second place of the same host is added; one of another host replaces them.
    $second = Property::factory()->create(['user_id' => $this->host->id]);
    $save($someone, ['role' => 'staff', 'property_id' => $second->id]);
    expect($someone->fresh()->propertyIds())->toEqualCanonicalizing([$this->property->id, $second->id]);
    $other = Property::factory()->create();
    $save($someone, ['role' => 'staff', 'property_id' => $other->id]);
    expect($someone->fresh()->propertyIds())->toBe([$other->id])->and($someone->fresh()->team_owner_id)->toBe($other->user_id);

    // Their own account again: no longer on anyone's team.
    $save($someone, ['role' => 'host'])->assertSessionHasNoErrors();
    expect($someone->fresh())->team_owner_id->toBeNull()->and($someone->fresh()->propertyIds())->toBe([]);

    $save($this->host, ['role' => 'staff', 'property_id' => $other->id])->assertSessionHas('error');
    expect($this->host->fresh()->role)->toBe('host');
});
