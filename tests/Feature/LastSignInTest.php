<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

it('records when someone signs in with their password', function () {
    $user = User::factory()->host()->create(['password' => 'a-long-password', 'updated_at' => now()->subYear()]);
    $changed = $user->fresh()->updated_at;

    $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors();
    expect($user->fresh()->last_login)->toBeNull();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'a-long-password']);

    expect($user->fresh()->last_login->isToday())->toBeTrue()
        ->and($user->fresh()->updated_at->eq($changed))->toBeTrue();
});

it('waits for the code when two-step sign-in is on', function () {
    $secret = (new Google2FA)->generateSecretKey();
    $user = User::factory()->host()->create([
        'password' => 'a-long-password',
        'two_factor_enabled' => true,
        'two_factor_secret' => $secret,
        'two_factor_recovery_codes' => [],
        'two_factor_confirmed_at' => now(),
    ]);

    $this->post(route('login'), ['email' => $user->email, 'password' => 'a-long-password'])
        ->assertRedirect(route('two-factor.challenge'));
    expect($user->fresh()->last_login)->toBeNull();

    $this->post(route('two-factor.verify'), ['code' => (new Google2FA)->getCurrentOtp($secret)]);
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login)->not->toBeNull();
});
