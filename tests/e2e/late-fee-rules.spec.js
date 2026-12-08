import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Late fee rules (decision 114): the demo's 2026-27 rule charges ₹10 a day after seven grace days,
| at most ₹500, on every fee head. The accountant sees what it would charge, finds that a second
| rule for tuition would overlap it, and adds a slab rule for 2027-28 instead.
*/
test('the accountant sees what the late fee rule charges and adds a slab rule for next year', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Late fee rules' }).click();
    await expect(page.getByRole('heading', { name: 'Late fee rules', level: 1 })).toBeVisible();

    const rule = page.getByRole('row').filter({ hasText: 'Late payment' });
    await expect(rule).toContainText('₹10.00 a day, after 7 grace days, at most ₹500.00');
    await expect(rule).toContainText('All fee heads');
    await expect(rule).toContainText('8 days: ₹10.00');
    await expect(rule).toContainText('30 days: ₹230.00');
    await expect(rule).toContainText('60 days: ₹500.00');

    // A tuition rule this year would overlap the rule for every head.
    await page.getByRole('button', { name: 'Add a rule' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByLabel('Name').fill('Tuition late fee');
    await drawer.getByRole('checkbox', { name: 'Tuition Fee' }).check();
    await drawer.getByRole('textbox', { name: 'Amount', exact: true }).fill('100');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(drawer.getByText('The rule Late payment already covers some of these fee heads this year.', { exact: false }).first()).toBeVisible();
    await drawer.getByRole('button', { name: 'Cancel' }).click();

    // In 2027-28: ₹100 after 15 days late, ₹300 after 30.
    await page.getByRole('combobox', { name: 'Academic year' }).selectOption({ label: '2027-28' });
    await expect(page.getByText('No late fee rules for this year')).toBeVisible();
    await page.getByRole('button', { name: 'Add a rule' }).click();
    await drawer.getByLabel('Name').fill('Tuition late fee');
    await drawer.getByRole('checkbox', { name: 'Tuition Fee' }).check();
    await drawer.getByLabel('How it is worked out').selectOption({ label: 'By how late' });
    await drawer.getByLabel('Late by more than (days)').fill('15');
    await drawer.getByRole('textbox', { name: 'Amount', exact: true }).fill('100');
    await drawer.getByRole('button', { name: 'Add a slab' }).click();
    await drawer.getByLabel('Late by more than (days)').nth(1).fill('30');
    await drawer.getByRole('textbox', { name: 'Amount', exact: true }).nth(1).fill('300');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Tuition late fee saved.')).toBeVisible();

    const tuition = page.getByRole('row').filter({ hasText: 'Tuition late fee' });
    await expect(tuition).toContainText('2 slabs');
    await expect(tuition).toContainText('15 days: ₹0.00');
    await expect(tuition).toContainText('30 days: ₹100.00');
    await expect(tuition).toContainText('60 days: ₹300.00');
});
