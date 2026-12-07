import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Fee heads (decision 111): Chennai has Fees on and the usual fee heads from the demo data. The
| accountant adds a group and a head of their own, is told when a name is taken, changes the head,
| archives it and brings it back. Only the new group and head are touched.
*/
test('the accountant adds a fee group and a fee head, changes it, archives it and brings it back', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Fee heads' }).click();
    await expect(page.getByRole('heading', { name: 'Fee heads', level: 1 })).toBeVisible();

    // The usual heads, each collected for the trust into its SBI account.
    const tuition = page.getByRole('row', { name: /^Tuition Fee/ });
    await expect(tuition).toContainText('Recurring');
    await expect(tuition).toContainText('Sri Vidya Educational Trust');
    await expect(tuition).toContainText('State Bank of India XXXX7890');
    await expect(tuition).toContainText('4110 Tuition Fees');
    await expect(page.getByRole('row', { name: /^Caution Deposit/ })).toContainText('2130');

    // Every usual head is in already.
    await page.getByRole('button', { name: 'Add the usual fee heads' }).click();
    const usual = page.getByRole('dialog');
    await expect(usual.getByRole('checkbox', { name: /^Tuition Fee/ })).toBeDisabled();
    await expect(usual.getByRole('button', { name: 'Add', exact: true })).toBeDisabled();
    await usual.getByRole('button', { name: 'Cancel' }).click();

    // A group of its own.
    await page.getByRole('tab', { name: 'Groups' }).click();
    await page.getByRole('button', { name: 'Add a group' }).click();
    const group = page.getByRole('dialog');
    await group.getByRole('textbox', { name: 'Name' }).fill('Smart Learning');
    await group.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Smart Learning saved.')).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'Smart Learning' })).toContainText('no fee heads');

    // A head in it; the name of a usual head is taken.
    await page.getByRole('tab', { name: 'Fee heads' }).click();
    await page.getByRole('button', { name: 'Add a fee head' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByRole('textbox', { name: 'Name', exact: true }).fill('Tuition Fee');
    await drawer.getByRole('textbox', { name: 'Name in the regional language' }).fill('ஸ்மார்ட் வகுப்புக் கட்டணம்');
    await drawer.getByRole('textbox', { name: 'Short code' }).fill('SMC');
    await drawer.getByRole('combobox', { name: 'Group' }).selectOption({ label: 'Smart Learning' });
    await drawer.getByRole('combobox', { name: 'Kind' }).selectOption({ label: 'Recurring' });
    await drawer.getByRole('combobox', { name: 'Paid into' }).selectOption({ label: 'State Bank of India XXXX7890' });
    await drawer.getByRole('combobox', { name: 'Account in the books' }).selectOption({ label: '4190 Other Fees' });
    await drawer.getByRole('checkbox', { name: 'Charge for part of the year' }).check();
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(drawer.getByText('There is already a fee head called Tuition Fee.').first()).toBeVisible();
    await drawer.getByRole('textbox', { name: 'Name', exact: true }).fill('Smart Class Fee');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Smart Class Fee saved.')).toBeVisible();
    const head = page.getByRole('row', { name: /^Smart Class Fee/ });
    await expect(head).toContainText('(SMC)');
    await expect(head).toContainText('Smart Learning');
    await expect(head).toContainText('Part year');
    await expect(head).toContainText('4190 Other Fees');

    // Changed: optional, paid later than tuition.
    await head.getByRole('button', { name: 'Change: Smart Class Fee' }).click();
    await drawer.getByRole('checkbox', { name: 'Optional' }).check();
    await drawer.getByRole('spinbutton', { name: 'Order of payment' }).fill('55');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(head).toContainText('Optional');
    await expect(head).toContainText('55');

    // Archived, then brought back.
    await head.getByRole('button', { name: 'Archive: Smart Class Fee' }).click();
    await expect(page.getByText('Smart Class Fee archived.')).toBeVisible();
    await expect(head).toContainText('Archived');
    await head.getByRole('button', { name: 'Bring back: Smart Class Fee' }).click();
    await expect(page.getByText('Smart Class Fee brought back.')).toBeVisible();
    await expect(head.getByRole('button', { name: 'Change: Smart Class Fee' })).toBeVisible();
});
