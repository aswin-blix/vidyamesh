import client from './client';

/*
| The books of each legal entity (decision 110). Every call answers the whole list again, so the
| screen shows what the server holds.
*/

/** Each active legal entity: its basis, whether its books are set up, and its years with their months. */
export async function fetchBooks() {
    return (await client.get('/accounting/books')).data.data;
}

/** Sets up an entity's books from the chart of accounts template. */
export async function setUpBooks(entityId) {
    return (await client.post(`/accounting/books/${entityId}`)).data.data;
}

/** Adds the financial year after the entity's last one. */
export async function addFiscalYear(entityId) {
    return (await client.post(`/accounting/books/${entityId}/years`)).data.data;
}

/** Asks to lock a month of the books, with why; the Principal approves. */
export async function askPeriodLock(periodId, reason) {
    return (await client.post(`/accounting/periods/${periodId}/lock`, { reason })).data.data;
}

/** An entity's chart of accounts in code order: `{ data, meta: { entity } }`. */
export async function fetchChart(entityId) {
    return (await client.get(`/accounting/books/${entityId}/accounts`)).data;
}

/** Adds an account (or a group, with `is_group`) under a group: `{ code, name, parent, is_group }`. */
export async function createAccount(entityId, account) {
    return (await client.post(`/accounting/books/${entityId}/accounts`, account)).data;
}

/** Changes an account: `{ code, name, parent, is_active }`. */
export async function updateAccount(accountId, account) {
    return (await client.put(`/accounting/accounts/${accountId}`, account)).data;
}

/** Puts the entity's bank accounts that have no account yet into the chart. */
export async function addBankAccountsToChart(entityId) {
    return (await client.post(`/accounting/books/${entityId}/bank-accounts`)).data;
}
