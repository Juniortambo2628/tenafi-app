<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;

/**
 * Accept an invite (signed, expiring link from SignupConversionService):
 * set a password and sign straight in. Works for phone-only accounts, which
 * Laravel's email-based password reset can't serve. A link works once.
 */
class InvitationController extends Controller
{
    public function show(Request $request, User $user)
    {
        if (! $this->stillOpen($request, $user)) {
            return $this->alreadyUsed();
        }

        return Inertia::render('Auth/ResetPassword', [
            'email' => $user->email ?: $user->phone_number,
            'invitation' => [
                'action' => $request->fullUrl(),
                'name' => $user->first_name,
                // They've been in before: this is a new password, not a welcome.
                'returning' => $user->last_login !== null,
            ],
        ]);
    }

    public function store(Request $request, User $user)
    {
        if (! $this->stillOpen($request, $user)) {
            return $this->alreadyUsed();
        }

        $request->validate([
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user->forceFill([
            'password' => Hash::make($request->password),
            'remember_token' => Str::random(60),
            // The signed link reached them, which verifies the account.
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        if ($user->two_factor_enabled) {
            return TwoFactorController::ask($request, $user);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    private function stillOpen(Request $request, User $user): bool
    {
        // Links sent before they carried a key: open until the account is first set up.
        // They last seven days, so this can go after 15 January 2027.
        if (! $request->has('key')) {
            return $user->email_verified_at === null;
        }

        return hash_equals($user->invitationKey(), (string) $request->query('key'));
    }

    private function alreadyUsed(): RedirectResponse
    {
        return redirect()->route('login')->with('status',
            'That invitation has already been used. Sign in with the password you chose, or press Forgot password to set a new one.');
    }
}
