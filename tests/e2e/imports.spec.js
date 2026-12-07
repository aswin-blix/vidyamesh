import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

const CSV = [
    'Adm No,DOA,Std,Sec,Name,DOB,Sex,Father\'s name,Father mobile no',
    'OLD/2024/101,03/06/2024,Class 2,A,Sanjana Prabhu,11/02/2019,Girl,P. Prabhu,9884011223',
    'OLD/2024/102,03/06/2024,Class 2,A,Hari Vignesh,23/07/2018,Boy,V. Vignesh,9884011224',
    'OLD/2024/103,03/06/2024,Class 2,B,Mithra Raj,05/05/2019,Girl,R. Raj,9884011225',
    'OLD/2024/104,03/06/2024,Class 2,Z,Kiran Kumar,01/01/2019,Boy,,',
].join('\n');

/*
| Import data (decisions 84, 104): students with their parents from a CSV, a row to fix, the run,
| and taking it back. The students are cancelled again at the end, so no other journey sees them;
| their admission numbers are typed, as for students admitted before Vidyamesh, so the school's
| series is not moved on (the students journey expects its next number).
*/
test('the school admin imports three students with their fathers, sees the row to fix, and takes the import back', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Import data' }).click();

    const card = page.getByRole('region', { name: 'Students with parents' });
    await card.getByRole('button', { name: 'Import a file' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.locator('input[type=file]').setInputFiles({ name: 'new-students.csv', mimeType: 'text/csv', buffer: Buffer.from(CSV) });
    await dialog.getByRole('button', { name: 'Upload and read' }).click();

    // The columns are matched from their headers; the person checks and confirms.
    await expect(page.getByRole('heading', { name: 'Match the file\'s columns' })).toBeVisible();
    await expect(page.getByRole('combobox', { name: 'What “Std” is' })).toHaveValue('class');
    await expect(page.getByRole('combobox', { name: 'What “Father mobile no” is' })).toHaveValue('father_mobile');
    await page.getByRole('button', { name: 'Check every row' }).click();

    await expect(page.getByRole('heading', { name: 'Import', level: 2 })).toBeVisible();
    await expect(page.getByText('Ready to import: 3. Left out, to fix in the file and import again: 1.')).toBeVisible();
    const toFix = page.getByRole('region', { name: 'Rows to fix or look at' });
    await expect(toFix.getByRole('row').filter({ hasText: /^5/ })).toContainText('Section: There is no section "Z"');

    await page.getByRole('button', { name: 'Import 3 rows' }).click();
    await expect(page.getByText(/^3 imported on /)).toBeVisible();

    // They are students now.
    await page.getByRole('button', { name: 'Search the school' }).click();
    await page.getByRole('combobox', { name: 'Search for a student or guardian' }).fill('Sanjana Prabhu');
    await expect(page.getByRole('option').filter({ hasText: 'Sanjana Prabhu' })).toContainText('Class 2 A');
    await page.keyboard.press('Escape');

    await page.getByRole('button', { name: 'Take this import back' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Take this import back' }).click();
    await expect(page.getByText(/^Taken back on /)).toBeVisible();

    await page.getByRole('button', { name: 'Search the school' }).click();
    await page.getByRole('combobox', { name: 'Search for a student or guardian' }).fill('Sanjana Prabhu');
    await expect(page.getByText('Nothing found for “Sanjana Prabhu”.')).toBeVisible();
});

const STAFF_CSV = [
    'Emp No,Name,Sex,Mobile No,Type,Cadre,Post,Dept,DOJ',
    'OLD/T/41,G. Saraswathi,F,9884022001,Teaching,PRT,PRT,Pre-primary,01/06/2016',
    'OLD/S/42,P. Velu,M,9884022002,Non-teaching,,Driver,Transport,15/06/2019',
].join('\n');

/*
| Staff from a CSV (decision 105), taken back at the end. Employee numbers are typed, so the
| school's series is not moved on (the staff journey expects its next number).
*/
test('the school admin imports two staff into their departments and takes the import back', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Import data' }).click();

    await page.getByRole('region', { name: 'Staff', exact: true }).getByRole('button', { name: 'Import a file' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.locator('input[type=file]').setInputFiles({ name: 'staff.csv', mimeType: 'text/csv', buffer: Buffer.from(STAFF_CSV) });
    await dialog.getByRole('button', { name: 'Upload and read' }).click();

    await expect(page.getByRole('combobox', { name: 'What “Post” is' })).toHaveValue('designation');
    await page.getByRole('button', { name: 'Check every row' }).click();
    await page.getByRole('button', { name: 'Import 2 rows' }).click();
    await expect(page.getByText(/^2 imported on /)).toBeVisible();

    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Staff', exact: true }).click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('Saraswathi');
    await expect(page.getByRole('row').nth(1)).toContainText('PRT');
    await expect(page.getByRole('row').nth(1)).toContainText('Pre-primary');

    await page.goBack();
    await page.getByRole('button', { name: 'Take this import back' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Take this import back' }).click();
    await expect(page.getByText(/^Taken back on /)).toBeVisible();
});
