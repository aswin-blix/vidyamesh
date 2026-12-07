import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Staff (decision 100): the school admin adds a teacher, changes her department, relieves her,
| and adds and archives a department. Only the new teacher and department are changed.
*/
test('the school admin adds a maths teacher, moves her to science, relieves her, and keeps a new department in the list', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });

    await menu.getByRole('link', { name: 'Staff', exact: true }).click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('Meenakshi');
    await expect(page.getByRole('row')).toHaveCount(2);
    await expect(page.getByRole('row').nth(1)).toContainText('Principal');

    await page.getByRole('link', { name: 'Add staff' }).click();
    await expect(page.getByRole('heading', { name: 'Add a member of staff', level: 1 })).toBeVisible();
    await page.getByRole('combobox', { name: 'Teaching or not' }).selectOption({ label: 'Teaching' });
    await page.getByRole('combobox', { name: 'Classification' }).selectOption({ label: 'TGT (trained graduate)' });
    await page.getByRole('combobox', { name: 'Designation' }).selectOption({ label: 'TGT' });
    await page.getByRole('combobox', { name: 'Department' }).selectOption({ label: 'Mathematics' });
    await page.getByRole('textbox', { name: 'Full name' }).fill('V. Kalpana');
    await page.getByRole('combobox', { name: 'Gender' }).selectOption({ label: 'Female' });
    await page.getByRole('textbox', { name: 'Mobile number' }).fill('94443 21098');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByText('V. Kalpana is added with employee number 036.')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'V. Kalpana', level: 1 })).toBeVisible();
    await expect(page.getByText('TGT · Mathematics')).toBeVisible();

    await page.getByRole('link', { name: 'Change details' }).click();
    await expect(page.getByRole('heading', { name: 'Change V. Kalpana', level: 1 })).toBeVisible();
    await page.getByRole('combobox', { name: 'Department' }).selectOption({ label: 'Science' });
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Details of V. Kalpana saved.')).toBeVisible();
    await expect(page.getByText('TGT · Science')).toBeVisible();

    await page.getByRole('button', { name: 'Relieve' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('textbox', { name: 'Reason' }).fill('Joined a school in Trichy');
    await dialog.getByRole('button', { name: 'Relieve' }).click();
    await expect(page.getByText('V. Kalpana is relieved.')).toBeVisible();
    await expect(page.getByText(/Relieved on .*: Joined a school in Trichy/)).toBeVisible();
    await expect(page.getByRole('link', { name: 'Change details' })).toHaveCount(0);

    await menu.getByRole('link', { name: 'Departments and designations' }).click();
    await page.getByRole('textbox', { name: 'New department' }).fill('Robotics');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByText('Robotics added.')).toBeVisible();
    await page.getByRole('button', { name: 'Archive: Robotics' }).click();
    await expect(page.getByText('Robotics archived.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Bring back: Robotics' })).toBeVisible();
});
