// What the pages of the shops do. Everything starts with lavkooPanels.onStart, so it also works for what is loaded later.
(function () {
    'use strict';

    var panels = window.lavkooPanels;

    // ---- the book: one spread for every currency, turned by its mark
    function turn(spread, mark) {
        spread.querySelectorAll('[role="tab"]').forEach(function (other) {
            var chosen = other === mark;
            other.setAttribute('aria-selected', String(chosen));
            other.tabIndex = chosen ? 0 : -1;
            document.getElementById(other.getAttribute('aria-controls')).hidden = !chosen;
        });
    }

    panels.onStart('[data-k-tome]', function (spread) {
        var marks = Array.from(spread.querySelectorAll('[role="tab"]'));
        marks.forEach(function (mark, place) {
            mark.addEventListener('click', function () { turn(spread, mark); });
            mark.addEventListener('keydown', function (event) {
                var step = { ArrowLeft: 1, ArrowRight: -1 }[event.key];
                if (!step) { return; }
                if (document.documentElement.dir !== 'rtl') { step = -step; }
                var next = marks[(place + step + marks.length) % marks.length];
                turn(spread, next);
                next.focus();
            });
        });
    });

    // ---- the days are only asked for when the period is one of the person's own
    panels.onStart('[data-k-book-ask]', function (form) {
        var days = form.querySelector('[data-k-days]');
        form.elements.date_type.addEventListener('change', function () {
            days.hidden = this.value !== 'custom_date';
            days.querySelectorAll('input').forEach(function (day) { day.disabled = days.hidden; day.required = !days.hidden; });
        });
    });

    // ---- a rule says at once what it would be, before it is saved
    panels.onStart('[data-k-rule]', function (rule) {
        var held = rule.querySelector('.switcher_input');
        var rate = rule.querySelector('[name="commission"]');
        var coin = rule.querySelector('[data-k-coin]');
        var number = rule.querySelector('[name="gst"]');
        var stamp = rule.querySelector('[data-k-stamp]');
        function say() {
            rule.querySelectorAll('[data-k-when-on]').forEach(function (line) { line.hidden = !held.checked; });
            rule.querySelectorAll('[data-k-when-off]').forEach(function (line) { line.hidden = held.checked; });
            if (coin) { coin.style.setProperty('--k-share', Math.min(100, Number(held.checked ? rate.value : coin.dataset.kPlatform) || 0)); }
            if (stamp) { stamp.textContent = held.checked ? number.value : ''; }
        }
        [held, rate, number].forEach(function (field) { if (field) { field.addEventListener('input', say); field.addEventListener('change', say); } });
        say();
    });
}());
