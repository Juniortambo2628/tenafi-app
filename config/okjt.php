<?php

use App\Privacy\PersonEraser;
use App\Services\Backups;
use Okjt\Kit\Backups\BackupCreated;

/*
 * The OKJT kit's settings (okjt/laravel-kit). Only its security headers,
 * backups, health checks, browser error reports and requests to delete
 * someone's details are used here, so the package isn't auto-discovered (composer.json) and its
 * routes, schedule and commands stay out.
 */
return [
    // Every night (routes/console.php), in storage/app/backups, which the web can't reach.
    'backups' => [
        'service' => Backups::class,
        'auto' => false,
        'mail' => BackupCreated::class,
        // A copy somewhere other than this server, once a disk is set up for it.
        'offsite' => ['disk' => env('BACKUP_OFFSITE_DISK') ?: null, 'path' => 'backups', 'email' => null],
        'skipped_tables' => [
            'migrations', 'personal_access_tokens', 'sessions', 'cache', 'cache_locks',
            'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
            // The WiFi log is only kept for 30 days, and counts of what went wrong too.
            'wifi_events', 'problems',
        ],
    ],

    // Admin → System and the morning notice (App\Services\SystemHealth adds background jobs and backups).
    'health' => ['defaults' => ['database', 'cache', 'mail', 'storage', 'app'], 'checks' => [], 'scheduler' => false],

    // Browser errors (storage/logs/client-errors-*.log, 7 days). Nothing is kept from
    // the pages emailed, texted or printed links open, whose address is itself a
    // key. The same pages are named in resources/js/lib/errorReports.js.
    'client_errors' => ['skip_paths' => [
        'reset-password', 'verify-email', 'invitation', 'delete-my-details', 'transfers', 'portal/extras', 'c/', 'r/',
    ]],

    // /delete-my-details and Admin → Delete Requests. Nothing is deleted by age:
    // TODO(legal review): how long guests, visitors, staff sign-ins and payments are kept (retention).
    'privacy' => ['erasure_days' => 14, 'erasers' => [PersonEraser::class], 'retention' => [], 'per_workspace' => false],

    'security_headers' => [
        'enabled' => true,
        'headers' => [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Strict-Transport-Security' => 'max-age=31536000',
        ],
        // Who may put these pages in a frame, and what may run inside them. The
        // rest of the kit's policy (which hosts scripts, pictures and calls may
        // use) stays off until the signed-in pages are checked against it.
        'csp' => [
            'frame-ancestors' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'self'"],
        ],
        'csp_extra' => [],
        'csp_report_only' => false,
    ],
];
