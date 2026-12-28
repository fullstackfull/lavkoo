// The pages of the sales channels. Without this script every step lies open one under the other, and every link goes where it says.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;

    // One step of the stair is open at a time; the address remembers which.
    onStart('[data-k-climb]', (stair) => {
        const steps = [...stair.querySelectorAll('a')];
        const landingOf = (step) => document.querySelector(step.hash);
        const open = (chosen) => steps.forEach((step) => {
            const isIt = step === chosen;
            step.classList.toggle('is-chosen', isIt);
            isIt ? step.setAttribute('aria-current', 'step') : step.removeAttribute('aria-current');
            landingOf(step).classList.toggle('is-shown', isIt);
        });
        const asked = () => steps.find((step) => step.hash === location.hash);

        stair.parentElement.classList.add('has-one-step');
        open(asked() ?? steps.find((step) => step.classList.contains('is-chosen')) ?? steps[0]);
        stair.addEventListener('click', (event) => {
            const step = event.target.closest('a');
            if (!step) return;
            event.preventDefault();
            open(step);
            history.replaceState(history.state, '', step.hash);
        });
        addEventListener('hashchange', () => asked() && open(asked()));
        const chosen = steps.find((step) => step.classList.contains('is-chosen'));
        if (stair.scrollWidth > stair.clientWidth) stair.scrollLeft += chosen.getBoundingClientRect().left - stair.getBoundingClientRect().left - stair.clientWidth / 3;
    });
})();
