<?php

use App\Models\AccessPoint;
use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Property;
use App\Models\User;

beforeEach(function () {
    $this->host = User::factory()->host()->create();
    $this->property = Property::factory()->create(['user_id' => $this->host->id]);
});

it('allows hosts to list their access points', function () {
    AccessPoint::factory()->count(3)->create(['property_id' => $this->property->id]);

    $response = $this->actingAs($this->host)->get(route('host.access-points.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Host/AccessPoints/Index')
        ->has('accessPoints.data', 3)
    );
});

it('allows hosts to create an access point', function () {
    $response = $this->actingAs($this->host)->post(route('host.access-points.store'), [
        'property_id' => $this->property->id,
        'name' => 'Lobby AP',
        'mac_address' => 'AA:BB:CC:DD:EE:FF',
        'status' => 'online',
    ]);

    $response->assertRedirect();
    // Stored normalized so the captive-portal lookup (which normalizes) matches.
    $this->assertDatabaseHas('access_points', [
        'property_id' => $this->property->id,
        'name' => 'Lobby AP',
        'mac_address' => 'aa:bb:cc:dd:ee:ff',
    ]);
});

it('allows hosts to list their amenities', function () {
    Amenity::factory()->count(2)->create(['property_id' => $this->property->id]);

    $response = $this->actingAs($this->host)->get(route('host.amenities.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Host/Amenities/Index')
        ->has('amenities.data', 2)
    );
});

it('allows hosts to create an amenity', function () {
    $response = $this->actingAs($this->host)->post(route('host.amenities.store'), [
        'property_id' => $this->property->id,
        'name' => 'Breakfast',
        'description' => 'Continental breakfast',
        'price' => 15.00,
        'is_active' => true,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('amenities', [
        'property_id' => $this->property->id,
        'name' => 'Breakfast',
        'price' => 15.00,
    ]);
});

it('lets hosts correct an amenity from the edit form', function () {
    $amenity = Amenity::factory()->create(['property_id' => $this->property->id, 'price' => 5, 'image_path' => '/storage/amenities/breakfast.jpg']);

    // The form sends a POST with _method, so that it can carry a new image.
    $this->actingAs($this->host)->post(route('host.amenities.update', $amenity), [
        '_method' => 'patch',
        'name' => 'Breakfast',
        'description' => 'Served from 7 to 10',
        'price' => '850',
        'is_active' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($amenity->refresh())
        ->name->toBe('Breakfast')
        ->image_path->toBe('/storage/amenities/breakfast.jpg')
        ->and((float) $amenity->price)->toBe(850.0);
});

it('keeps the price of an order already placed when the amenity changes', function () {
    $amenity = Amenity::factory()->create(['property_id' => $this->property->id, 'price' => 500]);
    $order = Order::factory()->create([
        'property_id' => $this->property->id,
        'guest_id' => Guest::factory()->create(['property_id' => $this->property->id])->id,
        'amenity_id' => $amenity->id,
        'total' => 500,
    ]);

    $this->actingAs($this->host)->patch(route('host.amenities.update', $amenity), ['price' => 850])->assertSessionHasNoErrors();

    expect((float) $order->refresh()->total)->toBe(500.0);
});

it('turns down an amenity without a price, or below zero', function (mixed $price) {
    $amenity = Amenity::factory()->create(['property_id' => $this->property->id, 'price' => 500]);

    $this->actingAs($this->host)->patch(route('host.amenities.update', $amenity), ['price' => $price])->assertSessionHasErrors('price');

    expect((float) $amenity->refresh()->price)->toBe(500.0);
})->with(['', '-5']);

it('stops hosts editing the amenities of other hosts', function () {
    $amenity = Amenity::factory()->create(['price' => 500]);

    $this->actingAs($this->host)->patch(route('host.amenities.update', $amenity), ['price' => 1])->assertForbidden();
});

it('allows hosts to list their orders', function () {
    $guest = Guest::factory()->create(['property_id' => $this->property->id]);
    $amenity = Amenity::factory()->create(['property_id' => $this->property->id]);
    Order::factory()->count(2)->create([
        'property_id' => $this->property->id,
        'guest_id' => $guest->id,
        'amenity_id' => $amenity->id,
    ]);

    $response = $this->actingAs($this->host)->get(route('host.orders.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('Host/Orders/Index')
        ->has('orders.data', 2)
    );
});

it('allows hosts to update order status', function () {
    $guest = Guest::factory()->create(['property_id' => $this->property->id]);
    $amenity = Amenity::factory()->create(['property_id' => $this->property->id]);
    $order = Order::factory()->create([
        'property_id' => $this->property->id,
        'guest_id' => $guest->id,
        'amenity_id' => $amenity->id,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($this->host)->put(route('host.orders.update', $order), [
        'status' => 'fulfilled',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('orders', [
        'id' => $order->id,
        'status' => 'fulfilled',
    ]);
});

it('prevents hosts from viewing orders of other hosts', function () {
    $otherHost = User::factory()->host()->create();
    $otherProperty = Property::factory()->create(['user_id' => $otherHost->id]);
    $guest = Guest::factory()->create(['property_id' => $otherProperty->id]);
    $amenity = Amenity::factory()->create(['property_id' => $otherProperty->id]);
    $order = Order::factory()->create([
        'property_id' => $otherProperty->id,
        'guest_id' => $guest->id,
        'amenity_id' => $amenity->id,
    ]);

    $response = $this->actingAs($this->host)->get(route('host.orders.show', $order));

    $response->assertStatus(403);
});
