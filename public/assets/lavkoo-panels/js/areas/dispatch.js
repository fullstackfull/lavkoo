// The pages of who ships for whom: several choices found by their names, conditions that are asked one by one, and the companies of a rule.
(() => {
    'use strict';

    const { ask, create, onStart } = window.lavkooPanels;
    const changed = (host) => host.dispatchEvent(new Event('change', { bubbles: true }));

    const tokens = (host) => {
        const { kTokens: address, name, none, away } = host.dataset;
        const chosen = host.querySelector('ul'), words = host.querySelector(':scope > input');
        const list = create('ul', 'k-tokens__list');
        let found = [], at = 0, asked = 0, waits = 0;

        list.hidden = true;
        list.setAttribute('role', 'listbox');
        words.setAttribute('role', 'combobox');
        words.setAttribute('aria-expanded', 'false');
        words.after(list);

        const shut = () => { list.hidden = true; words.setAttribute('aria-expanded', 'false'); };
        const settle = () => { if ('one' in host.dataset) words.hidden = chosen.children.length > 0; };
        const dress = (token) => {
            const button = create('button', '', '×');
            button.type = 'button';
            button.setAttribute('aria-label', `${away}: ${token.textContent.trim()}`);
            button.addEventListener('click', () => { token.remove(); settle(); changed(host); words.focus(); });
            token.append(button);
        };
        const take = ({ id, name: label }) => {
            words.value = '';
            shut();
            if ([...chosen.querySelectorAll('input')].some((field) => field.value === String(id))) return;
            const token = create('li'), field = create('input');
            Object.assign(field, { type: 'hidden', name, value: id });
            token.append(field, create('span', '', label));
            chosen.append(token);
            dress(token);
            settle();
            changed(host);
        };
        const mark = (next) => { at = next; [...list.children].forEach((row, place) => row.setAttribute('aria-selected', String(place === at))); };
        const offer = async () => {
            if (!address) return;
            const mine = ++asked;
            const answer = await ask(`${address}&q=${encodeURIComponent(words.value.trim())}`).catch(() => []);
            if (mine !== asked || document.activeElement !== words) return;
            found = answer;
            list.replaceChildren(...(found.length ? found.map((one) => {
                const row = create('li', '', one.name);
                row.setAttribute('role', 'option');
                row.addEventListener('mousedown', (event) => { event.preventDefault(); take(one); });
                return row;
            }) : [create('li', 'is-none', none)]));
            list.hidden = false;
            words.setAttribute('aria-expanded', 'true');
            if (found.length) mark(0);
        };

        words.addEventListener('focus', offer);
        words.addEventListener('input', () => { clearTimeout(waits); waits = setTimeout(offer, 200); });
        words.addEventListener('blur', () => { if (!address && words.value.trim()) take({ id: words.value.trim(), name: words.value.trim() }); shut(); });
        words.addEventListener('keydown', (event) => {
            const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (event.key === 'Enter') {
                event.preventDefault();
                if (!address && words.value.trim()) take({ id: words.value.trim(), name: words.value.trim() });
                else if (!list.hidden && found[at]) take(found[at]);
            } else if (step && !list.hidden && found.length) {
                event.preventDefault();
                mark((at + step + found.length) % found.length);
            } else if (event.key === 'Escape') shut();
        });
        [...chosen.children].forEach(dress);
        settle();
    };

    onStart('[data-k-tokens]', tokens);

    // A condition stands on the page only once it is asked for, and is sent only then.
    onStart('[data-k-asks]', (group) => {
        const turn = (fact, isAsked) => {
            const line = group.querySelector(`[data-k-ask="${fact}"]`);
            line.hidden = !isAsked;
            line.disabled = !isAsked;
            group.querySelector(`[data-k-adds="${fact}"]`).hidden = isAsked;
            changed(group);
            return line;
        };
        group.addEventListener('click', (event) => {
            const adds = event.target.closest('[data-k-adds]'), takes = event.target.closest('[data-k-unask]');
            if (adds) turn(adds.dataset.kAdds, true).querySelector('input:not([type="hidden"])')?.focus();
            if (takes) turn(takes.closest('[data-k-ask]').dataset.kAsk, false);
        });
    });

    onStart('[data-k-rule]', (form) => {
        const parts = form.querySelectorAll('[data-k-of-kind]');
        const show = () => parts.forEach((part) => { part.hidden = part.dataset.kOfKind !== form.elements.kind.value; });
        form.addEventListener('change', show);
        show();

        const haulers = form.querySelector('[data-k-haulers]');
        form.querySelector('[data-k-hauler-more]').addEventListener('click', () => {
            const next = haulers.children.length, row = haulers.firstElementChild.cloneNode(true);
            row.querySelectorAll('[name]').forEach((field) => {
                field.name = field.name.replace(/^companies\[\d+\]/, `companies[${next}]`);
                if (field.type === 'checkbox') field.checked = false;
                else if (field.name.endsWith('[place]')) field.value = next + 1;
                else if (field.tagName === 'SELECT') field.selectedIndex = field.name.endsWith('[booking]') ? 1 : 0;
                else field.value = '';
            });
            haulers.append(row);
            row.querySelector('select').focus();
            changed(haulers);
        });
    });

    // What was typed is still on the page before this one.
    onStart('[data-k-go-back]', (link) => link.addEventListener('click', (event) => {
        if (history.length > 1) { event.preventDefault(); history.back(); }
    }));
})();
