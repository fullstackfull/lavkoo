// The shelf: a product turned in its niche, its other photographs standing in front of it, and what is left of it counted in place.
(() => {
    const { onStart } = window.lavkooPanels;

    onStart('[data-k-niche]', (file) => {
        const photographs = [...file.querySelectorAll('[data-k-photograph]')];
        const buttons = [...file.querySelectorAll('[data-k-show]')];
        const show = (place) => {
            photographs.forEach((photograph) => { photograph.hidden = photograph.dataset.kPhotograph !== place; });
            buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.kShow === place)));
        };
        buttons.forEach((button) => button.addEventListener('click', () => show(button.dataset.kShow)));
    });

    // A number set where it stands. It can be kept as soon as it is another one.
    onStart('[data-k-tally]', (tally) => {
        const field = tally.querySelector('[name="current_stock"]');
        const compare = () => tally.classList.toggle('is-kept', field.value === tally.dataset.kTally);
        const step = (by) => {
            field.value = Math.max(0, (parseInt(field.value, 10) || 0) + by);
            compare();
        };
        tally.querySelector('[data-k-less]').addEventListener('click', () => step(-1));
        tally.querySelector('[data-k-more]').addEventListener('click', () => step(1));
        field.addEventListener('input', compare);
        compare();
    });
})();
