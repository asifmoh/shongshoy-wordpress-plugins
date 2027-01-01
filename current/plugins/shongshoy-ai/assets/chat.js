/* Shongshoy AI: public widget, private WordPress Subscriber-only AJAX. */
(function () {
  'use strict';

  function init() {
    const root = document.getElementById('shongshoy-ai-root');
    const cfg = window.ShongshoyAIConfig || {};
    if (!root || !cfg.ajaxUrl) return;

    const launcher = root.querySelector('.shai-launcher');
    const panel = root.querySelector('.shai-panel');
    const closeButton = root.querySelector('.shai-close:not(.shai-new-chat)');
    const newChatButton = root.querySelector('.shai-new-chat');
    const expandButton = root.querySelector('.shai-expand');
    let previousOverflow = null;
    function expanded(value) {
      root.classList.toggle('shai-expanded', value);
      panel.setAttribute('role',value?'dialog':'region');
      if(value)panel.setAttribute('aria-modal','true');else panel.removeAttribute('aria-modal');
      if (value && previousOverflow === null) { previousOverflow = document.documentElement.style.overflow; document.documentElement.style.overflow = 'hidden'; }
      if (!value && previousOverflow !== null) { document.documentElement.style.overflow = previousOverflow; previousOverflow = null; }
      expandButton?.setAttribute('aria-pressed', String(value));
      const label = root.lang === 'en' ? (value ? 'Restore chat size' : 'Expand chat') : (value ? 'আগের আকারে ফিরুন' : 'চ্যাট বড় করুন');
      expandButton?.setAttribute('aria-label', label); expandButton?.setAttribute('title', label);
    }
    expandButton?.addEventListener('click', () => expanded(!root.classList.contains('shai-expanded')));
    const messages = root.querySelector('.shai-messages');
    const notice = root.querySelector('.shai-notice');
    const noticeTitle = root.querySelector('.shai-notice-title');
    const noticeText = root.querySelector('.shai-notice-text');
    const loginLink = root.querySelector('.shai-login');
    const form = root.querySelector('.shai-form');
    const question = root.querySelector('#shai-question');
    const send = root.querySelector('.shai-send');
    const lang = root.lang === 'en' ? 'en' : 'bn';
    let openReviewFromLink = location.hash === '#shai-review-settings';
    const copy = (bn, en, language = lang) => language === 'en' ? en : bn;
    const providerBox = form.querySelector('.shai-external');
    const provider = form.querySelector('[name="external_model"]');
    const approval = form.querySelector('[name="external_consent"]');
    const disclosure = form.querySelector('.shai-external-notice');
    function resetApproval() {
      if (!approval || !provider || !disclosure) return;
      approval.checked = false;
      approval.required = !!provider.value;
      disclosure.hidden = !provider.value;
      const name = provider.selectedOptions[0]?.textContent || '';
      disclosure.querySelector('span').textContent = copy(
        'এই প্রশ্ন ও প্রকাশ্য উৎসের অংশ ' + name + ' সেবায় পাঠাতে সম্মত। আগের আলাপ যাবে না। ব্যক্তিগত তথ্য দেবেন না।',
        'Send only this question and public excerpts to ' + name + '. No chat history. Omit personal data.');
    }
    function configureProviders(choices) {
      if (!providerBox || !provider || !approval) return;
      while (provider.options.length > 1) provider.remove(1);
      for (const [id,label] of Object.entries(choices || {})) {
        if (typeof label !== 'string' || !/^(?:groq|openrouter)\//.test(id)) continue;
        provider.add(new Option(label, id));
      }
      provider.value = '';
      providerBox.hidden = provider.options.length < 2;
      resetApproval();
    }
    provider?.addEventListener('change',resetApproval);
    const errorMessages = {
      external_consent: ['বাইরের মডেল বাছলে এই প্রশ্নটির জন্য অনুমতি দিন।', 'Confirm external processing for this question.'],
      external_disabled: ['এই মডেল এখন পাওয়া যাচ্ছে না। চ্যাট আবার খুলে মূল মডেলটি বেছে নিন।', 'This model is unavailable. Reopen chat and use the default.'],
      access: ['এই অ্যাকাউন্টের চ্যাট ব্যবহারের অনুমতি নেই।', 'This account does not have chat access.'],
      nonce: ['নিরাপত্তা যাচাই ব্যর্থ। চ্যাট বন্ধ করে আবার খুলুন।', 'Security verification expired. Close the chat and reopen it.'],
      search_limit: ['আজকের বা এই মাসের উৎস অনুসন্ধানের সীমা শেষ হয়েছে।', 'The daily or monthly search limit has been reached.'],
      question: ['প্রশ্ন ১ থেকে ' + (cfg.maxQuestion || 1000) + ' অক্ষরের মধ্যে হতে হবে।', 'Use 1 to ' + (cfg.maxQuestion || 1000) + ' characters for your question.'],
      configuration: ['AI এখনো কনফিগার করা হয়নি। প্রশাসকের সঙ্গে যোগাযোগ করুন।', 'AI is not configured. Contact the site administrator.'],
      index: ['জ্ঞানভান্ডারের সার্চ এখন পাওয়া যাচ্ছে না।', 'Knowledgebase search is temporarily unavailable.'],
      cooldown: ['আরেকটি প্রশ্ন করার আগে ১৫ সেকেন্ড অপেক্ষা করুন।', 'Wait 15 seconds before asking another question.'],
      personal_limit: ['আজকের ব্যক্তিগত প্রশ্নের সীমা শেষ। আগামীকাল আবার চেষ্টা করুন।', 'Your daily question limit is reached. Try again tomorrow.'],
      site_limit: ['আজকের AI প্রশ্নের মোট সীমা শেষ। আগামীকাল আবার চেষ্টা করুন।', 'The site has reached its daily AI limit. Try again tomorrow.'],
      rate: ['অনুরোধের সীমা পূর্ণ বা সেবা ব্যস্ত। পরে চেষ্টা করুন।', 'The service is busy or has reached its request limit. Try again later.'],
      timeout: ['উত্তর দেওয়ার সময়সীমা পেরিয়েছে। পরে আবার চেষ্টা করুন।', 'The request timed out. Try again later.'],
      connection: ['সংযোগ করা যাচ্ছে না। ইন্টারনেট সংযোগ দেখে আবার চেষ্টা করুন।', 'Could not connect. Check your connection and try again.'],
      unavailable: ['চ্যাট সেবা এখন পাওয়া যাচ্ছে না। পরে আবার চেষ্টা করুন।', 'Chat is temporarily unavailable. Try again later.'],
      invalid: ['চ্যাট সেবা থেকে সঠিক উত্তর পাওয়া যায়নি। পরে আবার চেষ্টা করুন।', 'Chat returned an invalid response. Try again later.'],
      busy: ['অন্য কয়েকটি প্রশ্নের উত্তর তৈরি হচ্ছে। একটু পরে চেষ্টা করুন।', 'Other questions are being processed. Try again shortly.'],
    };
    const problem = (code, language) => new Error(copy(...errorMessages[code], language));
    const newConversation = () => window.crypto?.getRandomValues
      ? Array.from(window.crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('')
      : '';
    let nonce = '';
    let lastNonce = '';
    let conversation = newConversation();
    let tabState = '';
    const storageKey = 'shai-chat:' + new URL(cfg.ajaxUrl, location.href).pathname;
    let stored;
    try {
      stored = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
      if (/^[a-f0-9]{32}$/.test(stored?.id) && stored.until > Date.now()) conversation = stored.id;
    } catch (_) {}
    let identity = stored?.identity || '';
    let expiresAt = Number(stored?.until) || 0;
    let expiryTimer;
    const persist = () => {
      try { sessionStorage.setItem(storageKey, JSON.stringify({ id: conversation, identity, until: expiresAt })); } catch (_) {}
    };
    function expireView() {
      if (!expiresAt || Date.now() < expiresAt) return;
      if (busy) { expiryTimer = setTimeout(expireView, 1000); return; }
      expiresAt = 0;
      ++bootstrapVersion;
      messages.replaceChildren();
      question.value = '';
      if (provider) { provider.value = ''; resetApproval(); }
      const reviewRecord = form.querySelector('[name="review_record"]');
      if (reviewRecord) reviewRecord.checked = false;
      conversation = newConversation(); tabState = '';
      persist();
      const item = message('assistant', copy('সাময়িক কথোপকথনের মেয়াদ শেষ হয়েছে। নতুন করে প্রশ্ন করুন।', 'Temporary conversation memory expired. Ask a new question.'));
      item.dataset.state = 'memory';
      if (!panel.hidden && !nonce) void bootstrap();
    }
    function synchronizeExpiry(data) {
      clearTimeout(expiryTimer);
      if (Number.isFinite(data.expires) && Number.isFinite(data.server_time)) {
        expiresAt = data.expires ? Date.now() + Math.max(0, data.expires - data.server_time) * 1000 : 0;
      }
      if (expiresAt) expiryTimer = setTimeout(expireView, Math.max(0, expiresAt - Date.now()));
      persist();
    }
    const instance = newConversation();
    let channel;
    function connectChannel() { try {
      channel = new BroadcastChannel(storageKey);
      channel.onmessage = event => {
        const data = event.data;
        if (data?.id !== conversation || data.instance === instance) return;
        if (data.type === 'probe') channel.postMessage({ type: 'occupied', id: conversation, instance, target: data.instance });
        if (data.type === 'occupied' && data.target === instance) {
          conversation = newConversation(); tabState = ''; persist();
        }
      };
      channel.postMessage({ type: 'probe', id: conversation, instance });
    } catch (_) {} }
    connectChannel();
    let bootstrapVersion = 0;
    let busy = false;
    let parser;
    let sanitizer;
    const feedbackForms = new Set();
    function refreshReviewForms() {
      for (const record of feedbackForms) {
        if (!record.item.isConnected) feedbackForms.delete(record);
        else record.update();
      }
    }
    window.addEventListener('shai-review-consent-changed', refreshReviewForms);
    const loginUrl = cfg.loginUrl || '/wp-login.php';
    if (loginLink) loginLink.href = loginUrl;

    function message(kind, text) {
      const item = document.createElement('div');
      item.className = 'shai-message shai-message-' + kind;
      item.dataset.author = kind === 'user' ? copy('আপনি', 'You') : root.dataset.name || copy('সংশয় AI', 'Shongshoy AI');
      item.textContent = text;
      messages.appendChild(item);
      // Evict whole exchanges, never leave an assistant answer without its question.
      while (messages.children.length > 40) {
        if (messages.firstElementChild.classList.contains('shai-message-user')) {
          messages.firstElementChild.remove();
          if (messages.firstElementChild?.classList.contains('shai-message-assistant')) messages.firstElementChild.remove();
        } else messages.firstElementChild.remove();
      }
      messages.scrollTop = messages.scrollHeight;
      return item;
    }

    function showNotice(state, title, text, login = false) {
      notice.dataset.state = state;
      // Cached pages may still contain the 0.1.0 widget markup.
      if (!noticeTitle || !noticeText || !loginLink) {
        notice.textContent = text || title;
        notice.hidden = false;
        if (login) {
          const link = document.createElement('a');
          link.textContent = copy('লগইন করুন', 'Log in');
          link.href = loginUrl;
          link.className = 'shai-login';
          notice.appendChild(link);
        }
        return;
      }
      noticeTitle.textContent = title;
      noticeText.textContent = text;
      noticeText.hidden = !text;
      loginLink.hidden = !login;
      notice.hidden = false;
    }

    function focusQuestion() {
      if (!panel.hidden && !window.matchMedia('(pointer: coarse)').matches) {
        question.focus({ preventScroll: true });
      }
    }

    function renderAnswer(item, answer, language, preparedHtml = false) {
      // Only the assistant path reaches this renderer. User messages remain text nodes.
      const text = typeof answer === 'string' && answer.trim() ? answer : copy('কোনো উত্তর পাওয়া যায়নি।', 'No answer was returned.', language);
      item.textContent = text;
      if (!window.marked?.Marked || !window.DOMPurify?.isSupported || text.length > 24000) return;
      try {
        parser = parser || new window.marked.Marked({
          gfm: true,
          breaks: true,
          renderer: { html: () => '', image: () => '' },
        });
        sanitizer = sanitizer || window.DOMPurify(window);
        const html = preparedHtml ? text : parser.parse(text.replace(/^[\u200B-\u200F\uFEFF]+/, ''));
        const fragment = sanitizer.sanitize(html, {
          ALLOWED_TAGS: ['p', 'br', 'strong', 'em', 'del', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'a', 'pre', 'code', 'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td', ...(preparedHtml ? ['b', 'i'] : [])],
          ALLOWED_ATTR: ['href', 'title', 'start', 'align'],
          ALLOW_ARIA_ATTR: false,
          ALLOW_DATA_ATTR: false,
          RETURN_DOM_FRAGMENT: true,
        });
        if (!fragment.textContent.trim()) return;
        fragment.querySelectorAll('a[href]').forEach(link => {
          let url;
          try { url = new URL(link.getAttribute('href'), window.location.href); } catch (_) {}
          if (!url || !['http:', 'https:'].includes(url.protocol) || url.username || url.password) {
            link.removeAttribute('href');
            return;
          }
          link.href = url.href;
          if (url.origin !== window.location.origin) {
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
          }
        });
        fragment.querySelectorAll('p, h1, h2, h3, h4, h5, h6, li, blockquote, th, td').forEach(block => { block.dir = 'auto'; });
        fragment.querySelectorAll('pre').forEach(block => { block.tabIndex = 0; });
        fragment.querySelectorAll('table').forEach(table => {
          const viewport = document.createElement('div');
          viewport.className = 'shai-table-scroll';
          viewport.tabIndex = 0;
          viewport.setAttribute('role', 'region');
          viewport.setAttribute('aria-label', language === 'bn' ? 'উত্তরের টেবিল' : 'Answer table');
          table.replaceWith(viewport);
          viewport.appendChild(table);
        });
        const content = document.createElement('div');
        content.className = 'shai-answer';
        content.dir = 'auto';
        content.appendChild(fragment);
        item.replaceChildren(content);
      } catch (_) {
        // Older cached assets or malformed input must fail closed to literal text.
      }
    }

    function appendKeywordSuggestions(item, data) {
      if (['service', 'repair', 'clarification'].includes(data.answer_kind)) return;
      const shown = data.sources_state === 'related' ? data.related : data.sources;
      const ids = new Set((Array.isArray(shown) ? shown : []).map(s => Number(s.post_id)));
      const entries = (Array.isArray(data.suggestions) ? data.suggestions : []).filter(s => !ids.has(Number(s.post_id)));
      const groups = window.ShongshoyAISources?.group(entries, { siteUrl: location.href, related: true }) || [];
      if (!groups.length) return;
      const aside = document.createElement('aside'); aside.className = 'shai-sources'; aside.dataset.kind = 'keyword-suggestions';
      const title = document.createElement('strong'); title.textContent = data.language === 'bn' ? 'বিষয়ভিত্তিক প্রবন্ধের সাজেশন' : 'Suggested Articles by Topic';
      const note = document.createElement('p'); note.className = 'shai-source-note';
      note.textContent = data.language === 'bn' ? 'কিওয়ার্ডের সঙ্গে মিল পাওয়া লেখা। এগুলো এই AI উত্তরের যাচাইকৃত প্রমাণ নয়।' : 'Keyword-matched articles, not verified evidence supporting this AI answer.';
      const list = document.createElement('ul'); list.className = 'shai-source-list';
      groups.forEach(source => { const row = document.createElement('li'); const link = document.createElement('a'); link.href = source.url; link.textContent = source.title; link.target = '_blank'; link.rel = 'noopener noreferrer'; row.append(link); list.append(row); });
      aside.append(title, note, list); item.append(aside);
    }

    function appendSources(item, data) {
      appendEvidenceSources(item, data);
      appendKeywordSuggestions(item, data);
    }

    function appendEvidenceSources(item, data) {
      const bengali = data.language === 'bn';
      if (data.language === 'bn' || data.language === 'en') item.lang = data.language;
      if (['service', 'repair', 'clarification'].includes(data.answer_kind)) return;
      if (data.sources_state === 'none') {
        if (data.suggestions?.length) return;
        const empty = document.createElement('div');
        empty.className = 'shai-source-empty';
        empty.textContent = bengali ? 'প্রাসঙ্গিক প্রবন্ধ পাওয়া যায়নি।' : 'No relevant articles found.';
        item.appendChild(empty);
        return;
      }
      const related = data.sources_state === 'related';
      const entries = related ? data.related : data.sources;
      if (!Array.isArray(entries) || !entries.length) return;
      const list = document.createElement('ul');
      list.className = 'shai-source-list';
      const groups = window.ShongshoyAISources?.group(entries, { siteUrl: location.href, related }) || [];
      groups.forEach(source => {
        const row = document.createElement('li');
        row.className = 'shai-source-article';
        const link = document.createElement('a');
        link.href = source.url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = source.title;
        row.appendChild(link);
        if (!related && source.citations.length) {
          const labels = document.createElement('span');
          labels.className = 'shai-citation-labels';
          labels.textContent = ' [' + source.citations.join(', ') + ']';
          row.appendChild(labels);
        }
        for (const section of source.sections) {
          if (!section.heading && !section.passages.some(p => p.excerpt)) continue;
          const part = document.createElement('div');
          part.className = 'shai-source-section';
          const heading = document.createElement('small');
          heading.dir = 'auto';
          heading.textContent = (!related && section.citations.length ? '[' + section.citations.join(', ') + '] ' : '') + section.heading;
          if (section.heading) part.appendChild(heading);
          for (const passage of section.passages) {
            if (!passage.excerpt) continue;
            const details = document.createElement('details');
            details.className = 'shai-source-passage';
            if (passage.id) details.dataset.citation = passage.id;
            const summary = document.createElement('summary');
            summary.textContent = (!related && passage.id ? '[' + passage.id + '] ' : '') + (bengali ? 'উদ্ধৃত অংশ' : 'Retrieved passage');
            const excerpt = document.createElement('p');
            excerpt.className = 'shai-source-excerpt';
            excerpt.dir = 'auto';
            excerpt.textContent = passage.excerpt;
            details.append(summary, excerpt);
            part.appendChild(details);
          }
          row.appendChild(part);
        }
        list.appendChild(row);
      });
      if (!list.children.length) return;
      const sources = document.createElement('aside');
      sources.className = 'shai-sources';
      if (related) sources.dataset.kind = 'related';
      const label = document.createElement('strong');
      label.textContent = related ? (root.dataset.related || (bengali ? 'সম্পর্কিত লেখা' : 'Related Articles')) : (bengali ? 'উত্তরের উৎস' : 'Answer Sources');
      sources.setAttribute('aria-label', label.textContent);
      sources.appendChild(label);
      if (related) {
        const note = document.createElement('p');
        note.className = 'shai-source-note';
        note.textContent = bengali ? 'এগুলো সার্চে পাওয়া মিল, AI উত্তরের যাচাইকৃত উৎস নয়।' : 'Search matches only, not verified evidence for an AI answer.';
        sources.appendChild(note);
      }
      sources.appendChild(list);
      item.appendChild(sources);
    }

    function appendFeedback(item, data) {
      if (!data.feedback?.token || !nonce) return;
      const bn = data.language === 'bn';
      const bar = document.createElement('div'); bar.className = 'shai-feedback';
      const result = document.createElement('span'); result.setAttribute('role', 'status');
      const details = document.createElement('form'); details.className = 'shai-feedback-form'; details.hidden = true;
      const reason = document.createElement('select'); reason.setAttribute('aria-label', bn ? 'সমস্যার ধরন' : 'Issue category');
      const options = [ ['incorrect','তথ্যগত ভুল','Factually incorrect'], ['sources','অপ্রাসঙ্গিক উৎস','Wrong sources'], ['citations','প্রমাণ বা citation নেই','Missing evidence'], ['question','প্রশ্ন ভুল বোঝা','Misunderstood question'], ['incomplete','অসম্পূর্ণ উত্তর','Incomplete answer'], ['apologetics','অসমর্থিত ধর্মীয় পক্ষসমর্থন','Unsupported apologetics'], ['style','ভাষা যান্ত্রিক বা পুনরাবৃত্তিমূলক','Robotic or repetitive'], ['context','আগের প্রসঙ্গ হারিয়েছে','Lost the thread'], ['other','অন্যান্য','Other'] ];
      options.forEach(([value, bengali, english]) => { const o = document.createElement('option'); o.value = value; o.textContent = bn ? bengali : english; reason.append(o); });
      const consent = document.createElement('input'); consent.type = 'checkbox';
      const label = document.createElement('label');
      label.append(consent, document.createTextNode(bn ? ' এই প্রশ্ন, উত্তর, উৎস ও মন্তব্য সর্বোচ্চ ' + data.feedback.retention_days + ' দিন প্রশাসকের পর্যালোচনার জন্য রাখতে সম্মতি দিচ্ছি।' : ' I permit this question, answer, sources and comment to be retained for administrator review for up to ' + data.feedback.retention_days + ' days.'));
      const note = document.createElement('textarea'); note.maxLength = 400; note.rows = 3; note.disabled = true;
      note.setAttribute('aria-label', bn ? 'ঐচ্ছিক মন্তব্য' : 'Optional comment');
      consent.addEventListener('change', () => { note.disabled = !consent.checked; if (!consent.checked) note.value = ''; });
      const submit = document.createElement('button'); submit.type = 'submit'; submit.textContent = bn ? 'পাঠান' : 'Submit';
      const permission = document.createElement('button'); permission.type = 'button'; permission.dataset.shaiReviewSettings = '';
      permission.textContent = bn ? 'পর্যালোচনার অনুমতি' : 'Review permission';
      const consentStatus = document.createElement('small'); consentStatus.className = 'shai-review-state';
      function updatePermission() {
        const allowed = !!window.ShongshoyAIReviewConsent?.status().allowed;
        consent.disabled = !allowed || !data.feedback.context;
        if (consent.disabled) { consent.checked = false; note.value = ''; note.disabled = true; }
        consentStatus.textContent = allowed
          ? (data.feedback.context ? '' : (bn ? 'এই পুরনো উত্তরের পর্যালোচনার অনুমতি শেষ হয়েছে। নতুন প্রশ্ন করুন।' : 'Review permission for this older answer expired. Ask a new question.'))
          : (bn ? 'প্রশ্ন–উত্তর জমা দিতে আলাদা পর্যালোচনার অনুমতি চালু করুন। সাধারণ মতামতের জন্য এটি প্রয়োজন নেই।' : 'Enable separate review permission to submit question/answer text. It is not required for a basic vote.');
      }
      details.append(reason, permission, consentStatus, label); if (data.feedback.written) details.append(note); details.append(submit);
      feedbackForms.add({ item, update: updatePermission });
      updatePermission();
      for (const record of feedbackForms) { if (!record.item.isConnected && record.item !== item) feedbackForms.delete(record); }
      let vote = 'down', saving = false;
      async function save(value) {
        if (saving) return; saving = true; submit.disabled = true;
        try {
          if (consent.checked) {
            const current = await window.ShongshoyAIReviewConsent?.refresh();
            if (!current?.allowed) throw new Error('Review permission unavailable');
          }
          await api('shai_feedback', { nonce, token: data.feedback.token, vote: value, reason: reason.value, consent: consent.checked ? '1' : '0', context: consent.checked ? data.feedback.context || '' : '', note: data.feedback.written ? note.value : '' });
          result.textContent = bn ? 'মতামত সংরক্ষিত হয়েছে।' : 'Feedback saved.'; details.hidden = true;
        } catch (_) { result.textContent = bn ? 'মতামত পাঠানো যায়নি। অনুমতি শেষ হলে নতুন প্রশ্ন করুন।' : 'Feedback could not be saved. Start a new question if permission expired.'; }
        finally { saving = false; submit.disabled = false; }
      }
      const paths = {
        up: ['M7 10v12','M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H5a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 3a3.13 3.13 0 0 1 3 2.88Z'],
        down: ['M17 14V2','M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H19a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 21a3.13 3.13 0 0 1-3-2.88Z'],
        report: ['M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z','M12 7v2','M12 13h.01'],
      };
      [['up','উপকারী','Helpful answer'],['down','উপকারী নয়','Incorrect or unhelpful'],['report','সমস্যা জানান','Report an issue']].forEach(([value,bengali,english]) => {
        const button = document.createElement('button'); button.type = 'button'; button.title = bn ? bengali : english; button.setAttribute('aria-label', button.title);
        const svg = document.createElementNS('http://www.w3.org/2000/svg','svg'); svg.setAttribute('viewBox','0 0 24 24'); svg.setAttribute('width','18'); svg.setAttribute('height','18'); svg.setAttribute('fill','none'); svg.setAttribute('stroke','currentColor'); svg.setAttribute('stroke-width','1.8'); svg.setAttribute('aria-hidden','true');
        paths[value].forEach(d => { const path = document.createElementNS(svg.namespaceURI,'path'); path.setAttribute('d',d); svg.append(path); }); button.append(svg);
        button.addEventListener('click', () => { if (value === 'up') void save('up'); else { vote = value; details.hidden = !details.hidden; } }); bar.append(button);
      });
      details.addEventListener('submit', event => { event.preventDefault(); void save(vote); });
      bar.append(result); item.append(bar, details);
    }

    function appendMemoryNote(item, data) {
      const memory = data.memory;
      let text = '';
      if (memory?.stored === false || (!memory && data.memory_limited)) {
        text = copy('উত্তরটি এখানে সম্পূর্ণ আছে, তবে সাময়িক সংরক্ষণের সীমার কারণে রিফ্রেশের পরে থাকবে না।', 'The full answer is displayed here, but exceeds temporary storage and will not survive a refresh.', data.language);
      } else if (memory?.context === 'omitted') {
        text = copy('সম্পূর্ণ উত্তরটি এই চ্যাটের মেয়াদ পর্যন্ত থাকবে। সীমার কারণে পরের AI অনুরোধে এই প্রশ্ন–উত্তর জোড়াটি পাঠানো হবে না; সম্পর্কিত লেখার লিঙ্ক চাওয়া যাবে।', 'The full answer remains for this chat session. This question/answer pair will not be sent with the next AI request because of context limits; you can still request related articles.', data.language);
      }
      if (text) {
        const note = document.createElement('small');
        note.className = 'shai-memory-note';
        note.textContent = text;
        item.append(note);
      }
    }

    async function api(action, fields) {
      const body = new URLSearchParams();
      body.set('action', action);
      for (const key in (fields || {})) {
        if (Object.prototype.hasOwnProperty.call(fields, key)) body.set(key, fields[key]);
      }
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 50000);
      try {
        let response;
        try {
          response = await fetch(cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: body.toString(),
            cache: 'no-store',
            signal: controller.signal
          });
        } catch (_) {
          throw problem(controller.signal.aborted ? 'timeout' : 'connection');
        }
        const status = response.status;
        if ([408, 504, 522, 524].includes(status)) throw problem('timeout');
        const jsonType = /^application\/(?:json|[a-z0-9.+-]+\+json)(?:\s*;|$)/i.test((response.headers.get('content-type') || '').trim());
        if (!response.ok && ![400, 403, 429, 503].includes(status)) throw problem('unavailable');
        const fallback = status === 403 ? 'access' : status === 429 ? 'rate' : response.ok ? 'invalid' : 'unavailable';
        if (!jsonType) throw problem(fallback);
        let payload;
        try { payload = await response.json(); } catch (_) {
          throw problem(controller.signal.aborted ? 'timeout' : fallback);
        }
        if (!response.ok) {
          const code = payload?.data?.code;
          const language = ['en', 'bn'].includes(payload?.data?.language) ? payload.data.language : lang;
          throw problem(Object.prototype.hasOwnProperty.call(errorMessages, code) ? code : fallback, language);
        }
        if (payload?.success !== true || !payload.data || typeof payload.data !== 'object' || Array.isArray(payload.data)) {
          throw problem('invalid');
        }
        if (action === 'shongshoy_ai_chat' && typeof payload.data.answer !== 'string' && !payload.data.dispatch) throw problem('invalid');
        if (action === 'shongshoy_ai_finish_edge' && typeof payload.data.answer !== 'string') throw problem('invalid');
        if (action === 'shongshoy_ai_bootstrap' && typeof payload.data.allowed !== 'boolean') throw problem('invalid');
        return payload.data;
      } finally {
        clearTimeout(timeout);
      }
    }

    async function edgeReceipt(response) {
      if (!/^text\/event-stream(?:;|$)/i.test(response.headers.get('content-type') || '')) return response.json();
      if (!response.body) throw problem('invalid');
      const reader = response.body.getReader();
      const decoder = new TextDecoder('utf-8', { fatal: true });
      let buffer = '';
      let received = 0;
      try {
        for (;;) {
          const { value, done } = await reader.read();
          if (done) break;
          received += value.byteLength;
          if (received > 180000) throw problem('invalid');
          buffer += decoder.decode(value, { stream: true });
          let boundary;
          while ((boundary = buffer.indexOf('\n\n')) !== -1) {
            const frame = buffer.slice(0, boundary);
            buffer = buffer.slice(boundary + 2);
            if (frame.startsWith('event: result\ndata: ')) return JSON.parse(frame.slice('event: result\ndata: '.length));
            if (frame.startsWith('event: error\n')) throw problem('unavailable');
          }
        }
      } finally {
        void reader.cancel().catch(() => {});
      }
      throw problem('invalid');
    }

    async function runEdge(ticket, pending) {
      if (!/^[a-f0-9]{32}$/.test(ticket?.id || '') || !/^[a-f0-9]{64}$/.test(ticket.signature || '') || typeof ticket.sealed !== 'string' || ticket.sealed.length > 81000) throw problem('invalid');
      let url;
      try { url = new URL(ticket.url); } catch (_) { throw problem('invalid'); }
      if (url.protocol !== 'https:' || url.pathname !== '/v1/dispatch' || url.username || url.password || url.search || url.hash) throw problem('invalid');
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 44000);
      try {
        let response;
        try {
          response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'text/event-stream' },
            body: JSON.stringify({ id: ticket.id, expires: ticket.expires, signature: ticket.signature, sealed: ticket.sealed }),
            credentials: 'omit',
            redirect: 'error',
            cache: 'no-store',
            signal: controller.signal
          });
        } catch (_) {
          throw problem(controller.signal.aborted ? 'timeout' : 'connection');
        }
        if (!response.ok) throw problem('unavailable');
        const receipt = await edgeReceipt(response);
        if (receipt?.id !== ticket.id || !Number.isInteger(receipt.status) || typeof receipt.result !== 'string' ||
            receipt.result.length > 100000 || !/^[a-f0-9]{64}$/.test(receipt.proof || '')) throw problem('invalid');
        pending.textContent = copy('উত্তরের সঙ্গে উৎস মিলিয়ে দেখছি…', 'Checking the cited passages…');
        return api('shongshoy_ai_finish_edge', { nonce, conversation, language: lang, id: receipt.id,
          status: receipt.status, result: receipt.result, proof: receipt.proof });
      } finally {
        clearTimeout(timeout);
      }
    }

    async function bootstrap() {
      const version = ++bootstrapVersion;
      const requestedConversation = conversation;
      form.hidden = true;
      notice.hidden = true;
      if (newChatButton) newChatButton.hidden = true;
      messages.hidden = true;
      nonce = '';
      showNotice('checking', copy('চ্যাটের অ্যাক্সেস যাচাই করা হচ্ছে…', 'Checking chat access…'), '');
      try {
        const data = await api('shongshoy_ai_bootstrap', { conversation });
        if (version !== bootstrapVersion || requestedConversation !== conversation) return;
        if (window.ShongshoyAIReviewConsent) window.ShongshoyAIReviewConsent.configure({ ...data.review, language: lang });
        if (openReviewFromLink && window.ShongshoyAIReviewConsent) { openReviewFromLink = false; window.ShongshoyAIReviewConsent.settings(); }
        const reviewSettings = root.querySelector('.shai-review-settings');
        const recordControl = root.querySelector('[name="review_record"]');
        if (recordControl) { recordControl.checked = false; recordControl.closest('label').hidden = !!data.guest; }
        if (reviewSettings) reviewSettings.hidden = !data.review?.nonce || !window.ShongshoyAIReviewConsent;
        if (!data.allowed || (identity && data.identity && data.identity !== identity)) {
          messages.replaceChildren();
          question.value = '';
          clearTimeout(expiryTimer);
          expiresAt = 0;
          configureProviders({});
          lastNonce = '';
          conversation = newConversation(); tabState = '';
        }
        if (!data.allowed) {
          showNotice(
            data.loggedIn ? 'blocked' : 'login',
            data.available === false ? copy('চ্যাট বন্ধ আছে', 'Chat unavailable') : data.loggedIn ? copy('অ্যাক্সেস সীমিত', 'Access restricted') : copy('লগইন প্রয়োজন', 'Sign-in required'),
            data.available === false ? root.dataset.notice : data.loggedIn ? copy('এই অ্যাকাউন্টের চ্যাট অ্যাক্সেস নেই।', 'This account does not have chat access.') : root.dataset.login || copy('প্রশ্ন করতে আপনার অ্যাকাউন্টে লগইন করুন।', 'Sign in to your account to ask a question.'),
            !data.loggedIn
          );
          return;
        }
        if (typeof data.nonce !== 'string' || !data.nonce) throw problem('invalid');
        nonce = lastNonce = data.nonce;
        identity = data.identity || '';
        const resume = tabState && expiresAt > Date.now() && messages.children.length > 0;
        if (!resume) synchronizeExpiry(data);
        configureProviders(data.external_models);
        notice.hidden = true;
        messages.hidden = false;
        form.hidden = false;
        if (newChatButton) newChatButton.hidden = false;
        if (resume) { focusQuestion(); return; }
        messages.replaceChildren();
        if (data.history_omitted || data.transcript_trimmed) {
          const note = message('assistant', data.history_omitted
            ? copy('আগের একটি সম্পূর্ণ উত্তর সাময়িক সংরক্ষণের সীমায় রাখা যায়নি। নতুন করে প্রশ্ন করুন।', 'A previous complete answer could not be retained within temporary storage. Ask the question again.')
            : copy('সাময়িক স্মৃতিতে শুধু সাম্প্রতিক সম্পূর্ণ প্রশ্ন–উত্তরগুলো রাখা হয়েছে।', 'Temporary memory retains only the most recent complete exchanges.'));
          note.dataset.state = 'memory';
        }
        {
          for (const turn of (data.turns || []).slice(-10)) {
            if (typeof turn.question !== 'string' || typeof turn.data?.answer !== 'string') continue;
            message('user', turn.question);
            const restored = message('assistant', '');
            renderAnswer(restored, turn.data.answer, turn.data.language, turn.data.answer_kind === 'service' && turn.data.answer_format === 'prepared_html');
            appendSources(restored, turn.data);
            appendFeedback(restored, turn.data);
            appendMemoryNote(restored, turn.data);
          }
        }
        if (!(data.turns || []).length && !data.history_omitted) {
          const welcome = message('assistant', root.dataset.welcome || copy('সংশয় AI এ আপনাকে স্বাগতম। আপনাকে কীভাবে সাহায্য করতে পারি?', 'Welcome. What would you like to know?'));
          const headerMark = root.querySelector('.shai-header-mark');
          if (headerMark) {
            const mark = headerMark.cloneNode(true);
            mark.className = 'shai-welcome-mark';
            welcome.classList.add('shai-message-welcome');
            welcome.prepend(mark);
          }
        }
        focusQuestion();
      } catch (_) {
        if (version === bootstrapVersion) showNotice('error', copy('সংযোগ করা যায়নি', 'Could not connect'), copy('লগইন যাচাই করা যাচ্ছে না। পেজ রিফ্রেশ করে চেষ্টা করুন।', 'Could not verify sign-in. Refresh the page and try again.'));
      }
    }

    launcher.addEventListener('click', function () {
      const opening = panel.hidden;
      panel.hidden = !opening;
      launcher.setAttribute('aria-expanded', String(opening));
      if (opening) {
        closeButton.focus({ preventScroll: true });
        if (!busy) bootstrap();
      }
    });

    closeButton.addEventListener('click', function () {
      expanded(false);
      panel.hidden = true;
      launcher.setAttribute('aria-expanded', 'false');
      launcher.focus();
    });

    window.addEventListener('pagehide', () => {
      expanded(false);
      panel.hidden = true;
      messages.hidden = true;
      launcher.setAttribute('aria-expanded', 'false');
      ++bootstrapVersion;
      if (channel) channel.close();
      clearTimeout(expiryTimer);
    });

    window.addEventListener('pageshow', event => {
      if (event.persisted) {
        connectChannel();
        expireView();
        if (expiresAt) expiryTimer = setTimeout(expireView, Math.max(0, expiresAt - Date.now()));
      }
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) expireView(); });

    newChatButton?.addEventListener('click', async () => {
      if (busy || !nonce) return;
      newChatButton.disabled = true;
      try {
        await api('shongshoy_ai_new_chat', { nonce, conversation });
        question.value = '';
        expiresAt = 0;
        clearTimeout(expiryTimer);
        configureProviders({});
        conversation = newConversation(); tabState = ''; messages.replaceChildren(); persist();
        await bootstrap();
      } catch (_) {
        showNotice('error', copy('নতুন চ্যাট শুরু হয়নি', 'Could not start a new chat'), copy('আবার চেষ্টা করুন।', 'Try again.'));
      } finally { newChatButton.disabled = false; }
    });

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      expireView();
      const text = question.value.trim();
      if (!text || !nonce || busy) return;
      const externalModel = provider?.value || '';
      if (externalModel && !approval?.checked) { approval?.focus(); return; }
      if (provider) { provider.value = ''; provider.disabled = true; resetApproval(); }
      busy = true;
      send.disabled = true;
      question.disabled = true;
      message('user', text);
      question.value = '';
      const pending = message('assistant', copy('প্রশ্ন ও প্রাসঙ্গিক উৎস দেখছি…', 'Reviewing your question and sources…'));
      pending.dataset.state = 'pending';
      try {
        const recordBox = form.querySelector('[name="review_record"]');
        const recordConsent = recordBox?.checked === true;
        if (recordBox) recordBox.checked = false;
        const answerMode = form.querySelector('[name="answer_mode"]')?.value;
        let data = await api('shongshoy_ai_chat', { nonce, ...(externalModel ? { external_model: externalModel, external_consent: '1' } : {}), edge_dispatch: '1', tab_context: '1', tab_state: tabState, question: text, language: lang, conversation, ...(answerMode ? { answer_mode: answerMode } : {}), review_record: recordConsent ? '1' : '0' });
        if (data.dispatch) {
          pending.textContent = copy('উত্তর তৈরি করছি…', 'Preparing the answer…');
          data = await runEdge(data.dispatch, pending);
        }
        if (typeof data.tab_state === 'string') tabState = data.tab_state;
        delete pending.dataset.state;
        renderAnswer(pending, data.answer, data.language, data.answer_kind === 'service' && data.answer_format === 'prepared_html');
        appendSources(pending, data);
        if (typeof data.provider_label === 'string' && data.provider_label) {
          const label = document.createElement('small'); label.className = 'shai-memory-note';
          label.textContent = data.provider_label; pending.append(label);
        }
        appendFeedback(pending, data);
        appendMemoryNote(pending, data);
        synchronizeExpiry(data);
        if (recordConsent) { const note = document.createElement('small'); note.className='shai-memory-note';note.textContent=data.review_recorded ? copy('এই প্রশ্ন–উত্তর রিভিউয়ের জন্য সংরক্ষিত হয়েছে।','This question and answer were retained for review.') : copy('রিভিউ রেকর্ড সংরক্ষিত হয়নি। আলাদা Review permission চালু আছে কি না দেখুন।','No review record was retained. Check separate Review permission.');pending.appendChild(note); }
      } catch (error) {
        pending.dataset.state = 'error';
        pending.textContent = Object.values(errorMessages).flat().includes(error?.message)
          ? error.message
          : copy(...errorMessages.unavailable);
      } finally {
        busy = false;
        if (provider) provider.disabled = false;
        send.disabled = false;
        question.disabled = false;
        messages.scrollTop = messages.scrollHeight;
        focusQuestion();
      }
    });

    root.addEventListener('keydown', function (event) {
      if(event.key==='Tab'&&root.classList.contains('shai-expanded')){
        const controls=Array.from(panel.querySelectorAll('button,a[href],input,textarea,select,[tabindex="0"]')).filter(el=>!el.disabled&&el.getClientRects().length);
        const first=controls[0],last=controls[controls.length-1];
        if(event.shiftKey&&document.activeElement===first){event.preventDefault();last?.focus();}
        else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first?.focus();}
      }
      if (event.key === 'Escape' && !panel.hidden) {
        if (root.classList.contains('shai-expanded')) { expanded(false); expandButton?.focus(); return; }
        panel.hidden = true;
        launcher.setAttribute('aria-expanded', 'false');
        launcher.focus();
      }
    });
    if (openReviewFromLink) launcher.click();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
}());
