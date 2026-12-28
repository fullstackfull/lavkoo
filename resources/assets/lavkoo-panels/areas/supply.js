// The pages of the goods on their way. Without this script a product is asked for by its number, as the fields under it still are.
(() => {
    'use strict';

    const { ask, create, onStart, start } = window.lavkooPanels;

    // A product is found by its name: what is written asks the server, what is chosen puts its number into the field of the page.
    const find = (frame) => {
        const number = frame.querySelector('input[type="number"]');
        const words = create('input', 'form-control k-find__words');
        const list = create('ul', 'k-find__list');
        const one = create('button', 'k-find__one');
        const id = `${number.id || 'k-find-' + Math.random().toString(36).slice(2, 8)}`;
        let goods = [], at = 0, asked = 0;

        words.type = 'text';
        words.autocomplete = 'off';
        words.id = `${id}-words`;
        words.placeholder = frame.dataset.kFindSays;
        Object.entries({ role: 'combobox', 'aria-expanded': 'false', 'aria-controls': `${id}-list`, 'aria-label': frame.dataset.kFindSays }).forEach((mark) => words.setAttribute(...mark));
        list.id = `${id}-list`;
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        one.type = 'button';
        one.hidden = true;
        number.classList.add('k-find__number');
        number.tabIndex = -1;
        frame.append(words, one, list);
        document.querySelector(`label[for="${number.id}"]`)?.setAttribute('for', words.id);

        const picture = (product) => {
            const said = create('span'), name = create('b', '', product.name), more = create('small');
            const photo = create('img');
            photo.src = product.picture;
            photo.alt = '';
            name.dir = 'auto';
            more.append(...[product.market, `#${product.id}`].filter(Boolean).map((fact) => create('bdi', '', fact)));
            said.append(name, more);
            return [photo, said];
        };
        const shut = () => { list.hidden = true; words.setAttribute('aria-expanded', 'false'); };
        const mark = (place) => {
            at = place;
            [...list.children].forEach((row, index) => row.setAttribute('aria-selected', String(index === at)));
            list.children[at]?.scrollIntoView({ block: 'nearest' });
        };
        const show = (product) => {
            one.replaceChildren(...picture(product), cross());
            one.hidden = false;
            words.hidden = true;
        };
        const cross = () => {
            const drawing = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            drawing.setAttribute('viewBox', '0 0 24 24');
            drawing.setAttribute('width', '16');
            drawing.setAttribute('height', '16');
            drawing.innerHTML = '<path d="m6 6 12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>';
            return drawing;
        };
        const take = (product) => {
            number.value = product.id;
            show(product);
            shut();
            number.dispatchEvent(new Event('input', { bubbles: true }));
            number.dispatchEvent(new CustomEvent('k:found', { bubbles: true, detail: product }));
            if ('kFindGoes' in frame.dataset) number.form.requestSubmit();
        };
        const offer = async () => {
            const said = words.value.trim(), mine = ++asked;
            number.value = /^\d+$/.test(said) ? said : '';
            if (said === '') return shut();
            const answer = await ask(`${frame.dataset.kFind}?q=${encodeURIComponent(said)}`).catch(() => null);
            if (mine !== asked || answer === null) return;
            goods = answer.goods;
            list.replaceChildren(...(goods.length ? goods.map((product) => {
                const row = create('li');
                row.setAttribute('role', 'option');
                row.append(...picture(product));
                row.addEventListener('mousedown', (event) => { event.preventDefault(); take(product); });
                return row;
            }) : [create('p', '', frame.dataset.kFindNone)]));
            list.hidden = false;
            words.setAttribute('aria-expanded', 'true');
            if (goods.length) mark(0);
        };
        let waits = 0;
        words.addEventListener('input', () => { clearTimeout(waits); waits = setTimeout(offer, 220); });
        words.addEventListener('blur', shut);
        words.addEventListener('keydown', (event) => {
            if (list.hidden || !goods.length) return;
            const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (step) mark((at + step + goods.length) % goods.length);
            else if (event.key === 'Enter') take(goods[at]);
            else if (event.key === 'Escape') { event.stopPropagation(); return shut(); }
            else return;
            event.preventDefault();
        });
        one.addEventListener('click', () => {
            one.hidden = true;
            words.hidden = false;
            words.value = '';
            number.value = '';
            number.dispatchEvent(new CustomEvent('k:found', { bubbles: true, detail: null }));
            words.focus();
        });
        number.addEventListener('focus', () => (words.hidden ? one : words).focus());
        number.form?.addEventListener('reset', () => { if (!one.hidden) one.click(); });
        if (frame.dataset.kFindKnown) show(JSON.parse(frame.dataset.kFindKnown));
        else words.value = number.value;
    };

    onStart('[data-k-find]', find);

    // The bottle of a count shows what is on hand and what will be, before it is written.
    onStart('[data-k-recount]', (form) => {
        const field = (name) => form.elements[name], part = (mark) => form.querySelector(`[data-k-${mark}]`);
        let stock = form.dataset.stock === '' ? null : Number(form.dataset.stock);

        const pour = () => {
            const by = Math.max(0, Math.trunc(Number(field('quantity').value) || 0));
            const then = stock === null ? null : stock + (field('direction').value === 'decrease' ? -by : by);
            const full = Math.max(1, stock ?? 0, then ?? 0) * 1.12;
            const write = (mark, units) => { part(mark).textContent = units === null ? '—' : units.toLocaleString('en-US'); };
            write('now', stock);
            write('then', then !== null && then < 0 ? null : then);
            part('was').style.transform = `scaleY(${Math.max(0, stock ?? 0) / full})`;
            part('is').style.transform = `scaleY(${Math.max(0, then ?? 0) / full})`;
            part('too-much').hidden = then === null || then >= 0;
        };
        form.addEventListener('input', pour);
        form.addEventListener('change', pour);
        form.addEventListener('k:found', (event) => { stock = event.detail ? event.detail.stock : null; pour(); });
        pour();
    });

    // The paper of an order grows by a line and says how many pieces stand on it.
    onStart('[data-k-order-paper]', (paper) => {
        const lines = paper.querySelector('#lines'), blank = paper.querySelector('[data-k-line]');
        let next = lines.children.length;

        const tell = () => {
            paper.querySelector('[data-k-lines]').textContent = lines.children.length;
            paper.querySelector('[data-k-all-pieces]').textContent = [...lines.querySelectorAll('[data-k-pieces]')].reduce((all, field) => all + (Math.trunc(Number(field.value)) || 0), 0).toLocaleString('en-US');
        };
        paper.querySelector('#add-line').addEventListener('click', () => {
            lines.insertAdjacentHTML('beforeend', blank.innerHTML.replaceAll('__i__', next++));
            start(lines.lastElementChild);
            tell();
            lines.lastElementChild.querySelector('.k-find__words')?.focus();
        });
        lines.addEventListener('click', (event) => {
            const taken = event.target.closest('.remove-line');
            if (!taken || lines.children.length < 2) return;
            taken.closest('li').remove();
            tell();
        });
        lines.addEventListener('input', tell);
        tell();
    });

    // Words a field takes are pressed instead of typed: each press writes its word into the list of the field, or takes it out.
    onStart('[data-k-writes]', (words) => {
        const field = document.getElementById(words.dataset.kWrites);
        const written = () => field.value.split(',').map((word) => word.trim()).filter(Boolean);
        const same = (one, other) => one.toLowerCase() === other.toLowerCase();
        const show = () => words.querySelectorAll('button').forEach((word) => word.setAttribute('aria-pressed', String(written().some((one) => same(one, word.value)))));
        words.addEventListener('click', (event) => {
            const word = event.target.closest('button');
            if (!word) return;
            const now = written();
            field.value = (now.some((one) => same(one, word.value)) ? now.filter((one) => !same(one, word.value)) : [...now, word.value]).join(', ');
            show();
        });
        field.addEventListener('input', show);
        show();
    });

    // A form that came back with a mistake opens again, with what was written in it.
    onStart('[data-k-sent-back]', (drawer) => document.querySelector(`[data-bs-target="#${drawer.id}"]`)?.click());
})();
