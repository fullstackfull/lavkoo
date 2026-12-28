/* Says of a chosen file how well it fits its field. It never refuses and never empties a field: what is refused is refused where it was before, by the form's own
   check and by the server. The figures and the words stand in the page, written by <x-media-guide>. */
(() => {
    if (window.mediaGuide) return;

    const CROPS = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp' };
    const LARGEST_SIDE = 4096;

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

    /* ---- the crop: made of the file before it is sent, so the form, its checks and the server take it like any other. The file it was cut from is kept beside it. ---- */
    const crops = new WeakMap();

    function put(input, file) {
        const holder = new DataTransfer();
        holder.items.add(file);
        input.files = holder.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function cropping(guide, input, file, extension) {
        const cut = crops.get(input);
        if (!input || input.disabled || guide.dataset.mediaCrop === undefined || !CROPS[extension] || input.files.length !== 1) return '';
        const actions = make('div', 'media-guide__actions');
        const button = (text, act) => {
            const one = Object.assign(make('button', '', text), { type: 'button' });
            one.addEventListener('click', act);
            actions.append(one);
        };
        button(say(cut ? 'crop_again' : 'crop'), () => cropper(guide, input, cut?.original || file, cut?.part));
        if (cut) button(say('go_back_to_the_original_picture'), () => { crops.delete(input); put(input, cut.original); });

        return actions;
    }

    async function cropper(guide, input, file, kept) {
        const spec = specOf(guide);
        const extension = file.name.split('.').pop().toLowerCase();
        const address = URL.createObjectURL(file);
        const { element: picture, width, height } = await measure('picture', address);
        const shaped = spec.free_shape ? null : spec.width / spec.height;
        let ratio = kept ? kept.ratio : shaped;
        let part;

        const dialog = make('dialog', 'media-crop');
        const room = make('div', 'media-crop__room');
        const frame = make('div', 'media-crop__part');
        frame.append(make('i'));
        Object.assign(frame, { tabIndex: 0 });
        Object.entries({ role: 'slider', 'aria-label': say('part_of_the_picture'), 'aria-valuemin': 0, 'aria-valuemax': 100 }).forEach(([name, value]) => frame.setAttribute(name, value));
        const line = make('b');
        const lineUp = () => {
            line.hidden = !spec.safe || ratio !== shaped;
            if (!line.hidden) line.style.inset = spec.safe.map((side) => `${(100 - side) / 2}%`).reverse().join(' ');
        };
        frame.append(line);
        room.append(picture, frame);
        const shapes = make('div', 'media-crop__shapes');
        const grow = Object.assign(make('input'), { type: 'range', min: 10, max: 100 });
        const growing = make('label', 'media-crop__size', say('size_of_the_frame'));
        growing.append(grow);
        const facts = Object.assign(make('p', 'media-crop__facts'), { role: 'status' });
        const button = (text, className, act) => {
            const one = Object.assign(make('button', className, text), { type: 'button' });
            one.addEventListener('click', act);
            return one;
        };

        /* The widest frame of the chosen shape the picture holds, in parts of its width and height. */
        const most = () => (ratio ? { width: Math.min(1, (ratio * height) / width), height: Math.min(1, width / (ratio * height)) } : { width: 1, height: 1 });
        function place(next) {
            const limit = most();
            const across = Math.min(limit.width, Math.max(limit.width / 10, next.width));
            const down = ratio ? (across * width) / (ratio * height) : Math.min(1, Math.max(0.1, next.height));
            part = { width: across, height: down, left: Math.min(1 - across, Math.max(0, next.left)), top: Math.min(1 - down, Math.max(0, next.top)), ratio };
            ['left', 'top', 'width', 'height'].forEach((side) => { frame.style[side] = `${part[side] * 100}%`; });
            const [wide, high] = [Math.round(part.width * width), Math.round(part.height * height)];
            const isSmall = wide < spec.least_width || high < spec.least_height;
            facts.textContent = isSmall ? say('picture_is_small', { size: size(wide, high), least: size(spec.least_width, spec.least_height) }) : say('size_after_the_crop', { size: size(wide, high) });
            facts.classList.toggle('is-warn', isSmall);
            grow.value = Math.round((part.width / limit.width) * 100);
            const centre = Math.round((part.left + part.width / 2) * 100);
            frame.setAttribute('aria-valuenow', centre);
            frame.setAttribute('aria-valuetext', `${size(wide, high)}, ${centre}% × ${Math.round((part.top + part.height / 2) * 100)}%`);
        }
        const around = (x, y, across, down) => place({ width: across, height: down, left: x - across / 2, top: y - (ratio ? (across * width) / (ratio * height) : down) / 2 });
        const middle = () => [part.left + part.width / 2, part.top + part.height / 2];
        function shape(next) {
            ratio = next;
            [...shapes.children].forEach((one) => one.setAttribute('aria-pressed', String((one.dataset.shape === 'free') === !ratio)));
            const limit = most();
            around(...(part ? middle() : [0.5, 0.5]), part ? Math.min(limit.width, part.width) : limit.width, part?.height || limit.height);
            lineUp();
        }
        if (shaped) {
            shapes.append(button(`${say('recommended_shape')} ${spec.ratio}`, '', () => shape(shaped)), Object.assign(button(say('free_shape'), '', () => shape(null))));
            shapes.lastChild.dataset.shape = 'free';
        }
        grow.addEventListener('input', () => around(...middle(), (most().width * grow.value) / 100, (most().height * grow.value) / 100));

        const at = (event) => {
            const box = room.getBoundingClientRect();
            return [(event.clientX - box.left) / box.width, (event.clientY - box.top) / box.height];
        };
        room.addEventListener('pointerdown', (event) => {
            event.preventDefault();
            frame.focus();
            const from = at(event);
            const first = { ...part };
            const corner = event.target.tagName === 'I';
            const isHeld = frame.contains(event.target);
            let isMoved = false;
            const isTurned = getComputedStyle(room).direction === 'rtl';
            room.setPointerCapture(event.pointerId);
            const move = (now) => {
                isMoved ||= Math.hypot(now.clientX - event.clientX, now.clientY - event.clientY) > 4;
                if (!isHeld || !isMoved) return;
                const [x, y] = at(now).map((value, index) => value - from[index]);
                if (!corner) return place({ ...first, left: first.left + x, top: first.top + y });
                const across = Math.min(first.width + (isTurned ? -x : x), isTurned ? first.left + first.width : 1 - first.left);
                place({ width: across, height: first.height + y, left: isTurned ? first.left + first.width - across : first.left, top: first.top });
            };
            const end = (last) => {
                if (last.type === 'pointerup' && !isMoved && !corner) around(...from, part.width, part.height);
                ['pointerup', 'pointercancel'].forEach((name) => room.removeEventListener(name, end));
                room.removeEventListener('pointermove', move);
            };
            room.addEventListener('pointermove', move);
            ['pointerup', 'pointercancel'].forEach((name) => room.addEventListener(name, end));
        });
        frame.addEventListener('keydown', (event) => {
            const step = { ArrowLeft: [-0.01, 0], ArrowRight: [0.01, 0], ArrowUp: [0, -0.01], ArrowDown: [0, 0.01] }[event.key];
            if (!step) return;
            event.preventDefault();
            if (event.shiftKey) around(...middle(), part.width + step[0] + (ratio ? -step[1] : 0), part.height + (ratio ? 0 : -step[1]));
            else place({ ...part, left: part.left + step[0], top: part.top + step[1] });
        });
        // The form around it and a side panel that closes on Escape are not to hear what is done in here.
        ['keydown', 'input', 'change', 'click'].forEach((name) => dialog.addEventListener(name, (event) => {
            if (event.key === 'Enter' && event.target === grow) event.preventDefault();
            event.stopPropagation();
        }));

        const save = button(say('use_this_part'), 'media-crop__save', async () => {
            const [wide, high] = [part.width * width, part.height * height];
            const scale = Math.min(1, LARGEST_SIDE / Math.max(wide, high));
            const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(wide * scale)), height: Math.max(1, Math.round(high * scale)) });
            canvas.getContext('2d').drawImage(picture, part.left * width, part.top * height, wide, high, 0, 0, canvas.width, canvas.height);
            const bytes = await new Promise((resolve) => canvas.toBlob(resolve, CROPS[extension], 0.92));
            const made = new File([bytes], file.name.replace(/(\.[^.]+)$/, '-crop$1'), { type: CROPS[extension] });
            crops.set(input, { original: file, cropped: made, part });
            dialog.close();
            put(input, made);
        });
        dialog.setAttribute('aria-label', say('crop'));
        const actions = make('div', 'media-guide__actions');
        actions.append(save, button(say('cancel'), '', () => dialog.close()));
        dialog.append(make('p', 'media-crop__hint', say('move_the_frame_or_tap_what_matters_most_to_centre_it')), room, shapes, growing, facts, make('p', 'media-crop__hint', say('crop_happens_before_sending_and_the_file_on_your_device_stays_as_it_is')), actions);
        dialog.addEventListener('close', () => { dialog.remove(); URL.revokeObjectURL(address); guide.querySelector('.media-guide__actions button')?.focus(); });
        guide.append(dialog);
        shape(ratio);
        if (kept) place(kept);
        dialog.showModal();
        frame.focus();
    }

    async function judged(spec, file, address, actions) {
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
        const facts = [drawn && size(drawn.width, drawn.height), Number.isFinite(drawn?.seconds) && `${Math.floor(drawn.seconds / 60)}:${String(Math.round(drawn.seconds % 60)).padStart(2, '0')}`, file.bytes && weigh(file.bytes)];
        const name = make('p', 'media-guide__name');
        name.append(...[file.name, ...facts].filter(Boolean).map((part) => make('bdi', '', part)));
        words.append(name, list);
        (unread ? [['warn', say(kind === 'film' ? 'film_cannot_be_played_here' : 'file_is_not_a_picture_we_can_read')]] : remarks(spec, file, drawn, kind)).forEach(([weight, text]) => list.append(make('li', `is-${weight}`, text)));
        if (drawn) one.append(frame(spec, drawn, kind));
        if (drawn && actions) words.append(actions);
        one.append(words);

        return one;
    }

    async function show(guide, asked) {
        const said = guide.querySelector('.media-guide__said');
        const turn = (guide.mediaTurn = (guide.mediaTurn || 0) + 1);
        const ones = await Promise.all(asked);
        if (turn === guide.mediaTurn) said.replaceChildren(...ones);
    }

    function files(guide, chosen, input) {
        const spec = specOf(guide);
        (guide.mediaAddresses || []).forEach((address) => URL.revokeObjectURL(address));
        guide.mediaAddresses = chosen.map((file) => URL.createObjectURL(file));
        return show(guide, chosen.slice(0, 6).map((file, index) => {
            const extension = (file.name.split('.').pop() || '').toLowerCase();

            return judged(spec, { name: file.name, bytes: file.size, extension }, guide.mediaAddresses[index], input ? cropping(guide, input, file, extension) : '');
        }));
    }

    const chosenIn = (input) => {
        const guide = guideOf(input);
        if (crops.has(input) && crops.get(input).cropped !== input.files[0]) crops.delete(input);
        if (guide) files(guide, [...input.files], input);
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
