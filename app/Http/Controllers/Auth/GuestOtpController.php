<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\Guest;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;

use function Illuminate\Support\defer;

class GuestOtpController extends Controller
{
    /** Wrong codes allowed before a new one is needed. */
    private const TRIES = 5;

    public function __construct(
        protected OtpService $otpService,
    ) {
        //
    }

    /**
     * Show the guest login form.
     */
    public function create()
    {
        return Inertia::render('Guest/Login');
    }

    /**
     * Send an OTP to the guest's email.
     */
    public function store(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $email = $this->address($request);

        // Venues share one connection between many guests, so that limit is a wide one.
        $limits = ['guest-code-to:'.sha1($email) => 5, 'guest-code-from:'.$request->ip() => 60];
        foreach ($limits as $key => $most) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

                return back()->withErrors(['email' => "Too many codes asked for. Try again in {$minutes} ".Str::plural('minute', $minutes).'.']);
            }
        }
        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key, 3600);
        }
        RateLimiter::clear($this->triesKey($email));

        // The answer is the same for every address, and as quick: the code goes out after it.
        defer(function () use ($email) {
            if ($guest = $this->guestWith($email)) {
                $this->otpService->send($email, 'guest_login', ['guest_id' => $guest->id]);
            }
        });

        return redirect()->route('guest.otp.verify.form', ['email' => $email])
            ->with('success', 'If that email is on a guest list, a code is on its way to it.');
    }

    /**
     * Show the OTP verification form.
     */
    public function verifyForm(Request $request)
    {
        return Inertia::render('Guest/VerifyOtp', [
            'email' => $request->input('email'),
        ]);
    }

    /**
     * Verify the OTP and log the guest in.
     */
    public function verify(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
            'code' => 'required|digits:6',
        ]);

        $email = $this->address($request);

        // Five tries at a code. Counted before the code is looked at, so tries sent together all count.
        if (RateLimiter::increment($this->triesKey($email), 3600) > self::TRIES) {
            return back()->withErrors(['code' => 'Too many wrong codes. Go back and ask for a new one.']);
        }

        $otp = $this->otpService->verify($email, $request->input('code'), 'guest_login');
        $guest = $otp ? $this->guestWith($email) : null;

        if (! $guest) {
            return back()->withErrors(['code' => 'That code isn’t right, or it has run out.']);
        }

        RateLimiter::clear($this->triesKey($email));

        // Create or update a guest user account linked to this guest record.
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'username' => $email,
                'first_name' => $guest->first_name,
                'last_name' => $guest->last_name,
                'password' => Hash::make(Str::random(64)),
                'role' => 'guest',
                'email_verified_at' => now(),
            ]
        );

        // The database matches accented look-alikes: only this exact address will do.
        if (Str::lower($user->email) !== $email) {
            return back()->withErrors(['code' => 'We couldn’t sign you in with that email. Please contact support.']);
        }

        // Hosts, staff and admins can be on a guest list too. Their account stays
        // as it is, and they sign in to it the usual way.
        if (! $user->isGuest()) {
            return redirect()->route('login')
                ->with('status', 'This email has a TenaFi account. Sign in here with your password.');
        }

        if ($user->wasRecentlyCreated) {
            Mail::to($user->email)->send(new WelcomeMail(
                name: $user->first_name,
                actionUrl: route('guest.login'),
            ));
        }

        // Every stay under this address is theirs, at every property.
        $this->guestsWith($email)->whereNull('user_id')->each->update(['user_id' => $user->id]);

        if ($user->two_factor_enabled) {
            $request->session()->put('url.intended', route('guest.portal'));

            return TwoFactorController::ask($request, $user);
        }

        Auth::login($user);

        return redirect()->route('guest.portal')->with('success', 'Welcome back.');
    }

    private function address(Request $request): string
    {
        return Str::lower(trim($request->input('email')));
    }

    private function triesKey(string $email): string
    {
        return 'guest-code-tries:'.sha1($email);
    }

    /** The guest with this exact address, not an accented look-alike. */
    private function guestWith(string $email): ?Guest
    {
        return $this->guestsWith($email)->first();
    }

    /** @return Collection<int, Guest> their record at each property, the exact address only */
    private function guestsWith(string $email): Collection
    {
        return Guest::where('email', $email)->latest('id')->get()->filter(fn (Guest $guest) => Str::lower($guest->email) === $email);
    }

    /**
     * Log the guest out.
     */
    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('guest.login');
    }
}
