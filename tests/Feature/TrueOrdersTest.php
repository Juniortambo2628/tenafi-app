<?php

use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Property;
use App\Models\User;
use App\Services\MpesaService;
use App\Services\OtpService;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Page;

/** Every order reaches its host, belongs to the right stay and counts once it's paid. */
beforeEach(function () {
    Mail::fake();
    $this->host = User::factory()->create(['role' => 'host']);
    $this->property = Property::factory()->create(['user_id' => $this->host->id, 'name' => 'Sunset Villa']);
    $this->extra = Amenity::factory()->create(['property_id' => $this->property->id, 'name' => 'Late checkout', 'price' => 1500, 'is_active' => true]);
    $this->user = User::factory()->guest()->create(['email' => 'amina@example.com']);
    $this->guest = Guest::factory()->create(['property_id' => $this->property->id, 'user_id' => $this->user->id, 'first_name' => 'Amina', 'phone' => '+254712345678', 'email' => 'amina@example.com']);
});

/** M-Pesa that is set up, and answers each prompt in turn. */
function mpesaAnswers(bool ...$answers): void
{
    $mock = Mockery::mock(MpesaService::class);
    $mock->shouldReceive('isConfigured')->andReturnTrue();
    $mock->shouldReceive('initiateStkPush')->times(count($answers))->andReturn(...array_map(
        fn ($ok, $n) => $ok ? ['success' => true, 'data' => ['CheckoutRequestID' => "ws_{$n}"]] : ['success' => false], $answers, array_keys($answers)));
    app()->instance(MpesaService::class, $mock);
}

function sale(array $extra): Order
{
    return Order::create($extra + ['guest_id' => test()->guest->id, 'property_id' => test()->property->id, 'amenity_id' => test()->extra->id, 'status' => 'pending', 'total' => 1500]);
}

it('tells the host about an order to be paid at the property', function () {
    $this->actingAs($this->user)->post(route('guest.orders.store'), ['amenity_id' => $this->extra->id])->assertSessionHas('success');

    $told = Notification::where('type', 'order_placed')->sole();
    expect($told->user_id)->toBe($this->host->id)
        ->and($told->message)->toBe('Amina ordered Late checkout at Sunset Villa. Collect KES 1,500 from them.')
        ->and($told->data['order_id'])->toBe(Order::sole()->id);
});

it('keeps a failed payment apart and lets the guest try it again', function () {
    mpesaAnswers(false, true);
    $this->actingAs($this->user)->post(route('guest.orders.store'), ['amenity_id' => $this->extra->id])->assertSessionHas('error');
    $order = Order::sole();
    expect(Notification::where('type', 'order_payment_failed')->sole()->user_id)->toBe($this->host->id);

    $seen = fn (string $status) => $this->actingAs($this->host)->get(route('host.orders.index', ['status' => $status]))->viewData('page')['props']['orders']['total'];
    expect($seen('pending'))->toBe(0)->and($seen('failed'))->toBe(1);

    $this->actingAs($this->user)->get(route('guest.portal'))->assertInertia(fn (Page $page) => $page->where('orders.0.can_retry', true)->missing('orders.0.mpesa_receipt'));
    $this->post(route('guest.orders.pay', $order), ['phone' => '0798765432'])->assertSessionHas('success');
    expect(Order::sole())->payment_status->toBe('pending')->payer_phone->toBe('+254798765432');

    // A second tap sends no second prompt.
    $this->post(route('guest.orders.pay', $order))->assertSessionHas('error');
    expect($seen('pending'))->toBe(1)->and($seen('failed'))->toBe(0);
});

it('does not take a second payment when money already arrived, or for someone else', function () {
    $order = sale(['payment_status' => 'failed', 'mpesa_receipt' => 'QKX9']);
    $this->actingAs($this->user)->post(route('guest.orders.pay', $order))->assertSessionHas('error');
    expect($order->fresh()->payment_status)->toBe('failed');

    $this->actingAs(User::factory()->guest()->create())->post(route('guest.orders.pay', $order))->assertNotFound();
    $this->actingAs($this->host)->post(route('guest.orders.pay', $order))->assertNotFound();
});

it('keeps an order with the stay it was made at', function () {
    $second = Property::factory()->create(['user_id' => User::factory()->create(['role' => 'host'])->id]);
    Guest::factory()->create(['property_id' => $second->id, 'user_id' => $this->user->id, 'created_at' => now()->addMinute()]);

    $this->actingAs($this->user)->post(route('guest.orders.store'), ['amenity_id' => $this->extra->id]);

    expect(Order::sole())->guest_id->toBe($this->guest->id)->property_id->toBe($this->property->id);
    expect(Notification::where('type', 'order_placed')->sole()->user_id)->toBe($this->host->id);
});

it('takes no order for an extra that is switched off', function () {
    $this->extra->update(['is_active' => false]);
    $this->actingAs($this->user)->post(route('guest.orders.store'), ['amenity_id' => $this->extra->id])->assertForbidden();
    expect(Order::count())->toBe(0);
});

it('gives a guest all their stays when they sign in', function () {
    $second = Property::factory()->create(['name' => 'Lake House']);
    $other = Guest::factory()->create(['property_id' => $second->id, 'email' => 'amina@example.com', 'user_id' => null]);
    $stranger = Guest::factory()->create(['property_id' => $second->id, 'email' => 'someone@example.com', 'user_id' => null]);
    $code = app(OtpService::class)->send('amina@example.com')->code;

    $this->post(route('guest.otp.verify'), ['email' => 'amina@example.com', 'code' => $code])->assertRedirect(route('guest.portal'));

    expect($other->fresh()->user_id)->toBe($this->user->id)->and($stranger->fresh()->user_id)->toBeNull();
    $this->get(route('guest.portal', ['p' => $second->id]))->assertOk()
        ->assertInertia(fn (Page $page) => $page->where('property.name', 'Lake House')->has('stays', 1)->where('stays.0.name', 'Sunset Villa'));
});

it('counts what the host has made', function () {
    sale(['payment_status' => 'paid']);
    sale(['payment_status' => 'unpaid', 'status' => 'fulfilled', 'total' => 500]);
    sale(['payment_status' => 'unpaid']); // not collected yet
    sale(['payment_status' => 'failed']);
    sale(['payment_status' => 'paid', 'status' => 'cancelled']);

    $props = $this->actingAs($this->host)->get(route('host.dashboard'))->viewData('page')['props'];
    expect($props['stats']['totalRevenue'])->toBe(2000.0)
        ->and(collect($props['analytics']['orderRevenue'])->sum('revenue'))->toBe(2000.0);
});

it('opens the latest stay first, also before the guest has been on its WiFi', function () {
    $this->guest->update(['last_connected' => now()->subYear()]);
    $new = Property::factory()->create(['name' => 'Lake House']);
    Guest::factory()->create(['property_id' => $new->id, 'user_id' => $this->user->id, 'last_connected' => null]);

    $this->actingAs($this->user)->get(route('guest.portal'))->assertInertia(fn (Page $page) => $page->where('property.name', 'Lake House'));
});
