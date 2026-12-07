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
