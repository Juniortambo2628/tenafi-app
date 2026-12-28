<?php

namespace App\Providers;

use App\Mail\PasswordResetMail;
use App\Models\Guest;
use App\Models\Problem;
use App\Models\User;
use App\Rules\NotACommonPassword;
use App\Services\Backups;
use App\Services\MpesaService;
use App\Services\Unifi\UnifiService;
use App\Support\Phone;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Okjt\Kit\Backups\BackupService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Resolve the portal's UniFi client from admin-managed settings
        // (database) with .env as the fallback.
        $this->app->bind(UnifiService::class, fn () => UnifiService::fromSettings());
        $this->app->bind(BackupService::class, Backups::class);
        $this->app->bind(MpesaService::class, fn () => MpesaService::fromSettings());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Every place a password is chosen (registering, invitations, resets, the profile page).
        Password::defaults(fn () => Password::min(10)->rules([new NotACommonPassword]));

        // The "forgot password" email, in the wording saved in Admin -> Settings -> Emails.
        ResetPassword::toMailUsing(fn (User $user, string $token) => (new PasswordResetMail($user->name, url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false))))
            ->to($user->getEmailForPasswordReset()));

        // Everyone at a venue shares one address, so extras are limited by guest,
        // and by the number the M-Pesa prompt goes to.
        RateLimiter::for('portal-extras', function (Request $request) {
            $guest = $request->route('guest');
            $phone = Phone::toE164((string) $request->input('phone'));

            return array_values(array_filter([
                Limit::perMinutes(10, 8)->by('extras-guest:'.($guest instanceof Guest ? $guest->id : $guest)),
                $phone ? Limit::perMinutes(10, 5)->by('extras-phone:'.sha1($phone)) : null,
                Limit::perMinute(60)->by('extras-ip:'.$request->ip()),
            ]));
        });

        // What the admins hear about in the morning (problems:tell).
        Event::listen(JobFailed::class, Problem::fromJob(...));
        Event::listen(ScheduledTaskFailed::class, Problem::fromTask(...));
        Event::listen(MessageLogged::class, Problem::fromLog(...));

        // Every way in fires Login. With two-step sign-in the password step
        // fires it too, before the code, so that one doesn't count.
        Event::listen(function (Login $event) {
            if ($event->user instanceof User && ! ($event->user->two_factor_enabled && request()->is('login'))) {
                $event->user->recordSignIn();
            }
        });
    }
}
