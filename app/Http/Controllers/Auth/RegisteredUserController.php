<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PropertyTransfer;
use App\Models\User;
use App\Services\PropertyTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;

/**
 * Making a login. Nobody makes one out of nothing: /register goes to the
 * sign-up form, and the team sets the account up. Someone who is handed a
 * property makes theirs from the signed link in that email.
 */
class RegisteredUserController extends Controller
{
    public function create(): RedirectResponse
    {
        return redirect('/hosts#join');
    }

    public function createForTransfer(Request $request, PropertyTransfer $transfer)
    {
        if ($refusal = $this->refusal($transfer)) {
            return redirect()->route('login')->with('status', $refusal);
        }

        return Inertia::render('Auth/Register', [
            'action' => $request->fullUrl(),
            'email' => $transfer->to_email,
            'property' => $transfer->property->name,
        ]);
    }

    public function storeForTransfer(Request $request, PropertyTransfer $transfer)
    {
        if ($refusal = $this->refusal($transfer)) {
            return redirect()->route('login')->with('status', $refusal);
        }

        $data = $request->validate([
            'first_name' => 'required|string|max:50',
            'last_name' => 'nullable|string|max:50',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = $this->login($transfer) ?? new User([
            'username' => Str::slug($data['first_name']).'-'.Str::lower(Str::random(6)),
            'email' => $transfer->to_email,
        ]);
        $user->forceFill([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? '',
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
            'role' => 'host',
            'account_type' => $transfer->fromUser->account_type,
            // The link reached them, which checks the address.
            'email_verified_at' => now(),
        ])->save();

        if ($user->two_factor_enabled) {
            return TwoFactorController::ask($request, $user);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('host.transfers.index');
    }

    /** Why this link can't make a login, or null. */
    private function refusal(PropertyTransfer $transfer): ?string
    {
        abort_unless(PropertyTransferService::enabled(), 404);
        if (! $transfer->isPending() || ! $transfer->property) {
            return 'That offer is no longer open. Ask the owner to send it again.';
        }
        $login = $this->login($transfer);

        return match (true) {
            // A guest's login becomes their host account; anyone else keeps what they have.
            ! $login || $login->isGuest() => null,
            $login->isHost() && ! $login->isTeamMember() => 'You already have an account. Sign in, then open Properties → Transfers.',
            default => 'That email already has another kind of TenaFi login. Ask the owner to offer the property to a different email address.',
        };
    }

    private function login(PropertyTransfer $transfer): ?User
    {
        return User::whereRaw('LOWER(email) = ?', [PropertyTransfer::normalizeEmail($transfer->to_email)])->first();
    }
}
