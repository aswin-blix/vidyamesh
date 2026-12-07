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

/*
| Qualifications, documents, PAN and bank account (decision 101).
*/

/** `{ qualifications, documents, training_hours }`: kept ones first, then removed ones. */
export async function fetchStaffRecords(id) {
    return (await client.get(`/staff/${id}/records`)).data.data;
}

/** `kind`: degree, teaching_eligibility or training (with `hours`); `file` an uploaded file's ID, optional. */
export async function addQualification(id, qualification) {
    return (await client.post(`/staff/${id}/qualifications`, qualification)).data.data;
}

/** `file` is required; `expires_on` where the document runs out. */
export async function addStaffDocument(id, document) {
    return (await client.post(`/staff/${id}/documents`, document)).data.data;
}

/** `kind`: qualifications or documents. Answers the member's records. */
export async function verifyStaffRecord(kind, recordId) {
    return (await client.post(`/staff/${kind}/${recordId}/verify`)).data.data;
}

export async function removeStaffRecord(kind, recordId, reason) {
    return (await client.post(`/staff/${kind}/${recordId}/remove`, { reason })).data.data;
}

/** PAN and the account number whole. Each call is logged. */
export async function fetchStaffFinancial(id) {
    return (await client.get(`/staff/${id}/financial`)).data.data;
}

/** With the person's `password`. Leave `bank_account_no` out to keep the saved one. Answers them masked. */
export async function saveStaffFinancial(id, financial) {
    return (await client.put(`/staff/${id}/financial`, financial)).data.data;
}

/*
| Class teachers and subjects (decision 102).
*/

/** A year's sections with their class teacher and subject teachers, its batches, and the teachers to choose from. */
export async function fetchTeaching(year = null) {
    return (await client.get('/teaching', { params: year ? { year } : {} })).data.data;
}

/** `classTeacher` (undefined keeps it, null for nobody) and `subjects`: subject ID => teacher ID or null. Answers the year again. */
export async function saveSectionTeaching(sectionId, { classTeacher, subjects }) {
    const body = { subjects };
    if (classTeacher !== undefined) body.class_teacher = classTeacher;
    return (await client.put(`/teaching/sections/${sectionId}`, body)).data.data;
}

export async function saveBatchTeacher(batchId, teacher) {
    return (await client.put(`/teaching/batches/${batchId}`, { teacher })).data.data;
}

/** Copies `from`'s teachers into `to` where nobody is given. Answers `{ data, meta: { given } }`. */
export async function copyTeaching(from, to) {
    return (await client.post('/teaching/copy', { from, to })).data;
}

/** Each working teacher's load in the year; `staff` for one of them. */
export async function fetchWorkload(year = null, staff = null) {
    return (await client.get('/teaching/workload', { params: { ...(year ? { year } : {}), ...(staff ? { staff } : {}) } })).data.data;
}

/*
| Staff sign-ins and the person's own record (decision 103).
*/

/** `{ status: none|active|ended, login, has_password, roles, choices, can_manage, contact }`. */
export async function fetchStaffSignIn(id) {
    return (await client.get(`/staff/${id}/sign-in`)).data.data;
}

/** Gives a sign-in with these roles (public IDs) and sends the invitation. */
export async function giveStaffSignIn(id, roles) {
    return (await client.post(`/staff/${id}/sign-in`, { roles })).data.data;
}

export async function resendStaffInvitation(id) {
    return (await client.post(`/staff/${id}/sign-in/invite`)).data.data;
}

export async function endStaffSignIn(id, reason) {
    return (await client.post(`/staff/${id}/sign-in/end`, { reason })).data.data;
}

/** The signed-in person's own staff record with this year's teaching; 404 if they have none. */
export async function fetchMyStaffRecord() {
    return (await client.get('/staff/mine')).data.data;
}
