// The seller centre: its search window, its keyboard, and the rule that is written as a sentence.
(() => {
    'use strict';

    const panels = window.lavkooPanels;
    const { onStart, create, isStill } = panels;
    const isTyping = (target) => target.matches?.('input, textarea, select') || target.isContentEditable;
    const icon = (path) => {
        const drawn = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        Object.entries({ viewBox: '0 0 24 24', width: 17, height: 17, fill: 'none', stroke: 'currentColor', 'stroke-width': 1.8, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })
            .forEach(([name, value]) => drawn.setAttribute(name, value));
        const line = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        line.setAttribute('d', path);
        drawn.append(line);
        return drawn;
    };
    const FACES = {
        orders: 'M6 8h12l1 12H5L6 8ZM9 8V6a3 3 0 0 1 6 0v2',
        products: 'M9 3h6v3l2 3v10a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V9l2-3V3Z',
        returns: 'M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3',
        issues: 'M12 8v5M12 16.5v.01M12 3l9.5 17h-19L12 3Z',
        commands: 'M14 6l6 6-6 6M20 12H4',
    };

    // ---- the search: what can be done stands there at once, and what is found takes its place while one writes
    onStart('#k-seek', (window_) => {
        const says = JSON.parse(document.getElementById('k-centre-says').textContent);
        const field = window_.querySelector('[data-k-seek-asks]'), found = window_.querySelector('.k-ask__found');
        const first = [...found.childNodes];
        let opener = null, waits = 0, asked = 0, answered = '';

        const lines = () => [...found.querySelectorAll('a.k-hit')];
        const lead = (index) => {
            const all = lines();
            all.forEach((line, place) => line.setAttribute('aria-selected', String(place === index)));
            if (!all[index]) return field.removeAttribute('aria-activedescendant');
            all[index].id = `k-seek-${index}`;
            field.setAttribute('aria-activedescendant', `k-seek-${index}`);
            all[index].scrollIntoView({ block: 'nearest' });
        };
        // `query`: the question these lines belong to. Enter takes one of them only while it still stands in the field.
        const show = (query, ...nodes) => { answered = query; found.replaceChildren(...nodes); found.scrollTop = 0; lead(0); };

        const hit = (face, row) => {
            const line = create('a', 'k-hit k-hit--line');
            line.href = row.href;
            line.setAttribute('role', 'option');
            const picture = create('span', 'k-hit__face'), said = create('span', 'k-hit__said'), name = create('b', '', row.label);
            picture.append(icon(FACES[face] || FACES.commands));
            name.dir = 'auto';
            said.append(name);
            if (row.meta) said.append(create('small', '', row.meta));
            line.append(picture, said);
            return line;
        };
        const none = (query) => {
            const words = create('div', 'k-ask__quiet'), asked_ = create('bdi', '', query);
            const lead_ = create('b', '', `${says.noMatch} `);
            lead_.append(asked_);
            words.append(lead_, create('span', '', says.searchHint));
            return words;
        };
        const ask = async (query) => {
            const turn = ++asked;
            window_.classList.add('is-asking');
            try {
                const answer = await fetch(`${says.search}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
                if (!answer.ok) throw new Error(String(answer.status));
                const { groups = [] } = await answer.json();
                if (turn !== asked) return;
                show(query, ...(groups.length ? groups.flatMap((group) => [
                    create('p', 'k-ask__group', group.label),
                    ...(group.rows || []).map((row) => hit(group.key, row)),
                    ...(group.moreHref ? [hit('commands', { href: group.moreHref, label: `${says.seeAll} (${group.total})` })] : []),
                ]) : [none(query)]));
            } catch (error) {
                if (turn === asked) show(query, create('p', 'k-ask__quiet', says.searchUnavailable));
            } finally {
                if (turn === asked) window_.classList.remove('is-asking');
            }
        };
        field.addEventListener('input', () => {
            const query = field.value.trim();
            clearTimeout(waits);
            if (query.length < 2) { asked += 1; window_.classList.remove('is-asking'); return show(query, ...first); }
            waits = setTimeout(() => ask(query), 200);
        });

        const open = () => {
            if (!window_.hidden) return;
            opener = document.activeElement;
            window_.hidden = false;
            document.getElementById('appV2').inert = true;
            field.value = '';
            asked += 1;
            show('', ...first);
            field.focus();
        };
        const close = () => {
            if (window_.hidden) return;
            window_.hidden = true;
            document.getElementById('appV2').inert = false;
            opener?.focus?.();
        };
        document.addEventListener('click', (event) => {
            if (event.target.closest('[data-k-seek-open]')) { event.preventDefault(); open(); }
            else if (event.target.closest('[data-k-seek-close]')) close();
        });
        document.addEventListener('keydown', (event) => {
            const held = event.metaKey || event.ctrlKey;
            if (held && event.key.toLowerCase() === 'k') { event.preventDefault(); return window_.hidden ? open() : close(); }
            if (event.key === '/' && !held && !isTyping(event.target)) { event.preventDefault(); return open(); }
            if (held && /^[1-9]$/.test(event.key)) {
                const section = document.querySelectorAll('.v2-rail-btn')[Number(event.key) - 1];
                if (section) { event.preventDefault(); window.location.href = section.href; }
                return;
            }
            if (window_.hidden) return;
            const all = lines(), at = all.findIndex((line) => line.getAttribute('aria-selected') === 'true');
            const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (event.key === 'Escape') { event.preventDefault(); close(); }
            else if (event.key === 'Tab') { event.preventDefault(); field.focus(); }
            else if (step && all.length) { event.preventDefault(); lead((at + step + all.length) % all.length); }
            else if (event.key === 'Enter' && field.value.trim() !== answered) event.preventDefault();
            else if (event.key === 'Enter' && all[at]) { event.preventDefault(); if (held) window.open(all[at].href, '_blank'); else window.location.href = all[at].href; }
        });
    });

    // ---- what was done leaves by itself; what was not stays until it is read
    onStart('#k-toasts > .k-toast', (note) => {
        const leave = () => note.remove();
        note.querySelector('[data-k-read]').addEventListener('click', leave);
        if (note.hasAttribute('data-k-passes')) setTimeout(leave, 6000);
    });

    // ---- how many rows a page shows is asked by choosing it
    onStart('[data-k-sends]', (field) => field.addEventListener('change', () => field.form.submit()));

    // ---- a question left open is not carried in the address
    onStart('#k-asks-form', (form) => form.addEventListener('formdata', ({ formData }) => {
        [...new Set(formData.keys())].forEach((name) => {
            const said = formData.getAll(name).filter((value) => value !== '');
            formData.delete(name);
            said.forEach((value) => formData.append(name, value));
        });
        if (!formData.get('sort')) formData.delete('dir');
    }));

    // ---- a row leads to its file wherever it is pressed, and a range is chosen with the shift key
    onStart('[data-k-goes]', (row) => row.addEventListener('click', (event) => {
        if (event.target.closest('a, button, label, input') || String(window.getSelection())) return;
        if (event.metaKey || event.ctrlKey) window.open(row.dataset.kGoes, '_blank'); else window.location.href = row.dataset.kGoes;
    }));
    onStart('[data-k-selectable]', (list) => {
        const ids = () => [...list.querySelectorAll('[data-k-row-select]:checked')].map((box) => box.value).join(',');
        let last = null;
        const tell = () => list.querySelectorAll('[data-k-chosen]').forEach((field) => { field.value = ids(); });
        list.addEventListener('click', (event) => {
            const box = event.target.closest('[data-k-row-select]');
            if (!box) return;
            if (event.shiftKey && last && last !== box) {
                const boxes = [...list.querySelectorAll('[data-k-row-select]')], [from, to] = [boxes.indexOf(last), boxes.indexOf(box)].sort((a, b) => a - b);
                boxes.slice(from, to + 1).forEach((one) => { one.checked = box.checked; one.dispatchEvent(new Event('change', { bubbles: true })); });
            }
            last = box;
        });
        list.addEventListener('change', () => setTimeout(tell));
        list.querySelector('[data-k-choose-none]')?.addEventListener('click', () => {
            list.querySelectorAll('[data-k-row-select]:checked').forEach((box) => { box.checked = false; box.dispatchEvent(new Event('change', { bubbles: true })); });
        });
    });

    // ---- the promised hour comes nearer while one looks: the words and the thread that runs out
    onStart('[data-k-until]', (clock) => {
        const words = JSON.parse(clock.dataset.kUntil);
        const say = (count, unit) => new Intl.NumberFormat(`${words.lang}-u-nu-latn`, { style: 'unit', unit, unitDisplay: words.lang === 'ar' ? 'long' : 'narrow' }).format(count);
        const tick = () => {
            const minutes = Math.round((words.at * 1000 - Date.now()) / 60000), away = Math.abs(minutes);
            const [days, hours, rest] = [Math.floor(away / 1440), Math.floor(away / 60) % 24, away % 60];
            const parts = (days ? [[days, 'day'], [hours, 'hour']] : [[hours, 'hour'], [rest, 'minute']]).filter(([count], place) => count || (place === 1 && !days && !hours)).map(([count, unit]) => say(count, unit));
            const time = parts.length > 1 ? words.and.replace(':first', parts[0]).replace(':second', parts[1]) : parts[0];
            const said = (minutes < 0 ? words.late : words.left).replace(':time', time);
            if (clock.textContent !== said) clock.textContent = said;
            const state = minutes < 0 ? 'is-late' : minutes <= words.closing ? 'is-closing' : minutes <= words.soon ? 'is-soon' : minutes < 1440 ? 'is-near' : '';
            ['is-late', 'is-closing', 'is-soon', 'is-near'].forEach((name) => clock.closest('.k-due')?.classList.toggle(name, name === state));
        };
        tick();
        setInterval(tick, 30000);
        window.addEventListener('focus', tick);
    });

    // ---- what was sold, day by day, before the same days of the time before it: one currency at a time
    onStart('[data-k-course]', (part) => {
        const { words, period, labels, marks, long, beforeLabels, beforeMarks, beforeLong, each } = JSON.parse(part.dataset.kCourse);
        const field = part.querySelector('.k-earned__sky'), figures = part.querySelector('.k-earned__table'), money = [...part.querySelectorAll('.k-earned__money button')], turn = part.querySelector('[data-k-as-table]');
        const sky = panels.skyline(field);
        const show = (index) => {
            const { text, decimals, values, before } = each[index];
            const written = (value) => text.replace(/[\d,]+(?:\.\d+)?/, panels.amount(value, decimals));
            part.classList.toggle('is-empty', ![...values, ...before].some((value) => value));
            part.querySelectorAll('[data-k-sum]').forEach((sum) => { sum.hidden = Number(sum.dataset.kSum) !== index; });
            field.dataset.kNothing = words.nothing;
            const has = before.length > 0;
            sky.show({
                name: words.sold, backName: '', ordersName: '', words: period, labels, marks, longLabels: long, values, back: [], orders: [],
                before, backBefore: [], ordersBefore: [], beforeLabels: has ? beforeLabels : [], beforeMarks: has ? beforeMarks : [], beforeLongLabels: has ? beforeLong : [], written,
            });
            panels.table(figures, { caption: period, heads: [words.day, words.sold, ...(has ? [words.before] : [])], rows: values.map((value, place) => [long[place], written(value), ...(has ? [written(before[place] || 0)] : [])]) });
        };
        money.forEach((button) => button.addEventListener('click', () => {
            money.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            show(Number(button.value));
        }));
        turn.addEventListener('click', () => {
            const isTable = figures.hidden;
            figures.hidden = !isTable;
            field.hidden = isTable;
            turn.setAttribute('aria-pressed', String(isTable));
        });
        show(0);
    });

    // ---- the lamps of the tower: one is pressed to see only what belongs to that part of the shop
    onStart('[data-k-tower]', (tower) => {
        const lights = [...tower.querySelectorAll('[data-k-light]')];
        tower.addEventListener('click', (event) => {
            const more = event.target.closest('[data-k-more]');
            if (more) {
                more.closest('.k-matter').querySelectorAll('[data-k-later]').forEach((line) => { line.hidden = false; });
                return more.remove();
            }
            const light = event.target.closest('[data-k-light]');
            if (!light) return;
            const only = light.getAttribute('aria-pressed') === 'true' ? null : light.dataset.kLight;
            lights.forEach((one) => one.setAttribute('aria-pressed', String(one.dataset.kLight === only)));
            tower.querySelectorAll('[data-k-of]').forEach((matter) => { matter.hidden = only !== null && matter.dataset.kOf !== only; });
            tower.querySelectorAll('.k-band').forEach((band) => band.classList.toggle('is-out', !band.querySelector('[data-k-of]:not([hidden])')));
        });
    });

    // ---- the labels of one pile: one after the other, and the rest of a short list when it is asked for
    onStart('[data-k-pile]', (pile) => {
        const more = pile.querySelector('[data-k-more]'), deck = pile.querySelector('[data-k-deck]'), walk = pile.querySelector('[data-k-walk]');
        more?.addEventListener('click', () => { pile.querySelectorAll('[data-k-later]').forEach((line) => { line.hidden = false; }); more.remove(); });
        if (!deck || !walk) return;
        const labels = [...deck.children].filter((label) => !label.classList.contains('is-rest'));
        const start = (part) => { const box = part.getBoundingClientRect(); return getComputedStyle(deck).direction === 'rtl' ? -box.right : box.left; };
        const nearest = () => {
            if (Math.abs(deck.scrollLeft) + deck.clientWidth >= deck.scrollWidth - 4) return labels.length - 1;
            const edge = start(deck);
            return labels.reduce((best, label, place) => (Math.abs(start(label) - edge) < Math.abs(start(labels[best]) - edge) ? place : best), 0);
        };
        let at = 0;
        const tell = (place) => {
            at = place;
            walk.querySelector('[data-k-walked]').textContent = `${at + 1} / ${walk.dataset.kWalk}`;
            walk.querySelectorAll('[data-k-walks]').forEach((button) => { button.disabled = !labels[at + Number(button.dataset.kWalks)]; });
        };
        const measure = () => { walk.hidden = deck.scrollWidth <= deck.clientWidth + 4; tell(nearest()); };
        walk.addEventListener('click', (event) => {
            const step = Number(event.target.closest('[data-k-walks]')?.dataset.kWalks || 0);
            if (!step) return;
            const label = labels[at + step];
            deck.scrollBy({ left: label.getBoundingClientRect().left - labels[at].getBoundingClientRect().left, behavior: isStill() ? 'auto' : 'smooth' });
        });
        let waits;
        deck.addEventListener('scroll', () => { clearTimeout(waits); waits = setTimeout(() => tell(nearest()), 90); }, { passive: true });
        window.addEventListener('resize', measure);
        measure();
    });

    // ---- a drawer whose address says it is open
    onStart('#sc-run', (drawer) => window.Kohl.openDrawer(drawer.id));

    // ---- a rule: what is chosen changes which words can be filled in, and only the server knows which; that part of the page is asked for again and
    //      nothing else that was written is lost. The whole sentence is told below as it stands now.
    onStart('#sc-rule-form', (form) => {
        const told = document.getElementById('sc-rule-sentence');
        const says = () => JSON.parse(form.querySelector('[data-k-rule-says]').innerHTML.replaceAll('&quot;', '"').replaceAll('&#039;', "'").replaceAll('&amp;', '&'));
        const fill = (words, values) => Object.entries(values).reduce((text, [key, value]) => text.split(`:${key}`).join(value === '' ? '…' : value), words);
        const answers = (bag) => Object.fromEntries([...form.elements].filter((field) => field.name?.startsWith(`${bag}[`) && !field.name.endsWith('[]')).map((field) => [
            field.name.slice(bag.length + 1, -1),
            field.tagName === 'SELECT' ? (field.selectedOptions[0]?.textContent.trim().toLocaleLowerCase() ?? '') : field.value.trim(),
        ]));
        const limit = (name) => form.querySelector(`[data-sc-sentence="${name}"]`).value;
        const tell = () => {
            const words = says();
            told.textContent = fill(words.frame, {
                when: fill(words.when, answers('trigger_settings')), then: fill(words.then, answers('action_settings')),
                cap: limit('cap'), cooldown: fill(words.minutes, { count: limit('cooldown') }),
            });
        };
        let turns = 0;
        const turn = async () => {
            const mine = ++turns;
            const address = new URL(location.href);
            ['trigger', 'action'].forEach((name) => address.searchParams.set(name, form.elements[name].value));
            form.querySelector('[data-k-rule-part]').classList.add('is-turning');
            try {
                const page = await (await fetch(address, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).text();
                if (mine !== turns) return;     // another choice was made meanwhile
                const part = form.querySelector('[data-k-rule-part]');
                const next = new DOMParser().parseFromString(page, 'text/html').querySelector('[data-k-rule-part]');
                const written = [...part.querySelectorAll('.k-blank')].map((field) => [field.name, field.value]);
                part.replaceWith(document.importNode(next, true));
                written.forEach(([name, value]) => { if (form.elements[name]) form.elements[name].value = value; });
                history.replaceState(null, '', address);
                panels.start?.(form);
                form.querySelector('.k-blank')?.focus({ preventScroll: true });
                tell();
            } catch {
                if (mine === turns) location.assign(address);
            }
        };
        form.addEventListener('input', tell);
        form.addEventListener('change', (event) => { if (event.target.matches('#rule_trigger, #rule_action')) turn(); else tell(); });
    });

    // ---- one of many names, found by writing a part of it
    onStart('[data-k-picks]', (part) => {
        const asks = part.querySelector('[data-k-picks-asks]'), none = part.querySelector('[data-k-picks-none]'), lines = [...part.querySelectorAll('li')];
        asks.addEventListener('input', () => {
            const asked = panels.plain(asks.value);
            lines.forEach((line) => { line.hidden = asked !== '' && !panels.plain(line.textContent).includes(asked); });
            none.hidden = lines.some((line) => !line.hidden);
        });
        asks.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
    });
})();
