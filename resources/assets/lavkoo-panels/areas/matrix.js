// Every kind of a product on one line: what it is called, its price and what is left of it, and one line that writes into all of them.
(() => {
    'use strict';

    const { onStart, start, create, isStill, isRtl } = window.lavkooPanels;
    const EASE = 'cubic-bezier(.2, .8, .2, 1)';

    onStart('[data-k-matrix]', (matrix) => {
        const colours = new Map([...(document.querySelector('[name="colors[]"]')?.options ?? [])].map((option) => [option.textContent.trim().replace(/\s+/g, ''), option.value]));
        const said = new Map([...document.querySelectorAll('[name^="choice_options_"]')].flatMap((field) => field.value.split(',')).map((value) => [value.trim().replace(/\s+/g, ''), value.trim()]));
        matrix.querySelectorAll('[data-k-kind]').forEach((name) => {
            // The code of a kind is written without its spaces; it is said as the form says it.
            const parts = name.dataset.kKind.split('-').map((one) => said.get(one) ?? one);
            const colour = colours.get(parts[0].replace(/\s+/g, ''));
            const row = name.closest('tr');
            if (colour) {
                const dot = create('i');
                dot.style.setProperty('--k-colour', colour);
                parts[0] = [...document.querySelector('[name="colors[]"]').options].find((option) => option.value === colour).textContent.trim();
                name.replaceChildren(dot);
            } else name.replaceChildren();
            const words = create('bdi', '', parts.join(isRtl() ? '، ' : ', '));
            const total = create('small');
            name.append(words, total);
            const sum = () => {
                const [price, stock] = ['price_', 'qty_'].map((field) => row.querySelector(`[name^="${field}"]`).value || '…');
                const money = create('span', 'k-num'), sign = create('i', '', row.querySelector('.k-unit__of').textContent);
                sign.dataset.kSign = '';
                money.append(sign, `\u00a0${price}`);
                const amount = create('span', '', `${matrix.dataset.kStock}\u00a0`);
                amount.append(create('b', 'k-num', stock));
                total.replaceChildren(money, amount);
            };
            row.addEventListener('input', sum);
            sum();
            name.addEventListener('click', () => { const isOpen = row.classList.toggle('is-open'); name.setAttribute('aria-expanded', String(isOpen)); });
        });
        const asked = [...matrix.querySelectorAll('[data-k-all]')];
        const write = matrix.querySelector('[data-k-write-all]');
        const isReady = () => { write.disabled = !asked.some((field) => field.value !== '' && field.checkValidity()); };
        asked.forEach((field) => {
            field.addEventListener('input', isReady);
            field.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); write.click(); } });
        });
        write.addEventListener('click', () => {
            asked.filter((field) => field.value !== '' && field.checkValidity()).forEach((field) => matrix.querySelectorAll(`tbody [name^="${field.dataset.kAll}"]`).forEach((cell, place) => {
                cell.value = field.value;
                cell.dispatchEvent(new Event('input', { bubbles: true }));
                if (!isStill()) cell.animate([{ transform: 'translateY(-7px)', opacity: .2 }, { transform: 'none', opacity: 1 }], { duration: 260, delay: Math.min(place, 12) * 34, easing: EASE, fill: 'backwards' });
            }));
            window.updateProductQuantity?.();
            asked.forEach((field) => { field.value = ''; });
            isReady();
        });
    });
    document.addEventListener('input', (event) => { if (event.target.matches?.('.k-matrix [name^="qty_"]')) window.updateProductQuantity?.(); });

    // The window that counts the stock gets its lines from the server each time it is opened.
    onStart('.k-counting .rest-part-content', (room) => new MutationObserver(() => start(room)).observe(room, { childList: true }));
})();
