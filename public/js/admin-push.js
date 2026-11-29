/*
 * Mister Wang – push obaveštenja o novim porudžbinama za admin panel.
 *
 * Dugme "Uključi obaveštenja" traži dozvolu u browser-u, preuzima FCM token ovog uređaja
 * i šalje ga serveru (POST /admin/fcm-token). Obaveštenja prikazuje public/firebase-messaging-sw.js.
 * Ako je dozvola već data, token se pri svakom učitavanju tiho osvežava (Firebase ga povremeno menja).
 */
import { initializeApp } from 'https://www.gstatic.com/firebasejs/12.7.0/firebase-app.js';
import { getMessaging, getToken, isSupported, onMessage } from 'https://www.gstatic.com/firebasejs/12.7.0/firebase-messaging.js';

const button = document.getElementById('mwaPushButton');

const LABELS = {
    default: 'Uključi obaveštenja',
    granted: 'Obaveštenja uključena',
    denied: 'Obaveštenja blokirana',
    working: 'Uključujem…',
    error: 'Pokušaj ponovo',
};

function setState(state, title = '') {
    button.dataset.state = state;
    button.querySelector('[data-push-label]').textContent = LABELS[state] || LABELS.default;
    button.title = title;
    button.disabled = state === 'denied' || state === 'working';
}

async function registerDevice(messaging) {
    // Poseban scope da se ne meša sa glavnim service worker-om sajta (sw.js)
    const registration = await navigator.serviceWorker.register('/firebase-messaging-sw.js', {
        scope: '/firebase-cloud-messaging-push-scope',
    });

    const token = await getToken(messaging, {
        vapidKey: button.dataset.vapidKey,
        serviceWorkerRegistration: registration,
    });

    if (!token) {
        throw new Error('Firebase nije vratio token uređaja.');
    }

    const response = await fetch(button.dataset.tokenUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({ token }),
    });

    if (!response.ok) {
        throw new Error('Server nije sačuvao token (HTTP ' + response.status + ').');
    }
}

async function init() {
    if (!button || !('Notification' in window) || !('serviceWorker' in navigator) || !(await isSupported())) {
        return; // browser ne podržava web push – dugme ostaje sakriveno
    }

    const app = initializeApp(JSON.parse(button.dataset.firebase));
    const messaging = getMessaging(app);

    button.hidden = false;
    setState(Notification.permission === 'granted' ? 'granted' : Notification.permission === 'denied' ? 'denied' : 'default',
        Notification.permission === 'denied' ? 'Dozvolite obaveštenja za ovaj sajt u podešavanjima browser-a.' : '');

    // Obaveštenje dok je admin panel otvoren (u pozadini ga prikazuje service worker)
    onMessage(messaging, payload => {
        const title = payload.notification?.title || 'Nova porudžbina';
        const body = payload.notification?.body || 'Stigla je nova porudžbina';
        try {
            new Notification(title, { body, icon: '/icons/icon-192.png' });
        } catch (e) {
            // Neki mobilni browser-i ne dozvoljavaju new Notification() – stranica se svakako osvežava
        }
    });

    if (Notification.permission === 'granted') {
        registerDevice(messaging).catch(error => console.warn('[FCM] Osvežavanje tokena nije uspelo:', error));
    }

    button.addEventListener('click', async () => {
        setState('working');

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                setState(permission === 'denied' ? 'denied' : 'default',
                    'Dozvolite obaveštenja za ovaj sajt u podešavanjima browser-a.');
                return;
            }

            await registerDevice(messaging);
            setState('granted', 'Ovaj uređaj će dobijati obaveštenja o novim porudžbinama.');
        } catch (error) {
            console.warn('[FCM] Uključivanje obaveštenja nije uspelo:', error);
            setState('error', 'Uključivanje nije uspelo. Pokušajte ponovo.');
        }
    });
}

init();
