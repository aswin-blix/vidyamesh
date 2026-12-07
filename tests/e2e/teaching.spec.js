import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Class teachers and subjects (decision 102). Chennai's Class 6 B has no teachers in the demo
| data, for this journey.
*/
test('the school admin gives Class 6 B a class teacher and a maths teacher, and sees them in the workload', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Class teachers and subjects' }).click();
    await expect(page.getByRole('heading', { name: 'Class teachers and subjects', level: 1 })).toBeVisible();

    const sixB = page.locator('details').filter({ has: page.getByText('Class 6 B', { exact: true }) });
    await expect(sixB.getByText('No class teacher')).toBeVisible();
    await sixB.locator('summary').click();
    const classTeacher = sixB.getByRole('combobox', { name: 'Class teacher' });
    await classTeacher.selectOption({ index: 1 });
    const teacher = (await classTeacher.locator('option:checked').textContent()).replace(/ \(.*\)$/, '').trim();
    const maths = sixB.getByRole('combobox', { name: /^Mathematics/ });
    await maths.selectOption({ index: 1 });
    await sixB.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Teachers of Class 6 B saved.')).toBeVisible();
    await expect(sixB.getByText(`Class teacher: ${teacher}`)).toBeVisible();
    await expect(sixB.getByText(/^1 of \d+ subjects$/)).toBeVisible();

    await page.getByRole('tab', { name: 'Workload' }).click();
    const row = page.getByRole('row').filter({ has: page.getByRole('link', { name: teacher, exact: true }) });
    await expect(row.getByRole('cell').nth(1)).toContainText('Class 6 B');
});
