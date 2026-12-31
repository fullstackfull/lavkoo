/*
 | Asks the visitor whether they may be measured and advertised to, keeps their answer, and starts what waits for it.
 |
 | What waits stands in a <template data-consent-tags>, where a browser asks nobody for it: the advertising tags of the shop and the script that counts what only the
 | browser sees. It starts after the page is there, so it takes nothing from the first picture. After a no the cookies of the tags are taken back, and a page on
 | which they ran already is loaded again without them; the cookies of the shop itself are taken back by the server with the next page.
 */
(function () {
    'use strict';

    var COOKIE = '6valley_cookie_consent';
    var OF_THE_TAGS = /^(_fbp|_fbc|_ga|_gid|_gat|_gcl_|_dc_gtm|_ttp|_tt_|ttcsid|_scid|_sctr|_screload|_pin_|_pinterest|_twclid|_twpid|li_|_li|lidc|bcookie|_guid|ln_or)/;

    var held = document.getElementById('consent');
    if (!held) return;

    var isRunning = false;

    function answer() {
        var found = document.cookie.match(new RegExp('(?:^|;\\s*)' + COOKIE + '=([^;]*)'));
        return found ? found[1] : null;
    }

    function keep(said) {
        document.cookie = COOKIE + '=' + said + '; max-age=' + 60 * 60 * 24 * Number(held.dataset.days) + '; path=/; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
    }

    function section() {
        var place = document.getElementById('cookie-section');
        if (!place) {
            place = document.createElement('section');
            place.id = 'cookie-section';
            document.body.appendChild(place);
        }
        return place;
    }

    function ask() {
        if (typeof window.askForConsent !== 'function') return;
        var place = section();
        window.askForConsent();
        var text = place.querySelector('.cookie-text');
        if (text && !text.textContent.trim()) text.textContent = held.dataset.question;
    }

    // A script that is copied out of a template does not run: it has to be made anew.
    function start() {
        if (isRunning) return;
        isRunning = true;
        Array.prototype.forEach.call(document.querySelectorAll('template[data-consent-tags]'), function (template) {
            Array.prototype.forEach.call(template.content.children, function (waiting) {
                if (waiting.tagName === 'NOSCRIPT') return;
                var made = waiting.tagName === 'SCRIPT' ? document.createElement('script') : waiting.cloneNode(true);
                if (waiting.tagName === 'SCRIPT') {
                    Array.prototype.forEach.call(waiting.attributes, function (attribute) { made.setAttribute(attribute.name, attribute.value); });
                    made.text = waiting.text;
                }
                document.body.appendChild(made);
            });
        });
    }

    function startWhenThePageIsThere() {
        var later = window.requestIdleCallback ? function () { window.requestIdleCallback(start, {timeout: 3000}); } : function () { setTimeout(start, 300); };
        document.readyState === 'complete' ? later() : window.addEventListener('load', later);
    }

    function takeBackTheCookiesOfTheTags() {
        var parts = location.hostname.split('.');
        document.cookie.split(';').forEach(function (cookie) {
            var name = cookie.split('=')[0].trim();
            if (!OF_THE_TAGS.test(name)) return;
            document.cookie = name + '=; max-age=0; path=/';
            for (var from = 0; from < parts.length - 1; from++) {
                document.cookie = name + '=; max-age=0; path=/; domain=.' + parts.slice(from).join('.');
            }
        });
        [window.localStorage, window.sessionStorage].forEach(function (store) {
            Object.keys(store).forEach(function (name) { if (OF_THE_TAGS.test(name)) store.removeItem(name); });
        });
    }

    document.addEventListener('click', function (event) {
        var pressed = event.target.closest ? event.target.closest('#cookie-accept, #cookie-reject, [data-consent-open]') : null;
        if (!pressed) return;

        if (pressed.hasAttribute('data-consent-open')) {
            ask();
            var first = section().querySelector('button');
            if (first) first.focus();
            return;
        }

        var isYes = pressed.id === 'cookie-accept';
        keep(isYes ? 'accepted' : 'reject');
        section().style.display = 'none';

        if (isYes) {
            // Whoever came by the link of a person is counted now that they may be. The link opens the page they are on, so nothing on it moves.
            if (held.dataset.opened) fetch(held.dataset.opened, {credentials: 'same-origin', redirect: 'manual', keepalive: true}).catch(function () {});
            // What was kept back after a no is not in this page, so the page is asked for again with it.
            held.dataset.keptBack === '1' ? location.reload() : start();
            return;
        }
        try { takeBackTheCookiesOfTheTags(); } catch (error) { /* a browser that shuts its storage kept nothing in it */ }
        if (isRunning) location.reload();
    });

    var said = answer();
    var mayAsk = held.dataset.asks === '1' || document.getElementById('cookie-section') !== null;

    if (mayAsk) {
        Array.prototype.forEach.call(document.querySelectorAll('[data-consent-open]'), function (button) { button.classList.remove('d-none'); });
        if (said === null) ask();
    }
    if (held.dataset.keptBack !== '1' && (said === 'accepted' || (said === null && held.dataset.starts === '1'))) startWhenThePageIsThere();
})();
