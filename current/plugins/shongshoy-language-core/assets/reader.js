(() => {
    'use strict';
    const cfg = window.slcReader;
    if (!cfg) return;
    const valid = code => Object.prototype.hasOwnProperty.call(cfg.homes, code);
    const key = 'slc.language:' + new URL(cfg.homes[cfg.primary]).pathname;
    const remember = code => {
        if (!cfg.memory || !valid(code)) return;
        try { localStorage.setItem(key, code); } catch (_) {}
    };
    document.addEventListener('click', event => {
        if (!event.target || typeof event.target.closest !== 'function') return;
        const link = event.target.closest('a[data-slc-choice]');
        if (link && !event.defaultPrevented && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            remember(link.dataset.slcChoice);
        }
        document.querySelectorAll('.slc-picker[open]').forEach(picker => {
            if (!picker.contains(event.target) || link) picker.open = false;
        });
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !event.target || typeof event.target.closest !== 'function') return;
        const picker = event.target.closest('.slc-picker[open]');
        if (picker) {
            picker.open = false;
            picker.querySelector('summary').focus();
        }
    });
    // An explicit URL, a site navigation or a history restore always wins.
    if (!cfg.memory || !cfg.entry || location.search || location.hash || window.top !== window) return;
    try {
        const root = new URL(cfg.homes[cfg.primary]);
        if (location.origin !== root.origin) return;
        if (document.referrer && new URL(document.referrer).origin === location.origin) return;
        const navigation = performance.getEntriesByType('navigation')[0];
        if (navigation && navigation.type !== 'navigate') return;
        if (cfg.current !== cfg.primary || location.pathname !== root.pathname) return;
        const saved = localStorage.getItem(key);
        if (!valid(saved) || saved === cfg.primary) return;
        const target = new URL(cfg.homes[saved]);
        if (target.origin !== location.origin || target.pathname === root.pathname) return;
        const guard = key + '.last';
        if (Date.now() - Number(sessionStorage.getItem(guard)) < 10000) return;
        sessionStorage.setItem(guard, String(Date.now()));
        location.replace(target.href);
    } catch (_) { /* Private browsing can block storage. Links still work. */ }
})();
