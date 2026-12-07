import client from './client';

/**
 * The school's students (decision 90). A list is of one academic year: without `year`, the
 * current one. Filters: `class`, `section`, `search` (name, name in the regional language, the
 * exact admission number, APAAR ID, PEN or state ID), `page`; and, for those who see the whole
 * profile (decision 97), `gender`, `category`, `house`, `only` (rte, cwsn, new) and `missing`
 * (aadhaar, apaar, pen, state_student_id, photo, blood_group).
 */
export async function fetchStudents(params = {}) {
    return (await client.get('/students', { params })).data;
}

/**
 * The list as filtered, as an Excel (`xlsx`) or CSV file (decision 97). Answers the whole response,
 * for its file name. A list of more than 1,000 students is refused.
 */
export async function exportStudents(params, format) {
    return client.get('/students/export', { params: { ...params, format }, responseType: 'blob', timeout: 60000 });
}

/**
 * Sets one field for several students of a year (decision 98): `field` is house, mother_tongue,
 * nationality, religion, is_rte, is_minority, is_bpl or `custom:<key>`. Answers `{ changed, chosen }`.
 */
export async function bulkUpdateStudents({ year, students, field, value }) {
    return (await client.post('/students/bulk-update', { year, students, field, value })).data.data;
}

/** The years with their sections (for filters and admission), and the states for the address. */
export async function fetchStudentChoices() {
    return (await client.get('/students/choices')).data.data;
}

export async function fetchStudent(id) {
    return (await client.get(`/students/${id}`)).data.data;
}

/** Admits a student into `section`; leave `admission_no` empty for the next number of the series. */
export async function admitStudent(student) {
    return (await client.post('/students', student)).data.data;
}

export async function updateStudent(id, student) {
    return (await client.put(`/students/${id}`, student)).data.data;
}

/** The full Aadhaar number, as on the card, where the school keeps it (decision 96). Each call is logged. */
export async function fetchFullAadhaar(id) {
    return (await client.get(`/students/${id}/aadhaar`)).data.data.aadhaar;
}

/*
| The year's class lists (decision 92): roll numbers, houses, subject choices, batch members, and
| one student's year with its history.
*/

/** The year's sections and batches with how much of each is done; without `year`, the current one. */
export async function fetchClassLists(year = null) {
    return (await client.get('/students/class-lists', { params: year ? { year } : {} })).data.data;
}

/** A section's students with roll number, house and choices, and the class's subjects and choice groups. */
export async function fetchSectionList(id) {
    return (await client.get(`/students/sections/${id}`)).data;
}

/** Numbers the section's roll by `rule`: name, girls_first, boys_first or admission_no. `meta.changed` says how many moved. */
export async function numberRoll(id, rule) {
    return (await client.post(`/students/sections/${id}/roll`, { rule })).data;
}

/** Gives a house to each student of the section who has none. `meta.changed` says how many. */
export async function fillHouses(id) {
    return (await client.post(`/students/sections/${id}/houses`)).data;
}

/** `choices`: by enrollment ID, a subject ID (or null) by group key. */
export async function saveSectionChoices(id, choices) {
    return (await client.put(`/students/sections/${id}/choices`, { choices })).data;
}

/** A batch's members, and the year's sections to add from. */
export async function fetchBatchMembers(id) {
    return (await client.get(`/students/batches/${id}`)).data;
}

/** Adds students by enrollment ID. `meta.added` says how many were not in it already. */
export async function addBatchMembers(id, students) {
    return (await client.post(`/students/batches/${id}/members`, { students })).data;
}

/** Adds every student of the year who takes the batch's subject. */
export async function addBatchTakers(id) {
    return (await client.post(`/students/batches/${id}/takers`)).data;
}

export async function removeBatchMember(id, enrollment) {
    return (await client.delete(`/students/batches/${id}/members/${enrollment}`)).data;
}

/** One student's year: roll number, house, subjects, batches and history, with what each can change to. */
export async function fetchEnrollment(id) {
    return (await client.get(`/students/enrollments/${id}`)).data;
}

/** Any of `roll_no`, `house`, `choices` (by group key) and `batches` (IDs); what is left out is kept. */
export async function updateEnrollment(id, changes) {
    return (await client.put(`/students/enrollments/${id}`, changes)).data;
}

/** Moves the student to `section` from `effective_on`, for `reason`. */
export async function moveEnrollment(id, move) {
    return (await client.post(`/students/enrollments/${id}/move`, move)).data;
}

/*
| A student's medical details and documents (decision 95).
*/

/** Medical details: every call is written to the audit log, so ask only when the person wants to see them. */
export async function fetchMedical(studentId) {
    return (await client.get(`/students/${studentId}/medical`)).data.data;
}

export async function saveMedical(studentId, details) {
    return (await client.put(`/students/${studentId}/medical`, details)).data.data;
}

/** The documents, kept ones first; each file with a short-lived address once scanned clean. */
export async function fetchDocuments(studentId) {
    return (await client.get(`/students/${studentId}/documents`)).data.data;
}

/** `kind`, `title` (for other), `number`, and `file`: the ID of a file uploaded into `students.document`. */
export async function addDocument(studentId, document) {
    return (await client.post(`/students/${studentId}/documents`, document)).data.data;
}

export async function verifyDocument(documentId) {
    return (await client.post(`/students/documents/${documentId}/verify`)).data.data;
}

export async function removeDocument(documentId, reason) {
    return (await client.post(`/students/documents/${documentId}/remove`, { reason })).data.data;
}

/*
| Leaving and coming back (decision 106).
*/

/** `status`: withdrawn or struck_off. Answers the student's page. */
export async function studentLeaves(id, { status, effectiveOn, reason }) {
    return (await client.post(`/students/${id}/leave`, { status, effective_on: effectiveOn, reason })).data.data;
}

/** Back into a section of a year not closed. Answers the student's page. */
export async function readmitStudent(id, { section, effectiveOn, reason }) {
    return (await client.post(`/students/${id}/readmit`, { section, effective_on: effectiveOn, reason })).data.data;
}

/*
| Transfer certificates (decision 107).
*/

/** The TC register: `status` register (issued and cancelled, the default), pending, refused or all; `search`, `page`. */
export async function fetchTcRegister(params = {}) {
    return (await client.get('/students/transfer-certificates', { params })).data;
}

/** A student's TCs, newest first, with `meta.may_ask` and, for one who has left, `meta.last_attended_on`. */
export async function fetchStudentTcs(studentId) {
    return (await client.get(`/students/${studentId}/transfer-certificates`)).data;
}

/** Asks for a TC; the Principal approves it. Answers as fetchStudentTcs. */
export async function askForTc(studentId, form) {
    const blank = (v) => (v === '' ? null : v);
    return (await client.post(`/students/${studentId}/transfer-certificates`, {
        language: form.language,
        last_attended_on: blank(form.lastAttendedOn),
        applied_on: form.appliedOn,
        reason: form.reason,
        going_to: blank(form.goingTo),
        conduct: form.conduct,
        promotion: form.promotion,
        working_days: blank(form.workingDays),
        days_present: blank(form.daysPresent),
        remarks: blank(form.remarks),
    })).data;
}

/** Asks the Principal to cancel an issued TC, for a reason. */
export async function askToCancelTc(id, reason) {
    return (await client.post(`/students/transfer-certificates/${id}/cancel`, { reason })).data.data;
}

/** Where an issued TC's PDF opens (the session cookie carries the sign-in). */
export function tcPdfUrl(documentId) {
    return `/api/v1/documents/${documentId}/pdf`;
}

/*
| The registers on paper (decision 109).
*/

/**
 * The Admission and Withdrawal Register of the students admitted from `from` to `to`, in
 * `language` (en, ta or hi), as a PDF. Answers the whole response, for its file name.
 */
export async function printAdmissionRegister({ from, to, language }) {
    return client.get('/students/registers/admissions', { params: { from, to, language }, responseType: 'blob', timeout: 120000 });
}

/** The TC register of the TCs issued from `from` to `to`, as a PDF. */
export async function printTcRegister({ from, to, language }) {
    return client.get('/students/registers/transfer-certificates', { params: { from, to, language }, responseType: 'blob', timeout: 120000 });
}

/*
| Promotion into the next year and the rollover (decision 108).
*/

/**
 * The year-end overview: `year` (the current one, or `yearId`), `next_year` with what is set up in
 * it, each section's counts (waiting, promoted, detained, completed, left), and the open `years`.
 */
export async function fetchPromotionOverview(yearId = null) {
    return (await client.get('/students/promotion', { params: yearId ? { year: yearId } : {} })).data.data;
}

/** A section's students with what each goes to unless chosen otherwise, the sections to choose from, and its batches. */
export async function fetchPromotionSection(sectionId) {
    return (await client.get(`/students/promotion/sections/${sectionId}`)).data.data;
}

/** Decides for some of the section's students: [{ enrollment, decision: promote|detain|complete, section }]. Answers `{ data, meta: { done } }`. */
export async function promoteSection(sectionId, decisions) {
    return (await client.post(`/students/promotion/sections/${sectionId}`, { decisions })).data;
}

/** Takes a promotion batch back, for a reason, while the next year's enrollments are unused. Answers the section's page. */
export async function undoPromotion(batchId, reason) {
    return (await client.post(`/students/promotion/batches/${batchId}/undo`, { reason })).data.data;
}
