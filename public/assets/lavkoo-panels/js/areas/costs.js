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
            // What each way does to the money, where the cost of one unit is known to the reader.
            [['kept', kept], ['gone', gone]].forEach(([way, field]) => {
                const said = form.querySelector(`[data-k-goes="${way}"]`);
                if (said) { said.textContent = `${form.dataset.kMoney}\u00a0${(Number(form.dataset.kEach) * count(field)).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 3 })}`; }
            });
        };
        const balance = (written, other) => { if (of && count(written) <= of) other.value = of - count(written); draw(); };
        kept.addEventListener('input', () => balance(kept, gone));
        gone.addEventListener('input', () => balance(gone, kept));
        draw();
    });

    // On a phone the blank lines beyond the first few wait until they are asked for; more can always be added.
    const spare = (table, kept) => [...table.querySelectorAll('tbody > tr')].slice(kept).forEach((line) => line.classList.toggle('is-spare', [...line.querySelectorAll('input')].every((field) => field.value === '')));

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
        spare(form.querySelector('[data-repeat="items"]'), 3);
        pane.hidden = false;
        form.addEventListener('input', compare);
        const kind = form.elements.kind, ofGoods = form.querySelector('[data-k-of-goods]');
        const suits = () => { ofGoods.hidden = kind.value !== 'purchase'; };
        kind.addEventListener('change', suits);
        suits();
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

    // A rule being written: only what its method takes is asked for, and beside it the rule already reads as it will stand in the contract.
    onStart('[data-rule-form]', (form) => {
        const words = JSON.parse(form.dataset.words), select = form.querySelector('[data-method-select]'), paper = form.querySelector('[data-k-reads]');
        const part = (name) => paper.querySelector(`[data-k-reads-${name}]`), field = (name) => form.elements[name];
        const chosen = (list) => (list.value === '' ? '' : list.selectedOptions[0].textContent.trim());
        const figure = (text) => (text === '' || !Number.isFinite(Number(text)) ? '—' : Number(text).toLocaleString('en-US', { maximumFractionDigits: 6 }));
        const money = (text) => (text === '' || !Number.isFinite(Number(text)) ? '—' : `${form.dataset.currency}\u00a0${Number(text).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 6 })}`);
        const say = (sentence, values) => Object.entries(values).reduce((said, [name, value]) => said.replace(`:${name}`, value), sentence);
        const make = (tag, text, ...within) => {
            const [name, ...classes] = tag.split('.'), made = document.createElement(name);
            made.className = classes.join(' ');
            made.append(...(text === null ? [] : [text]), ...within);
            return made;
        };
        const number = (text) => make('b.k-num', text);
        // The rows of a table that say something, each as name => what is typed.
        const rows = (name) => [...form.querySelectorAll(`[data-repeat="${name}"] tbody tr`)]
            .map((row) => Object.fromEntries([...row.querySelectorAll('input, select')].map((input) => [input.name.match(/\[(\w+)\]$/)[1], input.tagName === 'SELECT' ? input : input.value.trim()])))
            .filter((row) => Object.values(row).some((value) => typeof value === 'string' && value !== ''));

        const sum = (...pieces) => [make('p.k-rule-price', null, ...pieces)];
        const how = () => make('p.k-rule-price__how', chosen(select));
        const stairs = (name, upTo, unit, extra, step) => {
            const steps = rows(name), highest = Math.max(0, ...steps.map((one) => Number(one.amount) || 0));
            const drawn = steps.map((one) => {
                const stair = make('li', null, number(money(one.amount)), make('i', null), make('span', `${upTo} ${figure(one.limit)}`));
                stair.style.setProperty('--k-high', highest ? Math.floor((Number(one.amount) || 0) / highest * 100) : 0);
                return stair;
            });
            const beyond = field(extra).value === '' ? make('p.k-rule-price__beyond.is-open', words.beyond) : make('p.k-rule-price__beyond', `${words.eachExtra} ${figure(field(step).value)} ${unit}: `, number(money(field(extra).value)));
            return steps.length ? [how(), make('ol.k-rule-stairs', null, ...drawn), beyond] : [how()];
        };
        const tiers = (name, fromTo, fromOn, said, price) => [how(), make('ol.k-rule-tiers', null, ...rows(name).map((tier) => make('li', null,
            make('span', say(tier.to === '' ? fromOn : fromTo, { from: said(tier.from), to: said(tier.to) })), number(price(tier)), ...(tier.mode ? [make('small', chosen(tier.mode))] : []))))];
        const price = {
            percent: () => sum(number(`${figure(field('percent').value)}%`), make('span', chosen(select)), ...clamps()),
            percent_plus_fixed: () => sum(number(`${figure(field('percent').value)}%`), make('i', '+'), number(money(field('amount').value)), make('span', chosen(select)), ...clamps()),
            per_day: () => sum(number(money(field('amount').value)), make('span', chosen(select)), make('small', chosen(field('multiply_by')))),
            by_weight: () => stairs('weight_steps', words.upToKg, words.kg, 'extra_per_kg', 'extra_step_kg'),
            by_volume: () => stairs('volume_steps', words.upToM3, words.m3, 'extra_per_m3', 'extra_step_m3'),
            by_zone: () => [how(), make('ul.k-rule-places', null, ...rows('zones').map((zone) => make('li', null, make('b', zone.name || words.place), make('span', [zone.cities, zone.countries].filter(Boolean).join(', ')), make('strong.k-num', money(zone.amount)))))],
            tiered_quantity: () => tiers('quantity_tiers', words.unitsFromTo, words.unitsFromOn, figure, (tier) => money(tier.amount)),
            tiered_value: () => tiers('value_tiers', words.valueFromTo, words.valueFromOn, money, (tier) => (tier.percent === '' ? money(tier.amount) : `${figure(tier.percent)}%`)),
        };
        const clamps = () => [['min', words.least], ['max', words.most]].filter(([name]) => field(name).value !== '').map(([name, word]) => make('small', `${word}: `, number(money(field(name).value))));

        const conditions = () => {
            const typed = [...form.querySelectorAll('[data-k-condition]')].filter((input) => input.value.trim() !== '').map((input) => [input.dataset.kCondition, input.value.split(/[,;\u060C\n]+/).map((one) => one.trim()).filter(Boolean)]);
            const channels = form.querySelector('[data-k-channels]'), ticked = [...channels.querySelectorAll(':checked')].map((box) => box.closest('label').textContent.trim());
            return ticked.length ? [...typed, [channels.dataset.kChannels, ticked]] : typed;
        };
        const write = () => {
            const method = select.value, what = chosen(field('service_type')), asked = conditions(), name = field('label').value.trim();
            form.querySelectorAll('[data-methods]').forEach((asks) => { asks.hidden = !asks.dataset.methods.split(' ').includes(method); });
            form.querySelectorAll('[data-method-help]').forEach((help) => { help.hidden = help.dataset.methodHelp !== method; });
            form.querySelector('[data-k-figures]').hidden = method === '';
            part('what').textContent = what || part('what').dataset.nothing;
            part('what').classList.toggle('is-open', !what);
            part('name').textContent = name;
            part('name').hidden = name === '';
            part('price').replaceChildren(...(method === '' ? [make('p.k-ruling__open', part('price').dataset.nothing)] : (price[method] ?? (() => sum(number(money(field('amount').value)), make('span', chosen(select)))))()));
            part('when').classList.toggle('is-always', !asked.length);
            part('when').replaceChildren(...(asked.length ? asked.map(([word, values]) => make('li', null, make('span', `${word}:`), ...values.map((value) => make('b', value)))) : [make('li', part('when').dataset.always)]));
            part('out').hidden = document.getElementById('is_active').checked;
        };
        form.querySelectorAll('[data-repeat]').forEach((table) => spare(table, 2));
        paper.hidden = false;
        form.addEventListener('input', write);
        form.addEventListener('change', write);
        write();
    });

    // Goods that came in: the product is looked up while one types, and what they are worth together adds itself up.
    onStart('[data-k-came-in]', (form) => {
        const search = form.querySelector('[data-product-search]'), found = document.getElementById('product-results'), number = document.getElementById('product_id'), chosen = document.getElementById('product-chosen');
        const choose = (id, name) => { number.value = id; chosen.textContent = name; found.hidden = true; };
        let waiting = null;
        search.addEventListener('input', () => {
            clearTimeout(waiting);
            const term = search.value.trim();
            if (term.length < 2) { found.hidden = true; return; }
            waiting = setTimeout(async () => {
                const products = await fetch(`${search.dataset.url}?q=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' } }).then((answer) => (answer.ok ? answer.json() : null)).catch(() => null);
                if (search.value.trim() !== term) { return; }
                if (!products) {
                    found.replaceChildren(Object.assign(document.createElement('li'), { textContent: window.inTheirWords('An unexpected error occurred. Please try again.') }));
                    found.hidden = false;
                    return;
                }
                found.replaceChildren(...products.map((product) => {
                    const row = document.createElement('li'), button = document.createElement('button');
                    button.type = 'button';
                    button.append(...[`${product.name}${product.country_tag || ''}`, product.code, `#${product.id}`].filter(Boolean).map((said, index) => {
                        const piece = document.createElement(index ? 'small' : 'b');
                        piece.textContent = said;
                        piece.dir = 'auto';
                        return piece;
                    }));
                    button.addEventListener('click', () => choose(product.id, `${product.name}${product.country_tag || ''}`));
                    row.append(button);
                    return row;
                }));
                if (!products.length) { const row = document.createElement('li'); row.textContent = search.dataset.nothing; found.append(row); }
                found.hidden = false;
            }, 250);
        });
        number.addEventListener('input', () => { chosen.textContent = ''; });
        document.querySelectorAll('[data-k-cost-of]').forEach((link) => link.addEventListener('click', (event) => {
            event.preventDefault();
            const receiving = document.getElementById('receiving');
            receiving.open = true;
            choose(link.dataset.kCostOf, link.dataset.kNamed);
            receiving.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            document.getElementById('quantity').focus({ preventScroll: true });
        }));
        const sum = form.querySelector('[data-k-sum]'), typed = (id) => Number(document.getElementById(id).value) || 0;
        const add = () => {
            const worth = typed('quantity') * (typed('unit_cost') + typed('landed_unit_cost'));
            sum.hidden = !(worth > 0);
            sum.querySelector('b').textContent = `${document.getElementById('currency').value.trim().toUpperCase()}\u00a0${worth.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 3 })}`.trim();
        };
        form.addEventListener('input', add);
        add();
    });
})();
