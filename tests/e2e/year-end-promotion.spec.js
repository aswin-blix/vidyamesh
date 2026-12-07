import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Year-end promotion (decision 108): the school admin copies this year's sections into 2027-28,
| promotes Class 9 B (one kept back, one left to decide later), takes it back and promotes again,
| and passes out Class 12 Commerce A. Named to run last: the sections it adds to 2027-28 and the
| students it promotes would change what the other journeys see.
*/
test('the school admin sets up next year, promotes a section, takes it back, and passes out the last class', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Year-end promotion' }).click();
    await expect(page.getByRole('heading', { name: 'Year-end promotion', level: 1 })).toBeVisible();
    await expect(page.getByText('After 2026-27 comes 2027-28.')).toBeVisible();

    // 2. The next year's sections, copied from this one.
    await expect(page.getByTestId('next-sections')).toHaveText('0');
    await page.getByRole('button', { name: 'Copy sections' }).click();
    await expect(page.getByText(/^\d+ sections copied, 0 left out\.$/)).toBeVisible();
    await expect(page.getByTestId('next-sections')).not.toHaveText('0');

    // 3. Class 9 B: everyone proposed for Class 10 B.
    await expect(page.getByRole('row', { name: /^Class 9 B 13 0 0 0 0$/ })).toBeVisible();
    await page.getByRole('link', { name: 'Class 9 B', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Promote Class 9 B', level: 1 })).toBeVisible();
    await expect(page.getByText('2026-27 to 2027-28')).toBeVisible();
    const rows = page.getByRole('row');
    await expect(rows).toHaveCount(14);
    const first = (await rows.nth(1).getByRole('link').textContent()).trim();
    const second = (await rows.nth(2).getByRole('link').textContent()).trim();
    await expect(page.getByRole('combobox', { name: `Section next year for ${first}` })).toHaveValue(/.+/);
    await expect(page.getByRole('combobox', { name: `Section next year for ${first}` }).locator('option:checked')).toHaveText('Class 10 B');

    // The first kept back (in Class 9 B again), the second left for later.
    await page.getByRole('combobox', { name: `Decision for ${first}` }).selectOption({ label: 'Keep back' });
    await expect(page.getByRole('combobox', { name: `Section next year for ${first}` }).locator('option:checked')).toHaveText('Class 9 B');
    await page.getByRole('combobox', { name: `Decision for ${second}` }).selectOption({ label: 'Decide later' });
    await page.getByRole('button', { name: 'Save for 12 students' }).click();
    const confirm = page.getByRole('dialog');
    await expect(confirm).toContainText('11 promoted, 1 kept back');
    await confirm.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('12 students decided.')).toBeVisible();
    await expect(rows.nth(1)).toContainText('Detained');
    await expect(rows.nth(1)).toContainText('Class 9 B');
    await expect(rows.nth(3)).toContainText('Promoted');
    await expect(rows.nth(3)).toContainText('Class 10 B');
    await expect(page.getByRole('combobox', { name: `Decision for ${second}` })).toBeVisible();

    // Taken back, for a reason: everyone is waiting again.
    const decided = page.getByRole('listitem').filter({ hasText: '11 promoted, 1 kept back' });
    await decided.getByRole('button', { name: 'Take back' }).click();
    const undo = page.getByRole('dialog');
    await undo.getByRole('textbox', { name: 'Reason' }).fill('Re-test results of two students came in late');
    await undo.getByRole('button', { name: 'Take back' }).click();
    await expect(page.getByText('Promotion taken back.')).toBeVisible();
    await expect(page.getByText(/Taken back .*: Re-test results of two students came in late/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save for 13 students' })).toBeVisible();

    // Promoted again, everyone this time; the student's page shows both years.
    await page.getByRole('button', { name: 'Save for 13 students' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('13 students decided.')).toBeVisible();
    await rows.nth(1).getByRole('link').click();
    await expect(page.getByRole('heading', { name: first, level: 1 })).toBeVisible();
    await expect(page.getByText('2027-28').first()).toBeVisible();
    await page.goBack();

    // Class 12 Commerce A is the last class: its students pass out and become alumni.
    await page.getByRole('link', { name: 'Year-end promotion' }).first().click();
    await expect(page.getByRole('row', { name: /^Class 9 B 0 13 0 0 0$/ })).toBeVisible();
    await page.getByRole('link', { name: 'Class 12 Commerce A', exact: true }).click();
    await expect(page.getByText('Class 12 is the school\'s last class: its students pass out.')).toBeVisible();
    const leaver = (await rows.nth(1).getByRole('link').textContent()).trim();
    await expect(page.getByRole('combobox', { name: `Decision for ${leaver}` }).locator('option:checked')).toHaveText('Pass out');
    await page.getByRole('button', { name: 'Save for 13 students' }).click();
    await expect(page.getByRole('dialog')).toContainText('13 passed out');
    await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('13 students decided.')).toBeVisible();
    await expect(rows.nth(1)).toContainText('Passed out');
    await rows.nth(1).getByRole('link').click();
    await expect(page.getByRole('region', { name: 'Summary' }).getByText('Alumni')).toBeVisible();
});
