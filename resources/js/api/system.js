import client from './client';

/**
 * @typedef {Object} HealthReport
 * @property {'ok'|'degraded'} status
 * @property {Object<string, 'ok'|'failed'>} checks
 * @property {string} time ISO 8601 time on the server
 */

/**
 * Fetch the server health report. A degraded server answers with HTTP 503
 * and the same body, so both cases resolve with a report.
 *
 * @returns {Promise<HealthReport>}
 */
export async function fetchHealth() {
    const response = await client.get('/health', {
        validateStatus: (status) => status === 200 || status === 503,
    });

    return response.data;
}
