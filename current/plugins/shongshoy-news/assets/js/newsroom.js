(function () {
    'use strict';

    function initCopyButtons() {
        document.querySelectorAll('[data-ssn-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                var url = button.getAttribute('data-ssn-copy') || window.location.href;
                var original = button.textContent;

                function success() {
                    button.textContent = window.ssnNewsroomL10n ? ssnNewsroomL10n.copied : 'কপি হয়েছে';
                    window.setTimeout(function () {
                        button.textContent = original;
                    }, 1800);
                }

                function failure() {
                    button.textContent = window.ssnNewsroomL10n ? ssnNewsroomL10n.copyFailed : 'লিংক কপি করা যায়নি';
                    window.setTimeout(function () {
                        button.textContent = original;
                    }, 1800);
                }

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(url).then(success).catch(failure);
                    return;
                }

                var input = document.createElement('textarea');
                input.value = url;
                input.setAttribute('readonly', '');
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.select();

                try {
                    document.execCommand('copy') ? success() : failure();
                } catch (error) {
                    failure();
                }
                document.body.removeChild(input);
            });
        });
    }

    function initTickers() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        document.querySelectorAll('[data-ssn-ticker]').forEach(function (viewport) {
            var track = viewport.querySelector('.ssn-breaking__track');
            var items = track ? Array.prototype.slice.call(track.children) : [];
            var index = 0;
            var timer = null;

            if (!track || items.length < 2) {
                return;
            }

            function render() {
                track.style.transform = 'translate3d(' + (-index * 100) + '%,0,0)';
            }

            function start() {
                if (timer || document.hidden) {
                    return;
                }
                timer = window.setInterval(function () {
                    index = (index + 1) % items.length;
                    render();
                }, 5200);
            }

            function stop() {
                if (timer) {
                    window.clearInterval(timer);
                    timer = null;
                }
            }

            viewport.addEventListener('mouseenter', stop);
            viewport.addEventListener('mouseleave', start);
            viewport.addEventListener('focusin', stop);
            viewport.addEventListener('focusout', start);
            document.addEventListener('visibilitychange', function () {
                if (document.hidden) {
                    stop();
                } else {
                    start();
                }
            });
            window.addEventListener('resize', render, { passive: true });
            start();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initCopyButtons();
            initTickers();
        });
    } else {
        initCopyButtons();
        initTickers();
    }
}());
