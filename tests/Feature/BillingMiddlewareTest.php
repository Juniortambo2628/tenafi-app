<?php

use App\Models\Setting;
use App\Models\User;

it('redirects unpaid hosts to billing when billing is enabled and paystack key is present', function () {
    config(['services.paystack.public_key' => 'pk_test_xxx']);
    Setting::setValue('billing_enabled', 'enabled', 'billing', 'string');

    $host = User::factory()->host()->create();

    $response = $this->actingAs($host)->get(route('host.dashboard'));

    $response->assertRedirect(route('host.billing.index'));
});

it('allows unpaid hosts to access dashboard when billing is disabled', function () {
    config(['services.paystack.public_key' => null]);
    Setting::setValue('billing_enabled', 'disabled', 'billing', 'string');

    $host = User::factory()->host()->create();

    $response = $this->actingAs($host)->get(route('host.dashboard'));

    $response->assertOk();
});

it('allows subscribed hosts to access dashboard when billing is enabled', function () {
    config(['services.paystack.public_key' => 'pk_test_xxx']);
    Setting::setValue('billing_enabled', 'enabled', 'billing', 'string');

    $host = User::factory()->host()->create();
    $host->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_xxx',
        'stripe_status' => 'active',
        'quantity' => 1,
    ]);

    $response = $this->actingAs($host)->get(route('host.dashboard'));

    $response->assertOk();
});

it('keeps practice payments to admins, and off once billing is on', function () {
    $this->actingAs(User::factory()->host()->create())->post(route('host.billing.simulate'))->assertForbidden();

    Setting::setValue('billing_enabled', 'enabled', 'billing', 'string');
    $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('host.billing.simulate'))->assertSessionHas('error');
});
