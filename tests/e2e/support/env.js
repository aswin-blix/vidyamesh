/**
 * The settings the end-to-end server runs with: its own database, Redis databases,
 * key prefixes and log file, so a run never touches development data (decision 53).
 */
import { fileURLToPath } from 'node:url';

export const PORT = 8010;
export const BASE_DOMAIN = 'vidyamesh.localhost';
// Absolute: `php artisan serve` runs from public/, where a relative path would be served to the web.
export const LOG_FILE = fileURLToPath(new URL('../../../storage/logs/e2e.log', import.meta.url));

export const E2E_ENV = {
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    DB_DATABASE: 'vidyamesh_e2e',
    REDIS_DB: '4',
    REDIS_CACHE_DB: '5',
    REDIS_PREFIX: 'vidyamesh-e2e-database-',
    CACHE_PREFIX: 'vidyamesh-e2e-cache-',
    LOG_CHANNEL: 'single',
    LOG_SINGLE_PATH: LOG_FILE,
    FILES_S3_BUCKET: 'vidyamesh-e2e',
    FILES_UPLOAD_ORIGINS: 'http://*.vidyamesh.localhost:8010',
    MAIL_MAILER: 'log',
    // Jobs run inside the request, so an uploaded file is scanned before the next step looks at it.
    QUEUE_CONNECTION: 'sync',
    // Every journey signs in from 127.0.0.1; the real limit is 30 a minute per address.
    IDENTITY_SIGN_IN_PER_MINUTE: '300',
};

export const schoolUrl = (slug, path = '/') => `http://${slug}.${BASE_DOMAIN}:${PORT}${path}`;

export const PASSWORD = 'Vidyamesh-Demo-2027';
