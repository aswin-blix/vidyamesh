import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Charging late fees (decision 117). The demo's 2026-27 rule charges ₹10 a day after seven grace
| days, at most ₹500. Charging them gives every overdue installment of the school its late fee,
| so this journey is named to run after all the others (it changes every student's dues). The
| accountant charges them, a student's overdue installment shows its late fee, and charging again
| the same day changes nothing.
*/
test('the accountant charges the year\'s late fees, and a student\'s overdue installment carries one', async ({ page }) => {
    test.setTimeout(120_000);
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Late fee rules' }).click();
    await expect(page.getByRole('heading', { name: 'Late fee rules', level: 1 })).toBeVisible();

    await page.getByRole('button', { name: 'Charge late fees now' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Charge late fees' }).click();
    await expect(page.getByText(/^Late fees charged: \d+ new, 0 grown\.$/)).toBeVisible({ timeout: 90_000 });

    // Class 8 B's fourth student: their first quarter is long overdue, so its late fee is the cap.
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 8 B' });
    const rows = page.getByRole('row').filter({ has: page.getByRole('link') });
    await expect(rows).toHaveCount(13);
    await rows.nth(3).getByRole('link').click();
    const dues = page.locator('.card', { has: page.getByRole('heading', { name: 'Dues' }) });
    const late = dues.getByRole('row', { name: /Late fee: Tuition Fee/ }).first();
    await expect(late).toContainText('₹500.00');
    await expect(dues.getByText('Late fee charged: ₹500.00').first()).toBeVisible();

    // Again the same day: nothing changes.
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Late fee rules' }).click();
    await page.getByRole('button', { name: 'Charge late fees now' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Charge late fees' }).click();
    await expect(page.getByText('No late fee to charge or change today.')).toBeVisible({ timeout: 90_000 });
});
