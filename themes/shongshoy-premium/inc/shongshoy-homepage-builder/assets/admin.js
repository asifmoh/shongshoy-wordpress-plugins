(function ($) {
    'use strict';

    var container;

    function reindex() {
        var cards = container.querySelectorAll('.sshp-section-card');
        cards.forEach(function (card, index) {
            card.setAttribute('data-section-index', index);
            card.querySelectorAll('[name]').forEach(function (field) {
                field.name = field.name.replace(/sshp\[sections\]\[[^\]]+\]/, 'sshp[sections][' + index + ']');
            });
        });
    }

    function setVisible(card, selector, visible) {
        card.querySelectorAll(selector).forEach(function (el) {
            el.style.display = visible ? '' : 'none';
        });
    }

    function updateConditional(card) {
        var typeField = card.querySelector('.sshp-type');
        if (!typeField) return;
        var type = typeField.value;

        card.querySelectorAll('.sshp-special').forEach(function (el) { el.style.display = 'none'; });
        var special = card.querySelector('.sshp-special-' + type);
        if (special) special.style.display = 'block';

        var queryTypes = ['category_digest', 'article_list', 'category_directory', 'latest'];
        var excerptTypes = ['category_digest', 'article_list', 'category_directory', 'latest', 'curated'];
        var imageTypes = ['category_digest', 'article_list', 'curated', 'latest'];
        var columnTypes = ['topic_grid', 'article_list', 'curated', 'category_directory', 'latest'];
        var moreTypes = ['topic_grid', 'category_digest', 'article_list', 'curated', 'category_directory', 'latest'];

        setVisible(card, '.sshp-source-field', queryTypes.indexOf(type) !== -1);
        setVisible(card, '.sshp-term-field', ['category_digest', 'article_list'].indexOf(type) !== -1);
        setVisible(card, '.sshp-count-field', queryTypes.indexOf(type) !== -1);
        setVisible(card, '.sshp-image-field', imageTypes.indexOf(type) !== -1);
        setVisible(card, '.sshp-excerpt-field', excerptTypes.indexOf(type) !== -1);
        setVisible(card, '.sshp-columns-field', columnTypes.indexOf(type) !== -1);
        setVisible(card, '.sshp-more-field', moreTypes.indexOf(type) !== -1);
    }

    function copyFieldState(source, clone) {
        var sourceFields = source.querySelectorAll('input, select, textarea');
        var cloneFields = clone.querySelectorAll('input, select, textarea');
        sourceFields.forEach(function (field, i) {
            var target = cloneFields[i];
            if (!target) return;
            if (field.type === 'checkbox' || field.type === 'radio') {
                target.checked = field.checked;
            } else {
                target.value = field.value;
            }
        });
    }

    function bindCard(card) {
        var type = card.querySelector('.sshp-type');
        var title = card.querySelector('.sshp-title-input');
        var preview = card.querySelector('.sshp-section-title-preview');
        var body = card.querySelector('.sshp-section-body');

        if (type) type.addEventListener('change', function () { updateConditional(card); });
        if (title) title.addEventListener('input', function () { preview.textContent = title.value || 'Untitled section'; });

        card.querySelector('.sshp-remove').addEventListener('click', function () {
            if (window.confirm('Remove this homepage section?')) {
                card.remove();
                reindex();
            }
        });
        card.querySelector('.sshp-move-up').addEventListener('click', function () {
            var prev = card.previousElementSibling;
            if (prev) container.insertBefore(card, prev);
            reindex();
        });
        card.querySelector('.sshp-move-down').addEventListener('click', function () {
            var next = card.nextElementSibling;
            if (next) container.insertBefore(next, card);
            reindex();
        });
        card.querySelector('.sshp-duplicate').addEventListener('click', function () {
            var clone = card.cloneNode(true);
            copyFieldState(card, clone);
            clone.classList.remove('is-collapsed');
            var cloneBody = clone.querySelector('.sshp-section-body');
            if (cloneBody) cloneBody.style.display = '';
            var toggle = clone.querySelector('.sshp-toggle');
            if (toggle) toggle.textContent = 'Collapse';
            container.insertBefore(clone, card.nextSibling);
            bindCard(clone);
            reindex();
        });
        card.querySelector('.sshp-toggle').addEventListener('click', function (e) {
            var collapsed = card.classList.toggle('is-collapsed');
            body.style.display = collapsed ? 'none' : '';
            e.currentTarget.textContent = collapsed ? 'Expand' : 'Collapse';
        });
        updateConditional(card);
    }

    function setAllCollapsed(collapsed) {
        container.querySelectorAll('.sshp-section-card').forEach(function (card) {
            var body = card.querySelector('.sshp-section-body');
            var toggle = card.querySelector('.sshp-toggle');
            card.classList.toggle('is-collapsed', collapsed);
            if (body) body.style.display = collapsed ? 'none' : '';
            if (toggle) toggle.textContent = collapsed ? 'Expand' : 'Collapse';
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        container = document.getElementById('sshp-sections');
        if (!container) return;

        container.querySelectorAll('.sshp-section-card').forEach(bindCard);

        if ($ && $.fn.sortable) {
            $(container).sortable({
                items: '> .sshp-section-card',
                handle: '.sshp-drag',
                placeholder: 'sshp-sort-placeholder',
                forcePlaceholderSize: true,
                tolerance: 'pointer',
                update: reindex
            });
        }

        document.getElementById('sshp-add-section').addEventListener('click', function () {
            var template = document.getElementById('sshp-section-template').innerHTML;
            var index = container.querySelectorAll('.sshp-section-card').length;
            var wrapper = document.createElement('div');
            wrapper.innerHTML = template.replace(/__INDEX__/g, index).trim();
            var card = wrapper.firstElementChild;
            container.appendChild(card);
            bindCard(card);
            reindex();
            card.scrollIntoView({behavior: 'smooth', block: 'center'});
        });

        var collapseAll = document.getElementById('sshp-collapse-all');
        var expandAll = document.getElementById('sshp-expand-all');
        if (collapseAll) collapseAll.addEventListener('click', function () { setAllCollapsed(true); });
        if (expandAll) expandAll.addEventListener('click', function () { setAllCollapsed(false); });

        document.getElementById('sshp-builder-form').addEventListener('submit', reindex);
    });
}(window.jQuery));
