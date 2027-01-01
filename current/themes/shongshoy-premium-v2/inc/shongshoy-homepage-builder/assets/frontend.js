(() => {
	'use strict';
	const bn = document.documentElement.lang.startsWith('bn');
	const digits = new Intl.NumberFormat(bn?'bn':'en');
	for (const btn of document.querySelectorAll('.sj-disclose')) {
		const list=document.getElementById(btn.getAttribute('aria-controls'));
		if (!list) continue;
		const extra=[...list.children].slice(5);
		const set=(open)=>{
			extra.forEach(row=>row.hidden=!open);
			btn.setAttribute('aria-expanded',String(open));
			btn.querySelector('span').textContent=open?btn.dataset.less:btn.dataset.more;
		};
		btn.hidden=false;
		set(false);
		btn.addEventListener('click',()=>{
			const open=btn.getAttribute('aria-expanded')!=='true';
			set(open);
			if(open)extra[0]?.querySelector('a')?.focus({preventScroll:true});
			else btn.scrollIntoView({block:'nearest'});
		});
	}
	const root=document.querySelector('.sshp-slider');
	if (!root || document.documentElement.classList.contains('ss-pwa-mode')) return;
	const slides = [...root.querySelectorAll('.sshp-slide')];
	if (slides.length<2) return;
	const dots = [...root.querySelectorAll('.sshp-dot')];
	const counter=root.querySelector('.sshp-position');
	const pause=root.querySelector('.sshp-pause');
	const motion=matchMedia('(prefers-reduced-motion: reduce)');
	const interval=Number(root.closest('.sshp-top').dataset.autoplay);
	let stopped=motion.matches || Boolean(navigator.connection?.saveData);
	let visible=true,hover=false,focus=false;
	let timer,prepare,current=0,sequence=0;
	function imageAt(index) {
		const slide=slides[index];
		const template=slide.querySelector('template[data-sj-image]');
		if(template) template.replaceWith(template.content.cloneNode(true));
		const image=slide.querySelector('img');
		if(image) image.loading='eager';
		return image;
	}
	function schedule() {
		clearTimeout(timer);
		clearTimeout(prepare);
		if(stopped || hover || focus || !visible || document.hidden || !interval) return;
		const delay=Math.max(5000, interval);
		if(!navigator.connection?.saveData) prepare=setTimeout(()=>imageAt((current+1)%slides.length),delay-1300);
		timer=setTimeout(()=>show(current+1,true),delay);
	}
	async function show(target,auto=false) {
		const id=++sequence;
		const next=(target+slides.length)%slides.length;
		const img=imageAt(next);
		if(next!==current && img && img.decode && !img.complete) {
			// Keep the current frame painted until the new image can be displayed.
			await Promise.race([img.decode().catch(()=>{}),new Promise(resolve=>setTimeout(resolve,2600))]);
			if(id!==sequence || (auto && (stopped || hover || focus || !visible || document.hidden)))return;
		}
		const focused=slides[current].contains(document.activeElement);
		slides[current].classList.remove('is-active');
		slides[current].setAttribute('aria-hidden','true');
		current=next;
		slides[current].classList.add('is-active');
		slides[current].setAttribute('aria-hidden','false');
		dots.forEach((dot,i)=>dot.setAttribute('aria-current',String(i===current)));
		counter.textContent=digits.format(current+1)+' / '+digits.format(slides.length);
		if(focused) slides[current].querySelector('h2 a')?.focus({preventScroll:true});
		schedule();
	}
	root.querySelector('.sshp-controls').hidden=false;
	root.querySelector('.sshp-prev').addEventListener('click',()=>show(current-1));
	root.querySelector('.sshp-next').addEventListener('click',()=>show(current+1));
	dots.forEach((dot,i)=>dot.addEventListener('click',()=>show(i)));
	function updatePause() {
		pause?.setAttribute('aria-pressed',String(stopped));
		if(pause) {
			pause.title=stopped?(bn?'স্লাইড চালান':'Play slideshow'):(bn?'স্লাইড থামান':'Pause slideshow');
			pause.setAttribute('aria-label',pause.title);
		}
		schedule();
	}
	pause?.addEventListener('click',()=>{
		stopped=!stopped;
		if(!stopped){ hover=false; focus=false; }
		updatePause();
	});
	motion.addEventListener?.('change',e=>{ if(e.matches){stopped=true;updatePause();} });
	root.addEventListener('mouseenter',()=>{hover=true;schedule();});
	root.addEventListener('mouseleave',()=>{hover=false;schedule();});
	root.addEventListener('focusin',()=>{focus=true;schedule();});
	root.addEventListener('focusout',e=>{if(!root.contains(e.relatedTarget)){focus=false;schedule();}});
	root.addEventListener('keydown',e=>{
		if(!['ArrowLeft','ArrowRight'].includes(e.key))return;
		e.preventDefault();
		show(current+(e.key==='ArrowRight'?1:-1));
	});
	let start,ignoreClick=false;
	root.addEventListener('pointerdown',e=>{
		ignoreClick=false;
		if(e.isPrimary && e.pointerType!=='mouse' && !e.target.closest('button'))start=[e.clientX,e.clientY];
	});
	root.addEventListener('pointercancel',()=>start=null);
	root.addEventListener('pointerup',e=>{
		if(!start)return;
		const dx=e.clientX-start[0], dy=e.clientY-start[1];
		start=null;
		if(Math.abs(dx)>45 && Math.abs(dx)>Math.abs(dy)*1.3) {
			ignoreClick=true;
			show(current+(dx<0?1:-1));
		}
	});
	root.addEventListener('click',e=>{if(ignoreClick && e.detail){e.preventDefault();ignoreClick=false;}},true);
	document.addEventListener('visibilitychange',schedule);
	if('IntersectionObserver' in window)new IntersectionObserver(([entry])=>{visible=entry.isIntersecting;schedule();}).observe(root);
	show(0);
	updatePause();
})();
