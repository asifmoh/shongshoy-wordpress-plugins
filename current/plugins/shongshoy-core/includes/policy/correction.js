(() => {
    'use strict';
    const form = document.querySelector('form[data-subject]');
    if (!form) return;
    const id = new URLSearchParams(location.search).get('article');
    const article = form.querySelector('#article');
    if (/^[1-9][0-9]{0,15}$/.test(id || '')) article.value = '#' + id;
    form.addEventListener('submit', event => {
        event.preventDefault();
        const body = Array.from(form.querySelectorAll('input,textarea'), field =>
            field.parentElement.firstChild.textContent + '\n' + field.value.trim()).join('\n\n');
        location.href = 'mailto:info@shongshoy.com?subject=' + encodeURIComponent(form.dataset.subject) + '&body=' + encodeURIComponent(body);
    });
    form.hidden = false;
})();
