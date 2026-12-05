import { execFileSync } from 'node:child_process';
import { rmSync } from 'node:fs';
import { E2E_ENV, LOG_FILE } from './env.js';

/** Every run starts from the demo data: fresh tables, seeded people, empty caches and log. */
export default function globalSetup() {
    const env = { ...process.env, ...E2E_ENV };
    const artisan = (...args) => execFileSync('php', ['artisan', ...args], { env, stdio: 'inherit' });

    artisan('migrate:fresh', '--seed', '--force');
    // Sign-in attempt counters and sessions from an earlier run.
    artisan('cache:clear');
    rmSync(LOG_FILE, { force: true });
}
