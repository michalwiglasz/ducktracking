'use strict';

(() => {
	const modal = document.getElementById('shipment-modal');
	if (!modal) {
		return;
	}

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
		const fallback = modal.querySelector('[data-carrier-fallback]');
		icon.hidden = !carrierIcon;
		fallback.hidden = Boolean(carrierIcon);
		if (carrierIcon) {
			icon.src = carrierIcon;
			icon.alt = carrierLabel;
			icon.title = carrierLabel;
		} else {
			icon.removeAttribute('src');
			fallback.setAttribute('aria-label', carrierLabel);
			fallback.title = carrierLabel;
		}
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
			const qr = document.createElement('div');
			qr.classList.add('qr-code-wrapper');
			qr.innerHTML = image;
			const pin = document.createElement('div');
			pin.className = 'd-flex flex-wrap justify-content-center gap-1 font-monospace fw-semibold';
			pin.style.letterSpacing = '0.3em';
			pin.style.fontSize = '3rem';
			pin.setAttribute('aria-hidden', 'true');
			pin.textContent = code;
			const label = document.createElement('span');
			label.className = 'visually-hidden';
			label.textContent = 'Výdejní kód: ';
			pin.insertAdjacentElement('afterbegin', label);
			result.replaceChildren(qr, pin);
		} catch {
			if (!controller.signal.aborted) result.textContent = 'QR kód se nepodařilo načíst. Zavřete okno a zkuste to znovu.';
		}
	});
	modal.addEventListener('hide.bs.modal', clear);
	window.addEventListener('pagehide', clear);
})();
