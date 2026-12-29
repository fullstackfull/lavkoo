// The drawings of the panels. Each takes figures the server counted and words the page wrote, reads its colours from the pane it stands in,
// turns with the direction of the page and is drawn again when the light changes. An amount is written by `written`, which the page hands over.
(function () {
    'use strict';

    const panels = window.lavkooPanels;
    const { isStill, isRtl, clamp, mix, neat, create, keepDrawn, follow, tip, untip, canvas, onStart } = panels;
    const WORDS = JSON.parse(document.getElementById('k-panel-words')?.textContent || '{}');
    const SVG = 'http://www.w3.org/2000/svg';
    const settle = (share) => 1 - Math.pow(1 - clamp(share, 0, 1), 3);
    const known = (values) => (values || []).filter((value) => value !== null && value !== undefined);
    const sum = (values) => known(values).reduce((total, value) => total + value, 0);

    // ---- colours: a token is read where the drawing stands, so a night pane on a light page is drawn in the colours of the night
    const scratch = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const read = new Map();
    const partsOf = (written) => {
        if (!read.has(written)) {
            scratch.fillStyle = '#000';
            scratch.fillStyle = written;
            const is = scratch.fillStyle;
            read.set(written, is[0] === '#' ? [1, 3, 5].map((at) => parseInt(is.slice(at, at + 2), 16)).concat(1) : is.match(/[\d.]+/g).map(Number));
        }
        return read.get(written);
    };
    const inksOf = (host) => {
        const style = getComputedStyle(host);
        const inks = (name) => partsOf(style.getPropertyValue(name).trim() || '#808080');
        inks.isNight = style.colorScheme === 'dark';
        inks.font = style.getPropertyValue('--p-font') || 'sans-serif';
        return inks;
    };
    const ink = ([red, green, blue, seen = 1], strength = 1) => `rgba(${Math.round(red)},${Math.round(green)},${Math.round(blue)},${seen * strength})`;
    const blend = (from, to, share) => [0, 1, 2].map((at) => mix(from[at], to[at], share)).concat(mix(from[3] ?? 1, to[3] ?? 1, share));
    const bar = (pen, x, y, width, height, corners) => {
        pen.beginPath();
        pen.roundRect(x, y, width, height, corners);
        pen.fill();
    };

    // ---- a scale a person can read: steps of 1, 2, 2.5 or 5, and large figures in words
    const steps = (most, wanted = 2) => {
        if (most <= 0) return [];
        const rough = most / wanted;
        const power = Math.pow(10, Math.floor(Math.log10(rough)));
        const step = [1, 2, 2.5, 5, 10].map((times) => times * power).find((size) => size >= rough * .82);
        const found = [];
        for (let at = step; at <= most * 1.0001; at += step) found.push(at);
        return found;
    };
    const short = (value) => new Intl.NumberFormat(isRtl() ? 'ar-u-nu-latn' : 'en', Math.abs(value) >= 1e6 ? { notation: 'compact', maximumFractionDigits: 1 } : { maximumFractionDigits: 3 }).format(value);

    const svg = (name, attributes = {}, ...children) => {
        const element = document.createElementNS(SVG, name);
        Object.entries(attributes).forEach(([key, value]) => value !== null && element.setAttribute(key, value));
        element.append(...children.filter(Boolean));
        return element;
    };
    const picture = (markup) => document.createRange().createContextualFragment(`<svg xmlns="${SVG}">${markup}</svg>`).firstChild;
    const polar = (x, y, radius, angle) => [x + radius * Math.cos(angle), y + radius * Math.sin(angle)];
    const arc = (x, y, radius, from, to) => {
        const [first, last] = [polar(x, y, radius, from), polar(x, y, radius, to)].map((point) => point.map(neat).join(' '));
        return `M${first}A${radius} ${radius} 0 ${Math.abs(to - from) > Math.PI ? 1 : 0} ${to > from ? 1 : 0} ${last}`;
    };
    let named = 0;
    const nameFor = (what) => `k-${what}-${++named}`;

    // ==== The skyline. A period stands up from one line; what went back hangs below it, on the same scale and in the same currency. The period before stands
    // beside it in the shade, and a small level across every column shows the same place of it. Two handles, or one press on a column, choose a part of the period.
    const skyline = (host, { onRange } = {}) => {
        const at = { from: 0, to: 0, hover: -1, compares: true, given: null, count: 0, earlier: 0 };
        const room = { start: 54, end: 8, top: 38, foot: 28 };
        const GAP = 1.4;
        let light = [], levels = 0, width = 0, unit = 0, line = 0, scale = 1, born = 0, swept = -1e9, frame = 0, last = 0, halo = null, haloOf = '';

        host.classList.add('k-sky');
        const tag = create('div', 'k-sky__tag');
        const tagName = create('b'), whole = create('button', 'k-sky__whole', '×');
        whole.type = 'button';
        whole.setAttribute('aria-label', WORDS.whole_period);
        tag.append(tagName, whole);
        const handles = ['from', 'to'].map((edge) => {
            const handle = create('button', 'k-sky__handle');
            handle.type = 'button';
            handle.dataset.edge = edge;
            handle.setAttribute('role', 'slider');
            handle.setAttribute('aria-label', WORDS[edge === 'from' ? 'start_of_the_period' : 'end_of_the_period']);
            handle.append(create('i'));
            return handle;
        });
        host.append(tag, ...handles);

        const offset = () => (at.earlier ? at.earlier + GAP : 0);
        const across = (place) => (isRtl(host) ? width - place : place);
        const middle = (index, isBefore = false) => room.start + (index + .5 + (isBefore ? 0 : offset())) * unit;
        const ask = () => { if (!frame) frame = requestAnimationFrame(() => { frame = 0; paint(); }); };
        const edges = [follow(ask, { speed: 26, near: 1e-3 }), follow(ask, { speed: 26, near: 1e-3 })];
        const makeHalo = (colour) => {
            const sheet = document.createElement('canvas');
            sheet.width = sheet.height = 96;
            const pen = sheet.getContext('2d');
            const glow = pen.createRadialGradient(48, 48, 0, 48, 48, 48);
            [[0, .62], [.3, .2], [1, 0]].forEach(([stop, strength]) => glow.addColorStop(stop, ink(colour, strength)));
            pen.fillStyle = glow;
            pen.fillRect(0, 0, 96, 96);
            return sheet;
        };

        const paint = canvas(host, (pen, w, h) => {
            const given = at.given;
            width = w;
            if (!given) return;
            const now = performance.now(), passed = Math.min(50, now - (last || now - 16));
            last = now;
            let isBusy = false;
            born ||= now;
            const inks = inksOf(host), still = isStill(), units = at.count + offset();
            const most = Math.max(...known(given.values), ...known(given.before), 0), least = Math.max(...known(given.back), ...known(given.backBefore), 0);
            const [up, down] = [most || 1, least];
            scale = (h - room.top - room.foot - (down ? 0 : 6)) / (up * 1.04 + down);
            const base = line = Math.round(room.top + up * 1.04 * scale) + .5;
            const marks = [[0, base], ...steps(up).map((value) => [value, base - value * scale]), ...(down * scale > 30 ? [steps(down, 1)[0]] : []).filter(Boolean).map((value) => [value, base + value * scale])];
            pen.font = `500 12px ${inks.font}`;
            room.start = Math.max(54, Math.ceil(Math.max(...marks.map(([value]) => pen.measureText(short(value)).width))) + 20);
            unit = (w - room.start - room.end) / units;
            const [sand, high, before, shade, fall, fallLow, text, quiet, rule] = ['--p-sand', '--p-sand-hi', '--p-before', '--p-shade', '--p-fall', '--p-fall-lo', '--p-text', '--p-muted', '--p-line'].map(inks);
            const [first, second] = edges.map((edge) => room.start + (edge.value() + offset()) * unit);
            const [left, right] = [Math.min(across(first), across(second)), Math.max(across(first), across(second))];
            if (!still && now - born < 760) isBusy = true;

            // the chosen part stands in a light of its own
            const wash = pen.createLinearGradient(0, room.top - 6, 0, base);
            wash.addColorStop(0, ink(sand, 0));
            wash.addColorStop(1, ink(sand, .16));
            pen.fillStyle = wash;
            pen.fillRect(left, room.top - 6, right - left, base - room.top + 6);
            const deep = pen.createLinearGradient(0, base, 0, h - room.foot);
            deep.addColorStop(0, ink(sand, .09));
            deep.addColorStop(1, ink(sand, 0));
            pen.fillStyle = deep;
            pen.fillRect(left, base, right - left, h - room.foot - base);

            // the scale
            pen.textBaseline = 'middle';
            pen.textAlign = isRtl(host) ? 'left' : 'right';
            pen.direction = isRtl(host) ? 'rtl' : 'ltr';
            marks.forEach(([value, y]) => {
                pen.fillStyle = ink(quiet);
                pen.fillText(short(value), across(room.start - 10), y);
                if (!value) return;
                pen.strokeStyle = ink(rule);
                pen.lineWidth = 1;
                pen.beginPath();
                pen.moveTo(across(room.start - 2), Math.round(y) + .5);
                pen.lineTo(across(w - room.end), Math.round(y) + .5);
                pen.stroke();
            });

            // the columns
            const sweep = still ? -999 : mix(-120, w + 120, clamp((now - swept) / 760, 0, 1));
            if (now - swept < 760) isBusy = true;
            const haloKey = ink(sand);
            if (inks.isNight && haloOf !== haloKey) { halo = makeHalo(sand); haloOf = haloKey; }
            const slim = clamp(unit * .3, 2.6, 13), wide = clamp(unit * .5, 4.4, 22);
            const column = (index, isBefore) => {
                const place = isBefore ? index : at.earlier + index;
                const values = isBefore ? given.before : given.values, backs = isBefore ? given.backBefore : given.back;
                const isChosen = index >= at.from && index <= at.to;
                const goal = isBefore ? (isChosen && at.compares ? 1 : 0) : (isChosen ? 2 : 0);
                const gap = goal - light[place];
                if (Math.abs(gap) > .01 && !still) {
                    light[place] += gap * (1 - Math.exp(-passed / (gap > 0 ? 70 : 150)));
                    isBusy = true;
                } else light[place] = goal;
                const lit = light[place], on = Math.max(0, lit - 1), isUnder = at.hover === place;
                const x = across(middle(index, isBefore)), grown = still ? 1 : settle((now - born - place * Math.min(3, 150 / units)) / 460);
                if (values[index] === null || values[index] === undefined) {
                    pen.fillStyle = ink(shade, .7);
                    pen.beginPath();
                    pen.arc(x, base - 5, 1.4, 0, 7);
                    pen.fill();
                    return;
                }
                const flare = Math.max(Math.exp(-Math.pow((middle(index, isBefore) - sweep) / 44, 2)), isUnder ? 1 : 0);
                const thick = Math.min(unit - 2, mix(slim, wide, on) + (isUnder ? 1.6 : 0));
                const body = lit <= 1 ? blend(shade, before, lit) : blend(before, sand, lit - 1);
                const bright = flare > .02 ? blend(body, inks.isNight ? partsOf('#fff4dd') : high, flare * .85) : body;
                const top = blend(bright, high, on * (1 - flare * .5));
                const tall = values[index] * scale * grown, deepness = (backs?.[index] ?? 0) * scale * grown;
                const round = Math.min(thick / 2, 7);
                if (inks.isNight && on > .02) {
                    const share = values[index] / up, size = Math.max(26, thick * 2.6) + 58 * share * share;
                    pen.globalAlpha = on * (.16 + .5 * share * share * share);
                    pen.drawImage(halo, x - size / 2, base - tall - size / 2, size, size);
                    pen.globalAlpha = 1;
                }
                if (tall > .5) {
                    const fill = pen.createLinearGradient(0, base - tall, 0, base);
                    fill.addColorStop(0, ink(top));
                    fill.addColorStop(.16, ink(bright));
                    fill.addColorStop(1, ink(bright, mix(.62, .32, on)));
                    pen.fillStyle = fill;
                    bar(pen, x - thick / 2, base - tall, thick, Math.max(1, tall - 1.5), [round, round, 0, 0]);
                }
                if (deepness > .5) {
                    const colour = lit <= 1 ? blend(shade, fallLow, lit) : blend(fallLow, fall, lit - 1);
                    const fill = pen.createLinearGradient(0, base, 0, base + deepness);
                    fill.addColorStop(0, ink(colour, .5));
                    fill.addColorStop(1, ink(colour));
                    pen.fillStyle = fill;
                    bar(pen, x - thick / 2, base + 2, thick, Math.max(1.5, deepness - 2), [0, 0, round, round]);
                }
            };
            for (let index = 0; index < at.earlier; index++) column(index, true);
            for (let index = 0; index < at.count; index++) column(index, false);

            // the ground the columns stand on fades at both ends
            const ground = pen.createLinearGradient(across(room.start), 0, across(w - room.end), 0);
            [[0, 0], [.05, .34], [.95, .34], [1, 0]].forEach(([stop, strength]) => ground.addColorStop(stop, ink(text, strength)));
            pen.strokeStyle = ground;
            pen.beginPath();
            pen.moveTo(across(room.start), base);
            pen.lineTo(across(w - room.end), base);
            pen.stroke();

            // the same place of the period before, as a level across the column
            const wanted = at.compares && at.earlier ? 1 : 0;
            if (Math.abs(wanted - levels) > .01 && !still) {
                levels += (wanted - levels) * (1 - Math.exp(-passed / 110));
                isBusy = true;
            } else levels = wanted;
            if (levels > .02) {
                for (let index = at.from; index <= Math.min(at.to, at.earlier - 1); index++) {
                    const on = clamp(light[at.earlier + index] - 1, 0, 1), long = Math.min(unit - 1.5, wide + 7);
                    const y = base - (given.before[index] ?? 0) * scale * (still ? 1 : settle((now - born - index * 3 - 90) / 460));
                    pen.globalAlpha = levels * on;
                    pen.fillStyle = inks.isNight ? 'rgba(3,17,11,.85)' : 'rgba(255,255,255,.9)';
                    bar(pen, across(middle(index)) - long / 2 - 1, y - 2, long + 2, 4, 2);
                    pen.fillStyle = ink(text, .84);
                    bar(pen, across(middle(index)) - long / 2, y - 1, long, 2, 1);
                    pen.globalAlpha = 1;
                }
            }

            // the days, or the hours, or the months: the first place of each period says its month, the others only their number
            pen.font = `500 12px ${inks.font}`;
            pen.fillStyle = ink(quiet);
            pen.textAlign = 'center';
            const written = [];
            const write = (labels, firsts, isBefore) => {
                const every = Math.max(1, Math.ceil(58 / unit));
                labels.forEach((label, index) => {
                    if (index % every) return;
                    const words = index === 0 || label === '1' ? firsts?.[index] ?? label : label;
                    const half = pen.measureText(words).width / 2 + 7, place = clamp(middle(index, isBefore), half, w - half);
                    if (written.some(([start, end]) => place + half > start && place - half < end)) return;
                    written.push([place - half, place + half]);
                    pen.fillText(words, across(place), h - 11);
                });
            };
            write(given.labels, given.marks, false);
            if (at.earlier) write(given.beforeLabels || [], given.beforeMarks, true);

            handles.forEach((handle, index) => { handle.style.transform = `translateX(${across([first, second][index]) - 18}px)`; });
            tag.style.transform = `translateX(${clamp((left + right) / 2 - tag.offsetWidth / 2, 0, w - tag.offsetWidth)}px)`;
            if (isBusy) ask(); else last = 0;
        });

        const isWhole = () => at.from === 0 && at.to === at.count - 1;
        const name = () => {
            const { marks, longLabels, words } = at.given;
            tagName.textContent = isWhole() && words ? words : at.from === at.to ? longLabels[at.from] : `${marks[at.from]} – ${marks[at.to]}`;
            tag.classList.toggle('is-part', !isWhole());
            [[at.from, 0, at.to], [at.to, at.from, at.count - 1]].forEach(([value, least, most], index) => {
                [['valuenow', value + 1], ['valuemin', least + 1], ['valuemax', most + 1], ['valuetext', longLabels[value]]].forEach(([key, said]) => handles[index].setAttribute(`aria-${key}`, said));
            });
        };
        const choose = (from, to, by = 'hand') => {
            [at.from, at.to] = [clamp(Math.min(from, to), 0, at.count - 1), clamp(Math.max(from, to), 0, at.count - 1)];
            edges[0](at.from, by === 'new');
            edges[1](at.to + 1, by === 'new');
            name();
            ask();
            onRange?.({ from: at.from, to: at.to, isWhole: isWhole(), by });
        };
        whole.addEventListener('click', () => choose(0, at.count - 1));

        const placeOf = (event) => {
            const box = host.getBoundingClientRect();
            return ((isRtl(host) ? box.right - event.clientX : event.clientX - box.left) - room.start) / unit;
        };
        const indexAt = (place) => {
            const index = Math.floor(place - offset());
            if (place - offset() >= 0 && index < at.count) return at.earlier + index;
            return place >= 0 && place < at.earlier ? Math.floor(place) : -1;
        };
        const hover = (place) => {
            if (at.hover === place) return;
            at.hover = place;
            ask();
            if (place < 0) return untip();
            const { given } = at, isBefore = place < at.earlier, index = isBefore ? place : place - at.earlier;
            const box = host.getBoundingClientRect();
            const [values, backs, orders, names] = isBefore
                ? [given.before, given.backBefore, given.ordersBefore, given.beforeLongLabels]
                : [given.values, given.back, given.orders, given.longLabels];
            const value = values[index];
            const lines = value === null ? [] : [[given.name, given.written(value), { colour: `var(${isBefore ? '--p-before' : '--p-sand'})` }]];
            if (backs?.[index]) lines.push([given.backName, given.written(backs[index]), { colour: 'var(--p-fall)' }]);
            if (!isBefore && at.compares && index < at.earlier) lines.push([given.beforeMarks?.[index] ?? '', given.written(given.before[index] ?? 0), { colour: 'var(--p-text)', shape: 'level' }]);
            if (orders?.[index] !== undefined && orders[index] !== null) lines.push([given.ordersName, panels.amount(orders[index], 0)]);
            tip({ title: names?.[index] ?? '', lines, note: value === null ? WORDS.has_not_come_yet : '' }, box.left + across(middle(index, isBefore)), box.top + line - (value ?? 0) * scale);
        };

        let drag = null;
        host.addEventListener('pointerdown', (event) => {
            if (event.button || !at.given || event.target === whole) return;
            const handle = event.target.closest('.k-sky__handle'), place = placeOf(event) - offset();
            if (!handle && (place < -.4 || place > at.count + .4)) return;
            const isInside = place >= at.from && place <= at.to + 1;
            drag = { by: handle?.dataset.edge || (isInside && !isWhole() ? 'move' : 'new'), start: place, from: at.from, to: at.to, hasMoved: false };
            host.setPointerCapture(event.pointerId);
            host.classList.add('is-held');
            if (!handle) event.preventDefault();
            hover(-1);
        });
        host.addEventListener('pointermove', (event) => {
            if (!at.given) return;
            if (!drag) {
                if (event.pointerType !== 'touch') hover(event.target.closest('.k-sky__tag') ? -1 : indexAt(placeOf(event)));
                return;
            }
            const place = placeOf(event) - offset(), most = at.count - 1;
            if (Math.abs(place - drag.start) > .35) drag.hasMoved = true;
            if (!drag.hasMoved) return;
            if (drag.by === 'from') return choose(clamp(Math.round(place), 0, at.to), at.to);
            if (drag.by === 'to') return choose(at.from, clamp(Math.round(place) - 1, at.from, most));
            if (drag.by === 'move') {
                const by = clamp(Math.round(place - drag.start), -drag.from, most - drag.to);
                return choose(drag.from + by, drag.to + by);
            }
            return choose(clamp(Math.floor(drag.start), 0, most), clamp(Math.floor(place), 0, most));
        });
        const letGo = (event) => {
            if (!drag) return;
            const { by, hasMoved, start } = drag;
            drag = null;
            host.classList.remove('is-held');
            if (event.type !== 'pointerup' || hasMoved || by === 'from' || by === 'to') return;
            // One press on a column shows it alone; the same press again shows the whole period.
            const index = clamp(Math.floor(start), 0, at.count - 1);
            at.from === index && at.to === index ? choose(0, at.count - 1) : choose(index, index);
        };
        host.addEventListener('pointerup', letGo);
        host.addEventListener('pointercancel', letGo);
        host.addEventListener('pointerleave', () => { if (!drag) hover(-1); });
        // From the keyboard a column is read as it is under a hand; Enter shows it alone, Escape leaves it.
        host.tabIndex = 0;
        host.addEventListener('keydown', (event) => {
            if (event.target !== host || !at.given) return;
            const forward = isRtl(host) ? -1 : 1, all = at.earlier + at.count;
            const by = { ArrowRight: forward, ArrowLeft: -forward, Home: -all, End: all }[event.key];
            if (event.key === 'Escape') { hover(-1); if (!isWhole()) choose(0, at.count - 1); return; }
            if (event.key === 'Enter' && at.hover >= at.earlier) { choose(at.hover - at.earlier, at.hover - at.earlier); return; }
            if (!by) return;
            event.preventDefault();
            hover(clamp(at.hover < 0 ? at.earlier + at.from : at.hover + by, 0, all - 1));
        });
        host.addEventListener('blur', () => hover(-1));
        handles.forEach((handle) => handle.addEventListener('keydown', (event) => {
            const forward = isRtl(host) ? -1 : 1, most = at.count - 1;
            const by = { ArrowRight: forward, ArrowLeft: -forward, ArrowUp: 1, ArrowDown: -1, PageUp: 7, PageDown: -7, Home: -999, End: 999 }[event.key];
            if (event.key === 'Escape' && !isWhole()) return choose(0, most);
            if (!by || !at.given) return;
            event.preventDefault();
            handle.dataset.edge === 'from' ? choose(clamp(at.from + by, 0, at.to), at.to) : choose(at.from, clamp(at.to + by, at.from, most));
        }));

        return {
            // given: { name, backName, ordersName, words, labels, marks, longLabels, values, back, orders, beforeLabels, beforeMarks, beforeLongLabels, before, backBefore, ordersBefore, written }
            show: (given) => {
                const isFirst = !at.given;
                at.given = given;
                at.count = given.values.length;
                at.earlier = given.before?.length || 0;
                light = Array(at.count + at.earlier).fill(0);
                levels = 0;
                at.hover = -1;
                untip();
                handles.forEach((handle) => { handle.hidden = at.count < 3; });
                born = isStill() ? 1 : performance.now();
                if (!isFirst && !isStill()) swept = performance.now();
                choose(0, at.count - 1, 'new');
            },
            compare: (isOn) => { at.compares = isOn; ask(); },
            range: () => ({ from: at.from, to: at.to, isWhole: isWhole() }),
        };
    };

    // ==== A small drawing inside a figure: columns that stand, columns that hang, or a line that ends in a light.
    const spark = (host, { kind = 'bars', colour = '--p-muted' } = {}) => {
        host.classList.add('k-spark');
        let values = [], shown = [], from = [], started = 0, frame = 0;
        const paint = canvas(host, (pen, width, height) => {
            if (!shown.length) return;
            const inks = inksOf(host), tint = inks(colour), count = shown.length, isLine = kind === 'line';
            const most = Math.max(...shown, 1e-9), least = isLine ? Math.min(...shown) : 0, pad = isLine ? 7 : 0;
            const x = (index) => {
                const place = pad / 2 + ((index + .5) / count) * (width - pad * 1.5);
                return isRtl(host) ? width - place : place;
            };
            if (!isLine) {
                const thick = clamp((width / count) * .52, 1.4, 6);
                shown.forEach((value, index) => {
                    const tall = Math.max(value > 0 ? 1.5 : 0, (value / most) * (height - 2));
                    pen.fillStyle = ink(tint, .45 + .55 * (index / count));
                    const isHanging = kind === 'hanging';
                    bar(pen, x(index) - thick / 2, isHanging ? 0 : height - tall, thick, tall, isHanging ? [0, 0, thick / 2, thick / 2] : [thick / 2, thick / 2, 0, 0]);
                });
                return;
            }
            const y = (value) => height - 5 - ((value - least) / Math.max(1e-9, most - least)) * (height - 10);
            const points = shown.map((value, index) => [x(index), y(value)]);
            const stroke = pen.createLinearGradient(x(0), 0, x(count - 1), 0);
            [[0, 0], [.25, .75], [1, 1]].forEach(([stop, strength]) => stroke.addColorStop(stop, ink(tint, strength)));
            pen.strokeStyle = stroke;
            pen.lineWidth = 1.8;
            pen.lineJoin = 'round';
            pen.beginPath();
            points.forEach(([left, top], index) => {
                if (!index) return pen.moveTo(left, top);
                const [beforeLeft, beforeTop] = points[index - 1], half = (beforeLeft + left) / 2;
                return pen.bezierCurveTo(half, beforeTop, half, top, left, top);
            });
            pen.stroke();
            const [left, top] = points.at(-1);
            [[6, ink(tint, .22)], [2.8, ink(inks.isNight ? inks('--p-sand-hi') : tint)]].forEach(([radius, colour]) => {
                pen.fillStyle = colour;
                pen.beginPath();
                pen.arc(left, top, radius, 0, 7);
                pen.fill();
            });
        });
        const step = () => {
            const share = isStill() ? 1 : settle((performance.now() - started) / 380);
            shown = values.map((value, index) => mix(from[index] ?? 0, value, share));
            paint();
            frame = share < 1 ? requestAnimationFrame(step) : 0;
        };
        return (next) => {
            const wanted = known(next);
            from = wanted.length === values.length ? shown.slice() : wanted.map((value) => (kind === 'line' ? value : value * .6));
            values = wanted;
            shown = from.slice();
            started = performance.now();
            if (!frame) frame = requestAnimationFrame(step);
        };
    };

    // ==== When people order: a wall of niches seen from far, seven days by the hours of the day. The more orders, the more light in the niche.
    const heat = (host, { orders, days, name = WORDS.orders }) => {
        host.classList.add('k-heat');
        const most = Math.max(1, ...orders.flat());
        const level = (value, top) => (value === 0 ? 0 : clamp(Math.ceil((value / top) * 5), 1, 5));
        let grid = null, step = 0, on = null;
        const between = (hour) => `${String(hour).padStart(2, '0')}:00 – ${String((hour + step) % 24).padStart(2, '0')}:00`;
        const valueAt = (day, hour) => sum(orders[day].slice(hour, hour + step));
        const show = (cell) => {
            if (on === cell) return;
            on?.classList.remove('is-on');
            on = cell;
            if (!cell) return untip();
            cell.classList.add('is-on');
            const [day, hour] = [Number(cell.dataset.day), Number(cell.dataset.hour)], place = cell.getBoundingClientRect();
            return tip({ title: `${days[day]} ${between(hour)}`, lines: [[name, panels.amount(valueAt(day, hour), 0)]] }, place.left + place.width / 2, place.top);
        };
        const build = () => {
            const wanted = host.clientWidth < 560 ? 2 : 1;
            if (wanted === step || !host.clientWidth) return;
            step = wanted;
            on = null;
            const hours = Array.from({ length: 24 / step }, (none, index) => index * step);
            const top = Math.max(1, ...orders.flatMap((row, day) => hours.map((hour) => valueAt(day, hour))));
            let peak = [0, 0, 0];
            grid = create('div', 'k-heat__grid');
            grid.style.setProperty('--k-hours', hours.length);
            grid.tabIndex = 0;
            grid.setAttribute('role', 'img');
            orders.forEach((row, day) => {
                grid.append(create('span', 'k-heat__day', days[day]));
                hours.forEach((hour) => {
                    const cell = create('i'), value = valueAt(day, hour);
                    cell.dataset.day = day;
                    cell.dataset.hour = hour;
                    cell.dataset.level = level(value, top);
                    if (value > peak[0]) peak = [value, day, hour];
                    grid.append(cell);
                });
            });
            grid.append(create('span'));
            hours.forEach((hour) => grid.append(create('span', 'k-heat__hour', hour % 6 === 0 || hour === 21 ? String(hour) : '')));
            const highest = grid.querySelector(`i[data-day="${peak[1]}"][data-hour="${peak[2]}"]`);
            if (peak[0]) highest.classList.add('is-peak');
            const said = `${WORDS.busiest_time}: ${days[peak[1]]} ${between(peak[2])}`;
            grid.setAttribute('aria-label', said);
            const foot = create('p', 'k-heat__foot');
            const words = create('span', '', `${WORDS.busiest_time} `);
            words.append(create('b', '', `${days[peak[1]]} ${between(peak[2])}`));
            const key = create('span', 'k-heat__key');
            const levels = [1, 2, 3, 4, 5].map((strength) => [strength, Math.floor(((strength - 1) * top) / 5) + 1, Math.floor((strength * top) / 5)]).filter(([, first, last]) => last >= first);
            key.append(create('span', '', `${name}: ${levels[0][1]}`), ...levels.map(([strength, first, last]) => {
                const mark = create('i');
                mark.dataset.level = strength;
                mark.dataset.kTip = first === last ? String(first) : `${first} – ${last}`;
                return mark;
            }), create('span', '', panels.amount(top, 0)));
            foot.append(peak[0] ? words : create('span', '', WORDS.no_orders_yet), key);
            host.replaceChildren(grid, foot);
            grid.addEventListener('pointerover', (event) => { if (event.target.matches('i')) show(event.target); });
            grid.addEventListener('pointerleave', () => show(null));
            grid.addEventListener('blur', () => show(null));
            grid.addEventListener('keydown', (event) => {
                const forward = isRtl(host) ? -step : step;
                const by = { ArrowRight: [0, forward], ArrowLeft: [0, -forward], ArrowUp: [-1, 0], ArrowDown: [1, 0] }[event.key];
                if (event.key === 'Escape') return show(null);
                if (!by) return;
                event.preventDefault();
                const [day, hour] = on ? [Number(on.dataset.day) + by[0], Number(on.dataset.hour) + by[1]] : [peak[1], peak[2]];
                show(grid.querySelector(`i[data-day="${clamp(day, 0, 6)}"][data-hour="${clamp(hour, 0, 24 - step)}"]`));
            });
        };
        host.kHeatWatch?.disconnect();
        host.kHeatWatch = new ResizeObserver(build);
        host.kHeatWatch.observe(host);
        build();
        return { most };
    };

    // ==== The road of the orders. The page writes the stops with their figures; here the road is drawn through them, lying on a wide page and standing on a phone.
    const ENDS = {
        store: '<path d="M3 60V27a29 24 0 0 1 58 0v33"/><path d="M-3 60h70"/><path d="M3 42h58M3 24.5h58" class="is-quiet"/><rect x="10" y="47" width="14" height="13" rx="2" class="is-lit"/><rect x="28" y="50" width="11" height="10" rx="2"/><rect x="43" y="45" width="12" height="15" rx="2"/><rect x="12" y="30" width="11" height="12" rx="2"/><rect x="27" y="33" width="16" height="9" rx="2" class="is-lit"/><rect x="47" y="31" width="8" height="11" rx="2"/><path d="M25 14.5a7 7 0 0 1 14 0v3H25Z"/>',
        door: '<path class="is-glow" d="M12 60V29a19 19 0 0 1 38 0v31Z"/><path d="M12 60V29a19 19 0 0 1 38 0v31"/><path d="M-1 60h66"/><path d="M19 60V31a12 12 0 0 1 24 0v29"/><circle cx="37.5" cy="45" r="1.6" class="is-dot"/><path d="M31 2.5v7"/><path d="M5 60v-9M57 60v-9" class="is-quiet"/><path d="M5 51c-4-3-4-8 0-12 4 4 4 9 0 12ZM57 51c-4-3-4-8 0-12 4 4 4 9 0 12Z"/>',
    };
    const wayThrough = (points, isTall) => points.reduce((way, [x, y], index) => {
        if (!index) return `M${x} ${y}`;
        const [beforeX, beforeY] = points[index - 1];
        return isTall
            ? `${way}C${beforeX} ${(beforeY + y) / 2} ${x} ${(beforeY + y) / 2} ${x} ${y}`
            : `${way}C${(beforeX + x) / 2} ${beforeY} ${(beforeX + x) / 2} ${y} ${x} ${y}`;
    }, '');
    const road = (host) => {
        const stops = [...host.querySelectorAll('.k-road__stop')], leaves = [...host.querySelectorAll('.k-road__exit')], all = host.querySelector('.k-road__all');
        const sheet = svg('svg', { class: 'k-road__sheet', 'aria-hidden': 'true' });
        host.prepend(sheet);
        const run = nameFor('run');
        let lines = [], dot = null, places = [], long = 1, lights = [], lastDoor = null, size = '';
        const place = (share) => {
            if (!lines.length) return;
            const at = lines[0].getPointAtLength(clamp(share, 0, 1) * long);
            dot.setAttribute('transform', `translate(${at.x} ${at.y})`);
            lines.forEach((line) => { line.style.strokeDashoffset = long * (1 - clamp(share, 0, 1)); });
            lights.forEach((light, index) => {
                const isLit = share >= places[index] - .004;
                light.classList.toggle('is-lit', isLit);
                stops[index].classList.toggle('is-lit', isLit);
            });
            lastDoor?.classList.toggle('is-lit', share > .985);
        };
        const go = follow(place, { speed: 4.2, near: 1e-3 });
        const draw = () => {
            const [width, height] = [host.clientWidth, host.clientHeight];
            if (!width || !height) return;
            size = `${width}x${height}`;
            const box = host.getBoundingClientRect(), isTall = getComputedStyle(host).getPropertyValue('--k-road').trim() === 'tall';
            const points = stops.map((stop) => {
                const mark = stop.querySelector('.k-road__mark').getBoundingClientRect();
                return [mark.left + mark.width / 2 - box.left, mark.top + mark.height / 2 - box.top];
            });
            const turn = isRtl(host) ? -1 : 1;
            const [first, last] = [points[0], points.at(-1)];
            const lead = all ? all.offsetWidth + 4 : 70;
            const start = isTall ? [first[0], 2] : [isRtl(host) ? width - lead : lead, first[1] + 10];
            const end = isTall ? [last[0], height - 2] : [isRtl(host) ? 58 : width - 58, last[1] + 10];
            const way = wayThrough([start, ...points, end], isTall);
            sheet.setAttribute('viewBox', `0 0 ${width} ${height}`);
            const stopsOf = [[0, 'var(--p-sand)', .25], [.5, 'var(--p-sand)', 1], [1, 'var(--p-sand-hi)', 1]].map(([offset, colour, strength]) => svg('stop', { offset, 'stop-color': colour, 'stop-opacity': strength }));
            const paint = svg('linearGradient', { id: run, gradientUnits: 'userSpaceOnUse', x1: start[0], y1: start[1], x2: isTall ? start[0] : end[0], y2: isTall ? end[1] : start[1] }, ...stopsOf);
            const glow = svg('radialGradient', { id: `${run}-glow` }, ...[[0, 'var(--p-sand-hi)', .75], [.4, 'var(--p-sand)', .28], [1, 'var(--p-sand)', 0]].map(([offset, colour, strength]) => svg('stop', { offset, 'stop-color': colour, 'stop-opacity': strength })));
            const exits = leaves.map((leave) => {
                const mark = leave.querySelector('.k-road__mark').getBoundingClientRect();
                const [x, y] = [mark.left + mark.width / 2 - box.left, mark.top + mark.height / 2 - box.top];
                const from = points[Number(leave.dataset.after)] || last;
                const path = isTall ? `M${from[0]} ${from[1] + 14}C${from[0]} ${y} ${from[0] + turn * 12} ${y} ${x} ${y}` : `M${x - turn * 20} ${from[1] + 1}C${x + turn * 3} ${from[1] + 5} ${x - turn * 12} ${y - 6} ${x} ${y}`;
                return svg('g', { class: leave.querySelector('[aria-current]') ? 'is-at' : null }, svg('path', { class: 'k-road__leave', d: path }), svg('circle', { class: 'k-road__end', cx: x, cy: y, r: 2.6 }));
            });
            lights = points.map(([x, y]) => svg('g', { class: 'k-road__light' }, svg('circle', { class: 'k-road__ring', cx: x, cy: y, r: 10 }), svg('circle', { class: 'k-road__core', cx: x, cy: y, r: 4.5 })));
            lines = ['k-road__run', 'k-road__glow is-wide', 'k-road__glow'].map((className) => svg('path', { class: className, d: way, stroke: className === 'k-road__run' ? `url(#${run})` : null }));
            dot = svg('g', { class: 'k-road__dot' }, svg('circle', { r: 24, fill: `url(#${run}-glow)` }), svg('circle', { r: 6.5, class: 'k-road__point' }));
            // What comes back goes the other way: from the door of the customer to the shop.
            const ends = (host.dataset.kRoadFrom === 'door' ? ['door', 'store'] : ['store', 'door']).map((name, index) => [name, index]);
            const art = isTall ? [] : ends.slice(all ? 1 : 0).map(([name, index]) => {
                const drawn = picture(`<g class="k-road__art${index ? ' is-door' : ''}">${ENDS[name]}</g>`).firstChild;
                const isLeft = (index === 0) !== isRtl(host);
                drawn.setAttribute('transform', `translate(${isLeft ? 4 : width - 66} ${(index ? end : start)[1] - 44})`);
                return drawn;
            });
            lastDoor = art.at(-1);
            sheet.replaceChildren(svg('defs', {}, paint, glow), ...art, ...exits, svg('path', { class: 'k-road__base', d: way }), lines[1], lines[2], lines[0], ...lights, dot);
            long = lines[0].getTotalLength();
            lines.forEach((line) => { line.style.strokeDasharray = `${long} ${long}`; });
            const along = isTall ? 1 : 0, forward = Math.sign(end[along] - start[along]);
            places = points.map((point) => {
                let [from, to] = [0, long];
                for (let round = 0; round < 18; round++) {
                    const middle = (from + to) / 2, at = lines[0].getPointAtLength(middle);
                    ((isTall ? at.y : at.x) - point[along]) * forward < 0 ? from = middle : to = middle;
                }
                return from / long;
            });
            place(go.value());
        };
        draw();
        keepDrawn(host, draw);
        new ResizeObserver(() => { if (size !== `${host.clientWidth}x${host.clientHeight}`) draw(); }).observe(host);
        // An order that stands at one stop lights the road up to there; the list of all orders lights all of it.
        const until = host.dataset.kRoadAt;
        const rest = () => (until === undefined ? 1 : places[Number(until)] ?? 1);
        stops.forEach((stop, index) => {
            const enter = () => { go.speed(9); go(places[index]); host.classList.add('is-picked'); stop.classList.add('is-on'); };
            const leave = () => { go(rest()); host.classList.remove('is-picked'); stop.classList.remove('is-on'); };
            [['pointerenter', enter], ['pointerleave', leave], ['focusin', enter], ['focusout', leave]].forEach(([event, act]) => stop.addEventListener(event, act));
        });
        // Where the road parts a list, the light comes from the part that was read before and not from the beginning again.
        if (all) {
            const before = sessionStorage.getItem('k-road');
            sessionStorage.setItem('k-road', String(rest()));
            go(before === null ? rest() : Number(before), true);
            go.speed(6);
            const strip = host.parentElement, here = host.querySelector('[aria-current]');
            if (here && strip.scrollWidth > strip.clientWidth) {
                const [part, frame] = [here.getBoundingClientRect(), strip.getBoundingClientRect()];
                strip.scrollLeft += part.left + part.width / 2 - frame.left - frame.width / 2;
            }
        }
        setTimeout(() => go(rest()), all ? 60 : 260);
        return { again: () => { go(0, true); go.speed(4.2); go(rest()); } };
    };

    // ==== The goal of the month: the way of the moon from one end of the month to the other. The ticks are its days.
    const goal = (host) => {
        host.classList.add('k-goal__sky');
        const [middle, high, radius] = [200, 176, 158];
        const ids = ['hatch', 'light', 'glow', 'dome'].map(nameFor);
        const sheet = svg('svg', { viewBox: '0 0 400 190', 'aria-hidden': 'true' });
        host.append(sheet);
        let done = null, moon = null, long = 1, days = 30, today = 1, hidden = false;
        const angle = (share) => (isRtl(host) ? -share * Math.PI : Math.PI + share * Math.PI);
        const place = (share) => {
            if (!done) return;
            const at = clamp(share, 0, 1), [x, y] = polar(middle, high, radius, angle(at));
            done.style.strokeDashoffset = long * (1 - at);
            moon.setAttribute('transform', `translate(${neat(x)} ${neat(y)})`);
        };
        const go = follow(place, { speed: 4.6 });
        const draw = () => {
            const way = arc(middle, high, radius, angle(0), angle(1));
            const ticks = Array.from({ length: days }, (none, index) => {
                const isToday = index + 1 === today, turn = angle((index + 1) / days);
                const [from, to] = [polar(middle, high, radius + (isToday ? 19 : 9), turn), polar(middle, high, radius + (isToday ? 28 : 13), turn)];
                return `<path class="k-goal__day${index < today ? ' is-past' : ''}${isToday ? ' is-today' : ''}" d="M${from.join(' ')}L${to.join(' ')}"/>`;
            }).join('');
            sheet.replaceChildren(...picture(`<defs>
                <pattern id="${ids[0]}" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(-45)"><rect width="2.2" height="7" class="k-goal__hatch"/></pattern>
                <linearGradient id="${ids[1]}" x1="${isRtl(host) ? 1 : 0}" x2="${isRtl(host) ? 0 : 1}"><stop offset="0" stop-color="var(--p-sand-lo)" stop-opacity=".5"/><stop offset="1" stop-color="var(--p-sand)"/></linearGradient>
                <radialGradient id="${ids[2]}"><stop offset="0" stop-color="var(--p-sand-hi)" stop-opacity=".5"/><stop offset=".5" stop-color="var(--p-sand)" stop-opacity=".16"/><stop offset="1" stop-color="var(--p-sand)" stop-opacity="0"/></radialGradient>
                <linearGradient id="${ids[3]}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--p-sand)" stop-opacity="0"/><stop offset="1" stop-color="var(--p-sand)" stop-opacity=".16"/></linearGradient></defs>
                <path d="${arc(middle, high, radius - 8, angle(0), angle(1))}Z" fill="url(#${ids[3]})"/>${ticks}
                <path d="${way}" class="k-goal__rest" stroke="url(#${ids[0]})"/><path d="${way}" class="k-goal__done" stroke="url(#${ids[1]})"/><path class="k-goal__ground" d="M14 ${high}H386"/>
                <g class="k-goal__moon"><circle r="30" fill="url(#${ids[2]})"/><circle r="14" class="k-goal__disc"/><path class="k-goal__crescent" d="${isRtl(host) ? 'M8.66 -11A14 14 0 1 0 11.93 7.33A11.5 11.5 0 0 1 8.66 -11Z' : 'M-8.66 -11A14 14 0 1 1 -11.93 7.33A11.5 11.5 0 0 0 -8.66 -11Z'}"/></g>`).childNodes);
            done = sheet.querySelector('.k-goal__done');
            moon = sheet.querySelector('.k-goal__moon');
            moon.style.display = hidden ? 'none' : '';
            long = done.getTotalLength();
            done.style.strokeDasharray = `${long} ${long}`;
            place(go.value());
        };
        draw();
        keepDrawn(host, draw);
        return (share, { daysInAll = days, dayNow = today } = {}) => {
            [days, today, hidden] = [daysInAll, dayNow, share === null];
            draw();
            go(share ?? 0);
        };
    };

    // ==== The stock: every bottle is some hundreds of products. Full, nearly empty, and the empty ones only drawn round.
    const BOTTLES = {
        square: { glass: 'M7 37a4 4 0 0 1 4-4h22a4 4 0 0 1 4 4v48a5 5 0 0 1-5 5H12a5 5 0 0 1-5-5Z', hollow: 'M10.5 38a1.5 1.5 0 0 1 1.5-1.5h20a1.5 1.5 0 0 1 1.5 1.5v46a2.5 2.5 0 0 1-2.5 2.5H13a2.5 2.5 0 0 1-2.5-2.5Z', top: 36.5, neck: 'M17 26h10v7H17Z', cap: 'M14 9.5a2.5 2.5 0 0 1 2.5-2.5h11a2.5 2.5 0 0 1 2.5 2.5V26H14Z', shine: '14 42v30' },
        round: { glass: 'M22 50a20 20 0 0 1 11.6 36.3A9 9 0 0 1 28 90H16a9 9 0 0 1-5.6-3.7A20 20 0 0 1 22 50Z', hollow: 'M22 53.5a16.5 16.5 0 0 1 9.6 29.9 6 6 0 0 1-4.1 3.1H16.5a6 6 0 0 1-4.1-3.1A16.5 16.5 0 0 1 22 53.5Z', top: 53.5, neck: 'M18 42h8v9h-8Z', cap: 'M22 24a9 9 0 0 1 4.5 16.8V43h-9v-2.2A9 9 0 0 1 22 24Z', shine: '10 66a13 13 0 0 0-.5 9' },
        drop: { glass: 'M12 45a8 8 0 0 1 5-7h10a8 8 0 0 1 5 7v40a5 5 0 0 1-5 5H17a5 5 0 0 1-5-5Z', hollow: 'M15.5 46a5 5 0 0 1 2.5-4.5h8a5 5 0 0 1 2.5 4.5v38a2.5 2.5 0 0 1-2.5 2.5h-8a2.5 2.5 0 0 1-2.5-2.5Z', top: 41.5, neck: 'M16 30h12v8H16Z', cap: 'M19 8.5a3 3 0 0 1 6 0L26.5 22H28v8H16v-8h1.5Z', shine: '18.5 48v26' },
        jar: { glass: 'M5 67a3 3 0 0 1 3-3h28a3 3 0 0 1 3 3v17a6 6 0 0 1-6 6H11a6 6 0 0 1-6-6Z', hollow: 'M8.5 67.5h27V83.5a3 3 0 0 1-3 3h-21a3 3 0 0 1-3-3Z', top: 67.5, neck: '', cap: 'M4 55a3 3 0 0 1 3-3h30a3 3 0 0 1 3 3v9H4Z', shine: '12 70v10' },
        pump: { glass: 'M9 46a8 8 0 0 1 8-8h10a8 8 0 0 1 8 8v39a5 5 0 0 1-5 5H14a5 5 0 0 1-5-5Z', hollow: 'M12.5 47a5.5 5.5 0 0 1 5.5-5.5h8a5.5 5.5 0 0 1 5.5 5.5v37a2.5 2.5 0 0 1-2.5 2.5H15a2.5 2.5 0 0 1-2.5-2.5Z', top: 41.5, neck: 'M16 31h12v7H16Z', cap: 'M7 17a3 3 0 0 1 3-3h15a2 2 0 0 1 2 2v3h-3v12h-4V20H7Z', shine: '16 50v24' },
    };
    const ROW = ['drop', 'square', 'round', 'pump', 'jar', 'square', 'drop', 'round', 'square', 'pump', 'drop', 'jar', 'square', 'round', 'drop', 'square', 'pump', 'square', 'round', 'drop', 'jar', 'square', 'pump', 'round'];
    const liquids = (ids) => `<linearGradient id="${ids.full}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--p-liquid-1)"/><stop offset=".55" stop-color="var(--p-liquid-2)"/><stop offset="1" stop-color="var(--p-liquid-3)"/></linearGradient>
        <linearGradient id="${ids.low}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--p-sand-hi)"/><stop offset="1" stop-color="var(--p-sand)"/></linearGradient>
        <linearGradient id="${ids.cap}" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#8f6a3a"/><stop offset=".3" stop-color="#f3dcb4"/><stop offset=".55" stop-color="#c9a77e"/><stop offset="1" stop-color="#7f5e34"/></linearGradient>
        <pattern id="${ids.void}" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(-45)"><rect width="2" height="6" fill="var(--p-fall)" opacity=".55"/></pattern>`;
    const bottle = (shape, level, state, ids, x = 0, order = 0) => {
        const { glass, hollow, top, neck, cap, shine } = BOTTLES[shape];
        const clip = nameFor('hollow'), room = 86.5 - top, tall = room * level, y = 86.5 - tall;
        const inside = level > 0
            ? `<clipPath id="${clip}"><path d="${hollow}"/></clipPath><g clip-path="url(#${clip})"><g class="k-bottle__liquid" style="--k-fall:${Math.round(tall + 3)}px" fill="url(#${state === 'low' ? ids.low : ids.full})"><rect y="${y}" width="44" height="${tall + 2}"/><rect class="k-bottle__face" y="${y}" width="44" height="1.8"/></g></g>`
            : `<path class="k-bottle__void" d="${hollow}" fill="url(#${ids.void})"/>`;
        return `<g class="k-bottle is-${state}" style="--k-turn:${order}" transform="translate(${x} 0)"><ellipse class="k-bottle__pool" cx="22" cy="91" rx="25" ry="4.5"/><path class="k-bottle__glass" d="${glass}"/>${inside}${neck ? `<path class="k-bottle__neck" d="${neck}"/>` : ''}<path class="k-bottle__cap" d="${cap}"${state === 'gone' ? '' : ` fill="url(#${ids.cap})"`}/><path class="k-bottle__shine" d="M${shine}"/></g>`;
    };
    // `groups` are [state, how many, words, note]; one bottle stands for a round number of products, written by `each`.
    const shelf = (host, { groups, each }) => {
        host.classList.add('k-shelf__stage');
        const ids = Object.fromEntries(['full', 'low', 'cap', 'void'].map((name) => [name, nameFor(name)]));
        const all = groups.reduce((total, [, count]) => total + count, 0);
        let kept = 0;
        const draw = () => {
            const width = host.clientWidth;
            if (!width || !all) return;
            const most = clamp(Math.floor((width - 170) / 48), 6, 22);
            kept = width;
            const holds = [1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000, 2500, 5000, 10000, 20000, 50000, 100000].find((size) => all / size <= most) || Math.ceil(all / most);
            const standing = groups.map(([state, count, words, note]) => ({ state, count, words, note, bottles: count ? Math.max(1, Math.round(count / holds)) : 0 })).filter(({ bottles }) => bottles);
            const step = 47, aisle = clamp(width * .07, 26, 92);
            let x = 12, order = 0, drawn = '';
            standing.forEach((group, index) => {
                if (index) x += aisle;
                group.start = x;
                for (let number = 0; number < group.bottles; number++, order++, x += step) {
                    drawn += bottle(ROW[order % ROW.length], { full: [.9, .82, .94, .86][number % 4], low: .16, gone: 0 }[group.state], group.state, ids, x, order);
                }
                group.end = x;
            });
            const wide = x + 10;
            const sheet = picture(`<defs>${liquids(ids)}</defs><g${isRtl(host) ? ` transform="translate(${wide} 0) scale(-1 1)"` : ''}>${drawn}</g>`);
            sheet.setAttribute('viewBox', `0 0 ${wide} 100`);
            sheet.setAttribute('aria-hidden', 'true');
            const labels = create('div', 'k-shelf__labels');
            standing.forEach(({ state, count, words, note, start }) => {
                const label = create('div', `k-shelf__label is-${state}`);
                label.style.insetInlineStart = `${(start / wide) * 100}%`;
                label.append(create('b', '', panels.amount(count, 0)), create('span', '', words));
                if (note) label.append(create('em', '', note));
                label.addEventListener('pointerenter', () => { host.dataset.on = state; });
                label.addEventListener('pointerleave', () => { delete host.dataset.on; });
                labels.append(label);
            });
            host.replaceChildren(sheet, create('i', 'k-shelf__board'), labels);
            // A name stands under its bottles as far as there is room: the last one ends with the shelf, and none runs into the next.
            let until = width;
            [...labels.children].reverse().forEach((label, back) => {
                const from = Math.max(0, Math.min((standing[standing.length - 1 - back].start / wide) * width, until - label.offsetWidth));
                if (getComputedStyle(label).position === 'absolute') label.style.insetInlineStart = `${from}px`;
                until = from - 18;
            });
            each?.(holds);
        };
        draw();
        keepDrawn(host, draw);
        new ResizeObserver(() => { if (Math.abs(host.clientWidth - kept) > 24) draw(); }).observe(host);
        whenSeen(host, () => host.classList.add('is-in'));
    };

    // One bottle for one thing: `data-k-bottle` names its shape, `data-k-level` says how full it is from 0 to 1, `data-k-state` that it is full, low or gone.
    const pour = (host, { level = Number(host.dataset.kLevel || 0), state = host.dataset.kState || 'full' } = {}) => {
        const ids = Object.fromEntries(['full', 'low', 'cap', 'void'].map((name) => [name, nameFor(name)]));
        const sheet = picture(`<defs>${liquids(ids)}</defs>${bottle(host.dataset.kBottle || 'drop', state === 'gone' ? 0 : clamp(level, .05, 1), state, ids)}`);
        sheet.setAttribute('viewBox', '0 5 44 92');
        sheet.setAttribute('aria-hidden', 'true');
        Object.assign(host.dataset, { kLevel: level, kState: state });
        host.classList.remove('is-in');
        host.replaceChildren(sheet);
        whenSeen(host, () => host.classList.add('is-in'));
    };

    // Light rises in a drawing once, when it is first seen. Until then, and without motion, it stands complete.
    const whenSeen = (host, act) => {
        if (isStill()) return act();
        const seen = new IntersectionObserver((entries) => {
            if (!entries.some((entry) => entry.isIntersecting)) return;
            seen.disconnect();
            requestAnimationFrame(act);
        }, { threshold: .12 });
        seen.observe(host);
        return undefined;
    };

    // ==== Parts of a whole as a ring with gaps. The part under the hand opens and its figure stands in the middle.
    // parts: [{ name, value, written, note, isHatched }], whole: { name, written, note }
    const ring = (host, { parts, whole, colours = [1, 2, 3, 4, 5, 6].map((number) => `var(--p-chart-${number})`) }) => {
        host.classList.add('k-ring');
        const all = sum(parts.map(({ value }) => value)) || 1, hatch = nameFor('hatch');
        const sheet = svg('svg', { viewBox: '0 0 220 220', 'aria-hidden': 'true' });
        const heart = create('div', 'k-ring__heart');
        const [name, figure, note] = [create('span'), create('b'), create('em')];
        heart.append(name, figure, note);
        const drawing = create('div', 'k-ring__drawing');
        drawing.append(sheet, heart);
        const list = create('ul', 'k-ring__list');
        parts.forEach((part, index) => {
            const line = create('li');
            line.tabIndex = 0;
            const mark = create('i', part.isHatched ? 'is-hatched' : '');
            mark.style.backgroundColor = colours[index % colours.length];
            line.append(mark, create('span', '', part.name), create('b', '', `${panels.amount((part.value / all) * 100, 1)}%`));
            [['pointerenter', index], ['pointerleave', -1], ['focus', index], ['blur', -1]].forEach(([event, choice]) => line.addEventListener(event, () => pick(choice)));
            list.append(line);
        });
        const pick = (index) => {
            const part = parts[index] || whole;
            host.classList.toggle('is-picked', index >= 0);
            [...sheet.querySelectorAll('.k-ring__part'), ...list.children].forEach((element) => element.classList.toggle('is-on', Number(element.dataset.part ?? [...list.children].indexOf(element)) === index));
            name.textContent = part.name;
            figure.textContent = part.written;
            note.textContent = part.note || '';
        };
        const draw = () => {
            const turn = isRtl(host) ? -1 : 1, gap = parts.filter(({ value }) => value > 0).length > 1 ? .045 : 0;
            let from = -Math.PI / 2;
            const drawn = parts.map((part, index) => {
                const span = Math.min((part.value / all) * Math.PI * 2, Math.PI * 2 - .001);
                if (span <= 0) return null;
                const way = arc(110, 110, 88, from + turn * Math.min(gap, span * .4) / 2, from + turn * (span - Math.min(gap, span * .4) / 2));
                from += turn * span;
                const group = svg('g', { class: 'k-ring__part', 'data-part': index }, svg('path', { d: way, stroke: colours[index % colours.length] }), part.isHatched ? svg('path', { d: way, stroke: `url(#${hatch})` }) : null);
                group.addEventListener('pointerenter', () => pick(index));
                group.addEventListener('pointerleave', () => pick(-1));
                return group;
            });
            const pattern = svg('pattern', { id: hatch, width: 8, height: 8, patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(-45)' }, svg('rect', { width: 3, height: 8, fill: 'var(--p-hatch)' }));
            sheet.replaceChildren(svg('defs', {}, pattern), ...drawn.filter(Boolean));
        };
        host.replaceChildren(drawing, list);
        draw();
        pick(-1);
        keepDrawn(host, draw);
    };

    // ==== Two rings of one chain, as in the double O of the name: two sources, each as large as its share.
    const linked = (host, sources) => {
        host.classList.add('k-linked');
        const [large, small] = [...sources].sort((one, other) => other.value - one.value);
        const all = large.value + small.value || 1, light = nameFor('light');
        const sheet = svg('svg', { viewBox: '0 0 380 200', 'aria-hidden': 'true' });
        const say = ({ name, value, note }, className) => {
            const words = create('div', className);
            words.append(create('b', '', `${panels.amount((value / all) * 100, 0)}%`), create('span', '', name), create('em', '', note));
            return words;
        };
        host.replaceChildren(sheet, say(large, 'k-linked__large'), say(small, 'k-linked__small'));
        const draw = () => {
            const flip = (x) => (isRtl(host) ? 380 - x : x), turn = isRtl(host) ? -1 : 1;
            const [wide, slim] = [84, clamp(84 * Math.sqrt(small.value / Math.max(1, large.value)), 16, 84)];
            const [x, y, otherX, otherY] = [flip(114), 100, flip(114 + wide + slim - 14), 118];
            const over = (from, to) => (turn > 0 ? [from, to] : [Math.PI - from, Math.PI - to]);
            sheet.replaceChildren(...picture(`<defs><linearGradient id="${light}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--p-em-hi)"/><stop offset="1" stop-color="var(--p-em)"/></linearGradient></defs>
                <circle cx="${x}" cy="${y}" r="${wide}" class="k-linked__one" stroke="url(#${light})"/><circle cx="${otherX}" cy="${otherY}" r="${slim}" class="k-linked__other"/>
                <path class="k-linked__cut" d="${arc(x, y, wide, ...over(.28, .62))}"/><path class="k-linked__one" stroke="url(#${light})" d="${arc(x, y, wide, ...over(.24, .66))}"/>`).childNodes);
        };
        draw();
        keepDrawn(host, draw);
    };

    // ==== How a sum came to be: every part begins where the one before it ended, and what is taken away hangs back in the colour of what falls.
    // parts: [{ name, value, written, isTakenAway }], whole: { name, value, written }
    const falls = (host, { parts, whole }) => {
        host.classList.add('k-falls');
        let reached = 0;
        const lines = parts.filter(({ value }) => value).map((part) => {
            const from = reached;
            reached += part.isTakenAway ? -part.value : part.value;
            return { ...part, from, to: reached };
        });
        lines.push({ ...whole, from: 0, to: whole.value, isSum: true });
        const ends = lines.flatMap(({ from, to }) => [from, to]);
        const [least, most] = [Math.min(0, ...ends), Math.max(...ends, 1e-9)];
        const share = (value) => (value - least) / (most - least);
        const list = create('ol', 'k-falls__list');
        list.append(...lines.map(({ name, written, from, to, isTakenAway, isSum }, index) => {
            const line = create('li', `k-falls__part${isTakenAway ? ' is-away' : ''}${isSum ? ' is-sum' : ''}`);
            line.style.setProperty('--k-from', neat(share(Math.min(from, to)) * 100));
            line.style.setProperty('--k-wide', Math.max(.6, neat(Math.abs(share(to) - share(from)) * 100)));
            line.style.setProperty('--k-turn', index);
            const track = create('span', 'k-falls__track');
            track.append(create('i'));
            line.append(create('span', 'k-falls__name', name), track, create('b', 'k-falls__value', written));
            return line;
        }));
        host.replaceChildren(list);
        host.classList.add('is-waiting');
        whenSeen(host, () => host.classList.remove('is-waiting'));
    };

    // ==== The same figures as a table, for whoever would rather read than look.
    const table = (host, { caption, heads, rows }) => {
        const sheet = create('table', 'k-figures-table');
        sheet.append(create('caption', 'visually-hidden', caption));
        const head = create('tr');
        heads.forEach((words) => { const cell = create('th', '', words); cell.scope = 'col'; head.append(cell); });
        const body = create('tbody');
        rows.forEach(([first, ...rest]) => {
            const row = create('tr'), name = create('th', '', first);
            name.scope = 'row';
            row.append(name, ...rest.map((words) => create('td', '', words)));
            body.append(row);
        });
        const top = create('thead');
        top.append(head);
        sheet.append(top, body);
        host.replaceChildren(sheet);
    };

    // ==== Lines over time, for the pages that hand over their series ready made: { series: [{ name, data }], labels, written }.
    // Each line wears its colour, its name stands above, and every place says all its figures under a hand or from the keyboard.
    const lineChart = (host, { series, labels, written }) => {
        const room = { end: 12, top: 14, foot: 30 }, count = labels.length;
        const colours = series.map((line, index) => `var(--p-chart-${(index % 6) + 1})`);
        let on = -1, start = 48, paint = null;
        const across = (index, width) => {
            const place = start + (count < 2 ? .5 : index / (count - 1)) * (width - start - room.end);
            return isRtl(host) ? width - place : place;
        };
        const draw = (pen, width, height) => {
            const inks = inksOf(host), all = series.flatMap(({ data }) => known(data).map(Number)), most = Math.max(...all, 0) || 1, least = Math.min(...all, 0);
            const base = height - room.foot, y = (value) => base - ((value - least) / (most - least)) * (base - room.top);
            const marks = [0, ...steps(most, 3)];
            pen.font = `500 12px ${inks.font}`;
            start = Math.ceil(Math.max(...marks.map((value) => pen.measureText(short(value)).width))) + 16;
            pen.textBaseline = 'middle';
            pen.textAlign = isRtl(host) ? 'right' : 'left';
            marks.forEach((value) => {
                pen.fillStyle = ink(inks('--p-muted'));
                pen.fillText(short(value), isRtl(host) ? width : 0, y(value));
                pen.fillStyle = ink(inks('--p-line'));
                pen.fillRect(isRtl(host) ? room.end : start, Math.round(y(value)), width - start - room.end, 1);
            });
            pen.textAlign = 'center';
            const every = Math.max(1, Math.ceil(count / Math.max(1, Math.floor((width - start) / 74))));
            labels.forEach((label, index) => {
                if (index % every) return;
                const half = pen.measureText(label).width / 2;
                pen.fillStyle = ink(inks('--p-muted'));
                pen.fillText(label, clamp(across(index, width), half, width - half), height - 9);
            });
            if (on >= 0) {
                pen.fillStyle = ink(inks('--p-line-strong'));
                pen.fillRect(Math.round(across(on, width)), room.top - 6, 1, base - room.top + 6);
            }
            series.forEach(({ data }, index) => {
                const colour = inks(`--p-chart-${(index % 6) + 1}`), points = data.map((value, at) => [across(at, width), y(Number(value) || 0)]);
                const way = new Path2D();
                points.forEach(([x, top], at) => {
                    if (!at) return way.moveTo(x, top);
                    const [beforeX, beforeTop] = points[at - 1], half = (beforeX + x) / 2;
                    return way.bezierCurveTo(half, beforeTop, half, top, x, top);
                });
                if (!index && points.length > 1) {
                    const under = new Path2D(way), fill = pen.createLinearGradient(0, room.top, 0, base);
                    under.lineTo(points.at(-1)[0], y(0));
                    under.lineTo(points[0][0], y(0));
                    fill.addColorStop(0, ink(colour, .22));
                    fill.addColorStop(1, ink(colour, 0));
                    pen.fillStyle = fill;
                    pen.fill(under);
                }
                pen.strokeStyle = ink(colour);
                pen.lineWidth = 2;
                pen.lineJoin = 'round';
                pen.stroke(way);
                (on >= 0 ? [points[on]] : points.length === 1 ? points : []).forEach(([x, top]) => {
                    [[6.5, inks('--p-surface')], [4.5, colour]].forEach(([radius, tint]) => {
                        pen.fillStyle = ink(tint);
                        pen.beginPath();
                        pen.arc(x, top, radius, 0, 7);
                        pen.fill();
                    });
                });
            });
        };
        const pick = (index) => {
            if (index === on) return;
            on = index;
            paint?.();
            if (on < 0) return untip();
            const box = host.querySelector('.k-lines__field').getBoundingClientRect();
            tip({ title: labels[on], lines: series.map(({ name, data }, at) => [name, written(Number(data[on]) || 0), { colour: colours[at] }]) }, box.left + across(on, box.width), box.top + 10);
        };
        const render = () => {
            host.classList.add('k-lines');
            const names = create('ul', 'k-legend'), field = create('div', 'k-lines__field'), figures = create('div', 'visually-hidden');
            names.append(...series.map(({ name }, index) => {
                const line = create('li'), mark = create('i', 'k-key');
                mark.style.setProperty('--p-key', colours[index]);
                line.append(mark, name);
                return line;
            }));
            table(figures, { caption: series.map(({ name }) => name).join(', '), heads: ['', ...series.map(({ name }) => name)], rows: labels.map((label, index) => [label, ...series.map(({ data }) => written(Number(data[index]) || 0))]) });
            host.replaceChildren(names, field, figures);
            field.tabIndex = 0;
            field.setAttribute('role', 'img');
            field.setAttribute('aria-label', series.map(({ name }) => name).join(', '));
            paint = canvas(field, draw);
            field.addEventListener('pointermove', (event) => {
                const box = field.getBoundingClientRect(), place = isRtl(host) ? box.right - event.clientX : event.clientX - box.left;
                pick(clamp(Math.round(((place - start) / Math.max(1, box.width - start - room.end)) * (count - 1)), 0, count - 1));
            });
            ['pointerleave', 'blur'].forEach((event) => field.addEventListener(event, () => pick(-1)));
            field.addEventListener('keydown', (event) => {
                const forward = isRtl(host) ? -1 : 1, by = { ArrowRight: forward, ArrowLeft: -forward }[event.key];
                if (event.key === 'Escape') return pick(-1);
                if (!by) return;
                event.preventDefault();
                pick(clamp(on + by, 0, count - 1));
            });
        };
        return { render };
    };

    // ==== Parts of a whole beside a legend the page writes itself: its nth line wears the nth colour. { series: [value], labels: [words] }
    const donut = (host, { series, labels }) => ({
        render: () => {
            const all = sum(series.map(Number)) || 1, parts = series.filter((value) => Number(value) > 0).length, gap = parts > 1 ? .05 : 0, turn = isRtl(host) ? -1 : 1;
            let from = -Math.PI / 2;
            const sheet = svg('svg', { viewBox: '0 0 220 220', class: 'k-donut', role: 'img', 'aria-label': labels.join(', ') });
            sheet.append(svg('circle', { cx: 110, cy: 110, r: 88, class: 'k-donut__rest' }), ...series.map((value, index) => {
                const span = Math.min((Number(value) / all) * Math.PI * 2, Math.PI * 2 - .001);
                if (!(span > 0)) return null;
                const trim = Math.min(gap, span * .4) / 2, part = svg('path', { d: arc(110, 110, 88, from + turn * trim, from + turn * (span - trim)), stroke: `var(--p-chart-${(index % 6) + 1})` });
                part.dataset.kTip = labels[index];
                from += turn * span;
                return part;
            }).filter(Boolean));
            host.replaceChildren(sheet);
        },
    });

    Object.assign(panels, { words: WORDS, sum, short, skyline, spark, heat, road, goal, shelf, bottle, pour, ring, linked, falls, table, whenSeen, lineChart, donut });

    onStart('[data-k-spark]', (host) => spark(host, { kind: host.dataset.kKind, colour: host.dataset.kColour })(JSON.parse(host.dataset.kSpark)));
    onStart('[data-k-bottle]', (host) => pour(host));
    onStart('[data-k-road]', (host) => { host.kRoad = road(host); });
})();
