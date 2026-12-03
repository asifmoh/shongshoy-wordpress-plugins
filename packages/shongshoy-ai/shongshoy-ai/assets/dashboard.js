(function () {
  'use strict';
  const root = document.querySelector('.shai-dashboard');
  if (!root) return;
  const status = root.querySelector('.shai-action-result');
  const output = root.querySelector('.shai-diagnostic-output');
  let busy = false;
  async function call(command) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 50000);
    try {
      const response = await fetch(root.dataset.ajaxUrl, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
        body: new URLSearchParams({ action: 'shai_dashboard_action', nonce: root.dataset.adminNonce, command }),
      });
      if (!/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type') || '')) throw new Error('The server returned a non-JSON response.');
      let json;
      try { json = await response.json(); } catch (_) { throw new Error('The server returned invalid JSON.'); }
      if (!response.ok || json.success !== true) throw new Error('The operation failed. Check quota, permissions and the diagnostic report.');
      return json.data;
    } finally { clearTimeout(timer); }
  }
  root.addEventListener('click', async event => {
    const button = event.target.closest('[data-shai-action]');
    if (!button || busy) return;
    busy = true;
    root.querySelectorAll('[data-shai-action]').forEach(el => { el.disabled = true; });
    status.textContent = 'Running…';
    try {
      const action = button.dataset.shaiAction;
      const data = await call(action === 'copy' ? 'report' : action);
      const rendered = JSON.stringify(action === 'test' ? data.result : data.report || data.result, null, 2);
      if (data.report) {
        const r = data.report, today = r.today || {};
        const values = {
          workerconnectivity: r.worker?.ok ? 'Verified · ' + r.worker.worker_version : r.worker?.time ? 'Failed · ' + r.worker.code : 'Not tested',
          aiservicestatus: r.current_inference_verified ? 'Inference has succeeded · see last response time' : 'Inference not yet verified for current configuration',
          dailyairequestquota: r.daily_usage + ' / ' + r.daily_limit,
          questionstoday: today.questions || 0,
          successfulaianswerstoday: today.success || 0,
          failedairequeststoday: today.failed || 0,
          averageairesponsetime: today.requests ? Math.round(today.duration / today.requests) + ' ms' : 'Not measured',
        };
        if (!r.statistics_enabled) {
          for (const key of ['questionstoday','successfulaianswerstoday','failedairequeststoday','averageairesponsetime']) values[key] = 'Statistics disabled';
        }
        root.querySelectorAll('[data-metric]').forEach(el => { if (Object.hasOwn(values, el.dataset.metric)) el.textContent = values[el.dataset.metric]; });
        for (const kind of ['success', 'failure']) {
          const el = root.querySelector('[data-last="' + kind + '"]'), event = r['last_' + kind];
          if (el && event?.id) el.textContent = event.code + ' · ' + event.id;
        }
      }
      if (action === 'copy') {
        await navigator.clipboard.writeText(rendered);
        status.textContent = 'Sanitized report copied.';
      } else {
        status.textContent = data.result?.ok === false ? 'Failed: ' + data.result.code : 'Completed.';
        output.textContent = rendered;
        output.hidden = false;
      }
    } catch (error) {
      status.textContent = error.name === 'AbortError' ? 'The operation timed out. Check diagnostics before trying again.' : 'Could not complete the operation. Check the Worker version, quota and server connection.';
    } finally {
      busy = false;
      root.querySelectorAll('[data-shai-action]').forEach(el => { el.disabled = false; });
    }
  });
}());
