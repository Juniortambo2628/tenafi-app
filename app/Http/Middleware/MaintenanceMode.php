<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin → Settings → Maintenance Mode. While it is on, admins use the site as
 * usual and everyone else gets the "back soon" page (503, so search engines
 * keep the pages they have).
 */
class MaintenanceMode
{
    /**
     * Paths that keep working: signing in (how an admin gets back in), guests
     * getting online, payment results, and links already sent to people.
     */
    protected const OPEN = [
        'login', 'logout', 'two-factor-challenge', 'forgot-password', 'reset-password', 'reset-password/*', 'passkeys/*', 'sanctum/csrf-cookie',
        'portal', 'portal/*', 'guest/s/*', 'places/*',
        'api/mpesa/*', 'api/whatsapp/*', 'api/sms/*',
        'c/*', 'r/*', 'transfers/*/cancel',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Setting::getValue('maintenance_mode', false) || $request->user()?->isAdmin() || $request->is(...self::OPEN)) {
            return $next($request);
        }

        // A page already open in the app: load it afresh, so the notice fills the screen.
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->isMethod('GET') ? $request->fullUrl() : url()->previous('/'));
        }

        $headers = ['Retry-After' => 3600];

        return $request->expectsJson()
            ? response()->json(['message' => 'We are doing some maintenance. Please try again soon.'], 503, $headers)
            : response()->view('errors.503', [], 503, $headers);
    }
}
