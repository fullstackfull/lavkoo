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

    window.lavkooPanels = { token, chartColours, lineChart, donut };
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
    };

    // The parts of a long form, read from its own headings: a part that is hidden for this kind of product is not offered.
    const HEADINGS = ':scope .card :is(h2, h3, h4)';
    const listContents = () => {
        document.querySelectorAll('[data-k-contents]').forEach((contents) => {
            const form = document.getElementById(contents.dataset.kContents);
            const list = contents.querySelector('.k-contents__list');
            const parts = new Map();
            form?.querySelectorAll(HEADINGS).forEach((heading) => {
                const part = heading.closest('.card');
                const outermost = part.parentElement.closest('.card') === null;
                if (outermost && !parts.has(part) && part.offsetParent !== null && !heading.closest('.modal, .offcanvas')) parts.set(part, heading.textContent.trim());
            });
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

    const pageIsReady = () => {
        keepHeadsOfLongTables();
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
        document.addEventListener('v2:page-loaded', pageIsReady);
        window.addEventListener('resize', keepHeadsOfLongTables, { passive: true });
    };

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
