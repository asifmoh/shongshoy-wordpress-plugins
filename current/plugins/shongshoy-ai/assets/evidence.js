(function () {
  'use strict';
  const root = document.getElementById('shai-evidence-picker');
  if (!root || !window.ajaxurl) return;
  const selected = root.querySelector('.shai-evidence-selected');
  const chunks = root.querySelector('[name="shai_chunks"]');
  const tokens = root.querySelector('[name="shai_evidence_tokens"]');
  const browser = root.querySelector('.shai-evidence-browser');
  const query = root.querySelector('#shai-evidence-query');
  const article = root.querySelector('#shai-evidence-article');
  const search = root.querySelector('.shai-evidence-search');
  const results = root.querySelector('.shai-evidence-results');
  const status = root.querySelector('.shai-evidence-status');
  const previous = root.querySelector('.shai-evidence-prev');
  const next = root.querySelector('.shai-evidence-next');
  let page = 1;
  let more = false;
  let busy = false;
  let filters = { query: '', article: '' };

  function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
  }

  function iconButton(icon, label) {
    const button = element('button', '', 'button');
    button.type = 'button';
    button.title = label;
    button.setAttribute('aria-label', label);
    const glyph = element('span', '', 'dashicons dashicons-' + icon);
    glyph.setAttribute('aria-hidden', 'true');
    button.append(glyph);
    return button;
  }

  function sync() {
    const ids = [];
    const signatures = {};
    selected.querySelectorAll('[data-chunk]').forEach(item => {
      ids.push(item.dataset.chunk);
      signatures[item.dataset.chunk] = item.dataset.token;
      item.querySelector('.shai-evidence-remove').hidden = false;
    });
    chunks.value = ids.join(', ');
    tokens.value = JSON.stringify(signatures);
    root.querySelector('.shai-evidence-count').textContent = ids.length + ' / 8';
    results.querySelectorAll('[data-add]').forEach(button => {
      const exists = ids.includes(button.dataset.add);
      button.disabled = exists || ids.length >= 8 || busy;
      const label = exists ? 'Already selected' : ids.length >= 8 ? 'Eight-chunk limit reached' : 'Add chunk ' + button.dataset.add;
      button.title = label;
      button.setAttribute('aria-label', label);
    });
  }

  function passage(row) {
    const item = element('li');
    const link = element('a', row.title);
    try {
      const url = new URL(row.url);
      if (['http:', 'https:'].includes(url.protocol)) link.href = url.href;
    } catch (_) { /* Invalid URLs remain plain titles. */ }
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    const reference = element('p');
    reference.append(element('code', 'Article ' + row.post_id + ' / Chunk ' + row.chunk_id));
    item.append(link, element('p', row.heading), element('p', row.excerpt), reference);
    return item;
  }

  function render(rows) {
    results.replaceChildren();
    rows.forEach(row => {
      const item = passage(row);
      const add = iconButton('plus-alt2', 'Add chunk ' + row.chunk_id);
      add.dataset.add = String(row.chunk_id);
      add.addEventListener('click', () => {
        if (selected.children.length >= 8 || Array.from(selected.children).some(ref => ref.dataset.chunk === String(row.chunk_id))) return;
        const choice = passage(row);
        choice.dataset.chunk = String(row.chunk_id);
        choice.dataset.token = row.token;
        choice.append(element('p', 'Current'));
        const remove = iconButton('no-alt', 'Remove chunk ' + row.chunk_id);
        remove.classList.add('shai-evidence-remove');
        choice.append(remove, element('hr'));
        selected.append(choice);
        sync();
        remove.focus();
      });
      const sections = element('button', 'Article sections', 'button');
      sections.type = 'button';
      sections.title = 'Sections of article ' + row.post_id;
      sections.addEventListener('click', () => {
        article.value = String(row.post_id);
        query.value = '';
        startSearch();
      });
      item.append(add, document.createTextNode(' '), sections, element('hr'));
      results.append(item);
    });
  }

  function controls() {
    query.disabled = busy;
    article.disabled = busy;
    search.disabled = busy;
    previous.disabled = busy || page <= 1;
    next.disabled = busy || !more;
    results.querySelectorAll('button').forEach(button => { button.disabled = busy; });
    sync();
  }

  async function browse(target) {
    if (busy) return;
    busy = true;
    controls();
    browser.setAttribute('aria-busy', 'true');
    status.textContent = 'Loading evidence...';
    const controller = new AbortController();
    const deadline = setTimeout(() => controller.abort(), 20000);
    try {
      const response = await fetch(window.ajaxurl, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        body: new URLSearchParams({ ...filters, page: String(target), action: 'shai_evidence', editor_id: root.dataset.editor, nonce: root.dataset.nonce }),
        signal: controller.signal,
      });
      if (!/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type') || '')) throw new Error('Invalid evidence response. Reload the editor.');
      const payload = await response.json();
      if (!response.ok || !payload.success) throw new Error(typeof payload.data?.message === 'string' ? payload.data.message : 'Evidence search failed.');
      page = payload.data.page;
      more = payload.data.more;
      render(payload.data.rows);
      root.querySelector('.shai-evidence-page').textContent = 'Page ' + page;
      status.textContent = payload.data.rows.length ? '' : 'No current public evidence on this page.';
    } catch (error) {
      results.replaceChildren();
      more = false;
      status.textContent = error.name === 'AbortError' ? 'Evidence search timed out. Try again.' : error.message;
    } finally {
      clearTimeout(deadline);
      busy = false;
      browser.setAttribute('aria-busy', 'false');
      controls();
    }
  }

  function startSearch() {
    if (busy || !article.reportValidity() || !query.reportValidity()) return;
    filters = { query: query.value.trim(), article: article.value };
    browse(1);
  }

  selected.addEventListener('click', event => {
    const button = event.target.closest('.shai-evidence-remove');
    if (!button) return;
    const item = button.closest('[data-chunk]');
    const focus = item.nextElementSibling?.querySelector('button') || item.previousElementSibling?.querySelector('button') || search;
    item.remove();
    sync();
    focus.focus();
  });
  search.addEventListener('click', startSearch);
  [query, article].forEach(input => input.addEventListener('keydown', event => {
    if (event.key === 'Enter') { event.preventDefault(); startSearch(); }
  }));
  previous.addEventListener('click', () => browse(page - 1));
  next.addEventListener('click', () => browse(page + 1));
  browser.hidden = false;
  sync();
  browse(1);
})();
