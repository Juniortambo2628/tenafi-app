<?php

namespace App\Console\Commands;

use App\Models\Problem;
use App\Services\HostAlertService;
use App\Services\SystemHealth;
use Illuminate\Console\Command;

/** One message to the admins each morning, only when something went wrong. */
class TellProblemsCommand extends Command
{
    protected $signature = 'problems:tell';

    protected $description = 'Tell the admins what went wrong since the last notice, if anything did';

    private const HEADINGS = [
        Problem::TASK => 'Scheduled tasks that failed',
        Problem::JOB => 'Background jobs that failed',
        Problem::ERROR => 'Errors',
    ];

    private const MOST = 15;

    public function handle(HostAlertService $alerts, SystemHealth $health): int
    {
        $problems = Problem::untold()->orderByDesc('times')->get();
        $broken = collect($health->checks())->where('status', '!=', 'ok');
        if ($problems->isEmpty() && $broken->isEmpty()) {
            $this->info('Nothing went wrong.');

            return self::SUCCESS;
        }

        $parts = $broken->isEmpty() ? [] : ["Needs a look now:\n".$broken->map(fn ($c) => "- {$c['label']}: {$c['message']}")->implode("\n")];
        foreach (self::HEADINGS as $kind => $heading) {
            // The same thing on several days is one line.
            $lines = $problems->where('kind', $kind)->groupBy('name')->map(fn ($days, $name) => ['name' => $name, 'times' => $days->sum('times')])->sortByDesc('times')->values();
            if ($lines->isNotEmpty()) {
                $more = $lines->count() - self::MOST;
                $parts[] = "{$heading}:\n".$lines->take(self::MOST)->map(fn ($l) => "- {$l['name']} ({$l['times']} ".($l['times'] === 1 ? 'time' : 'times').')')->implode("\n")
                    .($more > 0 ? "\n- and {$more} more" : '');
            }
        }

        $alerts->sendToAdmins('Something needs a look', implode("\n\n", $parts)
            ."\n\nSee it in TenaFi: ".route('admin.system.index')."\nThe details are in the server's log. Pass this on to whoever looks after TenaFi's server.");
        Problem::whereKey($problems->modelKeys())->update(['told_at' => now()]);
        $this->info('Admins told: '.$problems->count().' problem(s), '.$broken->count().' check(s).');

        return self::SUCCESS;
    }
}
