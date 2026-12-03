(function () {
  'use strict';
  const choose = document.getElementById('shai_choose_logo');
  const remove = document.getElementById('shai_remove_logo');
  const id = document.getElementById('shai_logo_id');
  const preview = document.getElementById('shai_logo_preview');
  const reset = document.getElementById('shai_reset_colors');
  if (!choose || !remove || !id || !preview || !reset) return;
  let frame;
  choose.addEventListener('click', () => {
    if (!window.wp?.media) return;
    if (!frame) {
      frame = window.wp.media({ title: 'Choose chat logo', button: { text: 'Use logo' }, library: { type: 'image' }, multiple: false });
      frame.on('select', () => {
        const attachment = frame.state().get('selection').first()?.toJSON();
        if (!attachment || !['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif'].includes(attachment.mime)) {
          window.alert('Choose a PNG, JPEG, GIF, WebP or AVIF image.');
          return;
        }
        id.value = attachment.id;
        preview.src = attachment.sizes?.medium?.url || attachment.url;
        preview.hidden = false;
        remove.disabled = false;
      });
    }
    frame.open();
  });
  remove.addEventListener('click', () => {
    id.value = '0';
    preview.removeAttribute('src');
    preview.hidden = true;
    remove.disabled = true;
    choose.focus();
  });
  reset.addEventListener('click', () => {
    reset.closest('.shai-brand-colors').querySelectorAll('input[type=color]').forEach(input => { input.value = input.dataset.default; });
  });
}());
