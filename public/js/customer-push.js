/*
 * Mister Wang – push obaveštenja KUPCU o porudžbini (prihvaćena / odbijena).
 *
 * Dugme [data-customer-push][data-order-id] (potvrda porudžbine na /pocetna, "Moje porudžbine")
 * traži dozvolu u browser-u, preuzima FCM token uređaja i šalje ga serveru za tu porudžbinu.
 * Obaveštenja u pozadini prikazuje public/firebase-messaging-sw.js (isti worker kao za admine, poseban scope).
 */
import { initializeApp } from 'https://www.gstatic.com/firebasejs/12.7.0/firebase-app.js';
import { getMessaging, getToken, isSupported, onMessage } from 'https://www.gstatic.com/firebasejs/12.7.0/firebase-messaging.js';

const config = document.getElementById('mwPushConfig');

const SW_URL = '/firebase-messaging-sw.js';
const SW_SCOPE = '/firebase-cloud-messaging-push-scope';

const LABELS = {
    default: 'Obaveštavaj me o porudžbini',
    working: 'Uključujem…',
    granted: 'Obaveštenja su uključena',
    denied: 'Obaveštenja su blokirana u browser-u',
    error: 'Pokušaj ponovo',
};

let messaging = null;

function setButton(button, state) {
    button.dataset.state = state;
    const label = button.querySelector('[data-push-label]');
    if (label) label.textContent = LABELS[state] || LABELS.default;
    button.disabled = state === 'working' || state === 'granted' || state === 'denied';
}

/** Firebase service worker registracija (ne glavni sw.js); čeka aktivaciju pri prvoj registraciji. */
async function messagingRegistration() {
    const existing = await navigator.serviceWorker.getRegistration(SW_SCOPE);
    const registration = existing && new URL(existing.scope).pathname.startsWith(SW_SCOPE)
        ? existing
        : await navigator.serviceWorker.register(SW_URL, { scope: SW_SCOPE });

    if (!registration.active) {
        const worker = registration.installing || registration.waiting;
        if (worker) {
            await new Promise(resolve => {
                worker.addEventListener('statechange', () => {
                    if (worker.state === 'activated') resolve();
                });
            });
        }
    }

    return registration;
}

async function registerForOrder(orderId) {
    const registration = await messagingRegistration();
    const token = await getToken(messaging, {
        vapidKey: config.dataset.vapidKey,
        serviceWorkerRegistration: registration,
    });

    if (!token) {
        throw new Error('Firebase nije vratio token uređaja.');
    }

    const response = await fetch(config.dataset.tokenUrl.replace('__ID__', orderId), {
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
    if (!config || !('Notification' in window) || !('serviceWorker' in navigator) || !(await isSupported())) {
        return; // browser ne podržava web push – dugmad ostaju sakrivena
    }

    messaging = getMessaging(initializeApp(JSON.parse(config.dataset.firebase)));
    document.documentElement.classList.add('mw-push-supported');

    if (Notification.permission === 'denied') {
        document.querySelectorAll('[data-customer-push]').forEach(button => setButton(button, 'denied'));
    }

    // Stranica otvorena: Firebase ne prikazuje obaveštenje sam – prikazuje se jednom, preko service worker-a
    onMessage(messaging, async payload => {
        if (Notification.permission !== 'granted') return;

        const orderId = payload.data?.order_id;
        const registration = await messagingRegistration();
        await registration.showNotification(payload.notification?.title || 'Mister Wang', {
            body: payload.notification?.body || '',
            icon: '/icons/icon-192.png',
            tag: orderId ? 'customer-order-' + orderId : 'customer-order',
            renotify: true,
            data: { url: payload.data?.url || '/pocetna' },
        });
    });

    // Delegacija: radi i za dugme koje se pojavi kasnije (potvrda porudžbine u bočnoj korpi)
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-customer-push]');
        if (!button || button.disabled) return;

        const orderId = button.dataset.orderId;
        if (!orderId) return;

        setButton(button, 'working');

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                setButton(button, permission === 'denied' ? 'denied' : 'default');
                return;
            }

            await registerForOrder(orderId);
            setButton(button, 'granted');
        } catch (error) {
            console.warn('[FCM] Uključivanje obaveštenja nije uspelo:', error);
            setButton(button, 'error');
        }
    });
}

init();
