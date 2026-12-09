import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Day-end closing (decision 123): Karthik, the Accountant, takes ₹1,500 in cash at his counter for
| Class 5 A's first student, closes the counter with three ₹500 notes, finds the session on Day-end
| closing, and records ₹1,500 of the trust's cash in hand as deposited in the State Bank account,
| with the slip number. Only Class 5 A's first student is touched, and no other journey uses
| Class 5 A. Karthik's counter may still be open from the cheque journey; Selvi's is left for the
| counter journey. The trust's books start in April 2027, so nothing is posted.
*/
test('the accountant closes his counter with the cash counted and records the cash taken to the bank', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 5 A' });
    await page.getByRole('table').getByRole('row').nth(1).getByRole('link').first().click();
    const subtitle = await page.getByText(/Admission no\. /).first().textContent();
    const admissionNo = subtitle.match(/Admission no\. (\S+)/)[1];
    const slip = `SBI-${String(Date.now()).slice(-6)}`;

    await menu.getByRole('link', { name: 'Collect fees' }).click();
    const openButton = page.getByRole('button', { name: 'Open the counter' });
    const closeButton = page.getByRole('button', { name: 'Close counter' });
    await expect(openButton.or(closeButton)).toBeVisible();
    if (await openButton.isVisible()) {
        await page.getByRole('textbox', { name: 'Cash in the drawer' }).fill('0');
        await openButton.click();
        await expect(page.getByText('Counter opened.')).toBeVisible();
    }
    await page.getByRole('searchbox', { name: 'Find a student' }).fill(admissionNo);
    await page.getByRole('button', { name: new RegExp(admissionNo) }).click();
    const form = page.locator('form', { has: page.getByRole('heading', { name: 'Sri Vidya Educational Trust' }) });
    const amount = form.getByRole('textbox', { name: 'Amount received' });
    await amount.fill('1500');
    await amount.blur();
    await form.getByRole('button', { name: 'Take ₹1,500.00' }).click();
    await expect(page.getByRole('status').filter({ hasText: /^Receipt R\/\d\d-\d\d\/\d{5} issued for ₹1,500\.00\./ })).toBeVisible();

    // The drawer should hold ₹1,500.00: two ₹500 notes leave ₹500 missing, and a reason is asked; three match.
    await closeButton.click();
    const closing = page.getByRole('dialog', { name: 'Close the counter' });
    await expect(closing).toContainText(/Cash expected\s*₹1,500\.00/);
    const difference = closing.getByRole('row', { name: /^Difference/ });
    await closing.getByRole('spinbutton', { name: '₹500 note' }).fill('2');
    await expect(difference).toContainText('−₹500.00');
    await expect(closing.getByRole('textbox', { name: 'Why the cash differs' })).toBeVisible();
    await closing.getByRole('spinbutton', { name: '₹500 note' }).fill('3');
    await expect(difference).toContainText('₹0.00');
    await expect(closing.getByRole('textbox', { name: 'Why the cash differs' })).toHaveCount(0);
    await closing.getByRole('button', { name: 'Close the counter' }).click();
    await expect(page.getByText('Counter closed. ₹1,500.00 counted.')).toBeVisible();
    await expect(openButton).toBeVisible();

    // Day-end closing shows the session, and the cash the trust has in hand.
    await menu.getByRole('link', { name: 'Day-end closing' }).click();
    await expect(page.getByRole('heading', { name: 'Day-end closing', level: 1 })).toBeVisible();
    const session = page.getByRole('row').filter({ hasText: 'Karthik Subramanian' }).first();
    await expect(session).toContainText('₹1,500.00');
    const inHand = page.getByRole('listitem').filter({ hasText: 'Sri Vidya Educational Trust' });
    await expect(inHand).toBeVisible();

    await page.getByRole('button', { name: 'Record a deposit for Sri Vidya Educational Trust' }).click();
    const deposit = page.getByRole('dialog', { name: 'Record a cash deposit' });
    const bank = deposit.getByRole('combobox', { name: 'Bank account' });
    const sbi = await bank.getByRole('option', { name: /^State Bank of India/ }).textContent();
    await bank.selectOption({ label: sbi });
    const deposited = deposit.getByRole('textbox', { name: 'Amount deposited' });
    await deposited.fill('1500');
    await deposited.blur();
    await deposit.getByRole('textbox', { name: 'Slip number' }).fill(slip);
    await deposit.getByRole('button', { name: 'Record deposit' }).click();
    await expect(page.getByText('Deposit of ₹1,500.00 recorded.')).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: slip })).toContainText('₹1,500.00');
});
