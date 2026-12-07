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
