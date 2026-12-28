// The desk of the platform: one period and one market, and every figure, drawing and list that follows from them. The server counts and writes; here it is shown.
(function () {
    'use strict';

    const panels = window.lavkooPanels;
    const { amount, ask, change, count, create, light, onStart, sum, sweep, waits } = panels;

    const FIGURE = /[\d,]+(?:\.\d+)?/;
    const like = (words, decimals) => (value) => words.replace(FIGURE, amount(value, decimals));
    const percentOf = (now, before) => (before > 0 ? ((now - before) / before) * 100 : null);
    const fresh = (host) => {
        const next = host.cloneNode(false);
        ['class', 'style'].forEach((name) => next.removeAttribute(name));
        host.replaceWith(next);
        return next;
    };

    const desk = (page) => {
        const WORDS = JSON.parse(page.querySelector('#k-desk-words').textContent);
        const at = (id) => page.querySelector(`#k-desk-${id}`);
        const every = (selector, act) => page.querySelectorAll(selector).forEach(act);
        const choice = at('choice'), days = at('days'), table = at('skyline-table');
        const state = { currency: null, earnedIn: null, goalOf: null, soldBy: '', sales: null, earnings: null, isTable: false };

        const chosen = () => {
            const { statistics_type: type, storefront, from, to } = Object.fromEntries(new FormData(choice));
            return { period: type === 'overall' ? 'everything' : type, storefront, ...(type === 'custom_date' ? { from, to } : {}) };
        };
        const say = (name, words) => every(`[data-k-say="${name}"]`, (element) => { element.textContent = words || ''; });

        // ---- buttons of a switch that are written from what came: one for every currency, or for every market with a goal
        const choices = (group, options, current, act) => {
            group.hidden = options.length < 2;
            group.querySelectorAll('button').forEach((button) => button.remove());
            group.append(...options.map(({ value, name }) => {
                const button = create('button', '', name);
                button.type = 'button';
                button.setAttribute('aria-pressed', String(value === current));
                button.addEventListener('click', () => {
                    group.querySelectorAll('button').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
                    act(value);
                });
                return button;
            }));
        };

        // ==== the stage
        const stage = page.querySelector('#k-sales');
        const figure = (name) => page.querySelector(`[data-k-figure="${name}"]`);
        const chip = (name) => page.querySelector(`[data-k-change="${name}"]`);
        const sparks = Object.fromEntries([['orders', 'bars', '--p-before'], ['average', 'line', '--p-sand'], ['back', 'hanging', '--p-fall']]
            .map(([name, kind, colour]) => [name, panels.spark(page.querySelector(`[data-k-sparkle="${name}"]`), { kind, colour })]));
        const block = () => state.sales.sales.find(({ currency }) => currency === state.currency) || state.sales.sales[0];
        const isAll = () => state.soldBy === '';
        const nothing = () => state.sales.orders.series.map((value) => (value === null ? null : 0));
        const linesOf = (given) => {
            const values = (isAll() ? given.series : given[state.soldBy]) || nothing();
            return isAll()
                ? { values, back: given.back_series || [], before: given.series_before || [], backBefore: given.back_series_before || [] }
                : { values: values.map((value, index) => (state.sales.orders.series[index] === null ? null : value)), back: [], before: [], backBefore: [] };
        };

        // The level across a column and the share beside a figure are both of this amount, so it stands beside the name of its days.
        const beforeOf = ({ from, to, isWhole }, sold, words) => {
            const { before, before_marks: marks } = state.sales.period;
            if (!before || !isAll()) return before;
            const days = isWhole || !marks?.[from] ? before : from === to ? marks[from] : `${marks[from]} – ${marks[Math.min(to, marks.length - 1)]}`;
            return `${days}: ${words}`;
        };
        const showFigures = (range) => {
            const { orders } = state.sales, given = block(), written = like(given.text, given.decimals), lines = linesOf(given);
            const inside = (series) => sum((series || []).slice(range.from, range.to + 1));
            const isAsCounted = range.isWhole && isAll();
            const sold = isAsCounted ? given.value : inside(lines.values), soldBefore = isAsCounted ? given.before : inside(lines.before);
            count(figure('sales'), sold, isAsCounted ? given.text : written(sold));
            say('before', beforeOf(range, soldBefore, isAsCounted ? given.before_text : written(soldBefore)));
            change(chip('sales'), !isAll() ? null : isAsCounted ? given.change : percentOf(sold, soldBefore));

            const placed = range.isWhole ? orders.value : inside(orders.series), placedBefore = range.isWhole ? orders.before : inside(orders.series_before);
            count(figure('orders'), placed, amount(placed, 0));
            change(chip('orders'), range.isWhole ? orders.change : percentOf(placed, placedBefore));

            const [paid, paidBefore] = [given.paid_series, given.paid_series_before].map(inside), all = [given.series, given.series_before].map(inside);
            const average = range.isWhole ? given.average : paid ? all[0] / paid : 0, averageBefore = range.isWhole ? given.average_before : paidBefore ? all[1] / paidBefore : 0;
            count(figure('average'), average, range.isWhole && given.average_text ? given.average_text : written(average || 0));
            change(chip('average'), percentOf(average, averageBefore));

            const back = range.isWhole ? given.back : inside(given.back_series), backBefore = range.isWhole ? given.back_before : inside(given.back_series_before);
            count(figure('back'), back, range.isWhole && given.back_text ? given.back_text : written(back || 0));
            change(chip('back'), percentOf(back, backBefore), { isLessBetter: true });
            if (range.by === 'hand') light(stage, .5);
        };
        const sky = panels.skyline(at('skyline'), { onRange: showFigures });

        const showTable = () => {
            const { period, orders } = state.sales, given = block(), written = like(given.text, given.decimals), lines = linesOf(given);
            const hasBefore = lines.before.length > 0, hasBack = isAll();
            panels.table(table, {
                caption: `${WORDS.sales} ${period.words}`,
                heads: [WORDS.day, WORDS.sales, ...(hasBack ? [WORDS.back, WORDS.orders] : []), ...(hasBefore ? [WORDS.before] : [])],
                rows: lines.values.flatMap((value, index) => (value === null ? [] : [[
                    period.long_labels[index], written(value),
                    ...(hasBack ? [written(lines.back[index] || 0), amount(orders.series[index] || 0, 0)] : []),
                    ...(hasBefore ? [written(lines.before[index] || 0)] : []),
                ]])),
            });
        };

        const showStage = () => {
            const { period, orders } = state.sales, given = block(), lines = linesOf(given);
            const hasSold = (series) => (series || []).some((value) => value > 0);
            // A period before in which nothing was sold is no ground to stand on: the whole width belongs to the one that is asked for.
            if (!hasSold(lines.before) && !hasSold(lines.backBefore)) Object.assign(lines, { before: [], backBefore: [] });
            const sellers = page.querySelector('[data-k-sellers]');
            sellers.hidden = !hasSold(given.vendors) && isAll();
            sellers.value = state.soldBy;
            every('[data-k-only="all"]', (part) => { part.hidden = !isAll(); });
            every('[data-k-only="before"]', (part) => { part.hidden = !lines.before.length; });
            at('skyline').querySelector('.k-ghosts')?.remove();
            sky.show({
                name: WORDS.sales, backName: WORDS.back, ordersName: WORDS.orders, words: period.words,
                labels: period.labels, marks: period.marks, longLabels: period.long_labels, ...lines, orders: isAll() ? orders.series : [],
                beforeLabels: period.before_labels, beforeMarks: period.before_marks, beforeLongLabels: period.before_long_labels, ordersBefore: orders.series_before,
                written: like(given.text, given.decimals),
            });
            sparks.orders(orders.series.filter((value) => value !== null));
            sparks.average((given.series || []).flatMap((value, index) => (given.paid_series?.[index] ? [value / given.paid_series[index]] : [])));
            sparks.back((given.back_series || []).filter((value) => value !== null));
            showTable();
        };

        page.querySelector('[data-k-sellers]').addEventListener('change', ({ target }) => {
            state.soldBy = target.value;
            showStage();
        });
        at('compare').addEventListener('change', (event) => sky.compare(event.target.checked));
        at('table').addEventListener('click', ({ currentTarget: button }) => {
            state.isTable = !state.isTable;
            table.hidden = !state.isTable;
            at('skyline').hidden = state.isTable;
            const words = state.isTable ? WORDS.chart : WORDS.table;
            button.setAttribute('aria-pressed', String(state.isTable));
            button.setAttribute('aria-label', words);
            button.dataset.kTip = words;
        });

        // ==== when people order, where the orders are and where they come from
        const showStages = (stages, period) => {
            const query = new URLSearchParams(period === 'everything' ? {} : { date_type: period, ...(({ from, to }) => ({ ...(from ? { from, to } : {}) }))(chosen()) }).toString();
            stages.forEach(({ key, orders, href }) => every(`[data-k-stage="${key}"]`, (counted) => {
                count(counted, orders, amount(orders, 0));
                counted.closest('.k-road__stop')?.classList.toggle('is-empty', orders === 0);
                if (href) counted.closest('a').href = query ? `${href}?${query}` : href;
            }));
            page.querySelector('[data-k-road]')?.kRoad?.again();
        };
        const showSources = (sources) => {
            const host = fresh(at('sources')), all = sum(sources.map(({ orders }) => orders));
            const written = sources.map(({ label, orders }) => ({ name: label, value: orders, written: amount(orders, 0), note: `${WORDS.orders}: ${amount(orders, 0)}` }));
            if (!all) return host.replaceChildren(create('p', 'k-note', WORDS.nothing));
            if (written.length === 2 && written.every(({ value }) => value)) return panels.linked(host, written);
            return panels.ring(host, { parts: written, whole: { name: WORDS.total, written: amount(all, 0), note: WORDS.orders } });
        };

        // ==== the goal of the month
        const goalSky = panels.goal(at('goal-sky'));
        const showGoal = (goals) => {
            const goal = goals.find(({ market }) => market === state.goalOf) || goals.find(({ market }) => market === chosen().storefront) || goals[0];
            at('goal-shown').hidden = !goal;
            at('goal-none').hidden = !!goal;
            choices(page.querySelector('[data-k-goals]'), goals.map(({ market, name }) => ({ value: market, name })), goal?.market, (market) => { state.goalOf = market; showGoal(goals); });
            if (!goal) return;
            const field = (name) => page.querySelector(`[data-k-goal="${name}"]`), daysPassed = goal.days_in_all - goal.days_left;
            goalSky(goal.percent / 100, { daysInAll: goal.days_in_all, dayNow: daysPassed });
            const passed = (daysPassed / goal.days_in_all) * 100, isReached = goal.percent >= 100, ahead = goal.percent - passed;
            const pace = isReached ? 'reached' : ahead > 2 ? 'ahead' : ahead < -2 ? 'behind' : 'on_plan';
            field('pace').className = `k-badge k-badge--${{ reached: 'success', ahead: 'success', behind: 'warning', on_plan: 'neutral' }[pace]}`;
            field('pace').textContent = WORDS[pace];
            field('passed').textContent = `${WORDS.month_passed}: ${amount(passed, 0)}%`;
            count(field('percent'), goal.percent, `${amount(goal.percent, 0)}%`);
            field('of').textContent = goal.goal_text;
            field('reached').textContent = goal.reached_text;
            field('needed').textContent = goal.needed_a_day_text || '–';
            field('days').textContent = amount(goal.days_left, 0);
        };
        const form = at('goal-form');
        const openForm = (isOpen) => {
            form.hidden = !isOpen;
            at('goal').classList.toggle('is-asking', isOpen);
            at('goal-edit').setAttribute('aria-expanded', String(isOpen));
            if (!isOpen) return at('goal-edit').focus();
            const { goals } = state.sales || { goals: [] }, market = form.elements.storefront;
            if (market.tagName === 'SELECT') market.value = state.goalOf || chosen().storefront || goals[0]?.market || market.options[0].value;
            const fill = () => { form.elements.goal.value = goals.find((goal) => goal.market === market.value)?.goal ?? ''; };
            market.onchange = fill;
            fill();
            return form.elements.goal.focus();
        };
        if (form) {
            [at('goal-edit'), at('goal-first')].forEach((button) => button?.addEventListener('click', () => openForm(form.hidden)));
            at('goal-close').addEventListener('click', () => openForm(false));
            form.addEventListener('keydown', (event) => { if (event.key === 'Escape') openForm(false); });
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const refused = form.querySelector('.k-goal__refused'), button = form.querySelector('[type="submit"]');
                refused.hidden = true;
                button.disabled = true;
                try {
                    const { goals, message } = await ask(form.action, { body: new FormData(form) });
                    state.sales.goals = goals;
                    state.goalOf = form.elements.storefront.value;
                    showGoal(goals);
                    openForm(false);
                    window.Kohl?.toast({ title: message, tone: 'success' });
                } catch ({ said }) {
                    refused.textContent = Object.values(said?.errors || {}).flat()[0] || said?.message || WORDS.failed;
                    refused.hidden = false;
                } finally {
                    button.disabled = false;
                }
            });
        }

        // ==== what was sold
        const tile = ({ name, image, href, units, amount: sold, stock, series }, index) => {
            const link = create('a', `k-tile k-tile--${index + 1}`), picture = create('img'), words = create('span', 'k-tile__words'), line = create('span', 'k-tile__line');
            link.href = href;
            link.dataset.kTip = name;
            link.dataset.kTipNote = [sold, `${WORDS.sold}: ${amount(units, 0)}`, ...(stock === null ? [] : [`${WORDS.inStock}: ${amount(stock, 0)}`])].join('\n');
            Object.assign(picture, { src: image, alt: '', loading: 'lazy', decoding: 'async' });
            const counted = create('span', 'k-tile__sold', `${WORDS.sold}: `);
            counted.append(create('b', 'k-num', amount(units, 0)));
            line.append(counted, create('i', 'k-tile__spark'));
            words.append(create('b', 'k-tile__name', name), line, create('span', 'k-tile__money', sold));
            link.append(picture, words);
            return [link, () => panels.spark(line.lastChild, { kind: 'bars', colour: '--p-sand' })((series || []).filter((value) => value !== null))];
        };
        const showGoods = ({ period, products, units, categories, stock }) => {
            say('period', period.words);
            const best = at('best'), tiles = products.slice(0, 6).map(tile);
            best.dataset.kTiles = tiles.length;
            best.replaceChildren(...(tiles.length ? tiles.map(([link]) => link) : [create('p', 'k-note', WORDS.nothing)]));
            tiles.forEach(([, draw]) => draw());

            count(figure('units'), units, amount(units, 0));
            const niches = at('niches'), most = Math.max(...categories.map(({ share }) => share), 1);
            niches.style.setProperty('--k-niches', Math.max(1, categories.length));
            niches.replaceChildren(...categories.map(({ id, name, units: sold, share, image }, index) => {
                const niche = create('li', `k-niche${id === null || id === undefined ? ' is-rest' : ''}`), arch = create('span', 'k-niche__arch');
                niche.style.setProperty('--k-share', share / most);
                niche.style.setProperty('--k-turn', index);
                niche.dataset.kTip = name;
                niche.dataset.kTipNote = `${WORDS.unitsSold}: ${amount(sold, 0)}`;
                if (image) arch.append(Object.assign(create('img'), { src: image, alt: '', loading: 'lazy' }));
                niche.append(create('b', 'k-niche__value k-num', `${amount(share, share < 10 ? 1 : 0)}%`), arch, create('span', 'k-niche__name', name));
                return niche;
            }));
            panels.whenSeen(niches, () => niches.classList.remove('is-waiting'));

            every('[data-k-stock]', (line) => {
                const counted = stock?.[line.dataset.kStock] || 0;
                line.hidden = counted === 0;
                line.querySelector('.k-attention__count').textContent = amount(counted, 0);
            });
            if (!at('shelf-part')) return;
            at('shelf-part').hidden = !stock;
            if (stock) panels.shelf(fresh(at('shelf')), {
                groups: [['full', stock.plenty, WORDS.full], ['low', stock.low, WORDS.low], ['gone', stock.sold_out, WORDS.gone]],
                each: (holds) => say('bottle', WORDS.bottle.replace(':count', amount(holds, 0))),
            });
        };

        // ==== what the platform earned
        const showEarnings = ({ earnings }) => {
            state.earnings = earnings;
            const given = earnings.find(({ currency }) => currency === state.earnedIn) || earnings.find(({ currency }) => currency === state.currency) || earnings[0];
            choices(page.querySelector('[data-k-currencies="earned"]'), earnings.map(({ currency }) => ({ value: currency, name: currency })), given?.currency, (currency) => { state.earnedIn = currency; showEarnings({ earnings }); });
            change(chip('earned'), given?.change ?? null);
            const host = at('earned');
            if (!given?.parts?.some(({ value }) => value)) return host.replaceChildren(create('p', 'k-note', WORDS.nothing));
            return panels.falls(host, {
                parts: given.parts.map(({ label, value, text, taken_away: isTakenAway }) => ({ name: label, value, written: isTakenAway && value ? `−${text}` : text, isTakenAway })),
                whole: { name: WORDS.total, value: given.value, written: given.text },
            });
        };

        const showSales = (answer) => {
            state.sales = answer;
            const { sales, stages, hours, sources, goals, period } = answer;
            state.currency = block().currency;
            choices(page.querySelector('[data-k-currencies="sales"]'), sales.map(({ currency }) => ({ value: currency, name: currency })), state.currency, (currency) => {
                state.currency = currency;
                state.earnedIn = null;
                showStage();
                if (state.earnings) showEarnings({ earnings: state.earnings });
            });
            showStage();
            say('habit', hours.words === period.words ? '' : hours.words);
            panels.heat(fresh(at('hours')), hours);
            showStages(stages, period.type);
            showSources(sources);
            showGoal(goals);
        };

        // ==== asking: every part waits by itself, and one that gets no answer says so and offers to ask again
        let asked = 0;
        const fails = (part, again) => {
            part.classList.add('has-failed');
            const box = create('div', 'k-failed'), button = create('button', 'k-btn k-btn--secondary', WORDS.retry);
            button.type = 'button';
            button.addEventListener('click', again);
            box.append(create('p', '', WORDS.failed), button);
            part.append(box);
        };
        const load = async (name, show, turn, query) => {
            const parts = [...page.querySelectorAll(`[data-k-from="${name}"]`)];
            parts.forEach((part) => waits(part, true));
            try {
                const answer = await ask(`${page.dataset[`${name}Url`]}?${query}`);
                if (turn !== asked) return;
                parts.forEach((part) => { part.classList.remove('has-failed'); part.querySelector(':scope > .k-failed')?.remove(); });
                show(answer);
            } catch (error) {
                if (turn !== asked) return;
                parts.forEach((part) => { part.querySelector(':scope > .k-failed')?.remove(); fails(part, () => load(name, show, turn, query)); });
            } finally {
                if (turn === asked) parts.forEach((part) => waits(part, false));
            }
        };
        const loadAll = () => {
            asked++;
            const query = new URLSearchParams(Object.entries(chosen()).filter(([, value]) => value)).toString();
            [['sales', showSales], ['goods', showGoods], ['earnings', showEarnings]].forEach(([name, show]) => load(name, show, asked, query));
        };
        // Up to twenty stand there one by one; of more, each stands for the smallest round number that still lets them all in.
        const comes = (crowd, many) => {
            let each = 1;
            for (const step of [2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000, 20000, 50000]) if (many / each > 20) each = step;
            crowd.style.setProperty('--k-many', many > 0 ? Math.max(1, Math.round(many / each)) : 0);
            const said = crowd.querySelector('[data-k-each]');
            said.hidden = each === 1;
            said.textContent = said.dataset.kEach.replace(':count', amount(each, 0));
        };
        every('[data-k-crowd]', (crowd) => comes(crowd, Number(crowd.querySelector('[data-k-total]').textContent.replace(/\D/g, ''))));
        const remember = async () => {
            const { counts } = await ask(page.dataset.countsUrl, { body: new FormData(choice) });
            every('[data-k-total]', (counted) => count(counted, counts[counted.dataset.kTotal], amount(counts[counted.dataset.kTotal], 0)));
            every('[data-k-crowd]', (crowd) => comes(crowd, counts[crowd.dataset.kCrowd]));
        };

        const isCustom = () => choice.elements.statistics_type.value === 'custom_date';
        const renew = () => {
            sweep(stage);
            loadAll();
            remember().catch(() => {});
        };
        choice.addEventListener('change', (event) => {
            if (event.target.name === 'statistics_type') days.hidden = !isCustom();
            if (event.target.type === 'date' || (event.target.name === 'statistics_type' && isCustom())) return;
            state.goalOf = null;
            renew();
        });
        choice.addEventListener('submit', (event) => { event.preventDefault(); renew(); });
        loadAll();
    };

    onStart('#k-desk', desk);
})();
