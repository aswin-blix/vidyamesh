import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

// A small PNG: a 2×2 blue square.
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR4nGNQ8Z4NRAwQCgAbSgQpf4rTMgAAAABJRU5ErkJggg==', 'base64');

/** Types a date as DD/MM/YYYY into a DateField and leaves it. */
async function fillDate(field, text) {
    await field.fill(text);
    await field.press('Enter');
}

test('the school admin adds a custom field, sets the admission number format, admits a student and changes her details', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const nav = page.getByRole('complementary', { name: 'Main menu' });

    // Chennai's demo students: 2026-27, by class and section.
    await nav.getByRole('link', { name: 'Students', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Students', level: 1 })).toBeVisible();
    await expect(page.getByRole('table', { name: 'Students of 2026-27' })).toBeVisible();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 6 A' });
    await expect(page.getByRole('row')).toHaveCount(14);

    // A field of the school's own, on every student's form.
    await nav.getByRole('link', { name: 'Custom fields' }).click();
    await page.getByRole('button', { name: 'Add a field' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByRole('textbox', { name: 'Label', exact: true }).fill('Comes by school bus');
    await drawer.getByLabel('Type').selectOption('yes_no');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Comes by school bus saved.')).toBeVisible();

    // Numbers from now on start with the school's letters.
    await nav.getByRole('link', { name: 'Number series' }).click();
    const series = page.getByRole('row', { name: /Admission numbers/ });
    await expect(series.getByRole('cell', { name: '0365' })).toBeVisible();
    await series.getByRole('button', { name: 'Edit: Admission numbers' }).click();
    await page.getByRole('dialog').getByLabel('Before the number').fill('SVC/');
    await expect(page.getByRole('dialog').getByText('SVC/0365')).toBeVisible();
    await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
    await expect(series.getByRole('cell', { name: 'SVC/0365' })).toBeVisible();

    // Admitting: the section of this year, the profile, a photo and the school's own field.
    await nav.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('link', { name: 'Admit a student' }).click();
    await expect(page.getByRole('heading', { name: 'Admit a student', level: 1 })).toBeVisible();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 6 A' });
    await page.getByLabel('Full name').fill('S. Nila');
    await page.getByLabel('Name in the regional language').fill('சு. நிலா');
    await fillDate(page.getByLabel('Date of birth'), '14/03/2015');
    await page.getByLabel('Gender').selectOption('female');
    await page.getByLabel('Single girl child').check();
    await page.getByLabel('Aadhaar, last four digits').fill('12');
    await page.getByLabel('Comes by school bus').selectOption('yes');
    await page.locator('input[type=file]').setInputFiles({ name: 'nila.png', mimeType: 'image/png', buffer: PNG });
    await expect(page.getByRole('img', { name: 'Photo of S. Nila' })).toBeVisible();
    await page.getByRole('button', { name: 'Admit', exact: true }).click();
    await expect(page.getByText('Give the last four digits of the Aadhaar number.').first()).toBeVisible();
    await page.getByLabel('Aadhaar, last four digits').fill('4821');
    await page.getByRole('button', { name: 'Admit', exact: true }).click();
    await expect(page.getByText('S. Nila is admitted with number SVC/0365.')).toBeVisible();

    // Her page: this year's section, the masked Aadhaar and the field of the school's own.
    await expect(page.getByRole('heading', { name: 'S. Nila', level: 1 })).toBeVisible();
    await expect(page.getByText('Class 6 A · 2026-27')).toBeVisible();
    await expect(page.getByText('XXXX-XXXX-4821')).toBeVisible();
    await expect(page.getByRole('definition').filter({ hasText: 'Yes' })).toBeVisible();

    await page.getByRole('link', { name: 'Change details' }).click();
    await page.getByLabel('Blood group').selectOption('O+');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Details of S. Nila saved.')).toBeVisible();
    await expect(page.getByRole('definition').filter({ hasText: 'O+' })).toBeVisible();

    // She is in the list of her section, found by her Tamil name too.
    await nav.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('நிலா');
    await expect(page.getByRole('link', { name: 'S. Nila' })).toBeVisible();
    await expect(page.getByRole('row')).toHaveCount(2);
});
