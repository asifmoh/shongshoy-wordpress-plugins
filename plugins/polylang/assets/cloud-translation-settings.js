(function () {
	'use strict';
	var config = window.SSPLLCloudSettings;
	var output = document.querySelector('[data-sspll-cloud-result]');
	var buttons = Array.from(document.querySelectorAll('[data-sspll-cloud-test]'));
	if (!config || !output) return;
	buttons.forEach(function (button) {
		button.addEventListener('click', async function () {
			buttons.forEach(function (item) { item.disabled = true; }); output.textContent = '';
			var controller = new AbortController(); var timer = setTimeout(function () { controller.abort(); }, 28000);
			try {
				var body = new URLSearchParams({action:'shongshoy_polylang_cloud_test', nonce:config.nonce, operation:button.dataset.sspllCloudTest});
				var response = await fetch(config.url, {method:'POST',credentials:'same-origin',body:body,signal:controller.signal});
				if (!/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type') || '')) throw new Error(config.error);
				var result = await response.json();
				output.textContent = result && result.data && typeof result.data.message === 'string' ? result.data.message : config.error;
			} catch (error) { output.textContent = config.error; }
			finally { clearTimeout(timer); buttons.forEach(function (item) { item.disabled = false; }); }
		});
	});
})();
