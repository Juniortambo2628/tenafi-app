<?php

namespace App\Services;

use App\Mail\UserInvitationMail;
use App\Models\Registration;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Support\AccountType;
use App\Support\Phone;
use App\Support\SplashDesign;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Turns a public sign-up into a host account: the user (email optional),
 * their first property and their chosen plan, then invites them by email
 * and/or WhatsApp with a link to set a password. Converting again re-sends
 * the invite, which is also how a phone-only user gets a fresh link.
 */
class SignupConversionService
{
    public const INVITE_DAYS = 7;

    /** The business sign-up form's "Type of business" options, as property business types. */
    public const SIGNUP_BUSINESS_TYPES = [
        'Café' => 'cafe',
        'Restaurant' => 'restaurant',
        'Bar or lounge' => 'bar',
        'Salon, barber or spa' => 'salon',
        'Clinic or dental practice' => 'clinic',
        'Gym or studio' => 'gym',
        'Shop or showroom' => 'shop',
    ];

    public function __construct(protected Messenger $messenger) {}

    /**
     * @param  list<string>  $channels  'email' and/or 'whatsapp'
     * @return array{user: User, sent: list<string>, added: bool} added: put on the account of someone who signs in already
     */
    public function convert(Registration $registration, array $channels = ['email', 'whatsapp']): array
    {
        $user = $registration->user_id ? User::find($registration->user_id) : null;
        $user ??= $this->findOrCreateUser($registration);

        // A second sign-up with another place adds it to the account they have; sending the invite again doesn't.
        $known = $registration->user_id !== null || blank($registration->place())
            ? $user->properties()->exists()
            : $user->properties()->get()->contains(fn ($p) => Str::lower(trim($p->name)) === Str::lower(trim($registration->place())));
        if (! $known) {
            $type = self::SIGNUP_BUSINESS_TYPES[$registration->answers['businessType'] ?? ''] ?? null;
            $template = SplashDesign::recommendedTemplate($type);
            $user->properties()->create([
                'name' => $registration->place() ?: "{$user->first_name}'s ".match ($registration->type) {
                    Registration::TYPE_BUSINESS => 'business',
                    Registration::TYPE_EVENT => 'event',
                    default => 'property',
                },
                'business_type' => $type,
                'address' => $registration->location,
                // Start from the template the business type recommends, with its headline, fields and accent.
                'branding_json' => $template ? SplashDesign::clean(SplashDesign::withDefaults([
                    'template' => $template,
                    'accent' => SplashDesign::template($template)['accent'],
                ], SplashDesign::groupFor($type) !== 'stays')) : null,
            ]);
        }
        $added = $registration->user_id === null;

        $registration->update(['status' => 'converted', 'user_id' => $user->id]);

        // Someone who signs in already needs no invitation, only the news.
        if ($added && $user->last_login) {
            NotificationService::systemAlert('We’ve added a place', ($registration->place() ?: 'Your new place').' is on your account now.', $user->id);

            return ['user' => $user, 'sent' => [], 'added' => true];
        }

        return ['user' => $user, 'sent' => $this->invite($user, $channels), 'added' => false];
    }

    /**
     * An invite that can't go by WhatsApp or SMS goes by email when there is one.
     *
     * @param  list<string>  $channels
     * @param  bool  $reset  they asked for a new password: the link lasts an hour
     * @return list<string> the channels the invite went out on
     */
    public function invite(User $user, array $channels, string $invitedBy = 'The TenaFi team', bool $reset = false): array
    {
        $link = URL::temporarySignedRoute('invitation.show', $reset ? now()->addHour() : now()->addDays(self::INVITE_DAYS), [
            'user' => $user->id,
            'key' => $user->invitationKey(),
        ]);
        $sent = [];

        if (in_array('whatsapp', $channels, true) && $user->phone_number) {
            $result = $this->messenger->send('whatsapp', $user->phone_number,
                $reset
                    ? "Choose a new TenaFi password here (the link lasts an hour): {$link} If you didn’t ask for this, ignore it."
                    : "Hi {$user->first_name}, your TenaFi account is ready. Set your password to sign in (link valid for ".self::INVITE_DAYS." days): {$link}");

            if ($result['success']) {
                $sent[] = $result['channel'];
            }
        }

        if ((in_array('email', $channels, true) || ! $sent) && $user->email) {
            try {
                Mail::to($user->email)->send(new UserInvitationMail(
                    name: $user->first_name,
                    role: $user->role,
                    actionUrl: $link,
                    invitedBy: $invitedBy,
                ));
                $sent[] = 'email';
            } catch (\Throwable $e) {
                Log::error('Invite email failed: '.$e->getMessage(), ['user' => $user->id]);
            }
        }

        return $sent;
    }

    protected function findOrCreateUser(Registration $registration): User
    {
        $email = $registration->email ? strtolower($registration->email) : null;
        $phone = Phone::toE164($registration->phone);

        $existing = User::query()
            ->where(fn ($q) => $q
                ->when($email, fn ($q) => $q->orWhere('email', $email))
                ->when($phone, fn ($q) => $q->orWhere('phone_number', $phone)))
            ->first();

        $answers = $registration->answers ?? [];
        $plan = $answers['plan'] ?? null;

        if ($existing) {
            // Someone who made their own login at /register is a guest until now.
            if ($existing->isGuest()) {
                $existing->update([
                    'role' => 'host',
                    'account_type' => AccountType::forRegistration($registration->type),
                    // Another account may already use the number.
                    'phone_number' => $existing->phone_number ?: (User::where('phone_number', $phone)->exists() ? null : $phone),
                    'billing_plan' => $existing->billing_plan ?: (array_key_exists((string) $plan, config('billing.plans')) ? $plan : null),
                    'billing_units' => $this->units($registration->units ?? $answers['units'] ?? $answers['locations'] ?? null),
                ]);
            }

            return $existing;
        }

        return User::create([
            'username' => Str::slug($registration->first_name ?: 'host').'-'.Str::lower(Str::random(6)),
            'first_name' => $registration->first_name ?: 'Host',
            'last_name' => $registration->last_name ?? '',
            'email' => $email,
            'phone_number' => $phone,
            'role' => 'host',
            // Event enquiries become event accounts once those are switched on; until then, business accounts.
            'account_type' => AccountType::forRegistration($registration->type),
            'password' => Hash::make(Str::random(40)),
            'billing_plan' => array_key_exists((string) $plan, config('billing.plans')) ? $plan : null,
            'billing_units' => $this->units($registration->units ?? $answers['units'] ?? $answers['locations'] ?? null),
        ]);
    }

    /**
     * "10-49" → 10, "50+" → 50, "2 to 5" → 2: the low end of the range picked.
     */
    protected function units(?string $answer): int
    {
        return preg_match('/\d+/', (string) $answer, $m) ? max(1, (int) $m[0]) : 1;
    }
}
