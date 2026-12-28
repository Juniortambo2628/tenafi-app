<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    /** They have proved who they are once: hold them here until they give the code from their app. */
    public static function ask(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        $request->session()->put([
            '2fa_user_id' => $user->id,
            '2fa_user_email' => $user->email,
            '2fa_remember' => $remember,
        ]);

        return redirect()->route('two-factor.challenge');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Auth/TwoFactorChallenge', [
            'email' => session('2fa_user_email'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Six digits from the app, or one of their recovery codes (ten letters and digits).
        $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $userId = session('2fa_user_id');

        if (! $userId) {
            return redirect()->route('login')->withErrors(['email' => 'Session expired. Please log in again.']);
        }

        $user = User::find($userId);

        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'User not found.']);
        }

        // Five tries, then they start again from the password in five minutes.
        $tries = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($tries, 5)) {
            $request->session()->forget(['2fa_user_id', '2fa_user_email', '2fa_remember']);

            return redirect()->route('login')->withErrors([
                'email' => 'Too many wrong codes. Try again in '.max(1, (int) ceil(RateLimiter::availableIn($tries) / 60)).' minutes.',
            ]);
        }

        $code = strtoupper(preg_replace('/[\s-]+/', '', $request->input('code')));

        if (! $this->fromTheApp($user, $code) && ! $this->useRecoveryCode($user, $code)) {
            RateLimiter::hit($tries, 300);

            return back()->withErrors(['code' => 'That code isn’t right. Please try again.']);
        }

        RateLimiter::clear($tries);

        Auth::login($user, session('2fa_remember', false));

        $request->session()->forget(['2fa_user_id', '2fa_user_email', '2fa_remember']);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function fromTheApp(User $user, string $code): bool
    {
        return $user->two_factor_secret
            && preg_match('/^\d{6}$/', $code)
            && (new Google2FA)->verifyKey($user->two_factor_secret, $code, 1);
    }

    /** Each recovery code works once: a used one is taken off the list. */
    private function useRecoveryCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $fresh = User::lockForUpdate()->find($user->id);
            $codes = $fresh?->two_factor_recovery_codes ?? [];
            $left = array_values(array_filter($codes, fn ($saved) => ! hash_equals((string) $saved, $code)));

            if (count($left) === count($codes)) {
                return false;
            }

            return $fresh->update(['two_factor_recovery_codes' => $left]);
        });
    }
}
