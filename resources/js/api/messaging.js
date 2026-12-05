import client from './client';

/**
 * @typedef {Object} Notification
 * @property {string} id
 * @property {string} type the message's template key, such as "approvals.waiting"
 * @property {string} title
 * @property {string|null} body
 * @property {string|null} link a path in this app to open, or null
 * @property {string|null} read_at ISO time in UTC
 * @property {string} created_at ISO time in UTC
 */

/** @returns {Promise<{data: Notification[], meta: {unread: number, next_cursor: string|null}}>} */
export async function fetchNotifications({ cursor = null, unread = false } = {}) {
    return (await client.get('/notifications', { params: { cursor, unread: unread ? 1 : undefined } })).data;
}

/** @returns {Promise<number>} */
export async function fetchUnreadCount() {
    return (await client.get('/notifications/unread')).data.data.unread;
}

/** @returns {Promise<Notification>} */
export async function markNotificationRead(id) {
    return (await client.post(`/notifications/${id}/read`)).data.data;
}

export async function markAllNotificationsRead() {
    await client.post('/notifications/read-all');
}

/**
 * @typedef {Object} Preferences
 * @property {{from: string, to: string}} quiet_hours "HH:MM" in IST
 * @property {{category: string, channel: string, enabled: boolean}[]} choices
 * @property {string[]} locked_categories categories nobody can switch off
 * @property {string[]} channels
 */

/** @returns {Promise<Preferences>} */
export async function fetchPreferences() {
    return (await client.get('/me/notification-preferences')).data.data;
}

/** @returns {Promise<Preferences>} */
export async function savePreferences(preferences) {
    return (await client.put('/me/notification-preferences', preferences)).data.data;
}

/** @returns {Promise<{data: Object[], meta: {total: number}}>} */
export async function fetchMessageLog({ page = 1, perPage = 25, channel = null, status = null, search = null } = {}) {
    const params = { page, per_page: perPage, channel: channel || undefined, status: status || undefined, search: search || undefined };
    return (await client.get('/messaging/messages', { params })).data;
}

/** @returns {Promise<{id: string, channel: string, scope: 'school'|'organization', balance: string, price: string}[]>} */
export async function fetchWallets() {
    return (await client.get('/messaging/wallets')).data.data;
}

/** @returns {Promise<{data: Object[], meta: {total: number}}>} */
export async function fetchWalletTransactions({ page = 1, channel = null } = {}) {
    return (await client.get('/messaging/wallets/transactions', { params: { page, channel: channel || undefined } })).data;
}

/** @returns {Promise<Object[]>} every message modules send, with this school's text per channel and language */
export async function fetchMessageTemplates() {
    return (await client.get('/messaging/templates')).data.data;
}

/** @returns {Promise<Object>} the saved text */
export async function saveMessageTemplate(key, channel, language, text) {
    return (await client.put(`/messaging/templates/${encodeURIComponent(key)}/${channel}/${language}`, text)).data.data;
}

/** @returns {Promise<{key: string, host: string, port: number, scheme: string, channel: string}|null>} where to listen for live updates, or null */
export async function fetchRealtime() {
    return (await client.get('/realtime')).data.data;
}

/** Signs a private channel subscription for the socket (decision 68). */
export async function authorizeChannel(socketId, channelName) {
    return (await client.post('/broadcasting/auth', { socket_id: socketId, channel_name: channelName })).data;
}
