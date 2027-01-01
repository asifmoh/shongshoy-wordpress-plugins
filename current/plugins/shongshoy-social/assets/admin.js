(function () {
    'use strict';
    const cfg = window.shssAdmin;
    const root = document.getElementById('shss-root');
    if (!cfg || !root) return;
    let accounts = [], settings = {}, current = null, currentPage = 1, rulesData = [], generation = 0, actionBusy = false;
    const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const href = (view, id) => cfg.base + (view === 'dashboard' ? '' : '-' + view) + (id ? '&item=' + Number(id) : '');
    const badge = value => '<span class="shss-status shss-status-' + esc(value) + '">' + esc(String(value).replace(/_/g, ' ')) + '</span>';
    const icon = (name, title, attrs) => '<button type="button" class="button shss-icon" title="' + esc(title) + '" aria-label="' + esc(title) + '" ' + attrs + '><span class="dashicons dashicons-' + esc(name) + '" aria-hidden="true"></span></button>';
    const button = (label, action, extra = '', primary = false) => '<button type="button" class="button ' + (primary ? 'button-primary' : '') + '" data-action="' + action + '" ' + extra + '>' + esc(label) + '</button>';
    const field = (label, control) => '<label class="shss-field"><span>' + esc(label) + '</span>' + control + '</label>';
    const input = (name, value = '', type = 'text', extra = '') => '<input type="' + type + '" name="' + esc(name) + '" value="' + esc(value) + '" ' + extra + '>';
    const textarea = (name, value = '', extra = '') => '<textarea name="' + esc(name) + '" ' + extra + '>' + esc(value) + '</textarea>';
    const select = (name, values, selected = '') => '<select name="' + esc(name) + '">' + Object.entries(values).map(([v, l]) => '<option value="' + esc(v) + '"' + (String(selected) === v ? ' selected' : '') + '>' + esc(l) + '</option>').join('') + '</select>';
    const check = (name, label, checked = false, value = '1') => '<label class="shss-check"><input type="checkbox" name="' + esc(name) + '" value="' + esc(value) + '"' + (checked ? ' checked' : '') + '> ' + esc(label) + '</label>';
    const empty = text => '<div class="shss-empty">' + esc(text) + '</div>';
    const table = (headers, rows) => '<div class="shss-table-wrap"><table class="shss-table"><thead><tr>' + headers.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows.map(row => '<tr>' + row.map(cell => '<td>' + cell + '</td>').join('') + '</tr>').join('') + '</tbody></table></div>';
    function date(value) { if (!value) return '—'; const d = new Date(value.replace(' ', 'T') + (value.endsWith('Z') ? '' : 'Z')); return Number.isNaN(d.getTime()) ? value : d.toLocaleString([], { timeZone: settings.timezone || 'Europe/Berlin', dateStyle: 'medium', timeStyle: 'short' }); }
    function notify(text, error = false) { const n = document.getElementById('shss-notice'); n.className = error ? 'shss-error' : 'shss-success'; n.textContent = text; n.scrollIntoView({ behavior: 'instant', block: 'nearest' }); }
    async function api(path, body, method) {
        const split = path.indexOf('?'); const resource = split < 0 ? path : path.slice(0, split);
        const query = new URLSearchParams(split < 0 ? '' : path.slice(split + 1)); const url = new URL(cfg.root);
        if (url.searchParams.has('rest_route')) url.searchParams.set('rest_route', url.searchParams.get('rest_route') + resource);
        else url.pathname += resource;
        query.forEach((value, key) => url.searchParams.set(key, value));
        const response = await fetch(url, { method: method || (body === undefined ? 'GET' : 'POST'), credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' }, body: body === undefined ? undefined : JSON.stringify(body) });
        const json = await response.json();
        if (!response.ok || json.code && json.message) throw new Error(json.message || 'Request failed.');
        return json;
    }
    const accountName = id => (accounts.find(a => Number(a.id) === Number(id)) || {}).name || '#' + id;
    function pagination(total, page, limit) { return '<div class="shss-pagination">' + icon('arrow-left-alt2', 'Previous page', 'data-action="previous" ' + (page <= 1 ? 'disabled' : '')) + '<span>' + page + ' / ' + Math.max(1, Math.ceil(total / limit)) + '</span>' + icon('arrow-right-alt2', 'Next page', 'data-action="next" ' + (page * limit >= total ? 'disabled' : '')) + '</div>'; }
    function destinations(selected = [], kind = 'standalone') {
        const provider = kind === 'video' || kind === 'community' ? 'youtube' : 'facebook';
        const list = accounts.filter(a => a.provider === provider && a.state === 'connected');
        return '<div class="shss-toolbar">' + button('Select all', 'dest-all') + button('Clear', 'dest-clear') + '</div><div class="shss-destinations">' + (list.length ? list.map(a => check('destination', a.name, selected.map(Number).includes(Number(a.id)), a.id)).join('') : '<span class="shss-muted">No connected ' + (provider === 'youtube' ? 'channels' : 'Pages') + '.</span>') + '</div>';
    }
    async function dashboard() {
        const data = await api('dashboard'); settings = { ...settings, ...data.settings }; accounts = data.accounts;
        document.getElementById('shss-mode').innerHTML = badge(settings.paused ? 'paused' : settings.dry_run || !settings.live_enabled ? 'draft mode' : 'live · approval required');
        const count = (type, state) => Number((data.counts[type].find(v => v.state === state) || {}).total || 0);
        const metrics = [['Drafts', count('items', 'draft'), 'library'], ['Awaiting approval', count('items', 'awaiting_approval'), 'library'], ['Published today', data.today_published, 'scheduled'], ['Scheduled', count('jobs', 'scheduled') + count('jobs', 'remote_scheduled'), 'scheduled'], ['Needs attention', count('jobs', 'failed') + count('jobs', 'review'), 'scheduled']];
        root.innerHTML = '<div class="shss-toolbar"><h2>Dashboard</h2><a class="button button-primary" href="' + href('create') + '">New draft</a>' + button('Run queue', 'run-queue') + '</div><div class="shss-metrics">' + metrics.map(m => '<a class="shss-metric" href="' + href(m[2]) + '"><strong>' + m[1] + '</strong>' + esc(m[0]) + '</a>').join('') + '</div><section class="shss-section"><h2>Connections</h2>' + (accounts.length ? table(['Account', 'Platform', 'Status', 'Last checked'], accounts.map(a => [esc(a.name), esc(a.provider), badge(a.state), esc(date(a.checked_at))])) : empty('No accounts connected.')) + '</section><section class="shss-section"><h2>Upcoming publications</h2>' + (data.upcoming.length ? table(['Content', 'Destination', 'Scheduled time', 'Status'], data.upcoming.map(j => ['<a href="' + href('create', j.item_id) + '">#' + j.item_id + '</a>', esc(accountName(j.account_id)), esc(date(j.due_at)), badge(j.state)])) : empty('No publications queued.')) + '</section><section class="shss-section"><h2>System</h2>' + table(['Version', 'Storage', 'Worker', 'Next WP-Cron run', 'Timezone'], [[esc(data.version), data.encryption ? 'Encrypted credentials available' : 'Encryption unavailable', data.action_scheduler ? 'Action Scheduler available' : 'WP-Cron', data.next_cron ? esc(new Date(data.next_cron * 1000).toLocaleString()) : 'Not scheduled', esc(settings.timezone)]]) + '</section>';
    }
    async function editor(id = 0, kind = 'standalone') {
        current = id ? await api('items/' + id) : { id: 0, uuid: crypto.randomUUID ? crypto.randomUUID() : '', version: 0, title: '', body: '', language: 'bn', kind, topic: '', source_id: 0, media_id: 0, metadata: { destinations: [], overrides: {}, include_link: true, video: { privacy: 'private', category_id: 27, tags: [], publish_at: '' } }, jobs: [], state: 'draft' };
        current.source_id = Number(current.source_id); current.media_id = Number(current.media_id);
        const m = current.metadata, video = m.video || {};
        root.innerHTML = '<div class="shss-toolbar"><h2>' + (current.id ? 'Edit draft #' + current.id : 'Create Post') + '</h2>' + badge(current.state) + '</div><form id="shss-editor" class="shss-form"><div class="shss-editor-layout"><div class="shss-fields">' + field('Internal title', input('title', current.title, 'text', 'required maxlength="255"')) + '<div class="shss-row">' + field('Content type', select('kind', { standalone: 'Original post', article: 'Article-based post', short: 'Short educational post', long: 'Long analysis', video: 'YouTube video', community: 'YouTube Community draft' }, current.kind)) + field('Language', select('language', { bn: 'Bengali', en: 'English', bilingual: 'Bilingual' }, current.language)) + '</div>' + field('Full text', textarea('body', current.body, 'class="shss-editor-text"')) + '<div id="shss-character-count" class="shss-muted"></div>' + field('Topic', input('topic', current.topic)) + '<section class="shss-section"><h3>Source article</h3>' + field('Find published content', input('article_search', '', 'search', 'autocomplete="off"')) + '<div id="shss-article-results" hidden></div>' + input('source_id', current.source_id, 'hidden') + '<p id="shss-source-label">' + (current.source_id ? '<a target="_blank" rel="noopener" href="' + esc(current.source_url) + '">Article #' + current.source_id + '</a>' : '') + '</p>' + check('include_link', 'Include verified article link', m.include_link) + '</section><section class="shss-section"><h3>Media</h3>' + input('media_id', current.media_id, 'hidden') + '<div class="shss-toolbar"><span id="shss-media-label">' + (current.media_id ? 'Attachment #' + current.media_id : 'No attachment') + '</span>' + button('Choose media', 'choose-media') + button('Remove', 'remove-media') + '</div></section><section class="shss-section" id="shss-video-fields" ' + (current.kind === 'video' ? '' : 'hidden') + '><h3>YouTube video</h3><div class="shss-row">' + field('Privacy', select('privacy', { private: 'Private', unlisted: 'Unlisted', public: 'Public' }, video.privacy || 'private')) + field('Video category ID', input('category_id', video.category_id || 27, 'number', 'min="1" max="999"')) + '</div>' + field('Tags, comma separated', input('tags', (video.tags || []).join(', '))) + field('YouTube publication time (' + esc(settings.timezone || 'Europe/Berlin') + ')', input('video_publish_at', '', 'datetime-local')) + check('made_for_kids', 'Made for kids', video.made_for_kids) + check('synthetic_media', 'Contains realistic altered/synthetic media', video.synthetic_media) + '</section></div><aside class="shss-fields"><section><h3>Destinations</h3><div id="shss-destination-fields">' + destinations(m.destinations, current.kind) + '</div></section><section id="shss-overrides"></section><section class="shss-section"><h3>Approval</h3>' + field('Local schedule (' + esc(settings.timezone || 'Europe/Berlin') + ')', input('due', '', 'datetime-local')) + '</section></aside></div><div class="shss-editor-actions"><button type="submit" class="button button-primary">Save draft</button>' + button('Submit for review', 'request-review') + button('Dry run', 'dry-run') + (current.kind === 'community' ? button('Copy text', 'copy-draft') : button(current.kind === 'video' ? 'Approve & upload now' : 'Publish Now', 'publish-now') + button('Approve & schedule', 'schedule')) + (current.id ? button('Duplicate', 'duplicate-current') : '') + '</div></form><div id="shss-editor-result"></div>' + (current.jobs.length ? '<section class="shss-section"><h2>Publication status</h2>' + jobTable(current.jobs.map(j => ({ ...j, item_id: current.id, kind: 'publish' }))) + '</section>' : '');
        renderOverrides(); updateCount();
        if (video.publish_at) root.querySelector('[name="video_publish_at"]').value = localInput(video.publish_at);
        if (current.jobs.some(j => Number(j.upload_started) || j.remote_id || ['publishing', 'published', 'review', 'remote_scheduled'].includes(j.state))) {
            root.querySelectorAll('#shss-editor input,#shss-editor textarea,#shss-editor select,#shss-editor button').forEach(el => el.disabled = true);
            const duplicate = root.querySelector('[data-action="duplicate-current"]'); if (duplicate) duplicate.disabled = false;
        }
    }
    function localInput(utc) { const d = new Date(utc.replace(' ', 'T') + 'Z'); const parts = new Intl.DateTimeFormat('sv-SE', { timeZone: settings.timezone || 'Europe/Berlin', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false }).format(d); return parts.replace(' ', 'T'); }
    function renderOverrides() {
        const holder = document.getElementById('shss-overrides'); if (!holder) return;
        const selected = [...root.querySelectorAll('[name="destination"]:checked')].map(i => Number(i.value));
        const previous = { ...(current.metadata.overrides || {}) };
        root.querySelectorAll('[data-override]').forEach(i => previous[i.dataset.override] = i.value);
        current.metadata.overrides = previous;
        holder.innerHTML = selected.map(id => field(accountName(id) + ' override', '<textarea data-override="' + id + '" rows="4">' + esc(previous[id] || '') + '</textarea>')).join('');
    }
    function updateCount() { const text = root.querySelector('[name="body"]'); const out = document.getElementById('shss-character-count'); if (text && out) out.textContent = Array.from(text.value).length.toLocaleString() + ' characters'; }
    function editorValues(state = 'draft') {
        const form = document.getElementById('shss-editor'); const data = new FormData(form); const overrides = {};
        root.querySelectorAll('[data-override]').forEach(e => { if (e.value.trim()) overrides[e.dataset.override] = e.value; });
        return { uuid: current.uuid, version: Number(current.version), title: data.get('title'), body: data.get('body'), kind: data.get('kind'), language: data.get('language'), topic: data.get('topic'), source_id: Number(data.get('source_id')), media_id: Number(data.get('media_id')), state, metadata: { destinations: data.getAll('destination').map(Number), overrides, include_link: data.has('include_link'), video: { privacy: data.get('privacy'), category_id: Number(data.get('category_id')), tags: String(data.get('tags') || '').split(',').map(s => s.trim()).filter(Boolean), publish_at: data.get('video_publish_at') || '', made_for_kids: data.has('made_for_kids'), synthetic_media: data.has('synthetic_media') } } };
    }
    async function saveEditor(state = 'draft') { const item = await api('items' + (current.id ? '/' + current.id : ''), editorValues(state)); current = item; history.replaceState(null, '', href('create', item.id)); return item; }
    async function library() {
        const q = document.getElementById('shss-query')?.value || ''; const state = document.getElementById('shss-state-filter')?.value || '';
        const data = await api('items?page=' + currentPage + '&q=' + encodeURIComponent(q) + '&state=' + encodeURIComponent(state));
        root.innerHTML = '<div class="shss-toolbar"><h2>Content Library</h2><a class="button button-primary" href="' + href('create') + '">New draft</a></div><div class="shss-toolbar">' + input('query', q, 'search', 'id="shss-query" placeholder="Search drafts" style="max-width:300px"') + '<span style="max-width:220px">' + select('state', { '': 'All states', draft: 'Draft', awaiting_approval: 'Awaiting approval', scheduled: 'Scheduled', published: 'Published', failed: 'Failed', review: 'Needs review' }, state).replace('<select ', '<select id="shss-state-filter" ') + '</span>' + button('Filter', 'filter') + '</div>' + (data.items.length ? table(['Title', 'Language / type', 'Topic', 'Status', 'Updated', 'Actions'], data.items.map(i => ['<a href="' + href('create', i.id) + '"><strong>' + esc(i.title) + '</strong></a>', esc(i.language) + '<small>' + esc(i.kind) + '</small>', esc(i.topic), badge(i.state), esc(date(i.updated_at)), '<div class="shss-actions">' + icon('edit', 'Edit draft', 'data-action="edit" data-id="' + i.id + '"') + icon('admin-page', 'Duplicate', 'data-action="duplicate" data-id="' + i.id + '"') + '</div>'])) : empty('No content matches this filter.')) + pagination(data.total, data.page, 25);
    }
    function jobTable(jobs) {
        return table(['Content / job', 'Destination', 'Status', 'Scheduled time', 'Result', 'Actions'], jobs.map(j => {
            const channel = accounts.find(a => Number(a.id) === Number(j.account_id))?.provider === 'youtube';
            const cancel = ['scheduled', 'failed'].includes(j.state) && !j.remote_id && !Number(j.upload_started);
            const retry = j.state === 'failed' && (!j.remote_id || channel);
            return ['<a href="' + href(j.item_id ? 'create' : 'comments', j.item_id) + '">' + (j.item_id ? '#' + j.item_id : 'Reply') + '</a><small>Job #' + j.id + '</small>', esc(accountName(j.account_id)), badge(j.state), esc(date(j.due_at)), (j.remote_url ? '<a href="' + esc(j.remote_url) + '" target="_blank" rel="noopener">View publication</a>' : '') + (j.error ? '<small>' + esc(j.error) + '</small>' : ''), '<div class="shss-actions">' + (cancel ? icon('no-alt', 'Cancel job', 'data-action="job-cancel" data-id="' + j.id + '"') : '') + (retry ? icon('update', j.remote_id ? 'Recheck video visibility' : 'Retry failed job', 'data-action="job-retry" data-id="' + j.id + '"') : '') + (j.state === 'review' ? button('Reconcile', 'job-reconcile', 'data-id="' + j.id + '"') : '') + '</div>'];
        }));
    }
    async function scheduled() {
        const state = document.getElementById('shss-state-filter')?.value || ''; const data = await api('jobs?page=' + currentPage + '&state=' + encodeURIComponent(state));
        root.innerHTML = '<div class="shss-toolbar"><h2>Scheduled Posts</h2>' + button('Run queue', 'run-queue') + button('Refresh', 'refresh') + '</div><div class="shss-toolbar"><span style="max-width:240px">' + select('state', { '': 'All jobs', scheduled: 'Scheduled', remote_scheduled: 'Scheduled on YouTube', publishing: 'Publishing', published: 'Published', review: 'Needs review', failed: 'Failed', cancelled: 'Cancelled' }, state).replace('<select ', '<select id="shss-state-filter" ') + '</span>' + button('Filter', 'filter') + '</div>' + (data.items.length ? jobTable(data.items) : empty('No publication jobs.')) + pagination(data.total, data.page, 50);
    }
    async function accountView(provider) {
        accounts = await api('accounts'); const list = accounts.filter(a => a.provider === provider);
        const youtube = provider === 'youtube';
        root.innerHTML = '<div class="shss-toolbar"><h2>' + (youtube ? 'YouTube Channels' : 'Facebook Pages') + '</h2><a class="button button-primary" href="' + esc(youtube ? cfg.connectGoogle : cfg.connectFacebook) + '">Connect ' + (youtube ? 'YouTube channel' : 'Facebook Pages') + '</a>' + (!youtube ? button('Discover more Pages', 'discover-pages') : '<a class="button" href="' + href('create') + '&kind=community">Community draft</a>') + '</div>' + (list.length ? '<div class="shss-accounts">' + list.map(a => '<article class="shss-account"><div class="shss-account-heading">' + (a.avatar ? '<img class="shss-avatar" src="' + esc(a.avatar) + '" alt="" referrerpolicy="no-referrer">' : '<span class="dashicons dashicons-' + (youtube ? 'video-alt3' : 'facebook-alt') + '" aria-hidden="true"></span>') + '<div><h3>' + esc(a.name) + '</h3><span class="shss-muted">' + esc(a.remote_id) + '</span></div></div><p>' + badge(a.state) + '</p><div class="shss-toolbar">' + button('Test connection', 'account-test', 'data-id="' + a.id + '"') + button(youtube ? 'Sync videos' : 'Sync posts', 'account-sync', 'data-id="' + a.id + '"') + button('Disconnect', 'account-disconnect', 'data-id="' + a.id + '"') + '</div></article>').join('') + '</div>' : empty('No ' + (youtube ? 'channels' : 'Pages') + ' connected.')) + '<div id="shss-account-detail"></div>';
        for (const a of list) if (a.metadata[youtube ? 'videos' : 'posts']?.length) renderRemoteContent(a, a.metadata[youtube ? 'videos' : 'posts']);
    }
    function renderRemoteContent(account, items) {
        const detail = document.getElementById('shss-account-detail'); if (!detail) return;
        const old = detail.querySelector('[data-remote-account="' + account.id + '"]'); if (old) old.remove();
        const youtube = account.provider === 'youtube'; const next = account.metadata[youtube ? 'videos_next' : 'posts_after'] || '';
        const html = '<section class="shss-section" data-remote-account="' + account.id + '"><h2>' + esc(account.name) + '</h2>' + table([youtube ? 'Video' : 'Post', 'Statistics', 'Actions'], items.map(item => {
            const title = youtube ? item.snippet?.title : item.message || item.id;
            const url = youtube ? 'https://www.youtube.com/watch?v=' + encodeURIComponent(item.id) : item.permalink_url;
            return ['<a target="_blank" rel="noopener" href="' + esc(url) + '">' + esc(title) + '</a>', youtube ? esc(item.statistics?.viewCount || 0) + ' views · ' + esc(item.statistics?.commentCount || 0) + ' comments' : esc(item.reactions?.summary?.total_count || 0) + ' reactions · ' + esc(item.comments?.summary?.total_count || 0) + ' comments', youtube ? button('Edit metadata', 'video-edit', 'data-account="' + account.id + '" data-id="' + esc(item.id) + '"') : button('Fetch comments', 'fetch-comments', 'data-account="' + account.id + '" data-post="' + esc(item.id) + '"')];
        })) + (next ? '<div class="shss-toolbar">' + button('Next batch', 'account-more', 'data-id="' + account.id + '" data-cursor="' + esc(next) + '"') + '</div>' : '') + '</section>';
        detail.insertAdjacentHTML('beforeend', html);
    }
    async function studio() {
        root.innerHTML = '<div class="shss-toolbar"><h2>AI Content Studio</h2>' + badge(settings.ai_provider || 'manual') + '</div><form id="shss-studio" class="shss-form shss-fields"><div class="shss-three">' + field('Content type', select('kind', { article: 'Article-based post', standalone: 'Original standalone', short: 'Short educational', long: 'Long analytical', community: 'Community draft' }, 'article')) + field('Language', select('language', { bn: 'Bengali', en: 'English', bilingual: 'Bilingual' }, 'bn')) + field('Length', select('length', { short: 'Short', medium: 'Medium', long: 'Long' }, 'medium')) + '</div>' + field('Source article', input('article_search', '', 'search', 'autocomplete="off"')) + '<div id="shss-article-results" hidden></div>' + input('source_id', 0, 'hidden') + '<div id="shss-source-label"></div>' + field('Topic', input('topic', '', 'text', 'list="shss-topics"')) + '<datalist id="shss-topics">' + ['What is an argument?', 'Logical fallacies', 'Deductive and inductive reasoning', 'Validity and soundness', 'Burden of proof', 'Straw-man fallacy', 'Ad hominem', 'Circular reasoning', 'Appeal to ignorance', 'False dilemma', 'Confirmation bias', 'Scientific skepticism', 'Atheism and philosophy of religion', 'Humanism and secular ethics', 'Religious claims and textual criticism', 'Human rights and gender equality', 'Freedom of expression', 'Social injustice and discrimination', 'Scientific literacy and pseudoscience'].map(t => '<option value="' + esc(t) + '">').join('') + '</datalist><div class="shss-three">' + field('Style', select('style', { analytical: 'Analytical', educational: 'Educational', debate: 'Debate', question: 'Question-based' })) + field('Tone', select('tone', { critical: 'Critical', formal: 'Formal', accessible: 'Accessible' }, 'accessible')) + field('Topic category', input('topic_category')) + '</div>' + field('Target audience', input('audience', 'General readers')) + field('Writing instructions', textarea('instructions', '', 'rows="4"')) + '<div class="shss-row">' + check('include_link', 'Include article link', true) + check('hashtags', 'Include relevant hashtags') + '</div><div id="shss-destination-fields">' + destinations([], 'article') + '</div><div><button type="submit" class="button button-primary">Generate review draft</button></div></form>';
    }
    async function calendar() {
        const month = document.getElementById('shss-month')?.value || new Date().toISOString().slice(0, 7);
        const data = await api('calendar?month=' + month); const first = new Date(month + '-01T12:00:00Z'), days = new Date(first.getUTCFullYear(), first.getUTCMonth() + 1, 0).getUTCDate();
        const offset = (first.getUTCDay() + 6) % 7; const cells = Array.from({ length: offset }, () => '<div class="shss-calendar-day"></div>');
        for (let day = 1; day <= days; day++) {
            const key = month + '-' + String(day).padStart(2, '0'); const jobs = data.items.filter(j => localInput(j.due_at).slice(0, 10) === key);
            cells.push('<div class="shss-calendar-day"><strong>' + day + '</strong>' + jobs.map(j => '<a href="' + href('create', j.item_id) + '">' + esc(localInput(j.due_at).slice(11)) + ' · ' + esc(j.title || 'Reply') + ' ' + badge(j.state) + '</a>').join('') + '</div>');
        }
        rulesData = await api('rules');
        root.innerHTML = '<div class="shss-toolbar"><h2>Content Calendar</h2>' + input('month', month, 'month', 'id="shss-month" style="max-width:200px"') + button('Refresh', 'refresh') + '</div><div class="shss-calendar-scroll"><div class="shss-calendar">' + ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(d => '<div class="shss-calendar-day shss-calendar-label">' + d + '</div>').join('') + cells.join('') + '</div></div><section class="shss-section"><div class="shss-toolbar"><h2>Recurring review drafts</h2>' + button('New schedule', 'rule-new') + '</div>' + table(['Name', 'Language / time', 'Mode', 'Next occurrence', 'State', 'Actions'], rulesData.map(r => { const c = JSON.parse(r.config); return [esc(r.name), esc(c.language.toUpperCase() + ' · ' + c.time + ' ' + c.timezone), esc(c.mode), esc(date(r.next_at)), badge(Number(r.enabled) ? 'enabled' : 'paused'), icon('edit', 'Edit schedule', 'data-action="rule-edit" data-id="' + r.id + '"') + icon('trash', 'Delete schedule', 'data-action="rule-delete" data-id="' + r.id + '"')]; })) + '</section><div id="shss-rule-editor"></div>';
    }
    function ruleEditor(id = 0) {
        const rule = rulesData.find(r => Number(r.id) === Number(id)); const c = rule ? JSON.parse(rule.config) : { language: 'bn', frequency: 'daily', time: '09:00', weekdays: [1, 2, 3, 4, 5, 6, 7], topics: [], destinations: [], mode: 'alternating' };
        document.getElementById('shss-rule-editor').innerHTML = '<form id="shss-rule" data-id="' + id + '" class="shss-form shss-fields shss-section"><h2>' + (id ? 'Edit recurrence' : 'New recurrence') + '</h2>' + field('Schedule name', input('name', rule?.name || '', 'text', 'required')) + '<div class="shss-three">' + field('Language', select('language', { bn: 'Bengali', en: 'English', bilingual: 'Bilingual' }, c.language)) + field('Frequency', select('frequency', { daily: 'Daily', weekly: 'Weekly', custom: 'Selected weekdays' }, c.frequency)) + field('Time (' + esc(settings.timezone) + ')', input('time', c.time, 'time', 'required')) + '</div><div class="shss-toolbar">' + ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d, i) => check('weekday', d, c.weekdays.includes(i + 1), i + 1)).join('') + '</div>' + field('Content rotation', select('mode', { alternating: 'Alternate articles / original topics', article: 'Articles', standalone: 'Original topics' }, c.mode)) + field('Topics, one per line', textarea('topics', c.topics.join('\n'), 'rows="5"')) + destinations(c.destinations) + check('enabled', 'Enable draft generation', Boolean(Number(rule?.enabled))) + '<div><button class="button button-primary" type="submit">Save schedule</button></div></form>';
        document.getElementById('shss-rule-editor').scrollIntoView({ block: 'start' });
    }
    async function comments() {
        const selected = document.getElementById('shss-comment-account')?.value || ''; const state = document.getElementById('shss-state-filter')?.value || '';
        const data = await api('comments?page=' + currentPage + '&account_id=' + selected + '&state=' + encodeURIComponent(state));
        root.innerHTML = '<div class="shss-toolbar"><h2>Comments & Replies</h2>' + button('Refresh', 'refresh') + '</div><div class="shss-toolbar"><span style="max-width:280px">' + select('account', { '': 'All accounts', ...Object.fromEntries(accounts.map(a => [a.id, a.name])) }, selected).replace('<select ', '<select id="shss-comment-account" ') + '</span><span style="max-width:220px">' + select('state', { '': 'All comments', new: 'New', awaiting_approval: 'Awaiting approval', scheduled: 'Reply queued', replied: 'Replied' }, state).replace('<select ', '<select id="shss-state-filter" ') + '</span>' + button('Filter', 'filter') + button('Fetch YouTube comments', 'fetch-youtube-comments') + '</div><div id="shss-comment-pagination"></div>' + (data.items.length ? data.items.map(c => '<article class="shss-comment" data-comment="' + c.id + '"><header><strong>' + esc(c.author_name || 'Commenter') + '</strong><span>' + esc(accountName(c.account_id)) + '</span>' + badge(c.state) + '<span class="shss-muted">' + esc(c.language.toUpperCase()) + ' · ' + esc(c.category) + '</span>' + (c.remote_url ? '<a href="' + esc(c.remote_url) + '" target="_blank" rel="noopener">View comment</a>' : '') + '</header><div class="shss-comment-text">' + esc(c.body || '[Retained reply proof; old comment text removed]') + '</div><details><summary>Conversation context</summary><pre>' + esc(JSON.stringify(JSON.parse(c.context || '{}'), null, 2)) + '</pre>' + button('Fetch replies', 'comment-replies', 'data-id="' + c.id + '"') + '<pre class="shss-replies"></pre></details>' + (c.reply_id ? '<p>Reply ID: ' + esc(c.reply_id) + '</p>' : textarea('reply_' + c.id, c.draft, 'data-reply="' + c.id + '" rows="4"') + '<div class="shss-toolbar">' + button('AI reply draft', 'comment-generate', 'data-id="' + c.id + '"') + button('Save reply draft', 'comment-save', 'data-id="' + c.id + '"') + button('Approve & Reply', 'comment-approve', 'data-id="' + c.id + '"', true) + '</div>') + '<div class="shss-toolbar">' + (accounts.find(a => Number(a.id) === Number(c.account_id))?.provider === 'facebook' ? button('Hide', 'comment-moderate', 'data-id="' + c.id + '" data-mode="hide"') + button('Unhide', 'comment-moderate', 'data-id="' + c.id + '" data-mode="unhide"') : button('Hold for review', 'comment-moderate', 'data-id="' + c.id + '" data-mode="heldForReview"')) + '</div></article>').join('') : empty('No imported comments.')) + pagination(data.total, data.page, 25);
    }
    async function analytics() {
        const data = await api('analytics');
        root.innerHTML = '<div class="shss-toolbar"><h2>Analytics</h2>' + badge('locally tracked usage') + '</div><section class="shss-section"><h2>API usage · last 30 days</h2>' + (data.usage.length ? table(['Date', 'Provider / model', 'Quota bucket', 'Units', 'Input / output tokens', 'Estimated cost (configured rates)'], data.usage.map(u => [esc(u.day), esc(u.provider) + '<small>' + esc(u.model) + '</small>', esc(u.bucket), esc(u.units), esc(u.input_tokens) + ' / ' + esc(u.output_tokens), u.estimated_cost == null ? 'Not configured' : '$' + Number(u.estimated_cost).toFixed(4)])) : empty('No API usage recorded.')) + '</section><section class="shss-section"><h2>Publication results</h2>' + (data.publications.length ? table(['Date', 'Status', 'Jobs'], data.publications.map(p => [esc(p.day), badge(p.state), esc(p.total)])) : empty('No publication results.')) + '</section><section class="shss-section"><h2>Platform statistics</h2>' + table(['Account', 'Platform', 'Statistics', 'Last sync'], data.accounts.map(a => [esc(a.name), esc(a.provider), '<pre>' + esc(JSON.stringify(a.metadata.statistics || {}, null, 2)) + '</pre>', esc(date(a.metadata.synced_at || a.checked_at))])) + '</section>';
    }
    async function logs() {
        const level = document.getElementById('shss-level')?.value || ''; const data = await api('logs?page=' + currentPage + '&level=' + level);
        root.innerHTML = '<div class="shss-toolbar"><h2>Activity Logs</h2><span style="max-width:180px">' + select('level', { '': 'All levels', info: 'Info', warning: 'Warning', error: 'Error' }, level).replace('<select ', '<select id="shss-level" ') + '</span>' + button('Filter', 'filter') + '</div>' + (data.items.length ? table(['Time', 'Level', 'Event', 'Message', 'Context'], data.items.map(l => [esc(date(l.created_at)), badge(l.level), esc(l.event), esc(l.message), '<pre>' + esc(l.context) + '</pre>'])) : empty('No matching activity.')) + pagination(data.total, data.page, 50);
    }
    async function settingsView() {
        if (!cfg.canConfigure) { root.innerHTML = empty('Administrator access required.'); return; }
        settings = await api('settings');
        const secret = (provider, label) => '<div class="shss-field"><label class="shss-field"><span>' + esc(label) + '</span>' + input(provider + '_secret', '', 'password', 'autocomplete="new-password" placeholder="' + (settings[provider + '_secret_stored'] ? 'Stored value retained' : 'Not configured') + '"') + '</label>' + check('clear_' + provider, 'Clear stored value') + '</div>';
        root.innerHTML = '<div class="shss-toolbar"><h2>Settings</h2></div><form id="shss-settings" class="shss-settings"><section class="shss-section"><h2>Publishing controls</h2><div class="shss-fields">' + check('live_enabled', 'Enable live publishing', settings.live_enabled) + check('dry_run', 'Dry-run mode', settings.dry_run) + check('paused', 'Pause all background work', settings.paused) + field('Timezone', input('timezone', settings.timezone)) + '<div>' + badge('human approval required') + '</div></div></section><section class="shss-section"><h2>Facebook application</h2><div class="shss-fields shss-row">' + field('App ID', input('facebook_app_id', settings.facebook_app_id)) + secret('facebook', 'App secret') + field('Facebook Login for Business config ID', input('facebook_config_id', settings.facebook_config_id)) + field('Graph API version', input('graph_version', settings.graph_version)) + check('facebook_comments', 'Request comment management permissions', settings.facebook_comments) + check('facebook_insights', 'Request insights permission', settings.facebook_insights) + field('OAuth callback', input('facebook_callback', settings.facebook_callback, 'url', 'readonly')) + '</div></section><section class="shss-section"><h2>Google / YouTube application</h2><div class="shss-fields shss-row">' + field('OAuth client ID', input('google_client_id', settings.google_client_id)) + secret('google', 'OAuth client secret') + check('youtube_upload', 'Request video upload permission', settings.youtube_upload) + check('youtube_manage', 'Request video management permission', settings.youtube_manage) + check('youtube_comments', 'Request comment reply permission', settings.youtube_comments) + field('OAuth callback', input('google_callback', settings.google_callback, 'url', 'readonly')) + '</div></section><section class="shss-section"><h2>AI providers</h2><div class="shss-fields">' + field('Active provider', select('ai_provider', { manual: 'Manual', openai: 'OpenAI', anthropic: 'Anthropic Claude', ollama: 'Ollama' }, settings.ai_provider)) + field('Model ID', input('ai_model', settings.ai_model)) + check('ai_authorized', 'Authorize sending selected article and comment text to the selected provider', settings.ai_authorized) + '<div class="shss-row">' + secret('openai', 'OpenAI API key') + secret('anthropic', 'Anthropic API key') + field('Ollama HTTPS endpoint', input('ollama_url', settings.ollama_url, 'url')) + secret('ollama', 'Ollama proxy API token') + '</div><div class="shss-three">' + field('Maximum output tokens', input('max_output_tokens', settings.max_output_tokens, 'number', 'min="128" max="16000"')) + field('Input price / 1M tokens (USD)', input('input_price', settings.input_price, 'number', 'min="0" step="0.001"')) + field('Output price / 1M tokens (USD)', input('output_price', settings.output_price, 'number', 'min="0" step="0.001"')) + '</div>' + field('Editorial policy', textarea('editorial_policy', settings.editorial_policy, 'rows="7"')) + '</div></section><section class="shss-section"><h2>Retention & reply limits</h2><div class="shss-three">' + field('Retention (days)', input('retention_days', settings.retention_days, 'number', 'min="7" max="365"')) + field('Daily reply limit', input('daily_reply_limit', settings.daily_reply_limit, 'number', 'min="0" max="100"')) + field('Per-person cooldown (hours)', input('user_cooldown_hours', settings.user_cooldown_hours, 'number', 'min="24" max="720"')) + '</div></section><div class="shss-editor-actions"><button class="button button-primary" type="submit">Save settings</button>' + button('Test AI connection', 'test-ai') + button('Export settings', 'export-settings') + '<label class="button">Import settings<input type="file" id="shss-import" accept="application/json,.json" hidden></label></div></form>';
    }
    function videoEditor(accountId, id) {
        const account = accounts.find(a => Number(a.id) === Number(accountId)); const video = account?.metadata.videos?.find(v => v.id === id); if (!video) throw new Error('Sync this channel again to load the video.');
        const holder = document.getElementById('shss-account-detail');
        holder.insertAdjacentHTML('afterbegin', '<form id="shss-video-edit" data-account="' + accountId + '" data-id="' + esc(id) + '" class="shss-section shss-form shss-fields"><h2>Edit video metadata</h2>' + field('Title', input('title', video.snippet.title, 'text', 'required maxlength="100"')) + field('Description', textarea('description', video.snippet.description, 'rows="8" maxlength="5000"')) + field('Tags', input('tags', (video.snippet.tags || []).join(', '))) + field('Privacy', select('privacy', { private: 'Private', public: 'Public', unlisted: 'Unlisted' }, video.status.privacyStatus)) + field('Publish at (' + esc(settings.timezone) + ')', input('publish_at', video.status.publishAt ? localInput(video.status.publishAt.replace('T', ' ').replace('Z', '')) : '', 'datetime-local')) + '<div><button type="submit" class="button button-primary">Approve & update video</button></div></form>');
        document.getElementById('shss-video-edit').scrollIntoView({ block: 'start' });
    }
    async function load() {
        const token = ++generation; root.setAttribute('aria-busy', 'true');
        try {
            if (!accounts.length) accounts = await api('accounts');
            if (cfg.canConfigure && !Object.keys(settings).length) settings = await api('settings');
            if (!cfg.canConfigure && !Object.keys(settings).length) settings = (await api('dashboard')).settings;
            if (token !== generation) return;
            switch (cfg.view) {
                case 'create': { const params = new URLSearchParams(location.search); await editor(Number(params.get('item')) || 0, params.get('kind') === 'community' ? 'community' : 'standalone'); break; }
                case 'library': await library(); break;
                case 'scheduled': await scheduled(); break;
                case 'facebook': await accountView('facebook'); break;
                case 'youtube': await accountView('youtube'); break;
                case 'studio': await studio(); break;
                case 'calendar': await calendar(); break;
                case 'comments': await comments(); break;
                case 'analytics': await analytics(); break;
                case 'logs': await logs(); break;
                case 'settings': await settingsView(); break;
                default: await dashboard();
            }
        } catch (e) { notify(e.message, true); if (!root.textContent.trim()) root.innerHTML = empty('This view could not be loaded.'); }
        finally { root.setAttribute('aria-busy', 'false'); }
    }
    async function perform(action, el) {
        const id = Number(el.dataset.id);
        if (action === 'refresh') return load();
        if (action === 'filter') { currentPage = 1; return load(); }
        if (action === 'previous' || action === 'next') { currentPage += action === 'next' ? 1 : -1; return load(); }
        if (action === 'edit') { location.href = href('create', id); return; }
        if (action === 'duplicate' || action === 'duplicate-current') { const item = await api('items/' + (id || current.id) + '/duplicate', {}); location.href = href('create', item.id); return; }
        if (action === 'dest-all' || action === 'dest-clear') { root.querySelectorAll('[name="destination"]').forEach(i => i.checked = action === 'dest-all'); renderOverrides(); return; }
        if (action === 'choose-media') { const media = wp.media({ title: 'Select publication media', multiple: false, library: { type: root.querySelector('[name="kind"]')?.value === 'video' ? 'video' : 'image' } }); media.on('select', () => { const item = media.state().get('selection').first().toJSON(); root.querySelector('[name="media_id"]').value = item.id; document.getElementById('shss-media-label').textContent = item.filename || 'Attachment #' + item.id; }); media.open(); return; }
        if (action === 'remove-media') { root.querySelector('[name="media_id"]').value = 0; document.getElementById('shss-media-label').textContent = 'No attachment'; return; }
        if (action === 'copy-draft') { await navigator.clipboard.writeText(root.querySelector('[name="body"]').value); notify('Draft text copied.'); return; }
        if (action === 'request-review') { const item = await saveEditor('awaiting_approval'); await editor(item.id); notify('Draft is awaiting human approval.'); return; }
        if (['dry-run', 'publish-now', 'schedule'].includes(action)) {
            const due = root.querySelector('[name="due"]').value;
            const item = await saveEditor();
            const result = action === 'dry-run' ? await api('items/' + item.id + '/dry-run', {}) : await api('items/' + item.id + '/approve', { version: Number(item.version), now: action === 'publish-now', due });
            await editor(item.id);
            if (action === 'dry-run') document.getElementById('shss-editor-result').innerHTML = '<pre class="shss-result">' + esc(JSON.stringify(result, null, 2)) + '</pre>';
            else notify(result.jobs?.every(j => j.state === 'published') ? 'Publication confirmed.' : 'Approval saved. Review the publication status below.');
            return;
        }
        if (action === 'run-queue') { const result = await api('queue/run', {}); notify(result.message); return load(); }
        if (action.startsWith('job-')) {
            let input = {};
            if (action === 'job-cancel' && !confirm('Cancel this local pending job?')) return;
            if (action === 'job-reconcile') {
                const remote = prompt('Confirmed remote post/video ID. Leave empty only if you verified nothing was published.'); if (remote === null) return;
                input = remote.trim() ? { remote_id: remote.trim() } : { confirmed_not_published: confirm('I checked the remote platform and confirm that this job did not publish. Retrying can create a duplicate if this is wrong.') };
            }
            await api('jobs/' + id + '/' + action.replace('job-', ''), input); notify('Queue job updated.'); return load();
        }
        if (action === 'discover-pages') { const result = await api('accounts/discover-facebook', {}); notify(result.saved + ' Pages saved.' + (result.has_more ? ' More Pages are available.' : '')); return load(); }
        if (action.startsWith('account-')) {
            if (action === 'account-disconnect' && !confirm('Remove this account’s local credentials and cancel its pending local jobs?')) return;
            const command = action === 'account-more' ? 'sync' : action.replace('account-', '');
            const result = await api('accounts/' + id + '/' + command, { cursor: el.dataset.cursor || '' });
            if (command === 'sync') { accounts = await api('accounts'); const account = accounts.find(a => Number(a.id) === id); renderRemoteContent(account, result.items); notify('Platform content synchronized.'); return; }
            accounts = await api('accounts'); await load(); notify(result.message || 'Account disconnected.'); return;
        }
        if (action === 'video-edit') { videoEditor(Number(el.dataset.account), el.dataset.id); return; }
        if (action === 'fetch-comments') { const result = await api('accounts/' + Number(el.dataset.account) + '/comments', { post_id: el.dataset.post, cursor: el.dataset.cursor || '' }); notify(result.saved + ' comments imported.'); if (result.next) { el.dataset.cursor = result.next; el.textContent = 'Fetch next comments'; } return; }
        if (action === 'fetch-youtube-comments') {
            const account = Number(document.getElementById('shss-comment-account').value);
            if (!account || accounts.find(a => Number(a.id) === account)?.provider !== 'youtube') throw new Error('Select one YouTube channel first.');
            const result = await api('accounts/' + account + '/comments', { cursor: el.dataset.cursor || '' }); await comments(); notify(result.saved + ' comments imported.');
            if (result.next) document.getElementById('shss-comment-pagination').innerHTML = button('Fetch next comment batch', 'fetch-youtube-comments', 'data-cursor="' + esc(result.next) + '"'); return;
        }
        if (action.startsWith('comment-')) {
            const parent = root.querySelector('[data-comment="' + id + '"]');
            if (action === 'comment-save' || action === 'comment-approve') {
                await api('comments/' + id, { draft: parent.querySelector('[data-reply]').value });
                if (action === 'comment-approve') await api('comments/' + id + '/approve', {});
            } else if (action === 'comment-generate') await api('comments/' + id + '/generate', {});
            else if (action === 'comment-replies') { const result = await api('comments/' + id + '/replies', { cursor: el.dataset.cursor || '' }); parent.querySelector('.shss-replies').textContent = JSON.stringify(result.items || result.data || [], null, 2); const next = result.nextPageToken || (result.paging?.next ? result.paging.cursors?.after : ''); if (next) el.dataset.cursor = next; return; }
            else if (action === 'comment-moderate') { if (!confirm('Apply this moderation change on the remote platform?')) return; await api('comments/' + id + '/moderate', { action: el.dataset.mode }); }
            notify('Comment action completed.'); return comments();
        }
        if (action === 'rule-new' || action === 'rule-edit') { ruleEditor(id || 0); return; }
        if (action === 'rule-delete') { if (confirm('Delete this draft-generation schedule?')) { await api('rules/' + id, {}, 'DELETE'); await calendar(); } return; }
        if (action === 'test-ai') { const result = await api('ai/test', {}); notify(result.message); return; }
        if (action === 'export-settings') { const result = await api('settings/export'); const url = URL.createObjectURL(new Blob([JSON.stringify(result, null, 2)], { type: 'application/json' })); const a = document.createElement('a'); a.href = url; a.download = 'shongshoy-social-settings.json'; a.click(); URL.revokeObjectURL(url); return; }
    }
    root.addEventListener('click', async event => {
        const el = event.target.closest('[data-action]'); if (!el || el.disabled) return; event.preventDefault(); if (actionBusy) return;
        actionBusy = true; root.inert = true; el.disabled = true;
        try { await perform(el.dataset.action, el); } catch (e) { notify(e.message, true); } finally { root.inert = false; actionBusy = false; if (el.isConnected) el.disabled = false; }
    });
    root.addEventListener('submit', async event => {
        event.preventDefault(); const form = event.target; const submit = form.querySelector('[type="submit"]'); if (actionBusy || submit?.disabled) return;
        actionBusy = true; root.inert = true; if (submit) submit.disabled = true;
        try {
            const fd = new FormData(form);
            if (form.id === 'shss-editor') { const item = await saveEditor(); await editor(item.id); notify('Draft saved. Nothing was published.'); }
            if (form.id === 'shss-studio') { const data = Object.fromEntries(fd); data.source_id = Number(data.source_id); data.include_link = fd.has('include_link'); data.hashtags = fd.has('hashtags'); data.destinations = fd.getAll('destination').map(Number); const item = await api('ai/generate', data); location.href = href('create', item.id); }
            if (form.id === 'shss-settings') { const data = Object.fromEntries(fd); form.querySelectorAll('input[type="checkbox"]').forEach(c => data[c.name] = c.checked); ['max_output_tokens', 'retention_days', 'daily_reply_limit', 'user_cooldown_hours', 'input_price', 'output_price'].forEach(key => data[key] = Number(data[key])); settings = await api('settings', data); await settingsView(); notify('Settings saved.'); }
            if (form.id === 'shss-rule') { const data = Object.fromEntries(fd); data.weekdays = fd.getAll('weekday').map(Number); data.destinations = fd.getAll('destination').map(Number); data.topics = String(data.topics || '').split('\n').map(t => t.trim()).filter(Boolean); data.enabled = fd.has('enabled'); await api('rules' + (Number(form.dataset.id) ? '/' + Number(form.dataset.id) : ''), data); await calendar(); notify('Recurring draft schedule saved. Human approval remains required.'); }
            if (form.id === 'shss-video-edit') { const data = Object.fromEntries(fd); data.video_id = form.dataset.id; data.tags = String(data.tags).split(',').map(t => t.trim()).filter(Boolean); await api('accounts/' + Number(form.dataset.account) + '/video', data); notify('YouTube accepted the metadata update. Sync videos to refresh the listing.'); }
        } catch (e) { notify(e.message, true); } finally { root.inert = false; actionBusy = false; if (submit?.isConnected) submit.disabled = false; }
    });
    let searchTimer;
    root.addEventListener('input', event => {
        if (event.target.name === 'body') updateCount();
        if (event.target.name === 'article_search') {
            clearTimeout(searchTimer); const query = event.target.value;
            searchTimer = setTimeout(async () => {
                try { const language = root.querySelector('[name="language"]')?.value; const items = await api('articles?q=' + encodeURIComponent(query) + '&language=' + (language === 'bilingual' ? '' : language || '')); const out = document.getElementById('shss-article-results'); if (!out) return; out.hidden = false; out.className = 'shss-search-results'; out.innerHTML = items.map(i => '<button type="button" data-source="' + i.id + '" data-title="' + esc(i.title) + '" data-url="' + esc(i.url) + '">' + esc(i.title) + '<small> [' + esc(i.language || i.type) + ']</small></button>').join('') || empty('No published articles found.'); } catch (e) { notify(e.message, true); }
            }, 350);
        }
    });
    root.addEventListener('click', event => { const source = event.target.closest('[data-source]'); if (!source) return; root.querySelector('[name="source_id"]').value = source.dataset.source; const label = document.getElementById('shss-source-label'); label.textContent = source.dataset.title; document.getElementById('shss-article-results').hidden = true; if (root.querySelector('[name="title"]') && !root.querySelector('[name="title"]').value) root.querySelector('[name="title"]').value = source.dataset.title; });
    root.addEventListener('change', async event => {
        if (event.target.name === 'destination') renderOverrides();
        if (event.target.name === 'kind') {
            const kind = event.target.value; const holder = document.getElementById('shss-destination-fields');
            if (holder) holder.innerHTML = destinations([], kind);
            document.getElementById('shss-video-fields')?.toggleAttribute('hidden', kind !== 'video');
            const actions = root.querySelector('.shss-editor-actions');
            if (current && actions && root.querySelector('#shss-editor')) {
                actions.querySelectorAll('[data-action="publish-now"],[data-action="schedule"],[data-action="copy-draft"]').forEach(el => el.remove());
                const controls = kind === 'community' ? button('Copy text', 'copy-draft') : button(kind === 'video' ? 'Approve & upload now' : 'Publish Now', 'publish-now') + button('Approve & schedule', 'schedule');
                actions.insertAdjacentHTML('beforeend', controls);
                renderOverrides();
            }
        }
        if (event.target.id === 'shss-import') { try { const file = event.target.files[0]; if (!file || file.size > 100000) throw new Error('Choose a settings JSON file smaller than 100 KB.'); settings = await api('settings/import', JSON.parse(await file.text())); await settingsView(); notify('Settings imported in paused, dry-run mode. Credentials were not imported.'); } catch (e) { notify(e.message, true); } }
    });
    load();
}());
