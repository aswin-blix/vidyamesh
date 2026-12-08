import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Charges, waivers and write-offs (decision 117): the demo data has an "ID Card and Diary" charge
| head. The accountant adds three charges to Class 8 B's third student: waives the first (under
| ₹500, so at once), asks to write off the second, which the Principal approves so nothing is
| left waiting, and cancels the third. Only Class 8 B's third student is touched.
*/
test('the accountant adds charges, waives one, writes one off with the Principal, and cancels one', async ({ page, browser }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 8 B' });
    const rows = page.getByRole('row').filter({ has: page.getByRole('link') });
    await expect(rows).toHaveCount(13);
    const student = rows.nth(2).getByRole('link');
    const name = (await student.textContent()).trim();
    const href = await student.getAttribute('href');
    await student.click();
    await expect(page).toHaveURL(new RegExp(`${href}$`));

    const dues = page.locator('.card', { has: page.getByRole('heading', { name: 'Dues' }) });
    const drawer = page.getByRole('dialog');
    const charge = async (label, amount) => {
        await dues.getByRole('button', { name: 'Add a charge' }).click();
        await expect(drawer.getByLabel('Fee head')).toHaveValue(/.+/);
        await drawer.getByLabel('Fee head').selectOption({ label: 'ID Card and Diary' });
        await drawer.getByLabel('What it is for').fill(label);
        await drawer.getByRole('textbox', { name: 'Amount', exact: true }).fill(amount);
        await drawer.getByLabel('Reason').fill('Lost at the annual day');
        await drawer.getByRole('button', { name: 'Add a charge' }).click();
        await expect(page.getByText(`${label} added.`)).toBeVisible();
        return dues.getByRole('row', { name: new RegExp(label) });
    };
    const act = async (row, label, action) => {
        await row.getByRole('button', { name: `Actions: ID Card and Diary ${label}` }).click();
        await row.getByRole('button', { name: action, exact: true }).click();
    };

    // ₹150, owed today; the trust's books start in April 2027, so no entry.
    const card = await charge('Replacement ID card', '150');
    await expect(card).toContainText('₹150.00');
    await expect(card).toContainText('No entry: cash basis, or in the opening balances');

    // Waived in full, under ₹500: at once.
    await act(card, 'Replacement ID card', 'Waive');
    await expect(drawer.getByRole('textbox', { name: 'Amount', exact: true })).toHaveValue('150.00');
    await drawer.getByLabel('Reason').fill('First time; the card was stolen');
    await drawer.getByRole('button', { name: 'Waive' }).click();
    await expect(page.getByText('Waived.')).toBeVisible();
    await expect(card).toContainText('Nothing to pay');

    // A write-off always waits for the Principal.
    const diary = await charge('School diary', '600');
    await act(diary, 'School diary', 'Write off');
    await drawer.getByLabel('Reason').fill('Family has moved away');
    await drawer.getByRole('button', { name: 'Write off' }).click();
    await expect(page.getByText('Sent for approval.')).toBeVisible();
    await expect(diary).toContainText('Write-off waiting for approval');

    const other = await browser.newContext();
    const principal = await other.newPage();
    await signInWithPassword(principal, 'sri-vidya-chennai', 'meenakshi@srividya.example');
    await principal.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'My approvals' }).click();
    await principal.getByRole('button', { name: `Decide: Write off ID Card and Diary School diary for ${name}`, exact: false }).click();
    const decide = principal.getByRole('dialog');
    await expect(decide.getByRole('row', { name: /^Still to pay/ })).toContainText('₹600.00');
    await decide.getByRole('button', { name: 'Approve' }).click();
    await expect(principal.getByText('Nothing is waiting for you.')).toBeVisible();
    await other.close();

    await page.reload();
    await expect(diary).toContainText('Nothing to pay');
    await act(diary, 'School diary', 'History');
    const history = page.getByRole('dialog', { name: /School diary/ });
    await expect(history).toContainText('Written off · Approved');
    await expect(history).toContainText('Family has moved away');
    await history.getByRole('button', { name: 'Close' }).last().click();

    // Cancelled while unpaid: out of sight until asked for.
    const pass = await charge('Bus pass', '200');
    await act(pass, 'Bus pass', 'Cancel the charge');
    await drawer.getByLabel('Why it is cancelled').fill('Added by mistake');
    await drawer.getByRole('button', { name: 'Cancel the charge' }).click();
    await expect(page.getByText('Bus pass cancelled.')).toBeVisible();
    await expect(pass).toHaveCount(0);
});
