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

/*
 * Plans, subscriptions and feature overrides (decision 73).
 *
 * @typedef {Object} Plan
 * @property {string} id
 * @property {string} code
 * @property {string} name
 * @property {string|null} description
 * @property {'per_student_year'|'per_year'} billing_unit
 * @property {string} price decimal string, rupees
 * @property {number} trial_days
 * @property {boolean} is_sample
 * @property {boolean} is_active
 * @property {Object<string, boolean|number|null>} features a flag's true/false, a limit's number (null: no limit)
 * @property {number} organizations organizations on it now
 * @property {boolean} ever_used once used, a plan can only be retired
 *
 * @typedef {Object} PlanFeatureDefinition
 * @property {string} key
 * @property {string} module
 * @property {'flag'|'limit'} kind
 *
 * @typedef {Object} Subscription
 * @property {string} id
 * @property {{id: string, code: string, name: string, is_sample: boolean}} plan
 * @property {'trial'|'active'|'grace'|'expired'|'cancelled'} status
 * @property {string} billing_unit
 * @property {string} price
 * @property {string} starts_on
 * @property {string|null} ends_on paid until
 * @property {string|null} trial_ends_on
 * @property {string|null} grace_ends_on
 * @property {string|null} ended_on
 *
 * @typedef {Object} FeatureRow
 * @property {string} key
 * @property {'flag'|'limit'} kind
 * @property {boolean|number|null} plan the plan's value
 * @property {boolean|number|null} effective the value in force
 * @property {number|null} used for a limit, in its own unit
 * @property {{value: boolean|number|null, reason: string}|null} [override] for the whole organization
 * @property {Array<{school: {id: string, name: string}, value: boolean, reason: string}>} [school_overrides]
 * @property {Array<{id?: string, name: string, effective: boolean}>} [schools] schools where a flag differs
 *
 * @typedef {Object} OrganizationPlan
 * @property {boolean} managed false when no plan has ever applied
 * @property {Subscription|null} subscription the one in force
 * @property {Subscription[]} history newest first
 * @property {FeatureRow[]} features
 * @property {number} grace_days
 */

/** @returns {Promise<{data: Plan[], meta: {features: PlanFeatureDefinition[]}}>} */
export async function fetchPlans() {
    return (await client.get('/platform/plans')).data;
}

/** @returns {Promise<Plan>} */
export async function createPlan(plan) {
    return (await client.post('/platform/plans', plan)).data.data;
}

/** @returns {Promise<Plan>} */
export async function updatePlan(id, plan) {
    return (await client.put(`/platform/plans/${id}`, plan)).data.data;
}

export async function deletePlan(id) {
    await client.delete(`/platform/plans/${id}`);
}

/** @returns {Promise<OrganizationPlan>} */
export async function fetchSubscription(organizationId) {
    return (await client.get(`/platform/organizations/${organizationId}/subscription`)).data.data;
}

/** A trial (`mode: 'trial'`) or a paid period (`mode: 'paid'`, `ends_on`). @returns {Promise<OrganizationPlan>} */
export async function startSubscription(organizationId, subscription) {
    return (await client.post(`/platform/organizations/${organizationId}/subscription`, subscription)).data.data;
}

/** Another plan or price, or a longer trial (`trial_ends_on`). @returns {Promise<OrganizationPlan>} */
export async function changeSubscription(organizationId, change) {
    return (await client.put(`/platform/organizations/${organizationId}/subscription`, change)).data.data;
}

/** @returns {Promise<OrganizationPlan>} */
export async function renewSubscription(organizationId, endsOn, reason) {
    return (await client.post(`/platform/organizations/${organizationId}/subscription/renew`, { ends_on: endsOn, reason })).data.data;
}

/** @returns {Promise<OrganizationPlan>} */
export async function cancelSubscription(organizationId, reason) {
    return (await client.post(`/platform/organizations/${organizationId}/subscription/cancel`, { reason })).data.data;
}

/** `school` null for the whole organization. @returns {Promise<OrganizationPlan>} */
export async function setFeatureOverride(organizationId, { feature, school, value, reason }) {
    return (await client.put(`/platform/organizations/${organizationId}/overrides`, { feature, school, value, reason })).data.data;
}

/** @returns {Promise<OrganizationPlan>} */
export async function removeFeatureOverride(organizationId, { feature, school, reason }) {
    return (await client.delete(`/platform/organizations/${organizationId}/overrides`, { data: { feature, school, reason } })).data.data;
}

/* Sign-ups from schools (decision 74). */

/** @returns {Promise<{data: Array, meta: {total: number, waiting: number}}>} */
export async function fetchSignUps(params = {}) {
    return (await client.get('/platform/signups', { params })).data;
}

export async function fetchConsoleSignUp(id) {
    return (await client.get(`/platform/signups/${id}`)).data.data;
}

/** @returns {Promise<string>} a short-lived address to open the document */
export async function consoleSignUpDocumentUrl(id, documentId) {
    return (await client.get(`/platform/signups/${id}/documents/${documentId}`)).data.data.url;
}

export async function approveSignUp(id, { plan, organizationSlug, schoolSlug }) {
    return (await client.post(`/platform/signups/${id}/approve`, { plan, organization_slug: organizationSlug, school_slug: schoolSlug })).data.data;
}

export async function requestSignUpChanges(id, reason) {
    return (await client.post(`/platform/signups/${id}/request-changes`, { reason })).data.data;
}

export async function rejectSignUp(id, reason) {
    return (await client.post(`/platform/signups/${id}/reject`, { reason })).data.data;
}

/* Each school's go-live checklist (decision 75). */

/** `stage` 'setup' (not live yet, the default) or 'all'. @returns {Promise<{data: Array, meta: {total: number}}>} */
export async function fetchImplementation(params = {}) {
    return (await client.get('/platform/implementation', { params })).data;
}

export async function fetchSchoolImplementation(schoolId) {
    return (await client.get(`/platform/schools/${schoolId}/implementation`)).data.data;
}

/** `owner` is a staff member's ID or null. */
export async function updateImplementationItem(schoolId, key, { status, owner, dueOn, doneOn, notes }) {
    return (await client.put(`/platform/schools/${schoolId}/implementation/${key}`, { status, owner, due_on: dueOn, done_on: doneOn, notes })).data.data;
}

/* Support sessions: signing in as a school user (decision 76). */

/** The people who can be signed in as at a school. */
export async function fetchSchoolPeople(schoolId) {
    return (await client.get(`/platform/schools/${schoolId}/people`)).data.data;
}

/** @returns {Promise<{url: string}>} the single-use link that opens the session on the school's address */
export async function startImpersonation({ school, membership, reason, minutes }) {
    return (await client.post('/platform/impersonations', { school, membership, reason, minutes })).data.data;
}

export async function fetchImpersonations() {
    return (await client.get('/platform/impersonations')).data.data;
}

export async function endImpersonation(id) {
    return (await client.delete(`/platform/impersonations/${id}`)).data.data;
}

/** The console's home page figures; only the sections the person may see (decision 77). */
export async function fetchPlatformDashboard() {
    return (await client.get('/platform/dashboard')).data.data;
}
