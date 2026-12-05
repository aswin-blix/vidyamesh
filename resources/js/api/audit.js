import client from './client';

/**
 * @typedef {Object} AuditEntry
 * @property {string} id
 * @property {string} event for example role.updated
 * @property {string} occurred_at ISO time in UTC
 * @property {{id: string, name: string}|null} user
 * @property {{id: string, name: string}|null} impersonator
 * @property {{id: string, name: string}|null} school set in the organization's log
 * @property {string|null} subject_type
 * @property {string|null} subject_label
 * @property {Object|null} old_values
 * @property {Object|null} new_values
 * @property {string|null} reason
 * @property {string|null} ip
 * @property {string|null} request_id
 */

/**
 * @param {{page?: number, perPage?: number, user?: string, event?: string, subjectType?: string, subject?: string, from?: string, to?: string}} query
 * @returns {Promise<{data: AuditEntry[], meta: {total: number, current_page: number, per_page: number}}>}
 */
export async function fetchAuditLog({ page = 1, perPage = 50, user, event, subjectType, subject, from, to } = {}) {
    const params = { page, per_page: perPage };
    if (user) params.user = user;
    if (event) params.event = event;
    if (subjectType) {
        params.subject_type = subjectType;
        params.subject = subject;
    }
    if (from) params.from = from;
    if (to) params.to = to;

    return (await client.get('/audit-logs', { params })).data;
}

/** @returns {Promise<{data: {id: string, name: string}[], subject_types: string[]}>} */
export async function fetchAuditPeople() {
    return (await client.get('/audit-logs/people')).data;
}
