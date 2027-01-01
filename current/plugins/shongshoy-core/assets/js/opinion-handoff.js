(function () {
	'use strict';

	const form = document.querySelector('[data-ss-core-opinion-form]');
	if (!form) {
		return;
	}
	const status = form.querySelector('[data-ss-core-opinion-status]');
	const singleBatch = form.querySelector('[data-ss-core-opinion-single]');
	const key = 'shongshoy-core-opinion-single-batch';
	try {
		singleBatch.checked = sessionStorage.getItem(key) === '1';
		singleBatch.addEventListener('change', () => sessionStorage.setItem(key, singleBatch.checked ? '1' : '0'));
	} catch {
		// The checkbox remains usable without session storage.
	}

	let running = false;
	form.addEventListener('submit', async (event) => {
		if (running) {
			event.preventDefault();
			return;
		}
		if (!event.submitter?.hasAttribute('data-ss-core-sequence') || singleBatch.checked) {
			return;
		}
		event.preventDefault();
		running = true;
		const controls = Array.from(form.querySelectorAll('button:enabled'));
		const body = new URLSearchParams(new FormData(form));
		body.set('operation', 'reconcile');
		body.set('ss_core_sequence', '1');
		controls.forEach((button) => { button.disabled = true; });
		status.textContent = 'Starting the next Opinion batch…';

		try {
			while (true) {
				const response = await fetch(form.action, { method: 'POST', credentials: 'same-origin', body });
				const result = await response.json().catch(() => null);
				if (!response.ok || !result?.success) {
					throw new Error(result?.data?.message || `WordPress returned an unexpected response (HTTP ${response.status}).`);
				}
				status.textContent = result.data.message;
				if (result.data.next !== 'reconcile') {
					window.location.reload();
					break;
				}
				await new Promise((resolve) => window.setTimeout(resolve, 1200));
			}
		} catch (error) {
			status.textContent = `${error.message} Reload this page to resume from the last saved checkpoint.`;
		} finally {
			running = false;
			controls.forEach((button) => { button.disabled = false; });
		}
	});
}());
