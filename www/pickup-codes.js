'use strict';

const toggle = document.getElementById('toggle-codes');
const codes = document.querySelectorAll('[data-pickup-code]');
const errorMessage = document.getElementById('codes-error');
let pending;

function showCodes(values) {
	for (const element of codes) {
		element.textContent = values === null ? element.dataset.mask : (values[element.dataset.pickupCode] ?? '');
	}
	const visible = values !== null;
	toggle.setAttribute('aria-pressed', String(visible));
	toggle.querySelector('span').textContent = visible ? 'Skrýt kódy' : 'Zobrazit kódy';
	toggle.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
}

toggle.addEventListener('click', async () => {
	errorMessage.textContent = '';
	if (toggle.getAttribute('aria-pressed') === 'true') {
		showCodes(null);
		return;
	}
	toggle.disabled = true;
	pending = new AbortController();
	try {
		const response = await fetch(toggle.dataset.url, {
			method: 'POST',
			body: new URLSearchParams({csrf: toggle.dataset.csrf}),
			headers: {'X-Requested-With': 'XMLHttpRequest'},
			cache: 'no-store',
			signal: pending.signal,
		});
		if (!response.ok) throw new Error();
		showCodes(await response.json());
	} catch (error) {
		if (error.name !== 'AbortError') errorMessage.textContent = 'Kódy se nepodařilo načíst. Zkuste to znovu.';
	} finally {
		toggle.disabled = false;
	}
});
window.addEventListener('pagehide', () => {
	pending?.abort();
	showCodes(null);
});
