// What the shell of the two panels adds to admin-v2.js and vendor-v2.js: finding a page in the menu, folding its groups, the colours of the charts and the head of a long table.
(function () {
    'use strict';

    const root = document.documentElement;
    const token = (name) => getComputedStyle(root).getPropertyValue(name).trim();
    const chartColours = () => [1, 2, 3, 4, 5, 6].map((number) => token('--p-chart-' + number));

    // Lines over time: thin, on a quiet ground, their names above and every value under the pointer.
    const lineChart = (element, { series, labels, written }) => new ApexCharts(element, {
        series,
        chart: { type: 'area', height: 320, zoom: { enabled: false } },
        colors: chartColours(),
        stroke: { width: 2, curve: 'smooth' },
        fill: { type: 'gradient', gradient: { opacityFrom: .16, opacityTo: 0, stops: [0, 90] } },
        markers: { size: 0, strokeWidth: 2, strokeColors: token('--p-surface'), hover: { size: 5 } },
        grid: { borderColor: token('--p-line'), padding: { left: 4, right: 8 } },
        xaxis: { categories: labels, axisBorder: { show: false }, axisTicks: { show: false }, crosshairs: { stroke: { color: token('--p-line-strong') } } },
        yaxis: { labels: { formatter: (value) => value === null || value === undefined ? '' : written(value) } },
        tooltip: { shared: true, intersect: false },
        legend: { position: 'top', horizontalAlign: document.documentElement.dir === 'rtl' ? 'right' : 'left', offsetX: -4, markers: { width: 10, height: 10, radius: 5 } },
    });

    // Parts of a whole. The legend beside it is written by the page: its nth line wears the nth colour.
    const donut = (element, { series, labels }) => new ApexCharts(element, {
        series,
        labels,
        chart: { type: 'donut', height: 236, width: '100%' },
        colors: chartColours(),
        fill: { type: 'solid' },
        stroke: { width: 2, colors: [token('--p-surface')] },
        dataLabels: { enabled: false },
        plotOptions: { pie: { donut: { size: '76%' } } },
        legend: { show: false },
    });

    // A figure of a chart, with the decimals of its own currency, or those the page writes its currency with.
    const amount = (value, decimals = Number(document.getElementById('get-currency-symbol')?.dataset.currencyDecimals ?? 2)) => {
        return Number(value).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    };

    // What the server says, as an object. A refused or ended session answers with a page of HTML and the status 200, which is no answer.
    const ask = async (address, { body } = {}) => {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (body) headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const answer = await fetch(address, { method: body ? 'POST' : 'GET', body, headers });
        const said = (answer.headers.get('content-type') || '').includes('json') ? await answer.json() : null;
        if (!answer.ok || said === null) throw Object.assign(new Error(said?.message || String(answer.status)), { status: answer.status, said });
        return said;
    };

    window.lavkooPanels = { token, chartColours, lineChart, donut, amount, ask };
    window.Apex = {
        colors: chartColours(),
        chart: {
            fontFamily: token('--p-font'),
            foreColor: token('--p-muted'),
            toolbar: { show: false },
            animations: { enabled: !matchMedia('(prefers-reduced-motion: reduce)').matches, speed: 420 },
        },
        grid: { borderColor: token('--p-line') },
        stroke: { width: 2, curve: 'smooth' },
        dataLabels: { enabled: false },
        tooltip: { theme: root.dataset.kTheme === 'dark' ? 'dark' : 'light' },
    };

    const folded = 'lavkoo-panels-folded';
    const foldedGroups = () => {
        try { return JSON.parse(localStorage.getItem(folded)) || []; } catch (error) { return []; }
    };

    const nameOf = (group) => (group.closest('.v2-ctx-section')?.dataset.section || '') + '/' + group.querySelector('.v2-ctx-group-head').textContent.trim();

    const fold = (group, closed) => {
        group.classList.toggle('is-folded', closed);
        group.querySelector('.v2-ctx-group-head').setAttribute('aria-expanded', String(!closed));
    };

    const makeGroupsFold = (panel) => {
        const closed = foldedGroups();
        panel.querySelectorAll('.v2-ctx-group:not(.v2-is-pinned)').forEach((group) => {
            const head = group.querySelector(':scope > .v2-ctx-group-head');
            if (!head || head.hasAttribute('role')) return;
            head.setAttribute('role', 'button');
            head.tabIndex = 0;
            fold(group, closed.includes(nameOf(group)) && !group.querySelector('.v2-is-active, .v2-is-on'));
        });
    };

    const toggleGroup = (head) => {
        const group = head.closest('.v2-ctx-group');
        const closed = !group.classList.contains('is-folded');
        fold(group, closed);
        const names = foldedGroups().filter((name) => name !== nameOf(group));
        localStorage.setItem(folded, JSON.stringify(closed ? names.concat(nameOf(group)) : names));
    };

    // Arabic is written with and without its marks, and the menu must be found either way.
    const plain = (words) => words.toLocaleLowerCase().normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u065f\u0670\u0640]/g, '').replace(/[\u0622\u0623\u0625]/g, '\u0627').replace(/\u0629/g, '\u0647').replace(/\u0649/g, '\u064a').trim();

    const filterMenu = (panel, words) => {
        const wanted = plain(words);
        panel.classList.toggle('is-filtering', wanted !== '');
        let found = 0;
        panel.querySelectorAll('.v2-ctx-section').forEach((section) => {
            let here = 0;
            section.querySelectorAll('.v2-nav-item').forEach((item) => {
                const children = item.nextElementSibling?.classList.contains('v2-nav-children') ? item.nextElementSibling : null;
                const itself = plain(item.textContent).includes(wanted);
                let below = 0;
                children?.querySelectorAll('.v2-nav-child').forEach((child) => {
                    const shown = itself || plain(child.textContent).includes(wanted);
                    child.classList.toggle('is-filtered-out', !shown);
                    below += shown ? 1 : 0;
                });
                const shown = itself || below > 0;
                item.classList.toggle('is-filtered-out', !shown);
                children?.classList.toggle('is-filtered-out', !shown);
                here += shown ? 1 : 0;
            });
            section.querySelectorAll('.v2-ctx-group').forEach((group) => {
                group.classList.toggle('is-filtered-out', !group.querySelector('.v2-nav-item:not(.is-filtered-out)'));
            });
            section.classList.toggle('has-none', here === 0);
            found += here;
        });
        document.getElementById('v2-menu-none').hidden = wanted === '' || found > 0;
    };

    // A list longer than the window scrolls inside itself, so the names of its columns and the bar to move it sideways are always in reach.
    const keepHeadsOfLongTables = () => {
        document.querySelectorAll('.v2-main .table-responsive').forEach((frame) => {
            const table = frame.querySelector(':scope > .table');
            frame.classList.toggle('is-long', !!table && !!table.tHead && table.offsetHeight > window.innerHeight && !frame.querySelector('.dropdown-menu, select'));
            if (frame.scrollWidth > frame.clientWidth + 1 || frame.classList.contains('is-long')) {
                frame.tabIndex = 0;
            }
        });
        document.querySelectorAll('.v2-main .k-table-wrap').forEach((frame) => {
            const isWide = frame.scrollWidth > frame.clientWidth + 1;
            frame.classList.toggle('is-wide', isWide);
            if (isWide) frame.tabIndex = 0;
        });
    };

    // The names of the columns lie open until the rows go under them.
    const watchTheHeads = () => document.querySelectorAll('.k-table--folds > thead:not([data-k-watched])').forEach((head) => {
        const root = head.closest('.v2-main');
        if (!root) return;
        const top = Math.ceil(parseFloat(getComputedStyle(root).paddingTop) + (parseFloat(getComputedStyle(head.rows[0].cells[0]).top) || 0));
        head.dataset.kWatched = '';
        new IntersectionObserver(([seen]) => head.classList.toggle('is-stuck', seen.intersectionRatio < 1 && seen.boundingClientRect.top <= seen.rootBounds.top), { root, rootMargin: `${-top - 1}px 0px 0px`, threshold: [0, 1] }).observe(head);
    });

    // The parts of a long form, read from its own headings: a part that is hidden for this kind of product is not offered.
    const HEADINGS = ':scope .card :is(h2, h3, h4)';
    const listContents = () => {
        document.querySelectorAll('[data-k-contents]').forEach((contents) => {
            const form = document.getElementById(contents.dataset.kContents);
            const list = contents.querySelector('.k-contents__list');
            const titled = new Map();
            form?.querySelectorAll(HEADINGS).forEach((heading) => {
                const card = heading.closest('.card');
                if (!titled.has(card) && card.offsetParent !== null && !heading.closest('.modal, .offcanvas')) titled.set(card, heading.textContent.trim());
            });
            // A card that only gathers others under a name gives its place in the index to them.
            const partsWithin = (within) => {
                const held = [...titled.keys()].filter((card) => card !== within && (within === null || within.contains(card)));
                return held.filter((card) => !held.some((other) => other !== card && other.contains(card)))
                    .flatMap((card) => { const inner = partsWithin(card); return inner.length > 1 ? inner : [card]; });
            };
            const parts = new Map(partsWithin(null).map((card) => [card, titled.get(card)]));
            const names = [...parts.values()].join('|');
            if (list.dataset.names === names) return;
            list.dataset.names = names;
            list.replaceChildren(...[...parts].map(([part, name], index) => {
                part.id ||= `k-part-${index + 1}`;
                const link = document.createElement('a');
                link.href = `#${part.id}`;
                link.textContent = name;
                link.addEventListener('click', (event) => {
                    event.preventDefault();
                    part.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                    part.querySelector('input:not([type=hidden]), select, textarea')?.focus({ preventScroll: true });
                });
                const item = document.createElement('li');
                item.append(link);
                return item;
            }));
            contents.hidden = parts.size < 3;
            const seen = new IntersectionObserver((entries) => entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                list.querySelectorAll('a').forEach((link) => link.toggleAttribute('aria-current', link.hash === `#${entry.target.id}`));
            }), { root: document.querySelector('.v2-main'), rootMargin: '-15% 0px -70% 0px' });
            parts.forEach((name, part) => seen.observe(part));
            if (!form.dataset.kWatched) {
                form.dataset.kWatched = '1';
                form.addEventListener('change', () => setTimeout(listContents, 450));
            }
        });
    };

    // Many older pages have a button that is only an icon, or a field whose label stands beside it and is not tied to it.
    // Whoever hears the page is told what is already on it: the label, the name of the column and of the line, or what the icon does.
    const WORDS = JSON.parse(document.getElementById('k-panel-words')?.textContent || '{}');
    const ICONS = [
        ['search', /search/], ['close', /cross|close/], ['delete', /trash|delete|remove/], ['download', /download/], ['print', /print/], ['copy', /copy/],
        ['edit', /camera|pencil|edit/], ['view', /eye|visible/], ['add', /plus|(^|-)add/], ['back', /(angle|arrow|chevron)[a-z-]*left/], ['forward', /(angle|arrow|chevron)[a-z-]*right/],
    ];
    const wordsOf = (element) => (element?.textContent || '').replace(/[*\s]+/g, ' ').replace(/[×✕]/g, '').trim();
    const hasAName = (control) => control.hasAttribute('aria-label') || control.hasAttribute('aria-labelledby') || (control.title || '').trim() !== ''
        || (control.matches('input, select, textarea')
            ? [...(control.labels || [])].some((label) => wordsOf(label) !== '' && (label.htmlFor === control.id || label === control.closest('label'))) || (control.placeholder || '').trim() !== ''
            : wordsOf(control) !== '' || [...control.querySelectorAll('img[alt], svg[aria-label], svg title')].some((picture) => (picture.alt ?? 'named') !== ''));
    const nameOfTheField = (field) => {
        const cell = field.closest('td');
        if (cell) {
            const column = wordsOf(cell.closest('table')?.tHead?.rows[0]?.cells[cell.cellIndex]);
            const line = wordsOf([...cell.parentElement.cells].map((other) => other.querySelector('a, .title-color, .k-table__key')).find((name) => wordsOf(name) !== ''));
            return [column || WORDS.choose, line].filter(Boolean).join(' – ');
        }
        for (let around = field.parentElement, steps = 0; around && steps < 6; around = around.parentElement, steps++) {
            const label = [...around.querySelectorAll('label, .form-label, .title-color, h2, h3, h4, h5')].find((words) => wordsOf(words) !== '' && !words.closest('.modal') === !field.closest('.modal'));
            if (label) return wordsOf(label).slice(0, 90);
        }
        return '';
    };
    const nameOfTheIcon = (control) => {
        const looks = [control, ...control.querySelectorAll('i, svg, img, span')].map((part) => `${part.getAttribute('class') || ''} ${part.getAttribute('src')?.split('/').pop() || ''}`).join(' ');
        const word = control.textContent.includes('×') ? 'close' : ICONS.find(([, looksLike]) => looksLike.test(looks))?.[0];
        return control.dataset.bsTitle || control.dataset.title || control.dataset.originalTitle || WORDS[word] || '';
    };
    const nameTheControls = () => {
        document.querySelectorAll('body.v2-active :is(select, textarea, input:not([type=hidden], [type=submit], [type=button]))').forEach((field) => {
            const name = hasAName(field) ? '' : nameOfTheField(field);
            if (name) field.setAttribute('aria-label', name);
        });
        document.querySelectorAll('body.v2-active :is(button, a[href], [role=button])').forEach((control) => {
            const name = hasAName(control) ? '' : control.matches('.ql-picker-label') ? WORDS.format : nameOfTheIcon(control);
            if (name) control.setAttribute('aria-label', name);
        });
        document.querySelectorAll('.v2-main .tooltip-icon').forEach((hint) => {
            hint.setAttribute('role', 'img');
            hint.tabIndex = 0;
            const words = hint.dataset.bsTitle || hint.dataset.bsOriginalTitle || hint.dataset.originalTitle || hint.title;
            if (words && !hasAName(hint)) hint.setAttribute('aria-label', words);
        });
        // These are links to other pages and not the tabs of one.
        document.querySelectorAll('.v2-main [role=tablist]:not(:has([role=tab]))').forEach((links) => {
            links.removeAttribute('role');
            links.querySelectorAll('[role=presentation]').forEach((item) => item.removeAttribute('role'));
        });
        document.querySelectorAll('.v2-main img:not([alt])').forEach((picture) => { picture.alt = ''; });
        document.querySelectorAll('.v2-main .pos-item-wrap').forEach((shelf) => { shelf.tabIndex = 0; });
    };
    let naming = 0;
    const nameWhatArrives = () => {
        clearTimeout(naming);
        naming = setTimeout(nameTheControls, 300);
    };

    const pageIsReady = () => {
        nameTheControls();
        keepHeadsOfLongTables();
        watchTheHeads();
        listContents();
        // The scripts of the page hide what does not belong to this kind of product a moment later.
        setTimeout(listContents, 700);
    };

    // The switch of the vendor panel darkens the shell alone; the page is made to follow it.
    const followTheShell = (shell) => new MutationObserver(() => {
        const theme = shell.classList.contains('v2-theme-dark') ? 'dark' : 'light';
        if (root.dataset.kTheme !== theme) {
            root.dataset.kTheme = theme;
            root.dataset.bsTheme = theme;
        }
    }).observe(shell, { attributes: true, attributeFilter: ['class'] });

    // The menus of the top bar say whether they are open, and Esc closes them and gives the focus back.
    const menusAnswerToTheKeyboard = () => {
        const menus = [...document.querySelectorAll('.v2-dropdown')].map((menu) => ({ menu, button: menu.querySelector(':scope > [data-v2-dropdown-toggle]') })).filter(({ button }) => button);
        const isOpen = (menu) => menu.classList.contains('v2-is-open');
        menus.forEach(({ menu, button }) => {
            const say = () => button.setAttribute('aria-expanded', String(isOpen(menu)));
            say();
            new MutationObserver(say).observe(menu, { attributes: true, attributeFilter: ['class'] });
        });
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            menus.filter(({ menu }) => isOpen(menu)).forEach(({ menu, button }) => {
                menu.classList.remove('v2-is-open');
                button.focus();
            });
        });
    };

    // The seller panel's drawers answer to the keyboard: the focus goes in, stays in, Esc closes, and it returns to the button that opened them.
    const drawersAnswerToTheKeyboard = () => {
        let opener = null;
        const openDrawer = () => document.querySelector('.offcanvas-sidebar.active');
        const stopsOf = (drawer) => [...drawer.querySelectorAll('a[href], button, input, select, textarea, [tabindex="0"]')].filter((element) => !element.disabled && element.offsetParent !== null);
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-toggle="offcanvas"]');
            if (!button) return;
            opener = button.matches('button, a') ? button : button.querySelector('button, a');
            setTimeout(() => openDrawer()?.querySelector('[data-dismiss="offcanvas"]:not(.offcanvas-overlay)')?.focus(), 350);
        });
        document.addEventListener('keydown', (event) => {
            const drawer = openDrawer();
            if (!drawer || document.querySelector('.modal.show')) return;
            if (event.key === 'Escape') {
                drawer.querySelector('[data-dismiss="offcanvas"]')?.click();
                opener?.focus();
            } else if (event.key === 'Tab') {
                const stops = stopsOf(drawer);
                const edge = event.shiftKey ? stops[0] : stops.at(-1);
                if (!drawer.contains(document.activeElement) || document.activeElement === edge) {
                    event.preventDefault();
                    (event.shiftKey ? stops.at(-1) : stops[0])?.focus();
                }
            }
        });
    };

    // A notice stands at the foot of the page. The page keeps that much room under itself, and a bar with actions stays below the notice.
    const ACTION_BARS = '.action-btn-wrapper.fixed, .fixed-bottom, .bottom-sticky, .offcanvas-footer';
    const makeRoomForNotices = () => {
        const page = document.querySelector('.v2-main');
        if (!page) return;
        const notices = [...document.querySelectorAll('.alert--message-2.active')].filter((notice) => notice.offsetHeight > 0);
        const held = notices.reduce((sum, notice) => sum + notice.offsetHeight + 10, 0);
        const { left, right } = page.getBoundingClientRect();
        const start = document.documentElement.dir === 'rtl' ? window.innerWidth - right : left;
        const width = Math.max(0, ...notices.map((notice) => notice.offsetWidth));
        const notice = document.documentElement.dir === 'rtl' ? [right - width - 40, right] : [left, left + width + 40];
        const bar = Math.max(0, ...[...page.querySelectorAll(ACTION_BARS)].filter((element) => getComputedStyle(element).position === 'fixed').map((element) => {
            const box = element.getBoundingClientRect();
            return box.height > 0 && box.left < notice[1] && box.right > notice[0] ? window.innerHeight - box.top : 0;
        }));
        const set = (name, value) => { if (document.body.style.getPropertyValue(name) !== value) document.body.style.setProperty(name, value); };
        set('--p-notice', `${notices.length ? held + 16 : 0}px`);
        set('--p-notice-start', `${Math.round(start) + 16}px`);
        set('--p-bar', `${Math.round(bar)}px`);
    };

    const start = () => {
        const shell = document.getElementById('appV2');
        if (shell) followTheShell(shell);
        const panel = document.querySelector('.app-v2 > .v2-ctxpanel');
        const field = document.getElementById('v2-menu-filter');
        if (panel && field) {
            makeGroupsFold(panel);
            panel.addEventListener('click', (event) => {
                const head = event.target.closest('.v2-ctx-group-head[role="button"]');
                if (head) toggleGroup(head);
            });
            panel.addEventListener('keydown', (event) => {
                const head = event.target.closest('.v2-ctx-group-head[role="button"]');
                if (head && (event.key === 'Enter' || event.key === ' ')) {
                    event.preventDefault();
                    toggleGroup(head);
                }
            });
            if (!document.getElementById('v2-palette-scrim')) {
                document.addEventListener('keydown', (event) => {
                    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                        event.preventDefault();
                        field.focus();
                    }
                });
            }
            field.addEventListener('input', () => filterMenu(panel, field.value));
            field.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    field.value = '';
                    filterMenu(panel, '');
                }
                if (event.key === 'Enter') {
                    event.preventDefault();
                    panel.querySelector('.is-filtering .v2-ctx-section:not(.has-none) :is(a.v2-nav-item, .v2-nav-item a, a.v2-nav-child):not(.is-filtered-out)')?.click();
                }
            });
            document.querySelector('.v2-rail')?.addEventListener('click', () => {
                if (field.value !== '') {
                    field.value = '';
                    filterMenu(panel, '');
                }
            }, true);
        }
        pageIsReady();
        const page = document.querySelector('.v2-main');
        if (page) new MutationObserver(nameWhatArrives).observe(page, { childList: true, subtree: true });
        document.addEventListener('v2:page-loaded', pageIsReady);
        window.addEventListener('resize', keepHeadsOfLongTables, { passive: true });
        window.addEventListener('resize', makeRoomForNotices, { passive: true });
        const noticesChange = new MutationObserver(makeRoomForNotices);
        document.querySelectorAll('.alert--container').forEach((notices) => noticesChange.observe(notices, { attributes: true, attributeFilter: ['class', 'style'], childList: true, subtree: true }));
        if (page) {
            new ResizeObserver(makeRoomForNotices).observe(page);
            page.addEventListener('scroll', makeRoomForNotices, { passive: true });
            const underTheBar = () => shell?.classList.toggle('is-under', page.scrollTop > 6);
            page.addEventListener('scroll', underTheBar, { passive: true });
            underTheBar();
        }
        makeRoomForNotices();
        drawersAnswerToTheKeyboard();
        menusAnswerToTheKeyboard();
    };

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
