import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

test('a school admin changes the Tamil wording of a message, and it is kept as a new version', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Messages' }).click();
    await expect(page.getByRole('heading', { name: 'Messages', exact: true })).toBeVisible();

    await page.getByRole('tab', { name: 'Wording' }).click();
    await page.getByRole('button', { name: 'Change wording: A request is waiting for approval' }).click();
    const drawer = page.getByRole('dialog', { name: 'A request is waiting for approval' });
    await drawer.getByLabel('Language').selectOption('ta');
    await expect(drawer.getByText('Standard wording')).toBeVisible();

    await drawer.getByLabel('Text').fill('{{ requester }} கோரிக்கை: {{ amount }}');
    await page.getByRole('button', { name: 'Save wording' }).click();
    await expect(drawer.getByText(/does not provide/)).toBeVisible();

    await drawer.getByLabel('Text').fill('{{ requester }} உங்கள் ஒப்புதலைக் கேட்கிறார்: {{ title }}');
    await page.getByRole('button', { name: 'Save wording' }).click();
    await expect(page.getByText('The wording is saved.')).toBeVisible();
    await expect(drawer.getByText("This school's wording, version 1")).toBeVisible();
});

test('a person chooses how messages reach them, and the bell is in the top bar', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');

    await page.getByRole('button', { name: 'Notifications' }).click();
    await expect(page.getByText('Nothing new. Messages for you appear here.')).toBeVisible();
    await page.keyboard.press('Escape');

    await page.getByRole('button', { name: 'Your account and settings' }).click();
    await page.getByRole('link', { name: 'Your account' }).click();
    const section = page.getByRole('region', { name: 'Messages to you' });
    await expect(section.getByRole('checkbox', { name: 'Fees, attendance and safety by SMS' })).toBeDisabled();
    await section.getByRole('checkbox', { name: 'Events and news by WhatsApp' }).uncheck();
    await section.getByLabel('From').fill('22:00');
    await section.getByRole('button', { name: 'Save choices' }).click();
    await expect(page.getByText('Your choices are saved.')).toBeVisible();

    await page.reload();
    await expect(page.getByRole('region', { name: 'Messages to you' }).getByRole('checkbox', { name: 'Events and news by WhatsApp' })).not.toBeChecked();
    await expect(page.getByRole('region', { name: 'Messages to you' }).getByLabel('From')).toHaveValue('22:00');
});
