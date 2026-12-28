// The shop itself: what stands beside a form follows what is typed into it.
(() => {
    'use strict';

    const { onStart, whenChanged } = window.lavkooPanels;

    // ---- the days a shop is away, drawn while they are chosen
    onStart('[data-k-days-away]', (days) => {
        const form = days.closest('form');
        const show = () => {
            const length = form.querySelector('[name="vacation_duration_type"]:checked')?.value;
            const isOn = form.querySelector('[name="vacation_status"]').checked;
            const from = form.querySelector('[name="vacation_start_date"]').value.slice(0, 10);
            const to = form.querySelector('[name="vacation_end_date"]').value.slice(0, 10);
            days.querySelectorAll('li').forEach((day) => {
                const at = day.dataset.day;
                day.classList.toggle('is-away', isOn && (length === 'until_change' || (from !== '' && to !== '' && at >= from && at <= to)));
            });
        };
        whenChanged(form, () => setTimeout(show));
        show();
    });
})();
