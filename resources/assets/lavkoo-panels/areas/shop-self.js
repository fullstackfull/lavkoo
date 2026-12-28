// The shop itself: what stands beside a form follows what is typed into it.
(() => {
    'use strict';

    const { onStart, whenChanged, isStill } = window.lavkooPanels;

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

    // ---- the address the staff come in by goes into the clipboard
    onStart('[data-k-copies]', (button) => button.addEventListener('click', () => {
        const field = button.parentElement.querySelector('input');
        const said = () => window.toastMagic.success(button.dataset.kCopied);
        field.select();
        if (navigator.clipboard) navigator.clipboard.writeText(button.dataset.kCopies).then(said, () => {});
        else if (document.execCommand('copy')) said();
    }));

    // ---- a paper that is missing is chosen in the form, and the file that was laid down says its name
    onStart('[data-k-send-paper]', (button) => button.addEventListener('click', () => {
        const kind = document.getElementById('doc-type');
        kind.value = button.dataset.kSendPaper;
        kind.dispatchEvent(new Event('change', { bubbles: true }));
        kind.closest('section').scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
        document.getElementById('doc-number').focus({ preventScroll: true });
    }));
    onStart('[data-k-scan]', (place) => {
        const name = place.querySelector('[data-k-scan-name]');
        const asked = name.textContent;
        place.querySelector('input').addEventListener('change', ({ target }) => {
            name.textContent = target.files[0]?.name || asked;
            place.classList.toggle('is-laid', Boolean(target.files[0]));
        });
    });
})();
