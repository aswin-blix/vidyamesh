import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Payments (decision 118): the demo data pays what Chennai's families owed, a few days after each
| due date. L. Saravanan of Class 7 B paid each time and ₹1,000 more, kept as his advance. The
| trust's books start in April 2027, so the payments are not in the books. Nothing here records a
| payment (that comes with the fee counter), so the journey only reads; the order in which
| payments settle dues is changed and put back.
*/
test('the accountant sees what a student paid, what it settled and the advance left over', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 7 B' });
    await page.getByRole('link', { name: 'L. Saravanan', exact: true }).click();

    const payments = page.locator('.card', { has: page.getByRole('heading', { name: 'Payments' }) });
    await expect(payments).toContainText('Advance with Sri Vidya Educational Trust: ₹1,000.00');
    const rows = payments.getByRole('table').getByRole('row').filter({ has: page.getByRole('cell') });
    await expect(rows.first()).toContainText('Before the books start: in the opening balances');
    await expect(payments.getByRole('table')).toContainText('Kept as advance · ₹1,000.00');
    await expect(payments.getByRole('table')).toContainText('Cash');
    await expect(payments.getByRole('list', { name: 'Advance with Sri Vidya Educational Trust' })).toContainText('Left over from a payment');

    // A due he paid: its history says how.
    const dues = page.locator('.card', { has: page.getByRole('heading', { name: 'Dues' }) });
    const paid = dues.getByRole('row').filter({ hasText: 'Paid' }).filter({ hasText: 'Tuition Fee' }).first();
    await paid.getByRole('button', { name: /^Actions: Tuition Fee/ }).click();
    await paid.getByRole('button', { name: 'History', exact: true }).click();
    const history = page.getByRole('dialog', { name: /Tuition Fee/ });
    await expect(history.getByRole('heading', { name: 'Paid' })).toBeVisible();
    await expect(history).toContainText('Cash');
    await history.getByRole('button', { name: 'Close' }).last().click();
    await expect(history).toBeHidden();
});

test('the accountant chooses the order in which payments settle dues', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Fee heads' }).click();
    const card = page.locator('.card', { has: page.getByRole('heading', { name: 'How payments settle dues' }) });
    const order = card.getByRole('combobox', { name: 'Settle first' });
    await expect(order).toHaveValue('due_date');
    await expect(card.getByRole('button', { name: 'Save the order' })).toBeDisabled();

    await order.selectOption({ label: 'By order of payment, then the oldest due date' });
    await card.getByRole('button', { name: 'Save the order' }).click();
    await expect(page.getByText('The order is saved.')).toBeVisible();
    await page.reload();
    await expect(order).toHaveValue('priority');

    // Put back, for the other journeys.
    await order.selectOption({ label: 'The oldest due date first, then by order of payment' });
    const saved = page.waitForResponse((r) => r.url().endsWith('/api/v1/fees/settings') && r.ok());
    await card.getByRole('button', { name: 'Save the order' }).click();
    await saved;
    await page.reload();
    await expect(order).toHaveValue('due_date');
});
