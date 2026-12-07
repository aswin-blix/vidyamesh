import { readFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

/*
| The registers on paper (decision 109): the school admin goes from the TC register to Registers,
| prints this year's Admission and Withdrawal Register in English and the TC register in Tamil.
| Nothing is changed, so no later journey is affected.
*/
test('the school admin prints the Admission and Withdrawal Register and the TC register', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await menu.getByRole('link', { name: 'TC register' }).click();
    await page.getByRole('link', { name: 'Print the TC register' }).click();
    await expect(page.getByRole('heading', { name: 'Registers', level: 1 })).toBeVisible();

    // The current year is chosen, from its first day to today.
    const admissions = page.getByRole('region', { name: 'Admission and Withdrawal Register' });
    await expect(admissions.getByRole('combobox', { name: 'Academic year' })).toHaveValue(/.+/);
    await expect(admissions.getByRole('textbox', { name: 'Admitted from' })).not.toHaveValue('');

    // A date left out is asked for before anything is printed.
    await admissions.getByRole('textbox', { name: 'Admitted to' }).fill('');
    await admissions.getByRole('textbox', { name: 'Admitted to' }).blur();
    await expect(admissions.getByRole('combobox', { name: 'Academic year' })).toHaveValue('');
    await admissions.getByRole('button', { name: 'Print the register' }).click();
    await expect(admissions.getByText('Give a date.')).toBeVisible();

    // The year again, and printed in English.
    const year = admissions.getByRole('combobox', { name: 'Academic year' });
    await year.selectOption({ label: '2026-27' });
    await expect(admissions.getByRole('textbox', { name: 'Admitted to' })).not.toHaveValue('');
    const [register] = await Promise.all([
        page.waitForEvent('download'),
        admissions.getByRole('button', { name: 'Print the register' }).click(),
    ]);
    expect(register.suggestedFilename()).toMatch(/^admission-register-\d{4}-\d{2}-\d{2}-to-\d{4}-\d{2}-\d{2}\.pdf$/);
    expect((await readFile(await register.path())).subarray(0, 5).toString()).toBe('%PDF-');
    await expect(page.getByText('The Admission and Withdrawal Register is downloaded.')).toBeVisible();

    // The TC register in Tamil.
    const tcs = page.getByRole('region', { name: 'TC register' });
    await tcs.getByRole('combobox', { name: 'Language' }).selectOption({ label: 'Tamil' });
    const [tcRegister] = await Promise.all([
        page.waitForEvent('download'),
        tcs.getByRole('button', { name: 'Print the TC register' }).click(),
    ]);
    expect(tcRegister.suggestedFilename()).toMatch(/^tc-register-.*\.pdf$/);
    await expect(page.getByText('The TC register is downloaded.')).toBeVisible();
});
