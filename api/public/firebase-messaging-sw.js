/* eslint-disable no-undef */

// Web Push service worker — handles background push notifications without Firebase.

self.addEventListener('push', (event) => {
    if (!event.data) return;

    let data = {};
    try {
        data = event.data.json();
    } catch {
        data = { title: event.data.text() };
    }

    const title = data.title || 'New Notification';
    const options = {
        body: data.body || '',
        icon: '/favicon.ico',
        badge: '/favicon.ico',
        data: {
            action_url:      data.action_url || '/',
            notification_id: data.notification_id || '',
        },
    };

    event.waitUntil((async () => {
        const clientList = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const hasFocusedClient  = clientList.some((c) => c.focused);
        const hasVisibleClient  = clientList.some((c) => c.visibilityState === 'visible');

        // Show system notification when no tab is focused (minimized, backgrounded, or no open tab)
        if (!hasFocusedClient) {
            await self.registration.showNotification(title, options);
        }

        // Post to all open tabs — visible tabs play sound immediately,
        // hidden tabs defer until the user switches back (handled in the tab JS)
        clientList.forEach((client) => {
            client.postMessage({
                type: 'PUSH_NOTIFICATION_RECEIVED',
                data,
                tabVisible: hasVisibleClient,
            });
        });
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const actionUrl = event.notification.data?.action_url || '/';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if (client.url.includes(self.location.origin) && 'focus' in client) {
                    client.focus();
                    client.navigate(actionUrl);
                    return;
                }
            }
            return self.clients.openWindow(actionUrl);
        })
    );
});
