<?php

namespace App\Models;

use App\Support\LocalTime;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Str;

/**
 * Something that went wrong, counted per (Kenyan) day, for the admins' morning
 * notice and Admin → System. Only what failed and where is kept: an error's own
 * words can hold a guest's details, so those stay in the server's log.
 */
class Problem extends Model
{
    use MassPrunable;

    public const JOB = 'job';

    public const TASK = 'task';

    public const ERROR = 'error';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['day' => 'date:Y-m-d', 'last_at' => 'datetime', 'told_at' => 'datetime', 'times' => 'integer'];

    /** The scheduled tasks, in plain words. */
    private const TASKS = [
        'reviews:send' => 'Review requests', 'payments:check' => 'Payment checks', 'alerts:check' => 'Outage alerts',
        'model:prune' => 'Clearing old records', 'plans:run' => 'Plans and free months', 'reports:monthly' => 'Monthly reports',
        'birthdays:send' => 'Birthday treats', 'campaigns:run' => 'Campaigns', 'transfers:notices' => 'Property transfer notices',
        'transfers:complete' => 'Property transfers', 'backups:create' => 'The nightly backup',
        'backups:verify' => 'The test that the backup can be restored', 'problems:tell' => 'The morning notice',
    ];

    public static function fromJob(JobFailed $event): void
    {
        self::record(self::JOB, Str::headline(class_basename($event->job->resolveName())));
    }

    public static function fromTask(ScheduledTaskFailed $event): void
    {
        $command = trim(Str::before(trim(Str::after((string) $event->task->command, 'artisan'), " '\""), ' '));
        self::record(self::TASK, self::TASKS[$command] ?? ($command ?: (string) $event->task->description));
    }

    public static function fromLog(MessageLogged $event): void
    {
        if (! in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
            return;
        }
        $e = $event->context['exception'] ?? null;
        if ($e instanceof \Throwable) {
            // A task that failed is counted as one.
            if (! str_starts_with($e->getMessage(), 'Scheduled command [')) {
                self::record(self::ERROR, class_basename($e).' in '.basename($e->getFile()).' line '.$e->getLine());
            }

            return;
        }
        // bootstrap/app.php logs these beside Laravel's own entry, counted above.
        if (! str_starts_with($event->message, 'Unhandled exception:')) {
            self::record(self::ERROR, self::plain($event->message));
        }
    }

    /** Never stops what was going on, and never logs (that would come straight back here). */
    public static function record(string $kind, string $name): void
    {
        try {
            $row = ['day' => LocalTime::now()->toDateString(), 'kind' => $kind, 'name' => Str::limit($name, 150)];
            self::query()->toBase()->insertOrIgnore($row);
            self::query()->toBase()->where($row)->increment('times', 1, ['last_at' => now()]);
        } catch (\Throwable) {
        }
    }

    /** Past days the admins haven't heard about. */
    public function scopeUntold(Builder $query): void
    {
        $query->whereNull('told_at')->where('day', '<', LocalTime::now()->toDateString());
    }

    public function prunable(): Builder
    {
        return static::where('day', '<', LocalTime::now()->subDays(30)->toDateString());
    }

    /** "Monthly report email failed", without the reason, addresses or numbers. */
    private static function plain(string $message): string
    {
        return trim(preg_replace(['/\S+@\S+/', '/\+?\d[\d ]{3,}/', '/\s+/'], ['…', '… ', ' '], Str::before($message, ':')));
    }
}
