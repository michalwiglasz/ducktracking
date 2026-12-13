'use strict';

(function() {
	const toggles = document.querySelectorAll('[data-action="toggle-codes"]');
	const mainToggle = document.querySelector('[data-action="toggle-codes"]:not([data-shipment-id])');
	const codes = document.querySelectorAll('[data-action="code-target"][data-shipment-id]');
	let pending;

	if (!toggles || toggles.length === 0) {
		return;
	}

	function showCodes(toggle, values) {
		const visible = values !== null;
		const shipmentId = toggle?.dataset?.shipmentId ?? null;
		for (const element of codes) {
			if (shipmentId === null || element.dataset.shipmentId === shipmentId) {
				element.textContent = !visible ? element.dataset.mask : (values[element.dataset.shipmentId] ?? '');
				element.classList.remove('text-danger');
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
		//if (!mainToggle) return;
		let allHidden = Array.from(codes).every(c => c.textContent === c.dataset.mask);
		toggleToggle(mainToggle, !allHidden);
	}

	for (const toggle of toggles) {
		toggle.addEventListener('click', async () => {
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
					const errorPopover = new bootstrap.Popover(toggle, {
						template: '<div class="popover popover-danger" role="tooltip"><div class="popover-arrow border-danger"></div><h3 class="popover-header"></h3><div class="popover-body"></div></div>',
						content: 'Chyba při načítání kódu',
						placement: 'bottom',
						trigger: 'focus',
					});
					errorPopover.show();
					toggle.addEventListener('hidden.bs.popover', () => errorPopover.dispose(), { once: true });
					toggle.addEventListener('click', () => errorPopover.dispose(), { once: true });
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
