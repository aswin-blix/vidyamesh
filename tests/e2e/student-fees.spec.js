import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Each student's fees (decision 113): approving Chennai's 2026-27 structures in the demo data gave
| every student their plans; LKG to Class 7 take the Activity Fee, Class 8's choices are left to
| make. The accountant opens a Class 8 B student, who pays Classes 6 to 8, has them take the
| Activity Fee, and then from July, after it was charged in June, so it is not charged. Only
| Class 8 B's first student is touched, and no other journey uses Class 8 B. Their dues follow
| (decision 116): the Activity Fee's due is raised, then cancelled, and the cancelled due stays
| in its history. The trust's books start in April 2027, so this year's dues have no entry.
*/
test('the accountant sees a student\'s fees for the year and chooses the optional fees they take', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students\' fees' }).click();
    await expect(page.getByRole('heading', { name: 'Students\' fees', level: 1 })).toBeVisible();
    await expect(page.getByText('Choose a section to see its students\' fees')).toBeVisible();

    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 8 B' });
    const rows = page.getByRole('row').filter({ has: page.getByRole('link') });
    await expect(rows).toHaveCount(13);
    // Every student pays Classes 6 to 8, and the new ones New admissions as well.
    await expect(rows.filter({ hasText: 'Classes 6 to 8' })).toHaveCount(13);

    const first = rows.first().getByRole('link');
    const href = await first.getAttribute('href');
    await first.click();
    await expect(page).toHaveURL(new RegExp(`${href}$`));
    await expect(page.getByRole('link', { name: 'Classes 6 to 8' })).toBeVisible();
    const installments = page.locator('.card', { has: page.getByRole('heading', { name: 'Installments' }) });
    const dues = page.locator('.card', { has: page.getByRole('heading', { name: 'Dues' }) });
    // The footer's amount cell before the empty "Why" cell: what the student pays after concessions.
    const total = installments.getByRole('row', { name: /^For the year/ }).getByRole('cell').nth(-2);
    const before = await total.textContent();
    const beforeAmount = Number(before.replace(/[^0-9.]/g, ''));

    // Not taken yet: the Activity Fee is shown, not charged.
    const options = page.locator('.card', { has: page.getByRole('heading', { name: 'Optional fees' }) });
    const activity = options.getByRole('listitem').filter({ hasText: 'Activity Fee' });
    await expect(activity).toContainText('Not taken');
    await expect(installments.getByRole('row', { name: /Activity Fee/ })).toContainText('Optional, not taken');
    await expect(dues.getByRole('row', { name: /Activity Fee/ })).toHaveCount(0);
    const owed = dues.getByRole('row', { name: /^For the year/ }).getByRole('cell').nth(3);
    const owedBefore = Number((await owed.textContent()).replace(/[^0-9.]/g, ''));

    // Taken from the first day: ₹1,800 for the year.
    await activity.getByRole('button', { name: 'Take' }).click();
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByLabel('Takes it from')).not.toHaveValue('');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Activity Fee saved.')).toBeVisible();
    await expect(activity).toContainText('Taken from');
    const inr = (amount) => `₹${amount.toLocaleString('en-IN', { minimumFractionDigits: 2 })}`;
    await expect(total).toContainText(inr(beforeAmount + 1800));
    // Its due is raised; its period has begun, and the books start later, so it has no entry.
    const due = dues.getByRole('row', { name: /Activity Fee/ });
    await expect(due).toContainText('₹1,800.00');
    await expect(due).toContainText('To pay');
    await expect(due).toContainText('No entry: cash basis, or in the opening balances');
    await expect(owed).toContainText(inr(owedBefore + 1800));

    // From July instead: the year's Activity Fee was charged in June, so nothing is.
    await activity.getByRole('button', { name: 'Change' }).click();
    await drawer.getByLabel('Takes it from').fill('01/07/2026');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(activity).toContainText('Taken from 01/07/2026.');
    await expect(total).toContainText(inr(beforeAmount));
    await expect(installments.getByRole('row', { name: /Activity Fee/ })).toContainText('Optional, not taken');

    // Nothing was paid on its due, so it is cancelled, out of sight until asked for, with why.
    await expect(due).toHaveCount(0);
    await expect(owed).toContainText(inr(owedBefore));
    await dues.getByRole('switch', { name: 'Show the cancelled due' }).check();
    await expect(due).toContainText('Cancelled');
    await due.getByRole('button', { name: /^Actions: Activity Fee/ }).click();
    await due.getByRole('button', { name: 'History', exact: true }).click();
    const history = page.getByRole('dialog', { name: /Activity Fee/ });
    await expect(history).toContainText('No longer charged: the student\'s fee plans changed.');
    await history.getByRole('button', { name: 'Close' }).last().click();
    await expect(history).toBeHidden();
});
