<?php

use App\Http\Middleware\AccountOwnerOnly;
use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\AdminTwoFactor;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HostOnly;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\StaffOnly;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Okjt\Kit\Console\CreateBackup;
use Okjt\Kit\Console\VerifyBackup;
use Okjt\Kit\Http\Middleware\SecurityHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // The kit's backup commands (the rest of its provider stays out: config/okjt.php).
    ->withCommands([CreateBackup::class, VerifyBackup::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // Security headers on every page and API answer (config/okjt.php).
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            MaintenanceMode::class,
            HandleInertiaRequests::class,
            AdminTwoFactor::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'admin' => AdminOnly::class,
            'staff' => StaffOnly::class,
            'host' => HostOnly::class,
            'account.owner' => AccountOwnerOnly::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'admin/landing/sections/*/media',
            // Pre-auth captive-portal devices may not retain a session cookie;
            // this endpoint carries all it needs in hidden fields.
            'portal/connect',
            // Signed for one guest instead (PortalExtrasController).
            'portal/extras/*',
            // Safaricom posts M-Pesa results server-to-server (no session).
            'api/mpesa/*',
            'api/whatsapp/*',
            'api/sms/*',
            // Sent as a page closes, which can't carry the token.
            'client-errors',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->reportable(function (Throwable $e) {
            Log::error('Unhandled exception: '.$e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
        });

        $exceptions->renderable(function (Throwable $e) {
            $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;
            if ($status < 400) {
                $status = 500;
            }

            // Inertia sends its forms as AJAX, but they are page visits: go back with
            // the errors (Inertia shows them on the form), never a JSON reply.
            $isInertia = (bool) request()->header('X-Inertia');

            if ($e instanceof ValidationException) {
                if (! $isInertia && (request()->expectsJson() || request()->header('X-Requested-With'))) {
                    return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
                }

                return redirect($e->redirectTo ?? url()->previous())
                    ->withErrors($e->errors(), $e->errorBag)
                    ->withInput(request()->except(['current_password', 'password', 'password_confirmation']));
            }

            // Signed out while the page was open: to the sign-in page, then back.
            if ($isInertia && $e instanceof AuthenticationException) {
                return redirect()->guest(route('login'));
            }

            // JSON / AJAX requests
            if (request()->expectsJson() || request()->header('X-Requested-With')) {
                if ($e instanceof AuthenticationException) {
                    return response()->json(['message' => 'Unauthenticated.'], 401);
                }

                // Our own wording: an exception's can name files, tables or classes.
                // It is in the log. A reason given with abort(403, ...) or the like still shows.
                $message = match (true) {
                    $status === 404 => 'We couldn’t find that.',
                    $status === 405 => 'That can’t be done here.',
                    $status === 419 => 'This page has expired. Refresh it and try again.',
                    $status === 429 => 'Too many requests. Please wait a little and try again.',
                    $status === 503 => 'We are doing some maintenance. Please try again soon.',
                    $status >= 500 => 'Something went wrong on our side. Please try again.',
                    default => $e->getMessage() ?: 'We couldn’t complete that request.',
                };

                return response()->json(['message' => $message, 'error' => $message], $status);
            }

            // Unauthenticated web users → redirect to login
            if ($e instanceof AuthenticationException) {
                return redirect()->route('login');
            }

            // Standard web requests → render Blade error page
            $titles = [
                404 => 'Page Not Found',
                403 => 'Access Denied',
                405 => 'Method Not Allowed',
                419 => 'Session Expired',
                429 => 'Too Many Requests',
                500 => 'Server Error',
                503 => 'Maintenance Mode',
            ];

            // Not every status has its own page (e.g. 410, 422): fall back to the
            // shared layout instead of throwing "View [errors.xxx] not found",
            // which turned those responses into 500s.
            if (view()->exists('errors.'.$status)) {
                return response()->view('errors.'.$status, [
                    'status' => $status,
                    'title' => $titles[$status] ?? 'Error',
                    'message' => $e->getMessage(),
                ], $status);
            }

            return response()->view('errors.layout', [
                'status' => $status,
                'title' => $titles[$status] ?? 'Something went wrong',
                'message' => 'We couldn\'t complete that request. Go back and try again, or head to the home page.',
            ], $status);
        });
    })->create();
