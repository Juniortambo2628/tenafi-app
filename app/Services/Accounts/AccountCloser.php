<?php

namespace App\Services\Accounts;

use App\Models\Campaign;
use App\Models\DeviceAgreement;
use App\Models\Event;
use App\Models\Guest;
use App\Models\MpesaTransaction;
use App\Models\Order;
use App\Models\Property;
use App\Models\PropertyTransfer;
use App\Models\User;
use App\Services\PropertyTransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Closes an account, for its owner or an admin. Never while money is owed
 * either way. The places, guests, campaigns and team go; what was paid stays,
 * with the account's name and the number that paid. An account without any
 * such records is simply deleted.
 *
 * How long the records stay is a retention rule of its own, not decided here.
 */
class AccountCloser
{
    /**
     * Why it can't be closed yet; empty when it can.
     *
     * @return list<string>
     */
    public function blockers(User $user): array
    {
        $kes = fn (float $amount) => 'KES '.number_format($amount);
        $blockers = [];

        $owed = Order::where('payee_id', $user->id)->where('payment_status', 'paid')->whereNull('settled_at')->get()->sum(fn (Order $o) => $o->host_payout);
        if ($owed > 0) {
            $blockers[] = "{$kes($owed)} from paid extras hasn’t been paid out yet. TenaFi pays that first.";
        }

        $device = DeviceAgreement::with('instalments')->where('user_id', $user->id)->whereIn('status', PropertyTransferService::OPEN_DEVICE_STATUSES)->get()->sum(fn (DeviceAgreement $a) => $a->balance());
        if ($device > 0) {
            $blockers[] = "{$kes($device)} is left to pay on a TenaFi device.";
        }

        $pending = MpesaTransaction::where('user_id', $user->id)->real()->where('Status', 'pending')->exists()
            || Order::whereIn('property_id', $this->properties($user)->select('id'))->where('payment_status', 'pending')->exists();
        if ($pending) {
            $blockers[] = 'A payment is still being confirmed. Try again in a few minutes.';
        }

        $transfer = PropertyTransfer::whereIn('status', ['pending', 'accepted'])
            ->where(fn ($q) => $q->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id))->exists();
        if ($transfer) {
            $blockers[] = 'A property transfer is under way. Finish or cancel it first.';
        }

        return $blockers;
    }

    /**
     * What closing it would do, for the question before.
     *
     * @return array{blockers: list<string>, goes: array<string, int>, keeps: bool}
     */
    public function summary(User $user): array
    {
        $places = $user->properties()->pluck('id');

        return [
            'blockers' => $this->blockers($user),
            'goes' => [
                'places' => $places->count(),
                'guests' => Guest::whereIn('property_id', $places)->count(),
                'campaigns' => Campaign::where('user_id', $user->id)->count(),
                'team' => User::where('team_owner_id', $user->id)->count(),
            ],
            'keeps' => $this->hasRecords($user),
        ];
    }

    /** @throws ValidationException while something is owed */
    public function close(User $user): void
    {
        $files = DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($blockers = $this->blockers($user)) {
                throw ValidationException::withMessages(['account' => implode(' ', $blockers)]);
            }

            $team = User::where('team_owner_id', $user->id)->get();
            $files = $this->properties($user)->get()->flatMap(fn (Property $p) => [$p->logo_path, $p->splash_image_path])
                ->push($user->avatar_path, ...$team->pluck('avatar_path'));

            $team->push($user)->each(fn (User $person) => $this->signOut($person));
            $team->where('id', '!=', $user->id)->each->forceDelete();
            $this->hasRecords($user) ? $this->keepRecordsOnly($user) : $user->forceDelete();

            return $files;
        });

        $files->filter()->each(fn (string $path) => rescue(fn () => Storage::disk('public')->delete(str_replace('/storage/', '', $path))));
    }

    /** Payments, device agreements and the history of a property that went to someone else. */
    private function hasRecords(User $user): bool
    {
        return MpesaTransaction::where('user_id', $user->id)->real()->exists()
            || DeviceAgreement::where('user_id', $user->id)->exists()
            || PropertyTransfer::where(fn ($q) => $q->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id))->where('status', 'completed')->exists()
            || Order::where('payee_id', $user->id)->where(fn ($q) => $this->paid($q))->exists()
            || Order::whereIn('property_id', $this->properties($user)->select('id'))->where(fn ($q) => $this->paid($q))->exists();
    }

    private function keepRecordsOnly(User $user): void
    {
        $places = $this->properties($user)->pluck('id');

        Campaign::where('user_id', $user->id)->delete();
        Event::where('user_id', $user->id)->orWhereIn('property_id', $places)->delete();

        // Extras paid for stay, without who paid.
        Order::whereIn('property_id', $places)->whereNot(fn ($q) => $this->paid($q))->delete();
        Order::whereIn('property_id', $places)->update(['payer_phone' => null]);
        $paying = Order::whereIn('property_id', $places)->pluck('guest_id')->unique();
        $guests = fn () => Guest::withTrashed()->whereIn('property_id', $places);
        DB::table('visitor_visits')->whereIn('property_id', $places)->delete();
        DB::table('wifi_events')->whereIn('property_id', $places)->delete();
        DB::table('staff_connections')->whereIn('property_id', $places)->delete();
        $guests()->whereNotIn('id', $paying)->forceDelete();
        $guests()->update([
            'first_name' => 'Former guest', 'last_name' => null, 'email' => null, 'phone' => null, 'user_id' => null,
            'external_id' => null, 'device_mac' => null, 'birthday' => null, 'notes' => null, 'review_token' => null,
            'consent_text' => null, 'marketing_opt_in' => false, 'deleted_at' => now(),
        ]);

        DB::table('access_points')->whereIn('property_id', $places)->delete();
        DB::table('staff_property')->whereIn('property_id', $places)->delete();
        $this->properties($user)->update([
            'address' => null, 'description' => null, 'wifi_ssid' => null, 'staff_ssid' => null, 'staff_email_domain' => null,
            'logo_path' => null, 'splash_image_path' => null, 'branding_json' => null, 'latitude' => null, 'longitude' => null,
            'review_url' => null, 'review_requests_enabled' => false, 'deleted_at' => now(),
        ]);

        // The email and phone are free for a new account.
        $user->forceFill([
            'username' => "closed-{$user->id}", 'email' => null, 'phone_number' => null, 'avatar_path' => null,
            'password' => Str::random(40), 'remember_token' => null, 'two_factor_enabled' => false,
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
        ])->save();
        $user->delete();
    }

    /** Out everywhere, with nothing left to sign in with. */
    private function signOut(User $user): void
    {
        $user->tokens()->delete();
        $user->passkeys()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        // Without its person a notification would be everyone's.
        DB::table('app_notifications')->where('user_id', $user->id)->delete();
        DB::table('notification_preferences')->where('user_id', $user->id)->delete();
    }

    /** @return Builder<Property> */
    private function properties(User $user): Builder
    {
        return Property::withTrashed()->where('user_id', $user->id);
    }

    private function paid($query): void
    {
        $query->where('payment_status', 'paid')->orWhereNotNull('mpesa_receipt');
    }
}
