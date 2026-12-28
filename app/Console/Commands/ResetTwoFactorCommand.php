<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** For someone who has lost their phone and their recovery codes. Run on the server, by a person who knows it's them. */
class ResetTwoFactorCommand extends Command
{
    protected $signature = 'tenafi:reset-two-factor {email : The email address they sign in with}';

    protected $description = 'Turn two-factor sign-in off for one account, so they can sign in with their password and set it up again';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }
        if (! $user->two_factor_enabled) {
            $this->info('Two-factor sign-in is already off for this account.');

            return self::SUCCESS;
        }
        if (! $this->confirm("Turn two-factor sign-in off for {$user->email} ({$user->role})? Only do this once you know it's them asking.")) {
            return self::FAILURE;
        }

        $user->turnOffTwoFactor();
        $this->info('Done. They sign in with their password. An admin is asked to set it up again if it is required.');

        return self::SUCCESS;
    }
}
