import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';
import { PASSWORD } from './support/env.js';

/*
| Online payments, part A (decision 124): Karthik, the Accountant, finds the trust connected to the
| test gateway (the demo's), tries keys the gateway refuses, then changes them with his password.
| The trust stays connected for later journeys; nothing here takes money.
*/
test('the accountant changes the trust\'s payment gateway keys, which are checked first and never shown again', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Online payments' }).click();
    await expect(page.getByRole('heading', { name: 'Online payments', level: 1 })).toBeVisible();
    const trust = page.getByRole('region', { name: 'Sri Vidya Educational Trust' });
    await expect(trust).toContainText('Connected');
    await expect(trust).toContainText('Test mode: no real money');

    await trust.getByRole('button', { name: 'Change the gateway keys of Sri Vidya Educational Trust' }).click();
    const dialog = page.getByRole('dialog', { name: 'Payment gateway for Sri Vidya Educational Trust' });
    await dialog.getByRole('combobox', { name: 'Gateway' }).selectOption({ label: 'Test gateway' });
    await dialog.getByRole('textbox', { name: 'Key ID' }).fill('wrong_key_1234');
    await dialog.getByLabel('Key secret').fill('not-a-real-secret');
    await dialog.getByLabel('Webhook secret').fill('webhook-secret-1');
    const bank = dialog.getByRole('combobox', { name: 'Settles into' });
    const sbi = await bank.getByRole('option', { name: /^State Bank of India/ }).textContent();
    await bank.selectOption({ label: sbi });
    await dialog.getByLabel('Your password').fill(PASSWORD);
    await dialog.getByRole('button', { name: 'Check and save' }).click();
    await expect(dialog).toContainText('The gateway did not accept this key ID and secret.');

    await dialog.getByRole('textbox', { name: 'Key ID' }).fill('fake_trust_key_9876');
    await dialog.getByRole('button', { name: 'Check and save' }).click();
    await expect(page.getByText('The payment gateway for Sri Vidya Educational Trust is connected.')).toBeVisible();
    await expect(trust).toContainText('9876');
    await expect(trust).not.toContainText('fake_trust_key');
    await expect(trust).not.toContainText('not-a-real-secret');
});
