// The day of a shop: what it earned stands over what the platform took of it, one currency at a time.
(() => {
    'use strict';

    const panels = window.lavkooPanels;
    const { onStart, skyline, table, amount } = panels;

    // The currency somebody looks at stays when they turn to another period.
    let lookedAt = '';
    onStart('[data-k-earned]', (part) => {
        const { words, period, labels, marks, long, each } = JSON.parse(part.dataset.kEarned);
        const field = part.querySelector('.k-earned__sky'), figures = part.querySelector('.k-earned__table'), money = [...part.querySelectorAll('.k-earned__money button')], turn = part.querySelector('[data-k-as-table]');
        const sky = skyline(field);
        const show = (index) => {
            const { text, decimals, income, commission } = each[index];
            const written = (value) => text.replace(/[\d,]+(?:\.\d+)?/, amount(value, decimals));
            part.classList.toggle('is-empty', !income.some((value) => value) && !commission.some((value) => value));
            field.dataset.kNothing = words.nothing;
            sky.show({
                name: words.income, backName: words.commission, ordersName: '', words: period, labels, marks, longLabels: long,
                values: income, back: commission, orders: [], before: [], backBefore: [], ordersBefore: [], beforeLabels: [], beforeMarks: [], beforeLongLabels: [], written,
            });
            table(figures, {
                caption: period, heads: [words.when, words.income, words.commission],
                rows: income.flatMap((value, place) => (value === null ? [] : [[long[place], written(value), written(commission[place] || 0)]])),
            });
        };
        money.forEach((button) => button.addEventListener('click', () => {
            money.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            lookedAt = button.textContent;
            show(Number(button.value));
        }));
        turn.addEventListener('click', () => {
            const isTable = figures.hidden;
            figures.hidden = !isTable;
            field.hidden = isTable;
            turn.setAttribute('aria-pressed', String(isTable));
        });
        const again = money.find((button) => button.textContent === lookedAt);
        if (again) again.click();
        else show(0);
    });

    // ---- the orders: the next step of one is taken where it is read, on the rail, in its row or on the paper beside the list. The list stays where it is and says at once what the server says now.
    onStart('[data-k-orders]', (page) => {
        const { address, failed, close } = JSON.parse(page.dataset.kMoves);
        const say = (title, tone) => window.Kohl.toast({ title, tone });

        const again = async () => {
            const response = await fetch(location.href);
            if (!response.ok) throw new Error(String(response.status));
            const answer = new DOMParser().parseFromString(await response.text(), 'text/html');
            answer.querySelectorAll('[data-k-stage]').forEach((figure) => {
                const stands = page.querySelector(`[data-k-stage="${figure.dataset.kStage}"]`);
                if (stands && stands.textContent !== figure.textContent) panels.turn(stands, figure.textContent);
            });
            const rail = page.querySelector('[data-k-fresh]'), next = answer.querySelector('[data-k-fresh]');
            if (rail && next && rail.innerHTML !== next.innerHTML) {
                rail.innerHTML = next.innerHTML;
                panels.start(rail);
            }
            page.querySelectorAll('[data-k-row]').forEach((row) => {
                const now = answer.querySelector(`[data-k-row="${row.dataset.kRow}"]`);
                // An order that has left this list stays until the page is asked again, but nothing more can be done with it here.
                row.classList.toggle('has-left', !now);
                if (!now) return row.querySelectorAll('[data-k-move]').forEach((button) => button.remove());
                if (now.dataset.kStatus === row.dataset.kStatus) return;
                row.dataset.kStatus = now.dataset.kStatus;
                ['.k-cell--state', '.k-cell--pay', '.k-cell--do'].forEach((cell) => {
                    const stands = row.querySelector(cell), said = now.querySelector(cell);
                    if (stands && said) stands.innerHTML = said.innerHTML;
                });
                panels.start(row);
            });
        };

        const move = async (button) => {
            const alike = document.querySelectorAll(`[data-k-move][value="${button.value}"]`);
            alike.forEach((one) => { one.disabled = true; });
            const isLetGo = () => alike.forEach((one) => { one.disabled = false; });
            try {
                const answer = await fetch(address, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"], meta[name="_token"]').content },
                    body: JSON.stringify({ id: button.value, order_status: button.dataset.kMove }),
                });
                const said = await answer.json();
                if (!said.status) {
                    say(said.message || failed, 'danger');
                    return isLetGo();
                }
                // Money somebody still has to give back by hand stays on the screen until it is read.
                if (said.refund_is_owed) await window.Swal.fire({ icon: 'warning', text: said.message, confirmButtonText: close });
                else say(said.message, 'success');
                button.classList.add('is-done');
            } catch (error) {
                say(failed, 'danger');
                return isLetGo();
            }
            // The step is taken. What follows only draws it, and says nothing of a step that failed.
            await again().catch(() => {});
            if (panels.side.row()) panels.side.again();
        };
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-k-move]');
            if (button && page.isConnected) move(button);
        });
    });

    // The shelf of an order: a tick helps whoever packs to see what is still missing. It stays in this browser until the tab is closed and is sent nowhere.
    onStart('[data-k-shelf]', (shelf) => {
        const ticks = [...shelf.querySelectorAll('[data-k-found]')];
        const [count, some, all] = ['count', 'some', 'all'].map((part) => shelf.querySelector(`[data-k-found-${part}]`));
        if (!ticks.length || !count) return;
        const drawer = `k-found-${shelf.dataset.kShelf}`;
        const kept = () => { try { return JSON.parse(sessionStorage.getItem(drawer)) || []; } catch (error) { return []; } };
        const show = () => {
            const found = ticks.filter((tick) => tick.checked);
            const isAll = found.length === ticks.length;
            if (count.textContent !== String(found.length)) count.textContent = found.length;
            some.hidden = isAll;
            all.hidden = !isAll;
            shelf.classList.toggle('is-found', isAll);
            return found.map((tick) => tick.value);
        };
        const before = kept();
        ticks.forEach((tick) => { tick.checked = before.includes(tick.value); });
        show();
        shelf.addEventListener('change', (event) => {
            if (!event.target.matches('[data-k-found]')) return;
            const found = show();
            try { sessionStorage.setItem(drawer, JSON.stringify(found)); } catch (error) { /* a browser that keeps nothing still shows the ticks */ }
        });
    });
})();
