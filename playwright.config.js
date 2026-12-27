import { defineConfig, devices } from '@playwright/test';

/*
 * The accessibility check (tests/accessibility): opens the pages on a local
 * server with a throwaway SQLite database of invented hosts and guests.
 *
 *   npm run build && npm run test:accessibility
 */
const PORT = 8021;
const DB = 'database/accessibility.sqlite';

export default defineConfig({
    testDir: 'tests/accessibility',
    fullyParallel: true,
    workers: 2,
    reporter: [['list']],
    outputDir: 'storage/playwright-results',
    use: {
        ...devices['Desktop Chrome'],
        baseURL: `http://127.0.0.1:${PORT}`,
        locale: 'en-GB',
        timezoneId: 'Africa/Nairobi',
        contextOptions: { reducedMotion: 'reduce' },
        launchOptions: { executablePath: process.env.PLAYWRIGHT_CHROMIUM || undefined },
    },
    webServer: {
        command: [
            `php -r "touch('${DB}');"`,
            'php artisan migrate:fresh --seed --force',
            'php artisan db:seed --class=TenaDatabaseSeeder --force',
            `php artisan tinker --execute="App\\Models\\User::query()->update(['email_verified_at' => now()]);"`,
            // PHP's own server, not `artisan serve`: that ignores PHP_CLI_SERVER_WORKERS and runs one
            // process, so when it died every page after it failed, and nothing said why. What this one
            // says is printed, with its exit code if it stops, but not that a free worker had no request.
            // No opcache: GitHub's PHP setup turns on its JIT compiler with it, and PHP crashed there
            // (a segmentation fault, Tena-host 162).
            `cd public && { php -q -d opcache.enable=0 -S 127.0.0.1:${PORT} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php; echo "The server stopped: $?"; } 2>&1 | grep --line-buffered -v 'Failed to poll event' >&2`,
        ].join(' && '),
        url: `http://127.0.0.1:${PORT}/login`,
        reuseExistingServer: false,
        timeout: 120_000,
        env: {
            APP_ENV: 'local',
            APP_URL: `http://127.0.0.1:${PORT}`,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: DB,
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'file',
            QUEUE_CONNECTION: 'sync',
            MAIL_MAILER: 'array',
            PHP_CLI_SERVER_WORKERS: '4',
        },
    },
});
