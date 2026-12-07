/**
 * Hands a file the server sent to the browser to save, under the name the server gave it
 * (Content-Disposition), or `fallback`.
 *
 * @param {import('axios').AxiosResponse<Blob>} response
 */
export function saveDownload(response, fallback) {
    const disposition = response.headers?.['content-disposition'] ?? '';
    const name = /filename="?([^";]+)"?/i.exec(disposition)?.[1] ?? fallback;
    const url = URL.createObjectURL(response.data);
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

/**
 * The message of an error the server sent while a file was asked for: the body is then a Blob
 * holding JSON, which errorMessage() cannot read. Null if it is not such an error.
 */
export async function blobMessage(error) {
    const data = error?.response?.data;
    if (!(data instanceof Blob)) return null;
    try {
        const body = JSON.parse(await data.text());
        return Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? null;
    } catch {
        return null;
    }
}
