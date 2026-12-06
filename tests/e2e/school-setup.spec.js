import { expect, test } from '@playwright/test';
import { schoolUrl } from './support/env.js';
import { signInWithPassword, signOut } from './support/helpers.js';

// A small PNG: a 2×2 blue square.
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR4nGNQ8Z4NRAwQCgAbSgQpf4rTMgAAAABJRU5ErkJggg==', 'base64');

test('a principal fills in the school profile, adds a logo and colour, and the sign-in page shows them', async ({ page }) => {
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'School profile' }).click();
    await expect(page.getByRole('heading', { name: 'School profile', level: 1 })).toBeVisible();

    await page.getByLabel('Board').selectOption('state');
    await page.getByLabel('Town or city').fill('Coimbatore');
    await page.getByLabel('State').selectOption({ label: 'Tamil Nadu' });
    await page.getByLabel('PIN code').fill('641004');
    await page.getByLabel('UDISE+ code').fill('33020400777');
    await page.getByRole('button', { name: 'Save profile' }).click();
    await expect(page.getByText('Profile saved.')).toBeVisible();

    // The logo uploads as soon as it is chosen; the colour must be readable on white.
    const logo = page.locator('.col > .card').filter({ has: page.getByText('Square works best.') });
    await logo.locator('input[type=file]').setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: PNG });
    await expect(logo.getByRole('img', { name: 'Logo of the school' })).toBeVisible();
    await page.getByRole('textbox', { name: 'Colour', exact: true }).fill('#ffeb3b');
    await page.getByRole('button', { name: 'Save branding' }).click();
    await expect(page.getByText('This colour is too light to read on white.').first()).toBeVisible();
    await page.getByRole('textbox', { name: 'Colour', exact: true }).fill('#1b5e20');
    await page.getByRole('button', { name: 'Save branding' }).click();
    await expect(page.getByText('Branding saved.')).toBeVisible();

    // The menu now carries the logo and the colour.
    await expect(page.locator('.vm-brand img')).toBeVisible();
    await expect(page.getByRole('navigation').getByRole('link', { name: 'School profile' })).toHaveCSS('color', 'rgb(27, 94, 32)');

    await signOut(page);
    await page.goto(schoolUrl('bharathi-coimbatore', '/sign-in'));
    await expect(page.locator('main header img')).toBeVisible();
});

test('the group admin sets the transport company\'s accounting basis and adds its bank account, with the password asked again', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-trust', 'lakshmi@srividya.example');
    await page.getByRole('navigation').getByRole('link', { name: 'Legal entities' }).click();
    await expect(page.getByRole('heading', { name: 'Legal entities and bank accounts', level: 1 })).toBeVisible();

    // The trust's accounts show only their last four digits.
    const trust = page.getByRole('region', { name: 'Sri Vidya Educational Trust' });
    await expect(trust.getByRole('cell', { name: 'XXXX7890', exact: true })).toBeVisible();
    await expect(trust.getByText('XXXXX1234X')).toBeVisible();

    const transport = page.getByRole('region', { name: 'Sri Vidya Transport Services Private Limited' });
    await expect(transport.getByText('Not chosen yet')).toBeVisible();
    await transport.getByRole('button', { name: 'Edit: Sri Vidya Transport Services Private Limited' }).click();
    await page.getByLabel('Accounting basis').selectOption('cash');
    await page.getByRole('button', { name: 'Save legal entity' }).click();
    await expect(page.getByText('Legal entity saved.')).toBeVisible();
    await expect(transport.getByText('Cash')).toBeVisible();

    await transport.getByRole('button', { name: 'Add bank account: Sri Vidya Transport Services Private Limited' }).click();
    await page.getByRole('textbox', { name: 'Bank', exact: true }).fill('Indian Overseas Bank');
    await page.getByLabel('Branch').fill('Anna Nagar, Madurai');
    await page.getByRole('textbox', { name: 'Account number', exact: true }).fill('1234 5678 9012');
    await page.getByLabel('Account number again').fill('123456789012');
    await page.getByLabel('IFSC').fill('ioba0001234');
    await page.getByLabel('Your password').fill('not-my-password');
    await page.getByRole('button', { name: 'Save bank account' }).click();
    await expect(page.getByText('The password is wrong.').first()).toBeVisible();

    await page.getByLabel('Your password').fill('Vidyamesh-Demo-2027');
    await page.getByRole('button', { name: 'Save bank account' }).click();
    await expect(page.getByText('Bank account saved.')).toBeVisible();
    await expect(transport.getByRole('cell', { name: 'XXXX9012', exact: true })).toBeVisible();
    await expect(transport.getByRole('cell', { name: 'IOBA0001234', exact: true })).toBeVisible();
});

test('a principal adds the academic year with its terms, activates it, and it becomes the current year', async ({ page }) => {
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'Academic years' }).click();
    await expect(page.getByRole('heading', { name: 'Academic years and terms', level: 1 })).toBeVisible();
    await expect(page.getByText('No academic years yet')).toBeVisible();

    await page.getByRole('button', { name: 'Add academic year' }).first().click();
    const drawer = page.getByRole('dialog');
    await drawer.getByLabel('Starts on').fill('01/06/2026');
    await drawer.getByLabel('Starts on').press('Enter');
    await drawer.getByLabel('Ends on').fill('30/04/2027');
    await drawer.getByLabel('Ends on').press('Enter');
    // The name comes from the dates.
    await expect(drawer.getByRole('textbox', { name: 'Name', exact: true }).first()).toHaveValue('2026-27');

    const terms = [['Term I', '01/06/2026', '30/09/2026'], ['Term II', '01/10/2026', '31/12/2026'], ['Term III', '02/01/2027', '30/04/2027']];
    for (const [index, [name, from, to]] of terms.entries()) {
        await drawer.getByRole('button', { name: 'Add term' }).click();
        const term = drawer.getByRole('group', { name: `Term ${index + 1}` });
        await term.getByRole('textbox', { name: 'Name' }).fill(name);
        await term.getByRole('textbox', { name: 'From', exact: true }).fill(from);
        await term.getByRole('textbox', { name: 'From', exact: true }).press('Enter');
        await term.getByRole('textbox', { name: 'To', exact: true }).fill(to);
        await term.getByRole('textbox', { name: 'To', exact: true }).press('Enter');
    }
    // A mistake first: the second term overlaps the first.
    await drawer.getByRole('group', { name: 'Term 2' }).getByRole('textbox', { name: 'From', exact: true }).fill('30/09/2026');
    await drawer.getByRole('group', { name: 'Term 2' }).getByRole('textbox', { name: 'From', exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Save academic year' }).click();
    await expect(drawer.getByText('Term II overlaps Term I.').first()).toBeVisible();
    await drawer.getByRole('group', { name: 'Term 2' }).getByRole('textbox', { name: 'From', exact: true }).fill('01/10/2026');
    await drawer.getByRole('group', { name: 'Term 2' }).getByRole('textbox', { name: 'From', exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Save academic year' }).click();
    await expect(page.getByText('Academic year saved.')).toBeVisible();

    const year = page.getByRole('region', { name: '2026-27' });
    await expect(year.getByText('Planned')).toBeVisible();
    await expect(year.getByRole('cell', { name: 'Term III' })).toBeVisible();
    await expect(year.getByText('01/06/2026 to 30/04/2027')).toBeVisible();

    await year.getByRole('button', { name: 'Activate: 2026-27' }).click();
    await expect(page.getByText('The school has no current year yet, so this one becomes the current year.')).toBeVisible();
    await page.getByRole('dialog').getByRole('button', { name: 'Activate', exact: true }).click();
    await expect(page.getByText('2026-27 is active.')).toBeVisible();
    await expect(year.getByText('Current year')).toBeVisible();
    await expect(year.getByRole('button', { name: 'Close year: 2026-27' })).toHaveCount(0);
});

test('the principal follows the setup wizard: the academic year goes in progress, the profile is finished and marked done', async ({ page }) => {
    // Runs after the two journeys above, which gave Bharathi its logo, board, town and current year.
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'Set up your school' }).click();
    await expect(page.getByRole('heading', { name: 'Set up your school', level: 1 })).toBeVisible();
    await expect(page.getByText('0 of 3 steps done.')).toBeVisible();

    const year = page.getByRole('region', { name: '3. Academic year' });
    await year.getByRole('button', { name: 'Mark step done: Academic year' }).click();
    await expect(page.getByText('Academic year: marked in progress.')).toBeVisible();
    await expect(year.getByText('In progress', { exact: true })).toBeVisible();
    await expect(year.getByRole('button', { name: 'Mark step done: Academic year' })).toHaveCount(0);

    // Bharathi has no legal entity, and its principal cannot add one.
    const entities = page.getByRole('region', { name: '2. Legal entities and bank accounts' });
    await expect(entities.getByRole('button', { name: 'Mark step done: Legal entities and bank accounts' })).toBeDisabled();
    await expect(entities.getByText('Your organization\'s Group Admin adds these')).toBeVisible();

    const profile = page.getByRole('region', { name: '1. Profile and branding' });
    await expect(profile.getByRole('button', { name: 'Mark step done: Profile and branding' })).toBeDisabled();
    await profile.getByRole('link', { name: 'Open school profile' }).click();
    await page.getByRole('textbox', { name: 'Address', exact: true }).fill('45, Avinashi Road, Peelamedu');
    await page.getByRole('textbox', { name: 'Phone', exact: true }).fill('0422 257 1234');
    await page.getByRole('button', { name: 'Save profile' }).click();
    await expect(page.getByText('Profile saved.')).toBeVisible();
    await page.getByRole('link', { name: 'Back to setup' }).click();

    await page.getByRole('region', { name: '1. Profile and branding' }).getByRole('button', { name: 'Mark step done: Profile and branding' }).click();
    await expect(page.getByText('Profile and branding: marked done.')).toBeVisible();
    await expect(page.getByRole('region', { name: '1. Profile and branding' }).getByText('Done', { exact: true })).toBeVisible();
    await expect(page.getByText('1 of 3 steps done.')).toBeVisible();
});

test('a principal adds the usual classes, a house and a room, and archives a class and brings it back', async ({ page }) => {
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'Classes and rooms' }).click();
    await expect(page.getByRole('heading', { name: 'Classes and rooms', level: 1 })).toBeVisible();
    await expect(page.getByText('No classes yet')).toBeVisible();

    await page.getByRole('button', { name: 'Add the usual classes' }).click();
    const modal = page.getByRole('dialog');
    await modal.getByLabel('First class').selectOption({ label: 'LKG' });
    await modal.getByLabel('Last class').selectOption({ label: 'Class 10' });
    await modal.getByRole('button', { name: 'Add these classes' }).click();
    await expect(page.getByText('12 classes added.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^LKG LKG Pre-primary UKG/ })).toBeVisible();
    await expect(page.getByRole('row', { name: /^Class 10 10 Secondary —/ })).toBeVisible();

    // UKG cannot be archived while LKG is promoted to it; LKG can, and comes back.
    await page.getByRole('button', { name: 'Archive: UKG' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Archive', exact: true }).click();
    await expect(page.getByText('LKG is promoted to this class. Change that first.')).toBeVisible();
    await page.getByRole('button', { name: 'Archive: LKG' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Archive', exact: true }).click();
    await expect(page.getByText('LKG archived.')).toBeVisible();
    await page.getByRole('button', { name: 'Bring back: LKG' }).click();
    await expect(page.getByText('LKG brought back.')).toBeVisible();

    await page.getByRole('tab', { name: 'Houses' }).click();
    await page.getByRole('button', { name: 'Add house' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByLabel('Name').fill('Bharathi');
    await drawer.getByLabel('Colour').fill('#d32f2f');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Bharathi saved.')).toBeVisible();
    await expect(page.getByRole('cell', { name: '#d32f2f' })).toBeVisible();

    await page.getByRole('tab', { name: 'Rooms' }).click();
    await page.getByRole('button', { name: 'Add room' }).click();
    await drawer.getByLabel('Name').fill('Physics Lab');
    await drawer.getByLabel('Kind').selectOption({ label: 'Lab' });
    await drawer.getByLabel('Seats').fill('30');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('row', { name: 'Physics Lab Lab 30' })).toBeVisible();
});

test('a principal adds two sections of Class 6 at once, gives one a room and Tamil medium, and is refused the same room twice', async ({ page }) => {
    // Runs after the journeys above, which gave Bharathi its current year, its classes and a Physics Lab.
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'Sections' }).click();
    await expect(page.getByRole('heading', { name: 'Sections', level: 1 })).toBeVisible();
    await expect(page.getByLabel('Academic year')).toHaveValue(/.+/);
    await expect(page.getByText('No sections in this year yet')).toBeVisible();

    await page.getByRole('button', { name: 'Add sections' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByLabel('Class').selectOption({ label: 'Class 6' });
    await drawer.getByLabel('Section names').fill('A, B');
    await drawer.getByLabel('Seats').fill('40');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('2 sections added.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^Class 6 A — English 40 —/ })).toBeVisible();

    await page.getByRole('button', { name: 'Edit: Class 6 B' }).click();
    await drawer.getByLabel('Medium').selectOption({ label: 'Tamil' });
    await drawer.getByLabel('Room').selectOption({ label: 'Physics Lab' });
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('row', { name: /^Class 6 B — Tamil 40 Physics Lab/ })).toBeVisible();

    await page.getByRole('button', { name: 'Edit: Class 6 A' }).click();
    await drawer.getByLabel('Room').selectOption({ label: 'Physics Lab' });
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(drawer.getByText('Class 6 B already uses this room in the same shift.').first()).toBeVisible();
});

test('a principal adds subjects and gives Class 6 English with a choice of Tamil or Hindi', async ({ page }) => {
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'Classes and rooms' }).click();
    await page.getByRole('tab', { name: 'Subjects' }).click();
    const drawer = page.getByRole('dialog');
    for (const [name, kind] of [['English', 'Language'], ['Tamil', 'Language'], ['Hindi', 'Language']]) {
        await page.getByRole('button', { name: 'Add subject' }).click();
        await drawer.getByRole('textbox', { name: 'Name', exact: true }).fill(name);
        await drawer.getByLabel('Kind').selectOption({ label: kind });
        await drawer.getByRole('button', { name: 'Save' }).click();
        await expect(page.getByText(`${name} saved.`)).toBeVisible();
    }

    await page.getByRole('navigation').getByRole('link', { name: 'Subjects of each class' }).click();
    await expect(page.getByRole('heading', { name: 'Subjects of each class', level: 1 })).toBeVisible();
    const six = page.getByRole('region', { name: 'Class 6' });
    await expect(six.getByText('No subjects yet.')).toBeVisible();
    await six.getByRole('button', { name: 'Edit: Class 6' }).click();

    const rows = [['English', ''], ['Tamil', 'Second language'], ['Hindi', '']];
    for (const [index, [subject, group]] of rows.entries()) {
        if (index > 0) await drawer.getByRole('button', { name: 'Add a subject' }).click();
        const row = drawer.getByRole('group', { name: `Subject ${index + 1}` });
        await row.getByRole('combobox', { name: 'Subject', exact: true }).selectOption({ label: subject });
        await row.getByLabel('Choice group').fill(group);
    }
    // A group of one is no choice.
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(drawer.getByText('The group “Second language” has one subject.', { exact: false }).first()).toBeVisible();
    await drawer.getByRole('group', { name: 'Subject 3' }).getByLabel('Choice group').fill('Second language');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Subjects of Class 6 saved.')).toBeVisible();
    await expect(six.getByRole('listitem')).toHaveText(['English', 'Tamil Choice: Second language', 'Hindi Choice: Second language']);
});

test('a principal adds a Hindi batch, which needs its subject, and a club, and archives the club and brings it back', async ({ page }) => {
    // Runs after the journey above, which gave Bharathi its Hindi subject.
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'Batches' }).click();
    await expect(page.getByRole('heading', { name: 'Batches', level: 1 })).toBeVisible();
    await expect(page.getByText('No batches this year')).toBeVisible();

    const drawer = page.getByRole('dialog');
    await page.getByRole('button', { name: 'Add a batch' }).click();
    await drawer.getByRole('textbox', { name: 'Name', exact: true }).fill('Class 6 Hindi');
    await drawer.getByRole('combobox', { name: 'Kind', exact: true }).selectOption({ label: 'Language' });
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(drawer.getByText('A language or elective batch needs its subject.').first()).toBeVisible();
    await drawer.getByRole('combobox', { name: 'Subject', exact: true }).selectOption({ label: 'Hindi' });
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Class 6 Hindi added.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^Class 6 Hindi Language Hindi/ })).toBeVisible();

    await page.getByRole('button', { name: 'Add a batch' }).click();
    await drawer.getByRole('textbox', { name: 'Name', exact: true }).fill('Eco Club');
    await drawer.getByRole('combobox', { name: 'Kind', exact: true }).selectOption({ label: 'Club' });
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('row', { name: /^Eco Club Club —/ })).toBeVisible();

    await page.getByRole('button', { name: 'Archive: Eco Club' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Archive', exact: true }).click();
    await expect(page.getByText('Eco Club archived.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^Eco Club Archived/ })).toBeVisible();
    await page.getByRole('button', { name: 'Bring back: Eco Club' }).click();
    await expect(page.getByRole('button', { name: 'Archive: Eco Club' })).toBeVisible();
});

test('a principal makes the second Saturday off, adds the Pongal holidays and an event for Class 10, and the working days follow', async ({ page }) => {
    // Runs after the journeys above: Bharathi's 2026-27 runs from 1 June 2026 to 30 April 2027, off on Sundays.
    await signInWithPassword(page, 'bharathi-coimbatore', 'arun@bharathi.example');
    await page.getByRole('navigation').getByRole('link', { name: 'School calendar' }).click();
    await expect(page.getByRole('heading', { name: 'School calendar', level: 1 })).toBeVisible();
    await expect(page.getByText('287 working days in 2026-27')).toBeVisible();
    await expect(page.getByRole('checkbox', { name: 'Sunday' })).toBeChecked();

    await page.getByRole('checkbox', { name: '2nd' }).check();
    await page.getByRole('button', { name: 'Save weekly offs' }).click();
    await expect(page.getByText('Weekly offs saved.')).toBeVisible();
    await expect(page.getByText('276 working days in 2026-27')).toBeVisible();
    await expect(page.getByText('Term III: 98 working days')).toBeVisible();

    const drawer = page.getByRole('dialog');
    await page.getByRole('button', { name: 'Add to the calendar' }).click();
    await drawer.getByRole('combobox', { name: 'Kind', exact: true }).selectOption({ label: 'Holiday' });
    await drawer.getByRole('textbox', { name: 'Title', exact: true }).fill('Pongal holidays');
    await drawer.getByRole('textbox', { name: 'From', exact: true }).fill('14/01/2027');
    await drawer.getByRole('textbox', { name: 'From', exact: true }).press('Enter');
    await drawer.getByRole('textbox', { name: 'To', exact: true }).fill('16/01/2027');
    await drawer.getByRole('textbox', { name: 'To', exact: true }).press('Enter');
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Pongal holidays added.')).toBeVisible();
    await expect(page.getByRole('row', { name: /^14\/01\/2027 – 16\/01\/2027 Pongal holidays Holiday The whole school/ })).toBeVisible();
    await expect(page.getByText('273 working days in 2026-27')).toBeVisible();

    await page.getByRole('button', { name: 'Add to the calendar' }).click();
    await drawer.getByRole('combobox', { name: 'Kind', exact: true }).selectOption({ label: 'Event' });
    await drawer.getByRole('textbox', { name: 'Title', exact: true }).fill('Science exhibition');
    await drawer.getByRole('textbox', { name: 'From', exact: true }).fill('21/11/2026');
    await drawer.getByRole('textbox', { name: 'From', exact: true }).press('Enter');
    await drawer.getByRole('radio', { name: 'Some classes' }).check();
    await drawer.getByRole('checkbox', { name: 'Class 10' }).check();
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('row', { name: /^21\/11\/2026 Science exhibition Event Class 10/ })).toBeVisible();
    // An event does not change the working days.
    await expect(page.getByText('273 working days in 2026-27')).toBeVisible();

    await page.getByRole('button', { name: 'Call off: Pongal holidays' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Call off', exact: true }).click();
    await expect(page.getByText('Pongal holidays called off.')).toBeVisible();
    await expect(page.getByRole('row', { name: /Pongal holidays Called off/ })).toBeVisible();
    await expect(page.getByText('276 working days in 2026-27')).toBeVisible();
});
