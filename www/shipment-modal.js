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
		const {action, description, reference, carrierIcon, carrierLabel, url} = event.relatedTarget.dataset;
		modal.querySelector('.modal-title').textContent = titles[action];
		modal.querySelector('[data-description]').textContent = description;
		modal.querySelector('[data-reference]').textContent = reference;
		const icon = modal.querySelector('[data-carrier-icon]');
		icon.src = carrierIcon;
		icon.alt = carrierLabel;
		icon.title = carrierLabel;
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
			const pin = document.createElement('div');
			pin.className = 'd-flex flex-wrap justify-content-center gap-1 font-monospace fw-semibold fs-4';
			pin.setAttribute('aria-hidden', 'true');
			for (const character of code) {
				const tile = document.createElement('span');
				tile.className = character === ' ' ? 'px-1' : 'bg-body-tertiary border rounded px-2 py-1';
				tile.textContent = character;
				pin.append(tile);
			}
			const readable = document.createElement('span');
			readable.className = 'visually-hidden';
			readable.textContent = 'Výdejní kód: ' + code;
			result.replaceChildren(qr, pin, readable);
		} catch {
			if (!controller.signal.aborted) result.textContent = 'QR kód se nepodařilo načíst. Zavřete okno a zkuste to znovu.';
		}
	});
	modal.addEventListener('hide.bs.modal', clear);
	window.addEventListener('pagehide', clear);
})();
