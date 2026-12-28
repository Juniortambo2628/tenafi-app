<?php

use App\Models\Problem;
use App\Models\WifiEvent;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the server cron: * * * * * php artisan schedule:run
// Never at night: an evening visitor hears the next morning.
Schedule::command('reviews:send')->cron('0 8-20 * * *')->timezone('Africa/Nairobi')->withoutOverlapping();
// Payments whose answer from M-Pesa never arrived.
Schedule::command('payments:check')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('alerts:check')->everyFiveMinutes()->withoutOverlapping();
// The WiFi log and the counts of what went wrong keep 30 days (their prunable()).
Schedule::command('model:prune', ['--model' => [WifiEvent::class, Problem::class]])->dailyAt('03:15');
// A backup every night, kept for 14, and proof that it can be restored.
Schedule::command('backups:create', ['--label=scheduled', '--keep=14', '--offsite'])->dailyAt('02:30')->timezone('Africa/Nairobi')->withoutOverlapping();
Schedule::command('backups:verify')->dailyAt('02:45')->timezone('Africa/Nairobi')->withoutOverlapping();
// What went wrong, to the admins: only when something did.
Schedule::command('problems:tell')->dailyAt('07:45')->timezone('Africa/Nairobi');
// Free months that start, and plans that are ending.
Schedule::command('plans:run')->dailyAt('08:20')->timezone('Africa/Nairobi');
Schedule::command('reports:monthly')->monthlyOn(1, '08:00')->timezone('Africa/Nairobi');
Schedule::command('birthdays:send')->dailyAt('09:00')->timezone('Africa/Nairobi');
Schedule::command('campaigns:run')->everyFiveMinutes()->withoutOverlapping();
// Property transfers: tell the guests of a transferred property who runs it now, in batches.
Schedule::command('transfers:notices')->everyFiveMinutes()->withoutOverlapping();
// Property transfers: hand over accepted transfers once their 48-hour cooling-off has passed.
Schedule::command('transfers:complete')->everyFiveMinutes()->withoutOverlapping();
