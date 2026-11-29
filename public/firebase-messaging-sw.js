importScripts('https://www.gstatic.com/firebasejs/12.7.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/12.7.0/firebase-messaging-compat.js');

firebase.initializeApp({
    apiKey: "AIzaSyC4Gciq0uhrD9GyGVzcCbs-yI7I-mJcnJc",
    authDomain: "mister-wang-7a3ba.firebaseapp.com",
    projectId: "mister-wang-7a3ba",
    storageBucket: "mister-wang-7a3ba.firebasestorage.app",
    messagingSenderId: "552659844430",
    appId: "1:552659844430:web:eaa3579224b0effc70f21f"
});

const messaging = firebase.messaging();

const ORDERS_URL = '/admin/orders';

/**
 * 🔔 PUSH dok admin panel NIJE otvoren
 */
messaging.onBackgroundMessage(function (payload) {
    // Poruke sa "notification" poljem (server ih tako šalje) Firebase SDK prikazuje sam,
    // sa tagom iz webpush.notification i linkom iz webpush.fcm_options.link – ručni prikaz bi napravio duplo obaveštenje.
    if (payload.notification) {
        return;
    }

    const orderId = payload.data?.order_id;

    self.registration.showNotification('Nova porudžbina', {
        body: orderId ? 'Stigla je nova porudžbina #' + orderId : 'Stigla je nova porudžbina',
        icon: '/icons/icon-192.png',
        tag: orderId ? 'order-' + orderId : 'new-order',
        data: {
            url: payload.data?.url || ORDERS_URL
        }
    });
});

/**
 * 👉 KLIK NA NOTIFIKACIJU
 * Obaveštenja koja prikaže Firebase SDK (pozadina) on sam otvara preko fcm_options.link.
 * Ovde se obrađuju obaveštenja prikazana iz otvorenog panela (admin-push.js) i poruke bez "notification" polja.
 */
self.addEventListener('notificationclick', function (event) {
    if (event.notification.data?.FCM_MSG) {
        return;
    }

    event.notification.close();

    const target = new URL(event.notification.data?.url || ORDERS_URL, self.location.origin);

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(clientList => {
            // Već otvoren tab sa porudžbinama → samo ga prikaži
            for (const client of clientList) {
                if (new URL(client.url).pathname === target.pathname && 'focus' in client) {
                    return client.focus();
                }
            }

            if (clients.openWindow) {
                return clients.openWindow(target.href);
            }
        })
    );
});
