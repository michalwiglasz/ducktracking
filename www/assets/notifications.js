'use strict';

{
	const settings = document.getElementById('web-push-settings');
	if (settings) {
		const connectButton = document.getElementById('web-push-connect');
		const disconnectButton = document.getElementById('web-push-disconnect');
		const guidance = document.getElementById('web-push-guidance');
		const basePath = settings.dataset.basePath || '/';
		const isIos = /iPad|iPhone|iPod/.test(navigator.userAgent)
			|| (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
		const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
		const needsHomeScreen = isIos && !isStandalone;
		let pushManager = null;
		let pushSubscription = null;
		let confirmRenewal = false;

		const showMessage = (message) => {
			guidance.textContent = message;
			guidance.hidden = false;
		};

		const applicationServerKey = (value) => {
			const padded = value.replace(/-/g, '+').replace(/_/g, '/');
			const binary = atob(padded + '='.repeat((4 - padded.length % 4) % 4));
			return Uint8Array.from(binary, (character) => character.charCodeAt(0));
		};

		const sendJson = async (url, body) => {
			const response = await fetch(url, {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				redirect: 'error',
				headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
				body: JSON.stringify(body),
			});
			if (!response.ok) {
				if (response.status === 409) {
					const failure = new Error('Připojení v tomto prohlížeči už je uložené k jinému přihlášení. Klikni znovu na Obnovit připojení, pokud chceš odpojit jeho odběr a připojit toto zařízení k aktuálnímu účtu.');
					failure.code = 'subscription_conflict';
					throw failure;
				}
				throw new Error('Požadavek se nepodařilo dokončit.');
			}
			return response.json();
		};

		const preparePushManager = async () => {
			if (!window.isSecureContext) {
				throw new Error('Oznámení vyžadují důvěryhodné HTTPS. Otevři zabezpečenou adresu DuckTrackingu.');
			}
			if (!('Notification' in window)) {
				throw new Error('Tento prohlížeč Web Push nepodporuje.');
			}
			if ('pushManager' in window) {
				pushManager = window.pushManager;
			} else if ('serviceWorker' in navigator && 'PushManager' in window) {
				let worker = await navigator.serviceWorker.register(`${basePath}push-worker.js`, {scope: basePath});
				if (!worker.active) {
					await navigator.serviceWorker.ready;
					worker = await navigator.serviceWorker.getRegistration(basePath);
				}
				pushManager = worker?.pushManager;
				if (!pushManager) {
					throw new Error('Tento prohlížeč Web Push nepodporuje.');
				}
			} else {
				throw new Error('Tento prohlížeč Web Push nepodporuje.');
			}
			pushSubscription = await pushManager.getSubscription();
		};

		const managerReady = needsHomeScreen && window.isSecureContext ? Promise.resolve() : preparePushManager();
		if (connectButton) {
			connectButton.disabled = true;
			managerReady.then(() => {
				connectButton.disabled = needsHomeScreen;
			}).catch((error) => {
				showMessage(error instanceof Error ? error.message : 'Tento prohlížeč Web Push nepodporuje.');
			});

			connectButton.addEventListener('click', async () => {
				connectButton.disabled = true;
				try {
					if (needsHomeScreen) {
						throw new Error('Na iPhonu a iPadu je potřeba DuckTracking nejprve přidat na plochu a otevřít ho z ikony.');
					}
					if (!pushManager) {
						throw new Error('Tento prohlížeč Web Push nepodporuje.');
					}
					if (Notification.permission === 'denied') {
						throw new Error('Povolení oznámení je v nastavení prohlížeče zamítnuté.');
					}
					if (confirmRenewal) {
						if (pushSubscription) {
							await pushSubscription.unsubscribe();
							pushSubscription = null;
						}
						confirmRenewal = false;
						connectButton.innerHTML = '<i class="bi bi-bell" aria-hidden="true"></i> Povolit oznámení na tomto zařízení';
						showMessage('Předchozí odběr v tomto prohlížeči byl odpojen. Znovu stiskni Povolit oznámení na tomto zařízení.');
						connectButton.disabled = false;
						return;
					}
					if (pushSubscription) {
						const previousKey = pushSubscription.options.applicationServerKey;
						const currentKey = applicationServerKey(settings.dataset.vapidPublicKey);
						const savedKey = previousKey ? new Uint8Array(previousKey) : null;
						const sameKey = savedKey && savedKey.length === currentKey.length
							&& savedKey.every((byte, index) => byte === currentKey[index]);
						if (savedKey && !sameKey) {
							await pushSubscription.unsubscribe();
							pushSubscription = null;
							showMessage('Klíč oznámení se změnil. Znovu stiskni Povolit oznámení na tomto zařízení.');
							connectButton.disabled = false;
							return;
						}
					} else {
						pushSubscription = await pushManager.subscribe({
							userVisibleOnly: true,
							applicationServerKey: applicationServerKey(settings.dataset.vapidPublicKey),
						});
					}
					await sendJson(settings.dataset.registerUrl, pushSubscription.toJSON());
					window.location.reload();
				} catch (error) {
					if (error?.code === 'subscription_conflict') {
						confirmRenewal = true;
						connectButton.innerHTML = '<i class="bi bi-arrow-repeat" aria-hidden="true"></i> Obnovit připojení';
					}
					showMessage(error instanceof Error ? error.message : 'Připojení oznámení se nezdařilo.');
					connectButton.disabled = false;
				}
			});
		}

		if (disconnectButton) {
			disconnectButton.addEventListener('click', async () => {
				disconnectButton.disabled = true;
				try {
					await sendJson(settings.dataset.disconnectUrl, {});
					try {
						await managerReady;
						if (pushSubscription) {
							await pushSubscription.unsubscribe();
						}
					} catch {
						showMessage('Server toto zařízení odpojil. Případné místní povolení lze odebrat v nastavení prohlížeče.');
					}
					window.location.reload();
				} catch (error) {
					showMessage(error instanceof Error ? error.message : 'Odpojení zařízení se nezdařilo.');
					disconnectButton.disabled = false;
				}
			});
		}

		if (needsHomeScreen && window.isSecureContext) {
			showMessage('Na iPhonu a iPadu otevři nabídku Sdílet v Safari, přidej DuckTracking na plochu a oznámení zapni po otevření aplikace z ikony.');
			if (connectButton) {
				connectButton.disabled = true;
			}
		}
	}
}
