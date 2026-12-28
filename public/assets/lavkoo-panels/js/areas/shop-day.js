// The day of a shop: what it earned stands over what the platform took of it, one currency at a time.
(() => {
    'use strict';

    const { onStart, skyline, table, amount } = window.lavkooPanels;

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
})();
