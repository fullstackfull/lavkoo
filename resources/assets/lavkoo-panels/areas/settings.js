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
    const inkOn = (colour) => {
        const [red, green, blue] = [1, 3, 5].map((place) => parseInt(colour.slice(place, place + 2), 16) / 255).map((part) => (part <= .04045 ? part / 12.92 : ((part + .055) / 1.055) ** 2.4));
        return .2126 * red + .7152 * green + .0722 * blue > .36 ? '#06291b' : '#ffffff';
    };
    onStart('[data-k-face]', (face) => whenChanged(face.closest('[data-k-bench]'), () => [['one', 'primary'], ['two', 'secondary']].forEach(([place, name]) => {
        const colour = valueOf(name, face);
        if (!/^#[0-9a-f]{6}$/i.test(colour)) return;
        face.style.setProperty(`--k-${place}`, colour);
        face.style.setProperty(`--k-ink-${place}`, inkOn(colour));
    })));

    // ---- as many things are drawn as the figure beside them says
    onStart('[data-k-as-many]', (row) => whenChanged(row.closest('[data-k-bench]'), () => row.querySelectorAll('i').forEach((thing, place) => { thing.hidden = place >= Number(valueOf(row.dataset.kAsMany, row)); })));
})();
