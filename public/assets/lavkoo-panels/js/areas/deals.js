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
            const gone = from ? Math.floor((Date.now() - new Date(`${from.slice(0, 10)}T00:00`)) / 86400000) : 0;
            bench.querySelectorAll('[data-k-days-hung]').forEach((hung) => { hung.style.setProperty('--k-long', Math.max(1, long)); hung.style.setProperty('--k-past', Math.min(Math.max(0, long), Math.max(0, gone))); hung.classList.toggle('is-close', long > 62); hung.hidden = long < 1; });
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
        const [offered, chosen, tray, said, search] = ['.k-offered', '#selected-products', '[data-k-tray]', '[data-k-chosen]', '.k-search input'].map((part) => page.querySelector(part));
        const atFirst = offered.innerHTML;
        const markets = (page.dataset.kMarketsOfTheDeal || '').split(' ').filter(Boolean);
        const mark = () => {
            if (markets.length) offered.querySelectorAll('.select-product-item:not(.is-elsewhere) [data-market]').forEach((of) => {
                if (markets.includes(of.dataset.market)) return;
                of.closest('.select-product-item').classList.add('is-elsewhere');
                of.after(Object.assign(document.createElement('em'), { textContent: page.dataset.kElsewhere }));
            });
            const ids = new Set([...chosen.querySelectorAll('input:is([name="product_id[]"], [name="productIds[]"])')].map((field) => field.value));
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
        page.querySelector('#add-products-btn')?.addEventListener('click', () => {
            const bare = [...chosen.querySelectorAll('.k-off-field input')].filter((field) => { field.classList.toggle('is-invalid', !field.value); return !field.value; });
            bare[0]?.focus();
        });
        chosen.addEventListener('input', ({ target }) => target.classList.toggle('is-invalid', !target.value));
        search.addEventListener('input', () => { if (!search.value) setTimeout(() => { offered.innerHTML = atFirst; }); });
        // the list of the chosen is written anew with every product that joins it, so what was typed beside the others is put back
        const typed = new Map();
        chosen.addEventListener('input', ({ target }) => typed.set(target.name, target.value));
        const putBack = () => chosen.querySelectorAll('.k-off-field [name]').forEach((field) => { if (typed.has(field.name)) field.value = typed.get(field.name); });
        [offered, chosen].forEach((part) => new MutationObserver(() => { putBack(); mark(); }).observe(part, { childList: true }));
        mark();
    };

    // ---- the tag of the last pieces: it turns the page from the products to the rules and back, and says what the rules say while they are written
    const lastPieces = (page) => {
        const turnTo = (side) => { page.dataset.kLast = side; };
        page.querySelectorAll('[data-k-turn]').forEach((turn) => turn.addEventListener('click', () => {
            turnTo(turn.dataset.kTurn);
            (window.matchMedia('(max-width: 991px)').matches ? page.querySelector(`.k-last__${turn.dataset.kTurn}`) : page).scrollIntoView({ behavior: isStill() ? 'auto' : 'smooth', block: 'start' });
        }));
        const [tag, rules] = ['.k-tag', '[data-k-rules]'].map((part) => page.querySelector(part));
        const [dial, asTheySay] = [tag.querySelector('[data-k-dial]'), new Intl.DateTimeFormat(`${document.documentElement.lang || 'en'}-u-nu-latn`, { day: 'numeric', month: 'long', year: 'numeric' })];
        const show = (part, isShown) => tag.querySelectorAll(part).forEach((one) => { one.hidden = !isShown; });
        const partOfTheDay = (hour) => { const [, h, m, , half] = hour.match(/(\d+):(\d+):(\d+) (AM|PM)/) || []; return h ? ((Number(h) % 12) + (half === 'PM' ? 12 : 0)) * 60 + Number(m) : null; };
        const clock = (minutes) => `${two(minutes / 60)}:${two(minutes % 60)}`;
        const at = { duration: rules.elements.clearance_sale_duration, hours: rules.elements.offer_active_range };
        const [saidDays, saidHours] = [at.duration, at.hours].map((field) => field.parentElement.appendChild(Object.assign(document.createElement('span'), { className: 'k-with-mark__said', ariaHidden: 'true' })));
        const daysOf = (written) => written.split(' - ').map((day) => new Date(day.split(' ')[0]));
        let days = at.duration.value;
        whenChanged(rules, () => {
            const span = daysOf(at.duration.value);
            saidDays.textContent = span.length === 2 && span.every(Number) ? span.map((day) => asTheySay.format(day)).join(' – ') : '';
            const kind = rules.elements.discount_type.value;
            tag.querySelector('[data-k-off]').textContent = rules.elements.discount_amount.value.trim() || '0';
            tag.querySelectorAll('[data-k-off-for]').forEach((said) => { said.hidden = said.dataset.kOffFor !== kind; });
            if (at.duration.value !== days) {
                days = at.duration.value;
                const [from, until] = daysOf(days);
                [['[data-k-day-from]', from], ['[data-k-day-until]', until]].forEach(([place, day]) => { tag.querySelector(place).textContent = Number.isNaN(Number(day)) ? '–' : asTheySay.format(day); });
            }
            const some = rules.elements.offer_active_time.value === 'specific_time';
            const [from, until] = at.hours.value.split(' - ').map(partOfTheDay);
            const isKnown = some && from !== null && until !== undefined && until !== null;
            dial.classList.toggle('is-whole', !some);
            dial.style.setProperty('--k-from', some ? (from ?? 0) / 14.4 : 0);
            dial.style.setProperty('--k-long', some ? Math.max(0, isKnown ? until - from : 0) / 14.4 : 100);
            show('[data-k-hours-whole]', !some);
            show('[data-k-hours-some]', some);
            if (isKnown) tag.querySelector('[data-k-hours-some]').textContent = `${clock(from)} – ${clock(until)}`;
            saidHours.textContent = isKnown ? `\u2066${clock(from)} – ${clock(until)}\u2069` : '';
            show('[data-k-hours-wrong]', isKnown && until <= from);
            show('[data-k-at-home]', rules.elements.show_in_homepage.checked);
        });
    };

    // ---- the window of one shop: its two days and its two hours are written into the one field each that the server reads, and the sign above follows
    const shopfront = (page) => {
        const [front, rules] = ['.k-front', '[data-k-rules]'].map((part) => page.querySelector(part));
        const [first, last, opens, closes] = ['clearance_first_day', 'clearance_last_day', 'clearance_opens', 'clearance_closes'].map((id) => page.querySelector(`#${id}`));
        const [ribbon, today, wrong] = [front.querySelector('[data-k-ribbon]'), front.querySelector('[data-k-ribbon-today]'), rules.querySelector('[data-k-hours-wrong]')];
        const inWords = new Intl.DateTimeFormat(`${document.documentElement.lang || 'en'}-u-nu-latn`, { day: 'numeric', month: 'long', year: 'numeric' });
        const american = (day) => { const [year, month, date] = day.split('-'); return `${month}/${date}/${year}`; };
        const twelve = (clock, seconds) => { const [hour, minute] = clock.split(':').map(Number); return `${two(hour % 12 || 12)}:${two(minute)}:${seconds} ${hour < 12 ? 'AM' : 'PM'}`; };
        const show = (part, isShown) => front.querySelectorAll(part).forEach((one) => { one.hidden = !isShown; });
        const write = (name, value) => { const field = rules.elements[name]; if (field.value !== value) { field.value = value; field.dispatchEvent(new Event('input', { bubbles: true })); } };
        const days = () => {
            const [from, until] = [first.value, last.value];
            last.min = from;
            write('clearance_sale_duration', from && until ? `${american(from)} 12:00:00 AM - ${american(until)} 11:59:59 PM` : '');
            [['[data-k-day-from]', from], ['[data-k-day-until]', until]].forEach(([place, day]) => { front.querySelector(place).textContent = day ? inWords.format(new Date(`${day}T00:00`)) : '–'; });
            const [start, end] = [from, until].map((day) => Date.parse(`${day}T00:00`));
            const long = Math.round((end - start) / 86400000) + 1;
            const passed = Math.floor((Date.now() - start) / 86400000);
            const isAmong = long > 0 && passed > 0 && passed < long;
            ribbon.style.setProperty('--k-gone', long > 0 ? Math.min(100, Math.max(0, passed / long * 100)) : 0);
            today.hidden = !isAmong;
            ribbon.classList.toggle('is-bare', !(long > 0));
            show('[data-k-ribbon-left]', false);
        };
        const theHour = new Intl.DateTimeFormat(`${document.documentElement.lang || 'en'}-u-nu-latn`, { hour: 'numeric', minute: '2-digit', hour12: true });
        const hours = () => {
            const isSome = rules.elements.offer_active_time.value === 'specific_time';
            const isKnown = isSome && Boolean(opens.value && closes.value);
            write('offer_active_range', opens.value && closes.value ? `${twelve(opens.value, '00')} - ${twelve(closes.value, '59')}` : '');
            [opens, closes].forEach((field) => { field.required = isSome; });
            show('[data-k-hours-whole]', !isKnown);
            show('[data-k-hours-some]', isKnown);
            if (isKnown) front.querySelector('[data-k-hours-some]').textContent = [opens, closes].map((field) => theHour.format(new Date(`2000-01-01T${field.value}`))).join(' – ');
            wrong.hidden = !isKnown || closes.value > opens.value;
        };
        const discount = () => {
            front.querySelector('[data-k-off]').textContent = rules.elements.discount_amount.value.trim() || '0';
            front.querySelectorAll('[data-k-off-for]').forEach((said) => { said.hidden = said.dataset.kOffFor !== rules.elements.discount_type.value; });
        };
        [first, last].forEach((field) => field.addEventListener('change', days));
        [opens, closes, ...rules.querySelectorAll('[name="offer_active_time"]')].forEach((field) => field.addEventListener('change', hours));
        [rules.elements.discount_amount, ...rules.querySelectorAll('[name="discount_type"]')].forEach((field) => field.addEventListener('input', discount));
        [opens, closes].forEach((field) => { field.required = rules.elements.offer_active_time.value === 'specific_time'; });
        wrong.hidden = !(opens.value && closes.value) || closes.value > opens.value;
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

    // ---- which piece comes first: the real last pieces take the places the shop gives them, and the shops queue before the counter
    const lineUp = (form) => {
        const shelf = form.querySelector('[data-k-ahead-shelf]');
        if (!shelf) return;
        const pieces = [...shelf.children].map((piece) => ({ piece, is: JSON.parse(piece.dataset.kPiece) }));
        const chosen = (name) => form.querySelector(`[name="${name}"]:checked`);
        const asTheyRead = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
        const between = (a, b) => (typeof a === 'string' ? asTheyRead.compare(a, b) : a - b);
        const [none, more] = ['none', 'more'].map((said) => form.querySelector(`[data-k-ahead-${said}]`));
        const follow = () => {
            const isOwn = form.elements.custom_sorting_status.checked;
            const order = isOwn ? chosen('sort_by') : form.querySelector('[data-k-by="-id"]');
            const [soldOut, closed] = ['out_of_stock_product', 'temporary_close_sorting'].map((name) => (isOwn ? chosen(name).value : 'default'));
            const [way, by] = [order.dataset.kBy.startsWith('-') ? -1 : 1, order.dataset.kBy.replace('-', '')];
            const line = isOwn ? [...form.querySelectorAll('[data-k-queue-line] input')].map((shop) => Number(shop.value)) : [];
            const place = ({ shop }) => (line.includes(shop) ? line.indexOf(shop) : line.length);
            const last = (rule, isSo) => Number(rule === 'desc' && isSo);
            const isAway = (is) => (soldOut === 'hide' && is.soldOut) || (closed === 'hide' && is.closed) || (by === 'ends' && is.isOver);
            const inOrder = pieces.filter(({ is }) => !isAway(is))
                .sort(({ is: a }, { is: b }) => last(closed, a.closed) - last(closed, b.closed) || last(soldOut, a.soldOut) - last(soldOut, b.soldOut) || place(a) - place(b) || way * between(a[by], b[by]) || a.id - b.id);
            window.lavkooPanels.rearrange(shelf, () => {
                pieces.forEach(({ piece, is }) => {
                    piece.classList.toggle('is-away', isAway(is));
                    piece.querySelector('[data-k-piece-says]').textContent = order.dataset.kSays ? is[order.dataset.kSays] : [...is.name.trim()][0]?.toUpperCase() ?? '';
                });
                shelf.append(...inOrder.map(({ piece }) => piece), ...pieces.filter(({ is }) => isAway(is)).map(({ piece }) => piece));
            });
            none.hidden = inOrder.length > 0;
            form.querySelector('[data-k-ahead-figure]').textContent = order.dataset.kFigure;
            const behind = inOrder.filter(({ piece }) => !piece.offsetParent).length;
            more.hidden = behind === 0;
            more.querySelector('b').textContent = behind;
        };
        form.addEventListener('change', () => setTimeout(follow));
        window.matchMedia('(max-width: 767px)').addEventListener('change', follow);
        follow();
    };
    const queue = (part) => {
        const [line, beside, search] = ['line', 'beside', 'search'].map((one) => part.querySelector(`[data-k-queue-${one}]`));
        const sift = () => {
            const wanted = search.value.trim().toLowerCase();
            [...beside.children].forEach((shop) => { shop.hidden = !shop.dataset.kShop.toLowerCase().includes(wanted); });
        };
        const go = (shop, change, next) => {
            window.lavkooPanels.rearrange(line, change);
            shop.querySelector('input').disabled = shop.parentElement !== line;
            line.dispatchEvent(new Event('change', { bubbles: true }));
            sift();
            (next?.offsetParent ? next : search).focus({ preventScroll: true });
        };
        part.addEventListener('click', ({ target }) => {
            const button = target.closest('button'), shop = button?.closest('[data-k-shop]');
            if (!shop) return;
            if (button.matches('[data-k-queue-in]')) go(shop, () => line.append(shop), null);
            else if (button.matches('[data-k-queue-out]')) go(shop, () => beside.append(shop), null);
            else if (button.dataset.kQueueMove === '-1') go(shop, () => shop.previousElementSibling?.before(shop), button);
            else go(shop, () => shop.nextElementSibling?.after(shop), button);
        });
        search.addEventListener('input', sift);
        search.addEventListener('keydown', (press) => { if (press.key === 'Enter') press.preventDefault(); });
    };

    onStart('[data-k-ahead]', lineUp);
    onStart('[data-k-queue]', queue);
    onStart('[data-k-left]', run);
    onStart('[data-k-one-of]', oneOf);
    onStart('[data-k-counter]', counter);
    onStart('[data-k-last]', lastPieces);
    onStart('[data-k-shopfront]', shopfront);
    onStart('[data-k-span]', spans);
    onStart('[data-k-posters]', posters);
})();
