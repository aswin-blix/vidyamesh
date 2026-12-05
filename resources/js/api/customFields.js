import client from './client';

/**
 * @typedef {Object} CustomField
 * @property {string} id
 * @property {string} entity
 * @property {string} key
 * @property {string} label
 * @property {string|null} label_local the label in the school's regional language
 * @property {'text'|'long_text'|'number'|'date'|'choice'|'multi_choice'|'yes_no'|'file'} type
 * @property {{value: string, label: string, label_local: string|null}[]|null} options
 * @property {boolean} is_required
 * @property {boolean} show_in_list
 * @property {boolean} is_sensitive
 * @property {number} sort_order
 * @property {boolean} archived
 * @property {boolean} [in_use] whether records hold values (fixes key and type); for people who manage fields
 */

/** @returns {Promise<{key: string, label: string, fields: number, limit: number}[]>} */
export async function fetchCustomFieldEntities() {
    return (await client.get('/custom-fields')).data.data;
}

/**
 * The fields of an entity, in form order.
 * @param {string} entity
 * @param {{archived?: boolean}} [options] include removed fields (people who manage fields)
 * @returns {Promise<CustomField[]>}
 */
export async function fetchCustomFields(entity, { archived = false } = {}) {
    return (await client.get(`/custom-fields/${entity}`, { params: archived ? { archived: 1 } : {} })).data.data;
}

/** @returns {Promise<CustomField>} */
export async function createCustomField(entity, field) {
    return (await client.post(`/custom-fields/${entity}`, field)).data.data;
}

/** @returns {Promise<CustomField>} */
export async function updateCustomField(entity, id, field) {
    return (await client.put(`/custom-fields/${entity}/${id}`, field)).data.data;
}

/** @returns {Promise<CustomField>} */
export async function archiveCustomField(entity, id) {
    return (await client.post(`/custom-fields/${entity}/${id}/archive`)).data.data;
}

/** @returns {Promise<CustomField>} */
export async function restoreCustomField(entity, id) {
    return (await client.post(`/custom-fields/${entity}/${id}/restore`)).data.data;
}

/** @param {string[]} ids every active field of the entity, in the new order */
export async function reorderCustomFields(entity, ids) {
    await client.put(`/custom-fields/${entity}/order`, { fields: ids });
}
