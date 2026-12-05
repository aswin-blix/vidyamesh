import client from './client';

/**
 * @typedef {Object} Role
 * @property {string} id
 * @property {string} name
 * @property {string|null} description
 * @property {'platform'|'organization'|'school'} level
 * @property {boolean} default copied from a default role; can be edited, not deleted
 * @property {boolean} requires_two_factor
 * @property {string[]} permissions
 * @property {number} members
 * @property {boolean} can_edit
 * @property {boolean} can_delete
 */

/**
 * @typedef {Object} PermissionGroup
 * @property {string} module
 * @property {string} label
 * @property {{name: string, label: string, sensitive: boolean, can_grant: boolean}[]} permissions
 */

/**
 * @typedef {Object} Member
 * @property {string} id membership ID
 * @property {string} name
 * @property {string} type
 * @property {{id: string, name: string}[]} roles
 */

/** @returns {Promise<PermissionGroup[]>} */
export async function fetchPermissions() {
    return (await client.get('/access/permissions')).data.data;
}

/** @returns {Promise<Role[]>} */
export async function fetchRoles() {
    return (await client.get('/access/roles')).data.data;
}

/** @returns {Promise<Role>} */
export async function createRole(role) {
    return (await client.post('/access/roles', role)).data.data;
}

/** @returns {Promise<Role>} */
export async function updateRole(id, role) {
    return (await client.put(`/access/roles/${id}`, role)).data.data;
}

export async function deleteRole(id) {
    await client.delete(`/access/roles/${id}`);
}

/**
 * @param {{page?: number, perPage?: number, search?: string|null, sort?: 'name'|'-name', type?: string|null}} query
 * @returns {Promise<{data: Member[], meta: {current_page: number, last_page: number, per_page: number, total: number}}>}
 */
export async function fetchMembers({ page = 1, perPage = 50, search = null, sort = 'name', type = null } = {}) {
    const params = { page, per_page: perPage, sort };
    if (search) params.search = search;
    if (type) params.type = type;

    return (await client.get('/access/members', { params })).data;
}

/** @returns {Promise<Member>} */
export async function setMemberRoles(membershipId, roleIds) {
    return (await client.put(`/access/members/${membershipId}/roles`, { roles: roleIds })).data.data;
}

/** When Vidyamesh support signed in as someone here, newest first (decision 76). */
export async function fetchSupportSessions(params = {}) {
    return (await client.get('/access/support-sessions', { params })).data;
}
