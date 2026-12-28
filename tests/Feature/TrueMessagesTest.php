<?php

use App\Mail\BirthdayTreatMail;
use App\Mail\CampaignEmail;
use App\Mail\ReviewRequestMail;
use App\Mail\UserInvitationMail;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorVisit;
use App\Services\CampaignAutomation;
use App\Services\GuestCaptureService;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\OptOutService;
use App\Services\ReviewRequestService;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Page;

/** What TenaFi says it sent was sent, at the time people in Kenya picked, to those who still want it. */
beforeEach(function () {
    Mail::fake();
    config(['services.whatsapp.driver' => 'null', 'services.sms.driver' => 'null']);
    $this->host = User::factory()->create(['role' => 'host']);
    $this->property = Property::factory()->create(['user_id' => $this->host->id, 'name' => 'Sunset Villa']);
});

function visitor(Property $property, array $extra = []): Guest
{
    return Guest::factory()->create(array_merge([
        'property_id' => $property->id, 'first_name' => 'Amina', 'phone' => '+254712345678', 'email' => 'amina@example.com',
        'consented_at' => now()->subWeek(), 'marketing_opt_in' => true, 'last_connected' => now()->subDays(2),
        'check_in' => null, 'check_out' => null, 'review_requested_at' => null, 'opted_out_at' => null,
    ], $extra));
}

function draft(User $host, array $extra = []): Campaign
{
    return Campaign::create(array_merge([
        'user_id' => $host->id, 'name' => 'Offer', 'type' => 'email', 'status' => 'draft', 'content' => 'Book: https://example.com/one',
        'trigger_event' => CampaignAutomation::CUSTOM_DATE, 'target_audience' => 'all_guests',
    ], $extra));
}

it('says a message was not sent when no service is set up', function () {
    expect(app(Messenger::class)->send('whatsapp', '+254712345678', 'Hello')['success'])->toBeFalse()
        ->and(app(Messenger::class)->canSend('whatsapp'))->toBeFalse();

    config(['services.sms.driver' => 'africastalking']);
    expect(app(Messenger::class)->canSend('whatsapp'))->toBeTrue(); // by SMS
});

it('emails an invite that cannot go by phone, and tells the admin', function () {
    $signup = Registration::create(['type' => 'host', 'first_name' => 'Njeri', 'last_name' => 'K', 'email' => 'njeri@example.com', 'phone' => '0712345679', 'status' => 'pending']);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->post(route('admin.registrations.convert', $signup), ['channels' => ['whatsapp']])
        ->assertSessionHas('success', fn ($text) => str_contains($text, 'Invite sent by email.') && str_contains($text, 'aren’t set up yet'));

    Mail::assertSent(UserInvitationMail::class, 1);
});

it('says so when an invite had nowhere to go', function () {
    $signup = Registration::create(['type' => 'host', 'first_name' => 'Njeri', 'last_name' => 'K', 'phone' => '0712345679', 'status' => 'pending']);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->post(route('admin.registrations.convert', $signup), ['channels' => ['whatsapp']])->assertSessionHas('error');
});

it('asks for reviews by email while messages are not set up, and marks nobody it did not ask', function () {
    $this->property->update(['review_requests_enabled' => true, 'review_url' => 'https://g.page/r/x', 'review_request_delay_hours' => 24, 'review_request_channel' => 'whatsapp']);
    $reached = visitor($this->property);
    $phoneOnly = visitor($this->property, ['email' => null, 'phone' => '+254712345670']);

    expect(app(ReviewRequestService::class)->sendDue())->toBe(0) // review emails are off
        ->and($reached->fresh()->review_requested_at)->toBeNull();
    $this->actingAs($this->host)->get(route('host.properties.edit', $this->property))
        ->assertInertia(fn (Page $page) => $page->where('reviewChannelNow', null));

    Setting::setValue('review_emails_enabled', '1');
    expect(app(ReviewRequestService::class)->sendDue())->toBe(1)
        ->and($reached->fresh()->review_requested_at)->not->toBeNull()
        ->and($phoneOnly->fresh()->review_requested_at)->toBeNull();
    Mail::assertSent(ReviewRequestMail::class, 1);
});

it('sends a birthday treat by email when it cannot go by phone, never to someone who said stop', function () {
    $this->host->update(['account_type' => 'business']);
    $this->property->update(['birthday_offer' => 'Happy birthday {guest_name}! Free cake.']);
    $today = now('Africa/Nairobi')->format('m-d');
    $guest = visitor($this->property, ['birthday' => $today]);
    $phoneOnly = visitor($this->property, ['birthday' => $today, 'email' => null, 'phone' => '+254712345670']);
    $stopped = visitor($this->property, ['birthday' => $today, 'email' => 'stop@example.com', 'phone' => '+254712345671', 'opted_out_at' => now()]);

    $this->artisan('birthdays:send')->expectsOutputToContain('sent: 1')->assertSuccessful();

    Mail::assertSent(BirthdayTreatMail::class, fn ($mail) => $mail->hasTo('amina@example.com'));
    expect($phoneOnly->fresh()->birthday_sent_year)->toBeNull()->and($stopped->fresh()->birthday_sent_year)->toBeNull();

    $html = (new BirthdayTreatMail($guest->fresh()))->render();
    expect($html)->toContain('Happy birthday Amina! Free cake.')->toContain('/unsubscribe?signature=');
});

it('does not launch a campaign on a channel that is not set up', function () {
    visitor($this->property);
    $form = ['name' => 'Offer', 'type' => 'whatsapp', 'content' => 'Hi!', 'trigger_event' => 'Custom Date', 'target_audience' => 'all_guests', 'launch' => true];

    $this->actingAs($this->host)->post(route('host.marketing.store'), $form)
        ->assertSessionHas('error', fn ($text) => str_contains($text, 'WhatsApp and SMS aren’t set up yet'));
    $campaign = Campaign::sole();
    expect($campaign->status)->toBe('draft');

    $this->post(route('host.marketing.activate', $campaign->id))->assertSessionHas('error');

    // One launched before waits: nobody is marked as sent to.
    $campaign->update(['status' => 'active', 'activated_at' => now()->subHour(), 'scheduled_at' => now()->subMinute()]);
    expect(app(CampaignAutomation::class)->run())->toBe(0)
        ->and(CampaignRecipient::count())->toBe(0)->and($campaign->fresh()->sent_at)->toBeNull();
});

it('sends a campaign at the Kenyan time its host picked', function () {
    $this->travelTo('2026-12-28 06:00:00'); // 9:00 in Kenya
    visitor($this->property);

    $this->actingAs($this->host)->post(route('host.marketing.store'), [
        'name' => 'Offer', 'type' => 'email', 'content' => 'Hi!', 'trigger_event' => 'Custom Date', 'target_audience' => 'all_guests',
        'scheduled_at' => '2026-12-28T10:00', 'launch' => true,
    ])->assertSessionHas('success', 'Campaign scheduled for 28 Dec 2026, 10:00.');

    $campaign = Campaign::sole();
    expect($campaign->scheduled_at->toDateTimeString())->toBe('2026-12-28 07:00:00');
    $this->get(route('host.marketing.edit', $campaign->id))->assertInertia(fn (Page $page) => $page->where('campaign.scheduled_at', '2026-12-28T10:00'));

    expect(app(CampaignAutomation::class)->run())->toBe(0);
    $this->travelTo('2026-12-28 07:01:00');
    expect(app(CampaignAutomation::class)->run())->toBe(1);
});

it('moves campaigns still to go out to the time their host picked', function () {
    $waiting = draft($this->host, ['scheduled_at' => '2026-12-30 10:00:00']);
    $gone = draft($this->host, ['scheduled_at' => '2026-12-20 10:00:00', 'sent_at' => '2026-12-20 10:00:00']);

    (require database_path('migrations/2026_12_28_000002_campaign_times_in_kenyan_time.php'))->up();

    expect($waiting->fresh()->scheduled_at->toDateTimeString())->toBe('2026-12-30 07:00:00')
        ->and($gone->fresh()->scheduled_at->toDateTimeString())->toBe('2026-12-20 10:00:00');
});

it('runs an event from midnight to midnight in Kenya', function () {
    $event = Event::create(['user_id' => $this->host->id, 'property_id' => $this->property->id, 'name' => 'Launch', 'starts_on' => '2026-12-29', 'ends_on' => '2026-12-29']);

    $this->travelTo('2026-12-28 20:59:00');
    expect(Event::runningAt($this->property))->toBeNull()->and($event->status())->toBe('upcoming');

    $this->travelTo('2026-12-28 21:01:00');
    expect(Event::runningAt($this->property)?->id)->toBe($event->id)->and($event->status())->toBe('live');
    $guest = visitor($this->property);
    $event->recordAttendance($guest);
    expect($event->attendees()->first()->pivot->days)->toBe(['2026-12-29']);

    $this->travelTo('2026-12-29 21:01:00');
    expect(Event::runningAt($this->property))->toBeNull()->and($event->status())->toBe('past');
});

it('keeps the visitor log by the Kenyan day', function () {
    Setting::setValue('visitor_log_enabled', '1');
    $this->property->update(['visitor_log' => true]);
    foreach (['Late' => '2026-12-28 20:30:00', 'Early' => '2026-12-28 21:30:00'] as $name => $at) {
        VisitorVisit::create(['property_id' => $this->property->id, 'name' => $name, 'visiting' => 'Reception', 'arrived_at' => $at]);
    }
    $this->travelTo('2026-12-28 22:00:00'); // 1:00 on the 29th in Kenya

    $this->actingAs($this->host)->get(route('host.visitors.index'))
        ->assertInertia(fn (Page $page) => $page->has('visits', 1)->where('visits.0.name', 'Early')->where('filters.date', '2026-12-29')->where('isToday', true));
});

it('keeps a stop until the guest ticks the box again', function () {
    $guest = visitor($this->property);
    app(OptOutService::class)->handle('whatsapp', $guest->phone, 'STOP');
    $again = fn (array $extra = []) => app(GuestCaptureService::class)->capture($this->property, ['first_name' => 'Amina', 'phone' => '0712345678'] + $extra, 'I agree');

    $again();
    expect($guest->fresh()->opted_out_at)->not->toBeNull()->and($guest->fresh()->marketing_opt_in)->toBeFalse();

    // The host can't tick it for them.
    $this->actingAs($this->host)->post(route('host.guests.store'), [
        'property_id' => $this->property->id, 'first_name' => 'Amina', 'phone' => '0712345678', 'contact_consent' => true, 'marketing_opt_in' => true,
    ])->assertSessionHasNoErrors();
    expect($guest->fresh()->marketing_opt_in)->toBeFalse()->and($guest->fresh()->opted_out_at)->not->toBeNull();

    $again(['marketing_opt_in' => true]);
    expect($guest->fresh()->opted_out_at)->toBeNull()->and($guest->fresh()->marketing_opt_in)->toBeTrue();
});

it('shows how many left after a campaign', function () {
    [$first, $second] = [draft($this->host, ['total_sent' => 4]), draft($this->host, ['total_sent' => 4])];
    foreach (range(1, 4) as $n) {
        $guest = visitor($this->property, ['phone' => "+25471234560{$n}", 'email' => "g{$n}@example.com", 'opted_out_at' => $n === 1 ? now()->addHour() : null]);
        $first->recipients()->create(['guest_id' => $guest->id]);
        $second->recipients()->create(['guest_id' => $guest->id]);
    }

    // Counted once, on the last campaign they were sent.
    $rate = fn ($campaign) => $this->actingAs($this->host)->get(route('host.marketing.analytics', $campaign->id))->viewData('page')['props']['summary']['unsubscribes'];
    expect($rate($first))->toBe('0%')->and($rate($second))->toBe('25%');
});

it('keeps sent links working after the campaign is edited', function () {
    $campaign = draft($this->host);
    $old = $campaign->recipients()->create(['guest_id' => visitor($this->property)->id]); // sent before links were kept
    $campaign->update(['content' => 'Now https://example.com/two and https://example.com/three']);
    $new = $campaign->recipients()->create(['guest_id' => visitor($this->property, ['phone' => '+254712345670', 'email' => 'b@example.com'])->id]);
    (new CampaignEmail($campaign, $new->guest, $new))->render();
    $campaign->update(['content' => 'No links now', 'type' => 'sms']);

    $this->get(route('campaigns.click', ['token' => $old->token, 'n' => 0]))->assertRedirect('https://example.com/one');
    $this->get(route('campaigns.click', ['token' => $new->token, 'n' => 1]))->assertRedirect('https://example.com/three');
    $this->get(route('campaigns.click', ['token' => $new->token, 'n' => 2]))->assertNotFound();
});

it('marks each server message once, so the page can show it once', function () {
    $campaign = draft($this->host, ['type' => 'whatsapp']);
    $flash = fn () => $this->actingAs($this->host)->get(route('host.marketing.index'))->viewData('page')['props']['flash'];

    $this->actingAs($this->host)->post(route('host.marketing.activate', $campaign->id));
    $said = $flash();
    expect($said['key'])->not->toBeNull()->and($said['error'])->toContain('Not launched');
    expect($flash()['key'])->toBeNull();
});
