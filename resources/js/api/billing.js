import client from './client';

/**
 * The organization's own subscription (decision 73), for people holding billing.subscription.view.
 *
 * @returns {Promise<{managed: boolean, subscription: import('./console').Subscription|null,
 *   features: Array<{key: string, kind: 'flag'|'limit', plan: boolean|number|null, effective: boolean|number|null, used: number|null,
 *   schools?: Array<{name: string, effective: boolean}>}>}>}
 */
export async function fetchOwnSubscription() {
    return (await client.get('/subscription')).data.data;
}
