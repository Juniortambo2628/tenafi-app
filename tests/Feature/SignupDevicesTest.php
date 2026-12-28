<?php

use App\Models\LandingContent;
use App\Models\Registration;
use Illuminate\Support\Facades\Mail;

function deviceSignup(array $overrides = []): array
{
    return array_merge([
        'type' => 'business',
        'firstName' => 'Otieno',
        'phone' => '+254 722 000 111',
        'businessName' => 'Kahawa House',
        'plan' => 'starter',
        'consent' => true,
    ], $overrides);
}

function signupFields(string $slug): LandingContent
{
    return LandingContent::whereHas('section', fn ($q) => $q->where('section_key', 'signup')->whereHas('page', fn ($p) => $p->where('slug', $slug)))
        ->where('content_key', 'steps.1.fields')->firstOrFail();
}

it('asks which device just before the plan, with no "how to pay" (it is bought once), on both sign-up forms', function (string $slug) {
    $fields = collect(json_decode(signupFields($slug)->value, true));
    $keys = $fields->pluck('key')->all();

    expect(array_slice($keys, array_search('device', $keys, true), 2))->toBe(['device', 'plan'])
        ->and($keys)->not->toContain('devicePayment')
        // Free is a plan you can start on.
        ->and($fields->firstWhere('key', 'plan')['options'])->toContain('free|Free');
})->with(['hosts', 'business']);

it('stores the device and the plan', function () {
    Mail::fake();

    $this->postJson(route('signups.store'), deviceSignup(['device' => 'pro']))->assertCreated();

    expect(Registration::first()->answers)->toMatchArray(['device' => 'pro', 'plan' => 'starter']);
});

it('leaves the device questions optional, and refuses a device that is not offered', function () {
    Mail::fake();

    $this->postJson(route('signups.store'), deviceSignup())->assertCreated();
    $this->postJson(route('signups.store'), deviceSignup(['device' => 'gold', 'phone' => '+254 733 000 222']))
        ->assertStatus(422)->assertJsonValidationErrors('device');
});

it('gives the sign-up form the device prices from /pricing', function () {
    $this->get('/business')->assertInertia(fn ($page) => $page->where('devices', function ($devices) {
        $prices = collect($devices)->map(fn ($d) => collect($d)->only(['id', 'name', 'price_kes'])->all())->values()->all();

        // Paid once: no monthly add-on is shared any more.
        return $prices === [
            ['id' => 'lite', 'name' => 'TenaFi Lite', 'price_kes' => 25000],
            ['id' => 'pro', 'name' => 'TenaFi Pro', 'price_kes' => 42000],
            ['id' => 'outdoor', 'name' => 'TenaFi Outdoor', 'price_kes' => 48000],
        ] && collect($devices)->every(fn ($d) => ! isset($d['monthly_kes']) && str_starts_with($d['image'], '/images/devices/photos/tenafi-'));
    }));
});
