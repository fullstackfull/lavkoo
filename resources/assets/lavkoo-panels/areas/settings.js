// The general settings: the amount and the clock beside the form follow the currency, the side of its sign and the time zone that are chosen.
(() => {
    'use strict';

    const { onStart, isRtl, valueOf } = window.lavkooPanels;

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
})();
