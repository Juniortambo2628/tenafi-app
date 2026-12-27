import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

/*
 * What axe finds against WCAG A and AA on the public pages and the admin's
 * and host's pages, on a phone and a laptop: names for screen readers,
 * labels, contrast, zoom. Automatic checks find only some problems.
 *
 * Admin → System is left out: it reads MySQL's own tables, and this runs on SQLite.
 */
const WCAG = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const SIZES = { phone: { width: 390, height: 844 }, laptop: { width: 1280, height: 844 } };
// Invented accounts, from TenaDatabaseSeeder.
const PEOPLE = {
    'a visitor': { pages: ['/', '/hosts.html', '/business.html', '/help', '/privacy', '/terms', '/waitlist', '/login', '/register', '/forgot-password'] },
    'an admin': {
        email: 'admin@tena.com',
        pages: ['dashboard', 'devices', 'event-quotes', 'hosts', 'landing', 'mpesa', 'payments', 'policies', 'policies/create', 'registrations', 'settings', 'transfers', 'users', 'wifi'].map((page) => `/admin/${page}`),
    },
    'a host': {
        email: 'host@tena.com',
        pages: ['/profile', '/profile/notifications', ...['dashboard', 'access-points', 'amenities', 'billing', 'guests', 'marketing', 'marketing/create', 'orders', 'properties', 'properties/1/edit'].map((page) => `/host/${page}`)],
    },
};

// The menu's white links lie on a dark photo; axe reads the page's colour behind it.
const onPhoto = (rule, node) => rule.id === 'color-contrast' && /text-white\/8[05]/.test(node.html);

async function findings(page) {
    const { violations } = await new AxeBuilder({ page }).withTags(WCAG).analyze();
    return violations.flatMap((v) => v.nodes.filter((n) => !onPhoto(v, n)).map((n) => `${v.id}, ${n.target.join(' ')}: ${n.any[0]?.message ?? v.help}`));
}

for (const [size, viewport] of Object.entries(SIZES)) {
    for (const [who, { email, pages }] of Object.entries(PEOPLE)) {
        test(`${who} on a ${size}`, async ({ page }) => {
            test.setTimeout(30_000 + pages.length * 15_000);
            await page.setViewportSize(viewport);
            await page.addInitScript(() => localStorage.setItem('cookies-consent', 'declined'));
            // Fonts and photos from elsewhere: slow, and the check doesn't need them.
            await page.route((url) => url.hostname !== '127.0.0.1', (route) => route.abort());
            if (email) {
                await page.goto('/login');
                await page.getByLabel('Email or phone').fill(email);
                await page.getByLabel('Password', { exact: true }).fill('password');
                await page.getByRole('button', { name: 'Sign In', exact: true }).click();
                await page.waitForURL((url) => !url.pathname.startsWith('/login'));
            }
            for (const path of pages) {
                const response = await page.goto(path);
                expect(response.status(), path).toBe(200);
                if (email) expect(new URL(page.url()).pathname, `${path} opened`).toBe(path);
                await expect(page.locator('h1, h2').first()).toBeVisible();
                await page.waitForTimeout(700);
                expect.soft(await findings(page), path).toEqual([]);
                // A phone's bar shows icons only: a button without one is a blank circle.
                const blank = await page.locator('.okjt-btn').evaluateAll((all) => all
                    .filter((el) => el.checkVisibility() && !el.innerText.trim() && !el.querySelector('svg, img, i'))
                    .map((el) => el.getAttribute('aria-label') ?? el.outerHTML.slice(0, 120)));
                expect.soft(blank, `${path}: buttons with nothing in them`).toEqual([]);
            }
        });
    }
}
