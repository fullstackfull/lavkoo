// The pages of the messages: the clock of the phone, and the message that lands on it once there is something to read.
(() => {
    'use strict';

    const { isStill, onStart } = window.lavkooPanels;

    const clock = (face) => {
        const tell = () => { face.textContent = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }); };
        tell();
        setInterval(tell, 20000);
    };
    /** The bubble falls into its place when its first words or its picture come, and not at every key. */
    const lands = (ring) => {
        const isSaid = () => [...ring.querySelectorAll('[data-k-mirror], [data-k-words]')].some((part) => part.textContent !== '');
        let was = isSaid();
        ring.closest('[data-k-bench]')?.addEventListener('k-bench:shown', () => {
            const is = isSaid();
            if (is && !was && !isStill()) {
                ring.classList.remove('is-fresh');
                void ring.offsetWidth;
                ring.classList.add('is-fresh');
            }
            was = is;
        });
    };

    /** Nothing is sent while a word that is needed is missing: the field is pointed at instead. The checks of the server stay the last word. */
    const needs = (form) => form.addEventListener('click', (event) => {
        if (!event.target.closest('[type="submit"]') || form.checkValidity()) return;
        event.preventDefault();
        event.stopPropagation();
        form.reportValidity();
    }, true);

    onStart('[data-k-needs]', needs);
    onStart('[data-k-clock]', clock);
    onStart('[data-k-ringing]', lands);
})();
