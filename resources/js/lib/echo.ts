import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let instance: Echo<'reverb'> | null = null;

/**
 * La connexion unique au serveur temps reel (Laravel Reverb), creee au premier besoin : seules les
 * pages du jeu de questions s'y connectent. Reglee par les VITE_REVERB_* compilees dans le front.
 */
export function echo(): Echo<'reverb'> {
    if (instance === null) {
        const secure = import.meta.env.VITE_REVERB_SCHEME === 'https';
        const port = Number(
            import.meta.env.VITE_REVERB_PORT ?? (secure ? 443 : 80),
        );

        instance = new Echo({
            broadcaster: 'reverb',
            Pusher,
            key: import.meta.env.VITE_REVERB_APP_KEY,
            wsHost: import.meta.env.VITE_REVERB_HOST,
            wsPort: port,
            wssPort: port,
            forceTLS: secure,
            enabledTransports: ['ws', 'wss'],
        });
    }

    return instance;
}
