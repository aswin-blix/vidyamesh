import client from './client';

/*
| Fees (decision 111). Every change answers the whole page again, so the screen shows what the
| server holds.
*/

/** Fee groups and heads, with the entities, bank accounts and accounts a head can name: `{ data: { groups, heads }, meta }`. */
export async function fetchFeeHeads() {
    return (await client.get('/fees/heads')).data;
}

/** Adds a fee head. */
export async function createFeeHead(head) {
    return (await client.post('/fees/heads', head)).data;
}

/** Changes a fee head. */
export async function updateFeeHead(id, head) {
    return (await client.put(`/fees/heads/${id}`, head)).data;
}

/** Archives a fee head, or brings it back (`restore`). */
export async function archiveFeeHead(id, restore = false) {
    return (await client.post(`/fees/heads/${id}/${restore ? 'restore' : 'archive'}`)).data;
}

/** Adds the ticked usual heads for an entity and bank account; the answer's `result` names those added and skipped. */
export async function addUsualFeeHeads(legalEntity, bankAccount, keys) {
    return (await client.post('/fees/heads/usual', { legal_entity: legalEntity, bank_account: bankAccount, keys })).data;
}

/** Adds a fee group: `{ name, sort_order }`. */
export async function createFeeGroup(group) {
    return (await client.post('/fees/groups', group)).data;
}

/** Renames or reorders a fee group. */
export async function updateFeeGroup(id, group) {
    return (await client.put(`/fees/groups/${id}`, group)).data;
}

/** Archives a fee group, or brings it back (`restore`). */
export async function archiveFeeGroup(id, restore = false) {
    return (await client.post(`/fees/groups/${id}/${restore ? 'restore' : 'archive'}`)).data;
}

/** A year's fee structures (the current year when none is given), with the classes, streams and mediums to choose from. */
export async function fetchFeeStructures(year = null) {
    return (await client.get('/fees/structures', { params: year ? { year } : {} })).data;
}

/** One structure with its fee heads' installments: `{ data, meta: { years, schedules, fee_heads, classes, streams, mediums } }`. */
export async function fetchFeeStructure(id) {
    return (await client.get(`/fees/structures/${id}`)).data;
}

/** Adds a draft structure: `{ academic_year, name, applies_to }`. */
export async function createFeeStructure(structure) {
    return (await client.post('/fees/structures', structure)).data;
}

/** Changes a draft's name and the students it applies to. */
export async function updateFeeStructure(id, structure) {
    return (await client.put(`/fees/structures/${id}`, structure)).data;
}

/** Adds a fee head to a draft: `{ head, amount, schedule, due_day }`, split into installments by the server. */
export async function addStructureHead(id, body) {
    return (await client.post(`/fees/structures/${id}/heads`, body)).data;
}

/** Takes a fee head and its installments out of a draft. */
export async function removeStructureHead(id, head) {
    return (await client.delete(`/fees/structures/${id}/heads/${head}`)).data;
}

/** Changes one installment of a draft: `{ label, period_start, period_end, due_on, amount }`. */
export async function updateStructureItem(id, item, body) {
    return (await client.put(`/fees/structures/${id}/items/${item}`, body)).data;
}

/** Takes one installment out of a draft. */
export async function removeStructureItem(id, item) {
    return (await client.delete(`/fees/structures/${id}/items/${item}`)).data;
}

/** Asks the Principal to approve a draft. */
export async function askStructureApproval(id) {
    return (await client.post(`/fees/structures/${id}/approval`)).data;
}

/** Copies a structure into a year as a new draft; the answer's `skipped` names archived heads left out. */
export async function copyFeeStructure(id, academicYear, name) {
    return (await client.post(`/fees/structures/${id}/copy`, { academic_year: academicYear, name })).data;
}

/** A draft revision of an approved structure, which replaces it once approved. */
export async function reviseFeeStructure(id, name) {
    return (await client.post(`/fees/structures/${id}/revise`, { name })).data;
}

/** Archives a structure, or brings it back (`restore`). */
export async function archiveFeeStructure(id, restore = false) {
    return (await client.post(`/fees/structures/${id}/${restore ? 'restore' : 'archive'}`)).data;
}

/** A section's students with the fee structures that apply to them and their total for the year (decision 113): `{ data, meta: { year, years, section, sections } }`. */
export async function fetchStudentFees(year = null, section = null) {
    const params = {};
    if (year) params.year = year;
    if (section) params.section = section;
    return (await client.get('/fees/students', { params })).data;
}

/** One student's fees for a year: plans, installments with what is charged, and the optional heads (decision 113). */
export async function fetchStudentFee(enrollment) {
    return (await client.get(`/fees/students/${enrollment}`)).data;
}

/** Takes an optional fee head for a student, or changes its days: `{ head, starts_on, ends_on }`. */
export async function saveFeeOption(enrollment, option) {
    return (await client.put(`/fees/students/${enrollment}/options`, option)).data;
}
