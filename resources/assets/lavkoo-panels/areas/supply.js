// The pages of the goods on their way. Without this script a product is asked for by its number, as the fields under it still are.
(() => {
    'use strict';

    const { ask, create, onStart, start } = window.lavkooPanels;

    // A product is found by its name: what is written asks the server, what is chosen puts its number into the field of the page.
    const find = (frame) => {
        const number = frame.querySelector('input');
        const words = create('input', 'form-control k-find__words');
        const list = create('ul', 'k-find__list');
        const one = create('button', 'k-find__one');
        const id = `${number.id || 'k-find-' + Math.random().toString(36).slice(2, 8)}`;
        let goods = [], at = 0, asked = 0, answered = '';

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
            const said = create('span'), name = create('b', '', product.name ?? product.name_ar), more = create('small');
            const facts = [product.market, product.name_en, product.region, product.code, product.prefix, `#${product.id}`, product.selected ? '✓' : ''];
            name.dir = 'auto';
            more.append(...facts.filter(Boolean).map((fact) => create('bdi', '', fact)));
            said.append(name, more);
            if (!product.picture) return [said];
            const photo = create('img');
            photo.src = product.picture;
            photo.alt = '';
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
        const itsNumber = () => {
            const said = words.value.trim();
            number.value = /^\d+$/.test(said) && !('kFindOnly' in frame.dataset) ? said : '';
        };
        const offer = async () => {
            const said = words.value.trim(), mine = ++asked;
            if (said === '') return shut();
            const answer = await ask(`${frame.dataset.kFind}${frame.dataset.kFind.includes('?') ? '&' : '?'}q=${encodeURIComponent(said)}`).catch(() => null);
            if (mine !== asked || (answer === null && !frame.dataset.kFindFailed)) return;
            goods = answer === null ? [] : answer.goods ?? answer;
            answered = said;
            list.replaceChildren(...(goods.length ? goods.map((product) => {
                const row = create('li');
                row.setAttribute('role', 'option');
                row.append(...picture(product));
                row.addEventListener('mousedown', (event) => { event.preventDefault(); take(product); });
                return row;
            }) : [create('p', '', answer === null ? frame.dataset.kFindFailed : frame.dataset.kFindNone)]));
            list.hidden = false;
            words.setAttribute('aria-expanded', 'true');
            if (goods.length) mark(0);
        };
        let waits = 0;
        words.addEventListener('input', () => { itsNumber(); clearTimeout(waits); waits = setTimeout(offer, 220); });
        words.addEventListener('blur', shut);
        words.addEventListener('keydown', (event) => {
            if (list.hidden || !goods.length) return;
            const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (step) mark((at + step + goods.length) % goods.length);
            else if (event.key === 'Enter') { if (words.value.trim() === answered) take(goods[at]); }     // a list of the former question is not chosen from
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
        frame.addEventListener('k:give', (event) => take(event.detail));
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

    // What is ticked is counted, with the orders it will make. A cost is written in the money of its supplier and goes when that changes.
    onStart('[data-k-basket]', (form) => {
        const money = JSON.parse(form.dataset.money), lines = [...form.querySelectorAll('[data-k-need]')], all = form.querySelector('[data-k-take-all]');
        const tick = (line) => line.querySelector('.k-need__tick'), from = (line) => line.querySelector('[data-k-from]');
        const tell = () => {
            const taken = lines.filter((line) => tick(line).checked);
            form.querySelector('[data-k-taken]').textContent = taken.length;
            form.querySelector('[data-k-drafts]').textContent = new Set(taken.map((line) => from(line).value).filter(Boolean)).size;
            lines.forEach((line) => { from(line).required = tick(line).checked; });
            all.checked = taken.length === lines.length;
            all.indeterminate = taken.length > 0 && !all.checked;
        };
        all.addEventListener('change', () => { lines.forEach((line) => { tick(line).checked = all.checked; }); tell(); });
        form.addEventListener('change', (event) => {
            const line = event.target.closest('[data-k-need]');
            if (line && event.target === from(line)) {
                const kept = line.querySelector('[data-k-money]'), theirs = money[from(line).value] ?? '';
                if (kept.value !== theirs) line.querySelector('[data-k-cost]').value = '';
                kept.value = theirs;
                line.querySelector('[data-k-money-said]').textContent = theirs || '—';
            }
            if (line) tell();
        });
        tell();
    });

    // One drawer for the terms of every product: it takes the product of the button that opened it, and follows the supplier.
    onStart('[data-k-terms-drawer]', (drawer) => {
        const form = drawer.querySelector('form'), field = (name) => form.elements[name];
        let known = {};
        const follow = () => {
            const said = known[field('supplier_id').value] ?? {};
            field('smallest_order').value = said.smallest_order ?? '';
            field('carton_of').value = said.carton_of ?? '';
            field('is_usual').checked = Boolean(said.is_usual);
        };
        document.querySelectorAll('[data-k-terms]').forEach((button) => button.addEventListener('click', () => {
            const said = JSON.parse(button.dataset.kTerms);
            if (drawer.hasAttribute('data-k-sent-back') && !button.isTrusted) return;
            known = said.of;
            field('product_id').value = said.product;
            drawer.querySelector('[data-k-terms-name]').textContent = said.name;
            field('supplier_id').value = said.supplier ?? '';
            follow();
        }));
        field('supplier_id').addEventListener('change', follow);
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

    // What looks like it is offered beside the finder: a press puts it there, and the row says which one is taken.
    document.addEventListener('click', (event) => {
        const like = event.target.closest('[data-k-gives]');
        like?.form.querySelector('[data-k-find]').dispatchEvent(new CustomEvent('k:give', { detail: JSON.parse(like.dataset.kGives) }));
        const typed = event.target.closest('[data-k-writes-one] button');
        if (!typed) return;
        const field = document.getElementById(typed.parentElement.dataset.kWritesOne);
        field.value = typed.textContent.trim();
        field.focus();
    });
    document.addEventListener('k:found', (event) => event.target.form?.querySelectorAll('[data-k-gives]').forEach((like) => like.setAttribute('aria-pressed', String(JSON.parse(like.dataset.kGives).id === event.detail?.id))));

    // Two cities make a pair: the pair is sent when both have been chosen.
    onStart('[data-k-needs-both]', (form) => {
        const look = () => {
            const both = [...form.querySelectorAll('[data-k-find] > input:first-child')].every((field) => field.value !== '');
            form.querySelector('[type="submit"]').disabled = !both;
            form.classList.toggle('is-tied', both);
        };
        form.addEventListener('k:found', look);
        form.addEventListener('input', () => queueMicrotask(look));
    });

    // A real answer of the carrier is fetched and shown; where each of our words stands in it is proposed, and written by a press.
    onStart('[data-field-map]', (map) => {
        const button = map.querySelector('[data-field-map-sample]');
        let proposals = {};
        button.addEventListener('click', async () => {
            const answer = document.getElementById(button.dataset.target);
            answer.textContent = button.dataset.loading;
            button.disabled = true;
            const body = await fetch(button.dataset.url, { method: 'POST', headers: { 'X-CSRF-TOKEN': button.dataset.token, Accept: 'application/json' } }).then((response) => response.json()).catch(() => ({}));
            button.disabled = false;
            if (!body.ok) { answer.textContent = body.error || button.dataset.failed; return; }
            proposals = body.proposal || {};
            answer.textContent = JSON.stringify(body.items, null, 2);
            map.querySelectorAll('[data-proposal]').forEach((place) => { place.textContent = proposals[place.dataset.proposal] ?? ''; });
        });
        map.querySelector('[data-apply-proposal]').addEventListener('click', () => Object.entries(proposals).forEach(([field, path]) => {
            const place = map.querySelector(`input[name="paths[${field}]"]`);
            if (place && path) place.value = path;
        }));
    });

    // Where the words of a row are more than a phone holds, the one that is open is the one that is seen.
    onStart('.k-tabs', (row) => {
        const open = row.querySelector('[aria-selected="true"], [aria-current="page"], .is-active');
        if (!open || row.scrollWidth <= row.clientWidth) return;
        const [seen, whole] = [open.getBoundingClientRect(), row.getBoundingClientRect()];
        row.scrollLeft += seen.left + seen.width / 2 - whole.left - whole.width / 2;
    });

    // A form that came back with a mistake opens again, with what was written in it.
    onStart('[data-k-sent-back]', (drawer) => document.querySelector(`[data-bs-target="#${drawer.id}"]`)?.click());
})();
