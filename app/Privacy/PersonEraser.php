<?php

namespace App\Privacy;

use App\Models\Guest;
use App\Models\Order;
use App\Models\User;
use App\Services\Accounts\AccountCloser;
use App\Support\Phone;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Okjt\Kit\Privacy\Eraser;
use Okjt\Kit\Privacy\ErasureRequest;

/**
 * Deletes what TenaFi holds about one person, found by their email or phone,
 * at every place they have been: guest records (the deleted ones too), the
 * visitor log, staff WiFi sign-ins, sign-up forms, codes and the WiFi log.
 *
 * Stays, and is said: extras they paid for, without their name or number (as
 * when an account closes, AccountCloser), and an owner's or team member's own
 * account, which has rules of its own and is closed from Admin → Users.
 *
 * Only on request: nothing is deleted by age yet.
 * TODO(legal review): how long guests, visitors and payments are kept.
 */
class PersonEraser implements Eraser
{
    public function __construct(private AccountCloser $accounts) {}

    /** @return array{goes: list<string>, stays: list<string>, waits: string|null} what a deletion would do, for the question before it */
    public function summary(ErasureRequest $request): array
    {
        return $this->describe($this->find($request));
    }

    public function erase(ErasureRequest $request): ?string
    {
        $found = $this->find($request);
        $said = $this->describe($found);
        if ($said['waits']) {
            throw ValidationException::withMessages(['request' => $said['waits']]);
        }

        DB::table('app_notifications')->where('type', 'signup_received')->whereIn('data->registration_id', $found['signups'])->delete();
        DB::table('registrations')->whereIn('id', $found['signups'])->delete();
        DB::table('visitor_visits')->whereIn('id', $found['visits'])->delete();
        DB::table('staff_connections')->whereIn('id', $found['staff'])->delete();
        foreach ($found['macs'] as $mac) {
            DB::table('wifi_events')->whereRaw('lower(context) like ?', ["%{$mac}%"])->delete();
        }

        DB::table('orders')->whereIn('id', $found['paidBy'])->update(['payer_phone' => null]);
        $withExtras = DB::table('orders')->whereIn('guest_id', $found['guests'])->distinct()->pluck('guest_id');
        Guest::forget($withExtras);
        Guest::withTrashed()->whereIn('id', $found['guests'])->whereNotIn('id', $withExtras)->forceDelete();

        User::whereIn('id', $found['guestAccounts'])->get()->each(fn (User $user) => $this->accounts->close($user));

        if ($found['email']) {
            DB::table('password_reset_tokens')->whereRaw('lower(email) = ?', [$found['email']])->delete();
        }
        DB::table('otps')->where($this->is('identifier', $found))->delete();

        return implode('. ', array_filter([
            $said['goes'] ? 'Deleted: '.implode('; ', $said['goes']) : null,
            $said['stays'] ? 'Kept: '.implode('; ', $said['stays']) : null,
        ])) ?: null;
    }

    /** Every record that is theirs, by table. */
    private function find(ErasureRequest $request): array
    {
        $who = ['email' => $request->email ? Str::lower(trim($request->email)) : null, 'phone' => Phone::toE164($request->phone)];

        $accounts = $this->matching('users', ['email'], ['phone_number'], $who, ['role']);
        $guestAccounts = $accounts->where('role', 'guest')->pluck('id')->all();
        $guests = $this->matching('guests', ['email'], ['phone'], $who)->pluck('id')
            ->merge(DB::table('guests')->whereIn('user_id', $guestAccounts)->pluck('id'))->unique()->values()->all();
        $staff = $this->matching('staff_connections', ['identifier'], ['identifier'], $who)->pluck('id')->all();

        return $who + [
            'guestAccounts' => $guestAccounts,
            'ownAccounts' => $accounts->where('role', '!=', 'guest')->pluck('id')->all(),
            'guests' => $guests,
            'places' => DB::table('guests')->whereIn('id', $guests)->distinct()->count('property_id'),
            'visits' => $this->matching('visitor_visits', ['contact'], ['contact'], $who)->pluck('id')
                ->merge(DB::table('visitor_visits')->whereIn('guest_id', $guests)->pluck('id'))->unique()->values()->all(),
            'staff' => $staff,
            // A sign-up that became an owner's account belongs to that account.
            'signups' => $this->matching('registrations', ['email'], ['phone'], $who, ['user_id'])
                ->filter(fn ($r) => ! $r->user_id || in_array($r->user_id, $guestAccounts) || ! User::whereKey($r->user_id)->exists())
                ->pluck('id')->values()->all(),
            'paidBy' => $this->matching('orders', [], ['payer_phone'], $who)->pluck('id')
                ->merge(DB::table('orders')->whereIn('guest_id', $guests)->pluck('id'))->unique()->values()->all(),
            'macs' => DB::table('guests')->whereIn('id', $guests)->pluck('device_mac')
                ->merge(DB::table('staff_connections')->whereIn('id', $staff)->pluck('device_mac'))
                ->filter()->map(fn ($mac) => Str::lower($mac))->unique()->values()->all(),
        ];
    }

    private function describe(array $found): array
    {
        $count = fn (string $key, string $one, string $many) => ($n = count($found[$key])) ? number_format($n).' '.($n === 1 ? $one : $many) : null;
        $extras = Order::whereIn('guest_id', $found['guests'])->count();
        $guests = $count('guests', 'guest record', 'guest records');

        return [
            'goes' => array_values(array_filter([
                $guests ? $guests.' at '.$found['places'].' '.($found['places'] === 1 ? 'place' : 'places') : null,
                $count('visits', 'line in a visitor log', 'lines in visitor logs'),
                $count('staff', 'staff WiFi sign-in', 'staff WiFi sign-ins'),
                $count('signups', 'sign-up form', 'sign-up forms'),
                $count('guestAccounts', 'guest account', 'guest accounts'),
            ])),
            'stays' => array_values(array_filter([
                $extras ? 'The record of '.number_format($extras).' '.($extras === 1 ? 'extra' : 'extras').' they ordered, without their name or number' : null,
                $found['ownAccounts'] ? 'Their own TenaFi account (closed from Admin → Users)' : null,
            ])),
            'waits' => Order::whereIn('id', $found['paidBy'])->where('payment_status', 'pending')->exists()
                ? 'A payment is still being confirmed. Try again in a few minutes.' : null,
        ];
    }

    /** Rows whose email or phone is theirs. Phones are typed many ways, so the last nine digits find them and the whole number decides. */
    private function matching(string $table, array $emails, array $phones, array $who, array $also = [])
    {
        if (! ($who['email'] && $emails) && ! ($who['phone'] && $phones)) {
            return collect();
        }

        return DB::table($table)->select(array_unique(['id', ...$emails, ...$phones, ...$also]))
            ->where(function (Builder $query) use ($emails, $phones, $who) {
                foreach ($who['email'] ? $emails : [] as $column) {
                    $query->orWhereRaw("lower({$column}) = ?", [$who['email']]);
                }
                foreach ($who['phone'] ? $phones : [] as $column) {
                    $query->orWhereRaw("replace(replace({$column}, ' ', ''), '-', '') like ?", ['%'.substr($who['phone'], -9)]);
                }
            })->get()
            ->filter(fn ($row) => ($who['email'] && collect($emails)->contains(fn ($c) => Str::lower((string) $row->{$c}) === $who['email']))
                || ($who['phone'] && collect($phones)->contains(fn ($c) => Phone::toE164($row->{$c}) === $who['phone'])))
            ->values();
    }

    private function is(string $column, array $who): Closure
    {
        return fn (Builder $query) => $query->whereIn($column, array_values(array_filter([$who['email'], $who['phone']])));
    }
}
