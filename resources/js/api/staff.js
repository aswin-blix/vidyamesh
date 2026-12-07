import client from './client';

/*
| The school's staff (decision 100), and its departments and designations.
*/

/**
 * Working staff by name. Filters: `search` (name, employee number, part of the mobile number),
 * `department`, `designation`, `type` (teaching, non_teaching), `status` (active, relieved, all;
 * the directory sees only working staff), `page`.
 */
export async function fetchStaff(params = {}) {
    return (await client.get('/staff', { params })).data;
}

/** Departments, designations, working staff (for "reports to") and states. */
export async function fetchStaffChoices() {
    return (await client.get('/staff/choices')).data.data;
}

export async function fetchStaffMember(id) {
    return (await client.get(`/staff/${id}`)).data.data;
}

/** Leave `employee_code` empty for the next number of the series. */
export async function addStaff(staff) {
    return (await client.post('/staff', staff)).data.data;
}

export async function updateStaff(id, staff) {
    return (await client.put(`/staff/${id}`, staff)).data.data;
}

/** The last working day and why. The record stays and no longer changes. */
export async function relieveStaff(id, relievedOn, reason) {
    return (await client.post(`/staff/${id}/relieve`, { relieved_on: relievedOn, reason })).data.data;
}

/** `list`: departments or designations. Answers the items with how many staff have each, and `meta.usual`. */
export async function fetchStaffList(list) {
    return (await client.get(`/staff-lists/${list}`)).data;
}

export async function addStaffListItem(list, name) {
    return (await client.post(`/staff-lists/${list}`, { name })).data.data;
}

export async function renameStaffListItem(list, id, name) {
    return (await client.put(`/staff-lists/${list}/${id}`, { name })).data.data;
}

export async function archiveStaffListItem(list, id, archive = true) {
    return (await client.post(`/staff-lists/${list}/${id}/${archive ? 'archive' : 'restore'}`)).data.data;
}

/** Adds the ticked usual items by name. */
export async function addUsualStaffList(list, keys) {
    return (await client.post(`/staff-lists/${list}/usual`, { keys })).data;
}
