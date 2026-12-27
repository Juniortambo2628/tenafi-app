<?php

namespace App\Providers;

use App\Models\User;
use App\Services\MpesaService;
use App\Services\Unifi\UnifiService;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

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
        $this->app->bind(MpesaService::class, fn () => MpesaService::fromSettings());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Every way in fires Login. With two-step sign-in the password step
        // fires it too, before the code, so that one doesn't count.
        Event::listen(function (Login $event) {
            if ($event->user instanceof User && ! ($event->user->two_factor_enabled && request()->is('login'))) {
                $event->user->recordSignIn();
            }
        });
    }
}
