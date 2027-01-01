(function () {
	'use strict';

	function i18n(key, fallback) {
		return window.ShongshoyIslam && window.ShongshoyIslam[key] ? window.ShongshoyIslam[key] : fallback;
	}

	function showToast(message) {
		var old = document.querySelector('.ss-islam-toast');
		if (old && old.parentNode) {
			old.parentNode.removeChild(old);
		}

		var toast = document.createElement('div');
		toast.className = 'ss-islam-toast';
		toast.setAttribute('role', 'status');
		toast.setAttribute('aria-live', 'polite');
		toast.textContent = message;
		document.body.appendChild(toast);

		window.requestAnimationFrame(function () {
			toast.classList.add('is-visible');
		});

		window.setTimeout(function () {
			toast.classList.remove('is-visible');
			window.setTimeout(function () {
				if (toast.parentNode) {
					toast.parentNode.removeChild(toast);
				}
			}, 220);
		}, 2100);
	}

	function fallbackCopy(text, success, failed) {
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', 'readonly');
		area.style.position = 'fixed';
		area.style.top = '-9999px';
		area.style.left = '-9999px';
		document.body.appendChild(area);
		area.select();

		try {
			showToast(document.execCommand('copy') ? success : failed);
		} catch (err) {
			showToast(failed);
		}

		document.body.removeChild(area);
	}

	function copyText(text, successMessage) {
		var success = successMessage || i18n('copy_success', 'Copied');
		var failed = i18n('copy_failed', 'Could not copy');

		if (!text) {
			showToast(failed);
			return;
		}

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(function () {
				showToast(success);
			}).catch(function () {
				fallbackCopy(text, success, failed);
			});
			return;
		}

		fallbackCopy(text, success, failed);
	}

	function payloadFor(button) {
		var shell = button.closest ? button.closest('.ss-islam-shell') : null;
		var script = shell ? shell.querySelector('.ss-islam-copy-payload') : null;
		if (!script) {
			return {};
		}

		try {
			return JSON.parse(script.textContent || '{}');
		} catch (err) {
			return {};
		}
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest ? event.target.closest('[data-ss-islam-action]') : null;
		if (!button) {
			return;
		}

		var action = button.getAttribute('data-ss-islam-action');

		if ('copy-link' === action) {
			event.preventDefault();
			copyText(button.getAttribute('data-url') || window.location.href, i18n('link_copied', 'Link copied'));
			return;
		}

		if ('copy-text' === action) {
			event.preventDefault();
			var payload = payloadFor(button);
			var key = button.getAttribute('data-copy-key') || 'full';
			copyText(payload[key] || '', i18n('copy_success', 'Copied'));
			return;
		}

		if ('print' === action) {
			event.preventDefault();
			window.print();
			return;
		}

		if ('native-share' === action) {
			event.preventDefault();
			var shareData = {
				title: button.getAttribute('data-title') || document.title,
				url: button.getAttribute('data-url') || window.location.href
			};
			if (navigator.share) {
				navigator.share(shareData).catch(function () {});
			} else {
				copyText(shareData.url, i18n('link_copied', 'Link copied'));
			}
			return;
		}

		if ('toggle-list' === action) {
			event.preventDefault();
			var panel = button.closest('.ss-books-toc');
			if (!panel) {
				return;
			}
			var list = panel.querySelector('ol');
			var hidden = panel.classList.toggle('is-collapsed');
			if (list) {
				list.hidden = hidden;
			}
			button.textContent = hidden ? 'Show' : 'Hide';
		}
	}, false);
})();
