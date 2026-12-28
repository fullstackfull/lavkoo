// The marketplace desk. Without this script every paper of the tray lies open under the other.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;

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
