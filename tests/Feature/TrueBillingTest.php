<?php

use App\Models\AccessPoint;
use App\Models\Amenity;
use App\Models\Guest;
use App\Models\LandingContent;
use App\Models\LandingPage;
use App\Models\MpesaTransaction;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Property;
use App\Models\PropertyTransfer;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\PlanPricing;
use App\Services\Cms\PageBlueprint;
use App\Services\ExtrasPaymentService;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
 * What hosts are charged is what the site says, billing starts only when a
 * person says so, each payment counts once, none waits for good, and the money
 * for extras goes to whoever ran the property at the time.
 */

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->host = User::factory()->host()->create(['phone_number' => '+254700000001']);
});

function liveMpesa(array $query = []): void
{
    config(['services.mpesa' => ['key' => 'k', 'secret' => 's', 'passkey' => 'p', 'shortcode' => '600000', 'env' => 'production', 'callback_url' => null]]);
    Http::fake([
        '*/oauth/*' => Http::response(['access_token' => 'tok']),
        '*/stkpushquery/*' => $query ? Http::response($query) : Http::response(['errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed'], 500),
        '*/stkpush/*' => Http::response(['MerchantRequestID' => 'M1', 'CheckoutRequestID' => 'C1']),
        '*' => Http::response([]),
    ]);
}

function waitingPayment(User $host, array $with = []): MpesaTransaction
{
    $quote = app(PlanPricing::class)->quote('basic');

    return MpesaTransaction::create($with + ['user_id' => $host->id, 'MerchantRequestID' => 'M1', 'CheckoutRequestID' => 'C1', 'callback_token' => 'tok',
        'Amount' => $quote['total'], 'PhoneNumber' => '+254700000001', 'Status' => 'pending', 'meta' => $quote]);
}

function callback(array $with = [], int $code = 0, int $amount = 1500): array
{
    return ['Body' => ['stkCallback' => $with + ['CheckoutRequestID' => 'C1', 'ResultCode' => $code, 'ResultDesc' => 'Done',
        'CallbackMetadata' => ['Item' => [['Name' => 'Amount', 'Value' => $amount], ['Name' => 'MpesaReceiptNumber', 'Value' => 'RCPT1']]]]]];
}

function extraOrder(User $host, array $with = []): Order
{
    $property = Property::factory()->create(['user_id' => $host->id, 'name' => 'Sunset Villa']);
    $extra = Amenity::factory()->create(['property_id' => $property->id, 'price' => 1500]);

    return Order::create($with + ['guest_id' => Guest::factory()->create(['property_id' => $property->id])->id, 'property_id' => $property->id, 'amenity_id' => $extra->id,
        'status' => 'pending', 'total' => 1500, 'payment_status' => 'pending', 'mpesa_checkout_request_id' => 'C1', 'mpesa_callback_token' => 'tok']);
}

it('ships the same prices on the site and in billing', function (string $audience) {
    $site = collect(PageBlueprint::definitions()[$audience]['pricing']['content']['plans'])->where('id', '!=', 'free')
        ->mapWithKeys(fn ($plan) => [$plan['id'] => (int) $plan['price_kes']])->all();

    expect(collect(config('billing.plans'))->map->price->all())->toEqual($site);
})->with(['hosts', 'business']);

it('charges what the public pricing says when an admin changes it, each audience its own', function () {
    LandingContent::whereHas('section', fn ($q) => $q->where('section_key', 'pricing')->whereHas('page', fn ($p) => $p->whereIn('slug', ['business', 'v2-business'])))
        ->where('content_key', 'like', 'plans.%.price_kes')->where('value', '3000')->update(['value' => 'KES 3,200']);
    LandingPage::clearCache();
    $business = User::factory()->host()->create(['account_type' => User::ACCOUNT_BUSINESS]);

    $quote = fn (User $user) => $this->actingAs($user)->get(route('host.billing.index', ['plan' => 'starter', 'units' => 1, 'cycle' => 'monthly']))->inertiaProps('quote.total');
    expect($quote($business))->toBe(3200)->and($quote($this->host))->toBe(3000);
});

it('falls back to the shipped price when a page has none', function () {
    LandingContent::where('content_key', 'like', 'plans.%.price_kes')->update(['value' => '']);
    LandingPage::clearCache();

    expect(app(PlanPricing::class)->quote('growth')['total'])->toBe(4500);
});

it('takes no payment while billing is off', function () {
    liveMpesa();
    $this->actingAs($this->host)->post(route('host.billing.mpesa'), ['plan' => 'basic', 'units' => 1, 'cycle' => 'monthly', 'phone_number' => '0712345678'])->assertSessionHas('error');
    $this->actingAs($this->host)->post(route('host.billing.paystack'), ['plan' => 'basic', 'units' => 1, 'cycle' => 'monthly', 'reference' => 'r'])->assertSessionHas('error');

    Http::assertNothingSent();
    expect(MpesaTransaction::count())->toBe(0);
});

describe('the billing switch', function () {
    it('shows an admin who is affected, and needs that number to turn on', function () {
        liveMpesa();
        $paid = User::factory()->host()->create();
        app(SubscriptionService::class)->activateForUser($paid, 'mpesa', 'REAL', 1500, app(PlanPricing::class)->quote('basic'));
        User::factory()->create(['role' => 'staff', 'team_owner_id' => $this->host->id]);

        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertInertia(fn ($page) => $page
            ->where('billing', ['on' => false, 'without_plan' => 1, 'practice' => 0, 'blocked' => null]));

        $this->actingAs($this->admin)->post(route('admin.settings.billing'), ['on' => true, 'without_plan' => 0])->assertSessionHas('error');
        expect(PlanPricing::enforced())->toBeFalse();
        AccessPoint::factory()->create(['property_id' => Property::factory()->create(['user_id' => $this->host->id])->id, 'last_seen' => now()]);
        $this->actingAs($this->admin)->post(route('admin.settings.billing'), ['on' => true, 'without_plan' => 1])->assertSessionHas('success');
        expect(PlanPricing::enforced())->toBeTrue()
            ->and($this->host->fresh()->trial_ends_at?->isFuture())->toBeTrue('the free months start with the switch');
        $this->actingAs($this->admin)->post(route('admin.settings.billing'), ['on' => false])->assertSessionHas('success');
        expect(PlanPricing::enforced())->toBeFalse();
    });

    it('stays off without a way to take real money', function (array $config) {
        config($config);
        $this->actingAs($this->admin)->post(route('admin.settings.billing'), ['on' => true, 'without_plan' => 1])->assertSessionHas('error');
        expect(PlanPricing::enforced())->toBeFalse();
    })->with([
        'no keys' => [[]],
        'sandbox M-Pesa' => [['services.mpesa' => ['key' => 'k', 'secret' => 's', 'passkey' => 'p', 'shortcode' => '174379', 'env' => 'sandbox']]],
        'test card keys' => [['services.paystack' => ['public_key' => 'pk_test_x', 'secret' => 'sk_test_x']]],
    ]);

    it('is for admins', function () {
        $this->actingAs($this->host)->post(route('admin.settings.billing'), ['on' => true, 'without_plan' => 1])->assertForbidden();
    });

    it('clears practice payments and the time they gave, and keeps what was paid', function () {
        liveMpesa();
        $this->travelTo('2027-01-10 10:00:00');
        $billing = app(SubscriptionService::class);
        $quote = fn (string $cycle) => app(PlanPricing::class)->quote('basic', 1, $cycle);
        $billing->activateForUser($this->host, 'mpesa', 'SIM_1', 1500, $quote('monthly'));
        $both = User::factory()->host()->create();
        $billing->activateForUser($both, 'mpesa', 'SIM_2', 15000, $quote('yearly'));
        $billing->activateForUser($both, 'mpesa', 'REAL', 1500, $quote('monthly'));

        $state = $this->actingAs($this->admin)->get(route('admin.settings.index'))->inertiaProps('billing');
        expect($state)->toMatchArray(['without_plan' => 1, 'practice' => 2]);
        $this->actingAs($this->admin)->post(route('admin.settings.billing'), ['on' => true, 'without_plan' => 1])->assertSessionHas('success');

        expect(MpesaTransaction::pluck('CheckoutRequestID')->all())->toBe(['REAL'])
            ->and($this->host->fresh()->subscribed('default'))->toBeFalse()
            ->and($both->fresh()->subscription('default')->ends_at->toDateString())->toBe('2027-02-10');
    });
});

it('keeps practice payments to admins and out of the revenue', function () {
    $this->actingAs($this->host)->post(route('host.billing.simulate'))->assertForbidden();
    $this->actingAs($this->admin)->post(route('host.billing.simulate'), ['plan' => 'growth', 'units' => 1, 'cycle' => 'yearly'])->assertSessionHas('success');
    app(SubscriptionService::class)->activateForUser($this->host, 'mpesa', 'REAL', 1500, app(PlanPricing::class)->quote('basic'));

    expect((float) $this->actingAs($this->admin)->get(route('admin.payments.index'))->inertiaProps('stats.total_revenue'))->toBe(1500.0)
        ->and((float) $this->actingAs($this->admin)->get(route('admin.dashboard'))->inertiaProps('stats.totalRevenue'))->toBe(1500.0);
});

it('counts each card payment once, and only for the account that made it', function () {
    Setting::setValue('billing_enabled', 'enabled', 'billing');
    config(['services.paystack.secret' => 'sk']);
    Http::fake(['api.paystack.co/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'currency' => 'KES', 'amount' => 150000, 'metadata' => ['user_id' => $this->host->id]]])]);
    $pay = fn (User $user) => $this->actingAs($user)->post(route('host.billing.paystack'), ['plan' => 'basic', 'units' => 1, 'cycle' => 'monthly', 'reference' => 'TENAFI_1']);
    $other = User::factory()->host()->create();

    $pay($other)->assertSessionHas('error');
    $pay($this->host)->assertSessionHas('success');
    $endsAt = $this->host->subscription('default')->ends_at;
    $pay($this->host)->assertSessionHas('error');

    expect($this->host->fresh()->subscription('default')->ends_at->equalTo($endsAt))->toBeTrue()
        ->and($other->fresh()->subscribed('default'))->toBeFalse()
        ->and(MpesaTransaction::count())->toBe(1);
});

describe('payments without an answer', function () {
    it('asks M-Pesa and applies what it says', function (int $code, string $status, bool $subscribed) {
        liveMpesa(['ResultCode' => (string) $code, 'ResultDesc' => 'From asking']);
        waitingPayment($this->host);
        $order = extraOrder($this->host);
        $this->artisan('payments:check');
        expect(MpesaTransaction::sole()->Status)->toBe('pending', 'not asked straight away');

        $this->travel(5)->minutes();
        $this->artisan('payments:check')->assertSuccessful();

        expect(MpesaTransaction::sole()->Status)->toBe($status)
            ->and($this->host->fresh()->subscribed('default'))->toBe($subscribed)
            ->and($order->fresh()->payment_status)->toBe($subscribed ? 'paid' : 'failed');
    })->with(['paid' => [0, 'completed', true], 'cancelled' => [1032, 'failed', false]]);

    it('applies a late callback once, adding its receipt', function () {
        liveMpesa(['ResultCode' => '0', 'ResultDesc' => 'From asking']);
        waitingPayment($this->host);
        $this->travel(5)->minutes();
        $this->artisan('payments:check');
        $endsAt = $this->host->fresh()->subscription('default')->ends_at;

        $this->postJson(route('mpesa.callback', 'tok'), callback())->assertOk();

        expect(MpesaTransaction::sole()->MpesaReceiptNumber)->toBe('RCPT1')
            ->and($this->host->fresh()->subscription('default')->ends_at->equalTo($endsAt))->toBeTrue();
    });

    it('waits while M-Pesa is still working on it, then asks an admin to look, and still takes the money', function () {
        liveMpesa();
        waitingPayment($this->host);
        extraOrder($this->host);
        $this->travel(5)->minutes();
        $this->artisan('payments:check');
        expect(MpesaTransaction::sole()->Status)->toBe('pending');

        $this->travel(25)->hours();
        $this->artisan('payments:check');
        $this->artisan('payments:check');
        expect(MpesaTransaction::sole()->Status)->toBe('failed')
            ->and(Notification::where('user_id', $this->admin->id)->where('title', 'A payment without an answer')->count())->toBe(2);

        $this->postJson(route('mpesa.callback', 'tok'), callback())->assertOk();
        $this->postJson(route('mpesa.extras.callback', 'tok'), callback())->assertOk();
        expect(MpesaTransaction::sole()->Status)->toBe('completed')
            ->and($this->host->fresh()->subscribed('default'))->toBeTrue()
            ->and(Order::sole()->payment_status)->toBe('paid');
    });

    it('ignores an answer about a prompt that has been replaced', function () {
        $order = extraOrder($this->host);
        $stale = Order::find($order->id);
        $order->update(['mpesa_checkout_request_id' => 'C2']);

        expect(app(ExtrasPaymentService::class)->settle($stale, 1032, asked: true))->toBe('duplicate')
            ->and($order->fresh()->payment_status)->toBe('pending');
    });
});

it('tells admins when the wrong amount arrives', function () {
    waitingPayment($this->host);
    extraOrder($this->host);
    $this->postJson(route('mpesa.callback', 'tok'), callback(amount: 10));
    $this->postJson(route('mpesa.extras.callback', 'tok'), callback(amount: 10));

    $alerts = Notification::where('user_id', $this->admin->id)->where('title', 'Payment in the wrong amount')->pluck('message');
    expect($alerts)->toHaveCount(2)->and($alerts->implode(' '))->toContain('RCPT1')
        ->and($this->host->fresh()->subscribed('default'))->toBeFalse();
});

it('owes an extra to whoever ran the property when it was paid', function () {
    $order = extraOrder($this->host);
    $this->postJson(route('mpesa.extras.callback', 'tok'), callback())->assertOk();
    $new = User::factory()->host()->create();
    $order->property->update(['user_id' => $new->id]);

    $this->actingAs($this->admin)->get(route('admin.mpesa.edit'))->assertInertia(fn ($page) => $page->has('payouts', 1)->where('payouts.0.host_id', $this->host->id));
    $this->actingAs($this->admin)->post(route('admin.mpesa.settle', $new));
    expect($order->fresh()->settled_at)->toBeNull();
    $this->actingAs($this->admin)->post(route('admin.mpesa.settle', $this->host));
    expect($order->fresh()->settled_at)->not->toBeNull();
});

it('works out who is owed for extras paid before this', function () {
    $new = User::factory()->host()->create();
    $before = extraOrder($this->host, ['payment_status' => 'paid', 'paid_at' => now()->subDays(10)]);
    $after = Order::create(['paid_at' => now()->subDay()] + $before->only(['guest_id', 'property_id', 'amenity_id', 'status', 'total', 'payment_status']));
    $before->property->update(['user_id' => $new->id]);
    PropertyTransfer::create(['property_id' => $before->property_id, 'from_user_id' => $this->host->id, 'to_user_id' => $new->id, 'to_email' => $new->email,
        'status' => 'completed', 'expires_at' => now(), 'completed_at' => now()->subDays(5)]);
    Setting::setValue('billing_enabled', 'auto', 'general');

    $migration = require database_path('migrations/2026_12_28_000003_true_payments.php');
    $migration->down();
    $migration->up();

    expect($before->fresh()->payee_id)->toBe($this->host->id)
        ->and($after->fresh()->payee_id)->toBe($new->id)
        ->and(Setting::getValue('billing_enabled'))->toBe('disabled');
});
