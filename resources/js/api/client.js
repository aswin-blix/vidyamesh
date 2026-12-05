import axios from 'axios';

/**
 * The one HTTP client for the app. Pages and components never import axios;
 * they call the functions in this folder.
 */
const client = axios.create({
    baseURL: '/api/v1',
    timeout: 20000,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    withCredentials: true,
});

export default client;
