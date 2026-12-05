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

const SAFE_METHODS = ['get', 'head', 'options'];
const RETRY_STATUSES = [502, 503, 504];
const MAX_RETRIES = 2;

/** Hooks the app sets once at start-up, so this file needs no router or store. */
const hooks = {
    /** Called when the server says the session has ended. */
    onSignedOut: null,
    /** Called with a message when the server fails (5xx) or cannot be reached. */
    onServerError: null,
};

export function setClientHooks(newHooks) {
    Object.assign(hooks, newHooks);
}

function newRequestId() {
    return window.crypto?.randomUUID ? window.crypto.randomUUID() : `${Date.now().toString(16)}-${Math.random().toString(16).slice(2, 10)}`;
}

const wait = (ms) => new Promise((resolve) => { setTimeout(resolve, ms); });

client.interceptors.request.use(async (config) => {
    // One ID per request, kept across retries, so it can be found in the server logs.
    config.headers['X-Request-Id'] ??= newRequestId();

    if (!SAFE_METHODS.includes((config.method || 'get').toLowerCase())) {
        await ensureCsrfCookie();
    }

    return config;
});

client.interceptors.response.use(
    (response) => response,
    async (error) => {
        const { config, response } = error;
        const status = response?.status;

        // A new session gets a new CSRF token; fetch it again next time.
        if (status === 419) {
            csrfReady = null;
        }

        // Reading is safe to repeat: try again after a dropped connection or a busy server.
        const retryable = config && SAFE_METHODS.includes((config.method || 'get').toLowerCase())
            && (!response || RETRY_STATUSES.includes(status)) && error.code !== 'ERR_CANCELED';

        if (retryable && (config.retryCount ?? 0) < MAX_RETRIES) {
            config.retryCount = (config.retryCount ?? 0) + 1;
            await wait(400 * 2 ** (config.retryCount - 1));

            return client(config);
        }

        // A signed-in screen whose session has ended. /me answers 401 for nobody, which is normal.
        if (status === 401 && !config?.url?.endsWith('/me') && !config?.skipSignedOutHook) {
            hooks.onSignedOut?.();
        }

        if (!config?.quiet && (status >= 500 || (!response && error.code !== 'ERR_CANCELED'))) {
            hooks.onServerError?.(status ? response.headers?.['x-request-id'] : null);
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
