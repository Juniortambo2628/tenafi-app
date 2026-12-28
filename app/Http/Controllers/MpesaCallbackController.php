<?php

namespace App\Http\Controllers;

use App\Models\MpesaTransaction;
use App\Services\ExtrasPaymentService;
use App\Services\MpesaService;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Safaricom's STK push results. Every prompt is sent with its own token in the
 * CallBackURL; a callback is applied only when that token and the prompt's
 * CheckoutRequestID both match. Anything else gets Daraja's "accepted" answer
 * and changes nothing. Callback bodies hold the payer's phone number, so only
 * the result code and our own id are logged.
 */
class MpesaCallbackController extends Controller
{
    /**
     * Result of a guest extras payment (ExtrasPaymentService).
     */
    public function extras(Request $request, ExtrasPaymentService $extras, string $token): JsonResponse
    {
        $callback = $request->input('Body.stkCallback');

        if (is_array($callback)) {
            $extras->handleCallback($callback, $token);
        } else {
            Log::warning('M-Pesa extras callback ignored', ['reason' => 'malformed']);
        }

        return self::accepted();
    }

    /**
     * Result of a subscription or pay-per-event payment.
     */
    public function handle(Request $request, SubscriptionService $subscriptionService, string $token): JsonResponse
    {
        $callback = $request->input('Body.stkCallback');
        $resultCode = is_array($callback) && isset($callback['ResultCode']) ? (int) $callback['ResultCode'] : null;
        $transaction = is_array($callback) ? $this->findTransaction($callback, $token) : null;

        if (! $transaction) {
            Log::warning('M-Pesa callback ignored', ['result_code' => $resultCode]);

            return self::accepted();
        }

        $items = MpesaService::callbackItems($callback);
        $receipt = isset($items['MpesaReceiptNumber']) ? (string) $items['MpesaReceiptNumber'] : null;
        // No result code is not a yes.
        $outcome = $subscriptionService->settle($transaction, $resultCode ?? 1, (string) ($callback['ResultDesc'] ?? ''), $items['Amount'] ?? null, $receipt);

        Log::info('M-Pesa callback', ['result_code' => $resultCode, 'transaction' => $transaction->id, 'outcome' => $outcome]);

        return self::accepted();
    }

    /**
     * The pending prompt this callback answers, or null.
     *
     * @param  array<string, mixed>  $callback
     */
    private function findTransaction(array $callback, string $token): ?MpesaTransaction
    {
        $checkoutId = (string) ($callback['CheckoutRequestID'] ?? '');
        if ($checkoutId === '') {
            return null;
        }

        $transaction = MpesaTransaction::where('callback_token', $token)->first();

        return $transaction
            && MpesaService::tokenMatches($transaction->callback_token, $token)
            && hash_equals((string) $transaction->CheckoutRequestID, $checkoutId)
            ? $transaction : null;
    }

    /** Daraja's "received" answer, whatever happened, so Safaricom stops retrying. */
    private static function accepted(): JsonResponse
    {
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
