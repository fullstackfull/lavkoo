// The reports: their period is one press, every part of a page that is counted in a currency follows the one that is open, and lines without a figure step back.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;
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

    onStart('[data-k-lines]', (lines) => {
        const button = lines.querySelector('[data-k-still-lines]'), said = lines.querySelector('[data-k-still-count]'), rows = [...lines.querySelectorAll('tbody > tr')];
        const show = () => {
            const open = lines.closest('[data-k-report]')?.dataset.kOpen;
            const ofIt = rows.filter((row) => !row.dataset.kOf || !open || row.dataset.kOf === open), still = ofIt.filter((row) => row.hasAttribute('data-k-still'));
            const isShown = button.getAttribute('aria-pressed') === 'true' || still.length === ofIt.length;
            rows.forEach((row) => { row.hidden = !ofIt.includes(row) || (!isShown && row.hasAttribute('data-k-still')); });
            button.hidden = !still.length || still.length === ofIt.length;
            said.textContent = still.length;
        };
        button.addEventListener('click', () => {
            button.setAttribute('aria-pressed', String(button.getAttribute('aria-pressed') !== 'true'));
            show();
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
            page.querySelectorAll('[data-k-lines]').forEach((lines) => lines.dispatchEvent(new CustomEvent('k-report:money')));
        };
        buttons.forEach((button) => button.addEventListener('click', () => {
            open(button.value);
            sessionStorage.setItem(KEPT, button.value.split('|')[0]);
        }));
        const kept = sessionStorage.getItem(KEPT);
        open((buttons.find((button) => kept && button.value.split('|')[0] === kept) || buttons.find((button) => button.getAttribute('aria-pressed') === 'true') || buttons[0]).value);
    });
})();
