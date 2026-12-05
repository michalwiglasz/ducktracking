'use strict';

(function() {
	let touchStart;

	document.addEventListener('touchstart', event => {
		const touch = event.changedTouches[0];
		touchStart = { x: touch.clientX, y: touch.clientY };
	}, { passive: true });

	document.addEventListener('touchend', event => {
		const touch = event.changedTouches[0];
		if (!touchStart || Math.hypot(touch.clientX - touchStart.x, touch.clientY - touchStart.y) > 10) return;

		const card = event.target.closest('[data-shipment-card]');
		if (!card || !card.dataset.shipmentCard || event.target.closest('a, button, input, select, textarea, form, [data-bs-toggle]')) return;
		window.location.assign(card.dataset.shipmentCard);
	});
})();
