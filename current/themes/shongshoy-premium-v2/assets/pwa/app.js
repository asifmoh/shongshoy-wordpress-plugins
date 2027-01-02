(() => {
	'use strict';

	const config = window.shongshoyPwa;
	if (!config) return;

	const root = document.documentElement;
	const mode = window.matchMedia('(display-mode: standalone), (display-mode: window-controls-overlay), (display-mode: minimal-ui)');
	const isApp = () => Boolean(config.preview || navigator.standalone || mode.matches);
	const installButtons = Array.from(document.querySelectorAll('[data-ss-pwa-install]')).filter(button => !button.closest('footer'));
	const installWidgets = new Set(installButtons.map(button => button.closest('.ss-pwa-install') || button));
	const drawer = document.getElementById('ss-pwa-drawer');
	const message = document.getElementById('ss-pwa-message');
	const texts = document.querySelector('[data-ss-pwa-messages]')?.dataset;
	let installEvent;
	let appInstalled = false;

	function watchFeed(home) {
		const pager = home.querySelector('.ss-app-pager');
		const list = home.querySelector('.ss-pwa-latest');
		if (!pager || !list || !window.fetch) return;
		const button = pager.querySelector('button');
		const status = pager.querySelector('.ss-app-status');
		const more = button.textContent;
		const language = document.documentElement.lang.split('-')[0];
		const label = (bn, en, de, ar) => ({bn, en, de, ar}[language] || en);
		const arrow = list.querySelector('.ss-pwa-icon');
		const seen = new Set([...list.children].map(li => Number(li.dataset.postId)));
		seen.add(Number(pager.dataset.pick));
		let cursor = pager.dataset.next, busy = false, failed = false, observer;
		function card(item, url) {
			const li = document.createElement('li');
			li.dataset.postId = item.id;
			const link = document.createElement('a');
			link.href = url.href;
			if (item.image && /^(https?:\/\/|\/(?!\/))/i.test(item.image)) {
				const frame = document.createElement('span');
				frame.className = 'ss-app-image';
				frame.setAttribute('aria-hidden', 'true');
				const image = document.createElement('img');
				image.loading = 'lazy';
				image.decoding = 'async';
				image.alt = '';
				image.addEventListener('error', () => frame.remove(), {once:true});
				image.src = item.image;
				frame.append(image);
				link.append(frame);
			}
			const body = document.createElement('span');
			const time = document.createElement('time');
			time.className = 'ss-pwa-meta';
			time.dateTime = item.iso;
			time.textContent = item.date;
			const title = document.createElement('strong');
			title.textContent = item.title;
			body.append(time,title);
			link.append(body);
			if (arrow) link.append(arrow.cloneNode(true));
			li.append(link);
			return li;
		}
		async function load(manual) {
			if (!cursor || busy || !isApp() || (failed && !manual)) return;
			busy = true;
			observer?.unobserve(pager);
			button.setAttribute('aria-disabled','true');
			list.setAttribute('aria-busy','true');
			pager.removeAttribute('data-success');
			status.textContent = '';
			button.textContent = label('লোড হচ্ছে…', 'Loading…', 'Wird geladen…', 'جارٍ التحميل…');
			const job = new AbortController();
			const timeout = setTimeout(() => job.abort(), 15000);
			try {
				const url = new URL(pager.dataset.feed, location.href);
				if (url.origin !== location.origin) throw Error();
				url.searchParams.set('before_post',cursor);
				url.searchParams.set('skip_pick',pager.dataset.pick);
				const response = await fetch(url, {signal:job.signal,credentials:'omit',cache:'no-store',redirect:'error',headers:{Accept:'application/json'}});
				if (!response.ok) throw Error();
				const {success,data} = await response.json();
				if (!success || !Array.isArray(data?.items) || data.items.length > 10 || data.language !== pager.dataset.language ||
					typeof data.next !== 'string' || (data.next && (!/^\d{14}-\d+$/.test(data.next) || data.next === cursor))) throw Error();
				const rows = new Map();
				for (const item of data.items) {
					if (!Number.isSafeInteger(item.id) || item.id < 1 || !item.url || typeof item.title !== 'string') throw Error();
					if (seen.has(item.id)) continue;
					const target = new URL(item.url, location.href);
					if (target.origin === location.origin) rows.set(item.id,card(item,target));
				}
				if (!rows.size && data.next) throw Error();
				if (data.next) {
					const [date, id] = data.next.split('-');
					const [last, prev] = cursor.split('-');
					if (date > last || (date === last && Number(id) >= Number(prev))) throw Error();
				}
				const focus = manual && document.activeElement === button;
				list.append(...rows.values());
				for (const id of rows.keys()) seen.add(id);
				cursor = data.next;
				failed = false;
				if (cursor) pager.setAttribute('data-success', '');
				button.hidden = !cursor;
				button.textContent = more;
				status.textContent = cursor ? label('আরও লেখা যোগ হয়েছে', 'More articles loaded', 'Weitere Artikel geladen', 'حُمّلت مقالات إضافية') : label('সব লেখা দেখানো হয়েছে', 'All articles shown', 'Alle Artikel angezeigt', 'عُرضت جميع المقالات');
				if (focus && rows.size) rows.values().next().value.querySelector('a').focus({preventScroll:true});
			} catch {
				failed = true;
				button.textContent = label('আবার চেষ্টা করুন', 'Try again', 'Erneut versuchen', 'حاول مجددًا');
				status.textContent = label('আরও লেখা আনা যায়নি। সংযোগ পরীক্ষা করুন।', 'Could not load articles. Check your connection.', 'Artikel konnten nicht geladen werden. Prüfen Sie Ihre Verbindung.', 'تعذّر تحميل المقالات. تحقّق من الاتصال بالإنترنت.');
			} finally {
				clearTimeout(timeout);
				list.removeAttribute('aria-busy');
				button.removeAttribute('aria-disabled');
				busy = false;
				if (cursor && !failed) observer?.observe(pager);
			}
		}
		button.addEventListener('click', () => load(true));
		window.addEventListener('online', () => { if (failed) load(true); });
		if ('IntersectionObserver' in window) {
			observer = new IntersectionObserver(entries => {
				if (entries.some(entry => entry.isIntersecting)) load(false);
			}, {rootMargin:'0px 0px 320px 0px'});
			observer.observe(pager);
		}
	}

	function showAppHome(home) {
		if (!home || home.dataset.ready) return;
		home.dataset.ready = 'true';
		watchFeed(home);
		for (const holder of home.querySelectorAll('template[data-ss-app-cover]')) {
			const picture = holder.content.cloneNode(true);
			const image = picture.querySelector('img');
			if (image && holder.closest('.ss-pwa-feature')) {
				image.loading = 'eager';
				image.fetchPriority = 'high';
			}
			image?.addEventListener('error', () => image.closest('.ss-app-image')?.remove(), {once:true});
			holder.replaceWith(picture);
		}
		// Reuse the current language's published section names and archive links.
		const topics = home.querySelector('.ss-app-topics');
		if (!topics) return;
		const seen = new Set();
		for (const heading of document.querySelectorAll('.sshp-section-heading h2')) {
			const link = heading.closest('section')?.querySelector('.sshp-more a');
			const title = heading.textContent.trim();
			if (!link || !title || link.origin !== location.origin || seen.has(link.href)) continue;
			seen.add(link.href);
			const anchor = document.createElement('a');
			anchor.href = link.href;
			anchor.textContent = title;
			topics.append(anchor);
		}
		topics.hidden = !topics.childElementCount;
	}

	function refreshMode() {
		const installedMode = isApp();
		root.classList.toggle('ss-pwa-mode', installedMode);
		if (installedMode) showAppHome(document.querySelector('.ss-pwa-home'));
		for (const widget of installWidgets) {
			widget.hidden = installedMode || appInstalled || !window.isSecureContext;
		}
		if (!installedMode && drawer?.open) drawer.close();
	}
	refreshMode();
	mode.addEventListener?.('change', refreshMode);

	if (!config.customizer && !config.preview && 'serviceWorker' in navigator && window.isSecureContext) {
		const register = async () => {
			try {
				const registration = await navigator.serviceWorker.getRegistration(config.scope);
				const existing = registration?.active || registration?.installing || registration?.waiting;
				if (existing && existing.scriptURL !== config.worker) return;
				await navigator.serviceWorker.register(config.worker, {scope: config.scope, updateViaCache:'none'});
			} catch { /* Continue without offline mode. */ }
		};
		if (document.readyState === 'complete') register();
		else window.addEventListener('load', register, { once: true });
	}

	if (installButtons.length && !config.customizer) {
		window.addEventListener('beforeinstallprompt', event => {
			if (isApp()) return;
			event.preventDefault();
			installEvent = event;
			refreshMode();
		});
		window.addEventListener('appinstalled', () => {
			installEvent = undefined;
			appInstalled = true;
			refreshMode();
		});
	}

	function showMessage(title, text) {
		if (!message || typeof message.showModal !== 'function') return;
		message.querySelector('h2').textContent = title;
		message.querySelector('p').textContent = text;
		if (!message.open) message.showModal();
	}

	async function installApp() {
		if (config.customizer) {
			showMessage(texts.installTitle, document.documentElement.lang.startsWith('bn') ? 'লাইভ প্রিভিউতে অ্যাপ ইনস্টল বন্ধ আছে।' : 'App installation is disabled in Live Preview.');
			return;
		}
		if (installEvent) {
			const prompt = installEvent;
			installEvent = undefined;
			try {
				await prompt.prompt();
				return;
			} catch (_) {
				// The browser's own install menu remains available.
			}
		}
		if (!texts) return;
		const appleMobile = /iPhone|iPad|iPod/.test(navigator.userAgent) ||
			(navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
		const safariMac = /Mac/.test(navigator.platform) && /^((?!chrome|android|edg).)*safari/i.test(navigator.userAgent);
		showMessage(texts.installTitle, appleMobile ? texts.appleMobile : safariMac ? texts.appleDesktop : texts.browser);
	}
	installButtons.forEach(button => button.addEventListener('click', installApp));

	for (const dialog of [drawer, message]) {
		if (!dialog) continue;
		dialog.querySelector('[data-ss-pwa-close]')?.addEventListener('click', () => dialog.close());
		dialog.addEventListener('click', event => {
			if (event.target !== dialog) return;
			const bounds = dialog.getBoundingClientRect();
			if (event.clientX < bounds.left || event.clientX > bounds.right ||
				event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
		});
	}

	const darkButton = drawer?.querySelector('[data-ss-pwa-dark]');
	const darkToggle = document.querySelector('[data-ss-dark-toggle]');
	if (darkButton && darkToggle) {
		const syncDarkButton = () => darkButton.setAttribute('aria-pressed', String(root.classList.contains('ss-dark-mode')));
		darkButton.closest('li').hidden = false;
		root.classList.add('ss-pwa-dark-ready');
		syncDarkButton();
		darkButton.addEventListener('click', () => darkToggle.click());
		new MutationObserver(syncDarkButton).observe(root, { attributes: true, attributeFilter: ['class'] });
	}

	const drawerTriggers = Array.from(document.querySelectorAll('[data-ss-pwa-open]'));
	let drawerOpener;
	function openDrawer(event) {
		if (!isApp() || !drawer || drawer.open || typeof drawer.showModal !== 'function'
			|| root.classList.contains('ss-pwa-chat-active')) return;
		drawerOpener = event?.currentTarget || drawerTriggers[0];
		drawer.showModal();
		drawerTriggers.forEach(button => button.setAttribute('aria-expanded', 'true'));
		if (drawerOpener?.hasAttribute('data-ss-pwa-footer-menu')) {
			drawer.querySelector('.ss-pwa-drawer-footer a')?.focus();
		}
	}
	drawerTriggers.forEach(button => button.addEventListener('click', openDrawer));
	drawer?.addEventListener('close', () => {
		drawerTriggers.forEach(button => button.setAttribute('aria-expanded', 'false'));
		if (isApp()) drawerOpener?.focus({ preventScroll: true });
	});

	let touch;
	document.addEventListener('touchstart', event => {
		touch = undefined;
		if (!isApp() || !drawer || message?.open || event.touches.length !== 1) return;
		if (event.target.closest('input, textarea, select, [contenteditable], #shongshoy-ai-root')) return;
		const start = event.touches[0];
		const onEdge = start.clientX >= document.documentElement.clientWidth - 55;
		if ((!drawer.open && onEdge) || (drawer.open && drawer.contains(event.target))) {
			touch = { x: start.clientX, y: start.clientY, closing: drawer.open };
		}
	}, { passive: true });
	document.addEventListener('touchend', event => {
		if (!touch || event.changedTouches.length !== 1) return;
		const end = event.changedTouches[0];
		const dx = end.clientX - touch.x;
		const dy = end.clientY - touch.y;
		if (Math.abs(dx) >= 70 && Math.abs(dx) > Math.abs(dy) * 1.6) {
			if (touch.closing && dx > 0) drawer.close();
			if (!touch.closing && dx < 0) openDrawer();
		}
		touch = undefined;
	}, { passive: true });
	document.addEventListener('touchcancel', () => { touch = undefined; }, { passive: true });

	const ai = document.querySelector('[data-ss-pwa-ai]');
	const chat = document.getElementById('shongshoy-ai-root');
	const launcher = chat?.querySelector('.shai-launcher');
	const panel = chat?.querySelector('#shai-chat-panel');
	const closeChat = chat?.querySelector('.shai-close:not(.shai-new-chat)');
	const viewport = window.visualViewport;

	if (ai && launcher && panel && closeChat && typeof HTMLDialogElement !== 'undefined') {
		const screen = document.createElement('dialog');
		screen.className = 'ss-pwa-chat-screen';
		screen.setAttribute('aria-labelledby', 'shai-chat-title');
		const originalPosition = document.createComment('Shongshoy AI widget');
		chat.before(originalPosition);
		document.body.append(screen);

		const historyKey = 'shongshoyPwaChat';
		let leavingPage = false;

		function updateChatViewport() {
			if (!screen.open || !viewport) return;
			screen.style.setProperty('--ss-pwa-chat-top', viewport.offsetTop + 'px');
			screen.style.setProperty('--ss-pwa-chat-height', viewport.height + 'px');
			screen.classList.toggle('ss-pwa-chat-compact', viewport.height < 500);
		}

		function syncChat() {
			ai.setAttribute('aria-pressed', String(!panel.hidden));
			if (isApp() && !panel.hidden && !screen.open) {
				screen.append(chat);
				screen.showModal();
				root.classList.add('ss-pwa-chat-active');
				updateChatViewport();
				if (!history.state?.[historyKey]) history.pushState({ ...history.state, [historyKey]: true }, '');
				closeChat.focus({ preventScroll: true });
			} else if ((!isApp() || panel.hidden) && screen.open) {
				screen.close();
				originalPosition.after(chat);
				root.classList.remove('ss-pwa-chat-active');
				if (!leavingPage) {
					if (isApp()) ai.focus({ preventScroll: true });
					if (history.state?.[historyKey]) history.back();
				}
			}
		}

		root.classList.add('ss-pwa-ai-ready');
		ai.setAttribute('aria-controls', panel.id);
		new MutationObserver(syncChat).observe(panel, { attributes: true, attributeFilter: ['hidden'] });
		syncChat();
		mode.addEventListener?.('change', syncChat);
		screen.addEventListener('cancel', event => {
			event.preventDefault();
			if (!panel.hidden) closeChat.click();
		});
		viewport?.addEventListener('resize', updateChatViewport);
		viewport?.addEventListener('scroll', updateChatViewport);
		window.addEventListener('pagehide', () => { leavingPage = true; });
		window.addEventListener('pageshow', event => {
			leavingPage = false;
			if (event.persisted) syncChat();
		});
		window.addEventListener('popstate', () => {
			if (!isApp()) return;
			if (history.state?.[historyKey] && panel.hidden) launcher.click();
			else if (!history.state?.[historyKey] && screen.open) closeChat.click();
		});
	}

	ai?.addEventListener('click', () => {
		if (!texts) return;
		if (!navigator.onLine && (!panel || panel.hidden)) showMessage(texts.aiTitle, texts.aiOffline);
		else if (launcher) launcher.click();
		else showMessage(texts.aiTitle, texts.aiUnavailable);
	});

	const tabs = document.querySelector('.ss-pwa-tabs');
	if (tabs && typeof ResizeObserver !== 'undefined') {
		const resizeTabs = () => {
			const height = tabs.getBoundingClientRect().height;
			if (isApp() && height) {
				const bottom = parseFloat(window.getComputedStyle(tabs).bottom) || 0;
				root.style.setProperty('--ss-pwa-tab-space', Math.ceil(height + bottom + 12) + 'px');
			}
		};
		new ResizeObserver(resizeTabs).observe(tabs);
		resizeTabs();
	}
})();

(() => {
	'use strict';
	const badge = document.querySelector('.ss-network');
	function updateNetwork() { if (badge) badge.hidden = navigator.onLine; }
	updateNetwork();
	window.addEventListener('offline', updateNetwork);
	window.addEventListener('online', updateNetwork);
	const library = document.querySelector('[data-ss-library]');
	if (!library || !navigator.serviceWorker) return;
	const status = library.querySelector('p');
	const list = library.querySelector('ul');
	const clear = library.querySelector('[data-clear]');
	let serial = 0;
	function request(remove = false) {
		const id = ++serial;
		const worker = navigator.serviceWorker.controller;
		if (!worker) return;
		const channel = new MessageChannel();
		const timeout = setTimeout(() => finish(null), 4000);
		function finish(data) {
			clearTimeout(timeout);
			channel.port1.close();
			if (serial !== id) return;
			clear.disabled = false;
			list.replaceChildren();
			status.textContent = '';
			if (Array.isArray(data)) {
				for (const item of data) {
					try {
						const url = new URL(item.url);
						if (url.origin !== location.origin) continue;
						const anchor = document.createElement('a');
						anchor.href = url.href;
						anchor.textContent = decodeURIComponent(item.title);
						const row = document.createElement('li');
						row.append(anchor);
						list.append(row);
					} catch { /* Skip malformed cached metadata. */ }
				}
			}
			clear.hidden = !list.childElementCount;
			if (clear.hidden) status.textContent = data ? status.dataset.empty : status.dataset.error;
		}
		channel.port1.onmessage = event => finish(event.data);
		worker.postMessage({ type: remove ? 'SHONGSHOY_PWA_CLEAR' : 'SHONGSHOY_PWA_RECENT_PAGES' }, [channel.port2]);
	}
	function sync() { library.hidden = !navigator.serviceWorker.controller; }
	sync();
	navigator.serviceWorker.addEventListener('controllerchange', sync);
	library.addEventListener('toggle', () => { if (library.open) request(); });
	clear.addEventListener('click', () => {
		if (!window.confirm(clear.textContent + '?')) return;
		clear.disabled = true;
		request(true);
	});
})();
