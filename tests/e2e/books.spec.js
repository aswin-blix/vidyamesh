import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| The books of account (decision 110): the accountant sets up the transport company's books (the
| trust's are set up by the demo data), adds an account to its chart, and asks to lock April; the
| principal approves and the month is locked. Only the transport company's books are touched, and
| nothing is left waiting for the principal.
*/
test('the accountant sets up the transport company\'s books, adds an account, and locks April once the principal approves', async ({ page, browser }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'Books of account' }).click();
    await expect(page.getByRole('heading', { name: 'Books of account', level: 1 })).toBeVisible();

    // The trust's books are set up for the year they start.
    const trust = page.getByRole('region', { name: 'Sri Vidya Educational Trust' });
    await expect(trust.getByRole('heading', { name: /Financial year 2027-28/ })).toBeVisible();

    // The transport company has no basis yet: its books can be set up, but nothing is posted.
    const transport = page.getByRole('region', { name: 'Sri Vidya Transport Services Private Limited' });
    await expect(transport.getByText('Basis not chosen')).toBeVisible();
    await transport.getByRole('button', { name: /^Set up the books/ }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Set up the books' }).click();
    await expect(page.getByText('The books of Sri Vidya Transport Services Private Limited are set up.')).toBeVisible();
    await expect(transport.getByRole('heading', { name: /Financial year 2026-27/ })).toBeVisible();

    // Its chart, from the template; an account of its own under Income.
    await transport.getByRole('link', { name: /^Chart of accounts/ }).click();
    await expect(page.getByRole('heading', { name: 'Chart of accounts: Sri Vidya Transport Services Private Limited', level: 1 })).toBeVisible();
    await expect(page.getByRole('row', { name: /^1110 Cash in Hand/ })).toContainText('Cash at the fee counter');
    await page.getByRole('button', { name: 'Add an account' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByRole('combobox', { name: 'Group' }).selectOption({ label: '4000 Income' });
    await drawer.getByRole('textbox', { name: 'Code' }).fill('4130');
    await drawer.getByRole('textbox', { name: 'Name' }).fill('Bus Fees');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(drawer.getByText('Code 4130 is already used in this chart.').first()).toBeVisible();
    await drawer.getByRole('textbox', { name: 'Code' }).fill('4140');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Account 4140 is saved.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^4140 Bus Fees/ })).toContainText('Income');

    // April has ended: the accountant asks to lock it.
    await page.getByRole('link', { name: 'Back to the books' }).click();
    await transport.getByRole('button', { name: 'Lock: Apr 2026' }).click();
    const lock = page.getByRole('dialog');
    await lock.getByRole('textbox', { name: 'Why is it ready to lock?' }).fill('April bus fees reconciled with the bank statement');
    await lock.getByRole('button', { name: 'Ask to lock' }).click();
    await expect(page.getByText('The request to lock Apr 2026 is waiting for the Principal.')).toBeVisible();
    await expect(transport.getByRole('row', { name: /^Apr 2026/ })).toContainText('Lock waiting for approval');

    // The principal approves.
    const other = await browser.newContext();
    const principal = await other.newPage();
    await signInWithPassword(principal, 'sri-vidya-chennai', 'meenakshi@srividya.example');
    await principal.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'My approvals' }).click();
    await principal.getByRole('button', { name: 'Decide: Lock Apr 2026 in the books of Sri Vidya Transport Services Private Limited', exact: false }).click();
    const decide = principal.getByRole('dialog');
    await expect(decide.getByRole('row', { name: /^Reason/ })).toContainText('April bus fees reconciled with the bank statement');
    await decide.getByRole('button', { name: 'Approve' }).click();
    await expect(principal.getByText('Nothing is waiting for you.')).toBeVisible();
    await other.close();

    // Locked; May is next.
    await page.reload();
    await expect(transport.getByRole('row', { name: /^Apr 2026/ })).toContainText('Locked');
    await expect(transport.getByRole('button', { name: 'Lock: May 2026' })).toBeVisible();
});
