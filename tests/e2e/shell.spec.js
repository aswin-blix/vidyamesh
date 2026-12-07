import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

test('moving to another school with the switcher signs in there without a password', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await expect(page.getByRole('heading', { name: 'Welcome, Priya Raghavan' })).toBeVisible();

    await page.getByRole('button', { name: 'Change school or role' }).click();
    await page.getByRole('button', { name: /Madurai/ }).click();

    await expect(page).toHaveURL(/sri-vidya-madurai\.vidyamesh\.localhost/);
    await expect(page.getByRole('heading', { name: 'Welcome, Priya Raghavan' })).toBeVisible();
    // A class teacher at Madurai: the roles page is not in her menu, and is refused if typed.
    await expect(page.getByRole('link', { name: 'Roles and access' })).toHaveCount(0);
    await page.goto(page.url().replace(/\/[^/]*$/, '/access'));
    await expect(page.getByRole('heading', { name: 'No access' })).toBeVisible();
});

test('a school admin finds a person and changes their roles', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Roles and access' }).click();
    await page.getByRole('tab', { name: 'People' }).click();

    // Karthik, not Divya: the class teacher journey needs Divya to be only a class teacher.
    await page.getByRole('searchbox', { name: 'Search by name' }).fill('karthik');
    const rows = page.locator('table tbody tr');
    await expect(rows).toHaveCount(1);
    await expect(rows.first()).toContainText('Karthik Subramanian');

    await rows.first().getByRole('button', { name: 'Change roles' }).click();
    const drawer = page.getByRole('dialog', { name: 'Roles of Karthik Subramanian' });
    await drawer.getByRole('checkbox', { name: /^Vice Principal/ }).check();
    await page.getByRole('button', { name: 'Save' }).click();

    await expect(page.getByText('Roles of Karthik Subramanian saved.')).toBeVisible();
    await expect(rows.first()).toContainText('Vice Principal');
});

test('the menu becomes a drawer on a phone, and Escape closes it', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 800 });
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');

    const open = page.getByRole('button', { name: 'Open the menu' });
    await open.click();
    // A link near the top: the drawer scrolls once the menu is longer than the screen.
    await expect(page.getByRole('complementary', { name: 'Main menu' }).getByRole('link', { name: 'Students', exact: true })).toBeInViewport();

    await page.keyboard.press('Escape');
    await expect(open).toHaveAttribute('aria-expanded', 'false');
    await expect(open).toBeFocused();
});

test('the screen can be switched to Tamil', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    await page.getByRole('button', { name: 'Your account and settings' }).click();
    await page.getByRole('button', { name: 'தமிழ்' }).click();

    await expect(page.getByRole('heading', { name: 'வணக்கம், Priya Raghavan' })).toBeVisible();
    await expect(page.locator('html')).toHaveAttribute('lang', 'ta');
});
