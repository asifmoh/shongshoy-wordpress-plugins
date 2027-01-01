(function () {
  'use strict';

  function start() {
    const root = document.getElementById('shongshoy-ai-root');
    const launcher = root?.querySelector('.shai-launcher');
    const paths = window.ShongshoyAIConfig?.scripts;
    if (!launcher || !Array.isArray(paths)) return;
    let loading = false;

    function script(path) {
      return new Promise((resolve, reject) => {
        const element = document.createElement('script');
        element.src = path;
        element.async = true;
        element.onload = resolve;
        element.onerror = () => { element.remove(); reject(new Error('chat_asset')); };
        document.head.appendChild(element);
      });
    }

    const requested = new Map();
    function dependency(path) {
      if (!requested.has(path)) requested.set(path, script(path).catch(error => { requested.delete(path); throw error; }));
      return requested.get(path);
    }
    async function open(event) {
      event?.preventDefault();
      if (loading) return;
      loading = true;
      launcher.setAttribute('aria-busy', 'true');
      try {
        await Promise.all(paths.slice(0, -1).map(dependency));
        await dependency(paths[paths.length - 1]);
        launcher.removeEventListener('click', open);
        if (location.hash !== '#shai-review-settings') launcher.click();
      } catch (_) {
        const status = document.createElement('span');
        status.setAttribute('role', 'alert');
        status.className = 'screen-reader-text';
        status.textContent = root.lang === 'en' ? 'Chat could not load. Activate the chat button to retry.' : 'চ্যাট লোড করা যায়নি। আবার চ্যাট বোতাম চাপুন।';
        root.appendChild(status);
        setTimeout(() => status.remove(), 6000);
      } finally {
        loading = false;
        launcher.removeAttribute('aria-busy');
      }
    }

    launcher.addEventListener('click', open);
    if (location.hash === '#shai-review-settings') open();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
