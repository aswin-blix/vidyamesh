import { defineConfig, devices } from '@playwright/test';
import { E2E_ENV, PORT } from './tests/e2e/support/env.js';

/**
 * Browser tests of the main journeys (decision 53). They run against `php artisan serve`
 * on port 8010 with the vidyamesh_e2e database, reset by the global setup.
 * Build the screen first: npm run build. Then: npm run e2e.
 */
export default defineConfig({
    testDir: 'tests/e2e',
    // One shared database, so one test at a time.
    workers: 1,
    fullyParallel: false,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    globalSetup: './tests/e2e/support/global-setup.js',
    use: {
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        locale: 'en-IN',
        timezoneId: 'Asia/Kolkata',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: `php artisan serve --port=${PORT} --no-reload`,
        url: `http://localhost:${PORT}/api/v1/health`,
        env: { ...process.env, ...E2E_ENV },
        reuseExistingServer: false,
        timeout: 60_000,
    },
});
