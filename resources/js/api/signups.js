import client from './client';

/**
 * The public sign-up on the app address (decision 74). After the first form, every call
 * carries the private link's key in a header; the key never goes into an address.
 */
const keyed = (key) => ({ headers: { 'X-Signup-Key': key } });

/** @returns {Promise<{plans: Array, boards: string[], organization_types: string[], documents: string[], max_bytes: number}>} */
export async function fetchSignUpOptions() {
    return (await client.get('/signups/options')).data.data;
}

/** @returns {Promise<{sent_to: string}>} */
export async function startSignUp(form) {
    return (await client.post('/signups', form)).data.data;
}

export async function fetchSignUp(id, key) {
    return (await client.get(`/signups/${id}`, keyed(key))).data.data;
}

export async function updateSignUp(id, key, form) {
    return (await client.put(`/signups/${id}`, form, keyed(key))).data.data;
}

export async function sendSignUpCode(id, key) {
    return (await client.post(`/signups/${id}/mobile-code`, {}, keyed(key))).data.data;
}

export async function verifySignUpCode(id, key, code) {
    return (await client.post(`/signups/${id}/mobile-verify`, { code }, keyed(key))).data.data;
}

/** Upload one document: the server signs an address, the browser sends the bytes there, the server checks them. */
export async function uploadSignUpDocument(id, key, kind, file) {
    const type = file.type || 'application/octet-stream';
    const start = (await client.post(`/signups/${id}/documents`, { kind, name: file.name, size: file.size, type }, keyed(key))).data;

    const response = await fetch(start.upload.url, { method: 'PUT', headers: start.upload.headers, body: file });
    if (!response.ok) {
        throw new Error(`Upload failed with status ${response.status}`);
    }

    return (await client.post(`/signups/${id}/documents/${start.data.id}/confirm`, {}, keyed(key))).data.data;
}

/** @returns {Promise<string>} a short-lived address to open the document */
export async function signUpDocumentUrl(id, key, documentId) {
    return (await client.get(`/signups/${id}/documents/${documentId}`, keyed(key))).data.data.url;
}

export async function submitSignUp(id, key) {
    return (await client.post(`/signups/${id}/submit`, {}, keyed(key))).data.data;
}
