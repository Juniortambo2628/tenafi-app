<?php

use App\Models\Registration;
use App\Models\User;
use App\Services\SignupConversionService;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

// A sign-up is a form someone filled in; a user is an account. A sign-up has an
// account only when one is linked to it, whatever its status column says.

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->admin()->create();
    $this->signup = fn (array $attributes = []) => Registration::factory()->create(['type' => 'host', 'status' => 'active', 'phone' => null, ...$attributes]);
});

test('sign-ups are waiting, have an account or are closed, counted across every page', function () {
    foreach (range(1, 16) as $i) {
        ($this->signup)();
    }
    ($this->signup)(['status' => 'converted']); // marked by hand, before that was stopped
    ($this->signup)(['status' => 'converted', 'user_id' => User::factory()->host()->create()->id]);
    ($this->signup)(['status' => 'inactive', 'type' => 'business']);

    $this->actingAs($this->admin)->get(route('admin.registrations.index'))
        ->assertInertia(fn (Assert $page) => $page->has('registrations.data', 15)
            ->where('counts', ['all' => 19, 'waiting' => 17, 'account' => 1, 'closed' => 1]));
    $this->get(route('admin.registrations.index', ['stage' => 'account']))
        ->assertInertia(fn (Assert $page) => $page->has('registrations.data', 1)
            ->where('registrations.data.0.stage', 'account')->has('registrations.data.0.user.email'));
    $this->get(route('admin.registrations.index', ['type' => 'business']))
        ->assertInertia(fn (Assert $page) => $page->has('registrations.data', 1)->where('counts.waiting', 0)->where('counts.closed', 1));
    $this->get(route('admin.users.index'))->assertInertia(fn (Assert $page) => $page->where('stats.signups_waiting', 17));
    $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.pendingApprovals', 17));
});

test('the search looks through every sign-up', function () {
    ($this->signup)(['business_name' => 'Kilifi Cottages', 'created_at' => now()->subYear()]);
    ($this->signup)(['business_name' => 'Other']);

    $this->actingAs($this->admin)->get(route('admin.registrations.index', ['search' => 'kilifi']))
        ->assertInertia(fn (Assert $page) => $page->has('registrations.data', 1)->where('registrations.data.0.business_name', 'Kilifi Cottages'));
});

test('nobody marks a sign-up as having an account without one', function () {
    $signup = ($this->signup)();

    $this->actingAs($this->admin)->put(route('admin.registrations.update', $signup), ['status' => 'converted'])->assertSessionHasErrors('status');

    expect($signup->fresh()->stage())->toBe('waiting');
});

test('someone who made their own login shows as having one, and is set up as a host', function () {
    $login = User::factory()->create(['role' => 'guest', 'email' => 'amina@example.com', 'phone_number' => null]);
    $signup = ($this->signup)(['email' => 'Amina@example.com', 'phone' => '0712345678', 'answers' => ['plan' => 'growth']]);

    $this->actingAs($this->admin)->get(route('admin.registrations.index'))
        ->assertInertia(fn (Assert $page) => $page->where('registrations.data.0.has_login', true)->where('registrations.data.0.stage', 'waiting'));

    app(SignupConversionService::class)->convert($signup, ['email']);

    expect($signup->fresh()->user_id)->toBe($login->id)->and($signup->fresh()->stage())->toBe('account');
    expect($login->fresh())->role->toBe('host')->billing_plan->toBe('growth')->phone_number->toBe('+254712345678');
});

test('setting someone up never changes an admin or takes a number another account uses', function () {
    User::factory()->host()->create(['phone_number' => '+254712345678', 'email' => 'other@example.com']);
    $login = User::factory()->create(['role' => 'guest', 'email' => 'amina@example.com', 'phone_number' => null]);
    app(SignupConversionService::class)->convert(($this->signup)(['email' => $this->admin->email]), []);

    expect($this->admin->fresh()->role)->toBe('admin');

    $signup = ($this->signup)(['email' => 'amina@example.com', 'phone' => '0712345678', 'user_id' => null]);
    app(SignupConversionService::class)->convert($signup, []);

    expect($login->fresh()->phone_number)->not->toBe('+254712345678');
});

test('deleting an account closes its sign-up instead of putting it back in the queue', function () {
    $user = User::factory()->host()->create();
    $signup = ($this->signup)(['status' => 'converted', 'user_id' => $user->id]);

    $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user));

    expect($signup->fresh())->user_id->toBeNull()->and($signup->fresh()->stage())->toBe('closed');
});

test('the name and place someone was never asked for can be added, and start their first property', function () {
    $signup = ($this->signup)(['first_name' => 'Martin', 'business_name' => null, 'location' => null, 'property_type' => 'entire_place']);

    $this->actingAs($this->admin)->put(route('admin.registrations.update', $signup), [
        'first_name' => 'Martin', 'business_name' => 'Example Cottages', 'location' => 'Malindi',
    ])->assertSessionHasNoErrors();
    $user = app(SignupConversionService::class)->convert($signup->fresh(), [])['user'];

    expect($user->properties()->sole())->name->toBe('Example Cottages')->address->toBe('Malindi');
});
