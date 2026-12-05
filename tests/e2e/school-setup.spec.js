import { expect, test } from '@playwright/test';
import { schoolUrl } from './support/env.js';
import { signInWithPassword, signOut } from './support/helpers.js';

// A small PNG: a 2×2 blue square.
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR4nGNQ8Z4NRAwQCgAbSgQpf4rTMgAAAABJRU5ErkJggg==', 'base64');

test('a principal fills in the school profile, adds a logo and colour, and the sign-in page shows them', async ({ page }) => {
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'School profile' }).click();
    await expect(page.getByRole('heading', { name: 'School profile', level: 1 })).toBeVisible();

    await page.getByLabel('Board').selectOption('state');
    await page.getByLabel('Town or city').fill('Coimbatore');
    await page.getByLabel('State').selectOption({ label: 'Tamil Nadu' });
    await page.getByLabel('PIN code').fill('641004');
    await page.getByLabel('UDISE+ code').fill('33020400777');
    await page.getByRole('button', { name: 'Save profile' }).click();
    await expect(page.getByText('Profile saved.')).toBeVisible();

    // The logo uploads as soon as it is chosen; the colour must be readable on white.
    const logo = page.locator('.col > .card').filter({ has: page.getByText('Square works best.') });
    await logo.locator('input[type=file]').setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: PNG });
    await expect(logo.getByRole('img', { name: 'Logo of the school' })).toBeVisible();
    await page.getByRole('textbox', { name: 'Colour', exact: true }).fill('#ffeb3b');
    await page.getByRole('button', { name: 'Save branding' }).click();
    await expect(page.getByText('This colour is too light to read on white.').first()).toBeVisible();
    await page.getByRole('textbox', { name: 'Colour', exact: true }).fill('#1b5e20');
    await page.getByRole('button', { name: 'Save branding' }).click();
    await expect(page.getByText('Branding saved.')).toBeVisible();

    // The menu now carries the logo and the colour.
    await expect(page.locator('.vm-brand img')).toBeVisible();
    await expect(page.getByRole('navigation').getByRole('link', { name: 'School profile' })).toHaveCSS('color', 'rgb(27, 94, 32)');

    await signOut(page);
    await page.goto(schoolUrl('bharathi-coimbatore', '/sign-in'));
    await expect(page.locator('main header img')).toBeVisible();
});
