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

// Isti scope koristi i Firebase SDK; tu radi public/firebase-messaging-sw.js (prikaz i klik na obaveštenje)
const SW_URL = '/firebase-messaging-sw.js';
const SW_SCOPE = '/firebase-cloud-messaging-push-scope';
const ORDERS_URL = '/admin/orders';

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

/** Registracija Firebase service worker-a (poseban scope – ne meša se sa glavnim sw.js sajta). */
async function messagingRegistration() {
    // getRegistration() može da vrati i glavni sw.js (scope "/") – koristi se samo Firebase registracija
    const existing = await navigator.serviceWorker.getRegistration(SW_SCOPE);
    const registration = existing && new URL(existing.scope).pathname.startsWith(SW_SCOPE)
        ? existing
        : await navigator.serviceWorker.register(SW_URL, { scope: SW_SCOPE });

    // showNotification() i getToken() traže aktivan worker – sačekaj aktivaciju pri prvoj registraciji
    if (!registration.active) {
        const worker = registration.installing || registration.waiting;

        if (worker) {
            await new Promise(resolve => {
                worker.addEventListener('statechange', () => {
                    if (worker.state === 'activated') {
                        resolve();
                    }
                });
            });
        }
    }

    return registration;
}

/**
 * Obaveštenje dok je admin panel otvoren – preko service worker-a (radi i na mobilnim browser-ima,
 * gde direktan konstruktor Notification nije dozvoljen). Isti "tag" kao u porukama sa servera: ista porudžbina
 * nikad ne pravi dva obaveštenja. Klik obrađuje firebase-messaging-sw.js (otvara data.url).
 */
async function showForegroundNotification(payload) {
    if (Notification.permission !== 'granted') {
        return;
    }

    const orderId = payload.data?.order_id;
    const registration = await messagingRegistration();

    await registration.showNotification(payload.notification?.title || 'Nova porudžbina', {
        body: payload.notification?.body || 'Stigla je nova porudžbina',
        icon: '/icons/icon-192.png',
        tag: orderId ? 'order-' + orderId : 'new-order',
        renotify: true,
        data: { url: payload.data?.url || ORDERS_URL },
    });
}

async function registerDevice(messaging) {
    const registration = await messagingRegistration();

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

    // Dok je panel otvoren Firebase NE prikazuje obaveštenje sam (poruka stiže ovde), pa ga prikazujemo jednom.
    // U pozadini ga prikazuje Firebase SDK u firebase-messaging-sw.js.
    onMessage(messaging, payload => {
        showForegroundNotification(payload).catch(error => console.warn('[FCM] Prikaz obaveštenja nije uspeo:', error));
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
