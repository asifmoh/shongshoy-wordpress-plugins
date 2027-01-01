(function () {
    'use strict';

    var filter = document.querySelector('.ss-kb-order-filter');
    if (filter && filter.elements.order_lang) {
        filter.elements.order_lang.addEventListener('change', function () {
            var category = filter.elements.category || filter.elements.parent;
            category.value = '';
            filter.submit();
        });
    }

    var panel = document.querySelector('[data-kb-order]');
    var list = panel && panel.querySelector('[data-order-editable]');
    var messages = window.ShongshoyKbOrder;
    if (!list || !messages) return;

    var config = JSON.parse(panel.dataset.kbOrder);
    var status = panel.querySelector('[data-order-status]');
    var retry = panel.querySelector('[data-order-retry]');
    var reload = panel.querySelector('[data-order-reload]');
    var drag = null;
    var dirty = false;
    var saving = false;
    var savedSerials = {};
    var savedIds = [];

    function rows() { return Array.from(list.children); }
    function ids() { return rows().map(function (row) { return Number(row.dataset.orderId); }); }

    function remember() {
        savedIds = ids();
        rows().forEach(function (row) {
            savedSerials[row.dataset.orderId] = row.querySelector('[data-order-serial]').textContent;
        });
    }

    function updateControls() {
        var items = rows();
        items.forEach(function (row, index) {
            row.querySelector('[data-order-move="up"]').disabled = index === 0;
            row.querySelector('[data-order-move="down"]').disabled = index === items.length - 1;
        });
        list.setAttribute('aria-busy', String(saving));
        list.dataset.orderPending = String(dirty);
    }

    function paintSerials(serials) {
        rows().forEach(function (row, index) {
            var id = row.dataset.orderId;
            var value = serials ? serials[id] : String((index + 1) * config.step);
            row.querySelector('[data-order-serial]').textContent = value || '—';
        });
    }

    function show(message, state) {
        status.textContent = message;
        panel.dataset.orderState = state;
    }

    async function save() {
        if (!dirty || saving) return;
        saving = true;
        retry.hidden = true;
        reload.hidden = true;
        show(messages.saving, 'saving');
        updateControls();

        var form = new URLSearchParams(Object.assign({
            action: 'ss_kb_save_order',
            nonce: messages.nonce,
            kind: config.kind,
            snapshot: config.snapshot,
            ordered_ids: JSON.stringify(ids())
        }, config.scope));
        var request = new AbortController();
        var timeout = setTimeout(function () { request.abort(); }, 30000);
        try {
            var response = await fetch(messages.url, {
                method: 'POST', credentials: 'same-origin', body: form, signal: request.signal
            });
            var reply = await response.json();
            if (!response.ok || !reply.success || !reply.data || !reply.data.snapshot || !reply.data.serials) {
                var message = reply.data && reply.data.message;
                if (response.status === 403 || response.status === 409) {
                    reload.hidden = false;
                    show(message || messages.reload, 'error');
                } else {
                    retry.hidden = false;
                    show(message || messages.failed, 'error');
                }
                return;
            }
            config.snapshot = reply.data.snapshot;
            paintSerials(reply.data.serials);
            dirty = false;
            remember();
            show(messages.saved, 'saved');
        } catch (error) {
            retry.hidden = false;
            show(messages.failed, 'error');
        } finally {
            clearTimeout(timeout);
            saving = false;
            updateControls();
        }
    }

    function finishMove() {
        if (ids().every(function (id, i) { return id === savedIds[i]; })) {
            paintSerials(savedSerials);
            return;
        }
        paintSerials();
        dirty = true;
        save();
    }

    function keyboardMove(button, direction) {
        if (drag || dirty) return;
        var row = button.closest('[data-order-id]');
        var up = direction === 'up';
        var sibling = up ? row.previousElementSibling : row.nextElementSibling;
        if (!sibling) return;
        list.insertBefore(row, up ? sibling : sibling.nextElementSibling);
        updateControls();
        (button.disabled ? row.querySelector('[data-order-move="drag"]') : button).focus({preventScroll: true});
        finishMove();
    }

    list.addEventListener('click', function (event) {
        var button = event.target.closest('[data-order-move]');
        if (!button || button.disabled || button.dataset.orderMove === 'drag') return;
        keyboardMove(button, button.dataset.orderMove);
    });

    list.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && drag) {
            event.preventDefault();
            endDrag(false);
            return;
        }
        var button = event.target.closest('[data-order-move="drag"]');
        if (!button || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        keyboardMove(button, event.key === 'ArrowUp' ? 'up' : 'down');
    });

    list.addEventListener('pointerdown', function (event) {
        if (drag || dirty || !event.isPrimary || event.button !== 0) return;
        var button = event.target.closest('[data-order-move="drag"]');
        if (!button) return;
        drag = {
            id: event.pointerId, row: button.closest('[data-order-id]'), handle: button, y: event.clientY,
            startY: event.clientY, moved: false, frame: 0
        };
        list.setPointerCapture(event.pointerId);
        if (event.pointerType === 'mouse') button.focus({preventScroll: true});
        event.preventDefault();
    });

    function rearrange(y) {
        var box = list.getBoundingClientRect();
        var x = Math.max(0, Math.min(window.innerWidth - 1, box.left + box.width / 2));
        var hit = document.elementFromPoint(x, y);
        var row = hit && hit.closest('[data-order-id]');
        if (!row || row === drag.row || row.parentElement !== list) return;
        var rect = row.getBoundingClientRect();
        var before = y < rect.top + rect.height / 2;
        var reference = before ? row : row.nextElementSibling;
        if (reference !== drag.row && drag.row.nextElementSibling !== reference) {
            list.insertBefore(drag.row, reference);
            paintSerials();
            updateControls();
        }
    }

    function scrollWhileDragging() {
        if (!drag || !drag.moved) return;
        var edge = 70;
        var fromBottom = window.innerHeight - drag.y;
        var speed = drag.y < edge ? -Math.min(16, edge - drag.y)
            : (fromBottom < edge ? Math.min(16, edge - fromBottom) : 0);
        if (speed) {
            window.scrollBy(0, speed);
            rearrange(drag.y);
        }
        drag.frame = requestAnimationFrame(scrollWhileDragging);
    }

    list.addEventListener('pointermove', function (event) {
        if (!drag || event.pointerId !== drag.id) return;
        drag.y = Math.max(0, Math.min(window.innerHeight - 1, event.clientY));
        if (!drag.moved && Math.abs(drag.startY - drag.y) >= 5) {
            drag.moved = true;
            drag.row.classList.add('is-dragging');
            list.classList.add('is-dragging');
            drag.frame = requestAnimationFrame(scrollWhileDragging);
        }
        if (drag.moved) rearrange(drag.y);
        event.preventDefault();
    });

    function endDrag(commit) {
        var operation = drag;
        drag = null;
        cancelAnimationFrame(operation.frame);
        operation.row.classList.remove('is-dragging');
        list.classList.remove('is-dragging');
        if (list.hasPointerCapture(operation.id)) list.releasePointerCapture(operation.id);
        if (!operation.moved) return;
        if (commit) {
            finishMove();
        } else {
            var byId = new Map(rows().map(function (row) { return [Number(row.dataset.orderId), row]; }));
            savedIds.forEach(function (id) { list.appendChild(byId.get(id)); });
            paintSerials(savedSerials);
            updateControls();
        }
        if (document.activeElement === document.body) operation.handle.focus({preventScroll: true});
    }

    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (type) {
        list.addEventListener(type, function (event) {
            if (drag && event.pointerId === drag.id) endDrag(type === 'pointerup');
        });
    });
    retry.addEventListener('click', save);
    reload.addEventListener('click', function () { dirty = false; window.location.reload(); });
    window.addEventListener('beforeunload', function (event) {
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    remember();
    updateControls();
    panel.classList.add('is-active');
}());
