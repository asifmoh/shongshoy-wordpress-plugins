(() => {
	'use strict';
	const container = document.getElementById('ss-pwa-offline-recent');
	const worker = navigator.serviceWorker?.controller;
	if (!worker || !container) return;

	const channel = new MessageChannel();
	const timeout = setTimeout(() => channel.port1.close(), 2500);
	channel.port1.onmessage = event => {
		clearTimeout(timeout);
		channel.port1.close();
		const list = container.querySelector('ul');
		for (const item of event.data || []) {
			try {
				const url = new URL(item.url);
				if (url.origin !== location.origin) continue;
				const link = document.createElement('a');
				link.href = url.href;
				link.textContent = decodeURIComponent(item.title);
				const row = document.createElement('li');
				row.append(link);
				list.append(row);
			} catch (_) {
				// Ignore incomplete cache metadata.
			}
		}
		container.hidden = !list.children.length;
	};
	worker.postMessage({ type: 'SHONGSHOY_PWA_RECENT_PAGES' }, [channel.port2]);
})();
