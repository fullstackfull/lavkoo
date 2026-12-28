// The general settings: the amount and the clock beside the form follow the currency, the side of its sign and the time zone that are chosen.
(() => {
    'use strict';

    const { onStart, isRtl, valueOf, whenChanged } = window.lavkooPanels;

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

    // ---- the site in its clothes: both colours are put on as they are chosen, and what is written on them stays readable
    const lightOf = (colour) => {
        const [red, green, blue] = [1, 3, 5].map((place) => parseInt(colour.slice(place, place + 2), 16) / 255).map((part) => (part <= .04045 ? part / 12.92 : ((part + .055) / 1.055) ** 2.4));
        return .2126 * red + .7152 * green + .0722 * blue;
    };
    const inkOn = (colour) => (lightOf(colour) > .36 ? '#06291b' : '#ffffff');
    onStart('[data-k-face]', (face) => whenChanged(face.closest('[data-k-bench]'), () => [['one', 'primary'], ['two', 'secondary']].forEach(([place, name]) => {
        const colour = valueOf(name, face);
        if (!/^#[0-9a-f]{6}$/i.test(colour)) return;
        face.style.setProperty(`--k-${place}`, colour);
        face.style.setProperty(`--k-ink-${place}`, inkOn(colour));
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
})();
