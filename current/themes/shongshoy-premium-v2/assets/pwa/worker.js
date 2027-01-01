/* global SHONGSHOY_PWA */
'use strict';

const settings = SHONGSHOY_PWA;
const scope = new URL(settings.base);
const prefix = 'shongshoy-theme-pwa:' + encodeURIComponent(scope.pathname) + ':';
const names = {
	shell: prefix + 'shell:' + settings.version,
	pages: prefix + 'pages:' + settings.version,
	static: prefix + 'static:' + settings.version,
	images: prefix + 'images:2'
};
const maxAge = 7 * 24 * 60 * 60 * 1000;
const trackingParameter = /^(utm_(source|medium|campaign|term|content|id)|gclid|dclid|fbclid|msclkid|mc_cid|mc_eid)$/i;
const trustedImageHosts = new Set(settings.imageHosts);
const shellURLs = new Set(settings.assets);
const staleableAssetKinds = new Set(['script', 'style', 'font']);

self.addEventListener('install', event => {
	event.waitUntil((async () => {
		const cache = await caches.open(names.shell);
		await cache.add(new Request(settings.offline, { cache: 'reload', credentials: 'omit' }));
		await Promise.allSettled(settings.assets.map(url => cache.add(new Request(url, { cache: 'reload' }))));
		await self.skipWaiting();
	})());
});

self.addEventListener('activate', event => {
	event.waitUntil((async () => {
		try {
			await retireShells();
		} catch (_) {
			// A storage error must not prevent the new worker from activating.
		}
		await self.clients.claim();
		// Prime the actual public launch page even if the user's first visit preceded registration.
		try {
			const request = new Request(settings.base, { credentials: 'omit' });
			const cache = await caches.open(names.pages);
			// A browser can start the app before the network response comes back.
			const response = await fetch(request, { cache: 'no-cache', signal: AbortSignal.timeout?.(4000) });
			await storePublicPage(cache, scope.href, response);
		} catch (_) {
			// The offline shell stays available without a launch-page response.
		}
	})());
});

async function retireShells() {
	const live = new Set(Object.values(names));
	const stale = (await caches.keys()).filter(key => key.startsWith(prefix) && !live.has(key));
	await Promise.allSettled(stale.map(name => caches.delete(name)));
}

function pageKey(url) {
	if (url.origin !== scope.origin || !url.pathname.startsWith(scope.pathname)) return null;
	const relative = url.pathname.slice(scope.pathname.length);
	if (/^(wp-admin|wp-json|feed|embed)(\/|$)|^wp-(login|cron|comments-post)\.php$|^xmlrpc\.php$|\/(feed|embed)\/?$/i.test(relative)) return null;
	const key = new URL(url.href);
	key.hash = '';
	for (const name of Array.from(key.searchParams.keys())) {
		if (!trackingParameter.test(name)) return null;
		key.searchParams.delete(name);
	}
	return key.href;
}

function safeImage(url) {
	if (trustedImageHosts.has(url.hostname)) return true;
	// Only cache Jetpack proxy URLs whose source is a host this site already trusts.
	return /^i[0-3]\.wp\.com$/i.test(url.hostname) &&
		trustedImageHosts.has(url.pathname.split('/')[1]?.toLowerCase());
}

function assetCache(request, url) {
	if (shellURLs.has(url.href)) return names.shell;
	if (request.destination === 'font' && url.origin === 'https://assets.shongshoy.com' && !url.search &&
		/^\/Fonts\/(?:tiro-bangla-bengali-400-(?:normal|italic)|Li%20Shobuj%20Nolua%20Unicode)\.woff2$/.test(url.pathname)) return names.static;
	if (url.search && [...url.searchParams.keys()].some(key => key !== 'ver')) return null;
	if (!/\.(?:avif|gif|webp|jpe?g|png|svg|ico|woff2?|css|js)$/i.test(url.pathname)) return null;
	if (url.origin === scope.origin && !/\/(?:wp-includes|wp-content\/(?:uploads|themes|plugins))\//.test(url.pathname)) return null;
	if (request.destination === 'image' && safeImage(url)) return names.images;
	if (url.origin === scope.origin && staleableAssetKinds.has(request.destination)) return names.static;
	return null;
}

function canStorePage(response) {
	return response.status === 200 && !response.redirected &&
		response.headers.get('X-Shongshoy-PWA-Public') === '1' &&
		(response.headers.get('Content-Type') || '').toLowerCase().includes('text/html') &&
		!/\b(no-store|no-cache|private)\b/i.test(response.headers.get('Cache-Control') || '') &&
		!/\b(cookie|authorization)\b/i.test(response.headers.get('Vary') || '');
}

function canStoreAsset(response) {
	return !/\b(cookie|authorization)\b/i.test(response.headers.get('Vary') || '') && (
		response.status === 200 && !response.redirected &&
		!/\b(no-store|no-cache|private)\b/i.test(response.headers.get('Cache-Control') || '')
	);
}

async function trim(cache, limit, keep) {
	const entries = (await cache.keys()).filter(entry => entry.url !== keep);
	const overflow = entries.length - limit;
	if (overflow > 0) await Promise.all(entries.slice(0, overflow).map(entry => cache.delete(entry)));
}

async function storePublicPage(cache, key, response) {
	if (!canStorePage(response)) return;
	await cache.put(key, response);
	await trim(cache, 60, scope.href);
}

async function readPublicPage(cache, key) {
	const result = await cache.match(key);
	if (!result || !canStorePage(result)) return undefined;
	const stored = Date.parse(result.headers.get('Date'));
	if (!Number.isFinite(stored) || Date.now() - stored > maxAge) {
		await cache.delete(key);
		return undefined;
	}
	return result;
}

function navigate(event, key) {
	const cache = caches.open(names.pages);
	const saved = cache.then(open => readPublicPage(open, key)).catch(() => undefined);
	const online = fetch(event.request);
	event.waitUntil(online.then(async response => {
		if (canStorePage(response)) {
			const copy = response.clone();
			await storePublicPage(await cache, key, copy);
		} else if (response.status < 500) {
			await (await cache).delete(key);
		}
	}).catch(() => undefined));

	event.respondWith((async () => {
		let timer;
		try {
			const wait = new Promise(resolve => {
				timer = setTimeout(() => resolve(saved), 2800);
			});
			const response = (await Promise.race([online, wait])) || await online;
			return response.status >= 500 ? (await saved) || response : response;
		} catch (_) {
			return (await saved) || (await (await caches.open(names.shell)).match(settings.offline)) || Response.error();
		} finally {
			clearTimeout(timer);
		}
	})());
}

async function loadAsset(request, name) {
	// Only immutable/versioned assets can bypass the network for a full week.
	const cache = await caches.open(name).catch(() => null);
	if (!cache) return fetch(request);
	const previous = await cache.match(request).catch(() => null);
	const date = previous && Date.parse(previous.headers.get('Date'));
	const ttl = new URL(request.url).searchParams.has('ver') ? maxAge : 86400000;
	if (previous && (name === names.shell || Date.now() - date < ttl)) return previous;
	try {
		const response = await fetch(request);
		if (canStoreAsset(response)) {
			try {
				await cache.put(request, response.clone());
				if (name !== names.shell) await trim(cache, name === names.images ? 100 : 60);
			} catch (_) { /* Quota exhaustion must not break reading. */ }
		} else if (previous && response.status < 500) {
			await cache.delete(request).catch(() => {});
		}
		return response;
	} catch (_) {
		return previous || Response.error();
	}
}

self.addEventListener('fetch', event => {
	const request = event.request;
	if (request.method !== 'GET' || request.headers.has('Range') || request.headers.has('Authorization') || request.cache === 'no-store') return;
	const url = new URL(request.url);
	if (request.mode === 'navigate') {
		const key = pageKey(url);
		if (key) navigate(event, key);
		return;
	}
	const name = assetCache(request, url);
	if (name) event.respondWith(loadAsset(request, name));
});

self.addEventListener('message', event => {
	if (event.data?.type === 'SHONGSHOY_PWA_CLEAR' && event.ports[0]) {
		event.waitUntil(Promise.all([names.images, names.pages].map(key => caches.delete(key)))
			.then(() => event.ports[0].postMessage(true)).catch(() => event.ports[0].postMessage(false)));
		return;
	}
	if (event.data?.type !== 'SHONGSHOY_PWA_RECENT_PAGES' || !event.ports[0]) return;
	const port = event.ports[0];
	event.waitUntil((async () => {
		const cache = await caches.open(names.pages);
		const recent = [];
		for (const item of (await cache.keys()).reverse()) {
			const key = pageKey(new URL(item.url));
			if (!key || key === scope.href) continue;
			const response = await readPublicPage(cache, key);
			const title = response?.headers.get('X-Shongshoy-PWA-Title');
			if (title) recent.push({ url: key, title });
			if (recent.length === 12) break;
		}
		port.postMessage(recent);
	})().catch(() => port.postMessage([])));
});
