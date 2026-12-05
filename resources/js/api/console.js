import client from './client';

/**
 * The Super Admin console, on the admin address (decision 72).
 *
 * @typedef {Object} OrganizationSummary
 * @property {string} id
 * @property {string} name
 * @property {string} slug
 * @property {'trust'|'society'|'company'|'individual'} type
 * @property {'pending'|'active'|'grace'|'suspended'|'leaving'|'deleted'} status
 * @property {number} schools
 * @property {string} created_at
 *
 * @typedef {Object} ConsoleDomain
 * @property {string} host
 * @property {'subdomain'|'custom'} kind
 * @property {boolean} primary
 * @property {string|null} verified_at
 * @property {string|null} cname_target while unverified: what a CNAME must point at
 * @property {string|null} txt_name while unverified: the TXT record's name
 * @property {string|null} txt_value while unverified: the TXT record's value
 *
 * @typedef {Object} ConsoleSchool
 * @property {string} id
 * @property {string} name
 * @property {string|null} name_local
 * @property {string} slug
 * @property {string|null} affiliation_no
 * @property {string|null} udise_code
 * @property {'setup'|'active'|'closed'} status
 * @property {ConsoleDomain[]} [domains]
 *
 * @typedef {OrganizationSummary & {billing_name: string|null, billing_gstin: string|null, billing_address: string|null,
 *   approved_at: string|null, hosts: string[], school_list: ConsoleSchool[], domain_target: string}} Organization
 */

/** @returns {Promise<{data: OrganizationSummary[], meta: {total: number}}>} */
export async function fetchOrganizations(params) {
    return (await client.get('/platform/organizations', { params })).data;
}

/** @returns {Promise<Organization>} */
export async function fetchOrganization(id) {
    return (await client.get(`/platform/organizations/${id}`)).data.data;
}

/** An organization with its first school. @returns {Promise<Organization>} */
export async function createOrganization(organization) {
    return (await client.post('/platform/organizations', organization)).data.data;
}

/** @returns {Promise<Organization>} */
export async function updateOrganization(id, organization) {
    return (await client.put(`/platform/organizations/${id}`, organization)).data.data;
}

/** @returns {Promise<Organization>} */
export async function changeOrganizationStatus(id, status, reason) {
    return (await client.post(`/platform/organizations/${id}/status`, { status, reason })).data.data;
}

/** @returns {Promise<ConsoleSchool>} */
export async function addSchool(organizationId, school) {
    return (await client.post(`/platform/organizations/${organizationId}/schools`, school)).data.data;
}

/** @returns {Promise<ConsoleSchool>} */
export async function updateSchool(id, school) {
    return (await client.put(`/platform/schools/${id}`, school)).data.data;
}

/** @returns {Promise<ConsoleDomain>} */
export async function addDomain(schoolId, host) {
    return (await client.post(`/platform/schools/${schoolId}/domains`, { host })).data.data;
}

/** Check the domain's DNS now. @returns {Promise<{data: ConsoleDomain, meta: {verified: boolean}}>} */
export async function verifyDomain(host) {
    return (await client.post(`/platform/domains/${encodeURIComponent(host)}/verify`)).data;
}

/** @returns {Promise<ConsoleDomain>} */
export async function makeDomainPrimary(host) {
    return (await client.post(`/platform/domains/${encodeURIComponent(host)}/primary`)).data.data;
}

export async function removeDomain(host) {
    await client.delete(`/platform/domains/${encodeURIComponent(host)}`);
}
