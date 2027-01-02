// The gateways of paying: the line of a market is dragged, and its numbers are written again; an address is taken along with one press.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;

    onStart('[data-k-line-up]', (line) => {
        const places = () => [...line.querySelectorAll('[data-k-place]')];
        let held = null;
        let from = null;

        line.addEventListener('pointerdown', (event) => {
            const grip = event.target.closest('[data-k-grip]');
            if (!grip || event.button > 0) return;
            event.preventDefault();
            held = grip.closest('li');
            from = [...line.children].indexOf(held);
            held.classList.add('is-held');
            line.setPointerCapture(event.pointerId);
        });
        line.addEventListener('pointermove', (event) => {
            if (!held) return;
            const next = [...line.children].find((way) => way !== held && event.clientY < way.getBoundingClientRect().top + way.offsetHeight / 2);
            if ((next ?? null) !== held.nextElementSibling) line.insertBefore(held, next ?? null);
        });
        const letGo = () => {
            if (!held) return;
            held.classList.remove('is-held');
            const moved = [...line.children].indexOf(held) !== from;
            held = null;
            if (!moved) return;
            places().forEach((place, index) => { place.value = index + 1; });
            places()[0].dispatchEvent(new Event('input', { bubbles: true }));
            places()[0].dispatchEvent(new Event('change', { bubbles: true }));
        };
        line.addEventListener('pointerup', letGo);
        line.addEventListener('pointercancel', letGo);
    });

    // A key that only the accounts of one region have is asked for once that region is chosen.
    onStart('[data-k-region]', (region) => {
        const ofARegion = [...region.form.querySelectorAll('[data-k-of-region]')];
        const show = () => ofARegion.forEach((part) => {
            part.hidden = !part.dataset.kOfRegion.split(' ').includes(region.value);
            part.querySelectorAll('input').forEach((input) => { input.disabled = part.hidden; });
        });
        region.addEventListener('change', show);
        show();
    });

    // The piece a gateway's own part writes about its address carries the address on the button itself.
    onStart('[data-k-copy]', (button) => button.addEventListener('click', async () => {
        const isTaken = await navigator.clipboard?.writeText(button.dataset.kCopy).then(() => true, () => false);
        if (isTaken) window.toastMagic?.success(button.dataset.kCopied);
    }));

    onStart('[data-k-copies]', (button) => {
        const word = button.querySelector('span:last-child');
        const says = word.textContent;
        button.addEventListener('click', async () => {
            const address = document.querySelector(button.dataset.kCopies);
            try {
                await navigator.clipboard.writeText(address.value);
            } catch {
                address.select();
                document.execCommand('copy');
            }
            word.textContent = button.dataset.kCopied;
            setTimeout(() => { word.textContent = says; }, 1800);
        });
    });
})();
