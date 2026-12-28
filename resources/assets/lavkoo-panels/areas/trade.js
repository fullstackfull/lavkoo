// The marketplace desk. Without this script every paper of the tray lies open under the other, and a day is asked for the way the browser asks.
(() => {
    'use strict';

    const { create, isRtl, onStart } = window.lavkooPanels;
    const DAY = { day: 'numeric', month: 'long', year: 'numeric' };

    // The field of the page keeps the day. Over it stands the day in words, or what no day means; who types sees the field itself.
    onStart('input[data-k-day]', (field) => {
        const face = create('span', '');
        const holder = create('span', 'k-dayface');
        face.setAttribute('aria-hidden', 'true');
        field.before(holder);
        holder.append(field, face);
        const tell = () => {
            face.textContent = field.value
                ? new Date(`${field.value}T00:00`).toLocaleDateString(isRtl() ? 'ar-u-nu-latn-ca-gregory' : 'en-GB', DAY)
                : field.dataset.kDay;
            holder.classList.toggle('is-empty', !field.value);
        };
        field.addEventListener('input', tell);
        field.addEventListener('change', tell);
        field.addEventListener('blur', () => { holder.classList.remove('is-typing'); tell(); });
        field.addEventListener('keydown', (event) => holder.classList.toggle('is-typing', /^[0-9]$|^Arrow|^Backspace$|^Delete$/.test(event.key) || holder.classList.contains('is-typing')));
        field.addEventListener('click', () => field.showPicker?.());
        field.form?.addEventListener('reset', () => setTimeout(tell));
        tell();
    });

    // A form that came back with a mistake opens again, with what was written in it.
    onStart('[data-k-sent-back]', (drawer) => document.querySelector(`[data-bs-target="#${drawer.id}"]`)?.click());

    // The papers a shop must show stand as names to press. The field under them is what is sent, and takes any other paper by its code.
    onStart('input[data-k-papers]', (field) => {
        const codes = () => field.value.split(',').map((code) => code.trim()).filter(Boolean);
        const names = create('div', 'k-papernames');
        const buttons = Object.entries(JSON.parse(field.dataset.kPapers)).map(([code, name]) => {
            const button = create('button', '', name);
            button.type = 'button';
            button.addEventListener('click', () => {
                const chosen = codes();
                field.value = (chosen.includes(code) ? chosen.filter((other) => other !== code) : [...chosen, code]).join(', ');
                tell();
            });
            names.append(button);
            return [code, button];
        });
        const tell = () => buttons.forEach(([code, button]) => button.setAttribute('aria-pressed', String(codes().includes(code))));
        field.addEventListener('input', tell);
        field.before(names);
        tell();
    });

    onStart('[data-k-tray]', (tray) => {
        const tabs = [...tray.querySelectorAll('[role="tab"]')];
        const paperOf = (tab) => document.getElementById(tab.getAttribute('aria-controls'));
        const lay = (chosen, focus) => {
            tabs.forEach((tab) => {
                const isChosen = tab === chosen;
                tab.setAttribute('aria-selected', String(isChosen));
                tab.tabIndex = isChosen ? 0 : -1;
                paperOf(tab).hidden = !isChosen;
            });
            if (focus) chosen.focus();
            const pile = chosen.closest('ol');
            if (pile.scrollWidth > pile.clientWidth) chosen.scrollIntoView({ block: 'nearest', inline: 'center' });
        };
        tabs.forEach((tab, place) => {
            tab.addEventListener('click', () => lay(tab));
            tab.addEventListener('keydown', (event) => {
                const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
                if (!step) return;
                event.preventDefault();
                lay(tabs[(place + step + tabs.length) % tabs.length], true);
            });
        });
        lay(tabs.find((tab) => `#${tab.getAttribute('aria-controls')}` === location.hash) || tabs[0]);
    });
})();
