// Campaigns, collections, groups and tests: a form that changes what already stands is the same form that makes a new one, and the page beside it follows.
(() => {
    'use strict';

    const { isStill, onStart, whenChanged } = window.lavkooPanels;
    const tell = (field) => ['input', 'change'].forEach((name) => field.dispatchEvent(new Event(name, { bubbles: true })));
    const write = (field, value) => { field.value = value ?? ''; tell(field); };

    // ---- a small list of what else can be done, laid where the button is that opened it
    const more = (list) => {
        const button = document.querySelector(`[popovertarget="${CSS.escape(list.id)}"]`);
        list.addEventListener('toggle', ({ newState }) => {
            if (newState !== 'open' || !button) return;
            const [at, size] = [button.getBoundingClientRect(), list.getBoundingClientRect()];
            const isBelow = at.bottom + size.height + 12 < innerHeight;
            const left = getComputedStyle(button).direction === 'rtl' ? at.left : at.right - size.width;
            list.style.top = `${isBelow ? at.bottom + 6 : at.top - size.height - 6}px`;
            list.style.left = `${Math.max(12, Math.min(innerWidth - size.width - 12, left))}px`;
        });
        list.addEventListener('click', ({ target }) => { if (target.closest('button')) list.hidePopover?.(); });
        document.querySelector('.v2-main')?.addEventListener('scroll', () => { if (list.matches(':popover-open')) list.hidePopover(); }, { passive: true });
    };

    // ---- what makes a new one is opened to change one that stands
    const maker = () => document.querySelector('[data-k-maker]');
    const openMaker = () => {
        const host = maker();
        if (!host.classList.contains('is-open')) { document.querySelector('[data-k-make]').click(); return; }
        (host.closest('.content') || host).scrollIntoView({ block: 'start', behavior: isStill() ? 'auto' : 'smooth' });
        host.scrollIntoView({ block: 'start', behavior: isStill() ? 'auto' : 'smooth' });
    };

    // One form makes a new one and changes one that stands: what it is told where it sends, what its button and its heading say.
    const twoWays = ({ form, id, submit, cancel, title, empty }) => {
        const begin = (isNew) => {
            form.reset();
            empty();
            form.action = isNew ? submit.dataset.store : submit.dataset.update;
            id.value = '';
            id.disabled = isNew;
            submit.textContent = isNew ? submit.dataset.createLabel : submit.dataset.updateLabel;
            title.textContent = isNew ? title.dataset.kNew : title.dataset.kChange;
            cancel.hidden = isNew;
            form.querySelectorAll('.k-day input').forEach(tell);
            tell(form.querySelector('[name="name"]'));
        };
        cancel.addEventListener('click', () => begin(true));
        document.querySelectorAll('[data-k-new-campaign], [data-k-new-one]').forEach((button) => button.addEventListener('click', ({ isTrusted }) => { if (isTrusted && !id.disabled) begin(true); }));
        return begin;
    };

    // ---- things chosen by their name: what is chosen stands as chips, in the order it was chosen
    const HEADERS = { headers: { 'X-Requested-With': 'XMLHttpRequest' } };
    const make = (tag, className, text) => { const part = document.createElement(tag); part.className = className; if (text !== undefined) part.textContent = text; return part; };
    const picker = (host) => {
        const { find, labels, off, none, search: placeholder } = document.querySelector('[data-k-picks]').dataset;
        let chosen = [];
        let timer;
        let turn = 0;
        const chips = make('span', 'k-picked');
        const search = make('input', 'form-control');
        const found = make('div', 'k-found');
        Object.assign(search, { type: 'search', placeholder, autocomplete: 'off' });
        search.setAttribute('aria-label', placeholder);
        found.hidden = true;
        host.append(chips, search, found);
        const paint = () => {
            chips.replaceChildren(...chosen.map((one, place) => {
                const chip = make('button', 'k-picked__one');
                chip.type = 'button';
                chip.setAttribute('aria-label', `${off}: ${one.label}`);
                if (host.dataset.role === 'pins') chip.append(make('b', 'k-num', place + 1));
                chip.append(make('bdi', '', one.label), make('i', 'k-picked__off', '\u00d7'));
                chip.addEventListener('click', () => { chosen = chosen.filter((other) => other !== one); paint(); tell(search); });
                return chip;
            }));
        };
        const ask = (mine = ++turn) => fetch(`${find}?resource=${encodeURIComponent(host.dataset.resource)}&q=${encodeURIComponent(search.value)}`, HEADERS)
            .then((answer) => (answer.ok ? answer.json() : Promise.reject(answer.status)))
            .then((body) => {
                if (mine !== turn) return;
                const lines = (body?.options || []).filter((option) => !chosen.some((one) => String(one.id) === String(option.value))).slice(0, 8).map((option) => {
                    const [name, level] = option.label.split(' \u00b7 ');
                    const line = make('button', '', name);
                    if (level) line.append(make('small', '', level));
                    line.type = 'button';
                    line.dir = 'auto';
                    line.addEventListener('click', () => { if ('one' in host.dataset) chosen = []; chosen.push({ id: option.value, label: name }); search.value = ''; found.hidden = true; paint(); tell(search); });
                    return line;
                });
                found.replaceChildren(...(lines.length ? lines : [make('p', '', none)]));
                found.hidden = false;
            })
            .catch(() => { if (mine !== turn) return; found.replaceChildren(make('p', '', window.inTheirWords('An unexpected error occurred. Please try again.'))); found.hidden = false; });
        search.addEventListener('input', ({ isTrusted }) => { if (!isTrusted) return; clearTimeout(timer); timer = setTimeout(() => ask(), 250); });
        search.addEventListener('focus', () => ask());
        search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); if (event.key === 'Escape') found.hidden = true; });
        document.addEventListener('pointerdown', ({ target }) => { if (!host.contains(target)) found.hidden = true; });
        host.addEventListener('focusout', ({ relatedTarget }) => { if (relatedTarget && !host.contains(relatedTarget)) found.hidden = true; });
        return {
            ids: () => chosen.map(({ id }) => id),
            labels: () => chosen.map(({ label }) => label),
            set: (ids) => {
                chosen = (ids || []).map((id) => ({ id, label: '\u2026' }));
                paint();
                if (!chosen.length) return Promise.resolve();
                return fetch(`${labels}?resource=${encodeURIComponent(host.dataset.resource)}&ids=${encodeURIComponent(chosen.map(({ id }) => id).join(','))}`, HEADERS)
                    .then((answer) => answer.json())
                    .then((body) => { chosen.forEach((one) => { one.label = (body?.options || []).find((option) => String(option.value) === String(one.id))?.label.split(' \u00b7 ')[0] || `#${one.id}`; }); })
                    .catch(() => chosen.forEach((one) => { one.label = `#${one.id}`; }))
                    .then(() => { paint(); tell(search); });
            },
        };
    };

    // ---- conditions: each is a line of a sentence, and all of them the one field the server reads
    const within = (word) => word.trim().charAt(0).toLowerCase() + word.trim().slice(1);
    const conditions = ({ host, json, add, changed }) => {
        const frame = host.closest('[data-k-rules]');
        const drawn = frame.querySelector('template').content.firstElementChild;
        const parts = (line) => Object.fromEntries([...line.querySelectorAll('[data-k-rule]')].map((part) => [part.dataset.kRule, part]));
        const kinds = new WeakMap();
        const follow = (line) => {
            const { field, operator, value, to, between, set, unit } = parts(line);
            const { kType, kOperators } = field.selectedOptions[0].dataset;
            const allowed = kOperators.split(' ');
            [...operator.options].forEach((option) => { option.hidden = option.disabled = !allowed.includes(option.value); });
            if (!allowed.includes(operator.value)) [operator.value] = allowed;
            operator.closest('.k-rule__how').hidden = kType === 'boolean';
            const isBetween = operator.value === 'between';
            const isSet = kType === 'set';
            value.hidden = isSet || kType === 'boolean';
            if (kType === 'boolean') value.value = '1';
            to.hidden = between.hidden = !isBetween;
            set.hidden = !isSet;
            unit.hidden = kType !== 'days';
            if (isSet && set.dataset.resource !== field.value) { set.dataset.resource = field.value; set.replaceChildren(); kinds.set(line, picker(set)); }
        };
        const read = (line) => {
            const { field, operator, value, to, unit } = parts(line);
            const isSet = field.selectedOptions[0].dataset.kType === 'set';
            const given = isSet ? kinds.get(line).ids() : operator.value === 'between' ? [value.value, to.value] : value.value;
            const isWhole = Array.isArray(given) ? given.length > 0 && given.every((one) => one !== '') : given !== '';
            const said = isSet ? kinds.get(line).labels().join('\u060c ') : operator.value === 'between' ? given.join(` ${within(frame.dataset.kAnd)} `) : [given, unit.hidden ? '' : unit.textContent].join(' ').trim();
            const words = [within(field.selectedOptions[0].textContent), value.hidden && !isSet ? '' : within(operator.selectedOptions[0].textContent), value.hidden && !isSet ? '' : said];
            return { isWhole, rule: { field: field.value, operator: operator.value, value: given }, words: words.filter(Boolean).join(' ') };
        };
        const gather = () => {
            const whole = [...host.children].map(read).filter(({ isWhole }) => isWhole);
            json.value = JSON.stringify(whole.map(({ rule }) => rule));
            changed?.(whole.map(({ words }) => words));
        };
        const line = (rule) => {
            const made = drawn.cloneNode(true);
            host.append(made);
            const { field, operator, value, to } = parts(made);
            if (rule) field.value = rule.field;
            follow(made);
            if (rule) {
                operator.value = rule.operator;
                follow(made);
                if (kinds.get(made)) kinds.get(made).set([].concat(rule.value)).then(gather);
                else [value.value, to.value] = Array.isArray(rule.value) ? rule.value : [rule.value, ''];
            }
            ['input', 'change'].forEach((moment) => made.addEventListener(moment, () => { follow(made); gather(); }));
            made.querySelector('.k-rule__off').addEventListener('click', () => { made.remove(); gather(); tell(json); });
            return made;
        };
        add.addEventListener('click', () => { parts(line()).field.focus(); gather(); });
        return { gather, fill: (rules) => { host.replaceChildren(); (rules || []).forEach(line); gather(); } };
    };

    const segment = (form) => {
        const sentence = document.querySelector('[data-k-sentence]');
        const rules = conditions({
            host: document.getElementById('sg-rules'),
            json: document.getElementById('sg-rules-json'),
            add: document.getElementById('sg-add-rule'),
            changed: (words) => { sentence.textContent = words.length ? `${sentence.dataset.kLead} ${words.join(` ${form.querySelector('[data-k-rules]').dataset.kAndThen}`)}` : sentence.dataset.kNobody; },
        });
        const begin = twoWays({
            form,
            id: document.getElementById('sg-editing-id'),
            submit: document.getElementById('sg-submit'),
            cancel: document.getElementById('sg-cancel-edit'),
            title: document.getElementById('sg-form-title'),
            empty: () => rules.fill([]),
        });
        document.querySelectorAll('.sg-edit').forEach((button) => button.addEventListener('click', () => {
            const stored = JSON.parse(button.dataset.segment);
            begin(false);
            document.getElementById('sg-editing-id').value = stored.id;
            write(form.querySelector('[name="name"]'), stored.name);
            rules.fill(stored.rules);
            openMaker();
        }));
        form.addEventListener('submit', rules.gather);
        if (!document.getElementById('sg-rules').children.length) document.getElementById('sg-add-rule').click();
    };

    // ---- a collection: its photographs are dealt from the pile onto the table
    const collection = (form) => {
        const sentence = form.closest('.k-bench').querySelector('[data-k-sentence]');
        const order = form.closest('.k-bench').querySelector('[data-k-order]');
        const sort = form.querySelector('[name="sort_by"]');
        const picks = Object.fromEntries([...document.querySelectorAll('.cx-pick')].map((host) => [host.dataset.role, picker(host)]));
        const lifts = document.getElementById('cx-boosts');
        const which = new WeakMap();
        const json = document.getElementById('cx-merch-json');
        const kind = document.getElementById('cx-fallback-kind');
        const source = document.getElementById('cx-fallback-source');
        const other = document.getElementById('cx-fallback-collection');
        const rules = conditions({
            host: document.getElementById('cx-rules'),
            json: document.getElementById('cx-rules-json'),
            add: document.getElementById('cx-add-rule'),
            changed: (words) => { sentence.textContent = words.length ? `${sentence.dataset.kLead} ${words.join(` ${form.querySelector('[data-k-rules]').dataset.kAndThen}`)}` : sentence.dataset.kNobody; },
        });
        const follow = () => {
            source.closest('.k-fallback').hidden = kind.value !== 'source';
            other.closest('.k-fallback').hidden = kind.value !== 'collection';
            order.textContent = sort.selectedOptions[0].textContent;
        };
        const lift = (stored) => {
            const line = form.querySelector('[data-k-boost]').content.firstElementChild.cloneNode(true);
            const [about, host, weight] = ['kind', 'which', 'weight'].map((part) => line.querySelector(`[data-k-lift="${part}"]`));
            const ask = () => {
                host.hidden = about.value === 'featured';
                host.replaceChildren();
                host.dataset.resource = about.value;
                which.set(line, picker(host));
            };
            if (stored) { about.value = stored.kind; weight.value = stored.weight; }
            ask();
            if (stored?.id) which.get(line).set([stored.id]);
            about.addEventListener('change', ask);
            line.querySelector('.k-rule__off').addEventListener('click', () => { line.remove(); tell(json); });
            lifts.append(line);
        };
        const gather = () => {
            const boosts = [...document.querySelectorAll('.cx-boost')].map((line) => ({
                kind: line.querySelector('[data-k-lift="kind"]').value,
                id: which.get(line).ids()[0] ?? null,
                weight: parseFloat(line.querySelector('[data-k-lift="weight"]').value || '0'),
            })).map((one) => (one.kind === 'featured' ? { ...one, id: null } : one));
            const fallbacks = { hide: { kind: 'hide' }, source: { kind: 'source', source: source.value }, collection: { kind: 'collection', id: parseInt(other.value || '0', 10) } };
            json.value = JSON.stringify({
                pins: picks.pins.ids().map((id, index) => ({ id, position: index + 1 })),
                excluded: picks.excluded.ids(),
                boosts,
                min_items: parseInt(document.getElementById('cx-min-items').value || '0', 10),
                replace: document.getElementById('cx-replace').checked,
                fallback: fallbacks[kind.value],
            });
        };
        const begin = twoWays({
            form,
            id: document.getElementById('cx-editing-id'),
            submit: document.getElementById('cx-submit'),
            cancel: document.getElementById('cx-cancel-edit'),
            title: document.getElementById('cx-form-title'),
            empty: () => { rules.fill([]); lifts.replaceChildren(); Object.values(picks).forEach((one) => one.set([])); follow(); },
        });
        document.querySelectorAll('.cx-edit').forEach((button) => button.addEventListener('click', () => {
            const stored = JSON.parse(button.dataset.collection);
            const hand = stored.merchandising || {};
            begin(false);
            document.getElementById('cx-editing-id').value = stored.id;
            write(form.querySelector('[name="name"]'), stored.name);
            sort.value = stored.sort_by || 'sales_30d';
            rules.fill(stored.rules);
            picks.pins.set((hand.pins || []).map((pin) => pin.id || pin));
            picks.excluded.set(hand.excluded);
            (hand.boosts || []).forEach(lift);
            document.getElementById('cx-min-items').value = hand.min_items || 0;
            document.getElementById('cx-replace').checked = !!hand.replace;
            kind.value = hand.fallback?.kind || 'hide';
            if (hand.fallback?.source) source.value = hand.fallback.source;
            if (hand.fallback?.id) other.value = hand.fallback.id;
            [...other.options].forEach((option) => { option.hidden = option.disabled = option.value === String(stored.id); });
            follow();
            openMaker();
        }));
        document.getElementById('cx-add-boost').addEventListener('click', () => lift());
        [kind, sort].forEach((select) => select.addEventListener('change', follow));
        form.addEventListener('submit', () => { rules.gather(); gather(); });
        follow();
    };

    const table = (stage) => {
        const laid = document.querySelector('.cx-preview-result');
        const said = stage.querySelector('[data-k-fan-said]');
        const known = new Map();
        const productsOf = (pile) => {
            const { id, url } = pile.dataset;
            if (!known.has(id)) {
                known.set(id, fetch(`${url}?id=${encodeURIComponent(id)}`, HEADERS).then((answer) => (answer.ok ? answer.json() : Promise.reject(answer.status))).then((body) => body?.products || []));
                known.get(id).catch(() => known.delete(id));     // asked again the next time
            }
            return known.get(id);
        };
        const photograph = ({ picture }) => { const image = make('img', ''); Object.assign(image, { src: picture, alt: '', loading: 'lazy' }); missing(image); return image; };
        const name = (card) => { laid.querySelectorAll('.is-named').forEach((one) => one.classList.remove('is-named')); card.classList.add('is-named'); said.replaceChildren(make('b', 'k-num', card.dataset.place), make('bdi', '', card.dataset.name)); };
        const deal = (pile) => {
            document.querySelectorAll('.k-stack__pile').forEach((one) => one.setAttribute('aria-pressed', String(one === pile)));
            stage.querySelector('[data-k-fan-name]').textContent = pile.dataset.name;
            laid.replaceChildren();
            said.textContent = '\u2026';
            productsOf(pile).then((products) => {
                if (pile.getAttribute('aria-pressed') !== 'true') return;
                if (!products.length) { said.textContent = stage.dataset.kNone; return; }
                laid.style.setProperty('--k-of', products.length);
                laid.replaceChildren(...products.map((product, index) => {
                    const card = make('li', '');
                    const touch = make('button', '');
                    touch.type = 'button';
                    touch.setAttribute('aria-label', product.name);
                    Object.assign(card.dataset, { place: index + 1, name: product.name });
                    card.style.setProperty('--k-n', index);
                    touch.append(photograph(product), make('b', 'k-num', index + 1));
                    ['pointerenter', 'focus', 'click'].forEach((moment) => touch.addEventListener(moment, () => name(card)));
                    card.append(touch);
                    return card;
                }));
                name(laid.firstElementChild);
            }).catch(() => { said.textContent = stage.dataset.kFailed; });
        };
        const seen = new IntersectionObserver((entries) => entries.filter(({ isIntersecting }) => isIntersecting).forEach(({ target }) => {
            seen.unobserve(target);
            productsOf(target).then((products) => [...target.children].forEach((paper, index) => { if (products[index]) paper.append(photograph(products[index])); })).catch(() => {});
        }));
        document.querySelectorAll('.cx-preview').forEach((pile) => {
            if (pile.disabled) return;
            seen.observe(pile);
            pile.addEventListener('click', () => { deal(pile); stage.scrollIntoView({ behavior: isStill() ? 'auto' : 'smooth', block: 'center' }); });
            if (pile.dataset.id === laid.dataset.kFirst) deal(pile);
        });
    };

    // ---- an experiment: each version is written on a sheet and seen in its frame beside the one of today
    const experiment = (form) => {
        const host = document.getElementById('xp-variants');
        const json = document.getElementById('xp-variants-json');
        const drawn = form.querySelector('[data-k-version]').content.firstElementChild;
        const looks = form.closest('.k-bench').querySelector('[data-k-looks]');
        const frame = form.closest('.k-bench').querySelector('[data-k-frame]').content.firstElementChild;
        const chosen = document.getElementById('xp-section');
        const section = () => JSON.parse(chosen.selectedOptions[0].dataset.section);
        const sheets = () => [...document.querySelectorAll('.xp-variant')];
        const written = (sheet) => Object.fromEntries([...sheet.querySelectorAll('[data-patch-key]')].filter((field) => !field.disabled && field.value !== '').map((field) => [field.dataset.patchKey, field.value]));
        const letterOf = (index) => String.fromCharCode(98 + index);
        const show = (letter, share, says, changes) => {
            const look = frame.cloneNode(true);
            look.querySelectorAll('[data-k-says]').forEach((part) => {
                const field = part.dataset.kSays;
                const value = says[field] ?? '';
                part.classList.toggle('is-changed', changes.includes(field));
                if (field === 'image') { part.hidden = !value; part.addEventListener('error', () => { part.hidden = true; }); if (value) { part.loading = 'eager'; part.src = value; } }
                else if (field === 'columns') { part.hidden = !value; part.style.setProperty('--k-columns', Math.min(6, value || 0)); }
                else part.textContent = value;
            });
            look.querySelector('.k-version__letter').textContent = letter;
            look.querySelector('figcaption bdi').textContent = `${share}%`;
            return look;
        };
        const gather = () => {
            const { now } = section();
            const rows = sheets().map((sheet, index) => ({ key: letterOf(index), weight: parseInt(sheet.querySelector('[data-k-share]').value, 10), settings: written(sheet) }));
            json.value = JSON.stringify(rows);
            sheets().forEach((sheet, index) => {
                sheet.querySelector('[data-k-letter]').textContent = letterOf(index).toUpperCase();
                sheet.querySelector('[data-k-share-said]').textContent = `${rows[index].weight}%`;
            });
            const left = 100 - rows.reduce((sum, { weight }) => sum + weight, 0);
            looks.classList.toggle('is-over', left < 0);
            looks.replaceChildren(show('A', Math.max(0, left), now, []), ...rows.map(({ key, weight, settings }) => show(key.toUpperCase(), weight, { ...now, ...settings }, Object.keys(settings))));
        };
        const fit = () => {
            const { fields, now, styles } = section();
            sheets().forEach((sheet) => sheet.querySelectorAll('[data-patch-key]').forEach((field) => {
                const key = field.dataset.patchKey;
                field.disabled = field.closest('.k-trial__field').hidden = !fields.includes(key);
                if (key === 'style') field.replaceChildren(new Option(field.dataset.kLeave, ''), ...Object.entries(styles).filter(([value]) => value !== now.style).map(([value, word]) => new Option(word, value)));
                else field.placeholder = now[key] ?? '';
            }));
            gather();
        };
        const add = () => {
            const sheet = drawn.cloneNode(true);
            host.append(sheet);
            const others = sheets().slice(0, -1).reduce((sum, one) => sum + parseInt(one.querySelector('[data-k-share]').value, 10), 0);
            sheet.querySelector('[data-k-share]').value = Math.max(1, Math.floor((100 - others) / 2));
            sheet.querySelector('.k-rule__off').addEventListener('click', () => { sheet.remove(); gather(); tell(json); });
            fit();
        };
        document.getElementById('xp-add-variant').addEventListener('click', add);
        chosen.addEventListener('change', fit);
        host.addEventListener('input', gather);
        form.addEventListener('submit', gather);
        add();
    };

    // ---- a campaign: the four places of the page become the one field the server reads
    const saidIn = (section) => ({ ...(section?.settings || {}), ...Object.fromEntries(Object.entries(section?.blocks?.[0]?.settings || {}).filter(([, value]) => value !== null && value !== '')) });
    const campaign = (form) => {
        const json = document.getElementById('cp-overrides-json');
        const id = document.getElementById('cp-editing-id');
        const submit = document.getElementById('cp-submit');
        const cancel = document.getElementById('cp-cancel-edit');
        const title = document.getElementById('cp-form-title');
        const front = document.querySelector('[data-k-front]');
        const kept = new Map();
        const places = [...form.querySelectorAll('#cp-form #cp-overrides .cp-override')].map((place) => ({
            place,
            slot: place.dataset.kPlace,
            type: place.querySelector('[data-k-type]'),
            fields: [...place.querySelectorAll('[data-setting-key]')],
            shown: front?.querySelector(`[data-k-front-place="${CSS.escape(place.dataset.kPlace)}"]`),
        }));
        const isAsked = (field, type) => {
            const line = field.closest('[data-k-for]');
            const isOfTheType = line.dataset.kFor.split(' ').includes(type);
            if (field.dataset.settingKey !== 'collection_id' || !isOfTheType) return isOfTheType;
            return field.closest('.cp-override').querySelector('[data-setting-key="source"]').value === 'collection';
        };
        const lookLike = ({ slot, type, fields, shown }) => {
            if (!shown) return;
            const value = (key) => { const field = fields.find((one) => one.dataset.settingKey === key); return field && isAsked(field, type.value) ? field.value.trim() : ''; };
            const picture = shown.querySelector('img');
            const image = value('image');
            if (picture.getAttribute('src') !== image) image ? picture.setAttribute('src', image) : picture.removeAttribute('src');
            picture.hidden = !image;
            shown.className = `k-front__place is-${slot} ${type.value ? 'is-dressed' : ''} ${image ? 'has-picture' : ''}`;
            shown.dataset.kKind = type.value;
            [['b', value('title') || (type.value ? type.selectedOptions[0].textContent : '')], ['small', value('subtitle')], ['em', value('button_text')]].forEach(([part, text]) => { shown.querySelector(part).textContent = text; });
        };
        const gather = () => {
            json.value = JSON.stringify(places.filter(({ type }) => type.value).map(({ slot, type, fields }) => {
                const settings = { ...(kept.get(slot)?.type === type.value ? kept.get(slot).settings : {}) };
                fields.filter((field) => isAsked(field, type.value)).forEach((field) => { if (field.value === '') delete settings[field.dataset.settingKey]; else settings[field.dataset.settingKey] = field.value; });
                return { slot, section: { type: type.value, settings } };
            }));
        };
        const follow = () => {
            places.forEach((one) => {
                one.place.classList.toggle('is-dressed', one.type.value !== '');
                one.fields.forEach((field) => { field.closest('[data-k-for]').hidden = !isAsked(field, one.type.value); });
                lookLike(one);
            });
            gather();
        };
        const begin = twoWays({ form, id, submit, cancel, title, empty: () => kept.clear() });
        const change = (stored) => {
            begin(false);
            id.value = stored.id;
            const named = (name) => form.querySelector(`[name="${name}"]`);
            write(named('name'), stored.name);
            write(named('page'), stored.page || 'home');
            write(named('priority'), stored.priority || 30);
            write(named('starts_at'), stored.starts_at);
            write(named('ends_at'), stored.ends_at);
            const markets = document.getElementById('cp-markets');
            if (markets) { [...markets.options].forEach((option) => { option.selected = (stored.storefront_countries || []).includes(option.value); }); tell(markets); }
            (stored.overrides || []).forEach(({ slot, section }) => {
                const place = places.find((one) => one.slot === slot);
                if (!place) return;
                const settings = saidIn(section);
                kept.set(slot, { type: section?.type, settings });
                place.type.value = section?.type || '';
                place.fields.forEach((field) => { if (settings[field.dataset.settingKey] !== undefined && settings[field.dataset.settingKey] !== null) field.value = settings[field.dataset.settingKey]; });
            });
            tell(form.querySelector('[data-k-type]'));
            openMaker();
        };
        whenChanged(form, follow);
        form.addEventListener('submit', gather);
        document.querySelectorAll('.cp-edit').forEach((button) => button.addEventListener('click', () => change(JSON.parse(button.dataset.campaign))));
    };

    // ---- the coupons of a campaign: a ticket that is chosen goes into the pocket at the head of the page
    const pocketOf = (form) => {
        const pocket = form.querySelector('[data-k-pocket]');
        const count = form.querySelector('[data-k-pocket-count]');
        form.addEventListener('change', ({ target }) => {
            if (target.name !== 'coupons[]') return;
            const { kOff, kCode } = target.closest('label').dataset;
            const ticket = pocket.querySelector(`[data-k-in="${target.value}"]`);
            if (target.checked && !ticket) {
                const line = document.createElement('li');
                line.dataset.kIn = target.value;
                line.classList.toggle('is-long', [...kOff].length > 7);
                const [off, code] = [document.createElement('b'), document.createElement('span')];
                [off.dir, code.dir, off.textContent, code.textContent] = ['auto', 'ltr', kOff, kCode];
                line.append(off, code);
                pocket.append(line);
            } else if (!target.checked) ticket?.remove();
            count.querySelector('b').textContent = pocket.children.length;
        });
    };
    const findIn = (field) => {
        const lines = [...document.querySelectorAll(field.dataset.kFindIn)].map((line) => [line, line.textContent.toLowerCase()]);
        const none = document.querySelector('[data-k-find-none]');
        field.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
        field.addEventListener('input', () => {
            const words = field.value.toLowerCase().trim().split(/\s+/);
            lines.forEach(([line, text]) => { line.hidden = !words.every((word) => text.includes(word)); });
            none.hidden = lines.some(([line]) => !line.hidden);
        });
    };

    // ---- a picture that is no longer where it was leaves its place, not a torn sign
    const missing = (picture) => { const leave = () => { picture.hidden = true; }; picture.addEventListener('error', leave); if (picture.complete && picture.getAttribute('src') && picture.naturalWidth === 0) leave(); };

    // ---- a message on the phone of a customer: each thing it is filled with, as the one who is ticked would read it
    const leftBaskets = (form) => {
        const [template, all, bubble, chosen, market] = [form.querySelector('[name="mapping_id"]'), document.getElementById('select-all'), form.querySelector('[data-k-bubble]'), form.querySelector('[data-k-chosen]'), document.getElementById('cart-marketing-market')];
        const [ticks, send] = [[...form.querySelectorAll('.customer-checkbox')], chosen.closest('button')];
        const isClosed = send.disabled;
        const follow = () => {
            const ticked = ticks.filter(({ checked }) => checked);
            const says = JSON.parse(template.selectedOptions[0]?.dataset.kSays || '[]');
            const person = JSON.parse((ticked[0] || ticks[0])?.dataset.kSays || '{}');
            chosen.textContent = ticked.length;
            chosen.hidden = !ticked.length;
            send.disabled = isClosed || !ticked.length;
            if (all) [all.checked, all.indeterminate] = [ticked.length === ticks.length, ticked.length > 0 && ticked.length < ticks.length];
            bubble.replaceChildren(...(template.value ? says.map(({ field, word }) => {
                const line = document.createElement('p');
                const [name, value] = [document.createElement('small'), document.createElement('bdi')];
                [name.textContent, value.textContent] = [word, person[field] ?? '\u2026'];
                line.append(name, value);
                return line;
            }) : []));
            if (!bubble.childElementCount) bubble.textContent = template.value ? template.selectedOptions[0].text : bubble.dataset.kEmpty;
        };
        all?.addEventListener('change', () => { ticks.forEach((tick) => { tick.checked = all.checked; }); follow(); });
        form.addEventListener('change', follow);
        // The same market posts with the send, so what is seen and what is sent to are one choice.
        market?.addEventListener('change', () => window.location.assign(`${market.dataset.index}?market=${encodeURIComponent(market.value)}`));
        follow();
    };

    // ---- the words of a field, taken along to where they can be sent
    const copies = (button) => button.addEventListener('click', async () => {
        const field = document.getElementById(button.dataset.kCopies);
        await (navigator.clipboard?.writeText(field.value) ?? Promise.reject()).catch(() => { field.select(); document.execCommand('copy'); });
        button.querySelector('span').textContent = button.dataset.kDone;
    });

    // ---- a code as it arrives, by text message or by WhatsApp, and only the fields its way needs
    const code = (form) => {
        const [type, mode, words] = ['zender_type', 'sms_mode', 'zender_message'].map((id) => document.getElementById(id));
        const [sms, whatsapp, device, gateway] = ['sms-settings', 'whatsapp-settings', 'device-settings', 'gateway-settings'].map((id) => document.getElementById(id));
        const [phone, bubble, lost, door] = ['phone', 'bubble', 'lost', 'door'].map((name) => form.querySelector(`[data-k-code-${name}]`));
        const [mark, sample] = ['{{otp}}', '482913'];
        const follow = () => {
            const isText = type.value === 'sms';
            [sms.hidden, whatsapp.hidden, device.hidden, gateway.hidden] = [!isText, isText, mode.value !== 'devices', mode.value !== 'credits'];
            phone.classList.toggle('is-sms', isText);
            phone.classList.toggle('is-whatsapp', !isText);
            door.textContent = door.dataset[type.value];
            lost.hidden = words.value.includes(mark);
            const parts = (words.value.includes(mark) ? words.value : `${words.value.trim()} ${mark}`).split(mark);
            bubble.replaceChildren(...parts.flatMap((part, index) => {
                if (!index) return [part];
                const digits = document.createElement('b');
                digits.textContent = sample;
                return [digits, part];
            }));
        };
        form.querySelector('[data-k-code-in]').addEventListener('click', () => {
            words.setRangeText(mark, words.selectionStart, words.selectionEnd, 'end');
            words.focus();
            tell(words);
        });
        form.addEventListener('input', follow);
        form.addEventListener('change', follow);
        follow();
    };
    const trial = (form) => {
        const [phone, button, answer] = ['zender_test_phone', 'zender_test_button', 'zender-test-alert'].map((id) => document.getElementById(id));
        const says = (text, isGood) => {
            const word = document.createElement('div');
            word.className = `k-word k-word--${isGood ? 'good' : 'danger'}`;
            word.textContent = text;
            answer.replaceChildren(word);
        };
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const name = button.textContent;
            [button.disabled, button.textContent] = [true, form.dataset.sending];
            answer.replaceChildren();
            try {
                const response = await fetch(form.dataset.url, { method: 'POST', headers: { ...HEADERS.headers, Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value }, body: JSON.stringify({ phone: phone.value.trim() }) });
                const data = await response.json();
                const told = data.data && typeof data.data === 'object' ? data.data.message : null;
                says([data.message, data.error, told].filter((part) => typeof part === 'string').join('. '), response.ok && data.success);
            } catch { says(form.dataset.lost, false); }
            [button.disabled, button.textContent] = [false, name];
        });
    };

    // ---- the way of a message to WhatsApp, a station lit for every field that is filled
    const road = (form) => {
        const has = (name) => form.elements[name].value.trim() !== '';
        const follow = () => {
            const stations = [...form.querySelectorAll('[data-k-station]')];
            stations.forEach((station) => station.classList.toggle('is-there', has(station.dataset.kStation)
                && (station.dataset.kStation !== 'account_id' || form.dataset.kChatroad === 'has-key' || has('api_access_token'))));
            form.querySelector('[data-k-station-end]').classList.toggle('is-there', stations.every((station) => station.classList.contains('is-there')));
        };
        form.addEventListener('input', follow);
    };
    // ---- an approved letter: its gaps are filled in the bubble as they are chosen
    const letter = (form) => {
        const bubble = form.parentElement.querySelector('.k-bubble');
        form.addEventListener('change', ({ target }) => {
            if (target.matches('.notification-event-select')) document.getElementById(`order-status-condition-${target.dataset.template}`).hidden = target.value !== 'order_status_changed';
            if (!target.dataset.kGap) return;
            bubble.querySelectorAll('[data-k-fill]').forEach((gap) => {
                if (gap.dataset.kFill === target.dataset.kGap) gap.textContent = target.value ? target.selectedOptions[0].text : gap.dataset.kEmpty;
            });
        });
    };

    onStart('[data-k-chatroad]', road);
    onStart('[data-k-sendoff]', letter);
    onStart('#zender-form', code);
    onStart('#zender-test-form', trial);
    onStart('[data-k-copies]', copies);
    onStart('[data-k-left-baskets]', leftBaskets);
    onStart('.k-hung__picture > img, .k-front:not(.k-front--made) img, .k-hanging__place > img', missing);
    onStart('.k-more[popover]', more);
    onStart('[data-k-campaign]', campaign);
    onStart('#sg-form', segment);
    onStart('#cx-form', collection);
    onStart('[data-k-fan]', table);
    onStart('#xp-form', experiment);
    onStart('.k-trial .k-version img', missing);
    onStart('[data-k-coupons-of-a-campaign]', pocketOf);
    onStart('[data-k-find-in]', findIn);
})();
