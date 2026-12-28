<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin → Settings → Admin sign-in. While it is on, an admin who hasn't set up
 * two-factor sign-in can open only what they need to set it up. Public pages
 * stay as they are.
 */
class AdminTwoFactor
{
    public const SETTING = 'admin_two_factor_required';

    /** Setting it up, confirming who they are, and signing out. */
    private const OPEN = ['profile.edit', 'profile.two-factor.confirm', 'password.confirm', 'verification.*', 'logout'];

    public static function required(): bool
    {
        return Setting::getValue(self::SETTING, '0') === '1';
    }

    /** They're an admin and it is switched on, so it can't be turned off on their account. */
    public static function requiredFor(User $user): bool
    {
        return $user->isAdmin() && self::required();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $route = $request->route();

        if (! $user || $user->hasTwoFactor() || ! self::requiredFor($user)
            || ! $route || ! in_array('auth', $route->gatherMiddleware(), true) || $request->routeIs(...self::OPEN)) {
            return $next($request);
        }

        $message = 'Admins need two-factor sign-in. Set it up here to carry on.';

        return $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json(['message' => $message], 403)
            : redirect()->route('profile.edit', ['view' => 'two-factor'])->with('info', $message);
    }
}
