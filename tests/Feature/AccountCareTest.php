<?php

use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Rules\NotACommonPassword;
use App\Services\SignupConversionService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

const NEW_PASSWORD = ['password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'];

function invitationLink(User $user): string
{
    Mail::fake();
    app(SignupConversionService::class)->invite($user, ['email']);

    return Mail::sent(UserInvitationMail::class)->last()->actionUrl;
}

it('lets an invitation be used once', function () {
    $user = User::factory()->unverified()->create(['role' => 'host']);
    $link = invitationLink($user);

    $this->get($link)->assertOk();
    $this->post($link, NEW_PASSWORD)->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    auth()->logout();
    $password = $user->fresh()->password;

    $this->get($link)->assertRedirect(route('login'))->assertSessionHas('status');
    $this->post($link, ['password' => 'Another-One-88', 'password_confirmation' => 'Another-One-88'])->assertRedirect(route('login'));

    $this->assertGuest();
    expect($user->fresh()->password)->toBe($password);
});

it('sends a working invitation again after the first was used', function () {
    $user = User::factory()->create(['role' => 'host']);
    $this->post(invitationLink($user), NEW_PASSWORD);
    auth()->logout();

    $this->get(invitationLink($user->fresh()))->assertOk();
});

it('keeps invitations already sent working until the account is set up', function () {
    $user = User::factory()->unverified()->create(['role' => 'host']);
    $link = URL::temporarySignedRoute('invitation.show', now()->addDay(), ['user' => $user->id]);

    $this->get($link)->assertOk();
    $this->post($link, NEW_PASSWORD)->assertRedirect(route('dashboard'));
    auth()->logout();

    $this->get($link)->assertRedirect(route('login'));
});

it('asks for the two-step code after an invitation', function () {
    $user = User::factory()->create(['role' => 'host', 'two_factor_enabled' => true]);

    $this->post(invitationLink($user), NEW_PASSWORD)->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
    expect(session('2fa_user_id'))->toBe($user->id);
});

it('always keeps an admin', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->put(route('admin.users.update', $admin), ['role' => 'host'])->assertSessionHas('error');
    $this->actingAs($admin)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('password');
    expect($admin->fresh()?->role)->toBe('admin');

    User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->put(route('admin.users.update', $admin), ['role' => 'host']);
    expect($admin->fresh()->role)->toBe('host');
});

it('turns down short and well-known passwords', function (string $password) {
    $this->actingAs(User::factory()->host()->create())->put(route('password.update'), [
        'current_password' => 'password', 'password' => $password, 'password_confirmation' => $password,
    ])->assertSessionHasErrors('password');
})->with(['password', 'Password123!', 'P@ssw0rd2026', 'aaaaaaaaaaaa', '1234567890', 'Welcome2026!', 'TenaFi-2026', 'Short-7']);

it('takes a password of their own', function (string $password) {
    expect(NotACommonPassword::isCommon($password))->toBeFalse();
})->with(['Mango-Ladder-47', 'Karibu-2026!', 'blue kettle by the door', '7302918465']);

it('answers with a plain message when something breaks', function () {
    Route::get('/api/__test/{what}', fn (string $what) => match ($what) {
        'broken' => throw new RuntimeException('SQLSTATE at /home/app/secret.php'),
        'missing' => User::findOrFail(999),
        'refused' => abort(403, 'Ask the owner for access.'),
    });

    foreach (['broken' => 500, 'missing' => 404] as $what => $status) {
        $body = $this->getJson("/api/__test/{$what}")->assertStatus($status)->getContent();
        expect($body)->not->toContain('SQLSTATE')->not->toContain('App')->not->toContain('home');
    }
    $this->getJson('/api/__test/refused')->assertForbidden()->assertJson(['message' => 'Ask the owner for access.']);
});
