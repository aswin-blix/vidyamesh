import { expect, test } from '@playwright/test';
import { schoolUrl } from './support/env.js';
import { signInWithPassword, signOut, totp } from './support/helpers.js';

// The console journey needs the two-step sign-in the first journey turns on.
test.describe.configure({ mode: 'serial' });
let secret = null;

test('the super admin turns on two-step sign-in, then signs in with a recovery code', async ({ page }) => {
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');

    // The console asks for two-step sign-in before anything else.
    await expect(page.getByText('Two-step sign-in is required for your role here.').first()).toBeVisible();
    await page.goto(schoolUrl('admin', '/account'));

    await page.getByRole('button', { name: 'Turn on' }).click();
    await page.getByLabel('Enter your password to continue').fill('Vidyamesh-Demo-2027');
    await page.getByRole('button', { name: 'Continue' }).click();

    const uri = await page.getByRole('link', { name: 'Or open it in the authenticator app on this device' }).getAttribute('href');
    secret = new URL(uri).searchParams.get('secret');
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

test('the super admin adds an organization with its school, a custom domain, and suspends it', async ({ page }) => {
    test.skip(secret === null, 'needs the two-step sign-in from the journey above');
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');
    // A code from the next 30-second step: the one used to turn it on cannot be used again.
    await page.getByLabel('Authenticator code').fill(totp(secret, Date.now() + 30_000));
    await page.getByRole('button', { name: 'Continue' }).click();

    await page.getByRole('navigation').getByRole('link', { name: 'Organizations' }).click();
    await expect(page.getByRole('link', { name: 'Sri Vidya Educational Trust' })).toBeVisible();

    await page.getByRole('button', { name: 'Add an organization' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByLabel('Name of the trust, society or company').fill('Kaveri Educational Society');
    await drawer.getByLabel('Type').selectOption('society');
    await drawer.getByLabel('GSTIN').fill('33aabck1234m1z5');
    await drawer.getByRole('textbox', { name: 'School name', exact: true }).fill('Kaveri Vidyalaya, Tiruchirappalli');
    await drawer.getByLabel('UDISE code').fill('33240100512');
    await page.getByRole('button', { name: 'Create' }).click();

    await expect(page.getByRole('heading', { name: 'Kaveri Educational Society' })).toBeVisible();
    await expect(page.getByText('33AABCK1234M1Z5')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Kaveri Vidyalaya, Tiruchirappalli/ })).toBeVisible();
    await expect(page.getByText('kaveri-vidyalaya-tiruchirappalli.vidyamesh.localhost')).toBeVisible();

    // A custom domain waits for its DNS record; this one never gets it.
    await page.getByRole('button', { name: 'Add a domain: Kaveri Vidyalaya, Tiruchirappalli' }).click();
    await page.getByRole('dialog').getByLabel('Domain').fill('erp.kaveri-vidyalaya.example');
    await page.getByRole('dialog').getByRole('button', { name: 'Add a domain' }).click();
    await expect(page.getByText('_vidyamesh.erp.kaveri-vidyalaya.example')).toBeVisible();
    await page.getByRole('button', { name: 'Check now' }).click();
    await expect(page.getByText('The DNS record for erp.kaveri-vidyalaya.example is not there yet.', { exact: false })).toBeVisible();

    await page.getByRole('button', { name: 'Remove' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('erp.kaveri-vidyalaya.example is removed.')).toBeVisible();
    await expect(page.locator('code', { hasText: 'erp.kaveri-vidyalaya.example' })).toHaveCount(0);

    // Suspending asks for a reason.
    await page.getByRole('button', { name: 'Change status' }).click();
    const modal = page.getByRole('dialog');
    await modal.getByLabel('Status').selectOption('suspended');
    await expect(modal.getByText('Its schools become read-only')).toBeVisible();
    await modal.getByLabel('Reason (kept in the log)').fill('Subscription unpaid for three months');
    await modal.getByRole('button', { name: 'Change status' }).click();
    await expect(page.getByText('The status is changed.')).toBeVisible();
    await expect(page.getByRole('main').getByText('Suspended').first()).toBeVisible();
});
