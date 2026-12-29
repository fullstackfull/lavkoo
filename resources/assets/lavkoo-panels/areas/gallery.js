// The playground of the design system: what is pressed is copied, what is turned moves, and every drawing is made with the same call a page would use.
(() => {
    'use strict';

    const panels = window.lavkooPanels;
    const { onStart, isStill, clamp, amount } = panels;
    const root = document.documentElement;

    const copies = async (words) => {
        try { await navigator.clipboard.writeText(words); } catch {
            const field = document.body.appendChild(Object.assign(document.createElement('textarea'), { value: words }));
            field.select();
            document.execCommand('copy');
            field.remove();
        }
        window.Kohl.toast({ title: document.querySelector('[data-k-copied]').dataset.kCopied, text: words, tone: 'success' });
    };
    onStart('[data-k-copies]', (button) => button.addEventListener('click', () => copies(button.dataset.kCopies)));
    onStart('[data-k-of-no-address]', (form) => form.addEventListener('submit', (event) => event.preventDefault()));
    onStart('[data-k-says]', (button) => button.addEventListener('click', () => {
        const { undo, undone, ...said } = JSON.parse(button.dataset.kSays);
        window.Kohl.toast(undo ? { ...said, action: { label: undo, onClick: () => window.Kohl.toast({ title: undone, tone: 'success' }) } } : said);
    }));

    onStart('[data-k-vitrine]', (vitrine) => {
        const pictures = [...vitrine.querySelectorAll('[data-k-frames]')];
        const go = panels.follow((share) => pictures.forEach((picture) => {
            const last = Number(picture.dataset.kFrames) - 1;
            picture.style.backgroundPosition = `${(Math.round(clamp(share, 0, 1) * last) / last) * 100}% 0`;
        }), { from: .5, speed: 9 });
        const hand = vitrine.querySelector('[data-k-turns]');
        hand.addEventListener('input', () => go(hand.value / 100));
    });

    // The drawings read their colours and their side when they are made, so they are made again when one of the two is turned.
    let draw = () => {};
    onStart('[data-k-drawings]', (part) => {
        const { sky, heat, words } = JSON.parse(part.dataset.kDrawings), written = (value) => `SAR ${amount(value, 0)}`;
        const fresh = (name) => { const host = part.querySelector(`[data-k-draws="${name}"]`), next = host.cloneNode(false); host.replaceWith(next); return next; };
        const piece = (name, value, isTakenAway = false) => ({ name, value, isTakenAway, written: `${isTakenAway ? '−' : ''}${written(value)}`, note: written(value) });
        let goal = null;
        const hand = part.querySelector('[data-k-turns-goal]'), reach = () => goal(hand.value / 100, { daysInAll: 31, dayNow: 20 });
        hand.addEventListener('input', () => reach());
        draw = () => {
            panels.skyline(fresh('skyline')).show({
                name: words.sales, ordersName: words.orders, words: sky.words, labels: sky.labels, marks: sky.marks, longLabels: sky.labels, values: sky.values, back: [], orders: sky.orders,
                before: sky.before, backBefore: [], ordersBefore: sky.orders_before, beforeLabels: sky.before_labels, beforeMarks: sky.before_marks, beforeLongLabels: sky.before_labels, written,
            });
            panels.ring(fresh('ring'), { parts: [piece(words.skincare, 480), piece(words.fragrance, 310), piece(words.makeup, 260), piece(words.hair, 120)], whole: { name: words.total, written: amount(1170, 0), note: words.orders } });
            panels.linked(fresh('linked'), [piece(words.app, 730), piece(words.website, 440)]);
            panels.heat(fresh('heat'), { ...heat, name: words.orders });
            panels.falls(fresh('falls'), { parts: [piece(words.sales, 8200), piece(words.commission, 1900), piece(words.shipping, 640), piece(words.discount, 1240, true), piece(words.tax, 900, true)], whole: { name: words.total, value: 8600, written: written(8600) } });
            goal = panels.goal(fresh('goal'));
            reach();
            panels.shelf(fresh('shelf'), { groups: [['full', 412, words.full], ['low', 96, words.low], ['gone', 54, words.gone]], each: (holds) => words.each.replace(':count', amount(holds, 0)) });
            panels.table(fresh('table'), { caption: words.sales, heads: [words.category, words.sales, words.orders], rows: [[words.skincare, written(4800), '48'], [words.fragrance, written(3100), '31'], [words.makeup, written(2600), '26']] });
        };
        draw();
    });

    onStart('[data-k-plays]', (button) => {
        const stage = button.closest('.k-specimen__stage');
        const plays = {
            count: () => {
                const value = Math.round(9000 + Math.random() * 21000), figure = stage.querySelector('[data-k-plays-figure]'), was = Number(figure.dataset.kWas || 24540);
                figure.dataset.kWas = value;
                panels.count(figure, value, amount(value, 0));
                panels.change(stage.querySelector('[data-k-plays-change]'), (value / was - 1) * 100);
            },
            rearrange: () => { const list = stage.querySelector('[data-k-plays-list]'); panels.rearrange(list, () => list.append(list.firstElementChild)); },
            light: () => { const pane = stage.querySelector('.k-plays__pane'); panels.light(pane); panels.sweep(pane); },
            follow: () => {
                const way = stage.querySelector('[data-k-plays-spring]'), ball = way.firstElementChild, side = panels.isRtl(way) ? -1 : 1;
                way.go ||= panels.follow((share) => { ball.style.transform = `translateX(${share * side * (way.clientWidth - ball.offsetWidth)}px)`; }, { speed: 9 });
                way.isThere = !way.isThere;
                way.go(way.isThere ? 1 : 0);
            },
        };
        button.addEventListener('click', plays[button.dataset.kPlays]);
        if (button.dataset.kPlays === 'count') panels.change(stage.querySelector('[data-k-plays-change]'), 12.4);
    });

    onStart('[data-k-atelier]', (bar) => {
        const atelier = document.getElementById('k-atelier'), parts = document.querySelector('[data-k-atelier-parts]'), links = [...bar.querySelectorAll('a')];
        bar.querySelectorAll('[data-k-turn-to]').forEach((button) => button.addEventListener('click', () => { window.Kohl.setTheme(button.dataset.kTurnTo); setTimeout(draw, 60); }));
        const other = bar.querySelector('[data-k-other-way]');
        other.addEventListener('click', () => {
            parts.dir = getComputedStyle(parts).direction === 'rtl' ? 'ltr' : 'rtl';
            other.setAttribute('aria-pressed', String(parts.dir !== getComputedStyle(root).direction));
            draw();
        });
        bar.querySelector('[data-k-less-motion]').addEventListener('change', ({ target }) => {
            atelier.classList.toggle('is-still', target.checked);
            if (target.checked) root.dataset.kStill = ''; else delete root.dataset.kStill;
        });
        const inSight = new IntersectionObserver((chapters) => chapters.filter(({ isIntersecting }) => isIntersecting).forEach(({ target }) => links.forEach((link) => {
            const isHere = link.hash === `#${target.id}`;
            if (isHere) { link.setAttribute('aria-current', 'true'); link.parentElement.scrollTo({ left: link.offsetLeft - link.parentElement.clientWidth / 2 + link.offsetWidth / 2, behavior: isStill() ? 'auto' : 'smooth' }); } else link.removeAttribute('aria-current');
        })), { rootMargin: '-30% 0px -65% 0px' });
        document.querySelectorAll('.k-chapter').forEach((chapter) => inSight.observe(chapter));
    });
})();
