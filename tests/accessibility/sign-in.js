/** Signs in as one of TenaDatabaseSeeder's invented people. */
export async function signIn(page, email) {
    await page.goto('/login');
    await page.getByLabel('Email or phone').fill(email);
    await page.getByLabel('Password', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Sign In', exact: true }).click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
}

/** Fonts and photos from elsewhere (slow, not needed), and the cookie card, stay away. */
export async function quiet(page) {
    await page.addInitScript(() => localStorage.setItem('cookies-consent', 'declined'));
    await page.route((url) => url.hostname !== '127.0.0.1', (route) => route.abort());
}
