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

    onStart('[data-k-hanging]', hanging);
    onStart('[data-k-place]', emptyPlace);
    onStart('[data-k-blueprint]', blueprint);
    onStart('[data-k-copy]', copies);
    onStart('.k-plan--choose, .k-plan--window, .k-plan--guide', plan);
    onStart('#banner-goes-to', leadsTo);
    onStart('[data-k-markets]', markets);
})();
