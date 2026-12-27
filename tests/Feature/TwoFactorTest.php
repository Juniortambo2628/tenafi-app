<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

function twoFactorUser(array $with = []): User
{
    return User::factory()->host()->create([
        'two_factor_enabled' => true,
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
        'two_factor_recovery_codes' => ['AAAAA11111', 'BBBBB22222'],
        'two_factor_confirmed_at' => now(),
        ...$with,
    ]);
}

function passwordStep(User $user): void
{
    test()->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
    test()->assertGuest();
}

it('sets two-factor up with the key on the page, and gives recovery codes', function () {
    $user = User::factory()->host()->create();
    $this->actingAs($user);

    $secret = null;
    $this->get(route('profile.edit'))->assertInertia(function ($page) use (&$secret) {
        $props = $page->toArray()['props'];
        $secret = $props['twoFactorSecret'];
        expect($props['twoFactorEnabled'])->toBeFalse()
            ->and($secret)->toBeString()->not->toBeEmpty()
            ->and($props['twoFactorQrCodeUrl'])->toStartWith('otpauth://totp/')->toContain($secret);
    });
    // The same key after a reload, or a code already scanned would stop working.
    $this->get(route('profile.edit'))->assertInertia(fn ($page) => $page->where('twoFactorSecret', $secret));
    expect(json_encode(session()->all()))->not->toContain($secret);

    $this->post(route('profile.two-factor.confirm'), ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->two_factor_enabled)->toBeTrue()
        ->and($user->two_factor_secret)->toBe($secret)
        ->and($user->two_factor_recovery_codes)->toHaveCount(10);
    $this->get(route('profile.edit'))->assertInertia(fn ($page) => $page
        ->where('twoFactorEnabled', true)->where('twoFactorSecret', null)->has('twoFactorRecoveryCodes', 10));
});

it('stays off after a wrong code, or a code for a key the page made up', function () {
    $user = User::factory()->host()->create();
    $this->actingAs($user)->get(route('profile.edit'));

    $this->post(route('profile.two-factor.confirm'), [
        'code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP'), 'secret' => 'JBSWY3DPEHPK3PXP',
    ])->assertSessionHasErrors('code');

    expect($user->refresh()->two_factor_enabled)->toBeFalse();
});

it('signs in with the password and the code from the app', function () {
    $user = twoFactorUser();
    passwordStep($user);

    $this->post(route('two-factor.verify'), ['code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP')])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('signs in with a recovery code, once', function () {
    $user = twoFactorUser();
    passwordStep($user);
    $this->post(route('two-factor.verify'), ['code' => 'aaaaa-11111'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->two_factor_recovery_codes)->toBe(['BBBBB22222']);

    $this->post(route('logout'));
    passwordStep($user);
    $this->post(route('two-factor.verify'), ['code' => 'AAAAA11111'])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('stops after five wrong codes, even with the right one', function () {
    $user = twoFactorUser();
    passwordStep($user);
    foreach (range(1, 5) as $i) {
        $this->post(route('two-factor.verify'), ['code' => 'WRONG00000'])->assertSessionHasErrors('code');
    }

    $this->post(route('two-factor.verify'), ['code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP')])
        ->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();
});
