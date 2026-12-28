<?php

use App\Models\Notification;
use App\Models\Problem;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use App\Services\Backups;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** The admins hear when something breaks, and backups are made and can be restored. */
beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
    // Backups in a folder of their own, not the developer's.
    $this->storage = sys_get_temp_dir().'/tenafi-backups-'.uniqid();
    File::ensureDirectoryExists($this->storage.'/app');
    $this->app->useStoragePath($this->storage);
});

afterEach(function () {
    File::deleteDirectory($this->storage);
});

function sentMail(): array
{
    return collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage())->all();
}

function goodBackup(): void
{
    test()->artisan('backups:create')->assertSuccessful();
}

it('tells the admins the next morning, once, what failed and how often', function () {
    $this->travelTo(now('Africa/Nairobi')->setTime(22, 0));
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\SendCampaignMessage');
    event(new JobFailed('database', $job, new RuntimeException('no')));
    event(new JobFailed('database', $job, new RuntimeException('no')));
    $task = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'reviews:send'));
    event(new ScheduledTaskFailed($task, new RuntimeException('no')));
    Log::error('Monthly report email failed: mailbox jane@example.com is full');
    Log::warning('Only a warning');

    // Not on the same day: the day isn't over.
    goodBackup();
    $this->artisan('problems:tell')->expectsOutputToContain('Admins told')->assertSuccessful();
    expect(collect(sentMail())->last()?->getTextBody() ?? '')->not->toContain('Send Campaign Message');

    $this->travel(10)->hours();
    $this->artisan('problems:tell')->assertSuccessful();
    $body = collect(sentMail())->last()->getTextBody();
    expect($body)->toContain('Send Campaign Message (2 times)')->toContain('Review requests (1 time)')->toContain('Monthly report email failed (1 time)')
        ->not->toContain('jane@example.com')->not->toContain('Only a warning')
        ->and(Notification::where('user_id', $this->admin->id)->where('title', 'Something needs a look')->exists())->toBeTrue()
        ->and(Problem::untold()->count())->toBe(0);
});

it('says nothing when nothing went wrong', function () {
    config(['okjt.health.defaults' => ['database']]);
    goodBackup();
    $this->artisan('problems:tell')->expectsOutputToContain('Nothing went wrong')->assertSuccessful();
    expect(sentMail())->toBe([]);
});

it('counts an error a visitor meets, by where it happened and not by its words', function () {
    foreach ([1, 2] as $visit) {
        report(new RuntimeException('Duplicate entry jane@example.com'));
    }
    $problem = Problem::sole();
    expect($problem->times)->toBe(2)->and($problem->name)->toStartWith('RuntimeException in SystemHealthTest.php line');
});

it('says when the nightly backup stops, or jobs are not being done', function () {
    config(['queue.default' => 'database', 'okjt.health.defaults' => ['database']]);
    goodBackup();
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]);
    $this->travel(27)->hours();
    $this->artisan('problems:tell')->assertSuccessful();
    expect(collect(sentMail())->last()->getTextBody())->toContain('Backups: The last nightly backup was made')->toContain('queue worker may have stopped');
});

it('makes a private backup that restores, without touching the site’s settings', function () {
    Setting::setValue('support_email', 'help@example.com');
    $property = Property::factory()->create(['name' => 'The Loft']);
    expect(Setting::getValue('support_email'))->toBe('help@example.com');

    goodBackup();
    $file = File::files($this->storage.'/app/backups')[0]->getPathname();
    expect(substr(sprintf('%o', fileperms($file)), -4))->toBe('0600');
    $this->artisan('backups:verify')->expectsOutputToContain('restored cleanly')->assertSuccessful();
    expect(Setting::getValue('support_email'))->toBe('help@example.com')->and($property->fresh()->name)->toBe('The Loft')
        ->and(config('cache.default'))->toBe('array')->and(app(Backups::class)->lastNightly()->isToday())->toBeTrue();
});

it('runs the backup, its test and the notice on time', function () {
    $commands = collect(app(Schedule::class)->events())->mapWithKeys(fn ($e) => [trim(Str::before(trim(Str::after((string) $e->command, 'artisan'), " '\""), ' ')) => $e]);
    foreach (['backups:create' => '02:30', 'backups:verify' => '02:45', 'problems:tell' => '07:45'] as $command => $at) {
        $this->travelTo(now('Africa/Nairobi')->setTimeFromTimeString($at));
        expect($commands[$command]->isDue(app()))->toBeTrue($command);
    }
});

it('shows the admins what is working and what went wrong, and nobody else', function () {
    Problem::record(Problem::TASK, 'Campaigns');
    $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('problems.0.name', 'Campaigns')->where('problems.0.times', 1)
        ->where('checks', fn ($checks) => collect($checks)->pluck('label')->contains('Backups')));
    $this->actingAs(User::factory()->host()->create())->get(route('admin.system.index'))->assertForbidden();
});
