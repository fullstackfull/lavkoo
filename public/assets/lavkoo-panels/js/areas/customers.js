// What only the pages of the customers do.
(function () {
    'use strict';

    const panels = window.lavkooPanels;

    // ---- the days of a filter: the two dates are asked for only when somebody wants days of their own, and the second is never before the first
    panels.onStart('[data-k-days]', (part) => {
        const period = part.querySelector('select[name="date_type"]');
        const [from, to] = [part.querySelector('[name="from"]'), part.querySelector('[name="to"]')];
        const days = from.closest('.k-own-filter__days');
        const fit = () => {
            const isOwn = period.value === 'custom_date';
            days.hidden = !isOwn;
            [from, to].forEach((day) => {
                day.required = isOwn;
                if (!isOwn) day.value = '';
            });
            to.min = from.value;
            from.max = to.value;
        };
        [period, from, to].forEach((field) => field.addEventListener('change', fit));
        fit();
    });

    // ---- a vessel fills when it comes into view
    panels.onStart('[data-k-fills]', (vessel) => panels.whenSeen(vessel, () => vessel.classList.add('is-in')));
}());
