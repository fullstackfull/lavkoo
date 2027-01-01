// The expenses: the paper is seen as soon as it is taken, and a form says beside it what will be written down. The shop works everything out again.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;
    // Figures are counted in millionths as whole numbers, so that a tenth stays a tenth.
    const PARTS = 1000000n;
    const read = (text) => {
        const found = /^(\d+)(?:\.(\d{1,6}))?$/.exec((text || '').trim());
        return found ? BigInt(found[1]) * PARTS + BigInt((found[2] || '').padEnd(6, '0')) : null;
    };
    const write = (units, currency, decimals, isCodeFirst) => {
        const whole = (units / PARTS).toLocaleString('en-US'), part = (units % PARTS).toString().padStart(6, '0').replace(/0+$/, '').padEnd(decimals[currency] ?? 2, '0');
        const figure = part === '' ? whole : `${whole}.${part}`;
        return isCodeFirst ? `${currency}\u00a0${figure}` : `${figure}\u00a0${currency}`;
    };

    onStart('[data-k-exp-shot]', (shot) => {
        const input = shot.querySelector('input'), picture = shot.querySelector('img'), name = shot.querySelector('.k-exp-shot__name');
        let address = null;
        input.addEventListener('change', () => {
            if (address) { URL.revokeObjectURL(address); address = null; }
            const [file] = input.files, isPicture = Boolean(file) && file.type.startsWith('image/');
            shot.classList.toggle('is-taken', Boolean(file));
            picture.hidden = !isPicture;
            name.hidden = !file || isPicture;
            if (isPicture) { address = URL.createObjectURL(file); picture.src = address; }
            if (file) { name.querySelector('bdi').textContent = file.name; }
        });
    });

    onStart('[data-k-exp-quick]', (form) => {
        const currencies = JSON.parse(form.dataset.currencies), sign = form.querySelector('[data-k-exp-currency]');
        form.addEventListener('change', (event) => { if (event.target.name === 'country') { sign.textContent = currencies[event.target.value] || ''; } });
    });

    // A paper is sent as soon as it is chosen.
    onStart('[data-k-exp-sends]', (form) => {
        form.querySelector('input[type="file"]').addEventListener('change', () => form.requestSubmit());
    });

    onStart('[data-k-exp-form]', (form) => {
        const field = (name) => form.elements[name], part = (name) => form.querySelector(`[data-k-exp-${name}]`);
        const decimals = JSON.parse(form.dataset.decimals), said = (units, currency) => write(units, currency, decimals, 'codeFirst' in form.dataset);
        const currencies = JSON.parse(form.dataset.currencies), shares = form.querySelector('[data-k-exp-rows="shares"]'), parts = part('parts');

        const count = () => {
            const of = (name) => read(field(name).value) || 0n, currency = field('currency').value.trim().toUpperCase();
            const cost = of('net') - of('discount') + of('tax_not_recoverable'), total = cost + of('tax_recoverable');
            const isKnown = read(field('net').value) !== null && total > 0n;
            part('total').textContent = isKnown ? said(total, currency) : '—';
            part('cost').textContent = isKnown && cost >= 0n ? said(cost, currency) : '—';
            let given = 0n;
            const rows = [...shares.children].map((row) => {
                const percent = read(row.querySelector('[data-k-exp-percent]').value), amount = read(row.querySelector('[data-k-exp-amount]').value);
                const shop = row.querySelector('[data-k-exp-shop]'), target = row.querySelector('[data-k-exp-target]');
                const share = amount !== null ? amount : (percent !== null ? (total * percent) / (100n * PARTS) : null);
                if (share === null) { return null; }
                given += share;
                return [target.hidden ? (shop.value ? shop.selectedOptions[0].textContent : '') : target.value, share, ''];
            }).filter(Boolean);
            const isOver = isKnown && given > total;
            if (rows.length && isKnown && given < total) { rows.push([parts.dataset.rest, total - given, 'is-nobodys']); }
            parts.replaceChildren(...(isKnown ? rows : []).map(([name, share, look]) => {
                const row = document.createElement('li'), who = document.createElement('span'), sum = document.createElement('b');
                who.textContent = name || '—';
                sum.textContent = said(share, currency);
                sum.className = 'k-num';
                row.className = look;
                row.append(who, sum);
                return row;
            }));
            part('over').hidden = !isOver;
        };

        const bears = () => {
            const chosen = form.querySelector('[data-k-exp-bears] input:checked'), isShop = chosen && chosen.value === 'shop';
            shares.querySelectorAll('[data-k-exp-kind]').forEach((kind) => { kind.value = chosen ? chosen.value : ''; });
            shares.querySelectorAll('[data-k-exp-shop]').forEach((shop) => { shop.hidden = !isShop; shop.disabled = !isShop; });
            shares.querySelectorAll('[data-k-exp-target]').forEach((target) => { target.hidden = isShop; target.disabled = isShop; });
            count();
        };
        const suits = () => {
            part('employee').hidden = form.querySelector('[name="paid_by"]:checked')?.value !== 'employee';
            part('payee').hidden = field('supplier_id').value !== '';
            part('rate').hidden = field('currency').value.trim().toUpperCase() === currencies[field('country').value];
        };

        form.querySelectorAll('[data-k-exp-add]').forEach((button) => button.addEventListener('click', () => {
            const rows = form.querySelector(`[data-k-exp-rows="${button.dataset.kExpAdd}"]`), row = rows.lastElementChild.cloneNode(true), next = rows.children.length;
            row.querySelectorAll('input, select').forEach((input) => {
                input.name = input.name.replace(/\[\d+\]/, `[${next}]`);
                if (!input.matches('[data-k-exp-kind]')) { input.value = ''; }
            });
            rows.append(row);
            row.querySelector('input:not([type="hidden"]):not([hidden]), select:not([hidden])')?.focus();
        }));

        let before = currencies[field('country').value];
        field('country').addEventListener('change', () => {
            const now = currencies[field('country').value];
            if (field('currency').value.trim() === '' || field('currency').value.trim().toUpperCase() === before) { field('currency').value = now; }
            before = now;
        });
        form.addEventListener('input', () => { suits(); count(); });
        form.addEventListener('change', () => { suits(); bears(); });
        suits();
        bears();
    });
})();
