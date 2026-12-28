<?php

use App\Models\Guest;
use App\Models\Notification;
use App\Models\Property;
use App\Models\User;
use App\Services\GuestCaptureService;
use Illuminate\Console\Scheduling\Schedule;

/** Records and alerts say only what happened, about the right place. */
function emptyBooking(Property $property, array $extra = []): Guest
{
    return Guest::factory()->create(array_merge([
        'property_id' => $property->id, 'first_name' => 'Guest', 'last_name' => '', 'email' => null, 'phone' => null,
        'source' => 'Beds24', 'external_id' => uniqid(), 'check_in' => null, 'check_out' => null,
        'user_id' => null, 'last_connected' => null, 'consented_at' => null,
    ], $extra));
}

it('tells the owner of the place a guest connected at, when two share a name', function () {
    [$first, $second] = User::factory()->count(2)->create(['role' => 'host']);
    Property::factory()->create(['user_id' => $first->id, 'name' => 'The Loft']);
    $loft = Property::factory()->create(['user_id' => $second->id, 'name' => 'The Loft']);

    app(GuestCaptureService::class)->capture($loft, ['first_name' => 'Amina', 'phone' => '0712345678'], 'I agree');

    expect(Notification::where('type', 'guest_connected')->pluck('user_id')->all())->toBe([$second->id])
        ->and(Notification::sole()->message)->toContain('The Loft');
});

it('makes no guest from a booking message without a booking in it', function (string $provider) {
    config(['services.pms.webhook_secret' => 'secret-key']);
    $property = Property::factory()->create(['pms_integration_type' => ucfirst($provider), 'pms_connection_status' => 'pending']);

    $this->postJson(route('api.pms.webhook', ['provider' => $provider]), ['property_id' => $property->id], ['X-PMS-Signature' => 'secret-key'])
        ->assertOk()->assertJsonPath('result.total', 0);

    expect(Guest::count())->toBe(0)->and($property->fresh()->pms_connection_status)->toBe('pending');
})->with(['beds24', 'cloudbeds', 'hostaway']);

it('has no booking sync on the clock', function () {
    expect(collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'pms'))->count())->toBe(0);
});

it('counts the made-up guests first, and removes only those', function () {
    $empty = Property::factory()->create(['pms_integration_type' => 'Beds24', 'pms_connection_status' => 'connected']);
    $real = Property::factory()->create(['pms_integration_type' => 'Beds24', 'pms_connection_status' => 'connected']);
    emptyBooking($empty);
    emptyBooking($empty)->delete();
    $keep = [
        emptyBooking($real, ['first_name' => 'Amina'])->id,
        emptyBooking($real, ['check_in' => '2026-12-30'])->id,
        emptyBooking($real, ['phone' => '+254712345678'])->id,
        emptyBooking($real, ['source' => 'WiFi'])->id,
    ];

    $this->artisan('tenafi:clear-made-up-guests')->expectsOutputToContain('Made-up guests: 2')->assertSuccessful();
    expect(Guest::withTrashed()->count())->toBe(6);

    $this->artisan('tenafi:clear-made-up-guests --remove')->assertSuccessful();
    expect(Guest::withTrashed()->pluck('id')->all())->toBe($keep)
        ->and($empty->fresh()->pms_connection_status)->toBe('pending')
        ->and($real->fresh()->pms_connection_status)->toBe('connected');
});
