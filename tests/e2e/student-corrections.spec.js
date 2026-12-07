import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Bulk update, and a name correction the Principal approves (decision 98). Class 4 B at Chennai
| is used by no other journey.
*/
test('the school admin sets the mother tongue of two students at once, and asks for a name correction that the principal approves', async ({ page, browser }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 4 B' });
    await expect(page.getByRole('row')).toHaveCount(14);

    // Two students at once.
    const first = page.getByRole('row').nth(1);
    const name = (await first.getByRole('link').textContent()).trim();
    const second = (await page.getByRole('row').nth(2).getByRole('link').textContent()).trim();
    await page.getByRole('checkbox', { name: `Select ${name}` }).check();
    await page.getByRole('checkbox', { name: `Select ${second}` }).check();
    await page.getByRole('button', { name: 'Change for the selected' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('combobox', { name: 'What to change' }).selectOption({ label: 'Mother tongue' });
    await dialog.getByRole('textbox', { name: 'Set it to' }).fill('Telugu');
    await dialog.getByRole('button', { name: 'Change', exact: true }).click();
    await expect(page.getByText('Mother tongue changed for 2 of 2 students.')).toBeVisible();

    // A name correction waits for the principal; the mother tongue is already there.
    await first.getByRole('link').click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    await expect(page.getByRole('definition').filter({ hasText: 'Telugu' })).toBeVisible();
    await page.getByRole('link', { name: 'Change details' }).click();
    const corrected = `${name} K`;
    await page.getByRole('textbox', { name: 'Full name' }).fill(corrected);
    await expect(page.getByText('Name, date of birth and category change only when the Principal approves.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Say why the name, date of birth or category is corrected', { exact: false }).first()).toBeVisible();
    await page.getByRole('textbox', { name: 'Why is it corrected?' }).fill('As in the transfer certificate');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText(`Details of ${name} saved. The correction is sent to the Principal for approval.`)).toBeVisible();
    const waiting = page.getByRole('status', { name: 'Correction waiting for the Principal' });
    await expect(waiting).toContainText(`Name: ${name} → ${corrected}`);
    const address = page.url();

    // The principal approves it in her approvals.
    const other = await browser.newContext();
    const principal = await other.newPage();
    await signInWithPassword(principal, 'sri-vidya-chennai', 'meenakshi@srividya.example');
    await principal.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'My approvals' }).click();
    await principal.getByRole('button', { name: `Decide: Correct the details of ${name}`, exact: false }).click();
    const drawer = principal.getByRole('dialog');
    await expect(drawer.getByRole('row', { name: /^Name/ })).toContainText(`${name} → ${corrected}`);
    await expect(drawer.getByRole('row', { name: /^Reason/ })).toContainText('As in the transfer certificate');
    await drawer.getByRole('button', { name: 'Approve' }).click();
    await expect(principal.getByText('Nothing is waiting for you.')).toBeVisible();
    await other.close();

    await page.goto(address);
    await expect(page.getByRole('heading', { name: corrected, level: 1 })).toBeVisible();
    await expect(page.getByRole('status', { name: 'Correction waiting for the Principal' })).toHaveCount(0);
});
