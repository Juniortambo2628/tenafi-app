<?php

namespace App\Services\Messaging;

use App\Models\Guest;
use App\Services\Billing\AccountPlan;
use App\Services\NullSmsDriver;
use App\Services\SmsDriverInterface;
use Illuminate\Support\Facades\Log;

/**
 * One way to send a text message to a phone, over SMS or WhatsApp.
 *
 * Each channel's driver is picked in config/services.php (SMS_DRIVER,
 * WHATSAPP_DRIVER). A WhatsApp message that can't be delivered falls back to
 * SMS, so guests still hear from the host when WhatsApp isn't set up yet.
 */
class Messenger
{
    public const CHANNELS = ['whatsapp', 'sms'];

    /** Short names usable in .env instead of class names. */
    private const DRIVERS = [
        'null' => NullSmsDriver::class,
        'africastalking' => AfricasTalkingSmsDriver::class,
        'whatsapp_cloud' => WhatsAppCloudDriver::class,
    ];

    /**
     * @return array{success: bool, channel: string, message?: string}
     */
    public function send(string $channel, string $to, string $message): array
    {
        if ($channel === 'whatsapp' && ! $this->configured('whatsapp')) {
            $channel = 'sms';
        }

        $result = $this->driver($channel)->send($to, $message);

        if (! $result['success'] && $channel === 'whatsapp' && config('services.whatsapp.fallback_to_sms', true)) {
            Log::info('WhatsApp undelivered, falling back to SMS', ['to' => $to, 'reason' => $result['message'] ?? null]);

            return $this->send('sms', $to, $message);
        }

        return $result + ['channel' => $channel];
    }

    /**
     * Send to a guest's phone, with %FIRSTNAME%-style placeholders filled in.
     *
     * It counts towards the month's messages of the account whose guest it is.
     *
     * @param  bool  $counted  false for a message TenaFi has to send (a property changed hands)
     * @return array{success: bool, channel: string, message?: string, limit?: bool}
     */
    public function toGuest(Guest $guest, string $channel, string $message, bool $counted = true): array
    {
        if (! $guest->phone) {
            return ['success' => false, 'channel' => $channel, 'message' => 'Guest has no phone number.'];
        }

        $plan = $counted && $guest->property ? AccountPlan::forProperty($guest->property) : null;
        if ($plan && ! $plan->takeMessage()) {
            $plan->tellMessagesUsed();

            return ['success' => false, 'channel' => $channel, 'message' => 'No messages left this month.', 'limit' => true];
        }

        $result = $this->send($channel, $guest->phone, static::personalize($message, $guest));
        if (! $result['success']) {
            $plan?->returnMessage();
        }

        return $result;
    }

    /**
     * Fill guest placeholders. Both %FIRSTNAME% and {guest_name} styles work.
     */
    public static function personalize(string $content, Guest $guest): string
    {
        $property = $guest->property?->name ?? '';

        return strtr($content, [
            '%FIRSTNAME%' => $guest->first_name,
            '%LASTNAME%' => (string) $guest->last_name,
            '%EMAIL%' => (string) $guest->email,
            '%PROPERTY%' => $property,
            '{guest_name}' => $guest->first_name,
            '{property_name}' => $property,
        ]);
    }

    public function configured(string $channel): bool
    {
        return $this->driverName($channel) !== 'null';
    }

    /** Whether a message on this channel can go out at all (WhatsApp may go by SMS). */
    public function canSend(string $channel): bool
    {
        return $this->configured($channel) || ($channel === 'whatsapp' && $this->configured('sms'));
    }

    public function driver(string $channel): SmsDriverInterface
    {
        $name = $this->driverName($channel);
        $class = self::DRIVERS[$name] ?? $name;

        return class_exists($class) ? app($class) : new NullSmsDriver;
    }

    private function driverName(string $channel): string
    {
        $name = config($channel === 'whatsapp' ? 'services.whatsapp.driver' : 'services.sms.driver') ?: 'null';

        return $name === NullSmsDriver::class ? 'null' : $name;
    }
}
