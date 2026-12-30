// How the panels move. Light comes and goes, a figure counts to its goal, a pill travels to what is chosen, and things stay in their place.
// With reduced motion everything is there at once and nothing is missing. Everything here starts by itself on what carries its data attribute,
// and again on what a page brings later: `lavkooPanels.start(part)`.
(function () {
    'use strict';

    const panels = window.lavkooPanels;
    const root = document.documentElement;
    const prefersStill = matchMedia('(prefers-reduced-motion: reduce)');
    const isStill = () => prefersStill.matches || 'kStill' in root.dataset;
    const isRtl = (element = root) => (element === root && root.dir ? root.dir === 'rtl' : getComputedStyle(element).direction === 'rtl');
    // How a day is written for the reader. Where the country is what names the months, the page says which one it is (NamesOfTheMonths); the digits are those of every other figure.
    const language = root.lang.split('-')[0] || 'en';
    const dayWords = () => {
        if (isRtl()) return `${root.dataset.dates || 'ar'}-u-nu-latn-ca-gregory`;
        return ['ar', 'en'].includes(language) ? 'en-GB' : `${language}-u-nu-latn-ca-gregory`;
    };
    // The hour of a moment: English and Arabic say it with its half of the day, every other language as it does itself.
    const HOUR = { hour: 'numeric', minute: '2-digit', ...(isRtl() || ['ar', 'en'].includes(language) ? { hour12: true } : {}) };
    const clamp = (value, least, most) => Math.min(most, Math.max(least, value));
    const mix = (from, to, share) => from + (to - from) * share;
    const neat = (value) => Math.round(value * 100) / 100;
    const create = (tag, className, text) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    };

    // ---- what draws itself draws again when the light, the direction or the window changes, and is forgotten once its element has left the page
    const drawings = new Map();
    const drawAgain = () => drawings.forEach((draw, element) => (element.isConnected ? draw() : drawings.delete(element)));
    const keepDrawn = (element, draw) => {
        const before = drawings.get(element);
        drawings.set(element, before ? () => { before(); draw(); } : draw);
    };
    new MutationObserver(() => requestAnimationFrame(() => { drawAgain(); shareTheLight(); })).observe(root, { attributes: true, attributeFilter: ['data-k-theme', 'dir'] });
    let resizing = 0;
    window.addEventListener('resize', () => {
        cancelAnimationFrame(resizing);
        resizing = requestAnimationFrame(() => { drawAgain(); shareTheLight(); });
    }, { passive: true });

    // ---- a value that goes to its goal without passing it, and can be caught and turned on the way
    const follow = (write, { from = 0, speed = 14, near = 2e-5 } = {}) => {
        let value = from, velocity = 0, goal = from, last = 0, frame = 0;
        const arrive = () => { value = goal; velocity = 0; last = 0; frame = 0; write(value, true); };
        const step = (now) => {
            const passed = Math.min(.034, (now - (last || now - 16)) / 1000) / 2;
            last = now;
            for (let half = 0; half < 2; half++) {
                velocity += (speed * speed * (goal - value) - 2 * speed * velocity) * passed;
                value += velocity * passed;
            }
            const close = Math.max(5e-4, Math.abs(goal) * near);
            if (Math.abs(goal - value) < close && Math.abs(velocity) < close * 20) return arrive();
            write(value, false);
            frame = requestAnimationFrame(step);
        };
        const go = (to, atOnce = false) => {
            goal = to;
            if (atOnce || isStill() || document.hidden) { cancelAnimationFrame(frame); return arrive(); }
            if (!frame) frame = requestAnimationFrame(step);
        };
        go.value = () => value;
        go.speed = (next) => { speed = next; };
        go.from = (next) => { value = next; velocity = 0; };
        return go;
    };

    // ---- figures. The page, or the server, writes the amount; here it is only split into its currency, its whole part and its fraction, and counted up to.
    // It ends on exactly the words it was given.
    const AMOUNT = /^(\D*?)([\d,]+)(\.\d+)?(\D*)$/;

    // The style sheets work the size of a figure out from its digits, and leave the room a short currency takes in the letters they were drawn with. A longer sum,
    // another currency or other letters take more: what is still wider than its place is written that much smaller, and never runs under its neighbour. It is
    // measured as it counts, in figures of one width, which is the widest it gets.
    const LEAST_OF_ITS_SIZE = .5;
    const widths = new WeakMap();
    const fit = (element) => {
        const isCounting = element.classList.contains('is-counting');
        // For whoever asked for less movement every change begins, for an instant, at the size there was: that is not the size to measure.
        element.style.setProperty('transition', 'none', 'important');
        element.style.removeProperty('--k-fit');
        element.classList.add('is-counting');
        const [needed, given] = [element.scrollWidth, element.clientWidth];
        const currency = [...element.querySelectorAll('.k-figure__unit')].reduce((sum, unit) => sum + unit.getBoundingClientRect().width, 0);
        element.classList.toggle('is-counting', isCounting);
        element.style.removeProperty('transition');
        widths.set(element, element.parentElement?.clientWidth);
        if (given && needed > given) element.style.setProperty('--k-fit', Math.max(LEAST_OF_ITS_SIZE, (given - currency) / (needed - currency) - .01));
    };
    const figures = new Map();
    const places = new ResizeObserver((changed) => requestAnimationFrame(() => changed.forEach(({ target }) => figures.get(target)?.forEach((element) => {
        if (!element.isConnected) figures.get(target).delete(element);
        else if (widths.get(element) !== target.clientWidth) fit(element);
    }))));
    const keepFitting = (element) => {
        const place = element.parentElement;
        fit(element);
        if (!place || figures.get(place)?.has(element)) return;
        if (!figures.has(place)) { figures.set(place, new Set()); places.observe(place); }
        figures.get(place).add(element);
    };
    // The letters may arrive after the figure, and are then wider or narrower than those it was measured in.
    document.fonts?.addEventListener('loadingdone', () => figures.forEach((elements) => elements.forEach(fit)));
    const writeFigure = (element, words) => {
        const [, before = '', whole, fraction = '', after = ''] = String(words).trim().match(AMOUNT) || [];
        if (whole === undefined) { element.textContent = words; return null; }
        const parts = [];
        const add = (className, text) => {
            if (text === '') return null;
            const part = create('span', className, text);
            parts.push(part);
            return part.firstChild;
        };
        add('k-figure__unit', before);
        const wholeText = add('k-figure__whole', whole);
        const fractionText = add('k-figure__part', fraction);
        add('k-figure__unit is-after', after);
        const line = create('span', 'k-figure');
        line.dir = 'ltr';
        line.append(...parts);
        element.replaceChildren(line);
        element.style.setProperty('--k-digits', whole.length + fraction.length * .5);
        keepFitting(element);
        return { whole, fraction, wholeText, fractionText, shown: Number(whole.replaceAll(',', '') + fraction) };
    };
    const counters = new WeakMap();
    const count = (element, value, words, { speed = 15 } = {}) => {
        if (!element) return;
        let counter = counters.get(element);
        if (!counter) {
            counter = { written: null };
            counter.go = follow((now, isThere) => {
                const written = counter.written;
                if (!written) return;
                element.classList.toggle('is-counting', !isThere);
                if (isThere) {
                    written.wholeText.nodeValue = written.whole;
                    if (written.fractionText) written.fractionText.nodeValue = written.fraction;
                    return;
                }
                // The words may be shortened, "217.2K" for 217,168: what is shown is the same share of the words as the value has reached of its goal.
                const share = counter.value ? now / counter.value : 0;
                const [whole, part] = panels.amount(Math.max(0, written.shown * share), Math.max(0, written.fraction.length - 1)).split('.');
                written.wholeText.nodeValue = whole;
                if (written.fractionText) written.fractionText.nodeValue = `.${part}`;
            }, { speed, near: 8e-4 });
            counters.set(element, counter);
        }
        counter.value = Number(value) || 0;
        counter.written = writeFigure(element, words);
        // Another currency, or an amount of another size, is not reached through sums that nobody ever sold: the last steps are enough.
        const unit = element.querySelector('.k-figure__unit')?.textContent, share = counter.go.value() / counter.value;
        if (unit !== counter.unit || !(share > .5 && share < 2)) counter.go.from(counter.value * .9);
        counter.unit = unit;
        counter.go.speed(speed);
        counter.go(counter.value, !counter.written);
    };

    // ---- how much more or less than before, in percent: an arrow, the figure, and for whoever hears the page what it is compared with
    const change = (chip, percent, { isLessBetter = false, words = chip.dataset.kWords || '' } = {}) => {
        const isKnown = percent !== null && percent !== undefined && Number.isFinite(Number(percent));
        chip.classList.add('k-change');
        chip.classList.toggle('is-good', isKnown && percent !== 0 && percent > 0 !== isLessBetter);
        chip.classList.toggle('is-bad', isKnown && percent !== 0 && percent > 0 === isLessBetter);
        if (!isKnown) return chip.replaceChildren();
        const arrow = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        arrow.setAttribute('viewBox', '0 0 12 12');
        arrow.setAttribute('aria-hidden', 'true');
        const way = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        way.setAttribute('d', percent === 0 ? 'M2 6h8' : percent > 0 ? 'M6 10.5V2M2.5 5.5 6 2l3.5 3.5' : 'M6 1.5V10M2.5 6.5 6 10l3.5-3.5');
        [['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '1.7'], ['stroke-linecap', 'round'], ['stroke-linejoin', 'round']].forEach(([name, value]) => way.setAttribute(name, value));
        arrow.append(way);
        const figure = `${percent < 0 ? '−' : percent > 0 ? '+' : ''}${panels.amount(Math.abs(percent), Math.abs(percent) < 100 ? 1 : 0)}%`;
        return chip.replaceChildren(arrow, create('span', '', figure), ...(words ? [create('span', 'visually-hidden', ` ${words}`)] : []));
    };

    // ---- a small figure that has changed: the old one leaves upwards, the new one comes from below
    const turn = (element, words) => {
        if (isStill()) { element.textContent = words; return; }
        element.animate([{ opacity: 1, translate: '0 0' }, { opacity: 0, translate: '0 -40%' }], { duration: 160, easing: 'ease-in' }).finished.then(() => {
            element.textContent = words;
            element.animate([{ opacity: 0, translate: '0 45%' }, { opacity: 1, translate: '0 0' }], { duration: 280, easing: 'cubic-bezier(.22, 1, .36, 1)' });
        }, () => { element.textContent = words; });
    };

    // ---- what is hard to take back is pressed twice: the first press asks, and the question leaves by itself
    const sure = (button) => {
        const label = button.querySelector('span') || button, words = label.textContent;
        let leaves = 0;
        const calm = () => { clearTimeout(leaves); button.classList.remove('is-asked'); label.textContent = words; };
        button.addEventListener('click', (event) => {
            if (button.classList.contains('is-asked')) return calm();
            event.preventDefault();
            event.stopImmediatePropagation();
            button.classList.add('is-asked');
            label.textContent = button.dataset.kSure;
            leaves = setTimeout(calm, 4000);
        });
        button.addEventListener('blur', () => button.classList.contains('is-asked') && calm());
    };

    // ---- a list whose rows change places: they travel there, and what is new comes in where room was made for it
    const rearrange = (list, change) => {
        const before = new Map([...list.children].map((row) => [row, row.getBoundingClientRect()]));
        change();
        if (isStill()) return;
        [...list.children].forEach((row) => {
            const from = before.get(row);
            if (!from) {
                row.animate([{ opacity: 0, transform: 'scale(.97)' }, { opacity: 1, transform: 'none' }], { duration: 280, easing: 'cubic-bezier(.22,1,.36,1)' });
                return;
            }
            const to = row.getBoundingClientRect();
            const [x, y] = [from.left - to.left, from.top - to.top];
            if (Math.abs(x) + Math.abs(y) > 1) row.animate([{ transform: `translate(${x}px,${y}px)` }, { transform: 'none' }], { duration: 420, easing: 'cubic-bezier(.22,1,.36,1)' });
        });
    };

    // ---- light on a pane whose figure changed, and one band of light when another period is chosen
    const light = (pane, strength = 1) => {
        if (!pane || isStill()) return;
        let flash = pane.querySelector(':scope > .k-flash');
        if (!flash) {
            flash = create('i', 'k-flash');
            flash.setAttribute('aria-hidden', 'true');
            pane.prepend(flash);
        }
        flash.getAnimations().forEach((running) => running.cancel());
        flash.animate([{ opacity: 0 }, { opacity: strength, offset: .22 }, { opacity: 0 }], { duration: 900, easing: 'cubic-bezier(.2,.7,.3,1)' });
    };
    const sweep = (pane) => {
        if (!pane || isStill()) return;
        const band = create('i', 'k-sweep');
        band.setAttribute('aria-hidden', 'true');
        pane.append(band);
        const [start, end] = isRtl(pane) ? [pane.offsetWidth, -260] : [-260, pane.offsetWidth];
        const gone = () => band.remove();
        band.animate([{ transform: `translateX(${start}px)` }, { transform: `translateX(${end}px)` }], { duration: 760, easing: 'cubic-bezier(.35,.1,.25,1)' }).finished.then(gone, gone);
    };

    // ---- one lamp hangs above the page: every pane learns where it is, the stylesheet does the rest
    const PANES = '.k-pane, .k-edge';
    const shareTheLight = () => {
        const page = document.querySelector('.v2-main');
        if (!page) return;
        const box = page.getBoundingClientRect();
        const lamp = [box.left + box.width * (isRtl() ? .36 : .64), box.top - page.scrollTop - 120];
        const places = [...page.querySelectorAll(PANES)].map((pane) => [pane, pane.getBoundingClientRect()]);
        places.forEach(([pane, place]) => {
            pane.style.setProperty('--p-lamp-x', `${Math.round(lamp[0] - place.left)}px`);
            pane.style.setProperty('--p-lamp-y', `${Math.round(lamp[1] - place.top)}px`);
            pane.style.setProperty('--p-near', neat(Math.max(.34, 1 - Math.hypot(place.left + place.width / 2 - lamp[0], place.top - lamp[1]) / 2100)));
            pane.style.setProperty('--p-shadow-x', `${Math.round((place.left + place.width / 2 - lamp[0]) * .034)}px`);
        });
    };

    // ---- one tooltip for every drawing. `lines` are [name, value, colour of its key]; everything is written as text.
    let tooltip = null;
    const tip = ({ title, lines = [], note }, x, y) => {
        tooltip ||= document.body.appendChild(Object.assign(create('div', 'k-tip'), { role: 'status' }));
        const words = JSON.stringify([title, lines, note]);
        if (tooltip.dataset.words !== words) {
            tooltip.dataset.words = words;
            const parts = title ? [create('b', '', title)] : [];
            if (lines.length) {
                const list = create('dl');
                lines.forEach(([name, value, key]) => {
                    const term = create('dt');
                    if (key) {
                        const mark = create('i', `k-key k-key--${key.shape || 'bar'}`);
                        mark.style.setProperty('--p-key', key.colour);
                        term.append(mark);
                    }
                    term.append(name);
                    list.append(term, create('dd', '', value));
                });
                parts.push(list);
            }
            if (note) parts.push(create('span', 'k-tip__note', note));
            tooltip.replaceChildren(...parts);
        }
        const [width, height] = [tooltip.offsetWidth, tooltip.offsetHeight];
        const top = y - height - 14;
        tooltip.style.transitionProperty = tooltip.classList.contains('is-on') ? '' : 'opacity';
        tooltip.style.transform = `translate(${Math.round(clamp(x - width / 2, 8, innerWidth - width - 8))}px,${Math.round(top < 8 ? y + 18 : top)}px)`;
        tooltip.classList.add('is-on');
    };
    const untip = () => tooltip?.classList.remove('is-on');
    const tipOf = (event) => event.target.closest?.('[data-k-tip]');
    const tipAt = (element) => {
        const place = element.getBoundingClientRect();
        tip({ title: element.dataset.kTip, note: element.dataset.kTipNote }, place.left + place.width / 2, place.top);
    };
    document.addEventListener('pointerover', (event) => { const element = tipOf(event); if (element) tipAt(element); });
    document.addEventListener('pointerout', (event) => { if (tipOf(event)) untip(); });
    document.addEventListener('focusin', (event) => { const element = tipOf(event); if (element?.matches(':focus-visible')) tipAt(element); });
    document.addEventListener('focusout', untip);
    document.addEventListener('scroll', untip, { capture: true, passive: true });

    // ---- a canvas as sharp as the screen, drawn again whenever its box changes
    const canvas = (host, draw) => {
        const sheet = create('canvas');
        sheet.setAttribute('aria-hidden', 'true');
        host.append(sheet);
        const pen = sheet.getContext('2d');
        let width = 0, height = 0;
        const paint = () => {
            const sharp = Math.min(2, devicePixelRatio || 1);
            if (host.clientWidth !== width || host.clientHeight !== height || sheet.width !== Math.round(width * sharp)) {
                [width, height] = [host.clientWidth, host.clientHeight];
                sheet.width = Math.round(width * sharp);
                sheet.height = Math.round(height * sharp);
                sheet.style.width = `${width}px`;
                sheet.style.height = `${height}px`;
            }
            if (!width || !height) return;
            pen.setTransform(sharp, 0, 0, sharp, 0, 0);
            pen.clearRect(0, 0, width, height);
            draw(pen, width, height);
        };
        keepDrawn(host, paint);
        new ResizeObserver(paint).observe(host);
        return paint;
    };

    // ---- the pill of a switch travels to what is chosen: links with aria-current, buttons with aria-pressed or aria-selected, or radio buttons
    const CHOSEN = ':scope > :is([aria-current]:not([aria-current="false"]), [aria-pressed="true"], [aria-selected="true"], label:has(input:checked), .active, .is-active)';
    const segments = (group) => {
        const pill = create('i', 'k-segments__lit');
        pill.setAttribute('aria-hidden', 'true');
        group.prepend(pill);
        let place = null;
        const travel = (atOnce) => {
            const chosen = group.querySelector(CHOSEN);
            pill.hidden = !chosen || !chosen.offsetWidth;
            if (pill.hidden) { place = null; return; }
            const next = { left: chosen.offsetLeft, top: chosen.offsetTop, width: chosen.offsetWidth, height: chosen.offsetHeight };
            const from = place;
            place = next;
            Object.entries(next).forEach(([name, value]) => { pill.style[name] = `${value}px`; });
            if (atOnce || !from || isStill() || from.top !== next.top) return;
            pill.animate([
                { transform: `translateX(${from.left - next.left}px) scaleX(${from.width / next.width})` },
                { transform: 'none' },
            ], { duration: 340, easing: panels.token('--p-spring') || 'ease-out' });
        };
        // Where the choices are more than the width holds, what is chosen is the one that is seen.
        const bringToSight = () => { if (place && group.scrollWidth > group.clientWidth) group.scrollLeft = place.left - (group.clientWidth - place.width) / 2; };
        travel(true);
        bringToSight();
        new MutationObserver(() => travel(false)).observe(group, { subtree: true, attributes: true, attributeFilter: ['aria-current', 'aria-pressed', 'aria-selected', 'class'] });
        group.addEventListener('change', () => travel(false));
        new ResizeObserver(() => travel(true)).observe(group);
        document.fonts?.ready.then(() => { travel(true); bringToSight(); });
        keepDrawn(group, () => travel(true));
        group.addEventListener('keydown', (event) => {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
            const choices = [...group.querySelectorAll(':scope > button')];
            const at = choices.indexOf(document.activeElement);
            if (!step || at < 0) return;
            event.preventDefault();
            const next = choices[(at + (isRtl(group) ? -step : step) + choices.length) % choices.length];
            next.focus();
            next.click();
        });
    };

    // ---- a corner that is really cut out of a pane, with room for a round button
    const SIDES = [[1, 0, 0, 1], [0, 1, -1, 0], [-1, 0, 0, -1], [0, -1, 1, 0]];
    const outline = (width, height, round, corner, { centre, bite, shoulder }) => {
        const corners = [[0, 0], [width, 0], [width, height], [0, height]];
        const at = ([x, y]) => `${neat(x)} ${neat(y)}`;
        const reach = Math.sqrt((bite + shoulder) ** 2 - (centre - shoulder) ** 2);
        const along = centre + reach;
        const parts = corners.map(([x, y], index) => {
            const [before, after] = [SIDES[(index + 3) % 4], SIDES[index]];
            if (index !== corner) {
                return { to: [x + after[0] * round, y + after[1] * round], from: [x - before[0] * round, y - before[1] * round], radius: round };
            }
            const middle = [x - before[0] * centre + after[0] * centre, y - before[1] * centre + after[1] * centre];
            const share = bite / (bite + shoulder);
            const inside = (edge, inward) => {
                const heart = [edge[0] + inward[0] * shoulder, edge[1] + inward[1] * shoulder];
                return [middle[0] + (heart[0] - middle[0]) * share, middle[1] + (heart[1] - middle[1]) * share];
            };
            const [first, last] = [[x - before[0] * along, y - before[1] * along], [x + after[0] * along, y + after[1] * along]];
            const [enter, leave] = [inside(first, [before[2], before[3]]), inside(last, [after[2], after[3]])];
            return { from: first, to: last, path: `A${shoulder} ${shoulder} 0 0 1 ${at(enter)}A${bite} ${bite} 0 0 0 ${at(leave)}A${shoulder} ${shoulder} 0 0 1 ${at(last)}` };
        });
        return parts.reduce((path, { from, to, radius, path: cut }, index) => `${path}${index ? 'L' : 'M'}${at(from)}${cut || `A${radius} ${radius} 0 0 1 ${at(to)}`}`, '') + 'Z';
    };
    const cut = (pane) => {
        const { kCut: where = 'top-end', kCutRadius = 28, kCutButton = 24 } = pane.dataset;
        const button = Number(kCutButton);
        const ground = create('div', 'k-cut__ground');
        const line = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        const edge = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        line.setAttribute('class', 'k-cut__line');
        line.append(edge);
        [ground, line].forEach((part) => part.setAttribute('aria-hidden', 'true'));
        pane.prepend(ground, line);
        const draw = () => {
            const [width, height] = [pane.offsetWidth, pane.offsetHeight];
            if (!width || !height) return;
            const [vertical, side] = where.split('-');
            const isLeft = (side === 'end') === isRtl(pane);
            const corner = vertical === 'top' ? (isLeft ? 0 : 1) : (isLeft ? 3 : 2);
            const path = outline(width, height, Math.min(Number(kCutRadius), height / 2), corner, { centre: button, bite: button + 8, shoulder: 16 });
            ground.style.clipPath = `path("${path}")`;
            edge.setAttribute('d', path);
        };
        draw();
        new ResizeObserver(draw).observe(pane);
        keepDrawn(pane, draw);
        pane.classList.add('is-cut');
    };

    // ---- a part whose figures are being fetched: what it showed steps back, and after a moment the two rings of the name run through each other over it
    const RINGS = '<svg class="k-rings" viewBox="0 0 96 48" aria-hidden="true"><path class="k-rings__base" d="M48 24C39 9 33 5 25 5a19 19 0 1 0 0 38c8 0 14-4 23-19S63 5 71 5a19 19 0 1 1 0 38c-8 0-14-4-23-19Z"/><path class="k-rings__run" pathLength="100" d="M48 24C39 9 33 5 25 5a19 19 0 1 0 0 38c8 0 14-4 23-19S63 5 71 5a19 19 0 1 1 0 38c-8 0-14-4-23-19Z"/></svg>';
    const waits = (part, isWaiting) => {
        if (isWaiting && !part.querySelector(':scope > .k-wait')) {
            const sign = create('span', 'k-wait');
            sign.innerHTML = RINGS;
            part.append(sign);
        }
        part.classList.toggle('k-waits', isWaiting);
        part.setAttribute('aria-busy', String(isWaiting));
    };

    // ---- lists that stand behind one another. Without the script they stand below each other; with it their names become tabs and the list that is chosen comes from its side.
    const deck = (host) => {
        const cards = [...host.querySelectorAll(':scope > .k-leaders')];
        if (cards.length < 2) return;
        const tabs = create('div', 'k-segments k-deck__tabs');
        tabs.setAttribute('role', 'tablist');
        const name = host.getAttribute('aria-label');
        if (name) tabs.setAttribute('aria-label', name);
        const buttons = cards.map((card, index) => {
            const title = card.querySelector('.k-leaders__title'), note = title.querySelector('small');
            const tab = create('button');
            tab.type = 'button';
            tab.setAttribute('role', 'tab');
            tab.append(create('b', '', [...title.childNodes].filter((part) => part !== note).map((part) => part.textContent).join('').trim()));
            if (note) tab.append(create('small', '', note.textContent.trim()));
            card.id ||= `k-deck-${host.dataset.kDeck || 'list'}-${index + 1}`;
            tab.id = `${card.id}-tab`;
            tab.setAttribute('aria-controls', card.id);
            card.setAttribute('role', 'tabpanel');
            card.setAttribute('aria-labelledby', tab.id);
            tab.addEventListener('click', () => show(index));
            return tab;
        });
        let shown = -1;
        const show = (index) => {
            if (index === shown) return;
            const forward = index > shown ? 1 : -1, isFirst = shown < 0;
            shown = index;
            cards.forEach((card, place) => { card.hidden = place !== index; });
            buttons.forEach((tab, place) => {
                tab.setAttribute('aria-selected', String(place === index));
                tab.tabIndex = place === index ? 0 : -1;
            });
            if (isFirst || isStill()) return;
            const from = forward * (isRtl(host) ? -26 : 26);
            cards[index].animate([{ transform: `translateX(${from}px)`, opacity: .2 }, { transform: 'none', opacity: 1 }], { duration: 300, easing: 'cubic-bezier(.22,1,.36,1)' });
        };
        tabs.append(...buttons);
        host.prepend(tabs);
        host.classList.add('is-deck');
        show(0);
        segments(tabs);
    };

    // ---- pictures that play: frames side by side in one file. A scene plays once when it comes into view, and stands on its last frame when motion is reduced.
    const scene = (picture) => {
        const frames = Number(picture.dataset.kFrames);
        const show = (frame) => { picture.style.backgroundPosition = `${frames > 1 ? (frame / (frames - 1)) * 100 : 0}% 0`; };
        const last = Number(picture.dataset.kFrame ?? frames - 1);
        show(last);
        if (isStill() || picture.dataset.kFrame !== undefined) return;
        const play = () => {
            const [started, lasts, rounds] = [performance.now(), Number(picture.dataset.kSeconds || 1) * 1000, Number(picture.dataset.kRounds || 1)];
            const next = (now) => {
                const passed = (now - started) / lasts;
                if (passed >= rounds || !picture.isConnected) return show(last);
                show(Math.floor((passed % 1) * frames));
                requestAnimationFrame(next);
            };
            requestAnimationFrame(next);
        };
        const seen = new IntersectionObserver((entries) => {
            if (!entries.some((entry) => entry.isIntersecting)) return;
            seen.disconnect();
            play();
        }, { threshold: .4 });
        seen.observe(picture);
    };

    // ---- what is in the page at the start and what arrives later
    const starters = [];
    const begin = (part, selector, act) => {
        const name = selector.replace(/[^a-z]/g, '');
        const waiting = [...(part.matches?.(selector) ? [part] : []), ...part.querySelectorAll(selector)];
        waiting.forEach((element) => {
            const begun = (element.dataset.kOn || '').split(' ');
            if (begun.includes(name)) return;
            element.dataset.kOn = [...begun, name].join(' ').trim();
            act(element);
        });
    };
    const start = (part = document) => {
        starters.forEach(([selector, act]) => begin(part, selector, act));
        shareTheLight();
    };
    const onStart = (selector, act) => {
        starters.push([selector, act]);
        if (document.readyState !== 'loading') begin(document, selector, act);
    };

    Object.assign(panels, { isStill, isRtl, dayWords, HOUR, clamp, mix, neat, create, keepDrawn, follow, writeFigure, count, turn, change, waits, rearrange, light, sweep, tip, untip, canvas, onStart, start });

    // ---- pictures at their full size: the one that was pressed comes first, and the button keeps the one that is seen
    const gallery = (host) => {
        const strip = host.querySelector('.k-gallery__strip'), pictures = [...strip.children], at = host.querySelector('[data-k-gallery-at]'), keep = host.querySelector('[data-k-gallery-keep]');
        const turns = [...host.querySelectorAll('[data-k-gallery-turn]')];
        let seen = 0, asked = 0;
        const see = (index) => {
            seen = index;
            if (at) at.textContent = index + 1;
            keep.href = pictures[index].firstElementChild.src;
            turns.forEach((button) => { button.disabled = !pictures[index + Number(button.dataset.kGalleryTurn)]; });
        };
        const go = (index, behavior = isStill() ? 'auto' : 'smooth') => {
            const to = clamp(index, 0, pictures.length - 1), [one, frame] = [pictures[to].getBoundingClientRect(), strip.getBoundingClientRect()];
            strip.scrollBy({ left: one.left + one.width / 2 - frame.left - frame.width / 2, behavior });
        };
        strip.addEventListener('scroll', () => {
            const frame = strip.getBoundingClientRect(), middle = frame.left + frame.width / 2;
            const far = pictures.map((picture) => { const box = picture.getBoundingClientRect(); return Math.abs(box.left + box.width / 2 - middle); });
            see(far.indexOf(Math.min(...far)));
        }, { passive: true });
        turns.forEach((button) => button.addEventListener('click', () => go(seen + Number(button.dataset.kGalleryTurn))));
        host.addEventListener('keydown', (event) => {
            const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
            if (!step || event.target.matches('video')) return;
            event.preventDefault();
            go(seen + step * (isRtl(strip) ? -1 : 1));
        });
        // The windows of the vendors' panel are Bootstrap's fourth, whose events only jQuery hears.
        const when = (moment, act) => (window.jQuery?.fn.modal?.Constructor.VERSION?.startsWith('4') ? window.jQuery(host).on(moment, act) : host.addEventListener(moment, act));
        when('show.bs.modal', (event) => { asked = Number(event.relatedTarget?.dataset.index) || 0; });
        when('shown.bs.modal', () => { go(asked, 'auto'); see(asked); strip.focus({ preventScroll: true }); });
        when('hide.bs.modal', () => host.querySelectorAll('video').forEach((film) => film.pause()));
        see(0);
    };

    onStart('[data-k-gallery]', gallery);
    onStart('[data-k-cut]', cut);
    onStart('[data-k-segments]', segments);
    onStart('[data-k-deck]', deck);
    onStart('[data-k-sure]', sure);
    onStart('[data-k-frames]', scene);
    onStart('[data-k-count]', (element) => count(element, Number(element.dataset.kCount), element.textContent.trim()));

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', () => start()) : start();
    document.addEventListener('v2:page-loaded', () => start());
})();
