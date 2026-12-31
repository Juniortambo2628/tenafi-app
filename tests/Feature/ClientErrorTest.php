<?php

use App\Models\Problem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

/** Errors in a visitor's browser: what is written down, and the pages that never report one. */
beforeEach(function () {
    $this->logs = sys_get_temp_dir().'/tenafi-client-errors-'.uniqid();
    config(['logging.channels.okjt_client.path' => $this->logs.'/client-errors.log']);
    Log::forgetChannel('okjt_client');
});

afterEach(fn () => File::deleteDirectory($this->logs));

$written = fn (string $dir) => collect(File::isDirectory($dir) ? File::files($dir) : [])->map(fn ($file) => $file->getContents())->implode('');

it('keeps the page and an account number, but no email or link details', function () use ($written) {
    $user = User::factory()->create(['email' => 'wanjiku@example.com']);

    $this->actingAs($user)->postJson('/client-errors', [
        'message' => 'Nothing for wanjiku@example.com at https://tenafi.test/x?signature=secret',
        'page' => 'https://tenafi.test/portal?mac=secret',
    ])->assertNoContent();

    expect($written($this->logs))->toContain('"page":"/portal"')->toContain('"user_id":'.$user->id)
        ->not->toContain('secret')->not->toContain('wanjiku');
    // A browser's error is not one of the site's own: the admins' morning notice stays about those.
    expect(Problem::count())->toBe(0);
});

it('keeps nothing from the pages a private link opens', function () use ($written) {
    foreach (config('okjt.client_errors.skip_paths') as $path) {
        $this->postJson('/client-errors', ['message' => 'boom', 'page' => "https://tenafi.test/{$path}/a-secret"])->assertNoContent();
    }

    expect($written($this->logs))->toBe('');
});

it('names the same pages in the browser and on the server', function () {
    preg_match('/PRIVATE_PAGES = (\[.*?\]);/s', file_get_contents(resource_path('js/lib/errorReports.js')), $m);

    expect(json_decode(str_replace("'", '"', $m[1])))->toBe(config('okjt.client_errors.skip_paths'));
});

it('stops one visitor flooding the log', function () {
    foreach (range(1, 30) as $n) {
        $this->postJson('/client-errors', ['message' => "e{$n}", 'page' => 'https://tenafi.test/'])->assertNoContent();
    }
    $this->postJson('/client-errors', ['message' => 'one more'])->assertTooManyRequests();
});
