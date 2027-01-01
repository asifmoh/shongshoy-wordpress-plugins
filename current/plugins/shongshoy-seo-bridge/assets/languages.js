(() => {
    'use strict';
    const form = document.getElementById('ssb-languages');
    if (!form) return;
    const tabs = Array.from(form.querySelectorAll('[role="tab"]'));
    const panels = tabs.map(tab => document.getElementById(tab.getAttribute('aria-controls')));
    const status = form.querySelector('[data-save-state]');
    const enabled = form.elements.namedItem('enabled');
    const pageNames = {bn: 'পৃষ্ঠা ২', en: 'Page 2', hi: 'पृष्ठ २'};
    const howLong = value => Array.from(value).length.toLocaleString('bn') + ' অক্ষর';
    const tidy = value => value.replace(/\s+/gu, ' ').trim();

    function select(index, focus = false) {
        tabs.forEach((tab, i) => {
            tab.setAttribute('aria-selected', String(i === index));
            tab.tabIndex = i === index ? 0 : -1;
            panels[i].hidden = i !== index;
        });
        if (focus) tabs[index].focus();
    }

    function templateError(text, front) {
        if (!text) return 'টাইটেলের কাঠামো লিখুন।';
        if (/[\[\]]/.test(text.replace(/\[(site|tagline|title|page)\]/g, ''))) {
            return 'অচেনা টোকেন আছে। নিচের বাটনগুলো থেকে অংশ যোগ করুন।';
        }
        const tokens = text.match(/\[(site|tagline|title|page)\]/g) || [];
        if (new Set(tokens).size !== tokens.length) return 'প্রতিটি টোকেন একবারই ব্যবহার করুন।';
        if (front && text.includes('[title]')) return 'হোমপেজের টাইটেল থেকে [title] সরান।';
        if (!text.includes(front ? '[site]' : '[title]')) {
            return front ? 'হোমপেজে [site] রাখুন।' : 'এই টাইটেলে [title] রাখুন।';
        }
        return '';
    }

    function formatTitle(template, variables) {
        if (!variables.page) {
            template = template.replace(/(?:\s*[|–—·-]\s*)?\[page\]/u, '')
                .replace(/^[|–—·\s-]+|[|–—·\s-]+$/gu, '');
        }
        const rendered = template.replace(/\[(site|tagline|title|page)\]/g, (_, key) => variables[key]);
        let result = tidy(rendered);
        if (variables.page && !template.includes('[page]')) result += ' | ' + variables.page;
        return result;
    }

    function refresh(panel) {
        const fields = {};
        panel.querySelectorAll('[data-key]').forEach(input => {
            const value = tidy(input.value);
            fields[input.dataset.key] = value;
            input.setCustomValidity(input.required && !value ? 'এই ঘরটি পূরণ করুন।' : '');
        });
        const descriptionLength = panel.querySelector('[data-description-length]');
        descriptionLength.textContent = howLong(fields.description);
        descriptionLength.hidden = false;
        const paging = panel.querySelector('[data-paging]').checked;
        panel.querySelectorAll('[data-template]').forEach(row => {
            const front = row.dataset.template === 'front';
            const input = row.querySelector('input');
            const preview = row.querySelector('[data-preview]');
            const warning = row.querySelector('[data-warning]');
            const length = row.querySelector('[data-length]');
            const template = tidy(input.value);
            const error = templateError(template, front);
            const variables = {
                site: fields.site,
                tagline: fields.tagline,
                title: row.dataset.sample,
                page: paging ? pageNames[panel.dataset.lang] : ''
            };
            const text = error ? '' : formatTitle(template, variables);
            input.setCustomValidity(error);
            input.setAttribute('aria-invalid', String(Boolean(error)));
            warning.textContent = error;
            warning.hidden = !error;
            preview.textContent = text;
            length.textContent = howLong(text);
            length.hidden = Boolean(error);
            if (front) {
                panel.querySelector('[data-social-title]').textContent = error ? '' :
                    formatTitle(template, {...variables, page: ''});
            }
        });
        panel.querySelector('[data-social-description]').textContent = fields.description;
        // Never load an external preview image from a URL typed by an editor.
        panel.querySelector('[data-social-image]').textContent = fields.image ?
            'নির্বাচিত শেয়ার ছবি · ' + fields.image : 'আলাদা শেয়ার ছবি দেওয়া হয়নি।';
    }

    function indicateChange() {
        status.textContent = enabled.checked ?
            'পরিবর্তনগুলো এখনও সংরক্ষিত হয়নি।' :
            'সংরক্ষণ করলে ভাষাভিত্তিক টাইটেল ও বিবরণ প্রয়োগ বন্ধ হবে।';
    }

    tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => select(i));
        tab.addEventListener('keydown', event => {
            const targets = {
                ArrowLeft: (i + tabs.length - 1) % tabs.length,
                ArrowRight: (i + 1) % tabs.length,
                Home: 0,
                End: tabs.length - 1
            };
            if (Object.prototype.hasOwnProperty.call(targets, event.key)) {
                event.preventDefault();
                select(targets[event.key], true);
            }
        });
    });

    panels.forEach((panel, i) => {
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', tabs[i].id);
        panel.querySelectorAll('[data-reset], .ssbl-sample, .ssbl-paging, .ssbl-tokens')
            .forEach(el => { el.hidden = false; });
        panel.querySelector('[data-reset]').addEventListener('click', () => {
            const lang = panel.dataset.label;
            if (!window.confirm(lang + ' ভাষার সব ঘর ডিফল্ট মানে ফিরিয়ে আনবেন? সংরক্ষণ করলে পরিবর্তন কার্যকর হবে।')) return;
            panel.querySelectorAll('[data-default]').forEach(input => {input.value = input.dataset.default;});
            panel.querySelector('[data-paging]').checked = false;
            refresh(panel);
            indicateChange();
        });
        panel.querySelectorAll('[data-token]').forEach(button => {
            button.addEventListener('click', () => {
                const input = button.closest('[data-template]').querySelector('input');
                const token = button.dataset.token;
                if (input.value.length + token.length - (input.selectionEnd - input.selectionStart) > input.maxLength) {
                    status.textContent = 'টাইটেলের কাঠামো ২০০ অক্ষরের মধ্যে রাখুন।';
                    input.focus();
                    return;
                }
                input.setRangeText(token, input.selectionStart, input.selectionEnd, 'end');
                input.focus();
                refresh(panel);
                indicateChange();
            });
        });
        panel.addEventListener('input', event => {
            refresh(panel);
            if (event.target.name) indicateChange();
        });
        refresh(panel);
    });
    enabled.addEventListener('change', indicateChange);

    // HTML5 validates every tab. Reveal the first invalid field before the
    // browser tries to focus it, even if several languages contain errors.
    form.addEventListener('invalid', event => {
        const panel = event.target.closest('.ssbl-panel');
        if (panel && form.querySelector('input:invalid,textarea:invalid') === event.target) {
            select(panels.indexOf(panel));
            status.textContent = 'চিহ্নিত ঘরটি ঠিক করে আবার সংরক্ষণ করুন।';
        }
    }, true);
    select(0);
    form.querySelector('.ssbl-tabs').hidden = false;
})();
