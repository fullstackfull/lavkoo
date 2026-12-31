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
        const written = () => (moneys.length ? moneys.find((money) => money.checked)?.dataset.held : (form.querySelector('[data-k-held]') || form.parentElement.querySelector('[data-k-held]'))?.textContent) || '';
        const unit = form.querySelector('[data-k-unit]');
        const count = () => {
            if (unit && moneys.length) unit.textContent = moneys.find((money) => money.checked)?.value || '';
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
            if (!event.target.closest('.form-submit, .form-alert, [type="submit"]')) return;
            const fields = [...form.elements].filter((field) => field.name || field.type === 'tel');
            fields.forEach(panels.quiet);
            const wrong = fields.filter((field) => wrongOf(field));
            if (!wrong.length) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            const isTold = wrong.map((field) => panels.tell(field, field.validity.valueMissing ? panels.whatIsWrong(field) : wrongOf(field)));
            wrong[0].closest('.k-field')?.scrollIntoView({ block: 'center' });
            wrong[0].focus({ preventScroll: true });
            if (!isTold[0]) window.toastMagic.error(wrongOf(wrong[0]));
        }, true);
        form.addEventListener('input', ({ target }) => wrongOf(target) || panels.quiet(target));
    });

    // ---- the rights of a role: a door brings some of them with it, and the plate beside the form follows every tick
    panels.onStart('[data-k-rights]', (form) => {
        const boxes = [...form.querySelectorAll('.module-permission')];
        const boxOf = (key) => boxes.find((box) => box.value === key);
        const plate = form.closest('.k-bench')?.querySelector('[data-k-roleplate]');
        const rooms = [...form.querySelectorAll('[data-k-room]')];
        const show = () => {
            const rights = rooms.reduce((sum, room) => {
                const isOpen = Boolean(boxOf(room.dataset.kRoom)?.checked);
                const own = [...room.querySelectorAll('.module-permission')];
                const chosen = own.filter((box) => box.checked);
                room.querySelectorAll('[data-k-given]').forEach((said) => { said.hidden = !isOpen; });
                const door = room.querySelector('[data-k-shut]');
                door?.classList.toggle('is-wanted', !isOpen && chosen.length > 0);
                room.querySelectorAll('[data-k-grant]').forEach((way) => {
                    const { kGrant: grant } = way.dataset;
                    const isNow = grant === 'all' ? chosen.length === own.length : grant === '' ? !chosen.length : chosen.length === 1 && chosen[0].value === grant;
                    way.setAttribute('aria-pressed', String(isNow));
                });
                return sum + own.filter((box) => box.checked || (isOpen && box.closest('label').querySelector('[data-k-given]'))).length;
            }, 0);
            if (!plate) return;
            const doors = [...plate.querySelectorAll('[data-k-door]')];
            doors.forEach((door) => door.classList.toggle('is-open', Boolean(boxOf(door.dataset.kDoor)?.checked)));
            plate.querySelector('[data-k-count="doors"]').textContent = `${doors.filter((door) => door.classList.contains('is-open')).length} / ${doors.length}`;
            plate.querySelector('[data-k-count="rights"]').textContent = rights;
        };
        form.addEventListener('click', ({ target }) => {
            const way = target.closest('[data-k-grant]');
            if (!way) return;
            way.closest('[data-k-room]').querySelectorAll('.module-permission').forEach((box) => { box.checked = way.dataset.kGrant === 'all' || box.value === way.dataset.kGrant; });
            const all = form.querySelector('#select-all-module');
            if (all) all.checked = boxes.every((box) => box.checked);
            show();
        });
        form.addEventListener('change', () => setTimeout(show));
        form.addEventListener('reset', () => setTimeout(show));
        show();
    });

    // ---- the doors a chosen role opens light up on the plate beside the form
    panels.onStart('[data-k-role]', (role) => {
        const plate = role.closest('.k-bench').querySelector('[data-k-doorplate]');
        const names = plate.querySelector('[data-k-names]');
        const show = () => {
            const chosen = role.selectedOptions[0];
            const isOff = Boolean(chosen && 'off' in chosen.dataset);
            const opens = isOff ? [] : (chosen?.dataset.opens || '').split(' ');
            plate.querySelector('[data-k-its-role]').textContent = role.value ? chosen.textContent.trim() : '';
            plate.querySelector('[data-k-off]').hidden = !isOff;
            plate.querySelectorAll('[data-k-door]').forEach((door) => door.classList.toggle('is-open', opens.includes(door.dataset.kDoor)));
            names.textContent = role.value ? [...plate.querySelectorAll('.is-open[data-k-door]')].map((door) => door.dataset.kTip).join(names.dataset.kNames) : names.dataset.kNothing;
        };
        panels.whenChanged(role.form, show);
    });
})();
