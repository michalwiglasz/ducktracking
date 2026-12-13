'use strict';

const notificationTarget = (value) => {
	if (typeof value !== 'string') {
		return null;
	}

	let target;
	try {
		target = new URL(value);
	} catch {
		return null;
	}

	const scope = new URL(self.registration.scope);
	const basePath = scope.pathname.replace(/\/?$/, '/');
	if (target.origin !== self.location.origin || target.username || target.password
		|| target.search || target.hash || !target.pathname.startsWith(basePath)) {
		return null;
	}

	const path = target.pathname.slice(basePath.length);
	return path === 'settings/notifications' || /^shipments\/[1-9][0-9]*$/.test(path) ? target : null;
};

self.addEventListener('install', (event) => {
	event.waitUntil(self.skipWaiting());
});

self.addEventListener('push', (event) => {
	if (!event.data) {
		return;
	}

	let message;
	try {
		message = event.data.json();
	} catch {
		return;
	}

	const notification = message?.notification;
	const target = message?.web_push === 8030 ? notificationTarget(notification?.navigate) : null;
	if (!target || typeof notification.title !== 'string' || typeof notification.body !== 'string') {
		return;
	}

	event.waitUntil(self.registration.showNotification(notification.title, {
		body: notification.body,
		tag: typeof notification.tag === 'string' ? notification.tag : 'ducktracking',
		data: {navigate: target.href},
	}));
});

self.addEventListener('notificationclick', (event) => {
	event.notification.close();
	const target = notificationTarget(event.notification.data?.navigate);
	if (!target) {
		return;
	}

	event.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then((clients) => {
		const openClient = clients.find((client) => client.url === target.href);
		return openClient && 'focus' in openClient ? openClient.focus() : self.clients.openWindow(target.href);
	}));
});
