// The machine house: the verdict and the lights are read again every quarter of a minute, and the drawings of the rooms take what the server counted.
(() => {
    'use strict';

    const { onStart, skyline, tip, untip, isStill } = window.lavkooPanels;
    const EVERY = 15000, AT_MOST = 120000;

    onStart('[data-pulse-url]', (house) => {
        const at = (name) => house.querySelector(`[data-mon="${name}"]`);
        const say = (name, words, state) => {
            const place = at(name);
            if (!place || words === undefined) return;
            if (place.textContent.trim() !== words) place.textContent = words;
            if (state) place.dataset.state = state;
        };
        const light = (rooms) => house.querySelectorAll('[data-mon-room]').forEach((door) => {
            const state = rooms[door.dataset.monRoom];
            state ? door.dataset.state = state : delete door.dataset.state;
        });
        const show = ({ status, score, said, self, rooms }) => {
            const verdict = house.querySelector('#mon-status');
            verdict.dataset.state = status;
            verdict.querySelector('.k-mr-verdict__score').style.setProperty('--k-score', score ?? 0);
            ['status', 'score', 'coverage'].forEach((name) => say(name, said[name]));
            say('self-collection', said['self-collection'], self.collection_enabled ? 'ok' : 'off');
            say('self-gauges', said['self-gauges'], self.gauges.state);
            say('self-requests', said['self-requests'], self.requests.state);
            light(rooms);
        };

        // A page nobody looks at asks nothing, and a server that does not answer is asked less and less often.
        let pause = EVERY, timer = 0;
        const next = () => { clearTimeout(timer); timer = setTimeout(read, pause); };
        const read = () => {
            if (!house.isConnected) return;
            if (document.hidden) return next();
            fetch(house.dataset.pulseUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
                .then((answer) => answer.ok ? answer.json() : Promise.reject(answer.status))
                .then((pulse) => { pause = EVERY; show(pulse); })
                .catch(() => { pause = Math.min(AT_MOST, pause * 2); at('self-collection')?.setAttribute('data-state', 'off'); })
                .finally(next);
        };
        document.addEventListener('visibilitychange', () => { if (!document.hidden) { clearTimeout(timer); read(); } });
        next();
    });

    // In a room only its own storey stands there; the button opens the house. On a phone the open door is brought into view.
    onStart('[data-k-house]', (house) => {
        const button = house.querySelector('[data-mon-rail-toggle]');
        button.addEventListener('click', () => button.setAttribute('aria-expanded', String(house.classList.toggle('is-open'))));
        const door = house.querySelector('[aria-current="page"]'), storey = door?.closest('.k-house__storey');
        if (storey && storey.scrollWidth > storey.clientWidth) storey.scrollLeft += door.getBoundingClientRect().left - storey.getBoundingClientRect().left - (storey.clientWidth - door.offsetWidth) / 2;
    });

    // What the server wrote is taken along whole, also where the box shows only a part of it.
    onStart('[data-k-take]', (button) => button.addEventListener('click', async () => {
        const isTaken = await navigator.clipboard?.writeText(button.parentElement.querySelector('pre').textContent).then(() => true, () => false);
        if (isTaken) window.toastMagic?.success(button.dataset.kCopied);
    }));

    // A water line says what stood at the place under the finger; the arrow keys walk along it.
    const tide = (field, { labels, values, heights }) => {
        const isMirrored = getComputedStyle(field).direction === 'rtl', last = values.length - 1;
        const mark = Object.assign(document.createElement('span'), { className: 'k-tide__at', hidden: true });
        let place = last;
        field.append(mark);
        const show = (to) => {
            place = Math.min(last, Math.max(0, to));
            const box = field.getBoundingClientRect(), across = (isMirrored ? last - place : place) / Math.max(last, 1) * box.width;
            mark.hidden = false;
            mark.style.left = `${across}px`;
            tip({ title: values[place] ?? '–', lines: [labels[place]] }, box.left + across, box.top + (heights[place] ?? 50) / 100 * box.height);
        };
        const leave = () => { mark.hidden = true; untip(); };
        field.addEventListener('pointermove', ({ clientX }) => { const box = field.getBoundingClientRect(), share = (clientX - box.left) / box.width; show(Math.round((isMirrored ? 1 - share : share) * last)); });
        field.addEventListener('pointerleave', leave);
        field.addEventListener('blur', leave);
        field.addEventListener('keydown', (event) => {
            const step = { ArrowLeft: isMirrored ? 1 : -1, ArrowRight: isMirrored ? -1 : 1 }[event.key];
            if (step) { event.preventDefault(); show(place + step); }
        });
    };

    onStart('[data-mon-chart]', (field) => {
        const given = JSON.parse(field.dataset.monChart);
        if (given.kind === 'tide') return tide(field, given);
        field.removeAttribute('role');
        skyline(field).show({ ...given, back: given.back.length ? given.back : undefined, written: (value) => new Intl.NumberFormat('en').format(value) });
    });

    // A task under the pointer lights its beads on the clock, and a bead opens its task.
    onStart('.k-dial', (dial) => {
        const beadsOf = (number) => dial.querySelectorAll(`[data-k-bead~="${number}"]`);
        document.querySelectorAll('[data-k-task]').forEach((task) => {
            const light = (isLit) => beadsOf(task.dataset.kTask).forEach((bead) => bead.classList.toggle('is-lit', isLit));
            ['pointerenter', 'focusin'].forEach((name) => task.addEventListener(name, () => light(true)));
            ['pointerleave', 'focusout'].forEach((name) => task.addEventListener(name, () => light(false)));
        });
        dial.addEventListener('click', (event) => {
            const task = document.querySelector(`[data-k-task="${event.target.closest('[data-k-bead]')?.dataset.kBead.split(' ')[0]}"]`);
            if (!task) return;
            event.preventDefault();
            task.closest('details:not([open])')?.setAttribute('open', '');
            task.querySelector('details').open = true;
            task.scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
            task.querySelector('summary').focus({ preventScroll: true });
        });
    });
})();
