import { expect, test } from '@playwright/test';
import { schoolUrl } from './support/env.js';
import { lastOtp, signInWithPassword, signOut } from './support/helpers.js';

test('a school admin signs in with a password and sees the menu their role opens', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');

    await expect(page.getByRole('heading', { name: 'Welcome, Priya Raghavan' })).toBeVisible();
    const menu = page.getByRole('complementary', { name: 'Main menu' });
    await expect(menu.getByRole('link', { name: 'Roles and access' })).toBeVisible();
    await expect(page).toHaveTitle('Home · Vidyamesh');
});

test('a wrong password is refused with a message', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example', 'not-the-password');

    await expect(page.getByRole('alert')).toBeVisible();
    await expect(page).toHaveURL(/\/sign-in/);
});

test('a parent signs in with a one-time code sent to their mobile', async ({ page }) => {
    await page.goto(schoolUrl('sri-vidya-chennai', '/sign-in'));
    await page.getByRole('tab', { name: 'One-time code' }).click();
    await page.getByLabel('Mobile number').fill('9123456780');
    await page.getByRole('button', { name: 'Send code' }).click();

    const code = await lastOtp('XXXXX780');
    await page.getByLabel('Six-digit code').fill(code);
    await page.getByRole('button', { name: 'Sign in' }).click();

    await expect(page.getByRole('heading', { name: /Welcome, Ramesh/ })).toBeVisible();
    // A parent holds no permission to manage roles.
    await expect(page.getByRole('link', { name: 'Roles and access' })).toHaveCount(0);
});

test('a page opened while signed out returns there after signing in', async ({ page }) => {
    await page.goto(schoolUrl('sri-vidya-chennai', '/account'));
    await expect(page).toHaveURL(/\/sign-in\?next=(%2F|\/)account$/);

    await page.getByLabel('Mobile number or email').fill('divya@srividya.example');
    await page.getByLabel('Password', { exact: true }).fill('Vidyamesh-Demo-2027');
    await page.getByRole('button', { name: 'Sign in' }).click();

    await expect(page.getByRole('heading', { name: 'Your account' })).toBeVisible();
});

test('signing out from the profile menu ends the session', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'karthik@srividya.example');
    await signOut(page);

    await expect(page).toHaveURL(/\/sign-in/);
    await page.goto(schoolUrl('sri-vidya-chennai', '/'));
    await expect(page).toHaveURL(/\/sign-in/);
});
