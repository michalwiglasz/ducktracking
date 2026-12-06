'use strict';

{
	const indicator = document.querySelector('#pull-refresh');
	let tracking = false;
	let origin = null;
	let ready = false;
	const hide = () => {
		origin = null;
		ready = false;
		indicator.hidden = true;
		indicator.style.removeProperty('--pull');
	};
	const reset = () => {
		tracking = false;
		hide();
	};
	const anchor = touch => {
		origin = { x: touch.clientX, y: touch.clientY };
	};

	document.addEventListener('touchstart', event => {
		reset();
		if (event.touches.length !== 1 || document.querySelector('.modal.show, .dropdown-menu.show')
			|| event.target.closest('button, input, textarea, select, [contenteditable]')) return;
		tracking = true;
		if (window.scrollY <= 0) anchor(event.touches[0]);
	}, { passive: true });

	document.addEventListener('touchmove', event => {
		if (!tracking) return;
		if (event.touches.length !== 1) {
			reset();
			return;
		}
		const touch = event.touches[0];
		// While scrolled down, let the page scroll natively and measure the pull from where the top is reached.
		if (window.scrollY > 0) {
			hide();
			return;
		}
		if (!origin) {
			anchor(touch);
			return;
		}
		const distance = touch.clientY - origin.y;
		if (distance < 0) {
			hide();
			anchor(touch);
			return;
		}
		if (indicator.hidden) {
			if (distance < 12) return;
			if (Math.abs(touch.clientX - origin.x) > distance) {
				reset();
				return;
			}
		}
		ready = distance >= 80;
		indicator.hidden = false;
		indicator.textContent = ready ? 'Uvolněním obnovíte přehled' : 'Tažením dolů obnovíte přehled';
		indicator.style.setProperty('--pull', `${Math.min(distance / 2, indicator.offsetHeight)}px`);
	}, { passive: true });

	document.addEventListener('touchcancel', reset);
	document.addEventListener('touchend', () => {
		const refresh = ready;
		reset();
		if (refresh) window.location.reload();
	});
}
