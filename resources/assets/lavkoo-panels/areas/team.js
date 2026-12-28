// What only the pages of the people who work here do.
(function () {
    'use strict';

    const panels = window.lavkooPanels;

    // ---- the cash a rider hands over: what stays with them is counted while the sum is typed
    panels.onStart('[data-k-take]', (form) => {
        const amount = form.querySelector('[name="amount"]');
        const moneys = [...form.querySelectorAll('[name="currency_code"][type="radio"]')];
        const said = form.querySelector('[data-k-said]');
        const all = form.querySelector('[data-k-all]');
        const figure = /\d[\d,]*(?:\.(\d+))?/;
        const written = () => (moneys.length ? moneys.find((money) => money.checked)?.dataset.held : form.querySelector('[data-k-held]')?.textContent) || '';
        const count = () => {
            const held = written();
            const [found, decimals = ''] = held.match(figure) || [];
            const has = found ? Number(found.replaceAll(',', '')) : 0;
            const left = has - Number(amount.value || 0);
            const isTooMuch = Boolean(found) && left < -1e-9;
            all.hidden = !has;
            all.value = has.toFixed(decimals.length);
            amount.setCustomValidity(isTooMuch ? form.dataset.kMore : '');
            said.classList.toggle('is-too-much', isTooMuch);
            said.textContent = '';
            if (!found || !amount.value) return;
            if (isTooMuch) said.textContent = form.dataset.kMore;
            else if (left < 1e-9) said.textContent = form.dataset.kNothing;
            else {
                const rest = document.createElement('b');
                rest.className = 'k-num';
                rest.textContent = held.trim().replace(figure, left.toLocaleString('en-US', { minimumFractionDigits: decimals.length, maximumFractionDigits: decimals.length }));
                said.append(`${form.dataset.kLeft}: `, rest);
            }
        };
        [amount, ...moneys].forEach((field) => field.addEventListener('input', count));
        all.addEventListener('click', () => {
            amount.value = all.value;
            amount.dispatchEvent(new Event('input', { bubbles: true }));
        });
        count();
    });
})();
