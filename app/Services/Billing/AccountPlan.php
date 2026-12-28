<?php

namespace App\Services\Billing;

use App\Mail\PlanUpdateMail;
use App\Models\AccessPoint;
use App\Models\Campaign;
use App\Models\Event;
use App\Models\Property;
use App\Models\User;
use App\Services\CampaignAutomation;
use App\Services\Messaging\Messenger;
use App\Services\NotificationService;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Where an account stands and what it may do. The one place that answers
 * "is this on their plan?" and "how many messages are left?".
 *
 * waiting      no device yet: Free until the day it's installed, when the free months start
 * free_months  the first months, on Basic
 * paid         a plan paid for in advance
 * grace        ended less than a week ago: everything still works
 * free         the Free plan: the WiFi page, the guest list, the dashboard
 * off          billing is off, or TenaFi's own account: no limits
 */
class AccountPlan
{
    private function __construct(
        public readonly User $owner,
        public readonly string $state,
        public readonly string $plan,
        public readonly ?Carbon $endsAt = null,
        private readonly bool $paidFor = false,
    ) {}

    /** The plan of this person's account (a team member's is the owner's). */
    public static function for(User $user): self
    {
        // A property's host is loaded with a few columns only.
        if (! array_key_exists('trial_ends_at', $user->getAttributes())) {
            $user = User::findOrFail($user->getKey());
        }
        $owner = $user->accountOwner();
        if (! PlanPricing::enforced() || $owner->isAdmin()) {
            return new self($owner, 'off', 'growth');
        }

        $subscription = $owner->subscriptions()->where('type', 'default')->first();
        $paidUntil = $subscription?->ends_at;
        $freeUntil = $owner->trial_ends_at;
        $chosen = array_key_exists((string) $owner->billing_plan, config('billing.plans')) ? $owner->billing_plan : config('billing.default_plan');
        $starting = config('billing.free_months_plan');

        if ($freeUntil?->isFuture()) {
            return new self($owner, 'free_months', $starting, $freeUntil);
        }
        // No end date: a plan TenaFi switched on by hand.
        if ($paidUntil?->isFuture() || ($subscription && ! $paidUntil && $subscription->stripe_status === 'active')) {
            return new self($owner, 'paid', $chosen, $paidUntil, true);
        }
        if (! $subscription && ! $freeUntil && static::getsFreeMonths($owner)) {
            return new self($owner, 'waiting', 'free');
        }

        $ended = collect([$paidUntil, $freeUntil])->filter()->max();
        if ($ended && ! $owner->plan_cancelled_at && $ended->copy()->addDays(config('billing.grace_days'))->isFuture()) {
            $paid = (bool) $paidUntil?->equalTo($ended);

            return new self($owner, 'grace', $paid ? $chosen : $starting, $ended, $paid);
        }

        return new self($owner, 'free', 'free', $ended);
    }

    public static function forProperty(Property $property): self
    {
        return static::for(User::findOrFail($property->user_id));
    }

    /** Organisers who pay per event have no free months: they pay for each event. */
    private static function getsFreeMonths(User $owner): bool
    {
        return ! ($owner->isEventAccount() && Event::billingEnabled());
    }

    /** A TenaFi device of theirs has been online. */
    public static function hasDevice(User $owner): bool
    {
        return AccessPoint::whereIn('property_id', $owner->properties()->select('id'))->whereNotNull('last_seen')->exists();
    }

    public function name(): string
    {
        return $this->config()['name'];
    }

    /** @param  'campaigns'|'reviews'|'report'|'extras'|'birthdays'  $feature */
    public function allows(string $feature): bool
    {
        return $this->state === 'off' || in_array($feature, $this->config()['features'], true);
    }

    /** On a plan, or in the free months: not Free. */
    public function active(): bool
    {
        return $this->plan !== 'free';
    }

    /** When the days of grace run out. */
    public function graceEnds(): ?Carbon
    {
        return $this->state === 'grace' ? $this->endsAt->copy()->addDays(config('billing.grace_days')) : null;
    }

    /** Units the plan covers: those paid for; otherwise the places they have. */
    public function units(): int
    {
        return max(1, $this->paidFor
            ? (int) $this->owner->billing_units
            : $this->owner->properties()->count());
    }

    /** Units paid for, or null on the free months and Free. */
    public function paidUnits(): ?int
    {
        return $this->paidFor ? $this->units() : null;
    }

    /** Messages to guests this month, or null for no limit. */
    public function messageLimit(): ?int
    {
        return $this->state === 'off' ? null : $this->config()['messages'] * $this->units();
    }

    public function messagesSent(): int
    {
        return (int) DB::table('message_usage')->where($this->thisMonth())->value('sent');
    }

    public function messagesLeft(): ?int
    {
        $limit = $this->messageLimit();

        return $limit === null ? null : max(0, $limit - $this->messagesSent());
    }

    /**
     * Take one message from this month's allowance, or say there is none left.
     * One statement, so messages sent at the same moment can't go over.
     */
    public function takeMessage(): bool
    {
        $limit = $this->messageLimit();
        DB::table('message_usage')->insertOrIgnore($this->thisMonth());

        return DB::table('message_usage')->where($this->thisMonth())
            ->when($limit !== null, fn ($q) => $q->where('sent', '<', $limit))
            ->increment('sent') > 0;
    }

    /** It didn't go out after all. */
    public function returnMessage(): void
    {
        DB::table('message_usage')->where($this->thisMonth())->where('sent', '>', 0)->decrement('sent');
    }

    /** Tell the owner, once a month, that the messages have run out. */
    public function tellMessagesUsed(): void
    {
        if (! $this->messageLimit() || ! DB::table('message_usage')->where($this->thisMonth())->whereNull('told_at')->update(['told_at' => now()])) {
            return;
        }

        static::tell($this->owner, 'You’ve used this month’s messages', [
            'Your '.$this->name().' plan includes '.number_format($this->messageLimit()).' WhatsApp and SMS messages a month, and they’re all sent.',
            'Nothing more goes out by WhatsApp or SMS until '.LocalTime::now()->startOfMonth()->addMonth()->format('j F').'. Campaigns that need them are paused. Email campaigns still go out, and so do WiFi sign-ins.',
            'A bigger plan includes more messages.',
        ]);
    }

    /**
     * Why this campaign can't go out on their plan, or null when it can.
     *
     * @param  int|null  $people  how many it would reach now (a broadcast)
     */
    public function campaignRefusal(Campaign $campaign, ?int $people = null): ?string
    {
        if ($this->state === 'off') {
            return null;
        }
        if (! $this->allows('campaigns')) {
            return $this->state === 'waiting'
                ? 'Campaigns start with your free months, on the day your TenaFi device is installed.'
                : 'Campaigns aren’t part of the Free plan. Choose a plan in Billing to send them.';
        }
        if (! in_array($campaign->type, Messenger::CHANNELS, true)) {
            return null;
        }
        $plan = $this->config();
        if (! in_array($campaign->type, $plan['channels'], true)) {
            return "WhatsApp campaigns aren’t part of {$plan['name']}. Send it by SMS or email, or choose a bigger plan in Billing.";
        }
        [$allowed, $per] = $plan['campaigns'];
        if ($this->campaignsUsed($campaign, $per) >= $allowed) {
            return "{$plan['name']} includes ".($allowed === 1 ? '1 WhatsApp or SMS campaign' : "{$allowed} WhatsApp or SMS campaigns")
                .($per === 'quarter' ? ' every three months' : ' a month').', and you’ve used '.($allowed === 1 ? 'it' : 'them').'. Send it by email, or choose a bigger plan in Billing.';
        }
        $left = $this->messagesLeft();
        if ($left === 0) {
            return 'You’ve used this month’s WhatsApp and SMS messages. Send it by email, or choose a bigger plan in Billing.';
        }
        if ($people !== null && $people > $left) {
            return 'It would reach '.number_format($people).' people, and you have '.number_format($left).($left === 1 ? ' message' : ' messages').' left this month. Choose a smaller audience, send it by email, or choose a bigger plan in Billing.';
        }

        return null;
    }

    /** Other WhatsApp and SMS campaigns that went live in this period, or that keep sending on their own. */
    private function campaignsUsed(Campaign $campaign, string $per): int
    {
        $month = LocalTime::now()->startOfMonth();
        $since = $per === 'quarter' ? $month->startOfQuarter() : $month;

        return Campaign::where('user_id', $this->owner->id)->whereIn('type', Messenger::CHANNELS)
            ->when($campaign->exists, fn ($q) => $q->whereKeyNot($campaign->getKey()))
            ->where(fn ($q) => $q->where('activated_at', '>=', $since->copy()->utc())
                ->orWhere(fn ($q) => $q->where('status', 'active')
                    ->whereNotNull('trigger_event')->whereNotIn('trigger_event', ['', CampaignAutomation::CUSTOM_DATE])))
            ->count();
    }

    /** Why they can't add another place, or null. A paid plan covers the units paid for. */
    public function placeRefusal(): ?string
    {
        if (! $this->paidFor || $this->owner->isEventAccount() || $this->owner->properties()->count() < $this->units()) {
            return null;
        }
        $units = $this->units();

        return "Your plan covers {$units} ".($units === 1 ? 'unit' : 'units').'. Add units in Billing first; the time you’ve paid for carries over.';
    }

    /** On the dashboard and by email. */
    public static function tell(User $owner, string $heading, array $lines): void
    {
        NotificationService::systemAlert($heading, implode(' ', $lines), $owner->id);
        if (! $owner->email) {
            return;
        }

        try {
            Mail::to($owner->email)->send(new PlanUpdateMail($heading, $lines, ['label' => 'Open Billing', 'url' => route('host.billing.index')], null, $owner->first_name));
        } catch (\Throwable $e) {
            Log::error('Plan email failed: '.$e->getMessage(), ['user' => $owner->id]);
        }
    }

    /** @return array{user_id: int, month: string} */
    private function thisMonth(): array
    {
        return ['user_id' => $this->owner->id, 'month' => LocalTime::now()->format('Y-m')];
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        return config("billing.plans.{$this->plan}") ?? config('billing.free');
    }
}
