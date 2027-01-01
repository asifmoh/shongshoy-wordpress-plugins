(function () {
	'use strict';

	if (window.ssTocBound) return;
    window.ssTocBound = true;
    var config = window.ShongshoyCoreToc || {};

	document.addEventListener('click', function (event) {
		var toggle = event.target.closest ? event.target.closest('[data-ss-toc] .ss-toc-toggle') : null;
		if (toggle) {
			var box = toggle.closest('[data-ss-toc]');
			var collapsed = !box.classList.contains('is-collapsed');
			box.classList.toggle('is-collapsed', collapsed);
			toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
			toggle.textContent = collapsed ? (toggle.getAttribute('data-show-label') || config.show || 'Show') : (toggle.getAttribute('data-hide-label') || config.hide || 'Hide');
			return;
		}

		if (!config.smooth) {
			return;
		}

		var link = event.target.closest ? event.target.closest('[data-ss-toc] a[href^="#"]') : null;
		if (!link) {
			return;
		}

		var fragment = link.getAttribute('href').slice(1);
		var target = document.getElementById(fragment);
		if (!target) {
			try {
				target = document.getElementById(decodeURIComponent(fragment));
			} catch (error) {
				target = null;
			}
		}
		if (!target) {
			return;
		}

		event.preventDefault();
		var top = target.getBoundingClientRect().top + window.pageYOffset - (parseInt(config.offset, 10) || 0);
		window.history.pushState(null, '', link.getAttribute('href'));
		window.scrollTo({ top: top, behavior: 'smooth' });
	});
})();
