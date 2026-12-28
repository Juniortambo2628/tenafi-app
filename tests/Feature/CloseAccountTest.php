<?php

use App\Models\AccessPoint;
use App\Models\Amenity;
use App\Models\Campaign;
use App\Models\DeviceAgreement;
use App\Models\Guest;
use App\Models\MpesaTransaction;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Property;
use App\Models\PropertyTransfer;
use App\Models\User;
use App\Services\Accounts\AccountCloser;

/*
 * Closing an account takes the places, guests, campaigns and team, and keeps
 * what was paid. It waits while money is owed either way.
 */

beforeEach(function () {
    $this->host = User::factory()->host()->create(['first_name' => 'Amina', 'email' => 'amina@example.com', 'phone_number' => '+254700000001', 'password' => bcrypt('password')]);
    $this->place = Property::factory()->create(['user_id' => $this->host->id]);
    $this->admin = User::factory()->create(['role' => 'admin']);
});

function paidPlan(User $host, string $status = 'completed'): MpesaTransaction
{
    return MpesaTransaction::create(['user_id' => $host->id, 'CheckoutRequestID' => 'ws_1', 'Amount' => 3000, 'PhoneNumber' => '+254700000001', 'Status' => $status, 'MpesaReceiptNumber' => 'QAB1']);
}

function extra(Property $place, array $with = []): Order
{
    return Order::create($with + [
        'guest_id' => Guest::factory()->create(['property_id' => $place->id, 'first_name' => 'Wanjiru', 'phone' => '+254711111111'])->id,
        'property_id' => $place->id, 'amenity_id' => Amenity::factory()->create(['property_id' => $place->id])->id,
        'status' => 'fulfilled', 'total' => 1500, 'payment_status' => 'paid', 'payer_phone' => '+254711111111',
        'mpesa_receipt' => 'QXY1', 'payee_id' => $place->user_id, 'settled_at' => now(),
    ]);
}

function closeAccount(User $host)
{
    return test()->actingAs($host)->delete(route('profile.destroy'), ['password' => 'password']);
}

it('keeps what was paid, and not the guests’ details', function () {
    paidPlan($this->host);
    $order = extra($this->place);
    $other = Guest::factory()->create(['property_id' => $this->place->id]);
    Campaign::create(['user_id' => $this->host->id, 'name' => 'Hi', 'type' => 'email', 'content' => 'Hi', 'status' => 'active', 'target_audience' => 'all_guests']);
    AccessPoint::factory()->create(['property_id' => $this->place->id]);
    $manager = User::factory()->create(['role' => 'staff', 'team_owner_id' => $this->host->id]);
    Notification::create(['user_id' => $this->host->id, 'type' => 'system', 'title' => 'Private', 'message' => 'x']);

    closeAccount($this->host)->assertRedirect('/');
    $this->assertGuest();

    $closed = User::withTrashed()->find($this->host->id);
    expect($closed->trashed())->toBeTrue()->and($closed->first_name)->toBe('Amina')
        ->and($closed->email)->toBeNull()->and($closed->phone_number)->toBeNull()
        ->and(MpesaTransaction::sole()->user->first_name)->toBe('Amina')
        ->and($order->fresh()->mpesa_receipt)->toBe('QXY1')->and($order->fresh()->payer_phone)->toBeNull();
    $payer = Guest::withTrashed()->find($order->guest_id);
    expect($payer->first_name)->toBe('Former guest')->and($payer->phone)->toBeNull()
        ->and(Guest::withTrashed()->find($other->id))->toBeNull()
        ->and(Property::count())->toBe(0)->and(Campaign::count())->toBe(0)->and(AccessPoint::count())->toBe(0)
        ->and(User::withTrashed()->find($manager->id))->toBeNull()
        ->and(Notification::where('title', 'Private')->exists())->toBeFalse();

    // Gone from every list, still beside its payment, and the email is free again.
    $this->actingAs($this->admin)->get(route('admin.hosts.index'))->assertInertia(fn ($page) => $page->has('hosts.data', 0));
    $this->actingAs($this->admin)->get(route('admin.payments.index'))->assertOk()->assertSee('Amina');
    User::factory()->host()->create(['email' => 'amina@example.com', 'phone_number' => '+254700000001']);
});

it('deletes an account without any records', function () {
    closeAccount($this->host)->assertRedirect('/');
    expect(User::withTrashed()->find($this->host->id))->toBeNull()->and(Property::withTrashed()->count())->toBe(0);
});

it('waits while money is owed', function (Closure $given, string $reason) {
    $given($this->host, $this->place);

    closeAccount($this->host)->assertSessionHasErrors('password');
    $this->actingAs($this->host)->get(route('profile.edit'))->assertInertia(fn ($page) => $page->has('closing.blockers', 1));
    $this->actingAs($this->admin)->delete(route('admin.hosts.destroy', $this->host));
    expect(session('error'))->toContain($reason);
    $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->host));
    expect(session('error'))->toContain($reason)
        ->and($this->host->fresh()->email)->toBe('amina@example.com')->and(Property::count())->toBe(1);
})->with([
    'extras not paid out' => [fn ($host, $place) => extra($place, ['settled_at' => null]), 'hasn’t been paid out'],
    'a payment on its way' => [fn ($host) => paidPlan($host, 'pending'), 'still being confirmed'],
    'a device being paid off' => [function ($host, $place) {
        $agreement = DeviceAgreement::create(['user_id' => $host->id, 'property_id' => $place->id, 'device_type' => 'indoor', 'price_kes' => 12000, 'monthly_kes' => 1000, 'months' => 12, 'starts_on' => now(), 'status' => 'active']);
        $agreement->instalments()->create(['number' => 1, 'due_on' => now()->addMonth(), 'amount_kes' => 1000]);
    }, 'left to pay on a TenaFi device'],
    'a transfer under way' => [fn ($host, $place) => PropertyTransfer::create(['property_id' => $place->id, 'from_user_id' => $host->id, 'to_email' => 'new@example.com', 'status' => 'pending', 'expires_at' => now()->addDay()]), 'property transfer is under way'],
]);

it('leaves a property that went to someone else, and its history, alone', function () {
    $new = User::factory()->host()->create();
    $order = extra($this->place);
    PropertyTransfer::create(['property_id' => $this->place->id, 'from_user_id' => $this->host->id, 'to_user_id' => $new->id, 'to_email' => $new->email, 'status' => 'completed', 'expires_at' => now()]);
    $this->place->update(['user_id' => $new->id]);

    app(AccountCloser::class)->close($this->host);

    expect($this->place->fresh()->trashed())->toBeFalse()->and(PropertyTransfer::sole()->fromUser->first_name)->toBe('Amina')
        ->and($order->fresh()->payee->first_name)->toBe('Amina')->and($order->fresh()->guest->first_name)->toBe('Wanjiru');
});
