import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| Concessions (decision 114): the demo data has the usual kinds of concession and no Class 8
| concessions. The accountant gives Class 8 B's second student a sibling concession on tuition,
| under ₹5,000 of the year's fees, so it is approved at once, then ends it from the first day so
| nothing is taken off. A staff ward concession on every head waits for the Principal, who
| rejects it, so nothing is left waiting. Only Class 8 B's second student is touched. The
| student's dues follow (decision 116): the concession is taken off them, then given back.
*/
const inr = (text) => Number(text.replace(/[^0-9.]/g, ''));

test('the accountant gives a concession, ends it, and the Principal rejects a larger one', async ({ page, browser }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students\' fees' }).click();
    await page.getByRole('combobox', { name: 'Section' }).selectOption({ label: 'Class 8 B' });
    const rows = page.getByRole('row').filter({ has: page.getByRole('link') });
    await expect(rows).toHaveCount(13);
    const student = rows.nth(1).getByRole('link');
    const name = (await student.textContent()).trim();
    const href = await student.getAttribute('href');
    await student.click();
    await expect(page).toHaveURL(new RegExp(`${href}$`));
    await expect(page.getByText('No concessions for this year.')).toBeVisible();

    const installments = page.locator('.card', { has: page.getByRole('heading', { name: 'Installments' }) });
    const footer = installments.getByRole('row', { name: /^For the year/ });
    // The dues' footer cells: amount, taken off, paid, still to pay.
    const duesOff = page.locator('.card', { has: page.getByRole('heading', { name: 'Dues' }) }).getByRole('row', { name: /^For the year/ }).getByRole('cell').nth(1);
    await expect(duesOff).toHaveText('₹0.00');
    // Footer cells: before concessions, concessions, to pay, and an empty "Why".
    const total = footer.getByRole('cell').nth(-2);
    await expect(total).toContainText('₹');
    const before = inr(await total.textContent());

    // 10% of tuition: the kind fills in its usual amount. Under ₹5,000, so approved at once.
    await page.getByRole('button', { name: 'Give a concession' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByLabel('Kind of concession').selectOption({ label: 'Sibling concession' });
    await expect(drawer.getByLabel('Percentage off')).toHaveValue('10');
    await drawer.getByLabel('Fee head').selectOption({ label: 'Tuition Fee' });
    await drawer.getByLabel('Reason').fill('Elder sister studies in Class 10');
    await drawer.getByRole('button', { name: 'Give a concession' }).click();
    await expect(page.getByText('Concession given.')).toBeVisible();

    const concessions = page.locator('.card', { has: page.getByRole('heading', { name: 'Concessions' }) });
    const sibling = concessions.getByRole('listitem').filter({ hasText: 'Sibling concession' });
    await expect(sibling).toContainText('Approved');
    await expect(sibling).toContainText('10% · Tuition Fee');
    const off = footer.getByRole('cell').nth(-3);
    await expect(off).not.toHaveText('₹0.00');
    const taken = inr(await off.textContent());
    expect(taken).toBeGreaterThan(0);
    expect(taken).toBeLessThan(5000);
    await expect(total).toHaveText(`₹${(before - taken).toLocaleString('en-IN', { minimumFractionDigits: 2 })}`);
    await expect(duesOff).toHaveText(await off.textContent());

    // Ended from the day before it began: nothing is taken off.
    await sibling.getByRole('button', { name: 'End: Sibling concession' }).click();
    const validFrom = (await sibling.textContent()).match(/(\d\d)\/(\d\d)\/(\d{4}) to/);
    const dayBefore = new Date(Date.UTC(Number(validFrom[3]), Number(validFrom[2]) - 1, Number(validFrom[1]) - 1));
    const shown = `${String(dayBefore.getUTCDate()).padStart(2, '0')}/${String(dayBefore.getUTCMonth() + 1).padStart(2, '0')}/${dayBefore.getUTCFullYear()}`;
    await drawer.getByLabel('Last day').fill(shown);
    await drawer.getByLabel('Why it ends').fill('Sister left the school');
    await drawer.getByRole('button', { name: 'End', exact: true }).click();
    await expect(page.getByText('Sibling concession ended.')).toBeVisible();
    await expect(sibling).toContainText(`Ended after ${shown}: Sister left the school`);
    await expect(sibling.getByRole('button', { name: 'End: Sibling concession' })).toHaveCount(0);
    await expect(off).toHaveText('₹0.00');
    await expect(duesOff).toHaveText('₹0.00');

    // Half of every head is more than ₹5,000: it waits for the Principal and takes nothing off yet.
    await page.getByRole('button', { name: 'Give a concession' }).click();
    await drawer.getByLabel('Kind of concession').selectOption({ label: 'Staff ward concession' });
    await expect(drawer.getByLabel('Percentage off')).toHaveValue('50');
    await drawer.getByLabel('Reason').fill('Father teaches mathematics here');
    await drawer.getByRole('button', { name: 'Give a concession' }).click();
    await expect(page.getByText('Concession sent for approval.')).toBeVisible();
    const ward = concessions.getByRole('listitem').filter({ hasText: 'Staff ward concession' });
    await expect(ward).toContainText('Waiting for approval');
    await expect(off).toHaveText('₹0.00');

    // The Principal rejects it.
    const other = await browser.newContext();
    const principal = await other.newPage();
    await signInWithPassword(principal, 'sri-vidya-chennai', 'meenakshi@srividya.example');
    await principal.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'My approvals' }).click();
    await principal.getByRole('button', { name: `Decide: Staff ward concession for ${name}`, exact: false }).click();
    const decide = principal.getByRole('dialog');
    await expect(decide.getByRole('row', { name: /^Concession/ })).toContainText('50.00%');
    await expect(decide.getByRole('row', { name: /^Fee head/ })).toContainText('All fee heads but deposits');
    await decide.getByLabel('Comment (needed to reject)').fill('Staff ward concession is for staff children from Class 1 only');
    await decide.getByRole('button', { name: 'Reject' }).click();
    await expect(principal.getByText('Nothing is waiting for you.')).toBeVisible();
    await other.close();

    await page.reload();
    await expect(ward).toContainText('Rejected');
    await expect(total).toHaveText(`₹${before.toLocaleString('en-IN', { minimumFractionDigits: 2 })}`);

    // The year's concessions list both.
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Concessions' }).click();
    const given = page.getByRole('row').filter({ hasText: name });
    await expect(given).toHaveCount(2);
    await expect(given.filter({ hasText: 'Staff ward concession' })).toContainText('Rejected');
    await expect(given.filter({ hasText: 'Sibling concession' })).toContainText('Ended after');
    await page.getByRole('tab', { name: 'Kinds of concession' }).click();
    await expect(page.getByRole('listitem').filter({ hasText: 'Merit scholarship' })).toContainText('25%');
});
