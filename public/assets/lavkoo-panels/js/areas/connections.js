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

    // A name on the picture unfolds what stands under that name further down.
    onStart('[data-k-opens]', (link) => link.addEventListener('click', () => { document.getElementById(link.dataset.kOpens).open = true; }));

    // The window that ties a fact to an account opens with the fact beside whose button it was asked for, and a fact brings its own kind.
    onStart('[data-k-tie]', (form) => {
        const [fact, kind] = ['fact_code', 'fact_kind'].map((name) => form.elements[name]);
        const follow = () => { kind.value = fact.selectedOptions[0]?.dataset.kind ?? kind.value; };
        fact.addEventListener('change', follow);
        form.closest('.modal').addEventListener('show.bs.modal', (event) => {
            const asked = event.relatedTarget?.dataset.kTies;
            if (asked) fact.value = asked;
            follow();
        });
    });
})();

// The form of a new account asks for the keys of the gateway that is chosen, and forgets what was typed for another.
(() => {
    'use strict';

    window.lavkooPanels.onStart('[data-k-asks-for-keys]', (gateway) => {
        const keys = [...gateway.form.querySelectorAll('[data-k-key-of]')];
        const show = () => keys.forEach((key) => {
            const isAsked = key.dataset.kKeyOf.split(' ').includes(gateway.value);
            key.classList.toggle('d-none', !isAsked);
            if (!isAsked) key.querySelector('input').value = '';
        });
        gateway.addEventListener('change', show);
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

// In the words of a message the place of the code is drawn as four letters nobody can read.
(() => {
    'use strict';

    const { onStart, create } = window.lavkooPanels;
    const code = () => {
        const drawn = create('span', 'k-code');
        drawn.append(...Array.from({ length: 4 }, () => create('i')));
        return drawn;
    };
    onStart('[data-k-code-in-words]', (words) => {
        const show = () => words.replaceChildren(...words.textContent.split('#OTP#').flatMap((part, place) => (place ? [code(), part] : [part])));
        words.closest('[data-k-bench]').addEventListener('k-bench:shown', show);
        show();
    });
})();

// What the mail server answered to the test letter is stamped on the envelope. The page itself asks it (mail.js) and says it in a toast that goes away.
(() => {
    'use strict';

    window.lavkooPanels.onStart('.k-envelope', (envelope) => {
        const address = document.getElementById('get-send-mail-route-text')?.dataset.action;
        window.jQuery?.(document).on('ajaxComplete', (event, request, asked) => {
            if (asked.url !== address) return;
            const status = String(request.responseJSON?.status ?? 2);
            envelope.querySelectorAll('[data-k-answer]').forEach((stamp) => { stamp.hidden = stamp.dataset.kAnswer !== status; });
        });
    });
})();

// A house that counts visits asks to be saved only once its number has been changed.
(() => {
    'use strict';

    window.lavkooPanels.onStart('.k-tool', (tool) => {
        const [field, button] = [tool.querySelector('textarea'), tool.querySelector(':scope > .k-btn')];
        field.addEventListener('input', () => {
            const isChanged = field.value !== field.defaultValue;
            tool.classList.toggle('is-changed', isChanged);
            button.classList.toggle('k-btn--primary', isChanged);
            button.classList.toggle('k-btn--secondary', !isChanged);
        });
    });
})();
