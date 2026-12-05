document.getElementById('delete-mailbox').addEventListener('show.bs.modal', event => {
	const modal = event.currentTarget;
	const trigger = event.relatedTarget;
	const submit = modal.querySelector('[type="submit"]');
	submit.disabled = !trigger?.dataset.url;
	modal.querySelector('[data-mailbox-label]').textContent = trigger?.dataset.label ?? '';
	if (!submit.disabled) {
		modal.querySelector('form').action = trigger.dataset.url;
	}
});
