'use strict';

document.getElementById('copy-notice-addresses').addEventListener('click', async () => {
	const status = document.getElementById('copy-notice-status');
	const fallback = document.getElementById('notice-addresses');
	const addresses = Array.from(document.querySelectorAll('[data-notice-address]'), item => item.textContent.trim());
	const text = addresses.join('\n');

	try {
		await navigator.clipboard.writeText(text);
		fallback.hidden = true;
		status.textContent = 'Adresy zkopírovány.';
	} catch {
		status.textContent = 'Prohlížeč nepovolil kopírování. Zkopírujte označené adresy ručně.';
		fallback.value = text;
		fallback.hidden = false;
		fallback.focus();
		fallback.select();
	}
});
