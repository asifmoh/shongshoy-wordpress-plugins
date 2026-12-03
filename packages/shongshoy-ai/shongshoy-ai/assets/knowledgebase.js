(function () {
  'use strict';
  const root = document.getElementById('shai-kb');
  if (!root || !window.ajaxurl) return;
  const status = root.querySelector('.shai-kb-status');
  const error = root.querySelector('.shai-kb-error');
  const results = root.querySelector('.shai-kb-results');
  const progress = root.querySelector('progress');
  const auditForm = document.getElementById('shai-audit-form');
  const auditOutput = document.querySelector('.shai-audit-results');
  let busy = false;
  let timer;

  async function api(command, fields = {}) {
    const controller = new AbortController();
    const deadline = setTimeout(() => controller.abort(), 20000);
    try {
      const response = await fetch(window.ajaxurl, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        body: new URLSearchParams({ ...fields, action: 'shai_knowledgebase', nonce: root.dataset.nonce, command }),
        signal: controller.signal,
      });
      if (!/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type') || '')) throw new Error('The server returned an invalid index response.');
      let payload;
      try { payload = await response.json(); } catch (_) { throw new Error('The server returned an invalid index response.'); }
      if (!response.ok || !payload.success) throw new Error(typeof payload.data?.message === 'string' ? payload.data.message : 'The index request failed.');
      return payload.data;
    } finally {
      clearTimeout(deadline);
    }
  }

  function report(data) {
    clearTimeout(timer);
    const labels = {
      ...data,
      phase: data.paused ? 'Paused' : !data.ready ? 'Not initialized' : ({ scan: 'Scanning', sweep: 'Removing stale records', idle: data.pending ? 'Updates queued' : 'Idle' }[data.phase] || data.phase),
      types: data.types.join(', '),
      current: data.current || 'None',
    };
    root.querySelectorAll('[data-stat]').forEach(el => {
      el.textContent = labels[el.dataset.stat] === '' ? '—' : labels[el.dataset.stat];
    });
    if (progress) {
    progress.hidden = data.phase === 'idle' || data.paused;
    if (data.phase === 'scan' && data.discovered > 0) {
      progress.max = data.discovered;
      progress.value = Math.min(data.scanned, data.discovered);
      progress.setAttribute('aria-valuetext', data.scanned + ' scanned of approximately ' + data.discovered);
    } else {
      progress.removeAttribute('value');
      progress.removeAttribute('aria-valuetext');
    }
    }
    if (error) {
    error.textContent = data.error;
    error.hidden = !data.error;
    }
    if (!data.paused && (data.phase !== 'idle' || data.pending)) timer = setTimeout(poll, 8000);
  }

  async function poll() {
    if (busy || document.hidden) {
      timer = setTimeout(poll, 8000);
      return;
    }
    try {
      const data = await api('status');
      report(data.status);
    } catch (err) {
      status.textContent = err.message;
    }
  }

  function showMatches(rows) {
    results.replaceChildren();
    if (!rows.length) {
      results.textContent = 'No relevant articles found.';
      return;
    }
    const list = document.createElement('ol');
    rows.forEach(row => {
      const item = document.createElement('li');
      const link = document.createElement('a');
      link.textContent = row.title;
      try {
        const url = new URL(row.url);
        if (['http:', 'https:'].includes(url.protocol)) link.href = url.href;
      } catch (_) { /* Keep the title as text when the URL is invalid. */ }
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      const score = document.createElement('small');
      score.textContent = [row.heading, row.language, row.type, 'Score ' + row.score, ...(row.reasons || [])].filter(Boolean).join(' · ');
      const excerpt = document.createElement('p');
      excerpt.textContent = row.excerpt;
      item.append(link, score, excerpt);
      const details = document.createElement('details');
      const summary = document.createElement('summary');
      summary.textContent = 'Indexed chunk #' + row.chunk_id + ' · position ' + (row.ordinal + 1);
      const metrics = document.createElement('p');
      const fields = row.components || {};
      metrics.textContent = 'Concepts: title ' + fields.title_hits + ', section ' + fields.heading_hits + ', body ' + fields.body_hits + ' / ' + fields.concepts + ' · local coverage ' + Math.round(100 * fields.section_coverage) + '%';
      const body = document.createElement('pre');
      body.className = 'shai-indexed-passage';
      body.textContent = row.body;
      details.append(summary, metrics, body);
      item.append(details);
      if (auditForm) {
        const inspect = document.createElement('button');
        inspect.type = 'button'; inspect.className = 'button'; inspect.dataset.command = 'inspect';
        inspect.dataset.postId = row.post_id; inspect.textContent = 'Inspect article #' + row.post_id;
        item.append(inspect);
      }
      list.appendChild(item);
    });
    results.appendChild(list);
  }

  function showAudit(audit) {
    if (!auditOutput) return;
    auditOutput.replaceChildren();
    document.getElementById('shai_audit_id').value = audit.post_id;
    const title = document.createElement('h3'); title.textContent = audit.title;
    const counts = document.createElement('p');
    counts.textContent = audit.chunks + ' chunks · ' + audit.headings + ' heading paths · ' + (audit.pending ? 'Update queued' : audit.stale ? 'Index is stale' : audit.indexed_at ? 'Indexed' : 'Not indexed');
    const table = document.createElement('table'); table.className = 'widefat striped shai-section-table';
    const head = table.createTHead().insertRow();
    ['Heading path', 'Chunks', 'First', 'Last'].forEach(label => { const cell = document.createElement('th'); cell.scope = 'col'; cell.textContent = label; head.append(cell); });
    const tbody = table.createTBody();
    audit.rows.forEach(row => {
      const line = tbody.insertRow();
      [row.heading || '(Introduction)', row.chunks, Number(row.first_chunk) + 1, Number(row.last_chunk) + 1].forEach(value => { line.insertCell().textContent = value; });
    });
    const nav = document.createElement('div'); nav.className = 'shai-audit-pagination';
    const page = document.createElement('span'); page.textContent = 'Page ' + audit.page + ' / ' + audit.pages;
    const previous = document.createElement('button'), next = document.createElement('button');
    [[previous, -1, 'Previous page', 'arrow-left-alt2'], [next, 1, 'Next page', 'arrow-right-alt2']].forEach(([button, delta, label, icon]) => {
      button.type = 'button'; button.className = 'button'; button.title = label; button.setAttribute('aria-label', label);
      const glyph = document.createElement('span'); glyph.className = 'dashicons dashicons-' + icon; glyph.setAttribute('aria-hidden', 'true'); button.append(glyph);
      button.disabled = delta < 0 ? audit.page <= 1 : audit.page >= audit.pages;
      button.addEventListener('click', () => run('inspect', { post_id: audit.post_id, audit_page: audit.page + delta }));
    });
    nav.append(previous, page, next); auditOutput.append(title, counts, table, nav);
  }

  async function run(command, fields) {
    if (busy) return;
    busy = true;
    clearTimeout(timer);
    root.querySelectorAll('button').forEach(button => { button.disabled = true; });
    status.textContent = command === 'search' ? 'Searching…' : 'Working…';
    try {
      const data = await api(command, fields);
      if (data.status) report(data.status);
      if (data.matches) showMatches(data.matches);
      if (data.audit) showAudit(data.audit);
      status.textContent = ({
        limits: 'Retrieval limits saved.',
        search: '',
        inspect: '',
        batch: 'Batch finished.',
      }[command] ?? 'Scan queued.');
    } catch (err) {
      status.textContent = err.name === 'AbortError' ? 'The request timed out. Check the index status before retrying.' : err.message;
    } finally {
      root.querySelectorAll('button').forEach(button => { button.disabled = false; });
      busy = false;
      if (command === 'search' || command === 'limits') void poll();
    }
  }

  root.addEventListener('click', event => {
    const button = event.target.closest('[data-command]');
    if (!button) return;
    const fields = {};
    if (button.dataset.command === 'rebuild') {
      const confirmation = window.prompt('Type REBUILD to replace indexed articles in batches. Existing rows remain until replacements finish.');
      if (confirmation !== 'REBUILD') return;
      fields.confirmation = confirmation;
    }
    if (button.dataset.command === 'single') fields.post_id = root.querySelector('#shai_single_id')?.value || '';
    if (button.dataset.command === 'inspect') fields.post_id = button.dataset.postId;
    void run(button.dataset.command, fields);
  });
  root.addEventListener('submit', event => {
    const form = event.target;
    if (!form.dataset.form) return;
    event.preventDefault();
    void run(form.dataset.form, Object.fromEntries(new FormData(form)));
  });
  auditForm?.addEventListener('submit', event => {
    event.preventDefault();
    void run('inspect', Object.fromEntries(new FormData(auditForm)));
  });
  void poll();
}());
