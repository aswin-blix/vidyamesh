import client from './client';

/** The organization's legal entities with their bank accounts, numbers masked (decision 79). */
export async function fetchLegalEntities() {
    return (await client.get('/legal-entities')).data;
}

export async function createLegalEntity(entity) {
    return (await client.post('/legal-entities', entity)).data.data;
}

export async function updateLegalEntity(id, entity) {
    return (await client.put(`/legal-entities/${id}`, entity)).data.data;
}

/** The person's password travels with the account: bank details ask for it again. */
export async function createBankAccount(entityId, account) {
    return (await client.post(`/legal-entities/${entityId}/bank-accounts`, account)).data.data;
}

export async function updateBankAccount(id, account) {
    return (await client.put(`/bank-accounts/${id}`, account)).data.data;
}
