// The deals: a clock counts what the database says, a poster changes with the market, products fly over between two shelves.
(() => {
    'use strict';

    const { onStart, valueOf, whenChanged } = window.lavkooPanels;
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
        });
    };

    onStart('[data-k-left]', run);
    onStart('[data-k-span]', spans);
    onStart('[data-k-posters]', posters);
})();
