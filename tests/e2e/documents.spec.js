import { expect, test } from '@playwright/test';
import { schoolUrl } from './support/env.js';

test('a made-up document code at a school\'s address says the school issued no such document', async ({ page }) => {
    await page.goto(schoolUrl('sri-vidya-chennai', '/verify/0000000000000000'));

    await expect(page.getByRole('heading', { name: 'Check a document' })).toBeVisible();
    await expect(page.getByRole('alert')).toContainText('This school has not issued a document with this code.');

    await page.getByLabel('Language').selectOption('hi');
    await expect(page.getByRole('heading', { name: 'दस्तावेज़ जाँचें' })).toBeVisible();
});
