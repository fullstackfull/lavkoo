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

    // ---- a password cuts its own key, a tooth for each rule it keeps
    const isKept = (key) => !key.querySelector('li:not(.is-cut)');
    panels.onStart('[data-k-cutkey]', (key) => {
        const form = key.closest('form');
        const { password, confirm_password: again } = form.elements;
        const rules = [...key.querySelectorAll('li')];
        const teeth = key.querySelectorAll('.k-cutkey__tooth');
        const cut = () => {
            const isWritten = password.value !== '';
            rules.forEach((rule, place) => {
                const isCut = isWritten && new RegExp(rule.dataset.kIs).test(password.value);
                rule.classList.toggle('is-cut', isCut);
                teeth[place].classList.toggle('is-cut', isCut);
            });
            const isAlike = password.value === again.value;
            key.querySelector('[data-k-differ]').hidden = isAlike || again.value === '';
            key.querySelector('[data-k-fits]').hidden = !(isWritten && isAlike && isKept(key));
            key.classList.toggle('is-fitting', isWritten && isAlike && isKept(key));
        };
        form.addEventListener('input', cut);
        form.addEventListener('reset', () => setTimeout(cut));
        cut();
    });

    // ---- what is missing or wrong is shown where it is, before anybody is asked whether they are sure
    panels.onStart('[data-k-first-what-is-wrong]', (form) => {
        const key = form.querySelector('[data-k-cutkey]');
        const { password, confirm_password: again } = form.elements;
        const wrongOf = (field) => {
            if (field.required && field.value.trim() === '') return field.dataset.requiredMsg;
            if (field.closest('.k-own-word') && field.value === '') return field.closest('.k-own-word').querySelector('label').textContent;
            if (field.type === 'email' && !field.validity.valid) return field.validationMessage;
            if (key && password.value !== '' && field === password && !isKept(key)) return key.querySelector('li:not(.is-cut)').textContent;
            return key && field === again && again.value !== password.value ? key.querySelector('[data-k-differ]').textContent : '';
        };
        form.addEventListener('click', (event) => {
            if (!event.target.closest('.form-submit, [type="submit"]')) return;
            const fields = [...form.elements].filter((field) => field.name || field.type === 'tel');
            fields.forEach((field) => field.removeAttribute('aria-invalid'));
            const wrong = fields.filter((field) => wrongOf(field));
            if (!wrong.length) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            wrong.forEach((field) => field.setAttribute('aria-invalid', 'true'));
            wrong[0].closest('.k-field')?.scrollIntoView({ block: 'center' });
            wrong[0].focus({ preventScroll: true });
            window.toastMagic.error(wrongOf(wrong[0]));
        }, true);
        form.addEventListener('input', ({ target }) => wrongOf(target) || target.removeAttribute('aria-invalid'));
    });
})();
