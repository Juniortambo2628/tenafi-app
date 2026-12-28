<?php

use App\Http\Middleware\AdminTwoFactor;
use App\Models\Setting;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

const HAS_TWO_FACTOR = ['two_factor_enabled' => true, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_recovery_codes' => ['AAAAA11111'], 'two_factor_confirmed_at' => '2027-01-01 00:00:00'];

function anAdmin(array $with = []): User
{
    return User::factory()->create(['role' => 'admin', ...$with]);
}

function requireIt(): void
{
    Setting::setValue(AdminTwoFactor::SETTING, '1', 'security');
}

it('starts off: an admin without two-factor uses everything', function () {
    $this->actingAs(anAdmin())->get(route('admin.settings.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('adminTwoFactor.on', false)->where('adminTwoFactor.ready', false));
});

it('sends an admin without it to set it up, whatever they open or save', function () {
    requireIt();
    $this->actingAs($admin = anAdmin());
    $setUp = route('profile.edit', ['view' => 'two-factor']);

    foreach (['admin.dashboard', 'admin.users.index', 'host.guests.index', 'dashboard', 'profile.notifications'] as $name) {
        $this->get(route($name))->assertRedirect($setUp);
    }
    $this->post(route('admin.settings.update'), ['settings' => ['site_name' => 'Changed']])->assertRedirect($setUp);
    $this->patch(route('profile.update'), ['first_name' => 'Changed', 'email' => 'other@example.com'])->assertRedirect($setUp);
    expect(Setting::getValue('site_name'))->not->toBe('Changed')->and($admin->refresh()->email)->not->toBe('other@example.com');
    $this->getJson(route('admin.search'))->assertForbidden();

    // Public pages, the set-up page and signing out stay open.
    $this->get('/up')->assertOk();
    $this->get($setUp)->assertOk()->assertInertia(fn ($page) => $page->where('twoFactorRequired', true)->where('twoFactorEnabled', false));
    $this->post(route('logout'))->assertRedirect('/');
});

it('lets them in once a code has proved it', function () {
    requireIt();
    $this->actingAs(anAdmin());
    $secret = null;
    $this->get(route('profile.edit'))->assertInertia(function ($page) use (&$secret) {
        $secret = $page->toArray()['props']['twoFactorSecret'];
    });
    $this->post(route('profile.two-factor.confirm'), ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHasNoErrors();

    $this->get(route('admin.dashboard'))->assertOk();
});

it('doesn’t ask hosts or staff', function () {
    requireIt();
    $this->actingAs(User::factory()->host()->create())->get(route('host.guests.index'))->assertOk();
});

it('can’t be turned off on an admin’s account while it is required', function () {
    $this->actingAs($admin = anAdmin(HAS_TWO_FACTOR));
    requireIt();
    $this->post(route('profile.two-factor.disable'))->assertSessionHasErrors('two_factor');
    expect($admin->refresh()->hasTwoFactor())->toBeTrue();

    Setting::setValue(AdminTwoFactor::SETTING, '0', 'security');
    $this->post(route('profile.two-factor.disable'))->assertSessionHasNoErrors();
    expect($admin->refresh()->hasTwoFactor())->toBeFalse();
});

it('is switched on only by an admin who has it, so nobody is shut out', function () {
    $this->actingAs(anAdmin())->post(route('admin.settings.admin-two-factor'), ['on' => true])->assertSessionHas('error');
    expect(AdminTwoFactor::required())->toBeFalse();

    $this->actingAs(anAdmin(HAS_TWO_FACTOR))->post(route('admin.settings.admin-two-factor'), ['on' => true])->assertSessionHas('success');
    expect(AdminTwoFactor::required())->toBeTrue();
    $this->get(route('admin.settings.index'))->assertInertia(fn ($page) => $page->where('adminTwoFactor.on', true)->has('adminTwoFactor.admins', 2));

    $this->post(route('admin.settings.admin-two-factor'), ['on' => false])->assertSessionHas('success');
    expect(AdminTwoFactor::required())->toBeFalse();

    $this->actingAs(User::factory()->host()->create(HAS_TWO_FACTOR))->post(route('admin.settings.admin-two-factor'), ['on' => true])->assertForbidden();
    expect(AdminTwoFactor::required())->toBeFalse();
});

it('can’t be changed through the general settings form', function () {
    requireIt();
    $this->actingAs(anAdmin(HAS_TWO_FACTOR))->post(route('admin.settings.update'), ['settings' => [AdminTwoFactor::SETTING => '0']])->assertSessionHasErrors();
    expect(AdminTwoFactor::required())->toBeTrue();
});

it('is reset from the server for someone who lost their phone and codes', function () {
    $admin = anAdmin(HAS_TWO_FACTOR);
    $ask = "Turn two-factor sign-in off for {$admin->email} (admin)? Only do this once you know it's them asking.";

    $this->artisan('tenafi:reset-two-factor', ['email' => 'nobody@example.com'])->assertFailed();
    $this->artisan('tenafi:reset-two-factor', ['email' => $admin->email])->expectsConfirmation($ask, 'no')->assertFailed();
    expect($admin->refresh()->hasTwoFactor())->toBeTrue();
    $this->artisan('tenafi:reset-two-factor', ['email' => $admin->email])->expectsConfirmation($ask, 'yes')->assertSuccessful();
    expect($admin->refresh()->two_factor_enabled)->toBeFalse()->and($admin->two_factor_secret)->toBeNull();
});
