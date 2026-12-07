import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| The full Aadhaar number (decision 96): the school admin switches it on in Settings → Modules,
| keeps a student's whole number, sees it only when she asks, and switches it off again. Class 4 A
| at Chennai is used by no other journey, and the part ends switched off as the demo data has it.
*/
test('the school admin switches on the full Aadhaar number, keeps a student\'s, shows it, and switches it off', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });

    // Settings → Modules lists it under Students, which is always on.
    await menu.getByRole('link', { name: 'Modules', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Students', level: 2 })).toBeVisible();
    await expect(page.getByText('Always on')).toBeVisible();
    const part = page.getByRole('listitem').filter({ hasText: 'Full Aadhaar number' }).last();
    await part.getByRole('button', { name: 'Switch on' }).click();
    await expect(page.getByText('Switched on: Full Aadhaar number')).toBeVisible();
    await expect(part.getByText('On', { exact: true })).toBeVisible();

    // A student of Class 4 A gets her whole number; a mistyped one is caught.
    await menu.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 4 A' });
    await expect(page.getByRole('row')).toHaveCount(14);
    const link = page.getByRole('row').nth(1).getByRole('link');
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();

    await page.getByRole('link', { name: 'Change details' }).click();
    const field = page.getByRole('textbox', { name: 'Aadhaar number' });
    await field.fill('5274 1936 5084');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('This is not an Aadhaar number. Check the 12 digits on the card.').first()).toBeVisible();
    await field.fill('5274 1936 5085');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText(`Details of ${name} saved.`)).toBeVisible();

    // Masked on her page; whole only when asked for, and each look is logged.
    await expect(page.getByText('XXXX-XXXX-5085')).toBeVisible();
    await expect(page.getByText('Each look at the full number is written to the audit log.')).toBeVisible();
    await page.getByRole('button', { name: 'Show the full number' }).click();
    await expect(page.getByText('5274 1936 5085')).toBeVisible();
    await page.getByRole('button', { name: 'Hide' }).click();
    await expect(page.getByText('XXXX-XXXX-5085')).toBeVisible();

    // The form keeps it without showing it.
    await page.getByRole('link', { name: 'Change details' }).click();
    await expect(page.getByText('Kept: XXXX-XXXX-5085. Type the whole number only to change it.')).toBeVisible();
    await expect(field).toHaveValue('');
    await page.goBack();

    // Switched off, with a reason: the number is hidden and kept.
    await menu.getByRole('link', { name: 'Modules', exact: true }).click();
    await part.getByRole('button', { name: 'Switch off' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Why are you switching it off?').fill('The trust decided to keep only the last four digits');
    await dialog.getByRole('button', { name: 'Switch off' }).click();
    await expect(page.getByText('Full Aadhaar number is switched off')).toBeVisible();

    await page.goBack();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    await expect(page.getByText('XXXX-XXXX-5085')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Show the full number' })).toHaveCount(0);
});
