// What only the pages of the customers do.
(function () {
    'use strict';

    const panels = window.lavkooPanels;

    // ---- the days of a filter: the two dates are asked for only when somebody wants days of their own, and the second is never before the first
    panels.onStart('[data-k-days]', (part) => {
        const period = part.querySelector('select[name="date_type"]');
        const [from, to] = [part.querySelector('[name="from"]'), part.querySelector('[name="to"]')];
        const days = from.closest('.k-own-filter__days');
        const fit = () => {
            const isOwn = period.value === 'custom_date';
            days.hidden = !isOwn;
            [from, to].forEach((day) => {
                day.required = isOwn;
                if (!isOwn) day.value = '';
            });
            to.min = from.value;
            from.max = to.value;
        };
        [period, from, to].forEach((field) => field.addEventListener('change', fit));
        fit();
    });

    // ---- a vessel fills when it comes into view
    panels.onStart('[data-k-fills]', (vessel) => panels.whenSeen(vessel, () => vessel.classList.add('is-in')));

    // ---- the moneys of the wallets: one of them stands on the counter
    panels.onStart('[data-k-coins]', (coins) => {
        const tabs = [...coins.querySelectorAll('[role="tab"]')];
        const show = (chosen) => tabs.forEach((tab) => {
            const isChosen = tab === chosen;
            tab.setAttribute('aria-selected', String(isChosen));
            tab.tabIndex = isChosen ? 0 : -1;
            document.getElementById(tab.getAttribute('aria-controls')).hidden = !isChosen;
            if (isChosen) tab.scrollIntoView({ block: 'nearest', inline: 'center' });
        });
        tabs.forEach((tab, at) => {
            tab.addEventListener('click', () => show(tab));
            tab.addEventListener('keydown', (event) => {
                const step = { ArrowDown: 1, ArrowUp: -1, ArrowRight: 1, ArrowLeft: -1 }[event.key];
                if (!step) return;
                event.preventDefault();
                const turned = event.key.length > 9 && getComputedStyle(coins).direction === 'rtl' ? -step : step;
                const next = tabs[(at + turned + tabs.length) % tabs.length];
                show(next);
                next.focus();
            });
        });
    });

    // ---- a number that is copied when it is pressed
    panels.onStart('[data-k-copies]', (button) => button.addEventListener('click', async () => {
        await navigator.clipboard.writeText(button.dataset.kCopies);
        window.toastMagic.success(button.dataset.kCopied);
    }));

    // ---- money for a wallet: asked for, said back, and only then added
    panels.onStart('#add-fund', (form) => {
        const field = (name) => form.querySelector({ amount: '#amount', market: '#credit-market', customer_id: '#fund-customer', reference: '#reference' }[name]);
        const steps = [...form.querySelectorAll('[data-k-step]')];
        const mistake = form.querySelector('#amount_error');
        const chosen = (select) => select?.selectedOptions[0];
        const currency = () => chosen(field('market'))?.dataset.currency || form.querySelector('[data-k-currency]').dataset.kOwn;
        const goTo = (step) => {
            form.dataset.kAt = step;
            steps.forEach((part) => { part.hidden = part.dataset.kStep !== step; });
        };
        const complain = (text) => { mistake.textContent = text; mistake.hidden = !text; };
        const firstMistake = () => [field('customer_id'), field('market'), field('amount')].find((asked) => asked && (!asked.value || (asked.name === 'amount' && !(asked.valueAsNumber > 0))));
        const say = () => {
            const said = {
                amount: field('amount').value,
                currency: currency(),
                person: chosen(field('customer_id')).textContent.trim(),
                market: chosen(field('market'))?.textContent.replace(/\s*\([^()]*\)\s*$/, '').trim() ?? '',
                reference: field('reference').value.trim(),
            };
            form.querySelectorAll('[data-k-says]').forEach((place) => { place.textContent = said[place.dataset.kSays]; });
            form.querySelector('[data-k-if="reference"]').hidden = !said.reference;
        };
        const add = async () => {
            const buttons = [...form.querySelectorAll('button')];
            buttons.forEach((button) => { button.disabled = true; });
            const answer = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
                .then((response) => (response.ok ? response.json() : { errors: [form.dataset.kFailed] }))
                .catch(() => ({ errors: [form.dataset.kFailed] }));
            if (!answer.errors) {
                window.toastMagic.success(form.dataset.kDone);
                setTimeout(() => window.location.reload(), 500);
                return;
            }
            buttons.forEach((button) => { button.disabled = false; });
            goTo('ask');
            complain(Object.values(answer.errors).map((error) => error.message ?? error).join(' '));
        };
        const name = () => { form.querySelector('[data-k-currency]').textContent = field('market')?.value || !field('market') ? currency() : ''; };

        goTo('ask');
        name();
        if (field('market')) panels.whenChanged(field('market'), name);
        form.addEventListener('input', () => complain(''));
        form.querySelector('[data-k-back]').addEventListener('click', () => goTo('ask'));
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (form.dataset.kAt === 'say') { add(); return; }
            const wrong = firstMistake();
            complain(wrong?.dataset.kMissing ?? '');
            if (wrong) { wrong.focus(); return; }
            say();
            goTo('say');
            form.querySelector('.k-slip__said').focus();
        });
        form.closest('.offcanvas').addEventListener('hidden.bs.offcanvas', () => { goTo('ask'); complain(''); });
    });

    // the shared check of the forms lets an empty box through to the server, which then loads the page again without the window; the browser asks for it at the box itself
    panels.onStart('#profileUpdateOffcanvas form', (form) => form.addEventListener('click', (event) => {
        if (event.target.closest('[type="submit"]') && !form.reportValidity()) event.preventDefault();
    }));

    // the sentence of a bonus: the hill beside it grows as the bonus does, and a figure that gives nothing, or too much, is said while it is typed
    panels.onStart('#add-wallet-bonus-setup', (form) => {
        const [kind, least, bonus, most, begins, ends] = ['#bonus-type', '#min_add_money_amount', '#bonus_amount', '#max_bonus_amount', '#start-date-time', '#end-date-time'].map((name) => form.querySelector(name));
        const rise = form.querySelector('[data-k-rise]');
        const doubt = form.querySelector('[data-k-doubts]');
        const sizeOf = (field) => field.valueAsNumber || 0;
        const show = () => {
            const isShare = kind.value === 'percentage';
            const first = isShare ? sizeOf(least) * sizeOf(bonus) / 100 : sizeOf(bonus);
            const highest = isShare ? sizeOf(most) : first;
            const isAnswered = [least, bonus, isShare ? most : bonus].every((field) => field.value !== '');
            rise.style.setProperty('--k-starts', isAnswered ? (highest > 0 ? Math.min(1, first / highest) : 0) : isShare ? .1 : 1);
            const said = !isAnswered ? '' : highest <= 0 || first <= 0 ? doubt.dataset.nothing : Math.min(first, highest) > sizeOf(least) ? doubt.dataset.much : '';
            doubt.textContent = said;
            doubt.hidden = !said;
            rise.classList.toggle('is-flat', isAnswered && highest <= 0);
        };
        // a fixed bonus has no highest one, and is kept with a nought there
        const ownTheMost = () => {
            if (kind.value === 'fixed') most.value ||= '0';
            else if (most.value === '0') most.value = most.defaultValue === '0' ? '' : most.defaultValue;
        };

        kind.addEventListener('change', ownTheMost);
        begins.addEventListener('change', () => { ends.min = begins.value; });
        form.addEventListener('reset', () => setTimeout(show, 90));
        panels.whenChanged(form, show);
    });
}());
