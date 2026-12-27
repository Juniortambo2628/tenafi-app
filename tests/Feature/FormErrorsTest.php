<?php

use App\Models\User;

/** What Inertia sends with a form: AJAX, but asking for a page. */
const INERTIA_FORM = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'];

it('takes a form with a mistake back to the page with the errors, not a 422', function () {
    $user = User::factory()->host()->create();

    $this->actingAs($user)->from(route('profile.edit'))
        ->patch(route('profile.update'), ['first_name' => '', 'last_name' => 'Name', 'email' => 'not-an-email'], INERTIA_FORM)
        ->assertStatus(303)
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors(['first_name', 'email']);

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertInertia(fn ($page) => $page->has('errors.first_name')->has('errors.email'));
});

it('shows a wrong sign-in on the sign-in form', function () {
    $this->from(route('login'))->post(route('login'), ['email' => 'nobody@example.com', 'password' => 'wrong'], INERTIA_FORM)
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
});

it('never keeps a typed password in the session', function () {
    $user = User::factory()->host()->create();

    $this->actingAs($user)->from(route('profile.edit'))
        ->put(route('password.update'), ['current_password' => 'wrong-one', 'password' => 'new-one', 'password_confirmation' => 'other'], INERTIA_FORM)
        ->assertSessionHasErrors('current_password');

    expect(session()->getOldInput())->not->toHaveKeys(['current_password', 'password', 'password_confirmation']);
});

it('still answers other AJAX requests with a 422 and the errors', function () {
    $this->post(route('signups.store'), ['firstName' => ''], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
});

it('takes someone whose session has ended to the sign-in page', function () {
    $this->patch(route('profile.update'), ['first_name' => 'A'], INERTIA_FORM)->assertRedirect(route('login'));
});
