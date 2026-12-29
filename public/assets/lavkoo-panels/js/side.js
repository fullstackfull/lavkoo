// What a row of a list is about, read beside the list. A row names the address of its answer in `data-k-side` ({ title, name, href, view }). Where there is room the panel stands beside the list and the row runs into it; where there is none it lies over the page. The next row is one step away, and the list never leaves its place.
(function () {
    'use strict';

    const panels = window.lavkooPanels;
    const { ask, create, clamp, isStill, isRtl } = panels;
    const hasRoom = matchMedia('(min-width: 1200px)');
    const ITS_OWN = 'a, button, input, label, select, textarea, [data-bs-toggle], [data-toggle]';
    const ABOVE = '.modal.show, .offcanvas.show, .k-drawer.is-open, .swal2-container, .v2-palette.v2-is-open';
    const EASE = 'cubic-bezier(.22, 1, .36, 1)';

    let row = null, opener = null, asked = 0;
    const host = () => document.getElementById('k-side');
    const part = (name) => host().querySelector(name);
    const main = () => document.querySelector('.v2-main');
    const isOpen = () => row !== null;
    const neighbours = () => [...row.parentElement.querySelectorAll(':scope > [data-k-side]')].filter((one) => one.offsetParent !== null || one.getClientRects().length);

    // ---- the row and the panel are one piece
    const held = () => [...(row.cells || [row])].filter((cell) => cell.getClientRects().length).pop();
    const letGo = () => {
        if (!row) return;
        row.classList.remove('is-beside');
        row.style.removeProperty('--k-bridge');
        row.querySelector('[data-k-side-open]')?.setAttribute('aria-expanded', 'false');
        document.querySelectorAll('.k-bridge').forEach((cell) => cell.classList.remove('k-bridge'));
    };
    const hold = (next) => {
        letGo();
        row = next;
        row.classList.add('is-beside');
        row.querySelector('[data-k-side-open]')?.setAttribute('aria-expanded', 'true');
        held()?.classList.add('k-bridge');
        const all = neighbours(), place = all.indexOf(row);
        host().querySelectorAll('[data-k-side-step]').forEach((button) => { button.disabled = !all[place + Number(button.dataset.kSideStep)]; });
    };
    // The grip stands at the height of the row, and at the edge of the panel once the row has left the window.
    const follow = () => {
        if (!row) return;
        const its = row.getBoundingClientRect(), frame = host().getBoundingClientRect(), half = 36;
        host().style.setProperty('--k-grip', `${clamp(its.top + its.height / 2 - frame.top - half, 26, frame.height - 2 * half - 26)}px`);
        row.style.setProperty('--k-bridge', `${Math.max(0, isRtl() ? its.left - frame.right : frame.left - its.right)}px`);
    };

    // ---- what is read
    const ghosts = () => {
        const waiting = create('div', 'k-side__ghosts');
        waiting.append(...['k-ghost--figure', 'k-ghost--line', '', '', '', 'k-ghost--line'].map((kind) => {
            const ghost = create('span', `k-ghost ${kind}`);
            if (!kind) ghost.style.height = '56px';
            return ghost;
        }));
        return waiting;
    };
    const named = (words, name) => {
        const title = part('.k-side__title');
        title.textContent = name ?? words ?? '';
        title.classList.toggle('is-of-words', name === undefined || name === null);
        host().setAttribute('aria-label', words ?? '');
    };
    // Up to three pictures go from the row to their places in the panel.
    const fly = (from) => {
        if (isStill()) return;
        const goals = [...host().querySelectorAll('[data-k-lands]')];
        [...from.querySelectorAll('[data-k-flies]')].slice(0, 3).forEach((picture, index) => {
            const goal = goals[index], start = picture.getBoundingClientRect(), end = goal?.getBoundingClientRect();
            if (!goal || !start.width || !end.width || end.top > innerHeight) return;
            const flying = picture.cloneNode();
            flying.className = 'k-flies';
            flying.removeAttribute('data-k-flies');
            Object.assign(flying.style, { left: `${end.left}px`, top: `${end.top}px`, width: `${end.width}px`, height: `${end.height}px`, transformOrigin: '0 0' });
            document.body.append(flying);
            goal.style.opacity = 0;
            flying.animate([
                { transform: `translate(${start.left - end.left}px, ${start.top - end.top}px) scale(${start.width / end.width}, ${start.height / end.height})`, borderRadius: '50%' },
                { transform: 'none', borderRadius: getComputedStyle(goal).borderRadius },
            ], { duration: 440, delay: index * 45, easing: EASE, fill: 'backwards' }).finished.catch(() => {}).then(() => { flying.remove(); goal.style.opacity = ''; });
        });
    };
    const fill = (said, way) => {
        const body = part('.k-side__body');
        named(said.title, said.name);
        part('[data-k-side-page]').href = said.href;
        body.innerHTML = said.view;
        body.scrollTop = 0;
        if (way !== null) fly(row);
        if (!isStill()) [...body.children].forEach((child) => child.animate([{ opacity: 0, translate: `0 ${way ? way * 16 : 6}px` }, { opacity: 1, translate: '0 0' }], { duration: 240, easing: 'ease-out' }));
        panels.start(body);
        document.dispatchEvent(new CustomEvent('k-side:filled', { detail: { row, said } }));
    };
    const failed = () => {
        const words = panels.words, again = create('button', 'k-btn k-btn--secondary', words.retry), said = create('div', 'k-failed');
        again.type = 'button';
        again.addEventListener('click', () => read(null));
        said.append(create('p', '', words.did_not_open), again);
        part('.k-side__body').replaceChildren(said);
    };
    // `way`: up or down from the row before, 0 for the first one, null when the same row is read once more.
    const read = async (way) => {
        const mine = ++asked, body = part('.k-side__body'), address = row.dataset.kSide;
        const waiting = setTimeout(() => way === 0 || !body.childElementCount ? body.replaceChildren(ghosts()) : host().classList.add('is-asking'), 120);
        try {
            // Whoever runs down the list with a key held asks only for the row where they stop.
            if (way) await new Promise((go) => setTimeout(go, 70));
            if (mine !== asked) return;
            const said = await ask(address);
            if (mine !== asked) return;
            clearTimeout(waiting);
            host().classList.remove('is-asking');
            fill(said, way);
        } catch (error) {
            if (mine === asked) failed();
        } finally {
            clearTimeout(waiting);
            if (mine === asked) host().classList.remove('is-asking');
        }
    };

    // ---- open, step, close
    const makeRoom = (isNeeded) => document.dispatchEvent(new CustomEvent('v2:make-room', { detail: isNeeded }));
    const standAlone = () => {
        const isAbove = isOpen() && !hasRoom.matches;
        document.getElementById('appV2')?.toggleAttribute('inert', isAbove);
        isAbove ? host().setAttribute('role', 'dialog') : host().removeAttribute('role');
        host().toggleAttribute('aria-modal', isAbove);
        makeRoom(isOpen() && hasRoom.matches);
    };
    const open = (next, by = null) => {
        const isFirst = !isOpen(), before = next.getBoundingClientRect().top;
        opener = by;
        if (isFirst) {
            part('.k-side__body').replaceChildren();
            host().hidden = false;
            document.body.classList.add('has-side');
        }
        const way = isFirst ? 0 : Math.sign(neighbours().indexOf(next) - neighbours().indexOf(row)) || 1;
        row = isFirst ? next : row;
        if (isFirst) standAlone();
        hold(next);
        if (isFirst) main().scrollTop += next.getBoundingClientRect().top - before;
        named(next.dataset.kSideTitle, next.dataset.kSideName);
        if (next.dataset.kSidePage) part('[data-k-side-page]').href = next.dataset.kSidePage;
        follow();
        if (isFirst && !isStill()) {
            const sheet = part('.k-side__sheet'), frame = sheet.getBoundingClientRect(), its = next.getBoundingClientRect(), round = getComputedStyle(sheet).borderRadius;
            const strip = `inset(${clamp(its.top - frame.top, 0, frame.height - 60)}px 0 ${clamp(frame.bottom - its.bottom, 0, frame.height - 60)}px 0 round ${round})`;
            innerWidth <= 640
                ? host().animate([{ translate: '0 100%' }, { translate: '0 0' }], { duration: 420, easing: EASE })
                : sheet.animate([{ clipPath: strip }, { clipPath: `inset(0 0 0 0 round ${round})` }], { duration: 380, easing: EASE });
        }
        if (by || !hasRoom.matches) host().focus({ preventScroll: true });
        read(way);
    };
    const step = (way) => {
        const next = neighbours()[neighbours().indexOf(row) + way];
        if (!next) return;
        host().classList.add('is-stepping');
        open(next, opener);
        next.scrollIntoView({ block: 'nearest', behavior: isStill() ? 'auto' : 'smooth' });
        follow();
        setTimeout(() => host().classList.remove('is-stepping'), 320);
    };
    const close = () => {
        if (!isOpen()) return;
        const last = row, hadFocus = host().contains(document.activeElement);
        asked++;
        letGo();
        row = null;
        host().hidden = true;
        document.body.classList.remove('has-side');
        standAlone();
        if (!last.isConnected) return;
        if (hadFocus) last.querySelector('[data-k-side-open], a')?.focus({ preventScroll: true });
        last.animate?.([{ backgroundColor: panels.token('--p-lit') }, { backgroundColor: 'transparent' }], { duration: isStill() ? 0 : 420 });
    };

    document.addEventListener('click', (event) => {
        const { target } = event;
        if (event.defaultPrevented) return;
        const stepping = target.closest('[data-k-side-step]');
        if (stepping) return step(Number(stepping.dataset.kSideStep));
        if (target.closest('[data-k-side-close]')) return close();
        const next = target.closest('[data-k-side]');
        if (!next || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const by = target.closest('[data-k-side-open]');
        const box = target.closest('.k-cell--pick')?.querySelector('input');
        if (box && target !== box) return box.click();
        if (!by && (target.closest(ITS_OWN) || String(getSelection()))) return;
        event.preventDefault();
        if (next !== row) open(next, by);
    });
    document.addEventListener('keydown', (event) => {
        if (!isOpen() || event.ctrlKey || event.metaKey || event.altKey || document.querySelector(ABOVE)) return;
        if (event.key === 'Escape') { event.preventDefault(); return close(); }
        const way = { ArrowDown: 1, ArrowUp: -1 }[event.key], { target } = event;
        if (!way || target.closest('input, select, textarea, [contenteditable], .k-side__body, .v2-header, .v2-rail, .v2-ctxpanel')) return;
        event.preventDefault();
        step(way);
    });
    hasRoom.addEventListener('change', () => { if (isOpen()) { standAlone(); hold(row); follow(); } });
    addEventListener('resize', follow);
    document.addEventListener('scroll', (event) => { if (event.target === main()) follow(); }, { capture: true, passive: true });
    document.addEventListener('v2:page-loaded', () => { if (isOpen() && !row.isConnected) close(); });

    panels.side = { open, close, step, again: () => { if (isOpen()) read(null); }, row: () => row };
})();
