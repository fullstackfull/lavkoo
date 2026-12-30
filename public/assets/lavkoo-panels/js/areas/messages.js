// The pages of the messages: the clock of the phone, the message that lands on it once there is something to read, and the road of the order.
(() => {
    'use strict';

    const { isStill, onStart, whenChanged } = window.lavkooPanels;

    const clock = (face) => {
        const tell = () => { face.textContent = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }); };
        tell();
        setInterval(tell, 20000);
    };
    /** The bubble falls into its place when its first words or its picture come, and not at every key. */
    const lands = (ring) => {
        const isSaid = () => [...ring.querySelectorAll('[data-k-mirror], [data-k-words]')].some((part) => part.textContent !== '');
        let was = isSaid();
        if (ring.closest('[data-k-bench]')?.querySelector('[data-k-route]')) return;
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

    // ---- the road of the order: one stop stands open, the parcel lies at it, and the phone shows what it says
    const BRACES = /\{[^{}]*\}/g;
    const route = (road) => {
        const form = road.closest('form');
        const bench = road.closest('[data-k-bench]');
        const parcel = road.querySelector('.k-route__parcel');
        const stops = [...road.querySelectorAll('[data-k-stop]')];
        const phone = { ring: bench.querySelector('[data-k-ringing]'), title: bench.querySelector('.k-ringing__title'), text: bench.querySelector('.k-ringing__text') };
        // Here no field gives its words to the phone by its name: the stop that is open does.
        [phone.title, phone.text].forEach((part) => part.removeAttribute('data-k-mirror'));
        const memory = `lavkoo-stop-${road.dataset.kRoute}`;
        const remember = (what) => { try { sessionStorage.setItem(memory, JSON.stringify(what)); } catch { /* a browser that keeps nothing opens the first stop */ } };
        const remembered = () => { try { return JSON.parse(sessionStorage.getItem(memory)) || {}; } catch { return {}; } };

        const open = () => stops.find((stop) => stop.classList.contains('is-open')) || stops[0];
        const fieldOf = (stop) => stop.querySelector('.lang-form:not(.d-none) textarea') || stop.querySelector('textarea');
        const languageOf = (field) => field.closest('[data-k-language]').dataset.kLanguage;
        const isOfAMarket = (stop) => stop.dataset.kOfAMarket !== undefined;
        const englishOf = (stop) => stop.querySelector('[data-k-language="en"] textarea')?.value.trim() ?? stop.dataset.kOther;
        /** What is sent while the open field is empty: the English text written for everybody, else the ready sentence; in one market, what the platform says. */
        const insteadOf = (stop) => {
            const field = fieldOf(stop);
            return (!isOfAMarket(stop) && languageOf(field) !== 'en' && englishOf(stop)) || field.dataset.kReady;
        };

        /** What is wrong with a text, in one line, or nothing. */
        const missing = (stop) => {
            const field = fieldOf(stop);
            const text = field.value.trim();
            if (isOfAMarket(stop)) return text === '' ? road.dataset.kFollows : '';
            const isEnglish = languageOf(field) !== 'en' && text === englishOf(stop);
            return text === '' || isEnglish || text === stop.dataset.kDefault ? road.dataset.kUnwritten : '';
        };
        const samples = (stop) => new Map([...stop.querySelectorAll('[data-k-put]')].map((word) => [word.dataset.kPut, word.dataset.kSample]));

        /** How many messages have words of their own in the language that is open, and the way to the next one that has none. */
        const written = form.querySelector('[data-k-written]');
        const tally = () => {
            if (!written) return;
            const done = stops.filter((stop) => missing(stop) === '').length;
            written.querySelector('[data-k-written-of]').textContent = `${done} / ${stops.length}`;
            written.style.setProperty('--k-share', done / stops.length);
            written.querySelectorAll('[data-k-written-else], [data-k-next-unwritten]').forEach((part) => { part.hidden = done === stops.length; });
        };

        const show = () => {
            tally();
            stops.forEach((stop) => {
                const lacks = missing(stop);
                fieldOf(stop).placeholder = insteadOf(stop);
                const said = stop.querySelector('.k-stop__said');
                said.textContent = lacks || fieldOf(stop).value.trim();
                said.classList.toggle('is-missing', lacks !== '');
                const known = samples(stop);
                const strange = [...new Set(fieldOf(stop).value.match(BRACES) || [])].filter((brace) => !known.has(brace));
                const word = stop.querySelector('.k-stop__braces');
                word.hidden = strange.length === 0;
                const code = document.createElement('bdi');
                code.textContent = strange.join(' ');
                word.replaceChildren(code, ` ${road.dataset.kBraces}`);
                stop.classList.toggle('is-strange', strange.length > 0);
            });
            const stop = open();
            const known = samples(stop);
            const isOn = stop.querySelector('.switcher_input').checked;
            phone.title.textContent = stop.dataset.kTitle;
            phone.text.textContent = (fieldOf(stop).value.trim() || insteadOf(stop)).replace(BRACES, (brace) => known.get(brace) ?? brace);
            bench.querySelector('.k-lockscreen').classList.toggle('is-silent', !isOn);
            bench.querySelector('[data-k-seen-stop]').textContent = stop.querySelector('.k-line__name').textContent;
            ['[data-k-seen-stop]', '[data-k-seen-when]'].forEach((name) => { bench.querySelector(name).hidden = !isOn; });
            bench.querySelector('[data-k-seen-off]').hidden = isOn;
            place();
        };
        const place = () => {
            const knot = open().querySelector('.k-stop__knot').getBoundingClientRect();
            parcel.style.setProperty('--k-at', `${Math.round(knot.top + knot.height / 2 - road.getBoundingClientRect().top)}px`);
        };
        const go = (stop, isAsked) => {
            stops.forEach((one) => {
                one.classList.toggle('is-open', one === stop);
                one.querySelector('.k-stop__open').setAttribute('aria-expanded', String(one === stop));
            });
            show();
            if (!isAsked) return;
            remember({ stop: stop.dataset.kStop, language: languageOf(fieldOf(stop)) });
            if (!isStill()) {
                phone.ring.classList.remove('is-fresh');
                void phone.ring.offsetWidth;
                phone.ring.classList.add('is-fresh');
            }
            stop.scrollIntoView({ block: 'nearest', behavior: isStill() ? 'auto' : 'smooth' });
        };

        stops.forEach((stop) => {
            stop.querySelector('.k-stop__open').addEventListener('click', () => go(stop, true));
            stop.querySelectorAll('[data-k-put]').forEach((word) => word.addEventListener('click', () => {
                const field = fieldOf(stop);
                const [from, to] = [field.selectionStart, field.selectionEnd];
                const before = field.value.slice(0, from);
                field.setRangeText(`${before && !/\s$/.test(before) ? ' ' : ''}${word.dataset.kPut}`, from, to, 'end');
                field.focus();
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }));
        });
        written?.querySelector('[data-k-next-unwritten]').addEventListener('click', () => {
            const from = stops.indexOf(open()) + (missing(open()) !== '' && fieldOf(open()) !== document.activeElement && !written.kWasUsed ? 0 : 1);
            const next = [...stops.slice(from), ...stops.slice(0, from)].find((stop) => missing(stop) !== '');
            written.kWasUsed = true;
            go(next, true);
            fieldOf(next).focus({ preventScroll: true });
        });
        form.querySelectorAll('.lang-link').forEach((link) => link.addEventListener('click', () => setTimeout(() => {
            show();
            remember({ stop: open().dataset.kStop, language: languageOf(fieldOf(open())) });
        }, 0)));
        document.addEventListener('hidden.bs.modal', show);
        whenChanged(form, show);
        new ResizeObserver(place).observe(road);

        const last = remembered();
        const stood = stops.find((stop) => stop.dataset.kStop === last.stop);
        // The page's own script answers to the languages once it has loaded.
        window.addEventListener('load', () => { if (last.language) form.querySelector(`#${CSS.escape(last.language)}-link:not(.active)`)?.click(); }, { once: true });
        go(stood || open(), false);
        requestAnimationFrame(() => requestAnimationFrame(() => road.classList.add('is-awake')));
    };

    onStart('[data-k-needs]', needs);
    onStart('[data-k-clock]', clock);
    onStart('[data-k-ringing]', lands);
    onStart('[data-k-route]', route);
})();
