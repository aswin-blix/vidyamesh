import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Withdrawal and re-admission (decision 106). A Class 1 B student, re-admitted at the end (without
| her roll number, which re-admission gives anew); no other journey uses Class 1 B.
*/
test('the school admin withdraws a student, finds her among those who left, and re-admits her', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 1 B' });
    await expect(page.getByRole('row').nth(1)).toContainText('Class 1 B');
    const link = page.getByRole('row').nth(1).getByRole('link');
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();

    const card = page.getByRole('region', { name: 'Leaving and coming back' });
    await expect(card.getByText('Studying here since admission.')).toBeVisible();
    await card.getByRole('button', { name: 'Withdraw or strike off' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('textbox', { name: 'Reason' }).fill('Family moved to Hosur');
    await dialog.getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByText(`${name} is withdrawn.`)).toBeVisible();
    await expect(page.getByRole('region', { name: 'Summary' }).getByText('Withdrawn')).toBeVisible();
    await expect(card.getByText('Family moved to Hosur')).toBeVisible();

    await menu.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Show only' }).selectOption({ label: 'Who left this year' });
    await expect(page.getByRole('row').filter({ hasText: name })).toHaveCount(1);
    await page.getByRole('row').filter({ hasText: name }).getByRole('link').first().click();

    await card.getByRole('button', { name: 'Re-admit' }).click();
    await dialog.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 1 B · 2026-27' });
    await dialog.getByRole('textbox', { name: 'Reason' }).fill('The family came back');
    await dialog.getByRole('button', { name: 'Re-admit' }).click();
    await expect(page.getByText(`${name} is re-admitted.`)).toBeVisible();
    await expect(page.getByRole('region', { name: 'Summary' }).getByText('Studying')).toBeVisible();
});
