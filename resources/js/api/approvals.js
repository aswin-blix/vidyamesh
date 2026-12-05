import client from './client';

/**
 * @typedef {Object} ApprovalRequest
 * @property {string} id
 * @property {{key: string, label: string}} workflow
 * @property {string} title
 * @property {string|null} amount decimal string, for example "4650.00"
 * @property {'pending'|'approved'|'rejected'|'cancelled'|'expired'} status
 * @property {{id: string, name: string}} requested_by
 * @property {string} requested_at ISO time in UTC
 * @property {string|null} decided_at
 * @property {{step: number, steps: number, role: string|null, person: string|null, escalated_to: string|null}|null} waiting_on
 * @property {boolean} can_act
 * @property {boolean} can_cancel
 * @property {Object} [payload] only on one request
 * @property {{decision: string, step: number|null, by: string|null, on_behalf_of: string|null, comment: string|null, at: string}[]} [actions]
 */

/**
 * @param {{box?: 'waiting'|'mine'|'decided', page?: number, perPage?: number}} query
 * @returns {Promise<{data: ApprovalRequest[], meta: {total: number}}>}
 */
export async function fetchApprovals({ box = 'waiting', page = 1, perPage = 25 } = {}) {
    return (await client.get('/approvals', { params: { box, page, per_page: perPage } })).data;
}

/** @returns {Promise<ApprovalRequest>} */
export async function fetchApproval(id) {
    return (await client.get(`/approvals/${id}`)).data.data;
}

/**
 * Approve, reject or withdraw. An out-of-date request answers 409 with the closed request.
 * @param {'approve'|'reject'|'cancel'} decision
 * @returns {Promise<ApprovalRequest>}
 */
export async function decideApproval(id, decision, comment = null) {
    return (await client.post(`/approvals/${id}/${decision}`, { comment })).data.data;
}

/** @returns {Promise<{id: string, given: boolean, delegator: string, delegate: string, starts_on: string, ends_on: string, reason: string|null}[]>} */
export async function fetchDelegations() {
    return (await client.get('/approvals/delegations')).data.data;
}

/** @returns {Promise<{id: string, name: string}[]>} staff who could stand in */
export async function fetchDelegateCandidates() {
    return (await client.get('/approvals/delegations/candidates')).data.data;
}

/** @param {{delegate: string, startsOn: string, endsOn: string, reason?: string}} delegation */
export async function createDelegation({ delegate, startsOn, endsOn, reason }) {
    return (await client.post('/approvals/delegations', { delegate, starts_on: startsOn, ends_on: endsOn, reason: reason || null })).data.data;
}

export async function deleteDelegation(id) {
    await client.delete(`/approvals/delegations/${id}`);
}
