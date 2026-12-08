import { expect, test } from '@playwright/test';
import { signInWithPassword } from './support/helpers.js';

test('a role change shows in the audit log with what it was before and after', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'priya@srividya.example');
    const menu = page.getByRole('complementary', { name: 'Main menu' });

    // Give Karthik a second role.
    await menu.getByRole('link', { name: 'Roles and access' }).click();
    await page.getByRole('tab', { name: 'People' }).click();
    await page.getByRole('searchbox', { name: 'Search by name' }).fill('karthik');
    const row = page.locator('table tbody tr');
    await expect(row).toHaveCount(1);
    await row.getByRole('button', { name: 'Change roles' }).click();
    await page.getByRole('dialog').getByRole('checkbox', { name: /^Receptionist/ }).check();
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Roles of Karthik Subramanian saved.')).toBeVisible();

    // Find it in the log.
    await menu.getByRole('link', { name: 'Audit log' }).click();
    await page.getByRole('combobox', { name: 'Action' }).selectOption({ label: 'Roles of a person changed' });
    const entry = page.locator('table tbody tr').filter({ hasText: 'Karthik Subramanian' }).first();
    await expect(entry).toContainText('Priya Raghavan');

    await entry.getByRole('button', { name: 'Details' }).click();
    const details = page.getByRole('dialog', { name: 'Roles of a person changed' });
    const roles = details.getByRole('row', { name: /Roles/ });
    await expect(roles).toContainText('Accountant');
    await expect(roles).toContainText('Accountant, Receptionist');
});

test('a class teacher has no audit log', async ({ page }) => {
    await signInWithPassword(page, 'sri-vidya-chennai', 'divya@srividya.example');
    await expect(page.getByRole('heading', { name: /Welcome, Divya/ })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Audit log' })).toHaveCount(0);
});
