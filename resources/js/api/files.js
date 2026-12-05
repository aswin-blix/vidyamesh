import client from './client';

/**
 * Upload one file into a category: the server signs an upload URL, the browser sends the
 * bytes straight to the private bucket, then the server checks what arrived.
 * @param {string} category e.g. "custom_fields.student"
 * @param {File} file
 * @returns {Promise<{id: string, name: string, type: string, size: number, scan_status: string}>}
 */
export async function uploadFile(category, file) {
    const type = file.type || 'application/octet-stream';
    const start = (await client.post('/files', { category, name: file.name, size: file.size, type })).data;

    const response = await fetch(start.upload.url, { method: 'PUT', headers: start.upload.headers, body: file });
    if (!response.ok) {
        throw new Error(`Upload failed with status ${response.status}`);
    }

    return (await client.post(`/files/${start.data.id}/confirm`)).data.data;
}

/** @returns {Promise<{id: string, name: string, type: string, size: number, scan_status: string}>} */
export async function fetchFile(id) {
    return (await client.get(`/files/${id}`)).data.data;
}

/** @returns {Promise<string>} a short-lived download address */
export async function fileDownloadUrl(id) {
    return (await client.get(`/files/${id}/download`)).data.data.url;
}
