<?php

use App\Mail\OtpMail;
use App\Models\Guest;
use App\Models\Otp;
use App\Models\Property;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Support\Facades\Mail;

/** Signing in as a guest with a code from an email (GuestOtpController). */
beforeEach(function () {
    Mail::fake();
    $this->guest = Guest::factory()->create([
        'property_id' => Property::factory()->create()->id,
        'email' => 'amina@example.com',
    ]);
    $this->code = fn () => app(OtpService::class)->send('amina@example.com')->code;
    $this->try = fn (string $code, string $email = 'amina@example.com') => $this
        ->post(route('guest.otp.verify'), ['email' => $email, 'code' => $code]);
    $this->wrong = fn (string $code) => $code === '000000' ? '000001' : '000000';
});

it('leaves the role of a host, a staff member or an admin as it is', function (string $role) {
    $user = User::factory()->create(['email' => 'amina@example.com', 'role' => $role]);

    ($this->try)(($this->code)())->assertRedirect(route('login'))->assertSessionHas('status');

    expect($user->fresh()->role)->toBe($role)
        ->and($this->guest->fresh()->user_id)->toBeNull();
    $this->assertGuest();
})->with(['host', 'staff', 'admin']);

it('asks a guest with two-step sign-in for that code too', function () {
    User::factory()->guest()->create(['email' => 'amina@example.com', 'two_factor_enabled' => true]);

    ($this->try)(($this->code)())->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
});

it('stops a code after five wrong tries, until a new one is asked for', function () {
    $code = ($this->code)();
    foreach (range(1, 5) as $try) {
        ($this->try)(($this->wrong)($code))->assertSessionHasErrors('code');
    }

    ($this->try)($code)->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('guest.otp.send'), ['email' => 'amina@example.com']);
    ($this->try)(Otp::latest('id')->first()->code)->assertRedirect(route('guest.portal'));
    $this->assertAuthenticated();
});

it('sends five codes an hour to an address', function () {
    foreach (range(1, 6) as $try) {
        $response = $this->post(route('guest.otp.send'), ['email' => 'Amina@example.com']);
    }

    $response->assertSessionHasErrors('email');
    Mail::assertSent(OtpMail::class, 5);

    $this->travel(61)->minutes();
    $this->post(route('guest.otp.send'), ['email' => 'amina@example.com'])->assertSessionHasNoErrors();
});

it('answers the same whether or not the email is on a list', function () {
    $answers = collect(['amina@example.com', 'nobody@example.com'])->map(function (string $email) {
        $sent = $this->post(route('guest.otp.send'), ['email' => $email])->assertSessionHasNoErrors();
        $message = session('success');
        $tried = ($this->try)('999999', $email)->assertSessionHasErrors('code');

        return [$sent->status(), str_replace(urlencode($email), '', $sent->headers->get('Location')), $message, $tried->status(), session('errors')->first('code')];
    });

    expect($answers[0])->toBe($answers[1]);
    Mail::assertSent(OtpMail::class, 1);
});

it('finds a guest however their email was typed', function () {
    $this->post(route('guest.otp.send'), ['email' => ' Amina@Example.com ']);

    ($this->try)(Otp::sole()->code, 'AMINA@example.com')->assertRedirect(route('guest.portal'));
});
