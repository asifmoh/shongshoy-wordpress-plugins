(function () {
  'use strict';

  function text(key, fallback) {
    return (window.SS_SPP && window.SS_SPP[key]) ? window.SS_SPP[key] : fallback;
  }

  function showToast(message) {
    var existing = document.querySelector('.ss-spp-toast');
    if (existing && existing.parentNode) existing.parentNode.removeChild(existing);

    var toast = document.createElement('div');
    toast.className = 'ss-spp-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    toast.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><polyline points="20 6 9 17 4 12"></polyline></svg><span></span>';
    toast.querySelector('span').textContent = message;
    document.body.appendChild(toast);

    window.requestAnimationFrame(function () {
      toast.classList.add('show');
    });

    window.setTimeout(function () {
      toast.classList.remove('show');
      window.setTimeout(function () {
        if (toast.parentNode) toast.parentNode.removeChild(toast);
      }, 260);
    }, 2400);
  }

  function fallbackCopy(value, successMsg, failMsg) {
    var ta = document.createElement('textarea');
    ta.value = value;
    ta.setAttribute('readonly', 'readonly');
    ta.style.position = 'fixed';
    ta.style.top = '-9999px';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();

    try {
      var ok = document.execCommand('copy');
      showToast(ok ? successMsg : failMsg);
    } catch (err) {
      showToast(failMsg);
    }

    document.body.removeChild(ta);
  }

  document.addEventListener('click', function (event) {
    var btn = event.target.closest ? event.target.closest('.ss-spp-btn') : null;
    if (!btn) return;

    var action = btn.getAttribute('data-action');

    if (window.SS_SPP && window.SS_SPP.tracking_enabled) {
      var platform = btn.getAttribute('data-platform') || action || 'unknown';
      var detail = { platform: platform, url: btn.getAttribute('href') || btn.getAttribute('data-url') || btn.getAttribute('data-print-url') || window.location.href };
      if (typeof window.CustomEvent === 'function') {
        document.dispatchEvent(new CustomEvent('ss_spp_share_click', { detail: detail }));
      }
      if (typeof window.gtag === 'function') {
        window.gtag('event', 'share_click', { event_category: 'SS Share & Print Pro', event_label: platform });
      }
    }

    if (action === 'copy') {
      event.preventDefault();
      var url = btn.getAttribute('data-url') || window.location.href;
      var successMsg = text('copy_success', 'Link copied!');
      var failMsg = text('copy_failed', 'Could not copy link.');

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(function () {
          showToast(successMsg);
        }).catch(function () {
          fallbackCopy(url, successMsg, failMsg);
        });
      } else {
        fallbackCopy(url, successMsg, failMsg);
      }
      return;
    }

    if (action === 'print') {
      event.preventDefault();
      var printUrl = btn.getAttribute('data-print-url') || (window.location.href + (window.location.search ? '&' : '?') + 'ss_print=1');
      window.open(printUrl, '_blank', 'noopener,noreferrer');
      return;
    }

  }, false);
})();
