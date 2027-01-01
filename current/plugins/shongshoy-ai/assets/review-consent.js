(function () {
  'use strict';
  if (window.ShongshoyAIReviewConsent) return;
  var config = Object.assign({}, window.shaiReviewConsentConfig || {});
  var state = { allowed: false, available: false, eligible: false, expires: 0, mode: 'separate-purpose', scope: 'current-account-all-sessions' };
  var sequence = Promise.resolve();
  var forcedOff = false;
  var withdrawalEpoch = 0;
  var changing = false;
  var dialog;
  var opener;
  var channel;
  var marker = 'shai-review-consent-change';
  var copies = {
    en: {
      title: 'Optional AI answer review', link: 'AI review permission (separate setting)',
      explanation: 'Allow this signed-in session to submit questions, answers, sources and optional notes for answer-quality review. Each submission still needs its own permission. This is separate from cookie categories and analytics; accepting all cookies does not enable it. Chat works without it.',
      scope: 'Withdrawing removes submitted feedback text and pending review contexts for this account across all sessions; cleanup may continue in the background. Generic votes remain. Separately curated Verified Answers are not automatically erased; contact the site administrator to request their erasure. Cookie preferences are unchanged.',
      retention: 'Maximum review retention: {days} days. Session permission expires within 24 hours.',
      on: 'Review permission is on for this session.', off: 'Review permission is off.',
      unavailable: 'Review permission is unavailable. Normal chat is unaffected.',
      grant: 'Enable review permission', withdraw: 'Withdraw and remove review text',
      cookies: 'Cookie settings', close: 'Close', error: 'The change could not be confirmed. Review permission is off here. Please retry.',
    },
    bn: {
      title: 'ঐচ্ছিক AI উত্তর পর্যালোচনা', link: 'AI পর্যালোচনার অনুমতি (আলাদা সেটিং)',
      explanation: 'উত্তরের মান পর্যালোচনার জন্য এই লগইন সেশন থেকে প্রশ্ন, উত্তর, সূত্র ও ঐচ্ছিক মন্তব্য জমা দেওয়ার অনুমতি দিন। প্রতিবার জমা দেওয়ার জন্য আলাদা সম্মতিও প্রয়োজন। এটি কুকির বিভাগ ও অ্যানালিটিক্স থেকে আলাদা; সব কুকি গ্রহণ করলেও এটি চালু হয় না। এটি ছাড়াই চ্যাট চলে।',
      scope: 'অনুমতি প্রত্যাহার করলে এই অ্যাকাউন্টের সব সেশনের জমা দেওয়া ফিডব্যাকের লেখা ও অপেক্ষমাণ পর্যালোচনার তথ্য মুছে যাবে; কিছু তথ্য পটভূমিতে মুছতে সময় লাগতে পারে। সাধারণ ভোট থাকবে। আলাদাভাবে সম্পাদিত Verified Answers স্বয়ংক্রিয়ভাবে মুছবে না; সেগুলো মুছতে সাইট প্রশাসকের সঙ্গে যোগাযোগ করুন। কুকির পছন্দ বদলাবে না।',
      retention: 'পর্যালোচনার তথ্য সর্বোচ্চ {days} দিন রাখা হয়। সেশনের অনুমতি ২৪ ঘণ্টার মধ্যে শেষ হয়।',
      on: 'এই সেশনে পর্যালোচনার অনুমতি চালু আছে।', off: 'পর্যালোচনার অনুমতি বন্ধ আছে।',
      unavailable: 'পর্যালোচনার অনুমতি এখন পাওয়া যাচ্ছে না। স্বাভাবিক চ্যাটে প্রভাব নেই।',
      grant: 'পর্যালোচনার অনুমতি দিন', withdraw: 'অনুমতি প্রত্যাহার ও পর্যালোচনার লেখা মুছুন',
      cookies: 'কুকি সেটিংস', close: 'বন্ধ করুন', error: 'পরিবর্তন নিশ্চিত করা যায়নি। এখানে পর্যালোচনার অনুমতি বন্ধ আছে। আবার চেষ্টা করুন।',
    },
  };

  function copy() {
    var language = config.language || document.documentElement.lang || 'en';
    return copies[String(language).toLowerCase().indexOf('bn') === 0 ? 'bn' : 'en'];
  }

  function pressidiumReady() {
    var cc = window.pressidiumCookieConsent;
    return config.pressidiumVersion === '1.9.2' && !!cc &&
      typeof cc.allowedCategory === 'function' && typeof cc.showSettings === 'function' &&
      typeof cc.hideSettings === 'function';
  }

  function status() {
    var out = Object.assign({}, state);
    out.available = !!state.available;
    out.allowed = !!state.allowed && !forcedOff && out.available && !!state.eligible &&
      Number(state.expires) * 1000 > Date.now();
    return out;
  }

  function emit() {
    window.dispatchEvent(new CustomEvent('shai-review-consent-changed', { detail: status() }));
    renderState();
  }

  function broadcast(phase) {
    var message = { phase: phase, time: Date.now(), id: Math.random().toString(36) };
    if (channel) channel.postMessage(message);
    try { window.localStorage.setItem(marker, JSON.stringify(message)); } catch (ignore) {}
  }

  async function send(operation) {
    if (!config.nonce || !config.ajaxUrl) throw new Error('Consent bootstrap unavailable');
    var body = new URLSearchParams({ action: 'shai_review_consent', nonce: config.nonce, operation: operation });
    if (operation === 'grant') {
      if (!state.eligible || !state.available) throw new Error('Review permission unavailable');
      body.set('policy', config.policy || '');
      body.set('explicit', '1');
      body.set('pressidium', config.pressidiumVersion || '');
    }
    var controller = new AbortController();
    var timer = window.setTimeout(function () { controller.abort(); }, 12000);
    try {
      var response = await window.fetch(config.ajaxUrl, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body: body.toString(),
      });
      if (!response.ok || !/^application\/json\b/i.test(response.headers.get('Content-Type') || '')) {
        throw new Error('Consent request failed');
      }
      var result = await response.json();
      if (!result.success || !result.data || result.data.purpose !== 'shai_review') {
        throw new Error('Consent request failed');
      }
      return result.data;
    } finally {
      window.clearTimeout(timer);
    }
  }

  function run(operation) {
    if (operation === 'withdraw') { withdrawalEpoch += 1; forcedOff = true; state.allowed = false; emit(); broadcast('withdrawing'); }
    var epoch = withdrawalEpoch;
    var task = sequence.catch(function () {}).then(async function () {
      try {
        var result = await send(operation);
        if (epoch !== withdrawalEpoch) return status();
        config = Object.assign(config, result);
        state = Object.assign({}, result);
        if (operation !== 'status') forcedOff = false;
        emit();
        if (operation !== 'status') broadcast('changed');
        return status();
      } catch (error) {
        if (epoch === withdrawalEpoch) state.allowed = false;
        emit();
        if (operation === 'withdraw') broadcast('withdraw-failed');
        throw error;
      }
    });
    sequence = task.catch(function () {});
    return task;
  }

  function configure(next) {
    if (!next || next.purpose !== 'shai_review') { state.allowed = false; emit(); return status(); }
    config = Object.assign(config, next);
    state = Object.assign({}, next);
    emit();
    addSettingsLink();
    return status();
  }

  function renderState(message) {
    if (!dialog) return;
    var current = status();
    var text = copy();
    dialog.querySelector('[data-review-status]').textContent = message ||
      (!current.available || !current.eligible ? text.unavailable : current.allowed ? text.on : text.off);
    dialog.querySelector('[data-review-grant]').disabled = changing || !current.available || !current.eligible || current.allowed || !config.nonce;
    dialog.querySelector('[data-review-withdraw]').disabled = changing || !config.nonce;
    dialog.querySelector('[data-review-cookies]').disabled = changing || !pressidiumReady();
    dialog.querySelector('[data-review-close]').disabled = false;
  }

  function button(text, attribute, action) {
    var item = document.createElement('button');
    item.type = 'button';
    item.textContent = text;
    item.setAttribute(attribute, '');
    Object.assign(item.style, { padding: '10px 12px', margin: '4px', maxWidth: '100%', whiteSpace: 'normal', cursor: 'pointer' });
    item.addEventListener('click', action);
    return item;
  }

  function settings() {
    opener = document.activeElement;
    if (pressidiumReady()) window.pressidiumCookieConsent.hideSettings();
    if (dialog && dialog.open) return status();
    if (dialog) dialog.remove();
    var text = copy();
    dialog = document.createElement('dialog');
    dialog.id = 'shai-review-settings';
    dialog.setAttribute('aria-labelledby', 'shai-review-settings-title');
    Object.assign(dialog.style, { width: 'min(560px, calc(100% - 32px))', maxHeight: '85vh', overflow: 'auto', boxSizing: 'border-box', padding: '24px', border: '1px solid #777', borderRadius: '6px', background: '#fff', color: '#202124', zIndex: '2147483647', fontSize: '16px', lineHeight: '1.6', letterSpacing: '0' });
    var heading = document.createElement('h2');
    heading.id = 'shai-review-settings-title'; heading.textContent = text.title;
    Object.assign(heading.style, { fontSize: '22px', margin: '0 0 12px', lineHeight: '1.4', letterSpacing: '0' });
    dialog.appendChild(heading);
    [text.explanation, text.retention.replace('{days}', String(config.retentionDays || 0)), text.scope].forEach(function (value) {
      var paragraph = document.createElement('p'); paragraph.textContent = value; dialog.appendChild(paragraph);
    });
    var notice = document.createElement('p');
    notice.setAttribute('data-review-status', ''); notice.setAttribute('role', 'status'); dialog.appendChild(notice);
    function change(operation) {
      changing = true;
      renderState();
      var failed = false;
      run(operation).catch(function () { failed = true; }).finally(function () {
        changing = false;
        renderState(failed ? text.error : '');
      });
    }
    dialog.appendChild(button(text.grant, 'data-review-grant', function () { change('grant'); }));
    dialog.appendChild(button(text.withdraw, 'data-review-withdraw', function () { change('withdraw'); }));
    dialog.appendChild(button(text.cookies, 'data-review-cookies', function () {
      dialog.close(); if (pressidiumReady()) window.pressidiumCookieConsent.showSettings(0);
    }));
    dialog.appendChild(button(text.close, 'data-review-close', function () { dialog.close(); }));
    dialog.addEventListener('close', function () { if (opener && opener.isConnected) opener.focus(); });
    document.body.appendChild(dialog);
    renderState();
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else { dialog.setAttribute('open', ''); }
    if (config.nonce) run('status').catch(function () { renderState(text.error); });
    return status();
  }

  // A link enhancement only: no category/configuration mutation, no accept() call.
  // The selector is verified in Pressidium 1.9.2's cookieconsent.js and version-gated.
  function addSettingsLink() {
    if (!pressidiumReady()) return;
    var blocks = document.querySelector('#s-bl');
    if (!blocks || blocks.querySelector('[data-shai-review-settings]')) return;
    var section = document.createElement('div'); section.className = 'c-bl';
    var link = document.createElement('a');
    link.href = '#shai-review-settings'; link.textContent = copy().link;
    link.setAttribute('data-shai-review-settings', '');
    section.appendChild(link); blocks.appendChild(section);
  }

  function externalChange(message) {
    if (!message) return;
    withdrawalEpoch += 1;
    state.allowed = false;
    forcedOff = message.phase !== 'changed';
    emit();
    if (message.phase === 'changed' && config.nonce) run('status').catch(function () {});
  }

  window.ShongshoyAIReviewConsent = {
    configure: configure, status: status, request: settings, settings: settings,
    grant: function () { return run('grant'); }, withdraw: function () { return run('withdraw'); },
    refresh: function () { return run('status'); },
  };
  document.addEventListener('click', function (event) {
    var target = event.target.closest && event.target.closest('[data-shai-review-settings], a[href="#shai-review-settings"]');
    if (target) { event.preventDefault(); settings(); }
  });
  window.addEventListener('storage', function (event) {
    if (event.key !== marker || !event.newValue) return;
    try { externalChange(JSON.parse(event.newValue)); } catch (ignore) {}
  });
  if (typeof window.BroadcastChannel === 'function') {
    channel = new window.BroadcastChannel(marker);
    channel.onmessage = function (event) { externalChange(event.data); };
  }
  ['pressidium-cookie-consent-accepted', 'pressidium-cookie-consent-changed'].forEach(function (name) {
    window.addEventListener(name, function () {
      addSettingsLink();
      // Cookie acceptance (including accept-all/analytics) never grants review permission.
      if (config.nonce) run('status').catch(function () {});
    });
  });
  window.addEventListener('pageshow', function () { if (config.nonce) run('status').catch(function () {}); });
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && config.nonce) run('status').catch(function () {});
  });
  function observe() {
    addSettingsLink();
    if (typeof window.MutationObserver === 'function') {
      new window.MutationObserver(addSettingsLink).observe(document.body, { childList: true, subtree: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', observe);
  else observe();
})();
