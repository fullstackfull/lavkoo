// How goods reach a customer: the road that turns with who carries it, and a way of sending that grows while it is written.
(() => {
    'use strict';

    const { create, onStart, valueOf, whenChanged } = window.lavkooPanels;

    // A choice that asks first is made in the window and says nothing: whoever draws it is told when the window has gone.
    onStart('[data-k-carry]', (stage) => {
        const tell = () => stage.isConnected && stage.dispatchEvent(new Event('change', { bubbles: false }));
        document.addEventListener('hidden.bs.modal', () => setTimeout(tell, 60));
        document.addEventListener('click', (event) => { if (event.target.closest?.('.custom-modal-view')) setTimeout(tell, 60); });
        stage.querySelectorAll('form').forEach((form) => stage.addEventListener('change', (event) => { if (event.target === stage) form.dispatchEvent(new Event('change')); }));
    });

    // The days of a duration as DaysOnTheRoad reads them: the first and the last number, in the unit that is written beside them.
    const UNITS = [[/hour|\bhrs?\b|ساع/i, 1 / 24], [/week|[أا]سبوع|[أا]سابيع/i, 7], [/month|شهر|[أا]شهر|شهور/i, 30]];
    const daysOf = (said) => {
        const numbers = (said.replace(/[٠-٩]/g, (figure) => '٠١٢٣٤٥٦٧٨٩'.indexOf(figure)).match(/\d+(?:[.,]\d+)?/g) || []).map((number) => Number(number.replace(',', '.')));
        const unit = UNITS.find(([name]) => name.test(said))?.[1] ?? 1;
        return numbers.length ? [Math.min(...numbers) * unit, Math.max(...numbers) * unit] : null;
    };
    const DRAWN_AT_MOST = 14;
    onStart('[data-k-along]', (road) => {
        const form = road.closest('form');
        const place = road.querySelector('[data-k-along-days]');
        whenChanged(form, () => {
            const days = daysOf(valueOf('duration', road));
            const [earliest, latest] = days || [0, 0];
            const stops = Math.min(DRAWN_AT_MOST, Math.ceil(latest));
            road.classList.toggle('is-under-way', stops > 0);
            if (place.children.length !== stops) place.replaceChildren(...Array.from({ length: stops }, (_, day) => create('i', '', stops <= 7 || day % 7 === 6 ? String(day + 1) : '')));
            [...place.children].forEach((stop, day) => stop.classList.toggle('is-perhaps', stops > 1 && day + 1 > Math.ceil(earliest) * (stops / Math.max(stops, Math.ceil(latest)))));
            const unit = form.querySelector('[data-k-unit-of-market]');
            const market = form.elements.storefront_country?.selectedOptions?.[0];
            if (unit && market?.dataset.kCurrency) unit.textContent = market.dataset.kCurrency;
        });
    });
})();
