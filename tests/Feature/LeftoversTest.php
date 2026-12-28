<?php

use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;

/** The last tidy-up: the reset email uses its saved wording, no sign-up count in public, and zooming works. */
function resetEmail(User $user): array
{
    test()->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
    $message = collect(app('mailer')->getSymfonyTransport()->messages())->last()->getOriginalMessage();

    return [$message, html_entity_decode($message->getHtmlBody(), ENT_QUOTES)];
}

it('sends the reset email in the wording saved in Settings, with a link that works', function () {
    Setting::setValue('forgot_password_email_heading', 'A new password for {{Name}}');
    Setting::setValue('forgot_password_email_body', '<p>Karibu tena, {{ Name }}. From {{Business Name}}.</p>');
    $user = User::factory()->host()->create(['first_name' => 'Amina', 'last_name' => 'Example', 'email' => 'amina@example.com']);

    [$message, $html] = resetEmail($user);

    expect($message->getTo()[0]->getAddress())->toBe('amina@example.com')
        ->and($message->getSubject())->toContain('Reset your password')
        ->and($html)->toContain('A new password for Amina Example')->toContain('Karibu tena, Amina Example. From TenaFi.')->toContain('60 minutes')
        ->and(preg_match('#href="([^"]*reset-password/[^"]+)"#', $html, $link))->toBe(1);

    $this->get($link[1])->assertOk();
    parse_str(parse_url($link[1], PHP_URL_QUERY), $query);
    $this->post(route('password.store'), ['token' => basename(parse_url($link[1], PHP_URL_PATH)), 'email' => $query['email'], 'password' => 'a-new-long-one-9', 'password_confirmation' => 'a-new-long-one-9'])
        ->assertSessionHasNoErrors();
});

it('has its own words when none are saved, and never runs what is in a name', function () {
    Setting::setValue('forgot_password_email_heading', '');
    Setting::setValue('forgot_password_email_body', '');
    $user = User::factory()->host()->create(['first_name' => '<img src=x>', 'last_name' => '', 'email' => 'baraka@example.com']);
    [$message] = resetEmail($user);
    expect($message->getHtmlBody())->toContain('Someone asked to reset the password')->not->toContain('<img src=x>');

    Setting::setValue('forgot_password_email_body', '<p>Hello {{Name}}</p>');
    $this->travel(5)->minutes();
    [$message] = resetEmail($user);
    expect($message->getHtmlBody())->toContain('<p>Hello &lt;img src=x&gt;</p>')->not->toContain('<img src=x>');
});

it('keeps how many people signed up off the public pages', function (string $url) {
    Setting::setValue('trial_slots_total', '50');
    Registration::create(['type' => 'host', 'first_name' => 'Amina', 'phone' => '+254712345678', 'property_type' => 'other', 'status' => 'active']);
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->missing('trial')->missing('site.trial_slots'));
})->with(['/', '/hosts', '/business']);

it('lets a guest zoom in on the WiFi page', function () {
    $html = $this->get('/portal')->assertOk()->getContent();
    expect(preg_match('/<meta name="viewport" content="([^"]*)"/', $html, $m))->toBe(1)->and($m[1])->not->toContain('maximum-scale')->not->toContain('user-scalable');
});

it('sends a test of every email the Settings page offers', function (string $template) {
    $this->actingAs(User::factory()->admin()->create())->post(route('admin.notifications.test'), ['email' => 'admin@example.com', 'template' => $template])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(1);
})->with(['welcome', 'receipt', 'reset', 'waitlist_confirmation', 'contact_enquiry', 'signup_welcome']);
