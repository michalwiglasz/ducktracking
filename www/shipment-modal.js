'use strict';

(() => {
	const modal = document.getElementById('shipment-modal');
	const form = modal.querySelector('form');
	const result = modal.querySelector('[data-result]');
	const titles = {qr: 'Výdejní QR kód', receive: 'Potvrdit doručení?', delete: 'Smazat zásilku?'};
	let pending;

	function clear() {
		pending?.abort();
		result.replaceChildren();
		form.removeAttribute('action');
		for (const button of form.querySelectorAll('[data-confirm]')) {
			button.hidden = button.disabled = true;
		}
	}

	modal.addEventListener('show.bs.modal', async event => {
		clear();
		const {action, description, url} = event.relatedTarget.dataset;
		modal.querySelector('.modal-title').textContent = titles[action];
		modal.querySelector('[data-description]').textContent = description;
		if (action !== 'qr') {
			form.action = url;
			const button = form.querySelector('[data-confirm="' + action + '"]');
			button.hidden = button.disabled = false;
			return;
		}

		const controller = new AbortController();
		pending = controller;
		result.textContent = 'Načítání QR kódu…';
		try {
			const response = await fetch(url, {
				method: 'POST',
				body: new URLSearchParams({csrf: form.elements.csrf.value}),
				headers: {'X-Requested-With': 'XMLHttpRequest'},
				cache: 'no-store',
				signal: controller.signal,
			});
			if (!response.ok) throw new Error();
			const {image, code} = await response.json();
			if (controller.signal.aborted) return;
			const qr = document.createElement('img');
			qr.src = image;
			qr.alt = 'QR kód pro vyzvednutí';
			qr.className = 'img-fluid';
			const pin = document.createElement('pre');
			pin.className = 'fs-4 text-break mb-0';
			pin.style.whiteSpace = 'pre-wrap';
			pin.textContent = code;
			result.replaceChildren(qr, pin);
		} catch {
			if (!controller.signal.aborted) result.textContent = 'QR kód se nepodařilo načíst. Zavřete okno a zkuste to znovu.';
		}
	});
	modal.addEventListener('hide.bs.modal', clear);
	window.addEventListener('pagehide', clear);
})();
