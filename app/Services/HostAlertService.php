<?php

namespace App\Services;

use App\Models\Property;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Support\Brand;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Urgent alerts to a property's owner: on the dashboard, and on WhatsApp
 * (SMS fallback), or by email when they have no phone number or the
 * message can't be sent. And to the
 * admins, on the dashboard and by email, when TenaFi itself needs a look.
 */
class HostAlertService
{
    public function __construct(protected Messenger $messenger) {}

    public function send(Property $property, string $type, string $title, string $message, array $data = []): void
    {
        NotificationService::propertyAlert($property, $type, $title, $message, $data);

        $host = $property->host;

        $sent = $host?->phone_number
            && $this->messenger->send('whatsapp', $host->phone_number, Brand::name()." alert: {$message}")['success'];

        if (! $sent && $host?->email) {
            $this->email($host->email, $title, $message);
        }
    }

    public function sendToAdmins(string $title, string $message): void
    {
        foreach (User::where('role', 'admin')->get() as $admin) {
            NotificationService::systemAlert($title, $message, $admin->id);
            if ($admin->email) {
                $this->email($admin->email, $title, $message);
            }
        }
    }

    private function email(string $to, string $title, string $message): void
    {
        try {
            Mail::raw($message, fn ($mail) => $mail->to($to)->subject(Brand::name().": {$title}"));
        } catch (\Throwable $e) {
            Log::error('Alert email failed: '.$e->getMessage(), ['title' => $title]);
        }
    }
}
