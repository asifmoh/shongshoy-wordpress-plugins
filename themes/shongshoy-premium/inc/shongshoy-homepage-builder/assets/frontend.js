(function () {
    'use strict';

    function initSlider(root) {
        var slides = Array.prototype.slice.call(root.querySelectorAll('.sshp-slide'));
        if (slides.length < 2) return;

        var dots = Array.prototype.slice.call(root.querySelectorAll('.sshp-dot'));
        var prev = root.querySelector('.sshp-prev');
        var next = root.querySelector('.sshp-next');
        var index = 0;
        var autoplay = parseInt(root.getAttribute('data-autoplay') || '0', 10);
        var timer = null;
        var paused = false;
        var pointerStartX = null;
        var pointerStartY = null;
        var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reduceMotion) autoplay = 0;

        function show(target) {
            index = (target + slides.length) % slides.length;
            slides.forEach(function (slide, i) {
                var active = i === index;
                slide.classList.toggle('is-active', active);
                slide.setAttribute('aria-hidden', active ? 'false' : 'true');
            });
            dots.forEach(function (dot, i) {
                var active = i === index;
                dot.classList.toggle('is-active', active);
                dot.setAttribute('aria-current', active ? 'true' : 'false');
            });
        }

        function stop() {
            if (timer) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        function restart() {
            stop();
            if (!paused && !document.hidden && autoplay > 0) {
                timer = window.setInterval(function () { show(index + 1); }, autoplay);
            }
        }

        function go(target) {
            show(target);
            restart();
        }

        if (prev) prev.addEventListener('click', function () { go(index - 1); });
        if (next) next.addEventListener('click', function () { go(index + 1); });
        dots.forEach(function (dot) {
            dot.addEventListener('click', function () {
                go(parseInt(dot.getAttribute('data-slide-to') || '0', 10));
            });
        });

        root.addEventListener('mouseenter', function () { paused = true; stop(); });
        root.addEventListener('mouseleave', function () { paused = false; restart(); });
        root.addEventListener('focusin', function () { paused = true; stop(); });
        root.addEventListener('focusout', function () { paused = false; restart(); });

        root.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') go(index - 1);
            if (event.key === 'ArrowRight') go(index + 1);
        });

        root.addEventListener('pointerdown', function (event) {
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            pointerStartX = event.clientX;
            pointerStartY = event.clientY;
        }, {passive: true});

        root.addEventListener('pointerup', function (event) {
            if (pointerStartX === null || pointerStartY === null) return;
            var dx = event.clientX - pointerStartX;
            var dy = event.clientY - pointerStartY;
            pointerStartX = null;
            pointerStartY = null;
            if (Math.abs(dx) < 45 || Math.abs(dx) <= Math.abs(dy)) return;
            go(dx < 0 ? index + 1 : index - 1);
        }, {passive: true});

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) stop(); else restart();
        });

        show(0);
        restart();
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.sshp-top').forEach(initSlider);
    });
}());
