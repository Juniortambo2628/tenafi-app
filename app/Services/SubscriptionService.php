<?php

namespace App\Services;

use App\Mail\PaymentReceiptMail;
use App\Models\Event;
use App\Models\MpesaTransaction;
use App\Models\User;
use App\Services\Billing\PlanPricing;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SubscriptionService
{
    public function __construct(protected PlanPricing $pricing) {}

    /**
     * The quote for the user's saved plan selection.
     *
     * @return array<string, mixed>
     */
    public function currentQuote(User $user): array
    {
        return $this->pricing->quote(
            $user->billing_plan ?: config('billing.default_plan'),
            $user->billing_units ?: 1,
            $user->billing_cycle ?: 'monthly',
            PlanPricing::audience($user),
        );
    }

    /**
     * Record a confirmed payment (card, simulation) and extend the plan.
     *
     * @param  array<string, mixed>|null  $quote  what was paid for; defaults to the user's current selection
     */
    public function activateForUser(User $user, string $provider, string $reference, float $amount, ?array $quote = null): MpesaTransaction
    {
        $quote ??= $this->currentQuote($user);

        $transaction = DB::transaction(function () use ($user, $provider, $reference, $amount, $quote) {
            $transaction = $this->record($user, $provider, $reference, $amount, $quote);
            $this->extend($user, $provider, $reference, $quote);

            return $transaction;
        });
        $this->sendReceipt($user, $transaction);

        return $transaction;
    }

    /** Whether a card payment has been used already, for a plan or an event. */
    public static function cardUsed(string $reference): bool
    {
        return MpesaTransaction::where('CheckoutRequestID', $reference)->orWhere('card_reference', $reference)->exists();
    }

    /**
     * A completed payment. A card reference is unique in the database, so the
     * same one arriving twice at once is still recorded, and used, only once.
     *
     * @param  array<string, mixed>  $meta  what it paid for
     */
    public function record(User $user, string $provider, string $reference, float $amount, array $meta): MpesaTransaction
    {
        return MpesaTransaction::create([
            'user_id' => $user->id,
            'MerchantRequestID' => $provider.'_'.time(),
            'CheckoutRequestID' => $reference,
            'card_reference' => $provider === 'paystack' ? $reference : null,
            'Amount' => $amount,
            'PhoneNumber' => $user->phone_number ?? 'N/A',
            'Status' => 'completed',
            'ResultDesc' => ucfirst($provider).' payment completed',
            'meta' => $meta,
        ]);
    }

    /**
     * Apply Safaricom's answer to an M-Pesa prompt, from its callback or from
     * asking (payments:check). Applied once. A payment we gave up on, or that
     * failed without money arriving, is still taken when the money turns up.
     *
     * @param  int|float|string|null  $amount  what was paid; null when Safaricom doesn't say (the payer can't change it)
     * @return string 'completed', 'failed', 'amount_mismatch' or 'duplicate'
     */
    public function settle(MpesaTransaction $transaction, int $resultCode, string $resultDesc, int|float|string|null $amount = null, ?string $receipt = null, bool $asked = false): string
    {
        $outcome = DB::transaction(function () use ($transaction, $resultCode, $resultDesc, $amount, $receipt, $asked) {
            // Two copies of the same answer can arrive together: the row lock
            // makes the second wait, and then it finds the payment settled.
            $locked = MpesaTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
            $open = $locked && ($locked->Status === 'pending'
                || ($resultCode === 0 && $locked->Status === 'failed' && ! $locked->MpesaReceiptNumber));
            if (! $open) {
                // We asked first; the callback brings the receipt number.
                if ($receipt && $locked?->Status === 'completed' && ! $locked->MpesaReceiptNumber) {
                    $locked->update(['MpesaReceiptNumber' => $receipt]);
                }

                return 'duplicate';
            }

            if ($resultCode !== 0) {
                $locked->update(['Status' => 'failed', 'ResultDesc' => $resultDesc]);

                return 'failed';
            }

            if (! $asked && ! MpesaService::amountMatches($amount, $locked->Amount)) {
                // Keep the receipt so the payment can be found and refunded.
                $locked->update(['Status' => 'failed', 'MpesaReceiptNumber' => $receipt, 'ResultDesc' => 'Paid amount did not match the prompt']);

                return 'amount_mismatch';
            }

            $locked->update(['Status' => 'completed', 'MpesaReceiptNumber' => $receipt, 'ResultDesc' => $resultDesc]);

            if (($locked->meta['type'] ?? null) === 'event') {
                // Pay per event: the payment switches on that event's WiFi page; no plan is extended.
                Event::find($locked->meta['event_id'] ?? null)?->markPaid();
            } elseif ($locked->user && $locked->meta) {
                $this->extend($locked->user, 'mpesa', (string) ($receipt ?? $locked->CheckoutRequestID), $locked->meta);
            }

            return 'completed';
        });

        if ($outcome === 'completed' && ($user = $transaction->user)) {
            $this->sendReceipt($user, $transaction->fresh());
        }
        if ($outcome === 'amount_mismatch') {
            NotificationService::adminAlert('Payment in the wrong amount',
                "{$transaction->user?->name} was asked for KES ".number_format($transaction->Amount).', but M-Pesa took KES '.number_format((float) $amount).". Nothing was switched on. Look for receipt {$receipt} and refund it or put it right.");
        }

        return $outcome;
    }

    /**
     * Apply a paid quote: save the plan on the user and push the paid-through
     * date forward by the cycle's months (from today, or from the current end
     * date when renewing early).
     *
     * @param  array<string, mixed>  $quote
     */
    public function extend(User $user, string $provider, string $reference, array $quote): void
    {
        $endsAt = $this->endsAfter($user, $quote);
        $user->forceFill([
            'billing_plan' => $quote['plan'],
            'billing_units' => $quote['units'],
            'billing_cycle' => $quote['cycle'],
            'plan_cancelled_at' => null,
        ])->save();

        $subscription = $user->subscriptions()->where('type', 'default')->first();
        $attributes = [
            'stripe_id' => $provider.'_'.$reference,
            'stripe_status' => 'active',
            'stripe_price' => $quote['plan'].'_'.$quote['cycle'],
            'quantity' => $quote['units'],
            'ends_at' => $endsAt,
        ];

        $subscription
            ? $subscription->update($attributes)
            : $user->subscriptions()->create(['type' => 'default'] + $attributes);
    }

    /** When a plan paid for now starts: today, or when the free months end. */
    public function startsAt(User $user): CarbonInterface
    {
        return $user->trial_ends_at?->isFuture() ? $user->trial_ends_at : now();
    }

    /**
     * When the plan would end if this quote were paid now. Time already paid
     * for is kept; on another plan or number of units it is worth the same
     * money, so it lasts longer or shorter.
     *
     * @param  array<string, mixed>  $quote
     */
    public function endsAfter(User $user, array $quote): CarbonInterface
    {
        $from = $this->startsAt($user)->copy();
        $paidUntil = $user->subscriptions()->where('type', 'default')->first()?->ends_at;

        if ($paidUntil?->gt($from)) {
            $now = $this->currentQuote($user);
            $same = $now['plan'] === $quote['plan'] && $now['units'] === $quote['units'];
            $from = $same ? $paidUntil->copy() : $from->addSeconds((int) floor(
                $from->diffInSeconds($paidUntil) * ($now['total'] / $now['months']) / max(1, $quote['total'] / $quote['months'])
            ));
        }

        // No overflow: a month paid on 31 Oct runs to 30 Nov, not 1 Dec.
        return $from->addMonthsNoOverflow($quote['months']);
    }

    public function sendReceipt(User $user, MpesaTransaction $transaction): void
    {
        if (! $user->email) {
            return;
        }

        try {
            Mail::to($user->email)->send(new PaymentReceiptMail($transaction));
            Log::info('Payment receipt email sent', ['user' => $user->email]);
        } catch (\Exception $e) {
            Log::error('Failed to send payment receipt email', ['error' => $e->getMessage()]);
        }
    }
}
