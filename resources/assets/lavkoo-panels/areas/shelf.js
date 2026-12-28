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

    // ---- the window in which kinds are counted: what it holds is fetched when it opens, so it is listened to from outside; the sum above follows as if the number had been typed
    document.addEventListener('click', ({ target }) => {
        const step = target.closest?.('[data-k-kinds-counted] [data-k-by]');
        if (!step) return;
        const field = step.parentElement.querySelector('input');
        field.value = Math.max(0, (parseInt(field.value, 10) || 0) + Number(step.dataset.kBy));
        window.jQuery(field).trigger('keyup');
    });

    // The sheets of labels follow the number while it is typed; what is printed is what stands there.
    onStart('[data-k-labels]', (press) => {
        const ON_ONE_SHEET = 21;
        const many = press.querySelector('#limit');
        const sheets = press.querySelector('#print-area');
        const oneSheet = sheets.querySelector('.barcode-a4').cloneNode(false);
        const oneLabel = sheets.querySelector('.item').cloneNode(true);
        const presets = [...press.querySelectorAll('[data-k-many]')];
        press.querySelector('[data-k-redraw]').hidden = true;

        const draw = () => {
            const labels = Number(many.value);
            if (!many.checkValidity() || labels < 1) return;
            sheets.replaceChildren(...Array.from({ length: Math.ceil(labels / ON_ONE_SHEET) }, (_, place) => {
                const sheet = oneSheet.cloneNode(false);
                const onThisOne = Math.min(ON_ONE_SHEET, labels - place * ON_ONE_SHEET);
                sheet.append(...Array.from({ length: onThisOne }, () => oneLabel.cloneNode(true)));
                return sheet;
            }));
            presets.forEach((preset) => preset.toggleAttribute('aria-current', Number(preset.dataset.kMany) === labels));
        };
        many.addEventListener('input', draw);
        presets.forEach((preset) => preset.addEventListener('click', (event) => {
            event.preventDefault();
            many.value = preset.dataset.kMany;
            draw();
        }));
    });
})();
