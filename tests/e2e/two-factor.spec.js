import { expect, test } from '@playwright/test';
import { schoolUrl } from './support/env.js';
import { lastMailLink, lastSignUpCode, signInWithPassword, signOut, totp } from './support/helpers.js';

// The console journey needs the two-step sign-in the first journey turns on.
test.describe.configure({ mode: 'serial' });
let secret = null;
let spareRecoveryCode = null;
let supportRecoveryCode = null;

test('the super admin turns on two-step sign-in, then signs in with a recovery code', async ({ page }) => {
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');

    // The console asks for two-step sign-in before anything else.
    await expect(page.getByText('Two-step sign-in is required for your role here.').first()).toBeVisible();
    await page.goto(schoolUrl('admin', '/account'));

    await page.getByRole('button', { name: 'Turn on' }).click();
    await page.getByLabel('Enter your password to continue').fill('Vidyamesh-Demo-2027');
    await page.getByRole('button', { name: 'Continue' }).click();

    await expect(page.getByRole('img', { name: 'QR code for your authenticator app' })).toBeVisible();
    const uri = await page.getByRole('link', { name: 'Or open it in the authenticator app on this device' }).getAttribute('href');
    secret = new URL(uri).searchParams.get('secret');
    await page.getByLabel('Authenticator code').fill(totp(secret));
    await page.getByRole('button', { name: 'Turn on' }).click();

    const codes = page.locator('ul.font-monospace li');
    await expect(codes.first()).toBeVisible();
    const recoveryCode = (await codes.first().textContent()).trim();
    // Another for the sign-up journey below: an authenticator code cannot be used twice in a row.
    spareRecoveryCode = (await codes.nth(1).textContent()).trim();
    supportRecoveryCode = (await codes.nth(2).textContent()).trim();
    await page.getByRole('button', { name: 'I have saved them' }).click();
    await expect(page.getByText('On', { exact: true })).toBeVisible();

    // Sign out, and back in: now a second step is asked for.
    await signOut(page);
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');

    await page.getByRole('button', { name: 'Use a recovery code instead' }).click();
    await page.getByLabel('Recovery code').fill(recoveryCode);
    await page.getByRole('button', { name: 'Continue' }).click();

    await expect(page.getByRole('heading', { name: 'Welcome, Meena Iyer' })).toBeVisible();
});

test('the super admin adds an organization on a trial, with a custom domain, records its payment, changes a plan, and suspends it', async ({ page }) => {
    test.skip(secret === null, 'needs the two-step sign-in from the journey above');
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');
    // A code from the next 30-second step: the one used to turn it on cannot be used again.
    await page.getByLabel('Authenticator code').fill(totp(secret, Date.now() + 30_000));
    await page.getByRole('button', { name: 'Continue' }).click();

    await page.getByRole('navigation').getByRole('link', { name: 'Organizations' }).click();
    await expect(page.getByRole('link', { name: 'Sri Vidya Educational Trust' })).toBeVisible();

    await page.getByRole('button', { name: 'Add an organization' }).click();
    const drawer = page.getByRole('dialog');
    await drawer.getByLabel('Name of the trust, society or company').fill('Kaveri Educational Society');
    await drawer.getByLabel('Type').selectOption('society');
    await drawer.getByLabel('GSTIN').fill('33aabck1234m1z5');
    await drawer.getByRole('textbox', { name: 'School name', exact: true }).fill('Kaveri Vidyalaya, Tiruchirappalli');
    await drawer.getByLabel('UDISE code').fill('33240100512');
    // Standard includes custom domains; Basic, the first in the list, does not.
    await drawer.getByLabel('Trial of plan').selectOption({ label: 'Standard (sample) · 30-day trial' });
    await page.getByRole('button', { name: 'Create' }).click();

    await expect(page.getByRole('heading', { name: 'Kaveri Educational Society' })).toBeVisible();
    await expect(page.getByText('33AABCK1234M1Z5')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Kaveri Vidyalaya, Tiruchirappalli/ })).toBeVisible();
    await expect(page.getByText('kaveri-vidyalaya-tiruchirappalli.vidyamesh.localhost')).toBeVisible();

    // A custom domain waits for its DNS record; this one never gets it.
    await page.getByRole('button', { name: 'Add a domain: Kaveri Vidyalaya, Tiruchirappalli' }).click();
    await page.getByRole('dialog').getByLabel('Domain').fill('erp.kaveri-vidyalaya.example');
    await page.getByRole('dialog').getByRole('button', { name: 'Add a domain' }).click();
    await expect(page.getByText('_vidyamesh.erp.kaveri-vidyalaya.example')).toBeVisible();
    await page.getByRole('button', { name: 'Check now' }).click();
    await expect(page.getByText('The DNS record for erp.kaveri-vidyalaya.example is not there yet.', { exact: false })).toBeVisible();

    await page.getByRole('button', { name: 'Remove' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Remove' }).click();
    await expect(page.getByText('erp.kaveri-vidyalaya.example is removed.')).toBeVisible();
    await expect(page.locator('code', { hasText: 'erp.kaveri-vidyalaya.example' })).toHaveCount(0);

    // The trial is on Standard; record the payment for the year.
    const subscription = page.getByRole('region', { name: 'Subscription' });
    await expect(subscription.getByText('Standard (sample)')).toBeVisible();
    await expect(subscription.getByText('Trial', { exact: true })).toBeVisible();
    await subscription.getByRole('button', { name: 'Record payment' }).click();
    let modal = page.getByRole('dialog');
    await modal.getByLabel('Paid until').fill('31/03/2028');
    await modal.getByLabel('Paid until').press('Tab');
    await modal.getByLabel('Reason (kept in the log)').fill('Invoice VM/2027/112 paid by NEFT');
    await modal.getByRole('button', { name: 'Paid until a new date' }).click();
    await expect(page.getByText('The subscription is updated.')).toBeVisible();
    await expect(subscription.getByText('31/03/2028')).toBeVisible();
    await expect(subscription.getByText('Active', { exact: true })).toBeVisible();

    // WhatsApp switched off for this organization, with the reason shown.
    await subscription.getByRole('button', { name: 'Set differently: WhatsApp messages' }).click();
    modal = page.getByRole('dialog');
    await modal.getByLabel('Value').selectOption({ label: 'Not included' });
    await modal.getByLabel('Reason (kept in the log)').fill('No WhatsApp business number yet');
    await modal.getByRole('button', { name: 'Set differently from the plan' }).click();
    await expect(subscription.getByText('No WhatsApp business number yet')).toBeVisible();

    // A plan's price is data the console edits.
    const kaveri = page.url();
    await page.getByRole('navigation').getByRole('link', { name: 'Plans' }).click();
    await page.getByRole('button', { name: 'Change: Premium (sample)' }).click();
    await page.getByRole('dialog').getByRole('textbox', { name: 'Price' }).fill('700');
    await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Saved.')).toBeVisible();
    await expect(page.getByRole('row', { name: /Premium \(sample\)/ }).getByText('₹700.00')).toBeVisible();
    await page.goto(kaveri);

    // Suspending asks for a reason.
    await page.getByRole('button', { name: 'Change status' }).click();
    modal = page.getByRole('dialog');
    await modal.getByLabel('Status').selectOption('suspended');
    await expect(modal.getByText('Its schools become read-only')).toBeVisible();
    await modal.getByLabel('Reason (kept in the log)').fill('Subscription unpaid for three months');
    await modal.getByRole('button', { name: 'Change status' }).click();
    await expect(page.getByText('The status is changed.')).toBeVisible();
    await expect(page.getByRole('main').getByText('Suspended').first()).toBeVisible();
});

test('a school signs up on the public form, and the super admin approves it', async ({ page }) => {
    test.skip(spareRecoveryCode === null, 'needs the two-step sign-in from the first journey');

    // The applicant, on the app address.
    await page.goto(schoolUrl('app', '/sign-up'));
    await page.getByLabel('Name of the trust, society or company').fill('Thamirabarani Educational Trust');
    await page.getByLabel('Type').selectOption('trust');
    await page.getByLabel('School name').fill('Thamirabarani Public School, Tirunelveli');
    await page.getByLabel('Board').selectOption('state');
    await page.getByLabel('Affiliation or recognition number').fill('TN-MS-2011-0457');
    await page.getByRole('textbox', { name: /^Address/ }).fill('22, High Ground Road, Palayamkottai');
    await page.getByLabel('City or town').fill('Tirunelveli');
    await page.getByRole('textbox', { name: /^State/ }).fill('Tamil Nadu');
    await page.getByLabel('PIN code').fill('627002');
    await page.getByLabel('Your school\'s address').fill('thamirabarani-tvl');
    await page.getByLabel('Your name').fill('Muthulakshmi Pandian');
    await page.getByLabel('Your role').fill('Secretary');
    await page.getByLabel('Mobile number').fill('94433 12345');
    await page.getByRole('textbox', { name: /^Email/ }).fill('muthulakshmi@thamirabarani.example');
    await page.getByLabel(/Basic \(sample\)/).check();
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByRole('heading', { name: 'Check your email' })).toBeVisible();

    // The private link from the email proves the address.
    await page.goto(await lastMailLink(/http:\/\/app\.vidyamesh\.localhost:8010\/sign-up\/[0-9A-Z]{26}#[A-Za-z0-9]{40}/));
    await expect(page.getByRole('heading', { name: 'Almost there' })).toBeVisible();

    await page.getByRole('button', { name: 'Send code' }).click();
    await page.getByLabel('Code', { exact: true }).fill(await lastSignUpCode('XXXXX345'));
    await page.getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByText('+919443312345 is confirmed.')).toBeVisible();

    const pdf = (name) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n') });
    for (const [heading, file] of [
        ['Registration of the trust, society or company', 'trust-deed.pdf'],
        ['Recognition or affiliation letter', 'recognition-order.pdf'],
        ['Letter authorising you', 'authorisation.pdf'],
    ]) {
        const box = page.locator('.border.rounded').filter({ has: page.getByRole('heading', { name: heading }) });
        await box.locator('input[type=file]').setInputFiles(pdf(file));
        await expect(box.getByRole('button', { name: file })).toBeVisible();
    }

    await page.getByRole('button', { name: 'Send for review' }).click();
    await expect(page.getByRole('heading', { name: 'Sent for review' })).toBeVisible();

    // Vidyamesh staff, in the console.
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');
    await page.getByRole('button', { name: 'Use a recovery code instead' }).click();
    await page.getByLabel('Recovery code').fill(spareRecoveryCode);
    await page.getByRole('button', { name: 'Continue' }).click();

    await page.getByRole('navigation').getByRole('link', { name: 'Sign-ups' }).click();
    await expect(page.getByText('Waiting for a decision: 1')).toBeVisible();
    await page.getByRole('link', { name: 'Thamirabarani Educational Trust' }).click();
    await expect(page.getByText('muthulakshmi@thamirabarani.example')).toBeVisible();

    await page.getByRole('button', { name: 'Approve' }).click();
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByLabel('Trial of plan')).toHaveValue(/.+/);
    await expect(drawer.getByLabel('School\'s address')).toHaveValue('thamirabarani-tvl');
    await drawer.getByLabel('Organization\'s address').fill('thamirabarani-trust');
    await drawer.getByRole('button', { name: 'Approve' }).click();
    await expect(page.getByText(/Approved by Meena Iyer/)).toBeVisible();

    // The go-live checklist started with approval; the sign-up covered its first three items (decision 75).
    await page.getByRole('navigation').getByRole('link', { name: 'Implementation' }).click();
    await page.getByRole('link', { name: 'Thamirabarani Public School, Tirunelveli' }).click();
    await expect(page.getByRole('heading', { name: 'Thamirabarani Public School, Tirunelveli' })).toBeVisible();
    await expect(page.getByText('3 of 52')).toBeVisible();

    await page.getByRole('button', { name: 'Update: B3' }).click();
    const item = page.getByRole('dialog');
    await item.getByLabel('Status').selectOption('waiting');
    await item.getByLabel('Responsible at Vidyamesh').selectOption({ label: 'Meena Iyer' });
    await item.getByLabel('Due on').fill('31/12/2099');
    await item.getByLabel('Due on').press('Tab');
    await item.getByLabel('Notes').fill('Sender ID submitted to the operator.');
    await item.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Saved.')).toBeVisible();
    const row = page.getByRole('row').filter({ hasText: 'DLT entity registration and sender ID' });
    await expect(row).toContainText('Waiting on others');
    await expect(row).toContainText('Meena Iyer');
    await expect(row).toContainText('31/12/2099');
    await expect(row).toContainText('Sender ID submitted to the operator.');
    await signOut(page);

    // The new administrator chooses a password from the welcome email and signs in to the new school.
    await page.goto(await lastMailLink(/http:\/\/thamirabarani-tvl\.vidyamesh\.localhost:8010\/reset-password\?welcome=1&token=[A-Za-z0-9]+/));
    await expect(page.getByRole('heading', { name: 'Choose your password' })).toBeVisible();
    await page.getByLabel('New password').fill('Porunai-River-2027');
    await page.getByLabel('Type it again').fill('Porunai-River-2027');
    await page.getByRole('button', { name: 'Save password' }).click();
    await expect(page.getByText('Your password is set.')).toBeVisible();

    await signInWithPassword(page, 'thamirabarani-tvl', 'muthulakshmi@thamirabarani.example', 'Porunai-River-2027');
    await expect(page.getByRole('heading', { name: 'Welcome, Muthulakshmi Pandian' })).toBeVisible();
});

test('the console opens on the platform figures; support staff sign in as a school administrator for a reason and a time, and the school sees it', async ({ page }) => {
    test.skip(supportRecoveryCode === null, 'needs the two-step sign-in from the first journey');
    await signInWithPassword(page, 'admin', 'meena@vidyamesh.example');
    await page.getByRole('button', { name: 'Use a recovery code instead' }).click();
    await page.getByLabel('Recovery code').fill(supportRecoveryCode);
    await page.getByRole('button', { name: 'Continue' }).click();

    // The console opens on the platform's figures (decision 77); each card leads to its page.
    await expect(page.getByRole('link', { name: /Organizations in use/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /Sign-ups waiting/ })).toContainText('0');
    await expect(page.getByRole('heading', { name: 'Messages this month' })).toBeVisible();
    await page.screenshot({ path: 'test-results/console-dashboard.png', fullPage: true });
    await page.getByRole('link', { name: /Schools being set up/ }).click();
    await expect(page.getByRole('link', { name: 'Thamirabarani Public School, Tirunelveli' })).toBeVisible();

    await page.getByRole('navigation').getByRole('link', { name: 'Organizations' }).click();
    await page.getByRole('link', { name: 'Sri Vidya Educational Trust' }).click();
    await page.getByRole('button', { name: 'Sign in as: Sri Vidya Matriculation Higher Secondary School', exact: true }).click();

    const drawer = page.getByRole('dialog');
    const person = drawer.getByLabel('Person');
    await person.selectOption(await person.locator('option', { hasText: 'Priya Raghavan' }).getAttribute('value'));
    await drawer.getByLabel(/^Reason/).fill('Ticket 4127: the fee report shows no classes for the principal.');
    await drawer.getByLabel('Length').selectOption('15');

    // The school's address opens in a new tab, signed in as Priya.
    const [tab] = await Promise.all([page.context().waitForEvent('page'), drawer.getByRole('button', { name: 'Start and open' }).click()]);
    const banner = tab.getByRole('status').filter({ hasText: 'Support session' });
    await expect(banner).toContainText('you are signed in as Priya Raghavan for Meena Iyer.');
    await expect(banner).toContainText('Ticket 4127');
    await expect(banner).toContainText(/Ends in 1[45] min\./);

    // Her password, two-step sign-in and devices stay hers.
    await tab.goto(schoolUrl('sri-vidya-chennai', '/account'));
    await expect(tab.getByText('This is a support session.')).toBeVisible();
    await expect(tab.getByRole('button', { name: 'Turn on' })).toHaveCount(0);

    // The school's own list shows who, why and until when.
    await tab.getByRole('navigation').getByRole('link', { name: 'Support sessions' }).click();
    const running = tab.getByRole('row').filter({ hasText: 'Ticket 4127' });
    await expect(running).toContainText('Meena Iyer');
    await expect(running).toContainText('Running');

    // Ending it goes back to the console's list.
    await tab.getByRole('button', { name: 'End session' }).click();
    await expect(tab).toHaveURL(schoolUrl('admin', '/console/support-sessions'));
    const ended = tab.getByRole('row').filter({ hasText: 'Ticket 4127' });
    await expect(ended).toContainText('Priya Raghavan');
    await expect(ended).toContainText('Ended by staff');
});
