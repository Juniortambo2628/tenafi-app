<?php

use App\Models\Setting;
use App\Models\User;

beforeEach(fn () => Setting::setValue('maintenance_mode', '1', 'general', 'boolean'));

it('shows visitors the maintenance page', function (string $path) {
    $this->get($path)->assertStatus(503)->assertHeader('Retry-After')->assertSee('Back Soon');
})->with(['/', '/hosts', '/pricing', '/register', '/g/login']);

it('shows signed-in hosts the maintenance page', function () {
    $this->actingAs(User::factory()->host()->create())->get('/host/dashboard')->assertStatus(503);
});

it('lets admins use the site and turn it off again', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/')->assertOk();
    $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk();
    $this->actingAs($admin)->post(route('admin.settings.update'), ['settings' => ['maintenance_mode' => '0']])->assertRedirect();

    auth()->logout();
    $this->get('/')->assertOk();
});

it('keeps sign-in open', function (string $path) {
    $this->get($path)->assertOk();
})->with(['/login', '/forgot-password']);

it('lets an admin sign in while it is on', function () {
    $admin = User::factory()->admin()->create();

    $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($admin);
});

it('never closes the WiFi page, message webhooks or payment results', function () {
    expect($this->get('/portal')->status())->not->toBe(503);
    expect($this->get('/guest/s/default/?id=aa:bb:cc:dd:ee:ff')->status())->not->toBe(503);
    expect($this->postJson('/api/mpesa/callback/unknown', [])->status())->not->toBe(503);
    expect($this->postJson('/api/mpesa/extras/callback/unknown', [])->status())->not->toBe(503);
    expect($this->postJson('/api/sms/inbound', [])->status())->not->toBe(503);
});

it('reloads a page that is already open in the app', function () {
    $this->actingAs(User::factory()->host()->create())
        ->get('/host/dashboard', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/host/dashboard'));
});

it('answers requests for data with JSON', function () {
    $this->postJson('/api/signups', [])->assertStatus(503)->assertJsonStructure(['message']);
});

it('turns off a switch left on from before it worked', function () {
    (require database_path('migrations/2026_12_24_000001_maintenance_mode_starts_off.php'))->up();

    expect(Setting::getValue('maintenance_mode'))->toBeFalse();
    $this->get('/')->assertOk();
});

it('leaves the site open while it is off', function () {
    Setting::setValue('maintenance_mode', '0', 'general', 'boolean');

    $this->get('/')->assertOk();
});
