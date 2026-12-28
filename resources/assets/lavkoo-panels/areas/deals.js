// The deals: a clock counts what the database says, a poster changes with the market, products fly over between two shelves.
(() => {
    'use strict';

    const { isStill, onStart, valueOf, whenChanged } = window.lavkooPanels;
    const two = (figure) => String(Math.floor(figure)).padStart(2, '0');

    // ---- a clock runs from the seconds the server counted, not from the clock of the reader's computer
    const run = (ring) => {
        const [days, clock] = [ring.querySelector('[data-k-days]'), ring.querySelector('[data-k-clock]')];
        const [left, whole] = [Number(ring.dataset.kLeft), Math.max(1, Number(ring.dataset.kWhole))];
        const began = performance.now();
        const write = () => {
            const now = Math.max(0, left - (performance.now() - began) / 1000);
            days.textContent = Math.floor(now / 86400);
            clock.textContent = `${two((now % 86400) / 3600)}:${two((now % 3600) / 60)}:${two(now % 60)}`;
            ring.style.setProperty('--k-gone', String((1 - now / whole) * 100));
            if (now > 0 && ring.isConnected) setTimeout(write, 1000 - ((performance.now() - began) % 1000));
        };
        write();
    };

    const posters = (stage) => {
        const places = [...stage.querySelectorAll('[data-k-poster-of]')];
        places.forEach((place) => place.addEventListener('click', () => {
            places.forEach((other) => other.setAttribute('aria-pressed', String(other === place)));
            stage.querySelectorAll('[data-k-poster]').forEach((poster) => { poster.hidden = poster.dataset.kPoster !== place.dataset.kPosterOf; });
        }));
    };

    // ---- the length between the two days that are chosen, both of them counted
    const spans = (part) => {
        const bench = part.closest('[data-k-bench]') || part.closest('form');
        whenChanged(bench, () => {
            const [from, to] = ['start_date', 'end_date'].map((name) => valueOf(name, part));
            const long = from && to ? Math.round((Date.parse(to) - Date.parse(from)) / 86400000) + 1 : 0;
            bench.querySelectorAll('[data-k-days-long]').forEach((said) => { said.textContent = long > 0 ? long : '–'; });
            bench.querySelectorAll('[data-k-days-hung]').forEach((hung) => { hung.style.setProperty('--k-long', Math.max(1, long)); hung.classList.toggle('is-close', long > 62); hung.hidden = long < 1; });
        });
    };

    // ---- two shelves: what is touched on the one flies to the tray and is ticked where it stood, and an emptied search shows what was there at first
    const idOf = (row) => row.querySelector('.product-id')?.textContent.trim();
    const fly = (picture, tray) => {
        if (!picture || isStill()) return;
        const [from, to] = [picture.getBoundingClientRect(), tray.getBoundingClientRect()];
        const flying = picture.cloneNode();
        flying.className = 'k-flying';
        Object.assign(flying.style, { left: `${from.left}px`, top: `${from.top}px`, width: `${from.width}px`, height: `${from.height}px` });
        document.body.append(flying);
        const way = `translate(${to.left + to.width / 2 - from.left - from.width / 2}px, ${to.top + 26 - from.top}px)`;
        flying.animate([{ transform: 'none' }, { transform: `${way} scale(.7)`, opacity: .9, offset: .85 }, { transform: `${way} scale(.6)`, opacity: 0 }], { duration: 520, easing: 'cubic-bezier(.5,0,.2,1)' }).finished.finally(() => flying.remove());
    };
    const counter = (page) => {
        const [offered, chosen, tray, said, search] = ['.k-offered', '#selected-products', '[data-k-tray]', '[data-k-chosen]', '.search-all-type-product'].map((part) => page.querySelector(part));
        const atFirst = offered.innerHTML;
        const mark = () => {
            const ids = new Set([...chosen.querySelectorAll('input[name="product_id[]"]')].map((field) => field.value));
            offered.querySelectorAll('.select-product-item').forEach((row) => {
                row.classList.toggle('is-chosen', ids.has(idOf(row)));
                if (idOf(row)) Object.assign(row, { tabIndex: 0 }).setAttribute('role', 'button');
            });
            tray.classList.toggle('is-empty', ids.size === 0);
            said.textContent = ids.size || '';
        };
        offered.addEventListener('click', (touch) => {
            const row = touch.target.closest('.select-product-item');
            if (row && idOf(row) && !row.classList.contains('is-chosen')) fly(row.querySelector('img'), tray);
        });
        offered.addEventListener('keydown', (press) => {
            if (!['Enter', ' '].includes(press.key) || !press.target.matches('.select-product-item')) return;
            press.preventDefault();
            press.target.click();
        });
        search.addEventListener('input', () => { if (!search.value) setTimeout(() => { offered.innerHTML = atFirst; }); });
        [offered, chosen].forEach((part) => new MutationObserver(mark).observe(part, { childList: true }));
        mark();
    };

    // ---- one of many: the touched product is the one that is sent, and it steps into the niche beside the form
    const oneOf = (part) => {
        const [field, offered] = ['.product_id', '.k-offered'].map((one) => part.querySelector(one));
        const [first, atFirst, niche] = [field.value, offered.innerHTML, part.closest('[data-k-bench]')?.querySelector('[data-k-niche]')];
        const [picture, name] = ['[data-k-niche-picture]', '[data-k-niche-name]'].map((one) => niche.querySelector(one));
        const [firstPicture, firstName, wasBare] = [picture.getAttribute('src'), name.textContent, picture.hidden];
        const mark = () => offered.querySelectorAll('.select-product-item').forEach((row) => {
            const isIt = Boolean(field.value) && idOf(row) === field.value;
            row.classList.toggle('is-chosen', isIt);
            if (idOf(row)) Object.assign(row, { tabIndex: 0, ariaPressed: String(isIt) }).setAttribute('role', 'button');
        });
        const choose = (row) => {
            field.value = idOf(row);
            Object.assign(picture, { src: row.querySelector('img').src, hidden: false });
            name.textContent = row.querySelector('.product-name').textContent;
            if (!isStill()) picture.animate([{ transform: 'translateY(16px) scale(.94)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 420, easing: 'cubic-bezier(.2,.9,.3,1)' });
            field.dispatchEvent(new Event('input', { bubbles: true }));
            mark();
        };
        offered.addEventListener('click', (touch) => { const row = touch.target.closest('.select-product-item'); if (row && idOf(row)) choose(row); });
        offered.addEventListener('keydown', (press) => {
            if (!['Enter', ' '].includes(press.key) || !press.target.matches('.select-product-item')) return;
            press.preventDefault();
            press.target.click();
        });
        part.querySelector('.search-all-type-product').addEventListener('input', ({ target }) => { if (!target.value) setTimeout(() => { offered.innerHTML = atFirst; }); });
        field.form.addEventListener('reset', () => setTimeout(() => {
            field.value = first;
            Object.assign(picture, { src: firstPicture, hidden: wasBare });
            name.textContent = firstName;
            mark();
        }));
        new MutationObserver(mark).observe(offered, { childList: true });
        mark();
    };

    onStart('[data-k-left]', run);
    onStart('[data-k-one-of]', oneOf);
    onStart('[data-k-counter]', counter);
    onStart('[data-k-span]', spans);
    onStart('[data-k-posters]', posters);
})();
