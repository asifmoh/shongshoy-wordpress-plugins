(() => {
    'use strict';
    const cfg = window.slcDesk;
    if (!cfg) return;
    const sample = document.querySelector('.slc-sample');
    if (sample) {
        const form = sample.closest('form');
        const update = () => {
            const data = new FormData(form);
            const font = key => {
                const custom = data.get(key + '_name').trim();
                const stack = cfg.fonts[data.get(key)];
                return custom ? '"' + custom.replace(/["\\]/g, '') + '",' + (stack || 'sans-serif') : stack;
            };
            sample.dir = data.get('rtl') === '1' ? 'rtl' : 'ltr';
            sample.style.fontFamily = font('font');
            sample.querySelector('h3').style.fontFamily = font('heading');
            sample.querySelector('h3').textContent = data.get('name');
            sample.style.fontSize = (data.get('size') || 19) + 'px';
            sample.style.lineHeight = data.get('leading') || 1.7;
        };
        form.addEventListener('input', update);
        update();
    }
    document.querySelectorAll('.slc-fields').forEach(box => {
        const audit = box.querySelector('.slc-audit');
        if (audit) audit.addEventListener('click', async () => {
            const results = box.querySelector('.slc-audit-output');
            results.textContent = cfg.checking;
            audit.disabled = true;
            const body = new URLSearchParams({action:'slc_check_links',source:box.dataset.slcId,_ajax_nonce:audit.dataset.nonce});
            try {
                const response = await fetch(window.ajaxurl,{method:'POST',body});
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (!result.success) throw new Error();
                results.replaceChildren();
                for (const text of result.data.summary) {
                    const row = document.createElement('div');
                    row.textContent = text;
                    results.appendChild(row);
                }
                if (result.data.items.length) {
                    const issues = document.createElement('ul');
                    for (const text of result.data.items) {
                        const li = document.createElement('li');
                        li.textContent = text;
                        issues.appendChild(li);
                    }
                    results.appendChild(issues);
                }
            } catch (_) {
                results.textContent = cfg.failed;
            } finally { audit.disabled = false; }
        });
        const input = box.querySelector('.slc-lookup');
        const id = box.querySelector('[name="slc_other"]');
        const output = box.querySelector('.slc-hits');
        let timer, controller;
        input.addEventListener('input', () => {
            clearTimeout(timer);
            if (controller) controller.abort();
            id.value = '';
            output.replaceChildren();
            const q = input.value.trim();
            if (q.length < 2) return;
            timer = setTimeout(async () => {
                controller = new AbortController();
                const body = new URLSearchParams({action:'slc_find',q,_ajax_nonce:cfg.nonce,
                    kind:box.dataset.slcKind,type:box.dataset.slcType,source:box.dataset.slcId});
                try {
                    const response = await fetch(window.ajaxurl,{method:'POST',body,signal:controller.signal});
                    if (!response.ok) throw new Error();
                    const result = await response.json();
                    if (!result.success || !result.data.length) output.textContent = 'No matching items';
                    for (const row of result.data) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.textContent = row.code.toUpperCase() + ' · #' + row.id + ' ' + row.name;
                        button.addEventListener('click', () => {
                            id.value = row.id;
                            input.value = row.name;
                            output.replaceChildren();
                        });
                        output.appendChild(button);
                    }
                } catch (e) {
                    if (e.name !== 'AbortError') output.textContent = 'Use the ID field to connect manually.';
                }
            },300);
        });
        box.querySelectorAll('.slc-create').forEach(button => button.addEventListener('click', () => {
            const form = document.createElement('form');
            form.method = 'post';
            form.action = cfg.action;
            form.target = '_blank';
            form.rel = 'noopener';
            const values = {action:'slc_create',source:box.dataset.slcId,code:button.dataset.code,_wpnonce:button.dataset.nonce};
            for (const [name,value] of Object.entries(values)) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = name;
                hidden.value = value;
                form.appendChild(hidden);
            }
            document.body.appendChild(form);
            form.submit();
            form.remove();
        }));
    });
})();
