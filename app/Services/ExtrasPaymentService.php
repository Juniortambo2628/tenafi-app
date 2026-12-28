<?php

namespace App\Services;

use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\AccountPlan;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Guest extras paid by M-Pesa on TenaFi's paybill (Admin → M-Pesa).
 *
 * A priced order sends the guest an STK prompt; Safaricom's callback marks
 * it paid and TenaFi's fee is recorded. Until M-Pesa is set up (or extras
 * payments are switched off), orders still go through and are paid at the
 * property.
 *
 * The host sees every order on the dashboard as it comes in, and gets a
 * message (WhatsApp, SMS or email) once there is something to do: it is paid,
 * free, or to be paid at the property. A payment that fails is told apart.
 */
class ExtrasPaymentService
{
    public function __construct(
        protected MpesaService $mpesa,
        protected HostAlertService $alerts,
    ) {}

    public function enabled(): bool
    {
        return (bool) Setting::getValue('mpesa_extras_enabled', true) && $this->mpesa->isConfigured();
    }

    public static function feePercent(): float
    {
        return (float) Setting::getValue('mpesa_extras_fee_percent', 0);
    }

    /**
     * An order from a guest, kept with their own record at that property.
     *
     * @return array{order: Order, status: string, message: string}
     */
    public function place(User $user, Amenity $amenity, ?string $phone = null): array
    {
        $guest = $user->guestRecords()->where('property_id', $amenity->property_id)->latest()->first();
        abort_unless($guest !== null, 403, 'This extra is not available at your property.');

        return $this->order($guest, $amenity, $phone ?: $guest->phone);
    }

    /**
     * An order for a guest of that property.
     *
     * @return array{order: Order, status: string, message: string}
     */
    public function order(Guest $guest, Amenity $amenity, ?string $phone): array
    {
        abort_unless($guest->property_id === $amenity->property_id && $amenity->is_active, 403, 'This extra is not available at your property.');
        abort_unless(static::offeredAt($amenity->property), 403, 'Extras can’t be ordered here right now. Ask your host.');

        $order = Order::create([
            'guest_id' => $guest->id,
            'property_id' => $amenity->property_id,
            'amenity_id' => $amenity->id,
            'status' => 'pending',
            'total' => $amenity->price,
        ]);
        $result = $this->checkout($order, $phone);
        $this->tellHost($order->refresh());

        return ['order' => $order] + $result;
    }

    /** Extras are on Starter and Growth. */
    public static function offeredAt(Property $property): bool
    {
        return AccountPlan::forProperty($property)->allows('extras');
    }

    /**
     * Try a failed payment again: the same order, a new prompt.
     *
     * @return array{status: string, message: string}
     */
    public function retry(Order $order, ?string $phone): array
    {
        // Only the request that takes it from "failed" goes on, so two taps are one prompt.
        $taken = Order::whereKey($order->id)->retryable()->update(['payment_status' => 'pending', 'mpesa_callback_token' => null]);
        if (! $taken) {
            return ['status' => 'failed', 'message' => 'This order can’t be paid again. Ask your host if something looks wrong.'];
        }

        $result = $this->checkout($order->refresh(), $phone ?: $order->payer_phone ?: $order->guest?->phone);
        // The host has heard about the order; a payment at the property is news.
        if ($result['status'] === 'unpaid') {
            $this->tellHost($order->refresh());
        }

        return $result;
    }

    /**
     * Start payment for an order.
     *
     * @return array{status: string, message: string}
     */
    public function checkout(Order $order, ?string $phone): array
    {
        if ((float) $order->total <= 0) {
            $order->update(['payment_status' => 'not_required']);

            return ['status' => 'not_required', 'message' => 'Order placed.'];
        }

        if (! $this->enabled()) {
            $order->update(['payment_status' => 'unpaid']);

            return ['status' => 'unpaid', 'message' => 'Order placed. Please pay your host directly.'];
        }

        $phone = Phone::toE164($phone);
        $token = MpesaService::newCallbackToken();
        $response = $this->mpesa->initiateStkPush(
            $phone,
            $order->total,
            MpesaService::callbackUrl('mpesa.extras.callback', $token),
            'TF'.$order->id,
            'TenaFi extra',
        );

        if (! $response['success']) {
            $order->update(['payment_status' => 'failed', 'payer_phone' => $phone]);

            return ['status' => 'failed', 'message' => "We couldn't start the M-Pesa payment. Please try again."];
        }

        $order->update([
            'payment_status' => 'pending',
            'payer_phone' => $phone,
            'mpesa_checkout_request_id' => $response['data']['CheckoutRequestID'] ?? null,
            'mpesa_callback_token' => $token,
        ]);

        return ['status' => 'pending', 'message' => 'Check your phone and enter your M-Pesa PIN to pay KES '.number_format((float) $order->total).'.'];
    }

    /**
     * Apply Safaricom's STK callback. It is applied only when the URL's token
     * and the CheckoutRequestID both match a pending order, and only once.
     * The paid amount must equal the prompt; anything else marks the order
     * failed. Returns the order it applied to, or null.
     *
     * @param  array<string, mixed>  $callback  Body.stkCallback
     */
    public function handleCallback(array $callback, string $token): ?Order
    {
        $resultCode = isset($callback['ResultCode']) ? (int) $callback['ResultCode'] : null;
        $order = $this->findOrder($callback, $token);

        if (! $order) {
            Log::warning('M-Pesa extras callback ignored', ['result_code' => $resultCode]);

            return null;
        }

        $items = MpesaService::callbackItems($callback);
        $receipt = isset($items['MpesaReceiptNumber']) ? (string) $items['MpesaReceiptNumber'] : null;
        $outcome = $this->settle($order, $resultCode ?? 1, $items['Amount'] ?? null, $receipt);

        Log::info('M-Pesa extras callback', ['result_code' => $resultCode, 'order' => $order->id, 'outcome' => $outcome]);

        return $order;
    }

    /**
     * Apply Safaricom's answer, from its callback or from asking
     * (payments:check). Applied once.
     *
     * @param  bool  $asked  we asked, so Safaricom didn't say the amount (the payer can't change it)
     * @return string 'paid', 'failed', 'amount_mismatch' or 'duplicate'
     */
    public function settle(Order $order, int $resultCode, int|float|string|null $amount = null, ?string $receipt = null, bool $asked = false): string
    {
        $checkoutId = $order->mpesa_checkout_request_id;
        $outcome = DB::transaction(function () use ($order, $checkoutId, $resultCode, $amount, $receipt, $asked) {
            // A repeated answer waits on the row lock, then finds the order settled.
            $locked = Order::with('property')->whereKey($order->getKey())->lockForUpdate()->first();
            // "Try again" sends a new prompt: an answer about the one before is not about this one.
            $same = $locked && $locked->mpesa_checkout_request_id === $checkoutId;
            $open = $same && ($locked->payment_status === 'pending'
                || ($resultCode === 0 && $locked->payment_status === 'failed' && ! $locked->mpesa_receipt));
            if (! $open) {
                // We asked first; the callback brings the receipt number.
                if ($same && $receipt && $locked->payment_status === 'paid' && ! $locked->mpesa_receipt) {
                    $locked->update(['mpesa_receipt' => $receipt]);
                }

                return 'duplicate';
            }

            if ($resultCode !== 0) {
                $locked->update(['payment_status' => 'failed']);

                return 'failed';
            }

            if (! $asked && ! MpesaService::amountMatches($amount, $locked->total)) {
                // Keep the receipt so the payment can be found and refunded.
                $locked->update(['payment_status' => 'failed', 'mpesa_receipt' => $receipt]);

                return 'amount_mismatch';
            }

            $locked->update([
                'payment_status' => 'paid',
                'mpesa_receipt' => $receipt,
                'paid_at' => now(),
                'platform_fee' => round((float) $locked->total * self::feePercent() / 100, 2),
                // Owed to whoever ran the property when it was paid, whatever happens to it later.
                'payee_id' => $locked->property?->user_id,
            ]);

            return 'paid';
        });

        $order->refresh();
        if ($outcome !== 'duplicate') {
            $this->tellHost($order);
        }
        if ($outcome === 'amount_mismatch') {
            NotificationService::adminAlert('Payment in the wrong amount',
                "Order #{$order->id} at {$order->property->name} was for KES ".number_format((float) $order->total).', but M-Pesa took KES '.number_format((float) $amount).". Look for receipt {$receipt} and refund it or put it right.");
        }

        return $outcome;
    }

    /**
     * The pending order this callback answers, or null.
     *
     * @param  array<string, mixed>  $callback
     */
    protected function findOrder(array $callback, string $token): ?Order
    {
        $checkoutId = (string) ($callback['CheckoutRequestID'] ?? '');
        if ($checkoutId === '') {
            return null;
        }

        $order = Order::with(['guest', 'amenity', 'property.host'])->where('mpesa_callback_token', $token)->first();

        return $order
            && MpesaService::tokenMatches($order->mpesa_callback_token, $token)
            && hash_equals((string) $order->mpesa_checkout_request_id, $checkoutId)
            ? $order : null;
    }

    /** Tell the host how this order stands: placed, paid, or its payment failed. */
    protected function tellHost(Order $order): void
    {
        $property = $order->property;
        $who = $order->guest?->first_name ?: 'A guest';
        $what = ($order->amenity?->name ?? 'an extra')." at {$property->name}";
        $kes = 'KES '.number_format((float) $order->total);
        $data = ['order_id' => $order->id];

        match ($order->payment_status) {
            'paid' => $this->alerts->send($property, 'order_placed', 'Order paid',
                "{$who} paid {$kes} for {$what} (M-Pesa".($order->mpesa_receipt ? " {$order->mpesa_receipt}" : '').').', $data),
            'failed' => NotificationService::propertyAlert($property, 'order_payment_failed', 'Payment failed',
                "{$who}'s {$kes} payment for {$what} didn't go through.".($order->mpesa_receipt ? " The amount was wrong: look for M-Pesa receipt {$order->mpesa_receipt}." : ' They can try again.'), $data),
            'pending' => NotificationService::propertyAlert($property, 'order_placed', 'New order',
                "{$who} ordered {$what} ({$kes}). Waiting for their M-Pesa payment.", $data),
            'unpaid' => $this->alerts->send($property, 'order_placed', 'New order',
                "{$who} ordered {$what}. Collect {$kes} from them.", $data),
            default => $this->alerts->send($property, 'order_placed', 'New order', "{$who} ordered {$what}. It's free.", $data),
        };
    }
}
