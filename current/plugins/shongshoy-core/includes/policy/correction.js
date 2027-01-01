(() => {
    'use strict';
    const form = document.querySelector('.ss-policy #correction form[data-subject]');
    if (!form) return;
    const raw = new URLSearchParams(location.search).get('article');
    const id = /^[1-9][0-9]{0,15}$/.test(raw || '') ? raw : '';
    if (id) form.querySelector('#article').value = '#' + id;

    // Keep HTML cacheable across articles. Fragments are not sent to WordPress.
    const retainLocation = () => {
        const hash = ['#method', '#evidence', '#correction'].includes(location.hash) ? location.hash : '';
        document.querySelectorAll('.ss-policy-picker a[data-slc-choice]').forEach(link => {
            const target = new URL(link.href);
            if (id) target.searchParams.set('article', id);
            target.hash = hash;
            link.href = target.href;
        });
    };
    retainLocation();
    window.addEventListener('hashchange', retainLocation);
    form.addEventListener('submit', event => {
        event.preventDefault();
        const body = Array.from(form.querySelectorAll('input,textarea'), field =>
            field.parentElement.firstChild.textContent + '\n' + field.value.trim()).join('\n\n');
        location.href = 'mailto:info@shongshoy.com?subject=' + encodeURIComponent(form.dataset.subject) + '&body=' + encodeURIComponent(body);
    });
    form.hidden = false;
})();
