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

    // ---- many products changed at once: what they would cost is asked for while the figure is typed
    onStart('[data-k-in-bulk]', (form) => {
        const place = form.querySelector('[data-k-in-bulk-preview]');
        const unit = form.querySelector('[data-k-unit]');
        const value = form.querySelector('[name="value"]');
        const nothing = place.innerHTML;
        let waits;
        let asked = 0;
        const look = async () => {
            const turn = ++asked;
            if (value.value === '') { place.innerHTML = nothing; return; }
            const answer = await fetch(form.dataset.kInBulk, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html, application/json' } });
            if (turn !== asked) return;
            place.innerHTML = answer.ok ? await answer.text() : nothing;
        };
        const changed = () => {
            const mode = form.querySelector('[name="mode"]:checked').value;
            if (unit) unit.textContent = mode.endsWith('percent') ? '%' : unit.dataset.kMoney;
            clearTimeout(waits);
            waits = setTimeout(look, 350);
        };
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);
        changed();
    });

    // ---- a long work goes on while its page is open, and the page shows its end
    onStart('[data-k-goes-on]', async (road) => {
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const bar = road.querySelector('.k-meter__bar');
        const said = road.querySelector('[data-k-percent]');
        for (let failed = 0; failed < 5;) {
            try {
                const answer = await fetch(road.dataset.kGoesOn, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
                if (!answer.ok) throw new Error(answer.status);
                const { isOpen, percent } = await answer.json();
                bar.style.setProperty('--k-part', percent);
                said.textContent = `${percent}%`;
                if (!isOpen) { window.location.reload(); return; }
                failed = 0;
            } catch { failed += 1; }
            await new Promise((goOn) => { setTimeout(goOn, 700); });
        }
    });
})();
