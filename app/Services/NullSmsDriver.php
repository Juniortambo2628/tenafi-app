<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class NullSmsDriver implements SmsDriverInterface
{
    public function send(string $to, string $message): array
    {
        // Not the message itself: it can hold a sign-in code or a private link.
        Log::info('Message not sent: no SMS or WhatsApp service is set up', ['to' => $to]);

        return [
            'success' => false,
            'message' => 'No SMS or WhatsApp service is set up.',
        ];
    }
}
