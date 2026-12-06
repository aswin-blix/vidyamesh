import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

test('the school admin ticks the usual houses, streams, shifts and CBSE subjects, adds a run of rooms and the usual holidays, uses the CBSE plan for the lists still empty, and what the school has is left alone', async ({ page }) => {
    // Chennai's demo school already has Tagore house, Science, Commerce and Humanities, a Regular shift, Tamil without a board code,
    // Rooms 101 to 114, and most national days.
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const nav = page.getByRole('complementary', { name: 'Main menu' });
    await nav.getByRole('link', { name: 'Classes and rooms' }).click();
    await expect(page.getByRole('heading', { name: 'Classes and rooms', level: 1 })).toBeVisible();
    const dialog = page.getByRole('dialog');

    await page.getByRole('tab', { name: 'Houses' }).click();
    await page.getByRole('button', { name: 'Add the usual houses' }).click();
    await expect(dialog.getByRole('checkbox', { name: /^Tagore/ })).toBeDisabled();
    await expect(dialog.getByText('Already there')).toBeVisible();
    await dialog.getByRole('checkbox', { name: /^Red House/ }).check();
    await dialog.getByRole('checkbox', { name: /^Blue House/ }).check();
    await dialog.getByRole('button', { name: 'Add 2' }).click();
    await expect(page.getByText('2 houses added.')).toBeVisible();
    await expect(page.getByRole('row', { name: 'Red House #c62828' })).toBeVisible();

    await page.getByRole('tab', { name: 'Streams' }).click();
    await page.getByRole('button', { name: 'Add the usual streams' }).click();
    await dialog.getByRole('button', { name: 'Tick all', exact: true }).click();
    await expect(dialog.getByRole('checkbox', { name: /^Vocational/ })).toBeChecked();
    await dialog.getByRole('button', { name: 'Add 1' }).click();
    await expect(page.getByText('1 stream added.')).toBeVisible();
    await expect(page.getByRole('row', { name: 'Vocational VOC' })).toBeVisible();

    await page.getByRole('tab', { name: 'Shifts' }).click();
    await page.getByRole('button', { name: 'Add the usual shifts' }).click();
    await expect(dialog.getByRole('checkbox', { name: /^Regular/ })).toBeDisabled();
    await dialog.getByRole('checkbox', { name: /^Full day 09:00 – 16:20/ }).check();
    await dialog.getByRole('button', { name: 'Add 1' }).click();
    await expect(page.getByText('1 shift added.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^Full day 09:00 16:20/ })).toBeVisible();

    // CBSE's names and codes: Tamil is there without a board code, so it gets CBSE's.
    await page.getByRole('tab', { name: 'Subjects' }).click();
    await page.getByRole('button', { name: 'Add the usual subjects' }).click();
    await dialog.getByLabel('Board').selectOption({ label: 'CBSE, with subject codes' });
    await expect(dialog.getByRole('group', { name: 'Classes 9 and 10' })).toBeVisible();
    await expect(dialog.getByRole('checkbox', { name: /^Tamil TAM · board code 006 Gets the board code/ })).toBeEnabled();
    await dialog.getByRole('checkbox', { name: /^Tamil TAM/ }).check();
    await dialog.getByRole('checkbox', { name: /^Information Technology/ }).check();
    await dialog.getByRole('button', { name: 'Add 2' }).click();
    await expect(page.getByText('1 subject added. 1 subject given its board code.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^Information Technology — IT/ })).toBeVisible();

    // Rooms 113 and 114 are there already; 115 and 116 are new.
    await page.getByRole('tab', { name: 'Rooms' }).click();
    await page.getByRole('button', { name: 'Add numbered rooms' }).click();
    await dialog.getByLabel('First number').fill('113');
    await dialog.getByLabel('Last number').fill('116');
    await expect(dialog.getByText('Adds Room 113 to Room 116: 4 rooms.')).toBeVisible();
    await dialog.getByRole('button', { name: 'Add these rooms' }).click();
    await expect(page.getByText('2 rooms added.')).toBeVisible();
    await expect(page.getByRole('row', { name: 'Room 116 Classroom 40' })).toBeVisible();

    // The calendar: only Tamil New Year is not in it yet, and it comes ticked.
    await nav.getByRole('link', { name: 'School calendar' }).click();
    await page.getByRole('button', { name: 'Add the usual holidays' }).click();
    await expect(dialog.getByRole('checkbox', { name: /^Republic Day/ })).toBeDisabled();
    await expect(dialog.getByRole('checkbox', { name: /^Tamil New Year 14\/04\/2027/ })).toBeChecked();
    await dialog.getByRole('button', { name: 'Add 1' }).click();
    await expect(page.getByText('1 holiday added.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^14\/04\/2027 Tamil New Year Holiday The whole school/ })).toBeVisible();

    // The CBSE plan: every class and the Science and Commerce streams have their lists already; only Humanities in 11 and 12 is filled in.
    await nav.getByRole('link', { name: 'Subjects of each class' }).click();
    const humanities = page.getByRole('region', { name: 'Class 11 Humanities' });
    await expect(humanities.getByText('No subjects yet.')).toBeVisible();
    await page.getByRole('button', { name: 'Use the CBSE plan' }).click();
    await dialog.getByRole('button', { name: 'Use the plan' }).click();
    await expect(page.getByText(/^Subjects filled in for 2 lists; \d+ already had subjects\. \d+ subjects added to the school\.$/)).toBeVisible();
    await expect(humanities.getByRole('listitem')).toHaveText([
        'History', 'Political Science', 'Geography Choice: Elective', 'Psychology Choice: Elective', 'Sociology Choice: Elective',
        'Economics Choice: Fifth subject', 'Physical Education Choice: Fifth subject', 'Informatics Practices Choice: Fifth subject',
    ]);
    await expect(page.getByRole('region', { name: 'Class 6', exact: true }).getByRole('listitem').first()).toHaveText(/^English/);
});
