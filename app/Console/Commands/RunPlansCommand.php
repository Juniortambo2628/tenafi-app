<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Billing\AccountPlan;
use App\Services\Billing\PlanPricing;
use App\Support\LocalTime;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Each morning while billing is on: start the free months of accounts whose
 * device is installed, and tell owners before their plan ends (7 days and 1
 * day), when it has ended, and when the account moves to Free. Each once.
 */
class RunPlansCommand extends Command
{
    protected $signature = 'plans:run';

    protected $description = 'Start free months and tell owners when their plan is ending';

    public function handle(PlanPricing $pricing): int
    {
        if (! PlanPricing::enforced()) {
            return self::SUCCESS;
        }

        User::where('role', 'host')->whereNull('team_owner_id')->eachById(function (User $owner) use ($pricing) {
            rescue(fn () => $this->look($owner, $pricing));
        });

        return self::SUCCESS;
    }

    private function look(User $owner, PlanPricing $pricing): void
    {
        $plan = AccountPlan::for($owner);

        if ($plan->state === 'waiting') {
            $months = $pricing->freeMonths(PlanPricing::audience($owner));
            if ($months > 0 && AccountPlan::hasDevice($owner)) {
                $until = now()->addMonthsNoOverflow($months);
                $owner->forceFill(['trial_ends_at' => $until])->save();
                $this->tell($owner, 'started', $until, "Your {$months} free months have started", [
                    'Your TenaFi device is installed, so your first '.$months.' months of Basic are free, until '.$this->day($until).'.',
                    'You don’t need to do anything now. After that you can choose Basic, Starter or Growth, or stay on Free.',
                ]);
            }

            return;
        }

        $day = $plan->endsAt ? $this->day($plan->endsAt) : '';
        $name = $plan->state === 'free_months' ? 'Your free months' : "Your {$plan->name()} plan";
        $end = $plan->state === 'free_months' ? 'end' : 'ends';

        if (in_array($plan->state, ['paid', 'free_months'], true)) {
            // They have asked to stop, or have paid for what comes next.
            if (! $plan->endsAt || $owner->plan_cancelled_at || $owner->subscriptions()->where('type', 'default')->where('ends_at', '>', $plan->endsAt)->exists()) {
                return;
            }
            $stage = match (true) {
                $plan->endsAt <= now()->addDay() => '1d',
                $plan->endsAt <= now()->addDays(7) => '7d',
                default => null,
            };
            if ($stage) {
                $this->tell($owner, $stage, $plan->endsAt, "{$name} {$end} on {$day}", [
                    'To keep sending campaigns and review requests, choose a plan and pay in Billing. Nothing is charged by itself.',
                    'If you don’t, everything keeps working for '.config('billing.grace_days').' more days. Then your account moves to Free: your WiFi page and guest list stay.',
                ]);
            }
        } elseif ($plan->state === 'grace') {
            $this->tell($owner, 'ended', $plan->endsAt, 'Your plan has ended', [
                "It ended on {$day}. Everything still works until ".$this->day($plan->graceEnds()).'.',
                'Pay in Billing before then to carry on. Otherwise your account moves to Free: your WiFi page and guest list stay.',
            ]);
        } elseif ($plan->state === 'free' && $plan->endsAt) {
            $this->tell($owner, 'free', $plan->endsAt, 'You’re on the Free plan now', [
                'Your WiFi page keeps collecting guests, and your guest list is yours to export at any time.',
                'Campaigns, review requests and extras are paused. Choose a plan in Billing to bring them back.',
            ]);
        }
    }

    private function tell(User $owner, string $stage, Carbon $date, string $heading, array $lines): void
    {
        $notice = $stage.':'.$date->toDateString();
        if ($owner->plan_notice === $notice) {
            return;
        }
        $owner->forceFill(['plan_notice' => $notice])->save();
        AccountPlan::tell($owner, $heading, $lines);
    }

    private function day(Carbon $date): string
    {
        return LocalTime::show($date, 'j F Y');
    }
}
