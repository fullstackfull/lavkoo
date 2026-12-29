// The general settings: the amount and the clock beside the form follow the currency, the side of its sign and the time zone that are chosen.
(() => {
    'use strict';

    const { onStart, isRtl, isStill, valueOf, whenChanged } = window.lavkooPanels;

    onStart('[data-k-shopfront]', (front) => {
        const bench = front.closest('[data-k-bench]');
        const sample = bench.querySelector('[data-k-sample]');
        const clock = bench.querySelector('[data-k-clock]');
        const tell = () => {
            const timeZone = valueOf('timezone', bench);
            try {
                clock.textContent = new Date().toLocaleTimeString(isRtl() ? 'ar-u-nu-latn' : 'en-GB', { hour: 'numeric', minute: '2-digit', hour12: true, ...(timeZone ? { timeZone } : {}) });
            } catch { clock.textContent = ''; }
        };
        const show = () => {
            const currency = bench.querySelector('[name="currency_id"]')?.selectedOptions[0];
            sample.textContent = currency?.dataset[valueOf('currency_symbol_position', bench) === 'left' ? 'kLeft' : 'kRight'] || '';
            tell();
        };
        bench.addEventListener('k-bench:shown', show);
        show();
        setInterval(tell, 15000);
    });

    // ---- the site in its clothes: both colours are put on as they are chosen, or are those of the look the site has, and what is written on them stays readable
    const lightOf = (colour) => {
        const [red, green, blue] = [1, 3, 5].map((place) => parseInt(colour.slice(place, place + 2), 16) / 255).map((part) => (part <= .04045 ? part / 12.92 : ((part + .055) / 1.055) ** 2.4));
        return .2126 * red + .7152 * green + .0722 * blue;
    };
    const inkOn = (colour) => (lightOf(colour) > .36 ? '#06291b' : '#ffffff');
    onStart('[data-k-face]', (face) => whenChanged(face.closest('[data-k-bench]'), () => [['one', 'primary'], ['two', 'secondary']].forEach(([place, name]) => {
        const colour = face.dataset.kFace === 'look' ? face.style.getPropertyValue(`--k-${place}`).trim() : valueOf(name, face);
        if (!/^#[0-9a-f]{6}$/i.test(colour)) return;
        face.style.setProperty(`--k-${place}`, colour);
        face.style.setProperty(`--k-ink-${place}`, inkOn(colour));
    })));

    // ---- whoever chooses a new logo means it to be seen: the switch below the pictures says so, and can be turned back before it is saved
    onStart('[data-k-worn-instead]', (line) => line.closest('form').querySelectorAll('#imageInput, #footer-logo, #phone-logo').forEach((picture) => picture.addEventListener('change', () => {
        const isWorn = line.querySelector('input');
        if (!picture.files.length || isWorn.checked) return;
        isWorn.checked = true;
        isWorn.dispatchEvent(new Event('change', { bubbles: true }));
    })));

    // ---- as many things are drawn as the figure beside them says
    onStart('[data-k-as-many]', (row) => whenChanged(row.closest('[data-k-bench]'), () => row.querySelectorAll('i').forEach((thing, place) => { thing.hidden = place >= Number(valueOf(row.dataset.kAsMany, row)); })));

    // ---- the days after an order arrives, open as long as the figure says; what lies beyond the sheet is counted on its last leaf
    onStart('[data-k-open-days]', (month) => whenChanged(month.closest('[data-k-bench]'), () => {
        const open = Math.max(0, Math.floor(Number(valueOf(month.dataset.kOpenDays, month)) || 0));
        const days = [...month.querySelectorAll('i')], rest = days.pop();
        days.forEach((day, place) => { day.classList.toggle('is-open', place < open); day.classList.toggle('is-last', place + 1 === open); });
        rest.textContent = open > days.length ? `+${open - days.length}` : '';
        rest.classList.toggle('is-open', open > days.length);
    }));

    // ---- the hours of a left basket in days as well, and a word when the end comes before the beginning
    onStart('[data-k-hours]', (road) => {
        const [from, until] = road.dataset.kHours.split(' ');
        const page = road.closest('[data-k-bench]');
        whenChanged(page, () => {
            page.querySelectorAll('[data-k-in-days]').forEach((line) => {
                const hours = Number(valueOf(line.dataset.kInDays, line));
                line.hidden = !(hours >= 48);
                line.textContent = `${line.dataset.word}: ${Math.round(hours / 2.4) / 10}`;
            });
            page.querySelector('.k-basketroad__wrong').hidden = !(Number(valueOf(until, road)) <= Number(valueOf(from, road)));
        });
    });

    // ---- the strip above the site, in the colours that are chosen, and whether the two can be read together
    onStart('[data-k-herald]', (page) => whenChanged(page, () => {
        const [ground, ink] = ['announcement_color', 'text_color'].map((name) => valueOf(name, page));
        page.style.setProperty('--k-one', ground);
        page.style.setProperty('--k-two', ink);
        const [low, high] = [ground, ink].map(lightOf).sort((one, other) => one - other);
        const reads = (high + .05) / (low + .05) >= 4.5;
        page.querySelector('[data-k-read="well"]').hidden = !reads;
        page.querySelector('[data-k-read="hard"]').hidden = reads;
    }));

    // ---- what waits for a switch can be filled in as soon as it is turned on, without saving in between
    onStart('[data-k-wakes]', (part) => whenChanged(part.closest('[data-k-bench]'), () => {
        if (valueOf(part.dataset.kWakes, part)) part.querySelectorAll(':disabled').forEach((field) => { field.disabled = false; });
    }));

    // ---- who stands first: the shelf goes into the row that is open, and its five things take the places the rule gives them
    onStart('[data-k-firsts]', (page) => {
        const shelf = page.querySelector('[data-k-example]');
        const list = shelf.querySelector('ol');
        const things = [...list.children];
        const factsOf = new Map(things.map((thing) => [thing, JSON.parse(thing.dataset.facts)]));
        const FACT = { first_created: 'latest_created', order: 'most_order', a_to_z: 'place', z_to_a: 'place', default: 'priority' };
        const RISES = ['latest_created', 'a_to_z', 'priority', 'default', 'keyword'];
        const arrange = () => {
            const row = page.querySelector('.k-firsts[open]');
            if (!row) return;
            row.querySelector('[data-k-shelf-place]').append(shelf);
            shelf.hidden = false;
            const said = (name) => valueOf(`${row.dataset.kRow}[${name}]`, row);
            const isOwn = said('custom_sorting_status') === '1';
            const rule = (isOwn && said('sort_by')) || row.dataset.kBy;
            const fact = FACT[rule] ?? rule;
            const least = isOwn ? parseFloat(said('minimum_rating_point')) || 0 : 0;
            const waits = (thing) => (isOwn && factsOf.get(thing).waits ? said(factsOf.get(thing).waits) : '');
            const stood = new Map(things.map((thing) => [thing, thing.getBoundingClientRect().left]));
            const first = things.toSorted((one, other) => (Number(waits(one) === 'desc') - Number(waits(other) === 'desc')) || (RISES.includes(rule) ? 1 : -1) * (factsOf.get(one)[fact] - factsOf.get(other)[fact]));
            const isTold = [...shelf.querySelectorAll('[data-meaning]')].filter((word) => { word.hidden = word.dataset.meaning !== fact; return !word.hidden; }).length > 0;
            shelf.querySelector('p').hidden = !isTold;
            first.forEach((thing) => {
                const facts = factsOf.get(thing);
                thing.hidden = waits(thing) === 'hide' || facts.rating < least;
                thing.querySelector('b').textContent = fact === 'place' ? facts.letter : facts[fact];
                const sign = thing.querySelector('[data-waits]');
                if (sign) sign.hidden = !row.querySelector(`[name="${row.dataset.kRow}[${facts.waits}]"]`);
            });
            if (first.every((thing, place) => list.children[place] === thing)) return;
            list.append(...first);
            if (isStill()) return;
            first.filter((thing) => !thing.hidden).forEach((thing) => {
                const way = stood.get(thing) - thing.getBoundingClientRect().left;
                if (way) thing.animate([{ transform: `translateX(${way}px)` }, { transform: 'none' }], { duration: 460, easing: 'cubic-bezier(.2, .9, .3, 1.1)' });
            });
        };
        whenChanged(page, arrange);
        page.querySelectorAll('.k-firsts').forEach((row) => {
            row.addEventListener('toggle', arrange);
            row.addEventListener('invalid', () => { row.open = true; }, true);
        });
    });

    // ---- closing the shop: the two moments as their reader writes them, also when the length that is chosen fills them in
    onStart('[data-k-closing]', (page) => {
        const moments = [...page.querySelectorAll('[data-k-moment]')].map((said) => ({ said, field: document.getElementById(said.dataset.kMoment), nothing: said.textContent }));
        const tell = () => moments.forEach(({ said, field, nothing }) => {
            const at = new Date(field.value);
            said.textContent = Number.isNaN(at.getTime()) ? nothing : at.toLocaleString(isRtl() ? 'ar-u-nu-latn-ca-gregory' : 'en-GB', { day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit' });
        });
        moments.forEach(({ field }) => field.addEventListener('click', () => { if (!field.readOnly) field.showPicker?.(); }));
        whenChanged(page, tell);
        page.closest('.modal').addEventListener('show.bs.modal', () => { page.dispatchEvent(new Event('change')); });
    });

    // ---- a switch that asks first is put back by the window when the answer is no, and turned when the answer is kept, and nobody hears of either: whoever follows it looks again
    const lookAgain = () => setTimeout(() => document.querySelectorAll('[data-k-bench]').forEach((bench) => bench.dispatchEvent(new Event('change'))), 60);
    document.addEventListener('hidden.bs.modal', lookAgain);
    window.jQuery?.(document).on('ajaxComplete', lookAgain);
})();
