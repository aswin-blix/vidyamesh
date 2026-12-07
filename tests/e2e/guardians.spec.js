import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/** Opens the first student of a section from the Students list, and answers their name. */
async function openFirstStudent(page, nav, section) {
    await nav.getByRole('link', { name: 'Students', exact: true }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: section });
    await expect(page.getByRole('row')).toHaveCount(14);
    const link = page.getByRole('row').nth(1).getByRole('link');
    const name = (await link.textContent()).trim();
    await link.click();
    await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible();
    return name;
}

test('the school admin links a Class 8 child\'s guardian to a Class 6 child by the mobile number, restricts and unlinks them, and changes the guardian\'s number for a reason', async ({ page }) => {
    // Every demo student has a father and a mother; mothers often share the father's number.
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const nav = page.getByRole('complementary', { name: 'Main menu' });
    const dialog = page.getByRole('dialog');

    const elder = await openFirstStudent(page, nav, 'Class 8 A');
    let guardians = page.getByRole('region', { name: 'Guardians' });
    await expect(guardians.getByRole('listitem')).toHaveCount(2);
    const first = guardians.getByRole('listitem').first();
    const guardian = (await first.getByRole('link').first().textContent()).trim();
    const mobile = (await first.locator('a[href^="tel:"]').textContent()).trim();
    // Names can repeat between families, so the guardian is also known by their page's address.
    const page_ = await first.getByRole('link').first().getAttribute('href');

    // The younger child: the number finds the guardian, with the elder child shown as theirs.
    const younger = await openFirstStudent(page, nav, 'Class 6 A');
    guardians = page.getByRole('region', { name: 'Guardians' });
    await guardians.getByRole('button', { name: 'Add a guardian' }).click();
    await dialog.getByLabel('Mobile number').fill(mobile);
    await dialog.getByRole('button', { name: 'Find' }).click();
    await expect(dialog.getByText(new RegExp(`Children here: .*${elder.replace('.', '\\.')} \\(Class 8 A\\)`)).first()).toBeVisible();
    await dialog.getByRole('button', { name: `Link ${guardian}` }).click();
    await dialog.getByLabel('Relation').selectOption({ label: 'Guardian' });
    await dialog.getByRole('button', { name: 'Link', exact: true }).click();
    await expect(page.getByText(`${guardian} added as a guardian of ${younger}.`)).toBeVisible();
    await expect(guardians.getByRole('listitem')).toHaveCount(3);
    await expect(page.getByRole('region', { name: 'Brothers and sisters' }).getByRole('link', { name: elder })).toBeVisible();

    // A custody restriction takes away collecting; then the link is ended, and kept as history.
    const linked = guardians.getByRole('listitem').filter({ hasText: `${guardian} · Guardian` });
    await linked.getByRole('button', { name: /^Change:/ }).click();
    await dialog.getByLabel('Custody restriction').check();
    await expect(dialog.getByLabel('May collect the student from school')).toBeDisabled();
    await dialog.getByLabel('What the restriction is').fill('Not to collect the child without the mother\'s written note');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText(`Link of ${guardian} saved.`)).toBeVisible();
    await expect(linked.getByText('Custody restriction')).toBeVisible();

    await linked.getByRole('button', { name: /^Unlink:/ }).click();
    await dialog.getByLabel('Reason').fill('Linked to the wrong child');
    await dialog.getByRole('button', { name: 'Unlink' }).click();
    await expect(page.getByText(`${guardian} unlinked.`)).toBeVisible();
    await expect(guardians.getByText('1 past guardian')).toBeVisible();
    await expect(guardians.getByRole('listitem')).toHaveCount(2);

    // The family view, and a new number with its reason.
    await nav.getByRole('link', { name: 'Guardians' }).click();
    await expect(page.getByRole('heading', { name: 'Guardians', level: 1 })).toBeVisible();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill(mobile);
    await page.locator(`a[href="${page_}"]`).first().click();
    await expect(page.getByRole('heading', { name: guardian, level: 1 })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Children at this school' }).getByRole('link', { name: elder })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Unlinked' }).getByText(new RegExp(`${younger.replace('.', '\\.')} \\(Guardian\\).*Linked to the wrong child`))).toBeVisible();
    await page.getByRole('button', { name: 'Change details' }).click();
    await dialog.getByLabel('Mobile number', { exact: true }).fill('94440 55555');
    await dialog.getByLabel('Why the mobile number is changing').fill('Came to the office with a new SIM');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText(`Details of ${guardian} saved.`)).toBeVisible();
    await expect(page.getByRole('definition').filter({ hasText: '+91 94440 55555' })).toBeVisible();
});
