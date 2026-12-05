'use strict';

{
	const indicator = document.querySelector('#pull-refresh');
	let start;
	let ready = false;
	const reset = () => {
		start = null;
		ready = false;
		indicator.hidden = true;
	};
	document.addEventListener('touchstart', event => {
		reset();
		if (window.scrollY > 0 || event.touches.length !== 1 || document.querySelector('.modal.show, .dropdown-menu.show')
			|| event.target.closest('header, a, button, input, textarea, select, [contenteditable]')) return;
		start = event.touches[0];
	}, { passive: true });

	document.addEventListener('touchmove', event => {
		if (!start) return;
		const touch = event.touches[0];
		const distance = touch.clientY - start.clientY;
		if (event.touches.length !== 1 || window.scrollY > 0 || distance < 0
			|| Math.abs(touch.clientX - start.clientX) > distance) {
			reset();
			return;
		}
		if (distance < 12 && indicator.hidden) return;
		if (event.cancelable) event.preventDefault();
		ready = distance >= 80;
		indicator.hidden = false;
		indicator.textContent = ready ? 'Uvolněním obnovíte přehled' : 'Tažením dolů obnovíte přehled';
	}, { passive: false });

	document.addEventListener('touchcancel', reset);
	document.addEventListener('touchend', () => {
		const refresh = ready;
		reset();
		if (refresh) window.location.reload();
	});
}
