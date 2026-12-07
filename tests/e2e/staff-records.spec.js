import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

const PDF = Buffer.from('%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n');

/*
| Teacher compliance and documents (decision 101). Only the member of staff chosen here, and the
| principal's bank branch, are changed.
*/
test('the school admin finds staff without police verification, adds a CTET pass and the police certificate', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Staff', exact: true }).click();
    const filtered = () => page.waitForResponse((r) => r.url().includes('compliance=police') && r.status() === 200);
    let listed = filtered();
    await page.getByRole('combobox', { name: 'Needs attention' }).selectOption({ label: 'Police verification not done' });
    const total = (await (await listed).json()).meta.total;
    await expect(page.getByRole('row')).toHaveCount(total + 1);
    const link = page.getByRole('row').nth(1).getByRole('link').first();
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    const work = page.getByRole('region', { name: 'Work' });
    await expect(work.getByRole('definition').filter({ hasText: 'Not yet' })).toBeVisible();

    const qualifications = page.getByRole('region', { name: 'Qualifications and training' });
    await qualifications.getByRole('button', { name: 'Add', exact: true }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByRole('combobox', { name: 'What it is' }).selectOption({ label: 'Teaching eligibility' });
    await drawer.getByRole('textbox', { name: 'Name' }).fill('CTET Paper II');
    await drawer.getByRole('textbox', { name: 'Year' }).fill('2019');
    await drawer.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByText(`Added for ${name}.`)).toBeVisible();
    await expect(qualifications.getByText('CTET Paper II')).toBeVisible();

    const documents = page.getByRole('region', { name: 'Documents' });
    await documents.getByRole('button', { name: 'Add a document' }).click();
    await drawer.getByRole('combobox', { name: 'What it is' }).selectOption({ label: 'Police verification certificate' });
    await drawer.getByRole('textbox', { name: 'Certificate number' }).fill('CHN/PV/2026/0412');
    await drawer.locator('input[type=file]').setInputFiles({ name: 'police-verification.pdf', mimeType: 'application/pdf', buffer: PDF });
    await drawer.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(documents.getByText('No. CHN/PV/2026/0412')).toBeVisible();
    await expect(work.getByRole('definition').filter({ hasText: 'Not yet' })).toHaveCount(0);

    // One fewer still needs it.
    await page.getByRole('link', { name: 'Staff', exact: true }).first().click();
    listed = filtered();
    await page.getByRole('combobox', { name: 'Needs attention' }).selectOption({ label: 'Police verification not done' });
    expect((await (await listed).json()).meta.total).toBe(total - 1);
});

test('the accountant sees the principal\'s PAN whole only when he asks, and changes the bank branch with his password', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Staff', exact: true }).click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('Meenakshi');
    await page.getByRole('link', { name: 'Meenakshi Sundaram' }).click();

    const card = page.getByRole('region', { name: 'PAN and bank account' });
    await expect(card.getByText(/^XXXXXX/)).toBeVisible();
    await expect(card.getByText('Each look at the full numbers is written to the audit log.')).toBeVisible();
    await card.getByRole('button', { name: 'Show the full numbers' }).click();
    await expect(card.getByText(/^[A-Z]{5}[0-9]{4}[A-Z]$/)).toBeVisible();

    await card.getByRole('button', { name: 'Change details' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('textbox', { name: 'Bank and branch' }).fill('State Bank of India, T. Nagar');
    await dialog.getByLabel('Your password').fill('wrong-password');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog.getByText('The password is wrong.').first()).toBeVisible();
    await dialog.getByLabel('Your password').fill('Vidyamesh-Demo-2027');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('PAN and bank account of Meenakshi Sundaram saved.')).toBeVisible();
    await expect(card.getByText('State Bank of India, T. Nagar', { exact: false })).toBeVisible();
});
