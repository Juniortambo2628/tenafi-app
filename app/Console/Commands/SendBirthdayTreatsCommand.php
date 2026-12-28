<?php

namespace App\Console\Commands;

use App\Mail\BirthdayTreatMail;
use App\Models\Guest;
use App\Models\User;
use App\Services\Billing\AccountPlan;
use App\Services\Messaging\Messenger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Birthday treats for businesses' customers and rentals' past guests: on
 * their birthday, send the place's offer, once a year. Only to people who
 * opted in to offers. On WhatsApp or SMS, or by email when that can't be sent.
 */
class SendBirthdayTreatsCommand extends Command
{
    protected $signature = 'birthdays:send';

    protected $description = 'Send customers and past guests their birthday treat';

    public function handle(Messenger $messenger): int
    {
        $today = now('Africa/Nairobi');
        $sent = 0;

        Guest::with('property.host')
            ->where('birthday', $today->format('m-d'))
            ->where('marketing_opt_in', true)
            // Not while a transferred property's guests wait out the notice period.
            ->where(fn ($q) => $q->whereNull('campaign_hold_until')->orWhere('campaign_hold_until', '<=', now()))
            ->whereNull('opted_out_at') // replied STOP or unsubscribed
            ->where(fn ($q) => $q->whereNotNull('phone')->orWhereNotNull('email'))
            ->where(fn ($q) => $q->whereNull('birthday_sent_year')->orWhere('birthday_sent_year', '<', $today->year))
            ->whereHas('property', fn ($q) => $q->whereNotNull('birthday_offer')->where('birthday_offer', '!=', '')
                ->whereHas('host', fn ($q) => $q->whereIn('account_type', [User::ACCOUNT_HOST, User::ACCOUNT_BUSINESS])))
            ->each(function (Guest $guest) use ($messenger, $today, &$sent) {
                if (! AccountPlan::forProperty($guest->property)->allows('birthdays')) {
                    return;
                }
                if ($messenger->toGuest($guest, 'whatsapp', $guest->property->birthday_offer)['success'] || $this->email($guest)) {
                    $guest->forceFill(['birthday_sent_year' => $today->year])->save();
                    $sent++;
                }
            });

        $this->info("Birthday treats sent: {$sent}");

        return self::SUCCESS;
    }

    /** By email when their phone can't be reached and they gave an address. */
    private function email(Guest $guest): bool
    {
        if (blank($guest->email)) {
            return false;
        }

        try {
            Mail::to($guest->email)->send(new BirthdayTreatMail($guest));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Birthday email failed', ['guest' => $guest->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
