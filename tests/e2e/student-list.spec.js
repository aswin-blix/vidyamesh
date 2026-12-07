import { readFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| The Students list's filters and export, and the basic view (decision 97). Reads only: nothing
| here changes the demo data other journeys use.
*/
test('the school admin filters Class 3 A to its girls, and exports them as CSV', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 3 A' });
    await expect(page.getByRole('row')).toHaveCount(14);

    await page.getByRole('combobox', { name: 'Gender' }).selectOption({ label: 'Girl' });
    await expect(page.getByRole('row')).not.toHaveCount(14);
    const rows = page.getByRole('row');
    const count = (await rows.count()) - 1;
    expect(count).toBeGreaterThan(0);
    for (let i = 1; i <= count; i += 1) {
        // The first cell is the row's tick box (decision 98), so find the gender by its text.
        await expect(rows.nth(i).getByRole('cell', { name: 'Girl', exact: true })).toHaveCount(1);
    }

    await page.getByRole('button', { name: 'Export' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('heading', { name: `Export ${count} students` })).toBeVisible();
    await dialog.getByLabel('CSV, for other software').check();
    const [download] = await Promise.all([page.waitForEvent('download'), dialog.getByRole('button', { name: 'Download' }).click()]);
    expect(download.suggestedFilename()).toMatch(/^students-2026-27-\d{4}-\d{2}-\d{2}\.csv$/);
    const lines = (await readFile(await download.path(), 'utf8')).trim().split('\n');
    expect(lines).toHaveLength(count + 1);
    expect(lines[0]).toContain('Admission number');
    expect(lines.slice(1).every((line) => line.includes('Class 3 A') && line.includes('Girl'))).toBe(true);

    await page.getByRole('button', { name: 'Clear filters' }).click();
    await expect(page.getByRole('row')).toHaveCount(14);
});

test('the nurse finds a student by name and sees the basic details with the medical details', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'mary@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 3 B' });
    await expect(page.getByRole('row')).toHaveCount(14);

    // No profile details: no date of birth, no detail filters, no export.
    await expect(page.getByRole('columnheader', { name: 'Date of birth' })).toHaveCount(0);
    await expect(page.getByRole('combobox', { name: 'Category' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Export' })).toHaveCount(0);

    const link = page.getByRole('row').nth(1).getByRole('link');
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    await expect(page.getByText('You see the basic details: name, photo, admission number, class and roll number.')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Medical details' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Personal details' })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Documents' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Change details' })).toHaveCount(0);
});
