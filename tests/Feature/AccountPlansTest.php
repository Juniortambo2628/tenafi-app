<?php

use App\Jobs\SendCampaignJob;
use App\Mail\PlanUpdateMail;
use App\Models\AccessPoint;
use App\Models\Amenity;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Guest;
use App\Models\LandingContent;
use App\Models\LandingPage;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\AccountPlan;
use App\Services\Billing\PlanPricing;
use App\Services\CampaignAutomation;
use App\Services\Cms\PageBlueprint;
use App\Services\Messaging\Messenger;
use App\Services\MonthlyReportService;
use App\Services\ReviewRequestService;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
 * Free months from the day the device is installed, then the plan paid for or
 * Free, with a week of grace and a word before each. Each plan includes what
 * the pricing page says, and nothing is sent past a month's messages.
 */

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00:00');
    Mail::fake();
    Http::fake(['*' => Http::response(['SMSMessageData' => ['Recipients' => [['status' => 'Success', 'statusCode' => 101, 'messageId' => 'm']]]])]);
    config(['services.sms.driver' => 'africastalking', 'services.africastalking' => ['username' => 'u', 'api_key' => 'k', 'from' => null]]);
    Setting::setValue('billing_enabled', 'enabled', 'billing');
    $this->host = User::factory()->host()->create(['billing_plan' => 'starter', 'billing_units' => 1]);
    $this->place = Property::factory()->create(['user_id' => $this->host->id, 'name' => 'Sunset Villa']);
});

function planOf(User $host): AccountPlan
{
    return AccountPlan::for($host->fresh());
}

function pay(User $host, string $plan, int $units = 1, string $cycle = 'monthly'): void
{
    $quote = app(PlanPricing::class)->quote($plan, $units, $cycle);
    app(SubscriptionService::class)->activateForUser($host->fresh(), 'mpesa', uniqid(), $quote['total'], $quote);
}

function guests(Property $place, int $count): void
{
    Guest::factory()->count($count)->create(['property_id' => $place->id, 'phone' => '+254712345678', 'marketing_opt_in' => true, 'opted_out_at' => null]);
}

function campaign(User $host, array $with = []): Campaign
{
    return Campaign::create($with + ['user_id' => $host->id, 'name' => 'Come back', 'type' => 'sms', 'content' => 'Hi', 'status' => 'draft', 'target_audience' => 'all_guests']);
}

describe('free months', function () {
    it('starts on the day the device is installed and lasts as long as the pricing page says', function () {
        expect(planOf($this->host)->state)->toBe('waiting')->and(planOf($this->host)->plan)->toBe('free');
        $device = AccessPoint::factory()->create(['property_id' => $this->place->id, 'last_seen' => null]);
        $this->artisan('plans:run');
        expect($this->host->fresh()->trial_ends_at)->toBeNull();

        LandingContent::where('content_key', 'free_months')->update(['value' => '2']);
        LandingPage::clearCache();
        $device->update(['last_seen' => now()]);
        $this->artisan('plans:run');
        $this->artisan('plans:run');

        expect($this->host->fresh()->trial_ends_at->toDateString())->toBe('2027-03-10')
            ->and(planOf($this->host)->state)->toBe('free_months');
        Mail::assertSent(PlanUpdateMail::class, 1);
    });

    it('does nothing while billing is off', function () {
        Setting::setValue('billing_enabled', 'disabled', 'billing');
        AccessPoint::factory()->create(['property_id' => $this->place->id, 'last_seen' => now()]);
        $this->artisan('plans:run');

        expect($this->host->fresh()->trial_ends_at)->toBeNull()
            ->and(planOf($this->host)->state)->toBe('off')->and(planOf($this->host)->messageLimit())->toBeNull();
        Mail::assertNothingSent();
    });

    it('starts a plan paid for early when they end', function () {
        $this->host->forceFill(['trial_ends_at' => '2027-02-10 09:00:00'])->save();
        pay($this->host, 'starter');

        expect(planOf($this->host)->plan)->toBe('basic');
        $this->artisan('plans:run');
        $this->travelTo('2027-02-10 10:00:00');
        expect(planOf($this->host)->state)->toBe('paid')->and(planOf($this->host)->plan)->toBe('starter')
            ->and(planOf($this->host)->endsAt->toDateString())->toBe('2027-03-10');
        Mail::assertNotSent(PlanUpdateMail::class);
    });

    it('takes no payment before they start', function () {
        $this->actingAs($this->host)->post(route('host.billing.mpesa'), ['plan' => 'basic', 'units' => 1, 'cycle' => 'monthly', 'phone_number' => '0712345678'])->assertSessionHas('error');
        Http::assertNothingSent();
    });
});

it('says a plan is ending, gives a week, then moves to Free, each said once', function () {
    pay($this->host, 'starter'); // to 10 February
    $headings = [];
    foreach (['01-20', '02-04', '02-05', '02-09', '02-11', '02-16', '02-18', '02-19'] as $day) {
        $this->travelTo("2027-{$day} 09:30:00");
        $before = Notification::where('user_id', $this->host->id)->count();
        $this->artisan('plans:run');
        $headings[$day] = Notification::where('user_id', $this->host->id)->skip($before)->take(5)->pluck('title')->all();
        $states[$day] = planOf($this->host)->state;
    }

    expect($headings)->toBe([
        '01-20' => [], '02-04' => ['Your Starter plan ends on 10 February 2027'], '02-05' => [], '02-09' => ['Your Starter plan ends on 10 February 2027'],
        '02-11' => ['Your plan has ended'], '02-16' => [], '02-18' => ['You’re on the Free plan now'], '02-19' => [],
    ])->and($states['02-16'])->toBe('grace')->and($states['02-18'])->toBe('free');
});

it('reminds the day before too', function () {
    pay($this->host, 'starter');
    $this->travelTo('2027-02-09 09:30:00');
    $this->artisan('plans:run');
    expect($this->host->fresh()->plan_notice)->toBe('1d:2027-02-10');
});

it('cancels at the end of the time paid for, without days of grace, and can be undone', function () {
    pay($this->host, 'starter');
    $this->actingAs($this->host->fresh())->post(route('host.billing.cancel'))->assertSessionHas('success', 'Cancelled. Everything works until 10 February 2027, then you move to Free.');
    expect(planOf($this->host)->state)->toBe('paid');

    $this->travelTo('2027-02-11 09:00:00');
    expect(planOf($this->host)->state)->toBe('free');
    $this->actingAs($this->host->fresh())->post(route('host.billing.keep'));
    expect(planOf($this->host)->state)->toBe('grace');

    $this->host->fresh()->forceFill(['plan_cancelled_at' => now()])->save();
    pay($this->host, 'basic');
    expect($this->host->fresh()->plan_cancelled_at)->toBeNull();
});

describe('changing plan', function () {
    it('keeps the money’s worth of the time left', function (string $to, int $units, string $endsOn) {
        pay($this->host, 'starter', 2); // 6,000 a month, 31 days left
        pay($this->host, $to, $units);

        expect(planOf($this->host)->endsAt->toDateString())->toBe($endsOn);
    })->with([
        'same: added to the end' => ['starter', 2, '2027-03-10'],
        'half the price: twice as long' => ['starter', 1, '2027-04-13'],
        'bigger: shorter' => ['growth', 2, '2027-02-28'],
    ]);

    it('covers every place they have', function () {
        $this->host->forceFill(['trial_ends_at' => now()->subYear()])->save();
        Property::factory()->create(['user_id' => $this->host->id]);
        $choice = ['plan' => 'basic', 'units' => 1, 'cycle' => 'monthly'];

        $this->actingAs($this->host)->post(route('host.billing.mpesa'), $choice + ['phone_number' => '0712345678'])->assertSessionHasErrors('units');
        expect($this->actingAs($this->host)->get(route('host.billing.index', $choice))->inertiaProps('quote.units'))->toBe(2);
    });
});

it('includes what the pricing page says', function (string $plan, array $features, int $messages) {
    pay($this->host, $plan, 2);
    $account = planOf($this->host);

    expect(array_values(array_filter(['campaigns', 'reviews', 'report', 'extras', 'birthdays'], fn ($f) => $account->allows($f))))->toBe($features)
        ->and($account->messageLimit())->toBe($messages * 2);
    // The numbers on the site, for both audiences.
    foreach (['hosts', 'business'] as $audience) {
        $notes = collect(PageBlueprint::definitions()[$audience]['pricing']['content']['plans'])->pluck('messages_note', 'id');
        expect($notes[$plan] ?? null)->toContain((string) $messages);
    }
})->with([
    ['basic', ['campaigns', 'reviews'], 100],
    ['starter', ['campaigns', 'reviews', 'report', 'extras'], 300],
    ['growth', ['campaigns', 'reviews', 'report', 'extras', 'birthdays'], 700],
]);

it('stops at the last message of the month, pauses the campaign and says so once', function () {
    config(['billing.plans.starter.messages' => 2]);
    pay($this->host, 'starter');
    guests($this->place, 3);
    $campaign = campaign($this->host, ['status' => 'active', 'activated_at' => now()]);
    foreach (Guest::all() as $guest) {
        CampaignRecipient::create(['campaign_id' => $campaign->id, 'guest_id' => $guest->id]);
        SendCampaignJob::dispatchSync($campaign, $guest);
    }

    expect($campaign->fresh()->status)->toBe('paused')
        ->and($campaign->fresh()->total_sent)->toBe(2)
        ->and(CampaignRecipient::count())->toBe(2, 'the third can still have it later')
        ->and(planOf($this->host)->messagesLeft())->toBe(0);
    expect(app(Messenger::class)->toGuest(Guest::first(), 'sms', 'Hi')['success'])->toBeFalse()
        ->and(app(Messenger::class)->toGuest(Guest::first(), 'sms', 'New owner', counted: false)['success'])->toBeTrue();
    Mail::assertSent(PlanUpdateMail::class, 1);

    $this->travelTo('2027-02-01 09:00:00');
    expect(planOf($this->host)->messagesLeft())->toBe(2);
});

it('does not count a message that failed', function () {
    pay($this->host, 'starter');
    guests($this->place, 1);
    config(['services.africastalking.api_key' => null, 'services.africastalking.username' => null]);
    app(Messenger::class)->toGuest(Guest::first(), 'sms', 'Hi');

    expect(planOf($this->host)->messagesSent())->toBe(0);
});

describe('campaigns', function () {
    it('are refused with the reason', function (string $plan, array $with, string $reason) {
        config(['billing.plans.starter.messages' => 1, 'services.whatsapp.driver' => 'null']);
        $plan === 'free' ? $this->host->forceFill(['trial_ends_at' => now()->subYear()])->save() : pay($this->host, $plan);
        guests($this->place, 2);
        $campaign = campaign($this->host, $with);

        $this->actingAs($this->host->fresh())->post(route('host.marketing.activate', $campaign->id));
        expect(session('error'))->toContain($reason)->and($campaign->fresh()->status)->toBe('draft');
    })->with([
        'on Free' => ['free', ['type' => 'email'], 'aren’t part of the Free plan'],
        'WhatsApp on Basic' => ['basic', ['type' => 'whatsapp'], 'WhatsApp campaigns aren’t part of Basic'],
        'more people than messages' => ['starter', [], 'It would reach 2 people, and you have 1 message left'],
    ]);

    it('are counted in the period the plan gives', function () {
        pay($this->host, 'basic', 1, 'yearly');
        campaign($this->host, ['status' => 'completed', 'activated_at' => now()->subDays(5)]);
        $refusal = fn (array $with = []) => planOf($this->host)->campaignRefusal(campaign($this->host, $with));

        expect($refusal())->toContain('1 WhatsApp or SMS campaign every three months')
            ->and($refusal(['type' => 'email']))->toBeNull();
        $this->travelTo('2027-03-31 12:00:00');
        expect($refusal())->not->toBeNull();
        $this->travelTo('2027-04-01 00:30:00');
        expect($refusal())->toBeNull();
    });

    it('that are running stop when the plan has ended', function () {
        $this->host->forceFill(['trial_ends_at' => now()->subYear()])->save();
        guests($this->place, 1);
        Guest::query()->update(['last_connected' => now()]);
        $campaign = campaign($this->host, ['status' => 'active', 'activated_at' => now()->subDay(), 'trigger_event' => CampaignAutomation::CONNECTS]);

        expect(app(CampaignAutomation::class)->run())->toBe(0)
            ->and($campaign->fresh()->status)->toBe('paused')
            ->and(Notification::where('user_id', $this->host->id)->pluck('title')->all())->toBe(['“Come back” is paused']);
    });
});

it('keeps the WiFi page, guest list and dashboard on Free, and stops the rest', function () {
    $this->host->forceFill(['trial_ends_at' => now()->subYear()])->save();
    $this->place->update(['review_requests_enabled' => true, 'review_url' => 'https://g.page/r/x', 'review_request_delay_hours' => 1]);
    $user = User::factory()->create(['role' => 'guest']);
    Guest::factory()->create(['property_id' => $this->place->id, 'user_id' => $user->id, 'phone' => '+254712345678', 'consented_at' => now(), 'last_connected' => now()->subHours(3)]);
    $extra = Amenity::factory()->create(['property_id' => $this->place->id]);

    $this->actingAs($this->host)->get(route('host.dashboard'))->assertOk();
    $this->actingAs($this->host)->get(route('host.guests.index'))->assertOk();
    $this->actingAs($this->host)->get(route('host.billing.index'))->assertInertia(fn ($page) => $page->where('account.state', 'free'));
    expect(app(ReviewRequestService::class)->sendDue())->toBe(0)
        ->and(app(MonthlyReportService::class)->recipients())->toHaveCount(0);
    $this->actingAs($user)->get(route('guest.portal'))->assertInertia(fn ($page) => $page->has('amenities', 0));
    $this->actingAs($user)->post(route('guest.orders.store'), ['amenity_id' => $extra->id])->assertForbidden();
    expect(Order::count())->toBe(0);

    pay($this->host, 'starter');
    expect(app(ReviewRequestService::class)->sendDue())->toBe(1);
    $this->actingAs($user)->get(route('guest.portal'))->assertInertia(fn ($page) => $page->has('amenities', 1));
});

it('covers the units paid for', function () {
    pay($this->host, 'basic', 2);
    $add = fn (string $name) => $this->actingAs($this->host->fresh())->post(route('host.properties.store'), ['name' => $name]);

    $add('Second')->assertSessionHas('success');
    $add('Third')->assertSessionHas('error');
    expect($this->host->properties()->count())->toBe(2);
});
