import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| The cheque register (decision 122): Karthik, the Accountant, takes a cheque at the counter for
| Class 2 B's first student, deposits it into the State Bank account (the trust has two), and records it as bounced
| with the trust's ₹500 bounce charge. The receipt is cancelled, the student's page shows the
| bounce and the charge. Only Class 2 B's first student is touched, and no other journey uses
| Class 2 B. Selvi's counter is left for the counter journey, which opens it. The trust's books
| start in April 2027, so nothing is posted.
*/
test('the accountant deposits a cheque taken at the counter and records it as bounced, with the charge', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 2 B' });
    await page.getByRole('table').getByRole('row').nth(1).getByRole('link').first().click();
    const subtitle = await page.getByText(/Admission no\. /).first().textContent();
    const studentPage = page.url();
    const admissionNo = subtitle.match(/Admission no\. (\S+)/)[1];
    const number = `7${String(Date.now()).slice(-5)}`;

    await menu.getByRole('link', { name: 'Collect fees' }).click();
    await page.getByRole('textbox', { name: 'Cash in the drawer' }).fill('0');
    await page.getByRole('button', { name: 'Open the counter' }).click();
    await expect(page.getByText('Counter opened.')).toBeVisible();
    await page.getByRole('searchbox', { name: 'Find a student' }).fill(admissionNo);
    await page.getByRole('button', { name: new RegExp(admissionNo) }).click();
    const form = page.locator('form', { has: page.getByRole('heading', { name: 'Sri Vidya Educational Trust' }) });
    const amount = form.getByRole('textbox', { name: 'Amount received' });
    await amount.fill('1000');
    await amount.blur();
    await form.getByRole('combobox', { name: 'Paid by' }).selectOption({ label: 'Cheque' });
    await form.getByRole('textbox', { name: 'Cheque, draft or transaction number' }).fill(number);
    await form.getByRole('textbox', { name: 'Drawn on (bank)' }).fill('Canara Bank');
    await form.getByRole('button', { name: 'Take ₹1,000.00' }).click();
    await expect(page.getByRole('status').filter({ hasText: /^Receipt R\/\d\d-\d\d\/\d{5} issued for ₹1,000\.00\./ })).toBeVisible();

    // In hand, then deposited into one of the trust's bank accounts.
    await menu.getByRole('link', { name: 'Cheques' }).click();
    await expect(page.getByRole('heading', { name: 'Cheques', level: 1 })).toBeVisible();
    const row = page.getByRole('row').filter({ hasText: number });
    await expect(row).toContainText('In hand');
    await expect(row).toContainText('Canara Bank');
    await row.getByRole('checkbox', { name: `Select ${number}` }).check();
    await page.getByRole('button', { name: 'Deposit', exact: true }).click();
    const deposit = page.getByRole('dialog', { name: 'Deposit cheques' });
    await expect(deposit).toContainText('1 cheque of ₹1,000.00');
    const bank = deposit.getByRole('combobox', { name: 'Bank account' });
    const sbi = await bank.getByRole('option', { name: /^State Bank of India/ }).textContent();
    await bank.selectOption({ label: sbi });
    await deposit.getByRole('button', { name: 'Deposit', exact: true }).click();
    await expect(page.getByText('1 cheque deposited')).toBeVisible();
    await expect(row).toContainText('In the bank');

    // The bank returns it: bounced, with the trust's charge.
    await row.getByRole('button', { name: `Record cheque ${number} as bounced` }).click();
    const bounce = page.getByRole('dialog', { name: `Cheque ${number} bounced` });
    await bounce.getByRole('textbox', { name: 'Reason the bank gave' }).fill('Funds insufficient');
    await expect(bounce.getByRole('checkbox', { name: 'Charge the bounce charge' })).toBeChecked();
    await expect(bounce.getByRole('textbox', { name: 'Bounce charge' })).toHaveValue('500.00');
    await bounce.getByRole('button', { name: 'Record as bounced' }).click();
    await expect(page.getByText(`Cheque ${number} is recorded as bounced.`)).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: number })).toHaveCount(0);

    await page.getByRole('combobox', { name: 'Show' }).selectOption({ label: 'Bounced' });
    const bounced = page.getByRole('row').filter({ hasText: number });
    await expect(bounced).toContainText('Funds insufficient');
    await expect(bounced).toContainText('Charged ₹500.00.');

    await page.goto(studentPage);
    await expect(page.getByText(/^Cheque bounced on /).first()).toBeVisible();
    await expect(page.getByText(`Cheque bounce charge (cheque ${number})`).first()).toBeVisible();
});
