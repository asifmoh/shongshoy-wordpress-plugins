(function () {
    'use strict';

    const id = window.ssiGA4MeasurementId;
    if (typeof id !== 'string' || !/^G-[A-Z0-9]{5,20}$/.test(id)) return;
    if (window.ssiGA4Running) return;
    window.ssiGA4Running = true;

    const disable = 'ga-disable-' + id;
    let script;
    let loaded = false;
    let configured = false;
    let attempts = 0;

    function allowed() {
        const cmp = window.pressidiumCookieConsent;
        if (!cmp || navigator.globalPrivacyControl === true) return false;
        try {
            if (typeof cmp.validConsent === 'function' && !cmp.validConsent()) return false;
            if (typeof cmp.allowedCategory === 'function') return cmp.allowedCategory('analytics') === true;
            return typeof cmp.acceptedCategory === 'function' && cmp.acceptedCategory('analytics') === true;
        } catch {
            return false;
        }
    }

    function foreignTag() {
        const scripts = document.querySelectorAll('script');
        for (const tag of scripts) {
            if (tag === script) continue;
            const source = tag.getAttribute('src') || tag.getAttribute('data-src') || tag.getAttribute('data-rocket-src') || '';
            if (/googletagmanager\.com\/(?:gtag\/js|gtm\.js)|google-analytics\.com\/(?:analytics|ga)\.js/i.test(source)
                || /gtag\s*\(\s*['"]config['"]\s*,\s*['"](?:G-|GT-|AW-|UA-)/i.test(tag.textContent || '')) return true;
        }
        const layer = window.dataLayer;
        if (layer && (!Array.isArray(layer) || layer.some(command => command && command[0] === 'config'))) return true;
        return !script && Object.keys(window.google_tag_manager || {}).some(key => /^(?:G-|GT-|GTM-|AW-|UA-)/.test(key));
    }

    function gtag() {
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push(arguments);
    }

    function consent(value) {
        return { analytics_storage: value, ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' };
    }

    function withoutQuery(url) {
        try {
            const parsed = new URL(url);
            return parsed.origin + parsed.pathname;
        } catch {
            return '';
        }
    }

    function update() {
        if (!allowed()) {
            if (script && !window[disable]) {
                window[disable] = true;
                gtag('consent', 'update', consent('denied'));
            }
            return;
        }

        if (configured) {
            if (window[disable]) {
                window[disable] = false;
                gtag('consent', 'update', consent('granted'));
            }
            return;
        }
        if (foreignTag()) return;

        if (!script) {
            window[disable] = true;
            gtag('consent', 'default', consent('denied'));
            gtag('js', new Date());
            script = document.createElement('script');
            script.async = true;
            script.onload = () => { loaded = true; update(); };
            script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
            document.head.appendChild(script);
            return;
        }
        if (!loaded) return;

        configured = true;
        window[disable] = false;
        gtag('consent', 'update', consent('granted'));
        gtag('config', id, {
            allow_google_signals: false,
            allow_ad_personalization_signals: false,
            send_page_view: false,
            page_location: withoutQuery(location.href),
            page_referrer: withoutQuery(document.referrer)
        });
        gtag('event', 'page_view', { send_to: id });
    }

    function ready() {
        update();
        if (!script && ++attempts < 16) window.setTimeout(ready, 500);
    }

    window.addEventListener('pressidium-cookie-consent-accepted', update);
    window.addEventListener('pressidium-cookie-consent-changed', update);
    window.addEventListener('pageshow', update);
    if (document.readyState === 'complete') ready();
    else window.addEventListener('load', ready, { once: true });
})();
