(function () {
	'use strict';

	function rescueSliders() {
		var sliders = document.querySelectorAll('.cm-featured-category-slider .cm-slider-area-rotate');

		sliders.forEach(function (slider) {
			var slides = slider.querySelectorAll('.cm-single-slide');

			if (!slides.length) {
				return;
			}

			slider.style.visibility = 'visible';
			slider.style.height = 'auto';

			var hasVisibleSlide = Array.prototype.some.call(slides, function (slide) {
				var style = window.getComputedStyle(slide);
				return style.display !== 'none' && slide.offsetHeight > 0;
			});

			if (!hasVisibleSlide) {
				slides[0].classList.remove('displaynone');
				slides[0].classList.add('displayblock');
			}
		});
	}

	function removeEmptyHomeHeadings() {
		if (!document.body || !document.body.classList.contains('home')) {
			return;
		}

		document.querySelectorAll('h2, h3').forEach(function (heading) {
			if (!heading.textContent.trim()) {
				heading.remove();
			}
		});
	}

	function runFixes() {
		rescueSliders();
		removeEmptyHomeHeadings();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', runFixes);
	} else {
		runFixes();
	}

	window.addEventListener('load', function () {
		runFixes();
		window.setTimeout(runFixes, 500);
		window.setTimeout(runFixes, 1600);
	});
}());
