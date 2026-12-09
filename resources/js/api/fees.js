import client from './client';

/*
| Fees (decision 111). Every change answers the whole page again, so the screen shows what the
| server holds.
*/

/** Fee groups and heads, with the entities, bank accounts and accounts a head can name: `{ data: { groups, heads }, meta }`. */
export async function fetchFeeHeads() {
    return (await client.get('/fees/heads')).data;
}

/** The school's fee settings: the order in which payments settle dues (decision 118). Answers the fee heads page. */
export async function saveFeeSettings(settings) {
    return (await client.put('/fees/settings', settings)).data;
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

/** Asks for a concession for a student (decision 114): `{ type, head, mode, value, valid_from, valid_to, reason }`. The answer is the student's page and `concession`, approved at once or waiting. */
export async function giveConcession(enrollment, body) {
    return (await client.post(`/fees/students/${enrollment}/concessions`, body)).data;
}

/** Ends an approved concession after a day: `{ ended_on, reason }`. The answer is the student's page. */
export async function endConcession(id, body) {
    return (await client.post(`/fees/concessions/${id}/end`, body)).data;
}

/** A year's concessions and where each stands, with the kinds of concession: `{ data, meta: { year, years, types, usual } }`. */
export async function fetchConcessions(year = null) {
    return (await client.get('/fees/concessions', { params: year ? { year } : {} })).data;
}

/** Adds a kind of concession: `{ name, kind, default_mode, default_value }`. The answer is `{ data: { types, usual } }`. */
export async function createConcessionType(body) {
    return (await client.post('/fees/concession-types', body)).data;
}

/** Changes a kind of concession. */
export async function updateConcessionType(id, body) {
    return (await client.put(`/fees/concession-types/${id}`, body)).data;
}

/** Adds the usual kinds of concession named by `keys`. */
export async function addUsualConcessionTypes(keys) {
    return (await client.post('/fees/concession-types/usual', { keys })).data;
}

/** Archives a kind of concession, or brings it back (`restore`). */
export async function archiveConcessionType(id, restore = false) {
    return (await client.post(`/fees/concession-types/${id}/${restore ? 'restore' : 'archive'}`)).data;
}

/** A year's late fee rules, each with examples worked out by the server: `{ data, meta: { year, years, heads, fine_heads } }`. */
export async function fetchLateFeeRules(year = null) {
    return (await client.get('/fees/late-fee-rules', { params: year ? { year } : {} })).data;
}

/** Adds a late fee rule to a year: `{ academic_year, name, heads, mode, amount, slabs, grace_days, cap_amount, fine_head }`. */
export async function createLateFeeRule(body) {
    return (await client.post('/fees/late-fee-rules', body)).data;
}

/** Changes a late fee rule (its year stays). */
export async function updateLateFeeRule(id, body) {
    return (await client.put(`/fees/late-fee-rules/${id}`, body)).data;
}

/** Archives a late fee rule, or brings it back (`restore`). */
export async function archiveLateFeeRule(id, restore = false) {
    return (await client.post(`/fees/late-fee-rules/${id}/${restore ? 'restore' : 'archive'}`)).data;
}

/** Charges the late fees of a year's overdue installments as they stand today: the rules page, with `assessed: { raised, changed }`. */
export async function assessLateFees(year) {
    return (await client.post('/fees/late-fees/assess', { year })).data;
}

/** Adds a charge to a student by hand (decision 117): `{ head, label, amount, due_on, reason }`; answers the student's fees. */
export async function addCharge(enrollment, body) {
    return (await client.post(`/fees/students/${enrollment}/charges`, body)).data;
}

/** Cancels a charge added by hand while nothing is paid on it; answers the student's fees. */
export async function cancelCharge(due, reason) {
    return (await client.post(`/fees/dues/${due}/cancel`, { reason })).data;
}

/** Asks to waive or write off part of a due: `{ kind: 'waiver'|'write_off', amount, reason }`; answers the student's fees and `waiver: { id, status }`. */
export async function askWaiver(due, body) {
    return (await client.post(`/fees/dues/${due}/waivers`, body)).data;
}

/** The person's counter session, if open, and whether they may choose the dues (decision 120): `{ session, can_choose_dues }`. */
export async function fetchCounter() {
    return (await client.get('/fees/counter')).data;
}

/** Opens the person's counter session with the cash in the drawer. */
export async function openCounter(openingCash) {
    return (await client.post('/fees/counter/session', { opening_cash: openingCash })).data;
}

/** Students of the current year by name or admission number: `[{ id, name, admission_no, class }]`. */
export async function findCounterStudents(q) {
    return (await client.get('/fees/counter/find', { params: { q } })).data;
}

/** A student and the brothers and sisters paid for by the same guardian, with their dues for each entity. */
export async function fetchCounterFamily(student) {
    return (await client.get(`/fees/counter/families/${student}`)).data;
}

/** Takes a payment in the open session: `{ students, entity, amount, mode, bank_account, reference, payer, remarks, allocate, key, language }`; answers the receipt. */
export async function collectPayment(body) {
    return (await client.post('/fees/counter/payments', body)).data;
}

/** The receipts issued between two days that the person may see: `{ data, meta: { from, to, all } }`. */
export async function fetchReceipts(from, to) {
    return (await client.get('/fees/receipts', { params: { from, to } })).data;
}

/** The address of a receipt's PDF, to open in a new tab. */
export function receiptPdfUrl(receipt) {
    return `/api/v1/fees/receipts/${receipt}/pdf`;
}

/** Asks to cancel a receipt, with the reason; the Accountant approves (decision 121). Answers the receipt. */
export async function cancelReceipt(receipt, reason) {
    return (await client.post(`/fees/receipts/${receipt}/cancellation`, { reason })).data;
}

/** Sends a receipt to the family again: `{ sent_to }`. */
export async function sendReceipt(receipt) {
    return (await client.post(`/fees/receipts/${receipt}/send`)).data;
}

/** The cheque register (decision 122): `status` open (in hand or in the bank), cleared, bounced or returned; the last three between two days. `{ data, meta }`. */
export async function fetchCheques(params) {
    return (await client.get('/fees/cheques', { params })).data;
}

/** Deposits cheques in hand into one bank account on a day: `{ cheques, bank_account, date }`; answers `{ deposited }`. */
export async function depositCheques(body) {
    return (await client.post('/fees/cheques/deposit', body)).data;
}

/** Records a deposited cheque as cleared on a day. Answers the cheque. */
export async function clearCheque(cheque, date) {
    return (await client.post(`/fees/cheques/${cheque}/clear`, { date })).data;
}

/** Records a deposited cheque as bounced: `{ date, reason, charge }` (charge empty for the school's, "0" for none). Answers the cheque. */
export async function bounceCheque(cheque, body) {
    return (await client.post(`/fees/cheques/${cheque}/bounce`, body)).data;
}

/** Closes one's counter with the cash counted: `{ denominations: { n500: 12, … }, reason }`. Answers the closed session (decision 123). */
export async function closeCounter(body) {
    return (await client.post('/fees/counter/close', body)).data;
}

/** Day-end closing: `status` open or closed (between `from` and `to`). `{ data: sessions, meta }`, with cash in hand and deposits for those who see every session. */
export async function fetchClosing(params) {
    return (await client.get('/fees/closing', { params })).data;
}

/** Records counter cash taken to the bank: `{ bank_account, date, amount, slip_no, slip, remarks }`. Answers the deposit. */
export async function recordCashDeposit(body) {
    return (await client.post('/fees/cash-deposits', body)).data;
}

/** Each legal entity with its gateway account for online payments, if connected (decision 124). `{ data, meta: { providers } }`. */
export async function fetchGatewayAccounts() {
    return (await client.get('/fees/gateway-accounts')).data;
}

/** Connects a legal entity's merchant account: `{ entity, provider, key_id, key_secret, webhook_secret, settlement_bank_account, password }`. */
export async function connectGateway(body) {
    return (await client.post('/fees/gateway-accounts', body)).data;
}

/** Stops online payments through a gateway account. */
export async function endGateway(account) {
    return (await client.post(`/fees/gateway-accounts/${account}/end`)).data;
}
