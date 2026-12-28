<?php

namespace App\Console\Commands;

use App\Models\MpesaTransaction;
use App\Models\Order;
use App\Services\ExtrasPaymentService;
use App\Services\MpesaService;
use App\Services\NotificationService;
use App\Services\SubscriptionService;
use Illuminate\Console\Command;

/**
 * M-Pesa answers a prompt within a minute or two. When its answer never
 * arrives, ask for it, so no payment waits for good. After a day without one,
 * an admin is asked to look at the M-Pesa statement; it is still taken if the
 * answer comes later.
 */
class CheckPaymentsCommand extends Command
{
    protected $signature = 'payments:check';

    protected $description = 'Ask M-Pesa about payments whose answer never arrived';

    private const NO_ANSWER = 'No answer from M-Pesa within a day';

    public function handle(MpesaService $mpesa, SubscriptionService $subscriptions, ExtrasPaymentService $extras): int
    {
        $since = now()->subDay();

        MpesaTransaction::where('Status', 'pending')->where('created_at', '<', now()->subMinutes(3))
            ->oldest()->limit(50)->get()
            ->each(function (MpesaTransaction $payment) use ($mpesa, $subscriptions, $since) {
                $answer = $payment->CheckoutRequestID ? rescue(fn () => $mpesa->queryStkPush($payment->CheckoutRequestID)) : null;
                if ($answer) {
                    $subscriptions->settle($payment, $answer['code'], $answer['description'], asked: true);
                } elseif ($payment->created_at < $since) {
                    $subscriptions->settle($payment, 1, self::NO_ANSWER);
                    $this->tellAdmins("{$payment->user?->name}'s payment of KES ".number_format($payment->Amount));
                }
            });

        Order::with(['guest', 'amenity', 'property'])->where('payment_status', 'pending')->whereNotNull('mpesa_checkout_request_id')
            ->where('updated_at', '<', now()->subMinutes(3))
            ->oldest('updated_at')->limit(50)->get()
            ->each(function (Order $order) use ($mpesa, $extras, $since) {
                $answer = rescue(fn () => $mpesa->queryStkPush($order->mpesa_checkout_request_id));
                if ($answer) {
                    $extras->settle($order, $answer['code'], asked: true);
                } elseif ($order->updated_at < $since) {
                    $extras->settle($order, 1);
                    $this->tellAdmins("Order #{$order->id} at {$order->property?->name}, KES ".number_format((float) $order->total));
                }
            });

        return self::SUCCESS;
    }

    private function tellAdmins(string $what): void
    {
        NotificationService::adminAlert('A payment without an answer', "M-Pesa never said how this ended: {$what}. Check the M-Pesa statement in case the money arrived.");
    }
}
