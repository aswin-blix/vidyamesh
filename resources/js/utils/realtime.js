import { authorizeChannel, fetchRealtime } from '@/api/messaging';

/**
 * Live updates over Reverb (decision 68). The socket client is loaded only when the server
 * runs Reverb, so it stays out of the first screen's download. Callers keep polling: this only
 * makes updates arrive sooner.
 *
 * @param {{onNotification: (id: string) => void, onStateChange: (connected: boolean) => void}} handlers
 * @returns {Promise<(() => void)|null>} a function that disconnects, or null when there is no live channel
 */
export async function listenForNotifications({ onNotification, onStateChange }) {
    const settings = await fetchRealtime();
    if (!settings) return null;

    const [{ default: Echo }, { default: Pusher }] = await Promise.all([import('laravel-echo'), import('pusher-js')]);
    const tls = settings.scheme === 'https';
    const echo = new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: settings.key,
        wsHost: settings.host,
        wsPort: settings.port,
        wssPort: settings.port,
        forceTLS: tls,
        enabledTransports: tls ? ['wss'] : ['ws'],
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                authorizeChannel(socketId, channel.name)
                    .then((auth) => callback(null, auth))
                    .catch((error) => callback(error, null));
            },
        }),
    });

    echo.connector.pusher.connection.bind('state_change', ({ current }) => onStateChange(current === 'connected'));
    echo.private(settings.channel).listen('.notification.created', (event) => onNotification(event.id));

    return () => echo.disconnect();
}
