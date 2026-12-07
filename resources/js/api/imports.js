import client from './client';

/*
| Importing from a spreadsheet (decisions 84, 104): the importers this person may use, a batch's
| life from the uploaded file to the run, and its rollback.
*/

/** `[{ key, label, columns: [{ key, label, type, required, example, total }] }]` */
export async function fetchImporters() {
    return (await client.get('/imports/importers')).data.data;
}

/** The template as an axios response with a Blob, for saveDownload. */
export async function downloadTemplate(importer) {
    return client.get(`/imports/importers/${importer}/template`, { responseType: 'blob' });
}

/** The latest batches, newest first. */
export async function fetchImports() {
    return (await client.get('/imports')).data.data;
}

/** Starts a batch from an uploaded file (category imports.source). */
export async function startImport(importer, fileId) {
    return (await client.post('/imports', { importer, file_id: fileId })).data.data;
}

/** `{ data: batch, rows: [{ row_no, status, raw, errors, warnings }], meta }`: rows with errors, warnings or failures. */
export async function fetchImport(id, page = 1, rows = null) {
    return (await client.get(`/imports/${id}`, { params: { page, ...(rows ? { rows } : {}) } })).data;
}

/** `mapping`: header index => column key (or null to leave the header out). Starts the dry run. */
export async function mapImport(id, mapping) {
    return (await client.put(`/imports/${id}/mapping`, { mapping })).data.data;
}

export async function runImport(id, totalsConfirmed = false) {
    return (await client.post(`/imports/${id}/run`, { totals_confirmed: totalsConfirmed })).data.data;
}

export async function rollBackImport(id) {
    return (await client.post(`/imports/${id}/rollback`)).data.data;
}

/** The rows to fix, as an axios response with a Blob. */
export async function downloadImportErrors(id) {
    return client.get(`/imports/${id}/errors`, { responseType: 'blob' });
}
