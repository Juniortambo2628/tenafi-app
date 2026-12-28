<?php

namespace App\Services\Billing;

use App\Models\MpesaTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Services\MpesaService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Turning paid plans on and off (Admin → Settings → Billing). It is always a
 * person's choice, made after seeing who it affects.
 */
class BillingSwitch
{
    /**
     * @return array{on: bool, without_plan: int, practice: int, blocked: ?string}
     */
    public function state(): array
    {
        return [
            'on' => PlanPricing::enforced(),
            'without_plan' => $this->withoutPlan()->count(),
            'practice' => MpesaTransaction::practice()->count(),
            'blocked' => $this->canTakePayments() ? null : 'Set up M-Pesa with real (production) keys, or live Paystack keys, first. Without them hosts would have no way to pay.',
        ];
    }

    /** Account owners without a paid plan: their free months start, and then they pay or move to Free. */
    public function withoutPlan(): Collection
    {
        return User::where('role', 'host')->whereNull('team_owner_id')->with('subscriptions')->get()
            ->reject(fn (User $user) => $user->onTrial()
                || ($user->subscribed('default') && ! $this->endsWithPractice($user)));
    }

    public function turnOn(): void
    {
        DB::transaction(function () {
            $this->clearPractice();
            Setting::setValue('billing_enabled', 'enabled', 'billing');
        });

        // Free months start now where a device is in, so nobody's campaigns stop overnight.
        Artisan::call('plans:run');
    }

    public function turnOff(): void
    {
        Setting::setValue('billing_enabled', 'disabled', 'billing');
    }

    /** Test keys don't count: no real money can move through them. */
    private function canTakePayments(): bool
    {
        return (MpesaService::fromSettings()->isConfigured() && MpesaService::settings()['env'] === 'production')
            || (str_starts_with((string) config('services.paystack.public_key'), 'pk_live_') && filled(config('services.paystack.secret')));
    }

    /** Practice payments go, and so does the time they gave. */
    private function clearPractice(): void
    {
        MpesaTransaction::practice()->with('user')->get()->groupBy('user_id')->each(function (Collection $payments) {
            if ($user = $payments->first()->user) {
                $endsAt = $this->endWithoutPractice($user, $payments);
                $subscription = $user->subscriptions()->where('type', 'default')->first();
                $endsAt ? $subscription?->update(['ends_at' => $endsAt]) : $subscription?->delete();
            }
            $payments->each->delete();
        });
    }

    private function endsWithPractice(User $user): bool
    {
        $payments = $user->mpesaTransactions()->practice()->get();

        return $payments->isNotEmpty() && ! $this->endWithoutPractice($user, $payments)?->isFuture();
    }

    /** When a plan ends once the practice months are taken off; null when practice was all there was. */
    private function endWithoutPractice(User $user, Collection $payments): ?CarbonInterface
    {
        $paid = $user->mpesaTransactions()->real()->where('Status', 'completed')->get()->contains(fn ($t) => isset($t->meta['months']));
        $endsAt = $user->subscriptions()->where('type', 'default')->first()?->ends_at;

        return $paid ? $endsAt?->copy()->subMonthsNoOverflow($payments->sum(fn ($t) => (int) ($t->meta['months'] ?? 0))) : null;
    }
}
