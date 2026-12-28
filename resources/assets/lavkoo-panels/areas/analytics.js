// The visits of the shop: what a page of the analytics draws and what answers on it.
(() => {
    'use strict';

    const { onStart, skyline, heat, amount, sum } = window.lavkooPanels;

    // A long list shows its first lines until the rest is asked for.
    onStart('[data-k-few]', (list) => {
        list.querySelector('[data-k-few-more]')?.addEventListener('click', ({ currentTarget }) => {
            list.querySelectorAll('tbody > tr[hidden], li[hidden]').forEach((line) => { line.hidden = false; });
            currentTarget.remove();
        });
    });

    // The two days of one's own close like every small window: by Escape and by a press beside them.
    onStart('[data-k-between]', (days) => {
        const [from, to] = days.querySelectorAll('input');
        const inOrder = () => { to.min = from.value; from.max = to.value || from.max; };
        days.addEventListener('change', inOrder);
        inOrder();
        document.addEventListener('pointerdown', ({ target }) => { if (days.open && !days.contains(target)) days.open = false; });
        days.addEventListener('keydown', ({ key }) => {
            if (key !== 'Escape' || !days.open) return;
            days.open = false;
            days.querySelector('summary').focus();
        });
    });

    // The sky of the overview: visits as columns, orders told with them; the part that is chosen says its own sums.
    onStart('[data-k-visits-sky]', (part) => {
        const given = JSON.parse(part.dataset.kVisitsSky), words = JSON.parse(part.dataset.kWords), said = part.querySelector('[data-k-part-said]');
        const sky = skyline(part.querySelector('[data-k-sky-field]'), {
            onRange: ({ from, to, isWhole }) => {
                said.hidden = isWhole;
                said.replaceChildren(...(isWhole ? [] : [[words.visits, given.values], [words.orders, given.orders]]).map(([name, line]) => Object.assign(document.createElement('span'), { textContent: `${name}: ${amount(sum(line.slice(from, to + 1)), 0)}` })));
            },
        });
        sky.show({ ...given, name: words.visits, ordersName: words.orders, words: words.whole, written: (value) => amount(value, 0) });
    });

    // A spring that is asked for shows where its own water runs.
    onStart('[data-k-rivers]', (field) => {
        const ask = (spring) => {
            field.classList.toggle('is-asked', spring !== null);
            field.querySelectorAll('[data-k-spring]').forEach((part) => part.classList.toggle('is-on', part.dataset.kSpring === spring));
        };
        const askedBy = ({ target }) => ask(target.closest('[data-k-spring]')?.dataset.kSpring ?? null);
        field.addEventListener('pointerover', askedBy);
        field.addEventListener('focusin', askedBy);
        field.addEventListener('pointerleave', () => ask(null));
        field.addEventListener('focusout', () => ask(null));
    });

    // The hundred people stand where they are and are told by something else.
    onStart('[data-k-crowd]', (crowd) => {
        const people = [...crowd.querySelectorAll('[data-k-people] > i')], buttons = [...crowd.querySelectorAll('[data-k-by]')], parts = [...crowd.closest('.k-visits__body').querySelectorAll('[data-k-told]')];
        buttons.forEach((button) => button.addEventListener('click', () => {
            buttons.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            parts.forEach((part) => { part.hidden = part.dataset.kTold !== button.dataset.kBy; });
            const shares = JSON.parse(crowd.querySelector(`[data-k-told="${button.dataset.kBy}"]`).dataset.kShares);
            const slices = shares.flatMap((share, index) => Array(share).fill(index + 1));
            people.forEach((person, index) => { person.dataset.kSlice = slices[index] ?? ''; });
        }));
    });

    // The address stands beside its button; where the browser gives no clipboard it is marked, ready to be taken.
    onStart('[data-k-copy]', (button) => {
        const address = button.parentElement.querySelector('input');
        address.addEventListener('focus', () => address.select());
        button.addEventListener('click', async () => {
            address.focus();
            if (!navigator.clipboard) return;
            await navigator.clipboard.writeText(address.value);
            const said = button.textContent;
            button.textContent = address.dataset.kCopied;
            setTimeout(() => { button.textContent = said; }, 1600);
        });
    });

    // The arches of the week are told by the visits or by the orders.
    onStart('[data-k-week]', (week) => {
        const counted = JSON.parse(week.dataset.kWeek), days = JSON.parse(week.dataset.kDays), field = week.querySelector('[data-k-week-field]'), buttons = [...week.querySelectorAll('[data-k-week-of]')];
        if (!field) return;
        const tell = (button) => {
            buttons.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            week.querySelectorAll('[data-k-week-said]').forEach((said) => { said.hidden = said.dataset.kWeekSaid !== button.dataset.kWeekOf; });
            heat(field, { orders: counted[button.dataset.kWeekOf], days, name: button.dataset.kName });
        };
        buttons.forEach((button) => button.addEventListener('click', () => tell(button)));
        tell(buttons[0]);
    });

    // Who is in the shop now: asked again while somebody looks, and drawn anew only when something changed.
    const EVERY = 12000;
    onStart('[data-k-now]', (now) => {
        const state = document.querySelector('[data-k-now-state]'), address = now.closest('[data-live-url]').dataset.liveUrl;
        let last = null, clock = null;
        const say = (isFresh) => {
            state.classList.toggle('is-stale', !isFresh);
            state.lastElementChild.textContent = isFresh ? now.dataset.kFresh : now.dataset.kFailed;
        };
        const ask = async () => {
            clearTimeout(clock);
            if (!now.isConnected || document.hidden) return;
            try {
                const answer = await fetch(address, { headers: { Accept: 'application/json' } });
                if (!answer.ok) throw new Error(String(answer.status));
                const { drawn, total_events: events, events: [newest] } = await answer.json();
                if (drawn && drawn !== last) {
                    const at = now.querySelector('.k-just__list')?.scrollTop ?? 0, before = now.dataset.kNewest;
                    now.innerHTML = drawn;
                    now.querySelector('.k-just__list')?.scrollTo(0, at);
                    now.dataset.kNewest = `${newest?.occurred_at}/${events}`;
                    now.classList.remove('is-beating');
                    if (newest && before && before !== now.dataset.kNewest) requestAnimationFrame(() => now.classList.add('is-beating'));
                    last = drawn;
                }
                say(true);
            } catch {
                say(false);
            }
            clock = setTimeout(ask, EVERY);
        };
        document.addEventListener('visibilitychange', ask);
        clock = setTimeout(ask, EVERY);
    });
})();
