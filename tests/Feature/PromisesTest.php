<?php

use App\Models\Amenity;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Property;
use App\Models\User;
use App\Services\CampaignAutomation;
use App\Services\MonthlyReportService;
use App\Services\PropertyStats;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;

/** What the site says an account does, it does. */
beforeEach(function () {
    Mail::fake();
    Queue::fake();
    $this->travelTo('2027-01-12 09:00:00'); // noon in Kenya
    $this->host = User::factory()->host()->create();
    $this->property = Property::factory()->create(['user_id' => $this->host->id, 'name' => 'The Loft']);
});

function campaignOn(User $host, string $trigger, string $delay = 'Instant'): Campaign
{
    $campaign = Campaign::create(['user_id' => $host->id, 'name' => $trigger, 'type' => 'email', 'content' => 'Hi', 'status' => 'draft', 'trigger_event' => $trigger, 'trigger_delay' => $delay]);
    app(CampaignAutomation::class)->activate($campaign);

    return $campaign;
}

function toldBy(Campaign $campaign): array
{
    test()->artisan('campaigns:run');

    return CampaignRecipient::where('campaign_id', $campaign->id)->pluck('guest_id')->all();
}

/* The guest list, to take away */

it('gives the owner their whole guest list, and nobody else\'s', function () {
    Guest::factory()->create(['property_id' => $this->property->id, 'first_name' => 'Wanjiru', 'phone' => '+254712345678', 'marketing_opt_in' => true, 'check_in' => '2027-01-20']);
    Guest::factory()->create(['property_id' => $this->property->id, 'first_name' => '=HYPERLINK("https://example.com")']);
    Guest::factory()->create(['first_name' => 'Elsewhere']);

    $csv = $this->actingAs($this->host)->get(route('host.guests.export'))->assertOk()->assertDownload('guests-2027-01-12.csv')->streamedContent();

    expect($csv)->toContain('Wanjiru')->toContain('+254712345678')->toContain('The Loft')->toContain('2027-01-20')
        ->toContain("'=HYPERLINK")->not->toContain('Elsewhere')
        ->and(substr_count(trim($csv), "\n"))->toBe(2);
});

it('keeps the export to the account owner', function () {
    $manager = User::factory()->host()->create(['team_owner_id' => $this->host->id, 'team_role' => 'manager']);
    $this->actingAs($manager)->get(route('host.guests.export'))->assertForbidden();
    auth()->logout();
    $this->get(route('host.guests.export'))->assertRedirect(route('login'));
});

/* A stay's dates, by hand */

it('lets a host add a stay, which sets off its messages and the occupancy', function () {
    $campaign = campaignOn($this->host, CampaignAutomation::BEFORE_ARRIVAL);
    $new = ['property_id' => $this->property->id, 'first_name' => 'Brian', 'email' => 'brian@example.com', 'contact_consent' => true, 'marketing_opt_in' => true];
    $this->actingAs($this->host)->post(route('host.guests.store'), $new + ['check_in' => '2027-01-14', 'check_out' => '2027-01-13'])->assertSessionHasErrors('check_out');
    $this->post(route('host.guests.store'), $new + ['check_out' => '2027-01-13'])->assertSessionHasErrors('check_in');
    $this->post(route('host.guests.store'), $new + ['check_in' => '2027-01-14', 'check_out' => '2027-01-17'])->assertSessionHasNoErrors();
    $guest = Guest::sole();
    expect($guest->check_in->toDateString())->toBe('2027-01-14')->and(toldBy($campaign))->toBe([]);

    $this->travelTo('2027-01-13 12:00:00');
    expect(toldBy($campaign))->toBe([$guest->id]);

    $this->travelTo('2027-01-20 12:00:00');
    expect(app(PropertyStats::class)->occupancy([$this->property->id]))->toBe(10); // 3 nights of 30
});

it('changes and clears a stay on the guest\'s page', function () {
    $guest = Guest::factory()->create(['property_id' => $this->property->id]);
    $save = fn (array $dates) => $this->actingAs($this->host)->put(route('host.guests.update', $guest), $dates);

    $save(['check_in' => '2027-02-01', 'check_out' => '2027-02-04'])->assertSessionHasNoErrors();
    expect($guest->fresh()->check_out->toDateString())->toBe('2027-02-04');
    $save(['first_name' => 'Amina'])->assertSessionHasNoErrors();
    expect($guest->fresh()->check_out)->not->toBeNull();
    $save(['check_in' => null, 'check_out' => null])->assertSessionHasNoErrors();
    expect($guest->fresh()->check_in)->toBeNull();
});

it('tells nobody about an arrival or a check-out that has been and gone', function () {
    $arrival = campaignOn($this->host, CampaignAutomation::BEFORE_ARRIVAL);
    $checkout = campaignOn($this->host, CampaignAutomation::CHECKOUT_DAY);
    $this->travelTo('2027-01-28 12:00:00');
    Guest::factory()->create(['property_id' => $this->property->id, 'email' => 'late@example.com', 'marketing_opt_in' => true, 'check_in' => '2027-01-18', 'check_out' => '2027-01-20']);

    expect(toldBy($arrival))->toBe([])->and(toldBy($checkout))->toBe([]);
});

/* Not seen for 60 days */

it('misses each guest once, on their 60th day away', function () {
    $guest = fn (int $daysAgo, array $with = []) => Guest::factory()->create(['property_id' => $this->property->id, 'email' => fake()->unique()->safeEmail(), 'marketing_opt_in' => true, 'last_connected' => now()->subDays($daysAgo), ...$with]);
    $longGone = $guest(200);
    $soon = $guest(58);
    $booked = $guest(58, ['check_in' => '2027-01-30', 'check_out' => '2027-02-02']);
    $regular = $guest(3);
    $campaign = campaignOn($this->host, CampaignAutomation::NOT_SEEN);

    expect(toldBy($campaign))->toBe([]);
    $this->travel(3)->days();
    expect(toldBy($campaign))->toBe([$soon->id]);
    $this->travel(1)->days();
    expect(toldBy($campaign))->toBe([$soon->id]);
});

it('offers arrival and check-out messages to rentals only', function (string $type, int $triggers) {
    $this->host->update(['account_type' => $type]);
    $this->actingAs($this->host)->get(route('host.marketing.index'))->assertInertia(fn (Page $page) => $page->has('triggers', $triggers));
})->with([['host', 4], ['business', 2]]);

it('saves a 60-day campaign', function () {
    $this->actingAs($this->host)->post(route('host.marketing.store'), ['name' => 'We miss you', 'type' => 'email', 'content' => 'Come back', 'trigger_event' => 'Not Seen for 60 Days'])->assertSessionHasNoErrors();
    expect(Campaign::sole()->trigger_event)->toBe(CampaignAutomation::NOT_SEEN);
});

/* Birthdays */

it('sends rentals\' guests their birthday treat', function () {
    $this->property->update(['birthday_offer' => 'Happy birthday {guest_name}!']);
    Guest::factory()->create(['property_id' => $this->property->id, 'phone' => null, 'email' => 'b@example.com', 'birthday' => '01-12', 'marketing_opt_in' => true]);

    $this->artisan('birthdays:send')->expectsOutput('Birthday treats sent: 1');
    $this->actingAs($this->host)->get(route('host.properties.edit', $this->property))->assertInertia(fn (Page $page) => $page->where('asksBirthday', false));
});

/* The monthly report */

it('reports the extras sold last month', function () {
    $sell = fn (array $with) => Order::create(['guest_id' => Guest::factory()->create(['property_id' => $this->property->id])->id, 'property_id' => $this->property->id,
        'amenity_id' => Amenity::factory()->create(['property_id' => $this->property->id])->id, 'total' => 2000, 'status' => 'pending', ...$with]);
    $sell(['payment_status' => 'paid', 'paid_at' => '2026-12-10 10:00:00']);
    $sell(['payment_status' => 'paid', 'paid_at' => '2027-01-05 10:00:00']);
    $sell(['payment_status' => 'failed'])->forceFill(['created_at' => '2026-12-11 10:00:00'])->save();
    $sell(['payment_status' => 'unpaid', 'status' => 'fulfilled', 'total' => 1500])->forceFill(['created_at' => '2026-12-31 20:59:00'])->save();
    $sell(['payment_status' => 'unpaid', 'status' => 'fulfilled'])->forceFill(['created_at' => '2026-12-31 21:30:00'])->save(); // January in Kenya

    $reports = app(MonthlyReportService::class);
    $report = $reports->build($this->host, now()->subMonthNoOverflow());

    expect($report['extras_sold'])->toBe(2)->and($report['extras_kes'])->toBe(3500.0)
        ->and($reports->summary($this->host, $report))->toContain('2 extras sold (KES 3,500)');
});

/* Reviews, the same day */

it('starts a business on three hours and a rental on a day', function (string $type, int $hours) {
    $host = User::factory()->host()->create(['account_type' => $type]);
    $this->actingAs($host)->post(route('host.properties.store'), ['name' => 'Kahawa House', 'address' => 'Westlands', 'review_requests_enabled' => true, 'review_url' => 'https://g.page/r/kahawa/review'])->assertSessionHasNoErrors();
    $property = $host->properties()->sole()->fresh();
    expect($property->review_request_delay_hours)->toBe($hours)->and($property->review_requests_enabled)->toBeTrue();
})->with([['business', 3], ['host', 24]]);

it('moves businesses that never switched reviews on to three hours, and no one else', function () {
    $this->host->update(['account_type' => 'business']);
    $untouched = $this->property;
    $untouched->update(['review_request_delay_hours' => 24, 'review_requests_enabled' => false]);
    $inUse = Property::factory()->create(['user_id' => $this->host->id, 'review_requests_enabled' => true, 'review_url' => 'https://g.page/r/x/review', 'review_request_delay_hours' => 24]);
    $rental = Property::factory()->create(['review_requests_enabled' => false, 'review_request_delay_hours' => 24]);

    (require database_path('migrations/2026_12_30_000003_same_day_review_requests_for_businesses.php'))->up();

    expect($untouched->fresh()->review_request_delay_hours)->toBe(3)
        ->and($inUse->fresh()->review_request_delay_hours)->toBe(24)
        ->and($rental->fresh()->review_request_delay_hours)->toBe(24);
});

it('asks for reviews in the daytime only', function (string $utc, bool $runs) {
    $this->travelTo($utc);
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'reviews:send'));
    expect($event->isDue(app()))->toBe($runs);
})->with([['2027-01-12 03:00:00', false], ['2027-01-12 06:00:00', true], ['2027-01-12 17:00:00', true], ['2027-01-12 19:00:00', false]]);
