import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Fee structures (decision 112): Chennai's 2026-27 structures come from the demo data. The
| accountant copies Classes 9 and 10 into 2027-28, changes an installment and adds a fee head, and
| asks for approval; the principal approves, and the structure is final. Only 2027-28 is touched,
| and nothing is left waiting for the principal.
*/
test('the accountant copies a fee structure into next year, changes it, and the principal approves it', async ({ page, browser }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Fee structures' }).click();
    await expect(page.getByRole('heading', { name: 'Fee structures', level: 1 })).toBeVisible();

    // This year's structures; the last is still a draft.
    const nine = page.getByRole('row', { name: /^Classes 9 and 10/ });
    await expect(nine).toContainText('₹62,000.00');
    await expect(nine).toContainText('Approved');
    await expect(page.getByRole('row', { name: /^Classes 11 and 12/ })).toContainText('Draft');
    await expect(page.getByRole('row', { name: /^New admissions/ })).toContainText('New students');

    // Approved, so it is final; copied into 2027-28 as a draft.
    await nine.getByRole('link', { name: 'Classes 9 and 10' }).click();
    await expect(page.getByRole('heading', { name: 'Classes 9 and 10', level: 1 })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Tuition Fee' }).getByRole('row', { name: /^Term I\b/ })).toContainText('₹18,666.00');
    await expect(page.getByRole('button', { name: 'Ask for approval' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Copy to a year' }).click();
    const copy = page.getByRole('dialog');
    await copy.getByRole('combobox', { name: 'Academic year' }).selectOption({ label: '2027-28' });
    await copy.getByRole('button', { name: 'Copy to a year' }).click();
    await expect(page.getByText('Classes 9 and 10 copied as a draft.')).toBeVisible();
    await expect(page.getByText('Academic year 2027-28')).toBeVisible();
    const tuition = page.getByRole('region', { name: 'Tuition Fee' });
    await expect(tuition.getByRole('row', { name: /^Term I\b/ })).toContainText('10/06/2027');

    // The first term's tuition goes up; an activity fee is added once for the year.
    await tuition.getByRole('button', { name: 'Change: Tuition Fee Term I', exact: true }).click();
    const item = page.getByRole('dialog');
    await item.getByRole('textbox', { name: 'Amount' }).fill('20000');
    await item.getByRole('textbox', { name: 'Installment' }).click();
    await expect(item.getByRole('textbox', { name: 'Amount' })).toHaveValue('20,000.00');
    await item.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Term I saved.')).toBeVisible();
    await expect(tuition).toContainText('₹57,334.00');
    await page.getByRole('button', { name: 'Add a fee head' }).click();
    const head = page.getByRole('dialog');
    await head.getByRole('combobox', { name: 'Fee head' }).selectOption({ label: 'Activity Fee (Recurring)' });
    await head.getByRole('textbox', { name: 'Amount for the year' }).fill('1800');
    await head.getByRole('combobox', { name: 'Paid' }).selectOption({ label: 'Once for the year' });
    await head.getByRole('button', { name: 'Add a fee head' }).click();
    await expect(page.getByText('Activity Fee added.')).toBeVisible();
    await expect(page.getByText('+ ₹1,800.00 optional')).toBeVisible();

    await page.getByRole('button', { name: 'Ask for approval' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Ask for approval' }).click();
    await expect(page.getByText('Classes 9 and 10 is waiting for the Principal.')).toBeVisible();
    await expect(page.getByText('Waiting for approval')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Add a fee head' })).toHaveCount(0);

    // The principal approves.
    const other = await browser.newContext();
    const principal = await other.newPage();
    await signInWithPassword(principal, 'sri-vidya-chennai', 'meenakshi@srividya.example');
    await principal.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'My approvals' }).click();
    await principal.getByRole('button', { name: 'Decide: Approve the fee structure Classes 9 and 10 for 2027-28', exact: false }).click();
    const decide = principal.getByRole('dialog');
    await expect(decide.getByRole('row', { name: /^Classes/ })).toContainText('Class 9, Class 10');
    await decide.getByRole('button', { name: 'Approve' }).click();
    await expect(principal.getByText('Nothing is waiting for you.')).toBeVisible();
    await other.close();

    // Approved and final: changes now go into a revision.
    await page.reload();
    await expect(page.getByText('Approved', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Make a revision' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Change: Tuition Fee Term I', exact: true })).toHaveCount(0);
});
