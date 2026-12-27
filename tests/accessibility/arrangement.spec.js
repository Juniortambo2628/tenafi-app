import { test, expect } from '@playwright/test';
import { expectFitsViewport } from '@okjt/dashboard/testing';
import { quiet, signIn } from './sign-in.js';

/*
 * One arrangement for every dashboard page (Layouts/PageShell): on a laptop
 * each part of each page fits the screen, with the side panel beside one card
 * whose inside scrolls. A new dashboard page is added here.
 *
 * Left out: Admin → System (it reads MySQL's own tables, and this runs on
 * SQLite), and pages that need a record the example data doesn't have.
 */
const PEOPLE = {
    admin: {
        email: 'admin@tena.com',
        pages: ['dashboard', 'devices', 'event-quotes', 'hosts', 'hosts/2', 'landing', 'mpesa', 'payments', 'payments/hosts', 'policies', 'policies/create', 'policies/privacy-policy', 'policies/privacy-policy/edit', 'registrations', 'settings', 'transfers', 'users', 'users/2', 'users/create', 'wifi'].map((page) => `/admin/${page}`),
    },
    host: {
        email: 'host@tena.com',
        pages: ['/help', '/profile', '/profile/notifications', ...['dashboard', 'access-points', 'amenities', 'billing', 'guests', 'guests/1', 'marketing', 'marketing/create', 'orders', 'properties', 'properties/1', 'properties/1/edit', 'properties/1/splash'].map((page) => `/host/${page}`)],
    },
    staff: { email: 'staff@tena.com', pages: ['/staff/dashboard'] },
};

for (const [who, { email, pages }] of Object.entries(PEOPLE)) {
    test(`${who}: every page has the side panel and fits the screen`, async ({ page }) => {
        test.setTimeout(30_000 + pages.length * 8_000);
        await page.setViewportSize({ width: 1280, height: 720 });
        await quiet(page);
        await signIn(page, email);

        for (const path of pages) {
            await page.goto(path);
            expect(new URL(page.url()).pathname, `${path} opened`).toBe(path);
            const panel = page.locator('aside[data-side-panel]');
            await expect.soft(panel, `${path}: its side panel`).toBeVisible();
            if (!await panel.isVisible()) continue;

            // The CMS's panel goes to other pages, which are the same page.
            const parts = path === '/admin/landing' ? [] : await panel.locator('nav button, ul button').all();
            for (const part of [null, ...parts]) {
                const name = part ? `${path}, ${(await part.innerText()).trim()}` : path;
                await part?.click();
                await page.waitForTimeout(part ? 150 : 400);
                await expect.soft(expectFitsViewport(page), name).resolves.toBeUndefined();
                // One card beside the panel, and it is as tall as the panel.
                const gap = await page.evaluate(() => {
                    const bottom = (el) => el.getBoundingClientRect().bottom;
                    const side = document.querySelector('aside[data-side-panel]');
                    return Math.round(Math.max(...[...side.previousElementSibling.children].flatMap((el) => (getComputedStyle(el).display === 'contents' ? [...el.children] : [el])).map(bottom)) - bottom(side));
                });
                expect.soft(Math.abs(gap), `${name}: the card ends where the panel does`).toBeLessThanOrEqual(2);
            }
        }
    });
}
