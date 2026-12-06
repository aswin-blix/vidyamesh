import client from './client';

/**
 * The school's structure lists (decision 85): classes, streams, shifts, houses and rooms.
 * `list` is one of those keys. Archived items come back too, marked `archived`.
 */
export async function fetchStructureList(list) {
    return (await client.get(`/structure/${list}`)).data;
}

export async function createStructureItem(list, item) {
    return (await client.post(`/structure/${list}`, item)).data.data;
}

export async function updateStructureItem(list, id, item) {
    return (await client.put(`/structure/${list}/${id}`, item)).data.data;
}

export async function archiveStructureItem(list, id) {
    return (await client.post(`/structure/${list}/${id}/archive`)).data.data;
}

export async function restoreStructureItem(list, id) {
    return (await client.post(`/structure/${list}/${id}/restore`)).data.data;
}

/** Adds the usual classes from the first to the last chosen, by preset code. */
export async function addClassPresets(from, to) {
    return (await client.post('/structure/classes/presets', { from, to })).data.data;
}
