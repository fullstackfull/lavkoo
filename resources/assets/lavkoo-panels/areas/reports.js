// The reports: their period is one press, every part of a page that is counted in a currency follows the one that is open, and lines without a figure step back.
(() => {
    'use strict';

    const { onStart, whenChanged, skyline, amount } = window.lavkooPanels;
    const KEPT = 'k-report-money';

    onStart('[data-k-when-asked]', (when) => {
        const form = when.closest('form'), chosen = when.querySelector('[name="date_type"]'), days = when.querySelector('.k-when__days'), buttons = [...when.querySelectorAll('[data-k-period]')];
        const isBetweenDays = () => chosen.value === 'custom_date';
        buttons.forEach((button) => button.addEventListener('click', () => {
            chosen.value = button.dataset.kPeriod;
            buttons.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            days.hidden = !isBetweenDays();
            days.querySelectorAll('input').forEach((day) => { day.required = isBetweenDays(); });
            if (isBetweenDays()) return days.querySelector('input').focus();
            form.requestSubmit();
        }));
        const [from, to] = days.querySelectorAll('input');
        const inOrder = () => { to.min = from.value; from.max = to.value; };
        days.addEventListener('change', inOrder);
        inOrder();
    });

    // A choice beside the period, for whom the report is read, is asked for as soon as it is made.
    onStart('[data-k-who]', (who) => {
        const select = who.querySelector('select'), stood = select.value;
        whenChanged(who, () => { if (select.value !== stood) select.form.requestSubmit(); });
    });

    // What was sold over the period and in the one before it, in the currency that is open.
    onStart('[data-k-report-sky]', (part) => {
        const { period, blocks } = JSON.parse(part.dataset.kReportSky), words = JSON.parse(part.dataset.kWords), page = part.closest('[data-k-report]');
        const field = part.querySelector('[data-k-sky-field]'), sky = skyline(field), legend = part.querySelector('[data-k-sky-before]');
        const hasSold = (line) => (line || []).some((value) => value > 0);
        const show = () => {
            const block = blocks[page.dataset.kOpen] || (page.dataset.kOpen ? null : Object.values(blocks)[0]);
            const isSold = !!block && (hasSold(block.values) || hasSold(block.before));
            part.classList.toggle('is-empty', !isSold);
            part.dataset.kNothing = words.nothing;
            if (!isSold) return;
            const decimals = (block.text.match(/\.(\d+)\D*$/) || ['', ''])[1].length, isCompared = hasSold(block.before);
            legend.hidden = !isCompared;
            sky.show({
                name: words.name, ordersName: words.orders, words: period.words, labels: period.labels, marks: period.marks, longLabels: period.long_labels,
                values: block.values, back: [], orders: block.orders, before: isCompared ? block.before : [], backBefore: [], ordersBefore: isCompared ? block.orders_before : [],
                beforeLabels: period.before_labels, beforeMarks: period.before_marks, beforeLongLabels: period.before_long_labels,
                written: (value) => block.text.replace(/[\d,]+(?:\.\d+)?/, amount(value, decimals)),
            });
        };
        part.addEventListener('k-report:money', show);
        show();
    });

    // All figures of a line open beneath it.
    onStart('[data-k-line-open]', (button) => {
        const more = document.getElementById(button.getAttribute('aria-controls')), line = button.closest('tr');
        const turn = () => {
            const isOpen = more.hidden;
            more.hidden = !isOpen;
            line.classList.toggle('is-open', isOpen);
            button.setAttribute('aria-expanded', String(isOpen));
        };
        line.addEventListener('click', ({ target }) => {
            if (target.closest('[data-k-line-open]') || !(target.closest('a, button, input, label') || String(getSelection()))) turn();
        });
    });

    // The lines of a table that are counted in the currency that is open. Lines without a figure step back, and of a long table only the first stand there until the rest is asked for.
    onStart('[data-k-lines]', (lines) => {
        const still = lines.querySelector('[data-k-still-lines]'), rest = lines.querySelector('[data-k-rest]'), rows = [...lines.querySelectorAll('tbody > tr')], first = Number(lines.dataset.kFirst) || Infinity;
        const isPressed = (button) => button?.getAttribute('aria-pressed') === 'true';
        let isWhole = false;
        const show = () => {
            const open = lines.closest('[data-k-report]')?.dataset.kOpen;
            const ofIt = rows.filter((row) => !row.dataset.kOf || !open || row.dataset.kOf === open), quiet = ofIt.filter((row) => row.hasAttribute('data-k-still'));
            const told = isPressed(still) || quiet.length === ofIt.length ? ofIt : ofIt.filter((row) => !quiet.includes(row));
            const shown = new Set(isWhole ? told : told.slice(0, first));
            rows.forEach((row) => { row.hidden = !shown.has(row); });
            if (still) {
                still.hidden = !quiet.length || quiet.length === ofIt.length;
                lines.querySelector('[data-k-still-count]').textContent = quiet.length;
            }
            if (rest) {
                rest.hidden = shown.size === told.length;
                rest.querySelector('[data-k-rest-count]').textContent = told.length;
            }
        };
        still?.addEventListener('click', () => {
            still.setAttribute('aria-pressed', String(!isPressed(still)));
            show();
        });
        rest?.addEventListener('click', () => {
            isWhole = true;
            show();
            rows.filter((row) => !row.hidden)[first]?.querySelector('a, button')?.focus();
        });
        lines.addEventListener('k-report:money', show);
        show();
    });

    onStart('[data-k-money]', (choice) => {
        const page = choice.closest('[data-k-report]'), buttons = [...choice.querySelectorAll('button')];
        const open = (key) => {
            page.dataset.kOpen = key;
            buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.value === key)));
            page.querySelectorAll('[data-k-of]').forEach((part) => { part.hidden = part.dataset.kOf !== key; });
            page.querySelectorAll('[data-k-lines], [data-k-report-sky]').forEach((part) => part.dispatchEvent(new CustomEvent('k-report:money')));
        };
        buttons.forEach((button) => button.addEventListener('click', () => {
            open(button.value);
            sessionStorage.setItem(KEPT, button.value.split('|')[0]);
        }));
        const kept = sessionStorage.getItem(KEPT);
        open((buttons.find((button) => kept && button.value.split('|')[0] === kept) || buttons.find((button) => button.getAttribute('aria-pressed') === 'true') || buttons[0]).value);
    });
})();
