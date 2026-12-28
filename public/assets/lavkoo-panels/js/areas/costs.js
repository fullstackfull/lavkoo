// The costs: a vial shows what its kind is made of, and what was asked for is sent when it is another question.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;

    // One kind is open at a time; without this script the kinds stand under one another.
    onStart('[data-k-kinds]', (kinds) => {
        const vials = [...kinds.querySelectorAll('[data-k-vial]')];
        const open = (chosen) => vials.forEach((vial) => {
            vial.setAttribute('aria-pressed', String(vial === chosen));
            document.getElementById(vial.getAttribute('aria-controls')).hidden = vial !== chosen;
        });
        vials.forEach((vial) => vial.addEventListener('click', () => open(vial)));
    });

    // Who made the profit: by channel or by provider, one table at a time.
    onStart('[data-k-made-by]', (pane) => {
        const choice = pane.querySelector('.k-segments'), buttons = [...choice.querySelectorAll('button')];
        const open = (chosen) => buttons.forEach((button) => {
            button.setAttribute('aria-pressed', String(button === chosen));
            document.getElementById(button.getAttribute('aria-controls')).hidden = button !== chosen;
        });
        choice.hidden = false;
        pane.classList.add('is-parted');
        buttons.forEach((button) => button.addEventListener('click', () => open(button)));
        open(buttons[0]);
    });

    // The units of a claim: what does not go back on the shelf is written off, and the other way round.
    onStart('[data-return-form]', (form) => {
        const of = Number(form.dataset.kReturnOf || 0), dots = form.querySelector('[data-k-return-units]');
        const kept = form.elements.units_restocked, gone = form.elements.units_written_off;
        const count = (field) => Math.max(0, parseInt(field.value, 10) || 0);
        const draw = () => {
            const all = Math.max(of, count(kept) + count(gone));
            dots.replaceChildren(...(all > 24 ? [] : Array.from({ length: all }, (nothing, place) => {
                const dot = document.createElement('i');
                dot.className = place < count(kept) ? 'is-kept' : place < count(kept) + count(gone) ? 'is-gone' : '';
                return dot;
            })));
        };
        const balance = (written, other) => { if (of && count(written) <= of) other.value = of - count(written); draw(); };
        kept.addEventListener('input', () => balance(kept, gone));
        gone.addEventListener('input', () => balance(gone, kept));
        draw();
    });

    // An invoice being copied: its lines are added up while they are typed, beside what the invoice itself says. The server adds up again when it is kept.
    onStart('[data-k-copying]', (form) => {
        const pane = form.querySelector('[data-k-adds-up]'), part = (name) => pane.querySelector(`[data-k-sum="${name}"]`);
        const parts = 1e6, read = (field) => (field && field.value !== '' && Number.isFinite(Number(field.value)) ? Math.round(Number(field.value) * parts) : null);
        const said = (units) => (units === null ? '—' : `${form.elements.currency.value.trim().toUpperCase()}\u00a0${(units / parts).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 6 })}`.trim());
        const compare = () => {
            const typed = [...form.querySelectorAll('[data-k-line-amount]')].map(read).filter((amount) => amount !== null);
            const lines = typed.length ? typed.reduce((sum, amount) => sum + amount, 0) : null, says = read(form.elements.subtotal) ?? read(form.elements.total);
            const both = lines !== null && says !== null, apart = both ? lines - says : 0, isLevel = both && Math.abs(apart) <= parts / 100;
            part('lines').textContent = said(lines);
            part('says').textContent = said(says);
            part('apart').hidden = !both || isLevel;
            part('apart').querySelector('b').textContent = said(apart);
            part('level').hidden = !isLevel;
            part('pasted').hidden = form.elements.pasted_lines.value.trim() === '';
            pane.classList.toggle('is-level', isLevel);
            pane.style.setProperty('--k-apart', both && says ? Math.round(Math.max(-1, Math.min(1, (apart / Math.abs(says)) * 4)) * 1000) / 1000 : 0);
        };
        // On a phone the blank lines beyond the third wait until they are asked for; more can always be added.
        [...form.querySelectorAll('[data-repeat="items"] tbody > tr')].slice(3).forEach((line) => line.classList.toggle('is-spare', [...line.querySelectorAll('input, select')].every((field) => field.value === '')));
        pane.hidden = false;
        form.addEventListener('input', compare);
        compare();
    });

    // The button that asks appears once a day or a book was changed.
    onStart('[data-k-cost-ask]', (form) => {
        const said = () => new URLSearchParams(new FormData(form)).toString(), asked = said();
        const compare = () => form.classList.toggle('is-as-asked', said() === asked);
        const [from, to] = form.querySelectorAll('input[type="date"]');
        const inOrder = () => { if (!from) return; to.min = from.value; from.max = to.value; };
        form.addEventListener('change', () => { inOrder(); compare(); });
        inOrder();
        compare();
    });
})();
