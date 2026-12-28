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
                line.querySelectorAll('b, i').forEach(function (part) { if (/\p{L}/u.test(part.textContent)) part.setAttribute('dir', 'auto'); });
                return line;
            }));
        }
        bench.addEventListener('k-bench:shown', show);
        show();
    });

    // ---- a password says at once which of its rules it keeps, and whether it was written twice alike
    panels.onStart('[data-k-rules]', function (rules) {
        var form = rules.closest('form');
        var word = form.elements.password;
        var again = form.elements.confirm_password;
        function say() {
            Array.from(rules.children).forEach(function (rule) { rule.classList.toggle('is-met', new RegExp(rule.dataset.kIs).test(word.value)); });
            form.querySelector('[data-k-not-the-same]').hidden = again.value === '' || again.value === word.value;
        }
        form.addEventListener('input', say);
        form.addEventListener('reset', function () { setTimeout(say); });
        say();

        // What is wrong is shown where it is, before anybody is asked whether the shop should open.
        function isWrong(field) {
            return field.value.trim() === '' || (field === word && rules.querySelector('li:not(.is-met)')) || (field === again && again.value !== word.value);
        }
        form.addEventListener('submit', function (event) {
            var wrong = Array.from(form.querySelectorAll('[required]')).filter(function (field) {
                field.removeAttribute('aria-invalid');
                if (isWrong(field)) { field.setAttribute('aria-invalid', 'true'); }
                return isWrong(field);
            });
            if (!wrong.length) { return; }
            wrong[0].closest('.k-field').scrollIntoView({ block: 'center' });
            wrong[0].focus({ preventScroll: true });
            var isMissing = wrong[0].value.trim() === '';
            window.toastMagic.error(isMissing ? wrong[0].dataset.requiredMsg : wrong[0] === word ? rules.querySelector('li:not(.is-met)').textContent : form.querySelector('[data-k-not-the-same]').textContent);
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
        ['input', 'change'].forEach(function (name) {
            form.addEventListener(name, function (event) {
                if (event.target.required && !isWrong(event.target)) { event.target.removeAttribute('aria-invalid'); }
            });
        });
    });

    // ---- a paper that is laid down: its picture or its name, a look at it, and away with it
    panels.onStart('[data-k-certificate]', function (place) {
        var field = place.querySelector('input');
        var picture = place.querySelector('img');
        var name = place.querySelector('[data-k-file-name]');
        var ways = place.querySelector('.k-certificate__ways');
        var address = '';
        function show() {
            var file = field.files[0];
            if (address) { URL.revokeObjectURL(address); }
            address = file ? URL.createObjectURL(file) : '';
            place.classList.toggle('is-laid', !!file);
            name.textContent = file ? file.name : name.dataset.kEmpty;
            picture.hidden = !file || file.type.indexOf('image/') !== 0;
            picture.src = picture.hidden ? '' : address;
            ways.hidden = !file;
            ways.querySelector('a').href = address;
        }
        // Whoever judges the file may take it away again, so it is read after them.
        field.addEventListener('change', function () { setTimeout(show); });
        field.form.addEventListener('reset', function () { setTimeout(show); });
        ways.querySelector('button').addEventListener('click', function () {
            field.value = '';
            field.dispatchEvent(new Event('change', { bubbles: true }));
            field.focus();
        });
    });

    // ---- the calendar writes into its field without a word; the day is said in words beside it
    panels.onStart('#tin_expire_date', function (field) {
        window.jQuery(field).on('apply.daterangepicker cancel.daterangepicker', function () { setTimeout(function () { field.dispatchEvent(new Event('change', { bubbles: true })); }); });
    });
}());
