import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Search across the school (decision 99). Reads only.
*/
test('the school admin opens search with Ctrl+K, finds a student by name and opens her page with Enter', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 2 A' });
    await expect(page.getByRole('row')).toHaveCount(14);
    const name = (await page.getByRole('row').nth(1).getByRole('link').textContent()).trim();
    const admission = (await page.getByRole('row').nth(1).getByRole('cell').nth(1).textContent()).trim();
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Home', exact: true }).click();

    await page.keyboard.press('Control+k');
    const dialog = page.getByRole('dialog', { name: 'Search' });
    const box = dialog.getByRole('combobox', { name: 'Search for a student or guardian' });
    await expect(box).toBeFocused();
    await box.fill(admission);
    const option = dialog.getByRole('option').filter({ hasText: name }).first();
    await expect(option).toBeVisible();
    await expect(option).toContainText('Class 2 A');
    await expect(dialog.getByRole('option').first()).toHaveAttribute('aria-selected', 'true');
    await box.press('Enter');
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    await expect(dialog).toHaveCount(0);

    // The button opens it too; nothing found says so.
    await page.getByRole('button', { name: 'Search the school' }).click();
    await dialog.getByRole('combobox', { name: 'Search for a student or guardian' }).fill('zzqx');
    await expect(dialog.getByText('Nothing found for “zzqx”.')).toBeVisible();
});

test('a class teacher with no students to see has no search', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'divya@srividya.example');
    await expect(page.getByRole('heading', { name: /Welcome, Divya/ })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Search the school' })).toHaveCount(0);
});
