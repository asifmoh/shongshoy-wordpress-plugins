(() => {
    'use strict';
    const label = document.getElementById('shai-cloud-progress');
    if (!label || !window.shaiProgress || !window.ajaxurl) return;
    let failures = 0;
    async function run() {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 30000);
        try {
            const response = await fetch(window.ajaxurl, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                body: new URLSearchParams({action: 'shai_cloud_progress', nonce: window.shaiProgress.nonce})
            });
            if (!response.ok) throw new Error('network');
            const result = await response.json();
            if (!result.success || !result.data) throw new Error('invalid');
            failures = 0;
            const state = result.data;
            label.textContent = (state.active ? 'Cloudflare ON · ' : '') + state.message;
            if (!state.running) {
                window.location.reload();
                return;
            }
            setTimeout(run, Math.max(850, 1000 * Math.min(state.delay || 0, 60)));
        } catch {
            failures++;
            label.textContent = failures < 5 ? 'সংযোগ আবার পরীক্ষা করা হচ্ছে…' :
                'অগ্রগতি দেখা যাচ্ছে না। পেজ রিলোড করুন। কাজ WP-Cron থেকে চলতে পারে।';
            if (failures < 5) setTimeout(run, 2500 * failures);
        } finally {
            clearTimeout(timer);
        }
    }
    run();
})();
