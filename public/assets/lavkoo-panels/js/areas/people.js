// The products somebody recommends: found by their words, laid in order, taken out again. Without this script the list that is kept can still be read and saved.
// And the agreements of what they earn: a field that the choice above it does not ask for is out of sight.
(() => {
    'use strict';

    const { ask, onStart } = window.lavkooPanels;

    onStart('[data-k-goods]', (form) => {
        const words = form.querySelector('[data-k-goods-words]'), found = form.querySelector('[data-k-goods-found]');
        const chosen = form.querySelector('[data-k-goods-chosen]'), pattern = form.querySelector('template[data-k-goods-line]');
        let asked = 0, waits = 0, next = chosen.children.length, held = null;

        // The server keeps the order in which the fields arrive, so moving a line is enough.
        const tell = () => form.dispatchEvent(new Event('change', { bubbles: true }));
        const shut = () => { found.hidden = true; };
        const put = (product) => {
            if (![...chosen.querySelectorAll('[data-k-goods-id]')].some((field) => Number(field.value) === product.id)) {
                const line = pattern.content.firstElementChild.cloneNode(true);
                line.querySelectorAll('[name]').forEach((field) => { field.name = field.name.replace('_at_', next); });
                next += 1;
                line.querySelector('[data-k-goods-id]').value = product.id;
                line.querySelector('img').src = product.picture;
                line.querySelector('b').textContent = product.name;
                chosen.append(line);
                tell();
                return 1;
            }
            return 0;
        };
        const add = (product) => {
            put(product);
            words.value = '';
            shut();
            words.focus();
        };
        const offer = async () => {
            const said = words.value.trim(), mine = ++asked;
            if (said === '') return shut();
            const answer = await fetch(`${form.dataset.kGoods}?q=${encodeURIComponent(said)}`, { headers: { Accept: 'application/json' } }).then((got) => (got.ok ? got.json() : null)).catch(() => null);
            if (mine !== asked || answer === null) return;
            found.replaceChildren(...(answer.goods.length ? answer.goods.map((product) => {
                const row = document.createElement('li'), button = document.createElement('button'), picture = new Image(40, 40), name = document.createElement('span');
                button.type = 'button';
                picture.src = product.picture;
                picture.alt = '';
                name.textContent = product.name;
                name.dir = 'auto';
                button.append(picture, name);
                button.addEventListener('click', () => add(product));
                row.append(button);
                row.style.padding = 0;
                return row;
            }) : [Object.assign(document.createElement('li'), { textContent: found.dataset.kNone })]));
            found.hidden = false;
        };

        // A whole category or brand: what is in the list already stays where it is, and nothing is kept before the list is saved.
        const group = form.querySelector('[data-k-goods-group]');
        group?.querySelector('button').addEventListener('click', async (event) => {
            const [category, brand] = [...group.querySelectorAll('select')].map((field) => field.value), said = group.querySelector('output');
            if (category === '' && brand === '') return;
            event.target.disabled = true;
            const answer = await fetch(`${form.dataset.kGoods}?category=${category}&brand=${brand}`, { headers: { Accept: 'application/json' } }).then((got) => (got.ok ? got.json() : null)).catch(() => null);
            event.target.disabled = false;
            if (answer === null) return;
            const free = Math.max(0, Number(group.dataset.kMost) - chosen.children.length), fresh = answer.goods.filter((product) => !chosen.querySelector(`[data-k-goods-id][value="${product.id}"]`));
            said.textContent = `${group.dataset.kAdded}: ${fresh.slice(0, free).reduce((many, product) => many + put(product), 0)}`;
        });

        words.addEventListener('input', () => { clearTimeout(waits); waits = setTimeout(offer, 220); });
        words.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') { event.preventDefault(); found.querySelector('button')?.click(); }
            if (event.key === 'Escape') shut();
        });
        document.addEventListener('click', (event) => { if (!event.target.closest('.k-people__find')) shut(); });
        chosen.addEventListener('click', (event) => {
            const line = event.target.closest('[data-k-goods-one]'), move = event.target.closest('[data-k-goods-move]');
            if (event.target.closest('[data-k-goods-out]')) line.remove();
            else if (move?.dataset.kGoodsMove === '-1') line.previousElementSibling?.before(line);
            else if (move) line.nextElementSibling?.after(line);
            else return;
            move?.focus();
            tell();
        });
        chosen.addEventListener('dragstart', (event) => {
            if (event.target.matches('input')) return event.preventDefault();
            held = event.target.closest('[data-k-goods-one]');
            held?.classList.add('is-held');
        });
        chosen.addEventListener('dragover', (event) => {
            const over = event.target.closest('[data-k-goods-one]');
            if (!held || !over || over === held) return;
            event.preventDefault();
            const box = over.getBoundingClientRect();
            event.clientY > box.top + box.height / 2 ? over.after(held) : over.before(held);
        });
        chosen.addEventListener('dragend', () => { held?.classList.remove('is-held'); held = null; tell(); });
    });

    onStart('[data-k-depends]', (form) => {
        const show = () => form.querySelectorAll('[data-k-for]').forEach((part) => {
            const choice = form.querySelector(`[data-k-asks="${part.dataset.kFor}"]`);
            part.hidden = choice !== null && !part.dataset.kOf.split(' ').includes(choice.value);
        });
        form.addEventListener('change', show);
        show();
    });

    onStart('[data-k-goes]', (field) => field.addEventListener('change', () => field.form.requestSubmit()));

    // A page is sent to somebody by the sheet of the phone, and copied where there is none. Its address is asked for first where a link of the person may still have to be made.
    const copied = async (address, said) => {
        await navigator.clipboard?.writeText(address);
        window.toastMagic?.success(said);
    };
    onStart('[data-k-share]', (link) => {
        if (link.hasAttribute('data-k-beside-copy')) link.hidden = !navigator.share;
        link.addEventListener('click', async (event) => {
            event.preventDefault();
            const { kShare: choice, kShareAt: at, kCopied: said } = link.dataset;
            if (choice) {
                const body = new FormData();
                body.set('opens', choice);
                link.href = await ask(at, { body }).then((answer) => answer.address, () => link.href);
            }
            const isGone = !navigator.share || await navigator.share({ title: document.title, url: link.href }).then(() => false, (why) => why.name !== 'AbortError');
            if (isGone) copied(link.href, said);
        });
    });

    onStart('[data-k-send-on-change]', (box) => box.addEventListener('change', () => box.form.requestSubmit()));

    onStart('[data-k-copy]', (button) => button.addEventListener('click', () => copied(button.dataset.kCopy, button.dataset.kCopied)));
})();
