'use strict';

(function() {
	const toggles = document.querySelectorAll('[data-action="toggle-codes"]');
	const mainToggle = document.querySelector('[data-action="toggle-codes"]:not([data-dt-id])');
	const codes = document.querySelectorAll('[data-pickup-code]');
	const errorMessage = document.getElementById('codes-error');
	let pending;

	function showCodes(toggle, values) {
		const visible = values !== null;
		const shipmentId = toggle?.dataset?.dtId ?? null;
		for (const element of codes) {
			if (shipmentId === null || element.dataset.pickupCode === shipmentId) {
				element.textContent = !visible ? element.dataset.mask : (values[element.dataset.pickupCode] ?? '');
			}
		}

		if (toggle === null) {
			for (const t of toggles) {
				toggleToggle(t, visible);
			}
		} else {
			toggleToggle(toggle, visible);
		}
		toggleMainToggle();
	}

	function toggleToggle(toggle, visible)
	{
		toggle.setAttribute('aria-pressed', String(visible));
		toggle.querySelector('span').textContent = visible ? 'Skrýt kódy' : 'Zobrazit kódy';
		toggle.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
	}

	function toggleMainToggle() {
		let allHidden = Array.from(codes).every(c => c.textContent === c.dataset.mask);
		toggleToggle(mainToggle, !allHidden);
	}

	for (const toggle of toggles) {
		toggle.addEventListener('click', async () => {
			errorMessage.textContent = '';
			errorMessage.classList.add('d-none');
			if (toggle.getAttribute('aria-pressed') === 'true') {
				showCodes(toggle, null);
				return;
			}
			toggle.disabled = true;
			pending = new AbortController();
			try {
				const response = await fetch(toggle.dataset.url, {
					method: 'POST',
					headers: {'X-Requested-With': 'XMLHttpRequest'},
					cache: 'no-store',
					signal: pending.signal,
				});
				if (!response.ok) throw new Error();
				showCodes(toggle, await response.json());
			} catch (error) {
				if (error.name !== 'AbortError') {
					errorMessage.textContent = 'Chyba!';
					errorMessage.classList.remove('d-none');
				}
			} finally {
				toggle.disabled = false;
			}
		});
	}

	let visibilityTimer;
	document.addEventListener('visibilitychange', () => {
		clearTimeout(visibilityTimer);
		if (document.hidden) {
			visibilityTimer = setTimeout(() => showCodes(null, null), 3000);
		}
	});

	window.addEventListener('pagehide', () => {
		pending?.abort();
		showCodes(null, null);
	});
})();
