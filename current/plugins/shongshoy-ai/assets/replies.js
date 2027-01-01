(() => {
  'use strict';
  const form = document.getElementById('shai-replies-test');
  if (!form) return;
  const output = document.getElementById('shai-replies-result');
  const button = form.querySelector('button[type=submit]');
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (button.disabled) return;
    button.disabled = true;
    output.textContent = 'Checking saved replies…';
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 15000);
    try {
      const response = await fetch(form.getAttribute('action'), { method: 'POST', credentials: 'same-origin', body: new FormData(form), signal: controller.signal });
      if (!response.ok || !/application\/json/i.test(response.headers.get('content-type') || '')) throw new Error('response');
      const result = await response.json();
      if (!result.success || !result.data || typeof result.data.method !== 'string') throw new Error('response');
      const data = result.data;
      const status = document.createElement('strong');
      status.textContent = data.answer === null ? `General AI fallback · ${data.reason}. No inference was used by this test.` : `${data.row_id} · ${data.method} · ${data.language} · ${data.format}`;
      output.replaceChildren(status);
      if (typeof data.answer === 'string') {
        const answer = document.createElement('pre');
        answer.className = 'shai-reply-preview';
        answer.textContent = data.answer;
        output.appendChild(answer);
      }
    } catch (_) {
      output.textContent = 'Matching test could not finish. Reload if your session expired, then try again.';
    } finally {
      clearTimeout(timer);
      button.disabled = false;
    }
  });
})();
