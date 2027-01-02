(() => {
	'use strict';
	const root = document.documentElement;
	// The cached WebP may have expired while HTML is still at the edge.
	function repairCard(img) {
		if (!(img instanceof HTMLImageElement) || !img.closest('.sshp-page,.sj-art,.ss-pwa-home')) return;
		const original=img.dataset.sjOriginal;
		if(original && original!==img.currentSrc && /^https?:\/\//i.test(original)){
			delete img.dataset.sjOriginal;
			img.closest('picture.sj-lead')?.querySelector('source')?.remove();
			img.removeAttribute('srcset');
			img.removeAttribute('sizes');
			img.src=original;
			return;
		}
		img.hidden=true;
		img.parentElement?.classList.add('sj-cover-failed');
	}
	document.addEventListener('error', event=>repairCard(event.target), true);
	document.querySelectorAll('.sshp-page img,.sj-art img,.ss-pwa-home img').forEach(img=>{
		if(img.complete && !img.naturalWidth) repairCard(img);
	});
	const nav = document.getElementById('sj-nav');
	const toggle = document.querySelector('.sj-hamburger');
	const dark = document.querySelector('[data-ss-dark-toggle]');
	const find = document.querySelector('.sj-find');
	const language = document.querySelector('.sj-language details');
	const bengali = root.lang.startsWith('bn');
	const fmt = new Intl.NumberFormat(bengali ? 'bn' : 'en');
	const storage = {
		read(key) { try { return localStorage.getItem(key); } catch { return null; } },
		write(key,value) { try { localStorage.setItem(key,value); return true; } catch { return false; } }
	};

	if (dark) {
		const media = matchMedia('(prefers-color-scheme: dark)');
		let preference = storage.read('shongshoy-appearance');
		function paint() {
			const night = preference ? preference === 'dark' : media.matches;
			root.classList.toggle('ss-dark-mode',night);
			dark.setAttribute('aria-pressed',String(night));
		}
		paint();
		media.addEventListener?.('change',paint);
		window.addEventListener('storage',event=>{
			if (event.key && event.key !== 'shongshoy-appearance') return;
			preference = storage.read('shongshoy-appearance');
			paint();
		});
		dark.addEventListener('click', () => {
			preference = root.classList.contains('ss-dark-mode') ? 'light' : 'dark';
			paint();
			storage.write('shongshoy-appearance', preference);
		});
		dark.hidden = false;
	}

	function expand(open) {
		if (!nav || !toggle) return;
		nav.classList.toggle('sj-open', open);
		toggle.setAttribute('aria-expanded', String(open));
	}
	if (nav && toggle) {
		toggle.hidden = false;
		nav.classList.add('sj-ready');
		toggle.addEventListener('click', () => expand(!nav.classList.contains('sj-open')));
		const mobile = matchMedia('(max-width: 1020px)');
		mobile.addEventListener?.('change', () => expand(false));
		for (const [index, sub] of [...nav.querySelectorAll('.sub-menu')].entries()) {
			const link = sub.parentElement.querySelector(':scope > a');
			if (!link) continue;
			sub.id ||= 'sj-branch-' + index;
			const button = document.createElement('button');
			button.type = 'button';
			button.className = 'sj-branch';
			button.setAttribute('aria-label',link.textContent.trim());
			button.setAttribute('aria-expanded','false');
			button.setAttribute('aria-controls',sub.id);
			button.addEventListener('click', () => {
				button.setAttribute('aria-expanded', String(button.getAttribute('aria-expanded') !== 'true'));
			});
			link.after(button);
		}
		nav.addEventListener('focusout', event => {
			if (event.relatedTarget && !nav.contains(event.relatedTarget) && event.relatedTarget !== toggle) expand(false);
		});
	}
	for (const popup of [find,language]) {
		if (!popup) continue;
		popup.addEventListener('toggle', () => {
			if (!popup.open) return;
			expand(false);
			const other = popup === find ? language : find;
			if (other) other.open = false;
			if (popup === find) popup.querySelector('input[type=search]')?.focus();
		});
	}
	document.addEventListener('click', event => {
		for (const popup of [find,language]) {
			if (popup && !popup.contains(event.target)) popup.open = false;
		}
		if (!nav?.contains(event.target) && !toggle?.contains(event.target)) expand(false);
	});
	document.addEventListener('keydown', event => {
		if (event.defaultPrevented || document.querySelector('dialog[open]')) return;
		if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey && !event.target.closest('input,textarea,select,[contenteditable]') && find?.offsetWidth) {
			event.preventDefault();
			find.open = true;
			find.querySelector('input')?.focus();
			return;
		}
		if (event.key !== 'Escape') return;
		const popup = [language,find].find(item => item?.open);
		const branch = event.target.closest('#sj-nav .sub-menu')?.previousElementSibling;
		if (popup) {
			popup.open = false;
			popup.querySelector('summary').focus();
		} else if (branch?.matches('.sj-branch[aria-expanded=true]') && branch.offsetWidth) {
			branch.setAttribute('aria-expanded','false');
			branch.focus();
		} else if (nav?.classList.contains('sj-open')) {
			expand(false);
			toggle.focus();
		} else if (nav?.contains(event.target)) {
			const parent = event.target.closest('.menu-item-has-children');
			if (parent) {
				parent.classList.add('sj-dismiss');
				parent.querySelector('a')?.focus();
				const reset = () => parent.classList.remove('sj-dismiss');
				parent.addEventListener('mouseleave', reset, {once:true});
				parent.addEventListener('focusout', reset, {once:true});
			}
		}
	});

	// Use the site's existing chat. Keep its controls unchanged for desktops
	// and standalone app windows. No messages or requests originate here.
    const kbArticle=document.querySelector('.ss-kb-article > .ss-kb-content.entry-content');
    const kbTools=document.getElementById('sj-kb-tools');
    if (kbArticle && kbTools && !document.querySelector('.sj-read-tools')) {
        kbArticle.before(kbTools.content.cloneNode(true));
        kbTools.remove();
    }
	const chat = document.getElementById('shongshoy-ai-root');
	const launcher = chat?.querySelector('.shai-launcher');
	const panel = chat?.querySelector('#shai-chat-panel');
	const tools = nav?.querySelector('.sj-tools');
	if (launcher && panel && tools && toggle && find && chat.querySelector('.shai-close')) {
		const mobile = matchMedia('(max-width:1020px)');
		let opener;
		const makeButton = () => {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'sj-button sj-ai';
			btn.textContent = 'AI';
			btn.title = bengali ? 'সংশয় AI' : 'Shongshoy AI';
			btn.setAttribute('aria-label',btn.title);
			btn.setAttribute('aria-controls',panel.id);
			btn.setAttribute('aria-expanded',String(!panel.hidden));
			btn.addEventListener('click',()=>{
				opener = btn;
				expand(false);
				launcher.click();
			});
			return btn;
		};
		const slot = document.querySelector('.sj-ai-slot');
		const pocket = document.querySelector('.sj-ai-pocket');
		if (slot && pocket) {
			for (const target of [slot, pocket]) {
				const btn = makeButton();
				btn.title = slot.dataset.title;
				btn.setAttribute('aria-label', btn.title);
				btn.innerHTML = '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="m10 4 2.4 6.6L19 13l-6.6 2.4L10 22l-2.4-6.6L1 13l6.6-2.4zM19 1v7m-3.5-3.5h7"/></svg>';
				target.append(btn);
			}
			root.classList.add('sj-banner-chat');
		} else {
			find.after(makeButton());
			tools.querySelector('.sj-night')?.before(makeButton());
		}
		document.querySelector('.sj-read-tools')?.append(makeButton());
		const triggers = document.querySelectorAll('.sj-ai');
		new MutationObserver(()=>{
			for(const trigger of triggers) trigger.setAttribute('aria-expanded',String(!panel.hidden));
			if (!opener || !panel.hidden) return;
			const target = opener.offsetWidth ? opener : (mobile.matches ? toggle : launcher);
			target.focus({preventScroll:true});
			opener = null;
		}).observe(panel,{attributes:true,attributeFilter:['hidden']});
		root.classList.add('sj-chat-ready');
	}

	const dialog = document.getElementById('sj-library');
	const mark = document.querySelector('[data-bookmark]');
	if (dialog && typeof dialog.showModal === 'function') {
		const key = 'shongshoy-list-' + (document.querySelector('.sj-identity a')?.host || location.host);
		const saved = () => {
			try {
				const list = JSON.parse(storage.read(key) || '[]');
				return list.filter(item => {
					if (!item || typeof item.url !== 'string' || typeof item.title !== 'string') return false;
					try {
						const url = new URL(item.url);
						return url.origin === location.origin && ['http:','https:'].includes(url.protocol);
					} catch { return false; }
				}).slice(0,50);
			} catch { return []; }
		};
		const actions = document.querySelectorAll('[data-sj-saved]');
		const list = dialog.querySelector('ol');
		const info = dialog.querySelector('.sj-empty');
		function update() {
			const items = saved();
			for (const btn of actions) {
				btn.hidden = false;
				btn.classList.toggle('has-items', items.length > 0);
			}
			mark?.setAttribute('aria-pressed',String(items.some(i=>i.url===mark.dataset.url)));
			if (!dialog.open) return;
			info.hidden = items.length > 0;
			list.replaceChildren();
			for (const [i,item] of items.entries()) {
				const li = document.createElement('li');
				const link = document.createElement('a');
				link.href = item.url;
				link.textContent = item.title;
				const remove = document.createElement('button');
				remove.type = 'button';
				remove.className = 'sj-button';
				remove.setAttribute('aria-label',dialog.dataset.remove + ' ' + item.title);
				remove.textContent = '×';
				remove.addEventListener('click', () => {
					save(saved().filter(x => x.url !== item.url));
					(list.children[i]?.querySelector('button') || dialog.querySelector('form button')).focus();
				});
				li.append(link,remove);
				list.append(li);
			}
		}
		function save(items) {
			if (!storage.write(key,JSON.stringify(items.slice(0,50)))) {
				window.alert(bengali ? 'এই ব্রাউজারে লিংক রাখা যায়নি।' : 'Could not save links in this browser.');
			}
			update();
		}
		for (const button of actions) button.addEventListener('click', () => {
			dialog.showModal();
			update();
		});
		dialog.addEventListener('click',event=>{
			if(event.target!==dialog)return;
			const r=dialog.getBoundingClientRect();
			if(event.clientX<r.left || event.clientX>r.right || event.clientY<r.top || event.clientY>r.bottom)dialog.close();
		});
		mark?.addEventListener('click', () => {
			const {url,title}=mark.dataset;
			const items = saved();
			const rest = items.filter(item=>item.url!==url);
			if (rest.length === items.length) rest.unshift({url,title});
			save(rest);
		});
		window.addEventListener('storage',e=>{ if (!e.key || e.key===key) update(); });
		update();
	}
	const bar=document.querySelector('.sj-read-tools');
	const content=kbArticle || document.getElementById('sj-text');
	if (bar && content) {
		const toc=content.querySelector('#toc_container');
		const jump=bar.querySelector('[data-contents]');
		if (toc) {
			jump.hidden=false;
			jump.addEventListener('click',()=>{
				const btn=toc.querySelector('button.ss-toc-toggle[aria-expanded=false]');
				if(btn)btn.click();
			});
		}
		const smaller=bar.querySelector('[data-smaller]');
		const larger=bar.querySelector('[data-larger]');
		const progress=bar.querySelector('.sj-progress');
		const key='shongshoy-reader-scale';
        const measure=()=>{
            content.style.removeProperty('--sj-delta');
            content.style.removeProperty('font-size');
            const base=parseFloat(getComputedStyle(content).fontSize);
            content.style.fontSize='clamp(14px,calc('+base+'px + var(--sj-delta,0px)),44px)';
        };
        measure();
        const widthChange=matchMedia('(max-width:680px)');
        widthChange.addEventListener?.('change',()=>{ measure(); resize(0); });
		let delta=Number(storage.read(key))||0;
		function resize(change) {
			delta=Math.min(8,Math.max(-4,delta+change));
			content.style.setProperty('--sj-delta',delta+'px');
			smaller.disabled=delta<=-4;
			larger.disabled=delta>=8;
			if (change) {
				storage.write(key,String(delta));
				bar.querySelector('[data-size-msg]').textContent=fmt.format(parseFloat(getComputedStyle(content).fontSize))+' px';
			}
		}
		smaller.addEventListener('click',()=>resize(-2));
		larger.addEventListener('click',()=>resize(2));
		bar.hidden=false;
		resize(0);
		let frame=0;
		function paintProgress(){
			frame=0;
			const bounds=content.getBoundingClientRect();
			const read=(innerHeight-bounds.top)/Math.max(1,bounds.height);
			progress.style.transform='scaleX('+ Math.max(0,Math.min(1,read)) +')';
		}
		function queue(){ if(!frame)frame=requestAnimationFrame(paintProgress); }
		window.addEventListener('scroll',queue,{passive:true});
		window.addEventListener('resize',queue);
		if ('ResizeObserver' in window) new ResizeObserver(queue).observe(content);
		queue();
	}
})();
