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
        const place = `k-climb ${location.pathname}`;
        const left = () => steps.find((step) => step.hash === sessionStorage.getItem(place));

        stair.parentElement.classList.add('has-one-step');
        open(asked() ?? steps.find((step) => step.classList.contains('is-asked')) ?? left() ?? steps.find((step) => step.classList.contains('is-chosen')) ?? steps[0]);
        stair.addEventListener('click', (event) => {
            const step = event.target.closest('a');
            if (!step) return;
            event.preventDefault();
            open(step);
            history.replaceState(history.state, '', step.hash);
            sessionStorage.setItem(place, step.hash);
        });
        addEventListener('hashchange', () => asked() && open(asked()));
        const chosen = steps.find((step) => step.classList.contains('is-chosen'));
        if (stair.scrollWidth > stair.clientWidth) stair.scrollLeft += chosen.getBoundingClientRect().left - stair.getBoundingClientRect().left - stair.clientWidth / 3;
    });

    // Finds one of our products by its name or code. What comes back is written as text, never as markup; the number can always be typed.
    onStart('[data-product-picker]', (picker) => {
        const search = picker.querySelector('[data-product-search]');
        const results = picker.querySelector('[data-product-results]');
        const target = picker.querySelector('[data-product-id]');
        let waiting = null;

        const choiceOf = (product) => {
            const choice = document.createElement('button');
            choice.type = 'button';
            choice.textContent = `#${product.id} ${product.name}${product.code ? ` (${product.code})` : ''}${product.country_tag || ''}`;
            choice.addEventListener('click', () => {
                target.value = product.id;
                search.value = product.name;
                results.replaceChildren();
                target.dispatchEvent(new Event('change', { bubbles: true }));
            });
            return choice;
        };
        search.addEventListener('input', () => {
            clearTimeout(waiting);
            waiting = setTimeout(async () => {
                const asked = search.value;
                const answer = await fetch(`${picker.dataset.url}?q=${encodeURIComponent(asked)}`, { headers: { Accept: 'application/json' } });
                const products = await answer.json();
                if (asked === search.value) results.replaceChildren(...products.map(choiceOf));
            }, 250);
        });
    });

    // The button at the head of the page opens the empty rule it leads to.
    onStart('[data-k-newrule]', (section) => {
        document.querySelector(`a[href="#${section.id}"]`)?.addEventListener('click', () => { section.querySelector('details').open = true; });
    });
})();
