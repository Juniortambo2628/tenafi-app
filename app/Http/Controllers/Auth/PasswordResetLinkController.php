<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SignupConversionService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

use function Illuminate\Support\defer;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    /**
     * Send a link to an email, or to a phone for an account without one. The
     * answer is the same whether or not there's an account.
     */
    public function store(Request $request, SignupConversionService $invites): RedirectResponse
    {
        $request->validate(['email' => 'required|string|max:100']);
        $to = trim($request->string('email'));
        $said = back()->with('status', 'If that’s a TenaFi login, a link to choose a new password is on its way. Nothing after a few minutes? Ask us for one.');

        if (str_contains($to, '@')) {
            $request->validate(['email' => 'email']);
            Password::sendResetLink(['email' => $to]);

            return $said;
        }

        $phone = Phone::toE164($to);
        if (! Phone::isValid($phone)) {
            throw ValidationException::withMessages(['email' => 'Enter your email address, or a phone number such as 0712 345 678.']);
        }

        // A text costs money and lands on someone's phone: one a minute and five a day to a number.
        $tries = ["reset-phone-minute:{$phone}" => [1, 60], "reset-phone-day:{$phone}" => [5, 86400], "reset-phone-from:{$request->ip()}" => [10, 3600]];
        foreach ($tries as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $said;
            }
        }
        foreach ($tries as $key => [, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        if ($user = User::where('phone_number', $phone)->first()) {
            // After the answer, so how long it takes says nothing either.
            defer(fn () => $invites->invite($user, ['whatsapp'], reset: true));
        }

        return $said;
    }
}
