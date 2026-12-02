(function () {
  function debounce(fn, wait) {
    var timeout;
    return function () {
      var args = arguments;
      clearTimeout(timeout);
      timeout = setTimeout(function () {
        fn.apply(null, args);
      }, wait);
    };
  }

  function escapeHtml(value) {
    return String(value || '').replace(/[&<>"']/g, function (char) {
      return {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
      }[char];
    });
  }

  function appendHighlightedText(element, value, query) {
    var text = String(value || '');
    var needle = String(query || '').trim();
    element.textContent = '';
    if (!needle) {
      element.textContent = text;
      return;
    }
    var pattern = new RegExp(needle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'giu');
    var cursor = 0;
    var match;
    while ((match = pattern.exec(text)) !== null) {
      element.appendChild(document.createTextNode(text.slice(cursor, match.index)));
      var mark = document.createElement('mark');
      mark.textContent = match[0];
      element.appendChild(mark);
      cursor = match.index + match[0].length;
      if (!match[0].length) {
        pattern.lastIndex++;
      }
    }
    element.appendChild(document.createTextNode(text.slice(cursor)));
  }

  function closeSuggestions(form) {
    var panel = form.querySelector('.ss-kb-suggestions');
    var input = form.querySelector('input[name="sskb_s"]');
    if (panel) {
      panel.hidden = true;
      panel.innerHTML = '';
    }
    if (input) {
      input.setAttribute('aria-expanded', 'false');
    }
  }

  function renderSuggestions(form, items) {
    var panel = form.querySelector('.ss-kb-suggestions');
    var input = form.querySelector('input[name="sskb_s"]');
    if (!panel || !input) {
      return;
    }
    if (!items || !items.length) {
      panel.textContent = '';
      var empty = document.createElement('div');
      empty.className = 'ss-kb-suggestion-empty';
      empty.textContent = (window.ShongshoyKB && ShongshoyKB.emptyText) || 'No suggestions found';
      panel.appendChild(empty);
      panel.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      return;
    }
    panel.innerHTML = '';
    items.forEach(function (item) {
      var link = document.createElement('a');
      link.className = 'ss-kb-suggestion';
      link.href = item.url || '#';
      if (item.category) {
        var category = document.createElement('span');
        appendHighlightedText(category, item.category, input.value);
        link.appendChild(category);
      }
      var title = document.createElement('strong');
      appendHighlightedText(title, item.title, input.value);
      link.appendChild(title);
      if (item.excerpt) {
        var excerpt = document.createElement('em');
        appendHighlightedText(excerpt, item.excerpt, input.value);
        link.appendChild(excerpt);
      }
      panel.appendChild(link);
    });
    panel.hidden = false;
    input.setAttribute('aria-expanded', 'true');
  }

  var pendingSuggestions = new WeakMap();
  var fetchSuggestions = debounce(function (form, value) {
    var config = window.ShongshoyKB || {};
    var input = form.querySelector('input[name="sskb_s"]');
    var previous = pendingSuggestions.get(form);
    if (previous) {
      previous.abort();
    }
    if (!input || (!config.suggestionUrl && !config.ajaxUrl) || value.length < 2 || value.length > 100) {
      closeSuggestions(form);
      return;
    }
    var lang = input.getAttribute('data-ss-kb-lang') || '';
    var url = new URL(config.suggestionUrl || config.ajaxUrl, window.location.href);
    if (!config.suggestionUrl) {
      url.searchParams.set('action', config.suggestionAction);
    }
    url.searchParams.set('term', value);
    url.searchParams.set('lang', lang);
    var controller = new AbortController();
    pendingSuggestions.set(form, controller);
    fetch(url, { credentials: 'omit', signal: controller.signal })
      .then(function (response) {
        if (!response.ok) {
          throw new Error('Suggestions unavailable');
        }
        return response.json();
      })
      .then(function (data) {
        if (!controller.signal.aborted && input.value.trim() === value) {
          renderSuggestions(form, Array.isArray(data) ? data : (data && data.success ? data.data : []));
        }
      })
      .catch(function () {
        if (!controller.signal.aborted && input.value.trim() === value) {
          closeSuggestions(form);
        }
      });
  }, 220);

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.classList || !form.classList.contains('ss-kb-search')) {
      return;
    }
    var input = form.querySelector('input[name="sskb_s"]');
    if (!input || !input.value.trim()) {
      return;
    }
    event.preventDefault();
    var base = form.getAttribute('action').replace(/\/?$/, '/');
    window.location.href = base + 'search/' + encodeURIComponent(input.value.trim()) + '/';
  });

  document.addEventListener('input', function (event) {
    var input = event.target;
    if (!input || input.name !== 'sskb_s') {
      return;
    }
    var form = input.closest('.ss-kb-search');
    if (!form) {
      return;
    }
    fetchSuggestions(form, input.value.trim());
  });

  document.addEventListener('click', function (event) {
    var toggle = event.target.closest && event.target.closest('.ss-kb-tree-toggle');
    if (toggle) {
      var item = toggle.closest('li');
      var expanded = toggle.getAttribute('aria-expanded') === 'true';
      toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      if (item) {
        item.classList.toggle('is-open', !expanded);
      }
      return;
    }
    if (!event.target.closest || !event.target.closest('.ss-kb-search')) {
      document.querySelectorAll('.ss-kb-search').forEach(closeSuggestions);
    }
  });
})();
