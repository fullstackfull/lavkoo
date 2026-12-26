/* Says of a chosen file how well it fits its field. It never refuses and never empties a field: what is refused is refused where it was before, by the form's own
   check and by the server. The figures and the words stand in the page, written by <x-media-guide>. */
(() => {
    if (window.mediaGuide) return;

    const words = () => JSON.parse(document.querySelector('[data-media-guide-words]')?.textContent || '{}');
    const say = (key, fill = {}) => Object.entries(fill).reduce((text, [name, value]) => text.replaceAll(`:${name}`, `\u2066${value}\u2069`), words()[key] || '');
    const specOf = (guide) => JSON.parse(guide.dataset.mediaSpec);
    const make = (tag, className, text) => Object.assign(document.createElement(tag), { className: className || '', textContent: text || '' });
    const size = (width, height) => `${width} × ${height}`;
    const weigh = (bytes) => (bytes >= 1000 * 1024 ? `${+(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

    function shape(width, height) {
        const shared = (one, other) => (other ? shared(other, one % other) : one);
        const by = shared(width, height);

        return Math.max(width, height) / by <= 21 ? `${width / by}:${height / by}` : `${+(width / height).toFixed(2)}:1`;
    }

    /* The guide of a field stands in the same box as the field; the nearest box that holds one wins, and of several the one with the field's own purpose. */
    function guideOf(input) {
        // A box of many pictures makes its fields itself, so the purpose stands on the box.
        const purpose = input.closest('[data-picture]')?.dataset.picture;
        for (let box = input.parentElement; box && box !== document.body; box = box.parentElement) {
            const guides = [...box.querySelectorAll('[data-media-guide]')].filter((guide) => !guide.hidden);
            if (guides.length) return guides.find((guide) => guide.dataset.mediaGuide === purpose) || guides[0];
        }

        return null;
    }

    const loaded = (element, event, address) => new Promise((resolve, reject) => {
        element.addEventListener(event, () => resolve(element), { once: true });
        element.addEventListener('error', reject, { once: true });
        element.src = address;
    });

    async function measure(kind, address) {
        if (kind === 'film') {
            const film = await loaded(Object.assign(document.createElement('video'), { muted: true, preload: 'metadata', playsInline: true }), 'loadedmetadata', address);
            return { element: film, width: film.videoWidth, height: film.videoHeight, seconds: film.duration };
        }
        const picture = await loaded(new Image(), 'load', address);
        picture.alt = '';

        return { element: picture, width: picture.naturalWidth, height: picture.naturalHeight };
    }

    function remarks(spec, file, drawn, kind) {
        const said = [];
        const of = (key) => (kind === 'film' ? key.replace('picture_', 'film_') : key);
        const { bytes, extension } = file;
        if (extension && !spec.formats.includes(extension)) said.push(['refused', say('format_is_not_taken', { formats: spec.formats.filter((one) => one !== 'jpeg' || !spec.formats.includes('jpg')).join(', ').toUpperCase() })]);
        if (bytes && bytes > spec.largest_kb * 1024) said.push(['refused', say('file_is_over_the_limit', { weight: weigh(bytes), largest: weigh(spec.largest_kb * 1024) })]);
        if (drawn?.width && spec.width) {
            const [here, there] = [drawn.width / drawn.height, spec.width / spec.height];
            if (drawn.width < spec.least_width || drawn.height < spec.least_height) said.push(['warn', say(of('picture_is_small'), { size: size(drawn.width, drawn.height), least: size(spec.least_width, spec.least_height) })]);
            if (!spec.free_shape && Math.abs(here / there - 1) > 0.04) said.push(['warn', say(of(spec.fit === 'contain' ? 'picture_shape_leaves_room' : 'picture_shape_is_cut'), { ratio: shape(drawn.width, drawn.height), wanted: spec.ratio })]);
            if (bytes && ['jpg', 'jpeg', 'webp'].includes(extension) && drawn.width * drawn.height > 90000 && bytes / (drawn.width * drawn.height) < (extension === 'webp' ? 0.012 : 0.03)) said.push(['warn', say('picture_was_squeezed')]);
        }
        if (bytes && spec.aim_kb && bytes > spec.aim_kb * 1024 * 2 && bytes <= spec.largest_kb * 1024) said.push(['warn', say(of('picture_is_heavy'), { weight: weigh(bytes), aim: weigh(spec.aim_kb * 1024) })]);
        if (spec.seconds && Number.isFinite(drawn?.seconds) && drawn.seconds > spec.seconds * 1.25) said.push(['warn', say('film_is_long', { seconds: Math.round(drawn.seconds), wanted: spec.seconds })]);
        if (spec.transparent === 'needed' && ['jpg', 'jpeg'].includes(extension)) said.push(['warn', say('picture_has_no_transparency')]);

        return said.length ? said : [['good', say(drawn ? of('picture_judged_good') : 'file_judged_good')]];
    }

    function frame(spec, drawn, kind) {
        const whole = spec.fit === 'contain' || spec.free_shape;
        const box = make('span', `media-guide__frame${whole ? ' is-whole' : ''}`);
        box.style.aspectRatio = spec.free_shape || !spec.width ? `${drawn.width} / ${drawn.height}` : `${spec.width} / ${spec.height}`;
        box.append(drawn.element);
        if (spec.safe && !whole) {
            const [across, down] = spec.safe.map((part) => (100 - part) / 2);
            const line = make('i');
            line.style.inset = `${down}% ${across}%`;
            box.append(line);
        }
        const figure = make('figure');
        figure.append(box, make('figcaption', '', say(spec.safe && !whole ? (kind === 'film' ? 'film_seen_after_the_cut' : 'preview_of_the_cut') : (kind === 'film' ? 'film_as_it_is_seen' : 'preview_of_the_picture'))));

        return figure;
    }

    async function judged(spec, file, address) {
        const one = make('div', 'media-guide__one');
        const words = make('div');
        const list = make('ul');
        let drawn = null;
        let unread = false;
        const kind = /^(mp4|webm|mov|mkv|avi|wmv|flv|mpeg|mpg|m4v|3gp|ogv)$/.test(file.extension) ? 'film' : spec.kind;
        if (kind !== 'file' && (!file.extension || spec.formats.includes(file.extension) || kind === 'picture')) {
            drawn = await measure(kind, address).catch(() => null);
            unread = !drawn && (kind === 'picture' || !!spec.seconds);
        }
        const facts = [drawn && size(drawn.width, drawn.height), Number.isFinite(drawn?.seconds) && `${Math.floor(drawn.seconds / 60)}:${String(Math.round(drawn.seconds % 60)).padStart(2, '0')}`, file.bytes && weigh(file.bytes)].filter(Boolean).join(' · ');
        words.append(Object.assign(make('p', 'media-guide__name', [file.name, facts].filter(Boolean).join(' · ')), { dir: 'auto' }), list);
        (unread ? [['warn', say(kind === 'film' ? 'film_cannot_be_played_here' : 'file_is_not_a_picture_we_can_read')]] : remarks(spec, file, drawn, kind)).forEach(([weight, text]) => list.append(make('li', `is-${weight}`, text)));
        if (drawn) one.append(frame(spec, drawn, kind));
        one.append(words);

        return one;
    }

    async function show(guide, asked) {
        const said = guide.querySelector('.media-guide__said');
        const turn = (guide.mediaTurn = (guide.mediaTurn || 0) + 1);
        const ones = await Promise.all(asked);
        if (turn === guide.mediaTurn) said.replaceChildren(...ones);
    }

    function files(guide, chosen) {
        const spec = specOf(guide);
        (guide.mediaAddresses || []).forEach((address) => URL.revokeObjectURL(address));
        guide.mediaAddresses = chosen.map((file) => URL.createObjectURL(file));
        return show(guide, chosen.slice(0, 6).map((file, index) => judged(spec, { name: file.name, bytes: file.size, extension: (file.name.split('.').pop() || '').toLowerCase() }, guide.mediaAddresses[index])));
    }

    const chosenIn = (input) => {
        const guide = guideOf(input);
        if (guide) files(guide, [...input.files]);
    };

    const describe = (input) => {
        const guide = guideOf(input);
        if (!guide) return;
        guide.id ||= `media-guide-${Math.random().toString(36).slice(2, 9)}`;
        const known = (input.getAttribute('aria-describedby') || '').split(' ').filter((id) => id && !id.startsWith('media-guide-'));
        input.setAttribute('aria-describedby', [...known, guide.id].join(' '));
    };

    /* A form whose place depends on another field, as a banner's does, carries one guide for each place and shows the one that is chosen. */
    function follow(chooser) {
        document.querySelectorAll(`[data-media-by="${chooser.id}"] [data-media-when]`).forEach((guide) => { guide.hidden = !guide.dataset.mediaWhen.split('|').includes(chooser.value); });
        document.querySelectorAll('input[type="file"]').forEach((input) => { if (input.files.length) chosenIn(input); });
    }
    const chooserOf = (group) => document.getElementById(group.dataset.mediaBy);

    // Capture, so that it is read before a form's own check empties a field it refuses.
    document.addEventListener('change', (event) => {
        if (event.target.matches?.('input[type="file"]') && event.target.files.length) chosenIn(event.target);
        if (event.target.id && document.querySelector(`[data-media-by="${CSS.escape(event.target.id)}"]`)) follow(event.target);
    }, true);
    document.addEventListener('focusin', (event) => { if (event.target.matches?.('input[type="file"]')) describe(event.target); });
    document.addEventListener('reset', (event) => {
        const form = event.target;
        form.querySelectorAll('input[type="file"]').forEach((input) => guideOf(input)?.querySelector('.media-guide__said').replaceChildren());
        // The fields hold their first values only after this event.
        setTimeout(() => form.querySelectorAll('[data-media-by]').forEach((group) => chooserOf(group) && follow(chooserOf(group))));
    });

    window.mediaGuide = {
        guideOf,
        files,
        /** A picture that is already on the server, as a media library hands one over. */
        address: (guide, url) => (url ? show(guide, [judged(specOf(guide), { name: '', bytes: 0, extension: (url.split('?')[0].split('.').pop() || '').toLowerCase().replace(/^.{6,}$/, '') }, url)]) : guide.querySelector('.media-guide__said').replaceChildren()),
        start: () => {
            document.querySelectorAll('input[type="file"]').forEach(describe);
            document.querySelectorAll('[data-media-by]').forEach((group) => {
                const chooser = chooserOf(group);
                if (!chooser) return;
                follow(chooser);
                // Select2 tells jQuery of a change, and nobody else.
                if (window.jQuery) window.jQuery(chooser).off('change.mediaGuide').on('change.mediaGuide', () => follow(chooser));
            });
        },
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', window.mediaGuide.start) : window.mediaGuide.start();
})();
