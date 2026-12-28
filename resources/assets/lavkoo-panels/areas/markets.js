// The pages of the markets. Without this script every door stands open one under the other, and every link goes where it says.
(() => {
    'use strict';

    const { onStart, isStill } = window.lavkooPanels;

    // One door of the street, or one paper of the desk, is open at a time; the address remembers which.
    onStart('[data-k-street]', (street) => {
        const doors = [...street.querySelectorAll('[data-k-gate]')];
        const insideOf = (door) => document.querySelector(door.hash);
        const page = street.closest('.content');
        const open = (door) => {
            doors.forEach((one) => {
                const isIt = one === door;
                one.classList.toggle('is-chosen', isIt);
                isIt ? one.setAttribute('aria-current', 'true') : one.removeAttribute('aria-current');
                insideOf(one)?.classList.toggle('is-shown', isIt);
            });
            // A draft begins with the paper that lies open.
            document.querySelectorAll('[data-k-of-the-paper]').forEach((field) => { field.value = door.dataset.kGate.split('.')[field.dataset.kOfThePaper] ?? field.value; });
        };
        const asked = () => doors.find((door) => door.hash === location.hash);

        page.classList.add('has-one-door');
        if (asked()) open(asked());
        street.addEventListener('click', (event) => {
            const door = event.target.closest('[data-k-gate]');
            if (!door) return;
            event.preventDefault();
            open(door);
            history.replaceState(history.state, '', door.hash);
            const inside = insideOf(door);
            if (inside && inside.getBoundingClientRect().top > innerHeight * .72) inside.scrollIntoView({ behavior: isStill() ? 'auto' : 'smooth' });
        });
        addEventListener('hashchange', () => asked() && open(asked()));
    });
})();
