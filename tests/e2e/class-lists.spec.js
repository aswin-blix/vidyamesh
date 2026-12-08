import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/** A name such as "R. Kavya" read as plain text in a pattern. */
const plain = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

test('the school admin numbers a section\'s roll, fills in houses and a choice, adds the student to the Hindi batch, changes her roll number, and moves another student', async ({ page }) => {
    // Chennai's demo class lists are done, except Class 6 B (13 students), left for doing by hand.
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const nav = page.getByRole('complementary', { name: 'Main menu' });
    const dialog = page.getByRole('dialog');

    await nav.getByRole('link', { name: 'Class lists' }).click();
    await expect(page.getByRole('heading', { name: 'Class lists', level: 1 })).toBeVisible();
    await expect(page.getByRole('row', { name: 'Class 6 A 13 13 of 13 13 of 13 13 of 13' })).toBeVisible();
    await expect(page.getByRole('row', { name: 'Class 6 B 13 0 of 13 0 of 13 0 of 13' })).toBeVisible();

    await page.getByRole('link', { name: 'Class 6 B', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Class 6 B', level: 1 })).toBeVisible();
    await expect(page.getByText('Everyone takes: English, Mathematics, Science, Social Science, Physical Education')).toBeVisible();

    await page.getByRole('button', { name: 'Number the roll' }).click();
    await dialog.getByLabel('Order').selectOption({ label: 'Girls first, then by name' });
    await dialog.getByRole('button', { name: 'Number the roll' }).click();
    await expect(page.getByText('13 roll numbers changed.')).toBeVisible();

    await page.getByRole('button', { name: 'Fill in houses' }).click();
    await dialog.getByRole('button', { name: 'Fill in houses' }).click();
    await expect(page.getByText('13 students given a house.')).toBeVisible();

    // Roll number 1 is a girl: she takes Hindi.
    const first = page.getByRole('row').nth(1);
    await expect(first.getByRole('cell').first()).toHaveText('1');
    const name = (await first.getByRole('link').textContent()).trim();
    await first.getByRole('combobox', { name: `Second language: ${name}` }).selectOption({ label: 'Hindi' });
    await page.getByRole('button', { name: 'Save choices' }).click();
    await expect(page.getByText('Subject choices of Class 6 B saved.')).toBeVisible();

    // The Hindi batch: from Class 6 B only she takes Hindi, so only she is ticked.
    await nav.getByRole('link', { name: 'Class lists' }).click();
    await page.getByRole('link', { name: 'Class 6-8 Hindi' }).click();
    await expect(page.getByRole('heading', { name: 'Class 6-8 Hindi', level: 1 })).toBeVisible();
    await page.getByRole('button', { name: 'Add students' }).click();
    await dialog.getByLabel('Section').selectOption({ label: 'Class 6 B' });
    await expect(dialog.getByRole('checkbox', { name: new RegExp(`^1\\. ${plain(name)}$`) })).toBeChecked();
    await expect(dialog.getByRole('checkbox', { name: /does not take Hindi/ }).first()).not.toBeChecked();
    await dialog.getByRole('button', { name: 'Add 1' }).click();
    await expect(page.getByText('1 student added.')).toBeVisible();
    await expect(page.getByRole('row', { name: new RegExp(`^${plain(name)} Class 6 B 1 `) })).toBeVisible();

    // Her page: this year, then a new roll number, kept in the history.
    await page.getByRole('link', { name }).click();
    await expect(page.getByRole('heading', { name: 'This year: 2026-27' })).toBeVisible();
    await expect(page.getByRole('definition').filter({ hasText: 'English, Mathematics, Science, Social Science, Physical Education, Hindi' })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Joined batch Class 6-8 Hindi' })).toBeVisible();
    await page.getByRole('button', { name: 'Change', exact: true }).click();
    await dialog.getByRole('spinbutton', { name: 'Roll no.' }).fill('14');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText(`This year of ${name} saved.`)).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Roll number: 1 → 14' })).toBeVisible();

    // Another student moves from Class 7 A to 7 B, for a reason.
    await nav.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 7 A' });
    await expect(page.getByRole('row')).toHaveCount(14);
    const other = page.getByRole('row').nth(1).getByRole('link');
    const otherName = (await other.textContent()).trim();
    await other.click();
    await page.getByRole('button', { name: 'Move to another section' }).click();
    await dialog.getByLabel('New section').selectOption({ label: 'Class 7 B' });
    await dialog.getByLabel('Reason').fill('Parent asked to join her cousin\'s section');
    await dialog.getByRole('button', { name: 'Move', exact: true }).click();
    await expect(page.getByText(`${otherName} moved to Class 7 B.`)).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Section: Class 7 A → Class 7 B' })).toBeVisible();
    await expect(page.getByText('Class 7 B · 2026-27')).toBeVisible();
});
