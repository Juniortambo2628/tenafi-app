<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The build's own list of files is needed: CI and the deploy build before testing.
beforeEach(function () {
    if (! file_exists(public_path('build/manifest.json'))) {
        $this->markTestSkipped('Needs the built app (npm run build).');
    }
    $this->withVite();
});

it('doesn’t make visitors fetch the dashboard in the background', function () {
    foreach (['/', '/login'] as $page) {
        expect($this->get($page)->assertOk()->getContent())->not->toContain('prefetch');
    }
});

it('fetches the dashboard’s pages ahead for someone signed in, and not for the next visitor', function () {
    expect($this->actingAs(User::factory()->admin()->create())->get('/')->getContent())->toContain('prefetch');

    auth()->logout();
    expect($this->get('/')->getContent())->not->toContain('prefetch');
});
