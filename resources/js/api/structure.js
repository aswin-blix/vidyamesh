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

/**
 * The sections of a year (decision 85), with the school's years and the mediums in `meta`.
 * Without a year: the current year, else the newest.
 */
export async function fetchSections(year = null) {
    return (await client.get('/sections', { params: year ? { year } : {} })).data;
}

/** `names` is a list, such as ['A', 'B', 'C']; the other fields apply to each. */
export async function addSections(year, sections) {
    return (await client.post(`/academic-years/${year}/sections`, sections)).data.data;
}

export async function updateSection(id, section) {
    return (await client.put(`/sections/${id}`, section)).data.data;
}

export async function archiveSection(id) {
    return (await client.post(`/sections/${id}/archive`)).data.data;
}

export async function restoreSection(id) {
    return (await client.post(`/sections/${id}/restore`)).data.data;
}

/** Copies another year's sections into this one; answers how many were added and skipped. */
export async function copySections(year, from) {
    return (await client.post(`/academic-years/${year}/sections/copy`, { from })).data.data;
}

/** The subjects of each class in a year (decision 85), with the school's years in `meta`. */
export async function fetchClassSubjects(year = null) {
    return (await client.get('/class-subjects', { params: year ? { year } : {} })).data;
}

/**
 * Sets a class's (or a stream's) whole list of subjects, in order:
 * { school_class_id, stream_id, subjects: [{ subject_id, elective_group, periods_per_week }] }.
 */
export async function saveClassSubjects(year, list) {
    return (await client.put(`/academic-years/${year}/class-subjects`, list)).data.data;
}

export async function copyClassSubjects(year, from) {
    return (await client.post(`/academic-years/${year}/class-subjects/copy`, { from })).data.data;
}

/** The batches of a year (decision 85), with the school's years in `meta`. */
export async function fetchBatches(year = null) {
    return (await client.get('/batches', { params: year ? { year } : {} })).data;
}

/** { name, kind, subject_id }; a language or elective batch needs a subject. */
export async function addBatch(year, batch) {
    return (await client.post(`/academic-years/${year}/batches`, batch)).data.data;
}

export async function updateBatch(id, batch) {
    return (await client.put(`/batches/${id}`, batch)).data.data;
}

export async function archiveBatch(id) {
    return (await client.post(`/batches/${id}/archive`)).data.data;
}

export async function restoreBatch(id) {
    return (await client.post(`/batches/${id}/restore`)).data.data;
}

export async function copyBatches(year, from) {
    return (await client.post(`/academic-years/${year}/batches/copy`, { from })).data.data;
}

/**
 * Adds the usual streams, shifts, houses or subjects the school ticked (decision 91), by key, from one
 * of the list's sets ('general', or 'cbse' for subjects). Answers { data, meta: { added, filled } }.
 */
export async function addUsualItems(list, set, keys) {
    return (await client.post(`/structure/${list}/usual`, { set, keys })).data;
}

/** { pattern, from, to, kind, capacity }: the name with # for the number, as in 'Room #'; adds a numbered run of rooms, at most 50; answers those added. */
export async function addNumberedRooms(run) {
    return (await client.post('/structure/rooms/numbered', run)).data.data;
}

/** Fills each class without a list this year from the ready-made CBSE plan (decision 93); answers { lists, skipped, subjects }. */
export async function applyCbsePlan(year) {
    return (await client.post(`/academic-years/${year}/class-subjects/cbse-plan`)).data.data;
}
