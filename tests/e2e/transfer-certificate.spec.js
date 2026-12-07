import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| A transfer certificate (decision 107): the school admin prepares one in Hindi, the principal
| approves it, and it is numbered, printed and in the TC register. A Class 9 A student, whom no
| other journey uses; she stays transferred.
*/
test('the school admin prepares a TC in Hindi, the principal approves it, and it opens as a PDF and is in the register', async ({ page, browser }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 9 A' });
    await expect(page.getByRole('row').nth(1)).toContainText('Class 9 A');
    const link = page.getByRole('row').nth(1).getByRole('link');
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    const address = page.url();

    const card = page.getByRole('region', { name: 'Transfer certificates' });
    await expect(card.getByText('No transfer certificate has been asked for.')).toBeVisible();
    await card.getByRole('button', { name: 'Prepare a TC' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByRole('combobox', { name: 'Language of the certificate' }).selectOption({ label: 'Hindi' });
    await drawer.getByRole('textbox', { name: 'Reason for leaving' }).fill('Family moving to Delhi');
    await drawer.getByRole('textbox', { name: 'School or place going to' }).fill('Kendriya Vidyalaya, R. K. Puram, New Delhi');
    await drawer.getByRole('button', { name: 'Send to the Principal' }).click();
    await expect(page.getByText(`The transfer certificate for ${name} is sent to the Principal for approval.`)).toBeVisible();
    await expect(card.getByText('Waiting for the Principal')).toBeVisible();
    await expect(card.getByRole('button', { name: 'Prepare a TC' })).toHaveCount(0);

    // The principal reads what will be printed, and approves.
    const other = await browser.newContext();
    const principal = await other.newPage();
    await signInWithPassword(principal, 'sri-vidya-chennai', 'meenakshi@srividya.example');
    await principal.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'My approvals' }).click();
    await principal.getByRole('button', { name: `Decide: Transfer certificate for ${name}`, exact: false }).click();
    const decide = principal.getByRole('dialog');
    await expect(decide.getByRole('row', { name: /^Reason/ })).toContainText('Family moving to Delhi');
    await expect(decide.getByRole('row', { name: /^Language/ })).toContainText('Hindi');
    await decide.getByRole('button', { name: 'Approve' }).click();
    await expect(principal.getByText('Nothing is waiting for you.')).toBeVisible();
    await other.close();

    // Numbered and printed; the student is transferred.
    await page.goto(address);
    await expect(page.getByRole('region', { name: 'Summary' }).getByText('Transferred')).toBeVisible();
    await expect(card.getByText('Issued', { exact: true })).toBeVisible();
    const open = card.getByRole('link', { name: /^Open TC\/\d{4}$/ });
    const number = (await open.textContent()).replace('Open ', '').trim();
    // Opened as a person would: a new tab from the page.
    const [pdf] = await Promise.all([
        page.context().waitForEvent('response', (response) => response.url().endsWith('/pdf')),
        open.click(),
    ]);
    expect(pdf.status()).toBe(200);
    expect(pdf.headers()['content-type']).toBe('application/pdf');

    await menu.getByRole('link', { name: 'TC register' }).click();
    const row = page.getByRole('row').filter({ hasText: number });
    await expect(row).toContainText(name);
    await expect(row).toContainText('Class 9 A');
    await expect(row.getByRole('link', { name: `Open ${number}` })).toBeVisible();
});
