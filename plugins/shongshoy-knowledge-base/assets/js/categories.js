(function () {
    'use strict';
    document.querySelectorAll('.ss-kb-select-image').forEach(function (button) {
        button.addEventListener('click', function () {
            if (!window.wp || !wp.media) return;
            var picker = wp.media({ title: button.title, library: { type: 'image' }, multiple: false });
            picker.on('select', function () {
                document.getElementById('ss-kb-category-social_image').value = picker.state().get('selection').first().toJSON().url;
            });
            picker.open();
        });
    });
}());
