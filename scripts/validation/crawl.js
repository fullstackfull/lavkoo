#!/usr/bin/env node
/**
 * Opens every GET screen of a panel that the inventory knows, signed in, and writes what each of them said.
 *
 *   node scripts/validation/crawl.js <admin|vendor> --base=http://127.0.0.1:8430 --email=… --password=… [--market=SA] [--only=<words of the address>] [--as=<who signs in>] [--log=<file>] [--again] [--also=<file>]
 *
 * An address without a record in it is opened as it stands; one with `{id}` is opened with the records the pages link to. Of each page: the
 * answer of the server, errors of its scripts, files that do not come, links and forms that lead to no address of the platform, controls
 * nothing listens to, and whether it holds rows or says that it is empty. Requests to any host but the base are refused by the browser.
 *
 * `--again` starts from what the last run wrote and opens only the pages that had a fault or did not answer, which is how a repair is tried.
 * `--also` names a file with more addresses, one to a line, for the records no page links to with a plain link.
 * Writes docs/final-validation/evidence/crawl-<role>.json and adds one result per address to results/crawl-<role>.jsonl. A page without a
 * fault is written down as opened, which is not PASSED; an address that only said
 * that it is not there, for want of a record, or only sent the reader elsewhere gets no result. Playwright is taken from where node finds it (NODE_PATH).
 */
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
const { chromium } = require('playwright');
const { Validation } = require('./lib.js');

const options = Object.fromEntries(process.argv.slice(3).map((argument) => argument.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const role = process.argv[2];
const base = (options.base || '').replace(/\/$/, '');
const market = options.market || 'SA';
if (!['admin', 'vendor'].includes(role) || !/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) {
    console.error('crawl.js <admin|vendor> --base=http://127.0.0.1:<port> --email=… --password=…');
    process.exit(2);
}
const LEAVES_THE_SESSION = /(^|\/)(logout|login)(\/|$)/;
/** These ask a provider, walk the whole shop inside the request, or change something although they answer a plain link; they are tried by hand. */
const NOT_BY_A_CRAWLER = /auth-test|software-update|sitemap-generate|delete|remove|update-status|\/status\/\{|add-delivery-man/;
/** The faults that make a screen FAILED. The others are for a person to look at: a control nobody listens to, a picture the data of the world lacks. */
const JUDGED = ['script', 'answer', 'form', 'open', 'console'];
const RECORDS_OF_ONE_ADDRESS = 2;
const signIn = { admin: '/login/admin', vendor: '/vendor/auth/login' }[role];

const validation = new Validation(`crawl-${role}`, {
    market, role: options.as || (role === 'admin' ? 'employee' : 'shop owner or staff'), browser: 'chromium', device: 'desktop 1440',
    sha: execSync('git rev-parse --short=9 HEAD', { cwd: __dirname }).toString().trim(),
});
const evidence = `docs/final-validation/evidence/crawl-${role}.json`;
const wanted = new Map(validation.features
    .filter((feature) => feature.kind === 'route' && /^GET /.test(feature.key) && !feature.untestable)
    .filter((feature) => (role === 'admin' ? /^GET admin(\/|$)/ : /^GET (vendor|seller)(\/|$)/).test(feature.key))
    .map((feature) => [feature.id, { feature, uri: feature.key.slice(4), opened: 0 }]));

/** Runs in the page before anything else: remembers who listens for a click. */
const remembersListeners = () => {
    const listening = new WeakSet();
    const everywhere = [];
    const original = EventTarget.prototype.addEventListener;
    EventTarget.prototype.addEventListener = function (type, listener, ...rest) {
        if (['click', 'mousedown', 'mouseup', 'pointerdown', 'touchstart', 'change', 'keydown', 'submit'].includes(type)) {
            everywhere.push(String(listener && listener.handleEvent ? listener.handleEvent : listener));
            if (this instanceof Element && this !== document.documentElement && this !== document.body) {
                listening.add(this);
            }
        }
        return original.call(this, type, listener, ...rest);
    };
    window.__listening = { listening, everywhere };
};

/** Runs in the page once it is drawn. */
const reads = () => {
    const { listening, everywhere } = window.__listening;
    const $ = window.jQuery;
    const ofJquery = (element) => ($ && $._data ? Object.entries($._data(element, 'events') || {}).filter(([type]) => /click|mouse|touch|change|key|submit/.test(type)).flatMap(([, handlers]) => Array.from(handlers)) : []);
    const selectors = [];
    for (const element of [document, document.documentElement, document.body]) {
        for (const handler of ofJquery(element)) {
            selectors.push(handler.selector || null);
        }
    }
    for (const code of everywhere) {
        for (const [, , selector] of code.matchAll(/(?:closest|matches)\(\s*(['"`])(.+?)\1/g)) {
            selectors.push(selector);
        }
        for (const [, , name] of code.matchAll(/classList\.contains\(\s*(['"`])(.+?)\1/g)) {
            selectors.push(`.${name}`);
        }
        for (const [, name] of code.matchAll(/\.dataset\.(\w+)/g)) {
            selectors.push(`[data-${name.replace(/[A-Z]/g, (letter) => '-' + letter.toLowerCase())}]`);
        }
    }
    // A handler for every link or button of the page says nothing about one of them, and one for a whole region says as little.
    const namedOnes = [...new Set(selectors.filter(Boolean).flatMap((selector) => (/[([]/.test(selector) ? [selector] : selector.split(','))).map((selector) => selector.trim()))]
        .filter((selector) => !/^(\w+|\*|a\[href\])$/.test(selector));
    const NEAR = 3;
    const isARegion = (element) => element.querySelectorAll('a, button').length > 40;
    const fits = (element, selector) => {
        try {
            const found = element.closest(selector);
            for (let at = element, steps = 0; found && at && steps <= NEAR; at = at.parentElement, steps++) {
                if (at === found) {
                    return !isARegion(at);
                }
            }
            return false;
        } catch {
            return Boolean($ && $(element).closest(selector).length);
        }
    };
    const isHeard = (element) => {
        for (let at = element; at && at !== document.body; at = at.parentElement) {
            if (listening.has(at) && (at === element || !isARegion(at)) || at.onclick || at.__vue__ || at._x_dataStack) {
                return true;
            }
            for (const handler of ofJquery(at)) {
                if (at === element || (handler.selector && fits(element, handler.selector))) {
                    return true;
                }
            }
        }
        return namedOnes.some((selector) => fits(element, selector));
    };
    const saysItsOwn = (element) => ['data-toggle', 'data-bs-toggle', 'data-dismiss', 'data-bs-dismiss', 'data-bs-slide', 'data-slide', 'onclick', 'popovertarget', 'commandfor', 'download'].some((name) => element.hasAttribute(name))
        || element.disabled || element.closest('.disabled, [aria-disabled=true], label[for], [contenteditable], .sf-toolbar, .tox, .ql-toolbar, .note-editor');
    const isAForms = (element) => element.tagName === 'BUTTON' && (element.type === 'submit' || element.type === 'reset') && (element.form || element.hasAttribute('form'));
    const label = (element) => (element.innerText || element.title || element.textContent.trim() || element.getAttribute('aria-label') || element.querySelector('img')?.alt || '').replace(/\s+/g, ' ').trim().slice(0, 60);
    const place = (element) => element.tagName.toLowerCase() + (element.id ? `#${element.id}` : '') + (typeof element.className === 'string' && element.className.trim() ? '.' + element.className.trim().split(/\s+/).slice(0, 4).join('.') : '');
    const anchors = [...document.querySelectorAll('a')];
    // A link inside a drawing (svg) keeps its address in an object of its own.
    const addressOf = (anchor) => (typeof anchor.href === 'string' ? anchor.href : new URL(anchor.href.baseVal, document.baseURI).href);
    const goesNowhere = (anchor) => /^(#.*|javascript:.*|)$/i.test((anchor.getAttribute('href') || '').trim());
    const targets = (anchor) => { const href = anchor.getAttribute('href') || ''; return href.length > 1 && href[0] === '#' && document.getElementById(href.slice(1)); };
    const controls = [...document.querySelectorAll('button, [role=button]'), ...anchors.filter((anchor) => goesNowhere(anchor) && !targets(anchor) && (anchor.hasAttribute('href') || anchor.className))];
    const rows = [...document.querySelectorAll('table tbody tr')].filter((row) => row.children.length > 1).length;

    return {
        title: document.title.trim(),
        heading: (document.querySelector('h1, h2, .page-title')?.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 100),
        isWhole: Boolean(document.querySelector('aside, nav, #appV2, .main-content, header')),
        menu: [...new Set([...document.querySelectorAll('aside a[href], nav a[href], [class*=inline-menu] a[href], [class*=inline-page-menu] a[href]')].map(addressOf))],
        links: [...new Set(anchors.filter((anchor) => !goesNowhere(anchor)).map(addressOf))],
        forms: [...document.querySelectorAll('form')].map((form) => ({
            action: form.getAttribute('action') === null ? null : new URL(form.getAttribute('action') || '', document.baseURI).href,
            method: (form.querySelector('input[name=_method]')?.value || form.getAttribute('method') || 'get').toUpperCase(),
            isHeard: isHeard(form),
            place: place(form),
        })),
        dead: controls.filter((element) => !saysItsOwn(element) && !isAForms(element) && !isHeard(element)).map((element) => ({ place: place(element), label: label(element), shown: element.getClientRects().length > 0 })),
        pictures: [...document.images].filter((picture) => picture.complete && picture.naturalWidth === 0 && picture.getAttribute('src') && picture.getClientRects().length > 0).map((picture) => picture.src),
        rows,
        saysEmpty: /no[ _]data|no[ _]\w+[ _]found|nothing|لا توجد|لا يوجد/i.test(document.body.innerText),
    };
};

const isOurs = (address) => address.startsWith(base + '/') || address === base;
const isAFile = (address) => /\.(png|jpe?g|webp|svg|gif|ico|css|js|pdf|xlsx?|csv|zip|woff2?)$/i.test(new URL(address).pathname);

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    await context.route((url) => !isOurs(url.href) && !/^(data|blob):/.test(url.href), (route) => route.abort());
    await context.addInitScript(remembersListeners);

    const first = await context.newPage();
    await first.goto(base + signIn);
    await first.fill('[name=email]', options.email);
    await first.fill('[name=password]', options.password);
    await first.locator('[name=password]').press('Enter');
    await first.waitForURL((url) => !/login/.test(url.pathname), { timeout: 60000 });
    await first.close();

    const pages = [];
    const inTheMenu = new Set();
    const asked = new Set();
    const queue = [...wanted.values()].filter(({ uri }) => !uri.includes('{')).map(({ uri }) => `${base}/${uri}`);
    if (options.also) {
        queue.push(...fs.readFileSync(options.also, 'utf8').split('\n').filter(Boolean).map((address) => base + address));
    }
    const deadLinks = new Map();
    const offer = (address) => {
        const { href } = new URL(address.split('#')[0]);
        const id = validation.address('GET', href);
        const known = id && wanted.get(id);
        if (!known) {
            return id;
        }
        const isAnother = known.uri.includes('{') ? known.opened < RECORDS_OF_ONE_ADDRESS : new URL(href).search && !/[?&](page|sort\w*|search\w*)=/.test(href) && known.opened < 1 + RECORDS_OF_ONE_ADDRESS;
        if (isAnother && !asked.has(href) && !queue.includes(href)) {
            known.opened++;
            queue.push(href);
        }
        return id;
    };

    const open = async (address) => {
        const id = validation.address('GET', address);
        const seen = { address: address.slice(base.length), feature: id, status: 0, faults: [] };
        const page = await context.newPage();
        const refused = new Set();
        if (options.log) {
            validation.logRequests(page, options.log);
        }
        page.on('dialog', (dialog) => dialog.dismiss().catch(() => {}));
        page.on('pageerror', (error) => seen.faults.push({ kind: error.message === 'Failed to fetch' && refused.size > 0 ? 'outside' : 'script', what: `${error.name}: ${error.message}`.slice(0, 300), where: ((error.stack || '').match(/https?:\S+?:\d+:\d+/) || [''])[0].replace(base, '') }));
        page.on('requestfailed', (request) => isOurs(request.url()) || refused.add(new URL(request.url()).host));
        page.on('response', (response) => {
            if (isOurs(response.url()) && response.status() >= 400 && response.request().resourceType() !== 'document') {
                const isUploaded = new URL(response.url()).pathname.startsWith('/storage/');
                seen.faults.push({ kind: isUploaded ? 'upload' : 'answer', what: `${response.status()} ${response.request().method()} ${response.url().slice(base.length)}`.slice(0, 300) });
            }
        });
        page.on('console', (message) => {
            if (message.type() === 'error' && !/Failed to load resource|ERR_FAILED|ERR_BLOCKED|Permissions policy violation: unload/.test(message.text())) {
                seen.faults.push({ kind: 'console', what: message.text().slice(0, 300), where: (message.location().url || '').replace(base, '') });
            }
        });
        try {
            const response = await page.goto(address, { waitUntil: 'load', timeout: 60000 });
            seen.status = response.status();
            seen.type = (response.headers()['content-type'] || '').split(';')[0];
        } catch (error) {
            if (/Download is starting|ERR_ABORTED/.test(error.message)) {
                const answer = await context.request.get(address, { timeout: 60000, headers: { Accept: 'text/html' } }).catch((failure) => ({ failure }));
                seen.status = answer.failure ? 0 : answer.status();
                seen.type = answer.failure ? '' : (answer.headers()['content-type'] || '').split(';')[0];
                seen.bytes = answer.failure ? 0 : (await answer.body()).length;
                seen.download = true;
            } else {
                seen.faults.push({ kind: 'open', what: error.message.split('\n')[0].slice(0, 300) });
            }
        }
        if (seen.status >= 500) {
            seen.faults.push({ kind: 'answer', what: `${seen.status} ${((await page.title().catch(() => '')) || (await page.locator('body').innerText().catch(() => ''))).slice(0, 300)}` });
        }
        const arrived = page.url();
        if (!seen.download && isOurs(arrived) && new URL(arrived).pathname !== new URL(address).pathname) {
            seen.arrived = arrived.slice(base.length);
        }
        if (seen.type === 'text/html' && !seen.download && seen.status < 500) {
            await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
            const read = await page.evaluate(reads).catch((error) => ({ failure: error.message.split('\n')[0] }));
            if (read.failure) {
                seen.faults.push({ kind: 'open', what: read.failure });
            } else {
                Object.assign(seen, { title: read.heading || read.title, rows: read.rows, whole: read.isWhole });
                if (read.rows === 0 && read.saysEmpty) {
                    seen.empty = true;
                }
                read.menu.filter(isOurs).forEach((link) => inTheMenu.add(validation.address('GET', link)));
                read.links.filter(isOurs).forEach((link) => {
                    if (!offer(link) && !isAFile(link)) {
                        deadLinks.set(link, [...(deadLinks.get(link) || []), seen.address]);
                    }
                });
                read.forms.forEach((form) => {
                    if (form.action && isOurs(form.action) && !validation.address(form.method, form.action)) {
                        seen.faults.push({ kind: form.isHeard ? 'form a script sends' : 'form', what: `${form.method} ${form.action.slice(base.length)} is no address of the platform`, where: form.place });
                    }
                });
                read.dead.forEach((control) => seen.faults.push({ kind: control.shown ? 'control' : 'hidden control', what: control.label || '(no words)', where: control.place }));
                [...new Set(read.pictures)].filter(isOurs).forEach((picture) => seen.faults.push({ kind: 'picture', what: picture.slice(base.length) }));
            }
        }
        if (refused.size > 0) {
            seen.outside = [...refused].sort();
        }
        await page.close();
        return seen;
    };

    const before = 'again' in options ? JSON.parse(fs.readFileSync(path.join(__dirname, '../..', evidence), 'utf8')) : null;
    if (before) {
        queue.splice(0, queue.length, ...(options.also ? queue.filter((address) => !before.pages.some((page) => base + page.address === address)) : []));
        for (const page of before.pages) {
            const isInOrder = page.status > 0 && !page.faults.some(({ kind }) => JUDGED.includes(kind) || kind === 'control');
            isInOrder ? pages.push(page) : queue.push(base + page.address);
            asked[isInOrder ? 'add' : 'delete'](base + page.address);
            const known = wanted.get(page.feature);
            if (known) {
                known.asked = true;
                known.opened = RECORDS_OF_ONE_ADDRESS + 1;
            }
        }
    }

    const didNotAnswer = new Set();
    while (queue.length > 0) {
        const batch = [];
        while (queue.length > 0 && batch.length < 3) {
            const address = queue.shift();
            const known = wanted.get(validation.address('GET', address));
            if (asked.has(address) || !known || LEAVES_THE_SESSION.test(known.uri) || NOT_BY_A_CRAWLER.test(known.uri) || (options.only && !address.includes(options.only))) {
                continue;
            }
            asked.add(address);
            known.opened = Math.max(known.opened, 1);
            known.asked = true;
            batch.push(address);
        }
        for (const seen of await Promise.all(batch.map(open))) {
            if (seen.status === 0 && !didNotAnswer.has(seen.address)) {
                didNotAnswer.add(seen.address);
                asked.delete(base + seen.address);
                queue.push(base + seen.address);
                continue;
            }
            pages.push(seen);
            console.log(`${seen.status} ${seen.address}${seen.arrived ? ` -> ${seen.arrived}` : ''} ${seen.faults.filter(({ kind }) => kind !== 'hidden control').map(({ kind, what }) => `[${kind}] ${what}`).join(' | ').slice(0, 400)}`);
        }
    }

    const dead = before ? before.dead_links : [];
    for (const [link, from] of deadLinks) {
        const answer = await context.request.get(link, { maxRedirects: 0, timeout: 60000 }).catch(() => null);
        if (!answer || answer.status() >= 400) {
            dead.push({ link: link.slice(base.length), status: answer ? answer.status() : 0, from: [...new Set(from)].slice(0, 5) });
        }
    }
    await browser.close();

    // A form or a button that no script listens to and that stands on most pages belongs to the frame around them: one fault, not one for each page.
    const inWords = ({ kind, what, where }) => `${kind}: ${what} (${where})`;
    const drawn = pages.filter((page) => page.whole);
    const ofTheFrame = [...Map.groupBy(drawn.flatMap((page) => [...new Set(page.faults.map(inWords))]), (fault) => fault)]
        .filter(([, times]) => times.length > drawn.length / 2).map(([fault]) => fault)
        .concat(before ? before.on_every_page : []);
    pages.forEach((page) => { page.faults = page.faults.filter((fault) => !ofTheFrame.includes(inWords(fault))); });

    pages.sort((one, other) => (one.address < other.address ? -1 : 1));
    const notOpened = [...wanted.values()].filter((known) => !known.asked).map(({ uri }) => uri).sort();
    if (!options.only) {
        fs.mkdirSync(path.dirname(path.join(__dirname, '../..', evidence)), { recursive: true });
        fs.writeFileSync(path.join(__dirname, '../..', evidence), '{"pages":[\n' + pages.map((page) => JSON.stringify(page)).join(',\n') + `\n],\n"on_every_page":${JSON.stringify(ofTheFrame, null, 1)},\n"dead_links":${JSON.stringify(dead, null, 1)},\n"not_opened":${JSON.stringify(notOpened, null, 1)}}\n`);
        const of = Map.groupBy(pages, (page) => page.feature);
        for (const [id, seen] of of) {
            const faults = seen.flatMap((page) => page.faults.filter(({ kind }) => JUDGED.includes(kind)).map((fault) => `${page.address}: ${fault.what}`));
            if (faults.length === 0 && seen.every((page) => page.status >= 400 || page.arrived)) {
                continue;
            }
            const answers = [...new Set(seen.map((page) => page.status))].join(', ');
            const facts = { expected: 'It answers and is drawn without an error', evidence };
            const uri = wanted.get(id).uri;
            const shows = validation.features.filter((feature) => (feature.kind === 'screen' && (feature.addresses || []).includes(uri) && !feature.untestable)
                || (feature.kind === 'menu' && feature.surface === role && inTheMenu.has(id) && feature.opens === wanted.get(id).feature.name)).map((feature) => feature.id);
            faults.length > 0
                ? validation.failed([id, ...shows], 'Opened signed in, with the data of the test world', { ...facts, actual: [...new Set(faults)].slice(0, 3).join(' | ').slice(0, 500) })
                : validation.opened([id, ...shows], 'Opened signed in, with the data of the test world', { ...facts, actual: `${answers}; ${seen.length} opened, no error of a script, no file missing` });
        }
    }
    console.log(`${pages.length} pages of ${asked.size} addresses, ${notOpened.length} not opened, ${dead.length} dead links`);
    ofTheFrame.forEach((what) => console.log(`on every page: ${what}`));
    dead.forEach(({ link, status, from }) => console.log(`dead link ${status} ${link} on ${from.join(', ')}`));
})();
