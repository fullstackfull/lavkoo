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

    // ---- the lines of a form: one comes, one goes, and "required" always stays with its own line
    panels.onStart('[data-k-asking]', function (asking) {
        var list = asking.querySelector('ol');
        var add = asking.querySelector('#add-more-field');
        var stood = list.innerHTML;
        function count() {
            Array.from(list.children).forEach(function (line, place) { line.querySelector('[type="checkbox"]').name = 'is_required[' + place + ']'; });
            add.hidden = list.children.length >= Number(asking.dataset.kMost);
            asking.querySelector('[data-k-full]').hidden = !add.hidden;
        }
        function tell() { list.dispatchEvent(new Event('input', { bubbles: true })); }
        add.addEventListener('click', function () {
            list.append(asking.querySelector('template').content.cloneNode(true));
            list.lastElementChild.classList.add('is-new');
            count();
            tell();
            list.lastElementChild.querySelector('[name="field_name[]"]').focus();
        });
        list.addEventListener('click', function (event) {
            var out = event.target.closest('.remove-field');
            if (!out || list.children.length < 2) { return; }
            out.closest('li').remove();
            count();
            tell();
        });
        asking.closest('form').addEventListener('reset', function () {
            list.innerHTML = stood;
            count();
            setTimeout(tell);
        });
    });

    // ---- the paper beside it is written with the form
    panels.onStart('[data-k-bench] [data-k-blank]', function (paper) {
        var bench = paper.closest('[data-k-bench]');
        var known = JSON.parse(paper.dataset.kBlank || '{}');
        function put(name, said) { var part = paper.querySelector(name); part.textContent = said || part.dataset.kEmpty; }
        function show() {
            put('[data-k-blank-name]', bench.querySelector('[name="method_name"]').value.trim());
            put('[data-k-blank-for]', Array.from(bench.querySelectorAll('[data-k-who]:checked')).map(function (box) { return box.dataset.kWho; }).join(document.documentElement.dir === 'rtl' ? '، ' : ', '));
            paper.querySelector('[data-k-blank-first]').hidden = !bench.querySelector('#flex-check-default-method').checked;
            paper.querySelector('[data-k-blank-lines]').replaceChildren.apply(paper.querySelector('[data-k-blank-lines]'), Array.from(bench.querySelectorAll('[data-k-asking] ol > li')).map(function (asked) {
                var label = asked.querySelector('[name="field_name[]"]').value.trim();
                var line = panels.create('li', asked.querySelector('[type="checkbox"]').checked ? 'is-must' : '');
                line.dataset.kKind = asked.querySelector('select').value;
                line.append(panels.create('b', '', known[label] || label || '…'), panels.create('i', '', asked.querySelector('[name="placeholder_text[]"]').value));
                line.querySelectorAll('b, i').forEach(function (part) { part.setAttribute('dir', 'auto'); });
                return line;
            }));
        }
        bench.addEventListener('k-bench:shown', show);
        show();
    });
}());
