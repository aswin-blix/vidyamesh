/** Helpers shared by the console's screens. */

/** The platform's own domain, read from the console's address (admin.{base}). */
export const BASE_DOMAIN = window.location.hostname.replace(/^admin\./, '');

/** An address from a name: small letters, digits and hyphens. Tamil or Hindi names give nothing; the person types one. */
export function slugFrom(name) {
    return name.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 50);
}

/** A form's errors as {field: message}; a general message under `_` when there are none. */
export function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) {
        return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    }
    return { _: error.response?.data?.message || fallback };
}
