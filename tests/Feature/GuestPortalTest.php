<?php

use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Otp;
use App\Models\Property;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

it('allows a guest to request an OTP via email', function () {
    $property = Property::factory()->create();
    $guest = Guest::factory()->create([
        'property_id' => $property->id,
    ]);

    $response = $this->post(route('guest.otp.send'), [
        'email' => $guest->email,
        'property_id' => $property->id,
    ]);

    $response->assertRedirect(route('guest.otp.verify.form', ['email' => $guest->email]));
    $response->assertSessionHas('success');

    expect(Otp::where('identifier', $guest->email)->exists())->toBeTrue();
});

it('verifies a guest OTP and logs them in', function () {
    $property = Property::factory()->create();
    $guest = Guest::factory()->create([
        'property_id' => $property->id,
    ]);

    $otp = app(OtpService::class)->send($guest->email);

    $response = $this->post(route('guest.otp.verify'), [
        'email' => $guest->email,
        'code' => $otp->code,
    ]);

    $response->assertRedirect(route('guest.portal'));
    $response->assertSessionHas('success');
    expect(auth()->user())->not->toBeNull();
    expect(auth()->user()->role)->toBe('guest');
});

it('allows a logged-in guest to view their assigned property portal', function () {
    $property = Property::factory()->create();
    $guest = Guest::factory()->create([
        'property_id' => $property->id,
    ]);

    $user = User::factory()->guest()->create([
        'email' => $guest->email,
    ]);
    $guest->update(['user_id' => $user->id]);

    $response = $this->actingAs($user)->get(route('guest.portal'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Guest/Portal')
        ->has('property')
        ->where('property.id', $property->id)
    );
});

it('prevents a guest from viewing an unassigned property portal', function () {
    $property = Property::factory()->create();
    $otherProperty = Property::factory()->create();
    $guest = Guest::factory()->create([
        'property_id' => $property->id,
    ]);

    $user = User::factory()->guest()->create([
        'email' => $guest->email,
    ]);
    $guest->update(['user_id' => $user->id]);

    $response = $this->actingAs($user)->get(route('guest.portal', ['p' => $otherProperty->id]));

    $response->assertForbidden();
});

it('allows a guest to place an order for an amenity', function () {
    $property = Property::factory()->create();
    $amenity = Amenity::factory()->create([
        'property_id' => $property->id,
        'price' => 500,
    ]);
    $guest = Guest::factory()->create([
        'property_id' => $property->id,
    ]);

    $user = User::factory()->guest()->create([
        'email' => $guest->email,
    ]);
    $guest->update(['user_id' => $user->id]);

    $response = $this->actingAs($user)->post(route('guest.orders.store'), [
        'amenity_id' => $amenity->id,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    expect(Order::where('guest_id', $guest->id)->where('amenity_id', $amenity->id)->exists())->toBeTrue();
});

it('gives the guest pages only what they show', function () {
    $host = User::factory()->create(['role' => 'host', 'phone_number' => '0712 345 678']);
    $property = Property::factory()->create(['user_id' => $host->id, 'staff_ssid' => 'Staff only']);
    Amenity::factory()->create(['property_id' => $property->id]);
    $user = User::factory()->guest()->create();
    Guest::factory()->create(['property_id' => $property->id, 'user_id' => $user->id]);

    $this->actingAs($user)->get(route('guest.portal'))->assertOk()->assertInertia(function ($page) {
        expect(array_keys($page->toArray()['props']['property']))
            ->toEqualCanonicalizing(['id', 'name', 'address', 'splash_image_path', 'wifi_name', 'host_whatsapp']);
        $page->where('property.host_whatsapp', '254712345678');
    });

    $this->actingAs($user)->get(route('guest.guidebook'))->assertOk()->assertInertia(function ($page) {
        $props = $page->toArray()['props'];
        expect(array_keys($props['property']))->toEqualCanonicalizing(['id', 'name', 'address', 'splash_image_path'])
            ->and(array_keys($props['amenities'][0]))->toEqualCanonicalizing(['id', 'name']);
    });
});
