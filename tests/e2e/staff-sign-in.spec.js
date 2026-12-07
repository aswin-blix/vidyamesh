import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Staff sign-ins and teachers' own view (decision 103).
*/
test('the school admin gives a teacher a sign-in as a subject teacher, and the invitation is on its way', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Staff', exact: true }).click();
    await page.getByRole('combobox', { name: 'Designation' }).selectOption({ label: 'PGT' });
    const link = page.getByRole('row').nth(1).getByRole('link').first();
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();

    const card = page.getByRole('region', { name: 'Sign-in' });
    await expect(card.getByText(/^No sign-in yet\./)).toBeVisible();
    await card.getByRole('button', { name: 'Give a sign-in' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('checkbox', { name: 'Subject Teacher' }).check();
    await dialog.getByRole('button', { name: 'Give and send the invitation' }).click();
    await expect(page.getByText(`${name} can sign in. The invitation is sent.`)).toBeVisible();
    await expect(card.getByText('Invited: no password chosen yet')).toBeVisible();
    await expect(card.getByRole('definition').filter({ hasText: 'Subject Teacher' })).toBeVisible();
});

test('a class teacher sees only the students she teaches, her class\'s guardians, and her own record', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'divya@srividya.example');

    await page.getByRole('button', { name: 'Your account and settings' }).click();
    await page.getByRole('link', { name: 'My staff record' }).click();
    await expect(page.getByRole('heading', { name: 'My staff record', level: 1 })).toBeVisible();
    const teaching = page.getByRole('region', { name: 'This year\'s teaching' });
    const classTeacherOf = (await teaching.getByRole('definition').first().textContent()).trim();
    expect(classTeacherOf).toMatch(/^Class /);

    await teaching.getByRole('link', { name: 'My students' }).click();
    const sections = page.getByRole('combobox', { name: 'Section' });
    await expect(sections.locator('option', { hasText: classTeacherOf })).toHaveCount(1);
    const offered = (await sections.locator('option').allTextContents()).filter((o) => o.startsWith('Class '));
    expect(offered).toContain(classTeacherOf);
    expect(offered.length).toBeLessThan(28);
    await sections.selectOption({ label: classTeacherOf });
    await expect(page.getByRole('row').nth(1)).toContainText(classTeacherOf);
    await expect(page.getByRole('button', { name: 'Export' })).toHaveCount(0);

    const student = page.getByRole('row').nth(1).getByRole('link');
    const studentName = (await student.textContent()).trim();
    await student.click();
    await expect(page.getByRole('heading', { name: studentName, level: 1 })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Guardians' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Change details' })).toHaveCount(0);
});
