import axios from 'axios';

/**
 * The one HTTP client for the app. Pages and components never import axios;
 * they call the functions in this folder.
 *
 * The web app signs in with a session cookie on the school's own address.
 * Laravel checks a CSRF token on every change, read from the XSRF-TOKEN cookie.
 */
const client = axios.create({
    baseURL: '/api/v1',
    timeout: 20000,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    withCredentials: true,
    withXSRFToken: true,
});

let csrfReady = null;

/** Fetches the CSRF cookie once, before the first request that changes anything. */
export function ensureCsrfCookie() {
    if (!csrfReady) {
        csrfReady = axios.get('/sanctum/csrf-cookie', { withCredentials: true }).catch((error) => {
            csrfReady = null;
            throw error;
        });
    }

    return csrfReady;
}

client.interceptors.request.use(async (config) => {
    if (!['get', 'head', 'options'].includes((config.method || 'get').toLowerCase())) {
        await ensureCsrfCookie();
    }

    return config;
});

client.interceptors.response.use(
    (response) => response,
    (error) => {
        // A new session gets a new CSRF token; fetch it again next time.
        if (error.response?.status === 419) {
            csrfReady = null;
        }

        return Promise.reject(error);
    },
);

/** The first validation message for a field, or a general message. */
export function errorMessage(error, field = null) {
    const data = error?.response?.data;

    if (field && data?.errors?.[field]?.length) {
        return data.errors[field][0];
    }

    if (data?.errors) {
        const first = Object.values(data.errors)[0];
        if (first?.length) return first[0];
    }

    return data?.message || null;
}

export default client;
