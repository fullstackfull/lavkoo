// The connections of the shop: the slip beside the form of a transfer is written with the form.
(() => {
    'use strict';

    const { onStart, create } = window.lavkooPanels;
    const all = (bench, name) => [...bench.querySelectorAll(`[name="${name}"]`)].map((input) => input.value.trim());

    onStart('[data-k-bench] [data-k-slip]', (slip) => {
        const bench = slip.closest('[data-k-bench]');
        const [name, told, asked] = ['name', 'told', 'asked'].map((part) => slip.querySelector(`[data-k-slip-${part}]`));
        const known = JSON.parse(slip.dataset.kSlip || '{}');
        let stood = null;
        const show = () => {
            name.textContent = bench.querySelector('[name="method_name"]').value.trim() || name.dataset.kEmpty;
            const said = all(bench, 'input_data[]');
            told.replaceChildren(...all(bench, 'input_name[]').map((label, place) => {
                const line = create('div');
                line.append(create('dt', '', known[label] ?? (label || '…')), create('dd', '', said[place] || '…'));
                return line;
            }));
            const hints = all(bench, 'customer_placeholder[]');
            const must = [...bench.querySelectorAll('[name^="is_required["]')].map((box) => box.checked);
            asked.replaceChildren(...all(bench, 'customer_input[]').map((label, place) => {
                const line = create('li', must[place] ? 'is-must' : '');
                line.append(create('b', '', known[label] ?? (label || '…')), create('i', '', hints[place]));
                return line;
            }));
            slip.querySelectorAll('dt, dd, b, i').forEach((part) => /\p{L}|\d/u.test(part.textContent) && part.setAttribute('dir', 'auto'));
            slip.querySelectorAll('.k-slip__none').forEach((word) => word.remove());
            const lines = [told.children.length, asked.children.length];
            if (stood) [told, asked].forEach((list, place) => list.children.length > stood[place] && list.lastElementChild.classList.add('is-new'));
            stood = lines;
        };
        bench.addEventListener('k-bench:shown', show);
        show();
    });
})();

// An address that has to be written somewhere else is taken along with one press.
(() => {
    'use strict';

    window.lavkooPanels.onStart('[data-k-copy]', (button) => {
        const word = button.querySelector('span');
        const says = word.textContent;
        button.addEventListener('click', async () => {
            const field = document.querySelector(button.dataset.kCopy);
            field.select();
            const isTaken = await navigator.clipboard?.writeText(field.value).then(() => true, () => false) || document.execCommand('copy');
            if (!isTaken) return;
            word.textContent = button.dataset.kCopied;
            setTimeout(() => { word.textContent = says; }, 1800);
        });
    });
})();
