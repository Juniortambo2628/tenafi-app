<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shares the WhatsApp button settings with every public page', function (string $url) {
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page
        ->where('site.whatsapp_button.content.number', '+254 703 501 597')
        ->where('site.whatsapp_button.content.message_hosts', fn ($m) => str_contains($m, 'short-term rental'))
        ->where('site.whatsapp_button.content.message_business', fn ($m) => str_contains($m, 'my business')));
})->with(['/', '/hosts', '/business']);

it('records WhatsApp clicks', function () {
    $this->postJson('/api/track', ['event' => 'whatsapp_click', 'page' => 'hosts'])->assertSuccessful();
});
