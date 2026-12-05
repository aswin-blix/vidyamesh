import { expect, test } from '@playwright/test';
import { schoolUrl } from './support/env.js';
import { signInWithPassword, signOut, totp } from './support/helpers.js';

test('the super admin turns on two-step sign-in, then signs in with a recovery code', async ({ page }) => {
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');

    // The console asks for two-step sign-in before anything else.
    await expect(page.getByText('Two-step sign-in is required for your role here.').first()).toBeVisible();
    await page.goto(schoolUrl('admin', '/account'));

    await page.getByRole('button', { name: 'Turn on' }).click();
    await page.getByLabel('Enter your password to continue').fill('Vidyamesh-Demo-2027');
    await page.getByRole('button', { name: 'Continue' }).click();

    const uri = await page.getByRole('link', { name: 'Or open it in the authenticator app on this device' }).getAttribute('href');
    const secret = new URL(uri).searchParams.get('secret');
    await page.getByLabel('Authenticator code').fill(totp(secret));
    await page.getByRole('button', { name: 'Turn on' }).click();

    const codes = page.locator('ul.font-monospace li');
    await expect(codes.first()).toBeVisible();
    const recoveryCode = (await codes.first().textContent()).trim();
    await page.getByRole('button', { name: 'I have saved them' }).click();
    await expect(page.getByText('On', { exact: true })).toBeVisible();

    // Sign out, and back in: now a second step is asked for.
    await signOut(page);
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');

    await page.getByRole('button', { name: 'Use a recovery code instead' }).click();
    await page.getByLabel('Recovery code').fill(recoveryCode);
    await page.getByRole('button', { name: 'Continue' }).click();

    await expect(page.getByRole('heading', { name: 'Welcome, Meena Iyer' })).toBeVisible();
});
