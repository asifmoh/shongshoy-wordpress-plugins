(() => {
    'use strict';
    const root = document.getElementById('ssb-monitor');
    if (!root || !window.ssbAdmin) return;
    const el = (id) => document.getElementById('ssb-' + id);
    const start = el('start'), error = el('error'), controls = el('controls');
    let timer, active = false;
    const paint = (job) => {
        if (!job || !job.run) return;
        const busy = ['running', 'paused'].includes(job.status);
        el('title').textContent = job.label + ' · ' + job.status;
        el('message').textContent = job.processed + ' / ' + job.total + ' processed  •  ' + job.changed +
            ' posts changed  •  ' + job.errors + ' errors';
        if (job.mode==='youtube') el('message').textContent += ' • YouTube synced '+job.synced+' / '+job.yt_count;
        el('progress').value = job.status === 'done' ? 100 : Math.min(100, 100*job.processed/Math.max(1,job.total));
        controls.hidden = !busy;
        controls.querySelector('[data-command="pause"]').hidden = job.status !== 'running';
        controls.querySelector('[data-command="resume"]').hidden = job.status !== 'paused';
        error.hidden = !job.notice;
        error.textContent = job.notice || '';
        start.disabled = busy || !!document.querySelector('.ssb-state.warn');
        document.querySelectorAll('[data-count]').forEach(node => node.textContent = job[node.dataset.count] ?? 0);
        document.querySelectorAll('[data-undo]').forEach(node => node.disabled = busy || (node.dataset.undo==='undo' && !job.can_undo));
        if (job.status === 'running') timer=setTimeout(()=>send('tick'),1300);
    };
    async function send(command, mode='') {
        if (active) return;
        clearTimeout(timer);
        active = true;
        const buttons = document.querySelectorAll('#ssb button');
        buttons.forEach(b=>b.setAttribute('aria-busy','true'));
        try {
            const response = await fetch(window.ajaxurl,{
                method:'POST', credentials:'same-origin', body:new URLSearchParams({
                    action:'ssb_job',nonce:ssbAdmin.nonce, command,mode,scope:el('scope').value
                })
            });
            if (!response.ok) throw new Error('সংযোগ বা সেশনের সমস্যা। পাতা রিলোড করে অগ্রগতি দেখুন।');
            const result=await response.json();
            if (!result.success) throw new Error(result.data || 'Reload the page to check progress.');
            paint(result.data);
        } catch (e) {
            error.hidden=false;
            error.textContent=e.message+' • Reload to check progress.';
        } finally {
            active=false;
            buttons.forEach(b=>b.removeAttribute('aria-busy'));
        }
    }
    start.addEventListener('click',()=>{
        const mode=el('mode').value;
        const label=el('mode').selectedOptions[0].textContent;
        const scope=el('scope').selectedOptions[0].textContent;
        if (mode==='youtube') {
            if (confirm('এই পোস্টগুলোর YouTube ভিডিও আইডি Google-কে পাঠিয়ে তথ্য আপডেট করবেন?')) send('start',mode);
            return;
        }
        if (mode==='scan'||confirm(label+' · '+scope+'\nনির্বাচিত পোস্টগুলোর খালি Jetpack ফিল্ডে তথ্য সংরক্ষণ করবেন?')) send('start',mode);
    });
    controls.querySelectorAll('button').forEach(button=>button.addEventListener('click',()=>{
        if (button.dataset.command!=='cancel'||confirm('কাজ থামালে ইতিমধ্যে হওয়া পরিবর্তনগুলো থাকবে। থামাবেন?')) send(button.dataset.command);
    }));
    document.querySelectorAll('[data-undo]').forEach(button=>button.addEventListener('click',()=>{
        if (confirm(button.textContent+'?\nঅটোমেশন বন্ধ হবে। হাতে বদলানো ফিল্ড অক্ষত থাকবে।')) send('start',button.dataset.undo);
    }));
    paint(ssbAdmin.job);
})();
