// The back room: how many wrong tries a door takes and how long it stays shut, drawn as it is typed; addresses and examples that can be taken along.
(() => {
    'use strict';

    const { onStart, create } = window.lavkooPanels;

    onStart('[data-k-wrong-tries]', (form) => {
        const words = form.dataset;
        const spanOf = (seconds) => {
            const whole = Math.round(Number(seconds) || 0);
            const parts = [[Math.floor(whole / 3600), words.kH], [Math.floor((whole % 3600) / 60), words.kMin], [whole % 60, words.kS]];
            return whole === 0 ? words.kNone : parts.filter(([many]) => many).map(([many, unit]) => `${many} ${unit}`).join(' ');
        };
        const show = () => form.querySelectorAll('[data-k-tries]').forEach((road) => {
            const answer = (name) => (name ? form.elements[name]?.value : '');
            const many = Math.max(0, Math.floor(Number(answer(road.dataset.kTries)) || 0));
            const dots = road.querySelector('[data-k-tries-dots]');
            if (dots.childElementCount !== Math.min(many, 12)) dots.replaceChildren(...Array.from({ length: Math.min(many, 12) }, () => create('i')));
            road.querySelector('[data-k-tries-said]').replaceChildren(...(many ? [create('small', '', words.kWrong), create('b', '', String(many))] : [create('b', '', words.kFirst)]));
            road.querySelector('[data-k-tries-shut]').textContent = spanOf(answer(road.dataset.kShut));
            const again = road.querySelector('[data-k-tries-again]');
            if (again) again.textContent = spanOf(answer(road.dataset.kAgain));
        });
        form.addEventListener('input', show);
        form.addEventListener('reset', () => setTimeout(show));
        show();
    });

    // The tables that can be emptied: found by name, counted while they are chosen, and named once more in the question.
    onStart('[data-k-emptying]', (form) => {
        const boxes = [...form.querySelectorAll('[name="tables[]"]')];
        const search = form.querySelector('[data-k-emptying-find]');
        const showsAll = form.querySelector('[data-k-emptying-all]');
        const count = (number) => Number(number).toLocaleString('en');
        const find = () => {
            const asked = search.value.trim().toLowerCase();
            form.querySelectorAll('[data-k-shelf]').forEach((shelf) => {
                const lines = [...shelf.querySelectorAll('[data-k-table]')];
                lines.forEach((line) => {
                    const isChosen = line.querySelector('input').checked;
                    const isAsked = asked === '' ? showsAll.checked || line.dataset.kInIt !== '0' : line.dataset.kTable.toLowerCase().includes(asked);
                    line.hidden = !isChosen && !isAsked;
                });
                shelf.hidden = lines.every((line) => line.hidden);
                if (asked !== '') shelf.open = !shelf.hidden;
            });
            form.querySelector('[data-k-emptying-none]').hidden = [...form.querySelectorAll('[data-k-shelf]')].some((shelf) => !shelf.hidden);
        };
        const say = () => {
            const chosen = boxes.filter((box) => box.checked).map((box) => box.closest('[data-k-table]'));
            const rows = chosen.reduce((sum, line) => sum + Number(line.dataset.kInIt), 0);
            const said = form.querySelector('[data-k-emptying-said]');
            const list = form.querySelector('[data-k-emptying-list]');
            said.textContent = chosen.length ? `${form.dataset.kTables}: ${count(chosen.length)}، ${form.dataset.kRows}: ${count(rows)}`.replace('،', document.documentElement.lang === 'en' ? ',' : '،') : said.dataset.kNone;
            form.classList.toggle('is-choosing', chosen.length > 0);
            const go = form.querySelector('[data-k-emptying-go]');
            if (go) go.disabled = chosen.length === 0;
            list.replaceChildren(...(chosen.length ? chosen.map((line) => {
                const item = create('li');
                item.append(create('b', '', (line.querySelector('span b') || line.querySelector('code')).textContent), create('span', '', count(line.dataset.kInIt)));
                return item;
            }) : [create('li', '', list.dataset.kNone)]));
            form.querySelectorAll('[data-k-shelf]').forEach((shelf) => {
                const many = shelf.querySelectorAll('input:checked').length;
                const mark = shelf.querySelector('[data-k-shelf-chosen]');
                mark.hidden = many === 0;
                mark.textContent = many;
            });
        };
        search.addEventListener('input', find);
        showsAll.addEventListener('change', find);
        search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
        form.addEventListener('change', say);
        form.addEventListener('reset', () => setTimeout(() => { say(); find(); }));
        find();
        say();
    });

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-k-copy]');
        if (!button) return;
        const isTaken = await navigator.clipboard?.writeText(button.dataset.kCopy).then(() => true, () => false);
        if (isTaken) window.toastMagic?.success(button.dataset.kCopied);
    });

    // A picture a part did not bring leaves the drawing behind it, not a torn corner.
    const leave = (picture) => picture.remove();
    document.addEventListener('error', ({ target }) => { if (target.matches?.('img[data-k-if-there]')) leave(target); }, true);
    onStart('img[data-k-if-there]', (picture) => { if (picture.complete && !picture.naturalWidth && picture.loading !== 'lazy') leave(picture); });
})();
