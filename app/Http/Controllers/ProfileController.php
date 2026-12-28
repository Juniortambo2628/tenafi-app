<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AdminTwoFactor;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\Accounts\AccountCloser;
use App\Support\Brand;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

class ProfileController extends Controller
{
    /** Where the two-factor key waits in the session until it is confirmed. */
    private const TWO_FACTOR_SETUP = 'two_factor_setup';

    public function edit(Request $request): Response
    {
        $user = $request->user();

        $twoFactorOn = $user->hasTwoFactor();
        $twoFactorSecret = null;
        $twoFactorQrCodeUrl = null;

        // Off: a key to set it up with. It waits in the session (encrypted), so the
        // same one is there when the page reloads, and is saved only once a code proves it.
        if (! $twoFactorOn) {
            $twoFactorSecret = $this->pendingTwoFactorSecret($request);
            if (! $twoFactorSecret) {
                $twoFactorSecret = (new Google2FA)->generateSecretKey();
                $request->session()->put(self::TWO_FACTOR_SETUP, Crypt::encryptString($twoFactorSecret));
            }
            $twoFactorQrCodeUrl = (new Google2FA)->getQRCodeUrl(Brand::name(), $user->email ?? $user->phone_number ?? '', $twoFactorSecret);
        }

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'twoFactorEnabled' => $twoFactorOn,
            'twoFactorRequired' => AdminTwoFactor::requiredFor($user),
            'twoFactorConfirmed' => (bool) $user->two_factor_confirmed_at,
            'twoFactorSecret' => $twoFactorSecret,
            'twoFactorQrCodeUrl' => $twoFactorQrCodeUrl,
            'twoFactorRecoveryCodes' => $twoFactorOn ? $user->two_factor_recovery_codes : null,
            'userEmail' => $user->email,
            'avatarUrl' => $user->avatar_path ? \Storage::disk('public')->url($user->avatar_path) : null,
            'phoneNumber' => $user->phone_number,
            'closing' => fn () => app(AccountCloser::class)->summary($user),
            'passkeys' => $user->passkeys()->get(['id', 'name', 'created_at']),
        ]);
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $request->user();
        // The key this server made for them, never one sent by the page.
        $secret = $this->pendingTwoFactorSecret($request);

        if (! $secret) {
            return back()->withErrors(['code' => 'That took a while, so the key has changed. Scan the new QR code and try again.']);
        }

        if (! (new Google2FA)->verifyKey($secret, $request->input('code'), 1)) {
            return back()->withErrors(['code' => 'That code isn’t right. Check your authenticator app and try the newest one.']);
        }

        $recoveryCodes = [];
        for ($i = 0; $i < 10; $i++) {
            $recoveryCodes[] = strtoupper(bin2hex(random_bytes(5)));
        }

        $user->update([
            'two_factor_enabled' => true,
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ]);
        $request->session()->forget(self::TWO_FACTOR_SETUP);

        return redirect()->route('profile.edit')->with('status', 'Two-Factor Authentication has been enabled.');
    }

    /** The key they are setting up with, or null when there is none (or it can't be read). */
    private function pendingTwoFactorSecret(Request $request): ?string
    {
        $pending = $request->session()->get(self::TWO_FACTOR_SETUP);

        return rescue(fn () => $pending ? Crypt::decryptString($pending) : null, null, false);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (AdminTwoFactor::requiredFor($user)) {
            return back()->withErrors(['two_factor' => 'Admins need two-factor sign-in, so it stays on.']);
        }

        $user->turnOffTwoFactor();

        return redirect()->route('profile.edit')->with('status', 'Two-Factor Authentication has been disabled.');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            $validated['avatar_path'] = $path;

            $oldPath = $request->user()->avatar_path;
            if ($oldPath && \Storage::disk('public')->exists($oldPath)) {
                \Storage::disk('public')->delete($oldPath);
            }
        }

        $request->user()->fill(collect($validated)->only([
            'first_name', 'last_name', 'email', 'phone_number', 'avatar_path',
        ])->toArray());
        $request->user()->last_name ??= '';

        // A new address is checked; without one there is nothing to check.
        $check = $request->user()->isDirty('email') && $request->user()->email;
        if ($check) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();
        if ($check) {
            rescue(fn () => $request->user()->sendEmailVerificationNotification());
        }

        return Redirect::route('profile.edit');
    }

    public function destroy(Request $request, AccountCloser $closer): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->isLastAdmin()) {
            throw ValidationException::withMessages([
                'password' => 'You are the only admin. Make someone else an admin first.',
            ]);
        }

        try {
            $closer->close($user);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['password' => $e->getMessage()]);
        }
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
