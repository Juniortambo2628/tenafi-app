<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Confirms with Paystack that a card payment reference paid at least the
 * quoted amount, in KES, and wasn't another account's payment. Used for plans
 * and for event quotes.
 */
class PaystackVerifier
{
    public function verify(string $reference, int $expectedKes, ?int $userId = null): bool
    {
        $secret = config('services.paystack.secret');

        if (! $secret) {
            return false;
        }

        try {
            $response = Http::withToken($secret)->timeout(20)->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));
        } catch (ConnectionException $e) {
            Log::error('Paystack verification error', ['error' => $e->getMessage()]);

            return false;
        }

        // The payment page sends whose payment it is along with it.
        $payer = $response->json('data.metadata.user_id');

        return $response->json('status') === true
            && $response->json('data.status') === 'success'
            && $response->json('data.currency') === config('billing.currency')
            && (int) $response->json('data.amount') >= $expectedKes * 100
            && ($userId === null || blank($payer) || (string) $payer === (string) $userId);
    }
}
