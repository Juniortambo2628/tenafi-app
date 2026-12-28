<?php

use App\Mail\SignupAlertMail;
use App\Mail\SignupConfirmationMail;
use App\Mail\TransferUpdateMail;
use App\Mail\UserInvitationMail;
use App\Mail\WaitlistConfirmationMail;
use App\Models\Guest;
use App\Models\Property;
use App\Models\PropertyTransfer;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;
use App\Services\Messaging\Messenger;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Page;

/** Everyone who should have an account can get one, get into it, and get back into it. */
beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->admin()->create(['first_name' => 'Asha', 'last_name' => 'Kamau']);
});

/** What would have gone to a phone. */
function catchTexts(): ArrayObject
{
    $texts = new ArrayObject;
    $messenger = Mockery::mock(Messenger::class);
    $messenger->shouldReceive('canSend')->andReturn(true);
    $messenger->shouldReceive('send')->andReturnUsing(function ($channel, $to, $text) use ($texts) {
        $texts->append(['to' => $to, 'text' => $text]);

        return ['success' => true, 'channel' => 'sms'];
    });
    app()->instance(Messenger::class, $messenger);

    return $texts;
}

function linkIn(string $text): string
{
    preg_match('#https?://\S+#', $text, $m);

    return $m[0];
}

function offerTo(string $email): PropertyTransfer
{
    Setting::setValue('property_transfers_enabled', '1');
    $owner = User::factory()->host()->create();
    $property = Property::factory()->create(['user_id' => $owner->id, 'name' => 'Baobab House']);
    test()->actingAs($owner)->post(route('host.transfers.store'), ['property_id' => $property->id, 'email' => $email, 'password' => 'password'])->assertSessionHasNoErrors();
    auth()->logout();

    return PropertyTransfer::latest('id')->firstOrFail();
}

function transferLink(string $email): string
{
    return Mail::sent(TransferUpdateMail::class, fn ($mail) => $mail->hasTo($email))->last()->button['url'];
}

const NEW_LOGIN = ['first_name' => 'Njeri', 'last_name' => 'Mwangi', 'password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'];

it('sets up a host account from the transfer email, and the property can be accepted', function () {
    $transfer = offerTo('njeri@example.com');
    $link = transferLink('njeri@example.com');

    $this->get($link)->assertInertia(fn (Page $page) => $page->component('Auth/Register')->where('email', 'njeri@example.com')->where('property', 'Baobab House'));
    $this->post($link, [...NEW_LOGIN, 'email' => 'someone-else@example.com', 'role' => 'admin'])->assertRedirect(route('host.transfers.index'));

    $user = User::firstWhere('email', 'njeri@example.com');
    expect($user->role)->toBe('host')->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(User::where('email', 'someone-else@example.com')->exists())->toBeFalse();
    $this->assertAuthenticatedAs($user);
    $this->get(route('host.transfers.index'))->assertInertia(fn (Page $page) => $page->has('incoming', 1));
    $this->post(route('host.transfers.accept', $transfer))->assertSessionHasNoErrors();
    expect($transfer->fresh()->status)->not->toBe('pending');
});

it('turns a guest login into the host account, and never touches any other', function () {
    $guest = User::factory()->create(['role' => 'guest', 'email' => 'guest@example.com']);
    offerTo('guest@example.com');
    $this->post(transferLink('guest@example.com'), NEW_LOGIN)->assertRedirect(route('host.transfers.index'));
    expect($guest->fresh()->role)->toBe('host');
    auth()->logout();

    offerTo($this->admin->email);
    $before = $this->admin->fresh()->password;
    $this->post(transferLink($this->admin->email), NEW_LOGIN)->assertRedirect(route('login'));
    expect($this->admin->fresh()->only('role', 'password'))->toBe(['role' => 'admin', 'password' => $before]);

    // Once set up, the same link doesn't set the password a second time.
    $this->post(transferLink('guest@example.com'), [...NEW_LOGIN, 'password' => 'Kettle-Garden-58', 'password_confirmation' => 'Kettle-Garden-58'])->assertRedirect(route('login'));
    $this->assertGuest();
});

it('closes the link with the offer, and refuses a changed one', function () {
    $transfer = offerTo('njeri@example.com');
    $link = transferLink('njeri@example.com');
    $this->get(str_replace('signature=', 'signature=0', $link))->assertForbidden();

    $transfer->update(['status' => 'cancelled']);
    $this->post($link, NEW_LOGIN)->assertRedirect(route('login'));
    expect(User::where('email', 'njeri@example.com')->exists())->toBeFalse();
});

it('tells someone with only a login what happens next', function () {
    $user = User::factory()->create(['role' => 'guest']);
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn (Page $page) => $page->component('Auth/NotSetUp'));

    Guest::factory()->create(['user_id' => $user->id]);
    $this->get(route('dashboard'))->assertRedirect(route('guest.portal'));
});

it('invites someone an admin adds for seven days, and never checks their email twice', function () {
    $this->actingAs($this->admin)->post(route('admin.users.store'), ['first_name' => 'Wanjiru', 'last_name' => 'Kamau', 'email' => 'Wanjiru@example.com', 'role' => 'host'])
        ->assertSessionHas('success');
    auth()->logout();

    $mail = Mail::sent(UserInvitationMail::class)->last();
    expect($mail->invitedBy)->toBe('Asha Kamau')
        ->and($mail->render())->toContain('works for 7 days')->not->toContain('60 minutes');

    $this->travel(6)->days();
    $this->post($mail->actionUrl, ['password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'])->assertRedirect(route('dashboard'));
    $this->get(route('host.dashboard'))->assertOk();
});

it('adds two people with the same name', function () {
    foreach (['one@example.com', 'two@example.com'] as $email) {
        $this->actingAs($this->admin)->post(route('admin.users.store'), ['first_name' => 'Wanjiru', 'last_name' => 'Kamau', 'email' => $email, 'role' => 'host'])->assertSessionHas('success');
    }
    expect(User::where('first_name', 'Wanjiru')->count())->toBe(2);
});

it('counts a password reset as the email check', function () {
    Notification::fake();
    $user = User::factory()->host()->create(['email_verified_at' => null]);
    $this->post(route('password.email'), ['email' => $user->email]);
    $token = Notification::sent($user, ResetPassword::class)->first()->token;
    $this->post(route('password.store'), ['token' => $token, 'email' => $user->email, 'password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'])->assertRedirect(route('login'));
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('lets an admin add someone with only a phone, and send them a new link', function () {
    $texts = catchTexts();
    $add = fn (array $with) => $this->actingAs($this->admin)->post(route('admin.users.store'), ['first_name' => 'Baraka', 'role' => 'host', ...$with]);

    $add([])->assertSessionHasErrors('email');
    $add(['phone' => '12'])->assertSessionHasErrors('phone');
    $add(['phone' => '0722 000 111'])->assertSessionHasNoErrors();
    $user = User::firstWhere('phone_number', '+254722000111');
    expect($user->email)->toBeNull()->and($texts[0]['to'])->toBe('+254722000111');
    $add(['phone' => '+254722000111'])->assertSessionHasErrors('phone');

    $this->post(route('admin.users.invite', $user))->assertSessionHas('success');
    expect($texts)->toHaveCount(2);
    $this->actingAs(User::factory()->host()->create())->post(route('admin.users.invite', $user))->assertForbidden();
    auth()->logout();

    $this->post(linkIn($texts[1]['text']), ['password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'])->assertRedirect(route('dashboard'));
    auth()->logout();
    $this->post(route('login'), ['email' => '0722 000 111', 'password' => 'Mango-Ladder-47'])->assertRedirect(route('dashboard'));
});

it('lets someone with only a phone save their profile and change their password', function () {
    $user = User::factory()->host()->create(['email' => null, 'email_verified_at' => null, 'phone_number' => '+254722000111']);
    $save = fn (array $with) => $this->actingAs($user)->patch(route('profile.update'), ['first_name' => 'Baraka', 'last_name' => '', 'email' => '', 'phone_number' => '0722 000 111', ...$with]);

    $save([])->assertSessionHasNoErrors();
    expect($user->fresh())->first_name->toBe('Baraka')->email->toBeNull()->phone_number->toBe('+254722000111');
    $this->get(route('host.dashboard'))->assertOk();
    $save(['phone_number' => ''])->assertSessionHasErrors('email');
    $save(['phone_number' => 'none'])->assertSessionHasErrors('phone_number');

    User::factory()->create(['phone_number' => '+254733000222']);
    $save(['phone_number' => '0733 000 222'])->assertSessionHasErrors('phone_number');

    $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'])->assertSessionHasNoErrors()->assertRedirect();
});

it('keeps a number in the shape people sign in with', function () {
    $user = User::factory()->host()->create();
    $this->actingAs($user)->patch(route('profile.update'), ['first_name' => 'Baraka', 'last_name' => 'Otieno', 'email' => $user->email, 'phone_number' => '0722 000 000'])->assertSessionHasNoErrors();
    auth()->logout();
    $this->post(route('login'), ['email' => '0722 000 000', 'password' => 'password'])->assertRedirect(route('dashboard'));
});

it('checks a new email address, by sending the email it says it sent', function () {
    Notification::fake();
    $user = User::factory()->host()->create();
    $this->actingAs($user)->patch(route('profile.update'), ['first_name' => 'Baraka', 'last_name' => 'Otieno', 'email' => 'new@example.com'])->assertSessionHasNoErrors();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('puts numbers saved as they were typed in one shape', function () {
    $typed = User::factory()->create(['phone_number' => '0722 000 000']);
    $taken = User::factory()->create(['phone_number' => '0733 000 222']);
    User::factory()->create(['phone_number' => '+254733000222']);
    $odd = User::factory()->create(['phone_number' => 'ask Jane']);

    (require database_path('migrations/2026_12_30_000001_phone_numbers_in_one_format.php'))->up();

    expect($typed->fresh()->phone_number)->toBe('+254722000000')
        ->and($taken->fresh()->phone_number)->toBe('0733 000 222')
        ->and($odd->fresh()->phone_number)->toBe('ask Jane');
});

it('sends a new password link to a phone, once a minute, saying the same whoever asks', function () {
    $this->withoutDefer();
    $texts = catchTexts();
    $user = User::factory()->host()->create(['email' => null, 'phone_number' => '+254722000111']);

    $this->post(route('password.email'), ['email' => '0722 000 111'])->assertSessionHasNoErrors();
    $said = session('status');
    $this->post(route('password.email'), ['email' => '0722 000 111']);
    expect($texts)->toHaveCount(1)->and($texts[0]['text'])->toContain('lasts an hour');

    $this->post(route('password.email'), ['email' => '0799 999 999'])->assertSessionHas('status', $said);
    $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertSessionHasNoErrors()->assertSessionHas('status', $said);
    $this->post(route('password.email'), ['email' => 'hello'])->assertSessionHasErrors('email');
    expect($texts)->toHaveCount(1);

    $link = linkIn($texts[0]['text']);
    $this->travel(61)->minutes();
    $this->post($link, ['password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'])->assertForbidden();
    $this->travelBack();
    $this->post($link, ['password' => 'Mango-Ladder-47', 'password_confirmation' => 'Mango-Ladder-47'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

/** Someone filling in the sign-up form for a café. */
function applyFor(string $place): void
{
    test()->postJson(route('signups.store'), businessSignupFor($place))->assertSuccessful();
}

function businessSignupFor(string $place): array
{
    return [
        'type' => 'business', 'businessName' => $place, 'businessType' => 'Café', 'locations' => '1 location',
        'area' => 'Kilimani, Nairobi', 'firstName' => 'Achieng', 'lastName' => 'Otieno', 'phone' => '722 000 111',
        'email' => 'achieng@example.com', 'plan' => 'basic', 'consent' => true,
    ];
}

it('puts a closed sign-up back in the queue, and tells the team once a day', function () {
    $this->withoutDefer();
    applyFor('Kahawa Corner');
    $signup = Registration::sole();
    $signup->update(['status' => 'inactive']);
    applyFor('Kahawa Corner');

    expect(Registration::sole()->stage())->toBe('waiting');
    Mail::assertSent(SignupAlertMail::class, 1);

    $this->travel(25)->hours();
    applyFor('Kahawa Corner');
    applyFor('Kahawa Corner');
    Mail::assertSent(SignupAlertMail::class, 2);
    expect(Mail::sent(SignupAlertMail::class)->last()->envelope()->subject)->toStartWith('Signed up again:')
        // They were welcomed the first time.
        ->and(Mail::sent(WaitlistConfirmationMail::class)->count() + Mail::sent(SignupConfirmationMail::class)->count())->toBe(1);
});

it('keeps a second place, and adds it to the account they have', function () {
    applyFor('Kahawa Corner');
    $convert = fn (Registration $signup) => $this->actingAs($this->admin)->post(route('admin.registrations.convert', $signup), ['channels' => ['email']])->assertSessionHas('success');
    $convert(Registration::sole());
    $owner = User::firstWhere('email', 'achieng@example.com');
    $owner->forceFill(['last_login' => now()])->save();

    applyFor('Kahawa Westlands');
    $second = Registration::latest('id')->first();
    expect(Registration::count())->toBe(2)->and($second->stage())->toBe('waiting');

    $convert($second);
    $convert($second->fresh()); // sending the invitation again adds nothing
    expect($owner->properties()->orderBy('id')->pluck('name')->all())->toBe(['Kahawa Corner', 'Kahawa Westlands'])
        ->and(User::where('phone_number', '+254722000111')->count())->toBe(1);
});
