import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Opening fee balances (decision 119): the accountant imports what Class 3 B's first student owed
| before the school moved to Vidyamesh, sees it among the student's dues, kept out of the books
| (the trust's books start in April 2027), and takes the import back, so no other journey sees it.
*/
test('the accountant imports a student\'s opening balance, sees it as a due, and takes the import back', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 3 B' });
    await page.getByRole('table').getByRole('row').nth(1).getByRole('link').first().click();
    const subtitle = await page.getByText(/Admission no\. /).first().textContent();
    const admissionNo = subtitle.match(/Admission no\. (\S+)/)[1];
    const feePage = page.url();

    await menu.getByRole('link', { name: 'Import data' }).click();
    await page.getByRole('region', { name: 'Opening fee balances' }).getByRole('button', { name: 'Import a file' }).click();
    const csv = ['Adm No,Fee head,Description,Balance,Due date', `${admissionNo},Tuition Fee,Balance of 2025-26,4500,10/03/2026`].join('\n');
    const dialog = page.getByRole('dialog');
    await dialog.locator('input[type=file]').setInputFiles({ name: 'balances.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await dialog.getByRole('button', { name: 'Upload and read' }).click();

    await expect(page.getByRole('combobox', { name: 'What “Balance” is' })).toHaveValue('amount');
    await page.getByRole('button', { name: 'Check every row' }).click();
    // Money columns are totalled, to check against the old registers.
    await expect(page.getByText('Amount owed: ₹4,500.00')).toBeVisible();
    await page.getByLabel('These totals are right').check();
    await page.getByRole('button', { name: 'Import 1 rows' }).click();
    await expect(page.getByText(/^1 imported on /)).toBeVisible();
    const batchPage = page.url();

    await page.goto(feePage);
    const dues = page.locator('.card', { has: page.getByRole('heading', { name: 'Dues' }) });
    const opening = dues.getByRole('row').filter({ hasText: 'Owed before the school moved to Vidyamesh' });
    await expect(opening).toContainText('Balance of 2025-26');
    await expect(opening).toContainText('₹4,500.00');
    await expect(opening).toContainText('No entry: cash basis, or in the opening balances');

    await page.goto(batchPage);
    await page.getByRole('button', { name: 'Take this import back' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Take this import back' }).click();
    await expect(page.getByText(/^Taken back on /)).toBeVisible();

    await page.goto(feePage);
    await expect(page.locator('.card', { has: page.getByRole('heading', { name: 'Dues' }) }).getByRole('row').filter({ hasText: 'Owed before the school moved to Vidyamesh' })).toHaveCount(0);
});
