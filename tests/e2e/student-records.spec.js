import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR4nGNQ8Z4NRAwQCgAbSgQpf4rTMgAAAABJRU5ErkJggg==', 'base64');
const PDF = Buffer.from('%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n');

/** Opens the first student of a section from the Students list, and answers their name. */
async function openFirstStudent(page, section) {
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: section });
    await expect(page.getByRole('row')).toHaveCount(14);
    const link = page.getByRole('row').nth(1).getByRole('link');
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    return name;
}

test('the school admin adds a birth certificate and verifies it, and a grandmother with her photo who may collect the child, then removes both', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const name = await openFirstStudent(page, 'Class 5 A');
    const dialog = page.getByRole('dialog');

    // The school admin does not see medical details.
    await expect(page.getByRole('region', { name: 'Medical details' })).toHaveCount(0);

    const documents = page.getByRole('region', { name: 'Documents' });
    await documents.getByRole('button', { name: 'Add a document' }).click();
    await dialog.getByLabel('Document').selectOption({ label: 'Birth certificate' });
    await dialog.getByLabel('Certificate number').fill('TN/CHN/2016/007781');
    await dialog.locator('input[type=file]').setInputFiles({ name: 'birth-certificate.pdf', mimeType: 'application/pdf', buffer: PDF });
    await dialog.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByText(`Document added for ${name}.`)).toBeVisible();
    await expect(documents.getByText('No. TN/CHN/2016/007781')).toBeVisible();
    await expect(documents.getByText('Not verified')).toBeVisible();
    await documents.getByRole('button', { name: 'Verified with the original: Birth certificate' }).click();
    await expect(documents.getByText(/^Verified by Priya Raghavan on /)).toBeVisible();

    const pickup = page.getByRole('region', { name: 'Pickup persons' });
    await pickup.getByRole('button', { name: 'Add a pickup person' }).click();
    await dialog.locator('input[type=file]').setInputFiles({ name: 'grandmother.png', mimeType: 'image/png', buffer: PNG });
    await dialog.getByRole('textbox', { name: 'Full name' }).fill('K. Pushpavalli');
    await dialog.getByRole('textbox', { name: 'Relation' }).fill('Grandmother');
    await dialog.getByRole('textbox', { name: 'Mobile number' }).fill('94440 12345');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('K. Pushpavalli saved.')).toBeVisible();
    const grandmother = pickup.getByRole('listitem').filter({ hasText: 'K. Pushpavalli' });
    await expect(grandmother.getByText('+91 94440 12345')).toBeVisible();
    await expect(grandmother.getByText('No last date')).toBeVisible();

    await grandmother.getByRole('button', { name: 'Remove: K. Pushpavalli' }).click();
    await dialog.getByLabel('Reason').fill('Moved back to Madurai');
    await dialog.getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('K. Pushpavalli removed.')).toBeVisible();
    await expect(pickup.getByText(/past pickup person/)).toBeVisible();

    await documents.getByRole('button', { name: 'Remove: Birth certificate' }).click();
    await dialog.getByLabel('Reason').fill('Uploaded the sister\'s certificate by mistake');
    await dialog.getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('Birth certificate removed.')).toBeVisible();
    await expect(documents.getByText('1 removed document')).toBeVisible();
});

test('the principal opens a student\'s medical details only when she asks, and records an allergy', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'meenakshi@srividya.example');
    const name = await openFirstStudent(page, 'Class 5 B');
    const medical = page.getByRole('region', { name: 'Medical details' });
    await expect(medical.getByText('Each time someone opens them, it is written to the audit log.')).toBeVisible();
    await medical.getByRole('button', { name: 'Show medical details' }).click();
    await medical.getByRole('button', { name: 'Change' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Allergies').fill('Cashew nuts: rash and swelling; give the antihistamine in the first-aid box');
    await dialog.getByLabel('Emergency contact').fill('Grandfather S. Ganesan, 94440 77777');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText(`Medical details of ${name} saved.`)).toBeVisible();
    await expect(medical.getByRole('definition').filter({ hasText: 'Cashew nuts' })).toBeVisible();
});
