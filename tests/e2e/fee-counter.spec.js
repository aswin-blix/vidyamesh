import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| The fee counter (decision 120): Selvi Rajan, the cashier, opens a session, finds Class 10 A's
| first student by admission number, takes ₹500 in cash, and gets the receipt with its number.
| The cashier's receipts list shows it, with the PDF. Only Class 10 A's first student is touched, and no
| other journey uses Class 10 A. The trust's books start in April 2027, so it has no entry.
*/
test('the cashier opens the counter, takes a payment and gets its receipt', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'selvi@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 10 A' });
    await page.getByRole('table').getByRole('row').nth(1).getByRole('link').first().click();
    const subtitle = await page.getByText(/Admission no\. /).first().textContent();
    const admissionNo = subtitle.match(/Admission no\. (\S+)/)[1];

    await menu.getByRole('link', { name: 'Collect fees' }).click();
    await expect(page.getByRole('heading', { name: 'Collect fees', level: 1 })).toBeVisible();
    // Nothing can be taken before the session is opened with the cash in the drawer.
    await page.getByRole('textbox', { name: 'Cash in the drawer' }).fill('2000');
    await page.getByRole('button', { name: 'Open the counter' }).click();
    await expect(page.getByText('Counter opened.')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Your counter session' })).toContainText('Cash in the drawer: ₹2,000.00');

    await page.getByRole('searchbox', { name: 'Find a student' }).fill(admissionNo);
    await page.getByRole('button', { name: new RegExp(admissionNo) }).click();
    const form = page.locator('form', { has: page.getByRole('heading', { name: 'Sri Vidya Educational Trust' }) });
    await expect(form.getByRole('table')).toBeVisible();

    const amount = form.getByRole('textbox', { name: 'Amount received' });
    await amount.fill('500');
    await amount.blur();
    await form.getByRole('button', { name: 'Take ₹500.00' }).click();

    const issued = page.getByRole('status').filter({ hasText: /^Receipt R\/\d\d-\d\d\/\d{5} issued for ₹500\.00\./ });
    await expect(issued).toBeVisible();
    const receiptNo = (await issued.textContent()).match(/Receipt (R\/\d\d-\d\d\/\d{5})/)[1];
    await expect(page.getByRole('region', { name: 'Your counter session' })).toContainText('Collected: ₹500.00');
    await expect(page.getByRole('region', { name: 'Your counter session' })).toContainText('1 receipt');

    // Opened as a person would: a new tab from the page.
    const [pdf] = await Promise.all([
        page.context().waitForEvent('response', (response) => response.url().endsWith('/pdf')),
        issued.getByRole('link', { name: 'Open the receipt' }).click(),
    ]);
    expect(pdf.status()).toBe(200);
    expect(pdf.headers()['content-type']).toBe('application/pdf');

    await issued.getByRole('button', { name: 'Next student' }).click();
    await expect(page.getByText('Find a student to begin')).toBeVisible();

    await page.getByRole('link', { name: 'Receipts', exact: true }).click();
    await expect(page.getByText('The receipts of your own counter sessions between the two days.')).toBeVisible();
    const row = page.getByRole('row').filter({ hasText: receiptNo });
    await expect(row).toContainText('Selvi Rajan');
    await expect(row).toContainText('₹500.00');
    await expect(row.getByRole('link', { name: `PDF of receipt ${receiptNo}` })).toBeVisible();
});
