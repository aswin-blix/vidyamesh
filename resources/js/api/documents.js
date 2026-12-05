import client from './client';

/**
 * @typedef {Object} DocumentTemplateSummary
 * @property {string} key the document type, such as fees.receipt
 * @property {string} name
 * @property {{language: 'en'|'ta'|'hi', customised: boolean, version: number|null, has_default: boolean}[]} languages
 */

/**
 * @typedef {Object} DocumentTemplate
 * @property {string} key
 * @property {string} name
 * @property {'en'|'ta'|'hi'} language
 * @property {boolean} customised whether the school's own version is used (otherwise the default)
 * @property {number|null} version
 * @property {string} template_name
 * @property {string} html
 * @property {string|null} css
 * @property {{size: string, orientation: 'portrait'|'landscape', margin_mm: number}} paper
 * @property {boolean} has_default
 * @property {{path: string, label: string, sample: *}[]} fields what a template can print, with sample values
 * @property {{version: number, name: string, active: boolean, created_at: string}[]} history
 */

/** @returns {Promise<DocumentTemplateSummary[]>} */
export async function fetchDocumentTemplates() {
    return (await client.get('/document-templates')).data.data;
}

/** @returns {Promise<DocumentTemplate>} */
export async function fetchDocumentTemplate(key, language) {
    return (await client.get(`/document-templates/${key}/${language}`)).data.data;
}

/**
 * A PDF of a layout not yet published, filled with sample data.
 * @param {{html: string, css: string|null, paper: object}} layout
 * @returns {Promise<Blob>}
 */
export async function previewDocumentTemplate(key, language, layout) {
    try {
        return (await client.post(`/document-templates/${key}/${language}/preview`, layout, { responseType: 'blob', timeout: 60000 })).data;
    } catch (error) {
        // A refused preview answers in JSON, which arrives as a Blob here; read it so errorMessage() works.
        const data = error.response?.data;
        if (data instanceof Blob && data.type.includes('json')) {
            error.response.data = JSON.parse(await data.text());
        }
        throw error;
    }
}

/**
 * Publish the layout as the school's new version.
 * @param {{name: string, html: string, css: string|null, paper: object}} layout
 * @returns {Promise<DocumentTemplate>}
 */
export async function publishDocumentTemplate(key, language, layout) {
    return (await client.post(`/document-templates/${key}/${language}`, layout, { timeout: 60000 })).data.data;
}

/** Go back to the default layout. @returns {Promise<DocumentTemplate>} */
export async function resetDocumentTemplate(key, language) {
    return (await client.post(`/document-templates/${key}/${language}/reset`)).data.data;
}

/**
 * Check a printed document's code at this school's address. Needs no sign-in.
 * @returns {Promise<{status: 'genuine'|'cancelled', school: string, type_name: string|null, number: string, holder_name: string, issued_on: string, cancelled_on: string|null}>}
 */
export async function verifyDocument(code) {
    return (await client.get(`/verify/${encodeURIComponent(code)}`, { quiet: true, skipSignedOutHook: true })).data.data;
}
