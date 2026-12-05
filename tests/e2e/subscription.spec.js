import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

test('the group admin sees the trust\'s plan, what it includes and how much is used', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-trust', 'lakshmi@srividya.example');

    await page.getByRole('navigation').getByRole('link', { name: 'Subscription' }).click();
    await expect(page.getByRole('heading', { name: 'Subscription' })).toBeVisible();
    await expect(page.getByText('Standard (sample)')).toBeVisible();
    await expect(page.getByText('31/03/2028')).toBeVisible();

    // Two of the three schools the plan allows; WhatsApp included, voice calls not.
    await expect(page.getByRole('row', { name: /Schools/ })).toContainText('3');
    await expect(page.getByRole('row', { name: /Schools/ })).toContainText('2');
    await expect(page.getByRole('row', { name: /WhatsApp messages/ })).toContainText('Included');
    await expect(page.getByRole('row', { name: /Voice calls/ })).toContainText('Not included');
});

test('a school admin does not see the subscription', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');

    await expect(page.getByRole('heading', { name: /Welcome/ })).toBeVisible();
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Subscription' })).toHaveCount(0);
});
