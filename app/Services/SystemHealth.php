<?php

namespace App\Services;

use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Okjt\Kit\Health\Check;
use Okjt\Kit\Health\Health;

/** The kit's health checks and TenaFi's own, for Admin → System and the morning notice. */
class SystemHealth
{
    public function __construct(protected Backups $backups) {}

    /** @return list<array{name: string, label: string, status: string, message: string}> */
    public function checks(): array
    {
        Health::check('queue', $this->queue(...), 'Background jobs');
        Health::check('backups', $this->backups(...), 'Backups');

        return collect(Health::run()['checks'])
            ->map(fn ($check, $name) => ['name' => $name] + array_intersect_key($check, array_flip(['label', 'status', 'message'])))
            ->values()->all();
    }

    /** Jobs that failed are counted day by day (Problem); this is whether jobs are being done at all. */
    private function queue(): Check
    {
        if (config('queue.default') !== 'database') {
            return Check::ok('Jobs run with '.config('queue.default'));
        }
        // Not those set for later, nor one being done now.
        $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp)->min('available_at');

        return $oldest && Carbon::createFromTimestamp((int) $oldest)->lt(now()->subMinutes(15))
            ? Check::error('Jobs have been waiting for over 15 minutes. The queue worker may have stopped, so messages may not be going out.')
            : Check::ok('Up to date');
    }

    private function backups(): Check
    {
        $last = $this->backups->lastNightly();

        return match (true) {
            $last === null => Check::warning('No nightly backup yet. The first is made at 2:30 in the morning.'),
            $last->lt(now()->subHours(26)) => Check::error('The last nightly backup was made '.$last->diffForHumans().'.'),
            default => Check::ok('Last made '.LocalTime::of($last)->format('j M, H:i').', kept for 14 nights'),
        };
    }
}
