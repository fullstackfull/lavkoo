// The shop's windows: the place that is chosen on the plan gives the picture its shape, and the banner is seen hanging there before it is kept.
(() => {
    'use strict';

    const { create, isStill, onStart, valueOf, whenChanged } = window.lavkooPanels;
    const slug = (place) => place.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    const change = (field) => ['input', 'change'].forEach((name) => field.dispatchEvent(new Event(name, { bubbles: true })));

    // ---- the banner beside its form
    const shapeOfTheGuide = (field) => {
        const guide = [...(field?.closest('.k-field')?.querySelectorAll('[data-media-guide]') || [])].find((one) => !one.hidden);
        const spec = guide && JSON.parse(guide.dataset.mediaSpec);
        return spec?.width ? `${spec.width} / ${spec.height}` : '';
    };
    const hanging = (look) => {
        const bench = look.closest('[data-k-bench]');
        const said = look.querySelector('[data-k-place-said]');
        const says = JSON.parse(said?.dataset.kSays || '{}');
        const phone = look.querySelector('[data-k-phone-picture]');
        const stood = phone?.getAttribute('src') || '';
        const show = () => {
            const place = valueOf('banner_type_select', look);
            look.dataset.place = slug(place);
            look.dataset.layout = valueOf('banner-layout', look);
            if (said) said.textContent = says[place] || '';
            const [wide, small] = ['banner', 'banner-mobile'].map((id) => bench.querySelector(`#${id}`));
            [wide, small].forEach((field) => { const shape = shapeOfTheGuide(field); if (shape) field.closest('.k-drop').style.setProperty('--k-shape', shape); });
            look.style.setProperty('--k-phone-shape', shapeOfTheGuide(small) || '11 / 5');
            // A phone that was given no picture of its own shows the wide one.
            const isTakenAway = bench.querySelector('[name="remove_mobile_image"]')?.checked;
            const own = small?.files?.[0] || (stood && !isTakenAway ? stood : null);
            const wideOne = look.querySelector('[data-k-mirror-picture]');
            if (own instanceof File) {
                if (phone.kShows !== own) { phone.kShows = own; phone.src = URL.createObjectURL(own); }
            } else {
                phone.kShows = null;
                phone.src = own || wideOne?.src || '';
            }
            phone.hidden = !own && wideOne?.hidden !== false;
        };
        // The guides are turned over by a script of their own after the place was chosen.
        bench.addEventListener('k-bench:shown', () => requestAnimationFrame(show));
        requestAnimationFrame(show);
        if (asked && says[asked]) hang(asked);
    };

    // ---- an empty place of the window opens the form for itself
    const hang = (place) => {
        const select = document.getElementById('banner_type_select');
        select.value = place;
        change(select);
    };
    const emptyPlace = (door) => door.addEventListener('click', () => hang(door.dataset.kPlace), { capture: true });

    // ---- the guide: a touched place shows its measures. An address may name the place: #k-place-popup-banner
    const blueprint = (drawing) => {
        const doors = [...drawing.querySelectorAll('[data-k-opens]')];
        const places = [...drawing.querySelectorAll('.k-measure')];
        const open = (id, isTouched) => {
            if (!places.some((place) => place.id === id)) return;
            places.forEach((place) => { place.hidden = place.id !== id; });
            doors.forEach((door) => door.setAttribute('aria-pressed', String(door.dataset.kOpens === id)));
            const place = document.getElementById(id);
            if (isTouched && place.getBoundingClientRect().top > innerHeight * .75) place.scrollIntoView({ behavior: isStill() ? 'auto' : 'smooth', block: 'center' });
        };
        doors.forEach((door) => door.addEventListener('click', () => open(door.dataset.kOpens, true)));
        open(places[0]?.id);
        open(location.hash.slice(1));
    };
    const copies = (button) => button.addEventListener('click', async () => {
        await navigator.clipboard?.writeText(button.dataset.kCopy);
        window.toastMagic?.success(`${button.dataset.kCopied}: ${button.dataset.kCopy}`);
    });
    // The guide sends its reader here with the place already named.
    const asked = new URLSearchParams(location.search).get('for');

    // ---- on a phone the pages lie in a row: the one with the chosen place is pushed into sight
    const plan = (row) => {
        const show = () => {
            const chosen = row.querySelector('input:checked, [aria-current], [aria-pressed="true"]')?.closest('.k-plan__sheet');
            if (chosen && row.scrollWidth > row.clientWidth) row.scrollBy({ left: chosen.getBoundingClientRect().left + chosen.offsetWidth / 2 - row.getBoundingClientRect().left - row.clientWidth / 2 });
        };
        requestAnimationFrame(show);
        document.getElementById('k-maker')?.addEventListener('transitionend', show, { once: true });
    };

    // ---- a place that can lead to one kind of page only offers no other
    const leadsTo = (select) => {
        const group = document.querySelector(`[data-k-choose="${select.id}"]`);
        const note = document.querySelector('[data-k-only-one]');
        const show = () => {
            const open = new Set([...select.options].filter((option) => !option.disabled).map((option) => option.value));
            group.querySelectorAll('input[type="radio"]').forEach((answer) => { answer.disabled = !open.has(answer.value); });
            if (note) note.hidden = open.size > 1;
        };
        whenChanged(select.form, () => setTimeout(show, 0));
    };

    // ---- the markets, touched one by one. The list of the form keeps the answer.
    const markets = (part) => {
        const select = part.querySelector('select[multiple]');
        const chips = create('div', 'k-markets__chips');
        const buttons = [...select.options].map((option) => {
            const chip = create('button', 'k-markets__chip', option.dataset.kSays || option.textContent.trim());
            chip.type = 'button';
            chip.addEventListener('click', () => { option.selected = !option.selected; change(select); });
            return [chip, option];
        });
        chips.append(...buttons.map(([chip]) => chip));
        select.before(chips);
        select.classList.add('k-is-spoken-for');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        const show = () => buttons.forEach(([chip, option]) => chip.setAttribute('aria-pressed', String(option.selected)));
        whenChanged(select, show);
        select.form?.addEventListener('reset', () => setTimeout(show, 90));
    };

    // ---- the carousel of the app: what stands in the window of the phone, and the lines over it
    const turning = (form) => {
        const [strip, reel, dots, said, lines, files] = ['[data-k-strip]', '[data-k-reel]', '[data-k-dots]', '[data-k-turning-text]', '#carousel-texts', '#carousel-images'].map((where) => form.querySelector(where));
        const add = reel.querySelector('.k-reel__add');
        let here = 0;
        const say = () => {
            const texts = [...lines.querySelectorAll('input')].map((line) => line.value.trim()).filter(Boolean);
            said.textContent = form.querySelector('#show_text').checked && texts.length ? texts[here % texts.length] : '';
            form.toggleAttribute('data-off', !form.querySelector('#show_carousel').checked);
        };
        const mark = () => {
            const middle = strip.getBoundingClientRect().left + strip.clientWidth / 2;
            const away = [...strip.children].map((frame) => Math.abs(frame.getBoundingClientRect().left + frame.offsetWidth / 2 - middle));
            here = Math.max(0, away.indexOf(Math.min(...away)));
            [...strip.children].forEach((frame, at) => frame.classList.toggle('is-here', at === here));
            [...dots.children].forEach((dot, at) => dot.classList.toggle('is-here', at === here));
            reel.querySelectorAll('.k-reel__see').forEach((one, at) => one.toggleAttribute('aria-current', at === here));
            say();
        };
        const goTo = (at) => {
            const frame = strip.children[(at + strip.children.length) % strip.children.length];
            if (frame) strip.scrollBy({ left: frame.getBoundingClientRect().left + frame.offsetWidth / 2 - strip.getBoundingClientRect().left - strip.clientWidth / 2, behavior: isStill() ? 'auto' : 'smooth' });
        };
        const count = () => {
            dots.replaceChildren(...[...strip.children].map(() => create('i')));
            form.querySelectorAll('[data-k-turn]').forEach((turn) => { turn.hidden = strip.children.length < 2; });
            mark();
        };
        const lost = (picture) => picture.replaceWith(create('span', '', picture.dataset.kLost));
        reel.querySelectorAll('img[data-k-lost]').forEach((picture) => (picture.complete && !picture.naturalWidth ? lost(picture) : picture.addEventListener('error', () => lost(picture), { once: true })));
        strip.querySelectorAll('img').forEach((picture) => (picture.complete && !picture.naturalWidth ? picture.remove() : picture.addEventListener('error', () => picture.remove(), { once: true })));

        let waits;
        strip.addEventListener('scroll', () => { cancelAnimationFrame(waits); waits = requestAnimationFrame(mark); }, { passive: true });
        form.querySelectorAll('[data-k-turn]').forEach((turn) => turn.addEventListener('click', () => goTo(here + Number(turn.dataset.kTurn))));
        reel.addEventListener('click', (event) => {
            const see = event.target.closest('.k-reel__see');
            if (see) goTo([...reel.querySelectorAll('.k-reel__see')].indexOf(see));
        });

        // The pictures that were chosen stand with the others at once, as they will after saving.
        files.addEventListener('change', () => {
            form.querySelectorAll('[data-k-fresh]').forEach((old) => old.remove());
            [...files.files].forEach((file) => {
                const address = URL.createObjectURL(file);
                const [frame, picture, see] = [create('li'), create('figure', 'k-reel__picture'), create('button', 'k-reel__see')];
                see.type = 'button';
                const shown = () => Object.assign(new Image(), { src: address, alt: '' });
                frame.append(shown());
                see.append(shown(), create('b', '', reel.querySelectorAll('.k-reel__see').length + 1));
                picture.append(see, create('em', '', files.dataset.kNew));
                [frame, picture].forEach((one) => { one.dataset.kFresh = ''; });
                strip.append(frame);
                add.before(picture);
            });
            count();
            if (files.files.length) goTo(strip.children.length - files.files.length);
        });
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach((name) => add.addEventListener(name, (event) => {
            event.preventDefault();
            add.classList.toggle('is-over', name === 'dragenter' || name === 'dragover');
            if (name === 'drop' && event.dataTransfer.files.length) { files.files = event.dataTransfer.files; change(files); }
        }));

        ['input', 'change'].forEach((name) => form.addEventListener(name, say));
        count();
    };
    /** A button that is asked about first: the question stands on it. */
    const asksFirst = (button) => button.addEventListener('click', (event) => {
        if (button.kIsMeant || !window.Swal) return;
        event.preventDefault();
        window.Swal.fire({ title: button.dataset.kAsk, showCancelButton: true, confirmButtonText: button.dataset.kYes, cancelButtonText: button.dataset.kNo, type: 'warning', reverseButtons: true })
            .then((answer) => { if (answer.value) { button.kIsMeant = true; button.click(); } });
    });

    onStart('[data-k-turning]', turning);
    onStart('[data-k-ask]', asksFirst);
    onStart('[data-k-hanging]', hanging);
    onStart('[data-k-place]', emptyPlace);
    onStart('[data-k-blueprint]', blueprint);
    onStart('[data-k-copy]', copies);
    onStart('.k-plan--choose, .k-plan--window, .k-plan--guide', plan);
    onStart('#banner-goes-to', leadsTo);
    onStart('[data-k-markets]', markets);
})();
