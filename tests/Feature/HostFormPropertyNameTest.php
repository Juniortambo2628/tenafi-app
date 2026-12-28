<?php

use App\Models\LandingContent;
use App\Models\LandingPage;
use App\Models\Registration;
use Illuminate\Support\Facades\Mail;

function hostFormFields(string $slug = 'hosts'): LandingContent
{
    return LandingContent::where('content_key', 'steps.1.fields')
        ->whereHas('section', fn ($q) => $q->where('section_key', 'signup')->whereHas('page', fn ($p) => $p->where('slug', $slug)))->sole();
}

function hostApplies(array $answers = []): array
{
    return ['type' => 'host', 'firstName' => 'Amina', 'phone' => '+254 722 000 111', 'units' => '1', 'plan' => 'starter', 'consent' => true, ...$answers];
}

beforeEach(fn () => Mail::fake());

test('the rentals form asks for the property name, and keeps it', function () {
    $this->postJson(route('signups.store'), hostApplies(['businessName' => 'Example Cottages']))->assertCreated();

    expect(Registration::sole()->business_name)->toBe('Example Cottages');
});

test('the property name is optional', function () {
    $this->postJson(route('signups.store'), hostApplies())->assertCreated();

    expect(Registration::sole()->business_name)->toBeNull();
});

test('applying again with blanks keeps the name and place already known', function () {
    Registration::factory()->create(['type' => 'host', 'phone' => '+254722000111', 'business_name' => 'Example Cottages', 'location' => 'Malindi', 'units' => '1']);

    $this->postJson(route('signups.store'), hostApplies(['units' => '2-4', 'businessName' => '', 'area' => '']))->assertOk();

    expect(Registration::sole())->business_name->toBe('Example Cottages')->location->toBe('Malindi')->units->toBe('2-4');
});

test('the live form gets the question once, with the admin’s own wording kept', function () {
    $live = collect(json_decode(hostFormFields()->value, true))->reject(fn ($f) => $f['key'] === 'businessName')
        ->map(fn ($f) => $f['key'] === 'units' ? [...$f, 'label' => 'How many homes?'] : $f)->values();
    hostFormFields()->update(['value' => json_encode($live)]);
    $migration = require database_path('migrations/2026_12_28_000001_ask_hosts_for_property_name.php');
    $business = LandingContent::whereHas('section', fn ($q) => $q->where('section_key', 'signup')->whereHas('page', fn ($p) => $p->where('slug', 'business')))->pluck('value', 'content_key');

    $migration->up();
    $migration->up();

    $fields = collect(json_decode(hostFormFields()->value, true));
    expect($fields->pluck('key')->take(3)->all())->toBe(['units', 'businessName', 'area'])
        ->and($fields->where('key', 'businessName'))->toHaveCount(1)
        ->and($fields[0]['label'])->toBe('How many homes?')
        ->and(LandingContent::whereHas('section', fn ($q) => $q->where('section_key', 'signup')->whereHas('page', fn ($p) => $p->where('slug', 'business')))->pluck('value', 'content_key')->all())->toBe($business->all());

    $migration->down();
    expect(collect(json_decode(hostFormFields()->value, true))->pluck('key'))->not->toContain('businessName');
    LandingPage::clearCache();
});
