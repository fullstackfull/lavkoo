#!/usr/bin/env node
/**
 * Presses every control of the pages in a test world whose templates `mark.php` has marked, and writes down what each of them did.
 *
 *   node scripts/validation/press.js <admin|vendor|website> --base=http://127.0.0.1:8420 --email=… --password=… --out=<folder> [--part=1/3] [--pages=<file>] [--ids=<file>] [--guest] [--phone]
 *
 * Tabs are chosen, buttons pressed (and their question answered with yes), filters searched with a word of the list and with one it cannot
 * hold, files fetched, forms sent once without what they require and once with good values, after which the page is opened again and the value
 * looked for. It changes and deletes: reset the world afterwards. The pages are those `crawl.js` opened, or the addresses in `--pages`.
 * An address may be followed by what brings its control out, each after ` | `: a selector to press, or `selector := value` to fill or to choose, or `/address` to go on to.
 * `--with=<file>` holds what a form needs that nobody can guess: { "<id>": { "<selector in the form>": "<value>" } }.
 * `--guest` does not sign in; `--phone` opens the pages as wide as a phone. It writes facts, one line for each control, to <out>/<role>-<part>.jsonl; `judge.js` makes results of them.
 */
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const { inventory } = require('./lib.js');

const role = process.argv[2];
const options = Object.fromEntries(process.argv.slice(3).map((argument) => argument.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const base = (options.base || '').replace(/\/$/, '');
if (!['admin', 'vendor', 'website'].includes(role) || !/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base) || !options.out) {
    console.error('press.js <admin|vendor|website> --base=http://127.0.0.1:<port> --email=… --password=… --out=<folder>');
    process.exit(2);
}
const signIn = { admin: '/login/admin', vendor: '/vendor/auth/login', website: '/customer/auth/login' }[role];
const [part, parts] = (options.part || '1/1').split('/').map(Number);
const out = path.join(options.out, `${role}-${part}.jsonl`);
const only = options.ids && new Set(fs.readFileSync(options.ids, 'utf8').split(/\s+/).filter(Boolean));
/** What would end this run for everybody: the session, the way in, the whole shop. They are tried by hand. */
const ENDS_THE_RUN = /logout|log-out|sign-out|maintenance|clean-db|clear-db|db-clean|login-url|software-update|environment-setup|addon|theme\/(delete|activate)|forgot|profile\/(update|password)|account-delete/i;
const given = options.with ? JSON.parse(fs.readFileSync(options.with, 'utf8')) : {};
const features = new Map(inventory().map((feature) => [feature.id, feature]));

const pages = options.pages ? fs.readFileSync(options.pages, 'utf8').split('\n').filter(Boolean)
    : JSON.parse(fs.readFileSync(path.join(__dirname, `../../docs/final-validation/evidence/crawl-${role}.json`), 'utf8')).pages
        .filter((page) => page.status === 200 && !page.arrived && !page.download && page.type === 'text/html').map((page) => page.address);

/** The words of two states of an element that differ, after its name. */
const whatIsNew = (before, after) => {
    const [old, now] = [before, after].map((state) => state.split(' '));
    return `${now[0]}: ${old.filter((word) => !now.includes(word)).join(' ')} → ${now.filter((word) => !old.includes(word)).join(' ')}`.slice(0, 260);
};
const write = (fact) => fs.appendFileSync(out, JSON.stringify(fact) + '\n');
const isOurs = (address) => address.startsWith(base + '/') || address === base;

/** Runs in the page: what is drawn of one control, after whatever it is folded into has been opened. */
const reveal = (id) => {
    const all = [...document.querySelectorAll(`[data-feature="${id}"]`)];
    const isShown = (element) => element.getClientRects().length > 0 && getComputedStyle(element).visibility !== 'hidden';
    let element = all.find((one) => isShown(one) && !one.disabled) || all.find((one) => !one.disabled) || all[0];
    if (!element) {
        return 'absent';
    }
    element.setAttribute('data-pressed', '');
    let how = 'shown';
    for (let at = element; at && at !== document.body && !isShown(element); at = at.parentElement) {
        const { bootstrap, jQuery } = window;
        if (at.matches('.modal')) {
            bootstrap?.Modal?.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(at).show() : jQuery?.(at).modal?.('show');
            how = 'in a dialog';
        } else if (at.matches('.offcanvas')) {
            bootstrap?.Offcanvas?.getOrCreateInstance?.(at).show();
            how = 'in a side panel';
        } else if (at.matches('.tab-pane, .collapse, .dropdown-menu, details, .d-none')) {
            at.classList.add('show', 'active');
            at.classList.remove('d-none');
            at.open = true;
            how = 'folded';
        }
    }
    return element.disabled ? 'disabled' : how;
};

const facts = () => ({
    text: document.body.innerText.length,
    nodes: document.querySelectorAll('*').length,
    open: document.querySelectorAll('.modal.show, .offcanvas.show, .dropdown-menu.show, .collapse.show, .swal2-popup, .toast, dialog[open], [popover]:popover-open').length,
    values: [...document.querySelectorAll('input, select, textarea')].map((field) => field.type === 'checkbox' || field.type === 'radio' ? field.checked : field.value).join('').slice(0, 20000),
    classes: [...document.querySelectorAll('body *')].map((element) => element.className?.baseVal ?? element.className).join('|'),
});

/** Runs in the page: the lines a person reads on it, so that what a press brought or took away can be told. */
const linesOf = () => [...new Set(document.body.innerText.split('\n').map((line) => line.replace(/\s+/g, ' ').trim()).filter((line) => line.length > 1))].slice(0, 4000);
/** Runs in the page: how each element stands, so that a switch that changes no word is seen to have turned something. */
const stateOf = () => [document.documentElement, ...document.querySelectorAll('body, body *')].map((element) => {
    const held = [...element.attributes].filter(({ name }) => !['id', 'data-feature', 'data-pressed'].includes(name)).map(({ name, value }) => `${name}=${value}`).join(' ').slice(0, 400);
    const value = ['INPUT', 'SELECT', 'TEXTAREA'].includes(element.tagName) ? ` = ${['checkbox', 'radio'].includes(element.type) ? element.checked : element.value.slice(0, 60)}` : '';
    return `${element.tagName.toLowerCase()}${element.id ? `#${element.id}` : ''} ${held}${value}`;
});
const heldByTheBrowser = () => ({ focus: document.activeElement && document.activeElement !== document.body ? `${document.activeElement.tagName.toLowerCase()} ${document.activeElement.name || document.activeElement.id || String(document.activeElement.className).slice(0, 40)}` : '', scroll: Math.round(window.scrollY), did: window.didInTheBrowser || [] });
const openNow = () => [...document.querySelectorAll('.modal.show, .offcanvas.show, .dropdown-menu.show, .collapse.show, .swal2-popup, dialog[open], [popover]:popover-open, .tab-pane.active')].filter((one) => one.getClientRects().length > 0).map((one) => (one.id ? `#${one.id}` : `.${String(one.className).split(' ').slice(0, 3).join('.')}`));

const says = () => [...document.querySelectorAll('.toast, .toast-message, #toast-container, .swal2-popup, .alert-danger, .invalid-feedback, .error, .text-danger, [role=alert]')]
    .filter((element) => element.getClientRects().length > 0).map((element) => element.innerText.replace(/\s+/g, ' ').trim()).filter((words) => words.length > 2).slice(0, 4).join(' | ').slice(0, 300);

/** Runs in the page: fills what a form asks for, and answers with the field whose value is looked for afterwards. */
const fill = ({ id, word, password }) => {
    const form = document.querySelector('[data-pressed]');
    const isShown = (element) => element.getClientRects().length > 0;
    const set = (field, value) => {
        Object.getOwnPropertyDescriptor(Object.getPrototypeOf(field), 'value').set.call(field, value);
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };
    let probe = null;
    const files = [];
    for (const field of form.elements) {
        // The picker of a country takes the name off the field of a number and writes the whole number into a hidden one.
        if (field.type === 'tel' && !field.name && !field.value && !field.disabled) {
            set(field, '512345678');
        }
        if (!field.name || field.disabled || field.readOnly || ['hidden', 'submit', 'button', 'reset'].includes(field.type)) {
            continue;
        }
        const name = field.name.toLowerCase();
        if (field.type === 'file') {
            if (field.required) {
                files.push([field.name, field.accept]);
            }
        } else if (field.tagName === 'SELECT') {
            if (!field.value || (field.multiple && field.selectedOptions.length === 0)) {
                const option = [...field.options].find((one) => one.value && !one.disabled);
                if (option) {
                    option.selected = true;
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        } else if (field.type === 'checkbox' || field.type === 'radio') {
            if ((field.required || field.name.endsWith('[]')) && !form.querySelector(`[name="${CSS.escape(field.name)}"]:checked`)) {
                field.click();
            }
        } else if (!field.value) {
            const later = new Date(Date.now() + (/end|expire|until|_to$|^to$/.test(name) ? 19 : 9) * 864e5).toISOString();
            const value = { email: `${word.toLowerCase()}@world.test`, number: String(Math.max(Number(field.min) || 1, 1)), tel: ['+966', '512345678'].join(''), url: 'https://world.test/', date: later.slice(0, 10), 'datetime-local': later.slice(0, 16), time: '10:00', color: '#112233', password: /^(new_|confirm_|re)?password(_confirmation)?$/.test(name) ? `${password}aA1!` : password }[field.type]
                || (/e-?mail/.test(name) ? `${word.toLowerCase()}@world.test` : /phone|mobile/.test(name) ? '512345678' : /url|link/.test(name) ? 'https://world.test/' : /date/.test(name) ? later.slice(0, 10) : /amount|price|quantity|stock|number|percent|fee|cost|discount|limit|priority/.test(name) ? '5' : word);
            set(field, value);
            if (value === word && !probe) {
                probe = { name: field.name, value: word };
            }
        } else if (!probe && isShown(field) && ['text', 'textarea'].includes(field.type) && /^[\p{L}\s.,!'-]{3,}$/u.test(field.value) && !/slug|code|key|currency|timezone|route|url|lang/.test(name)) {
            const value = `${field.value.replace(/ Probe\w+$/, '')} ${word}`.slice(field.maxLength > 0 ? -field.maxLength : undefined);
            set(field, value);
            probe = { name: field.name, value };
        } else if (!probe && isShown(field) && field.type === 'number' && !/id$/.test(name)) {
            const next = Number(field.value) + (Number(field.step) || 1);
            const value = String(field.max !== '' && next > Number(field.max) ? Number(field.value) - (Number(field.step) || 1) : next);
            set(field, value);
            probe = { name: field.name, value };
        }
    }
    if (!probe) {
        const box = [...form.elements].find((field) => field.type === 'checkbox' && field.name && !field.disabled && !field.name.endsWith('[]'));
        if (box) {
            box.checked = !box.checked;
            probe = { name: box.name, checked: box.checked };
        }
    }
    if (!probe) {
        const select = [...form.elements].find((field) => field.tagName === 'SELECT' && field.name && !field.multiple && !field.disabled && field.options.length > 1);
        const option = select && [...select.options].find((one) => one.value && !one.selected && !one.disabled);
        if (option) {
            set(select, option.value);
            probe = { name: select.name, value: option.value };
        }
    }
    return { probe, files };
};

/** A file a field that accepts these kinds will take: the picture, unless it wants another kind. */
const aFileOf = (kinds) => {
    const held = { json: ['{}', 'application/json'], csv: ['name\nProbe\n', 'text/csv'], xml: ['<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>', 'text/xml'], pdf: ['%PDF-1.4\n%%EOF', 'application/pdf'] };
    const wanted = Object.keys(held).find((kind) => (kinds || '').includes(kind) && !/image|png|jpe?g/.test(kinds));

    return wanted ? { name: `probe.${wanted}`, mimeType: held[wanted][1], buffer: Buffer.from(held[wanted][0]) } : path.join(options.out, 'probe.png');
};

const isKept = ({ id, probe }) => {
    const forms = [...document.querySelectorAll(`[data-feature="${id}"]`)];
    for (const form of forms) {
        const field = [...form.elements].find((one) => one.name === probe.name && one.type !== 'hidden');
        if (field && ('checked' in probe ? field.checked === probe.checked : field.value === probe.value || Number(field.value) === Number(probe.value) && probe.value !== '')) {
            return 'the field holds it';
        }
    }
    return !('checked' in probe) && probe.value.length > 5 && document.body.innerText.includes(probe.value) ? 'the page shows it' : '';
};

const rowsOf = () => [...document.querySelectorAll('table:not(.v2-pop-table) tbody tr')].filter((row) => row.children.length > 1 && row.getClientRects().length > 0).map((row) => row.innerText.replace(/\s+/g, ' ').trim());

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext({ permissions: ['clipboard-read', 'clipboard-write', 'notifications'], viewport: options.phone === undefined ? { width: 1440, height: 900 } : { width: 390, height: 844 }, reducedMotion: 'reduce', acceptDownloads: true });
    await context.addInitScript(() => {
        window.didInTheBrowser = [];
        const tell = (words) => window.didInTheBrowser.push(String(words).slice(0, 160));
        window.print = () => tell('printed the page');
        const copy = document.execCommand.bind(document);
        document.execCommand = (what, ...rest) => { tell(`${what} ${String(window.getSelection())}`); return copy(what, ...rest); };
        if (navigator.clipboard) {
            const write = navigator.clipboard.writeText.bind(navigator.clipboard);
            navigator.clipboard.writeText = (text) => { tell(`copied ${text}`); return write(text); };
        }
        const open = window.open.bind(window);
        window.open = (address, ...rest) => { tell(`opened ${address}`); return open(address, ...rest); };
    });
    await context.route((url) => !isOurs(url.href) && !/^(data|blob):/.test(url.href), (route) => route.abort());
    const enter = async () => {
        if ('guest' in options) {
            return;
        }
        const page = await context.newPage();
        await page.goto(base + signIn);
        if (/login/.test(new URL(page.url()).pathname)) {
            await page.locator('[name=email]:visible, [name=user_identity]:visible, [name=user_id]:visible').first().fill(options.email);
            await page.locator('[name=password]:visible').first().fill(options.password);
            await page.locator('[name=password]:visible').first().press('Enter');
            await page.waitForURL((url) => !/login/.test(url.pathname), { timeout: 60000 });
        }
        await page.close();
    };
    await enter();
    context.setDefaultTimeout(12000);

    const taken = new Set(fs.existsSync(out) ? fs.readFileSync(out, 'utf8').split('\n').filter(Boolean).map((line) => JSON.parse(line).id) : []);
    const once = path.join(options.out, 'taken');
    fs.mkdirSync(once, { recursive: true });
    /** The first of the parts to meet a control presses it. */
    const take = (id) => {
        if (taken.has(id) || (only && !only.has(id)) || !features.has(id) || features.get(id).untestable) {
            return false;
        }
        taken.add(id);
        try {
            fs.closeSync(fs.openSync(path.join(once, id), 'wx'));
            return true;
        } catch {
            return false;
        }
    };

    const watch = (page) => {
        const seen = { requests: [], errors: [], download: null, dialogs: [], wrote: [], showed: null, readFor: null };
        const underWay = new Set();
        page.underWay = underWay;
        page.on('request', (request) => ['document', 'xhr', 'fetch'].includes(request.resourceType()) && underWay.add(request));
        page.on('requestfinished', (request) => underWay.delete(request));
        page.on('requestfailed', (request) => underWay.delete(request));
        page.on('dialog', (dialog) => { seen.dialogs.push(dialog.message().slice(0, 120)); dialog.accept().catch(() => {}); });
        page.on('pageerror', (error) => /Failed to fetch|NetworkError|AbortError|^not granted$/.test(error.message) || seen.errors.push(`${error.name}: ${error.message}`.slice(0, 250)));
        page.on('download', (download) => { seen.download = download.suggestedFilename(); download.cancel().catch(() => {}); });
        page.on('response', (response) => {
            const request = response.request();
            if (isOurs(response.url()) && ['document', 'xhr', 'fetch'].includes(request.resourceType())) {
                seen.requests.push(`${response.status()} ${request.method()} ${response.url().slice(base.length)}`.slice(0, 200));
                const { 'x-wrote': wrote, 'x-showed': showed, 'x-asked': readFor } = response.headers();
                seen.readFor = readFor && readFor !== '[]' ? readFor.slice(0, 700) : seen.readFor;
                if (wrote && wrote !== '[]') {
                    seen.wrote.push(`${request.method()} ${new URL(response.url()).pathname}: ${wrote}`.slice(0, 3000));
                }
                seen.showed = showed && showed !== '[]' ? showed.slice(0, 600) : seen.showed;
            }
        });
        return seen;
    };
    /** Until nothing it asked for is under way. A panel asks for its news again and again, so the network never falls silent. */
    const settle = async (page, most = 6000) => {
        const until = Date.now() + most;
        do {
            await page.waitForTimeout(250);
        } while (page.underWay.size > 0 && Date.now() < until);
        await page.waitForLoadState('load', { timeout: 6000 }).catch(() => {});
    };
    const forget = (seen) => Object.assign(seen, { requests: [], errors: [], download: null, dialogs: [], wrote: [], showed: null, readFor: null });

    const tries = {
        async tab(page, id) {
            const target = await page.evaluate(() => {
                const tab = document.querySelector('[data-pressed]');
                const place = tab.getAttribute('data-bs-target') || tab.getAttribute('data-target') || tab.getAttribute('href') || '';
                tab.click();
                return place;
            });
            await settle(page);
            return page.evaluate((place) => {
                let pane = null;
                try { pane = place.length > 1 && document.querySelector(place); } catch { /* no selector */ }
                const others = pane ? [...pane.parentElement.children].filter((one) => one !== pane && one.matches('.tab-pane') && one.getClientRects().length > 0).length : 0;
                return { target: place, works: Boolean(pane) && pane.getClientRects().length > 0 && others === 0, otherParts: others };
            }, target);
        },
        async button(page, id, seen) {
            const task = await page.evaluate(() => {
                const button = document.querySelector('[data-pressed]');
                const called = `${button.type} ${button.className} ${button.id} ${button.textContent}`;
                const form = button.form || button.closest('form') || document.getElementById(button.getAttribute('form') || '');
                const typed = form && /reset|clear|إعادة/i.test(called) && [...form.elements].find((one) => ['text', 'textarea', 'number', 'email', 'search'].includes(one.type) && !one.readOnly && !one.disabled && one.getClientRects().length > 0);
                typed && typed.setAttribute('data-typed', typed.value);
                const upload = /remove[-_]btn/.test(called) && (button.closest('.upload-file, .custom-upload-input-file-area, .image-upload, .upload-file-new') || button.parentElement?.parentElement)?.querySelector('input[type=file]');
                upload && upload.setAttribute('data-upload', '');
                return { typed: Boolean(typed), upload: Boolean(upload) };
            });
            if (task.typed) {
                await page.locator('[data-typed]').first().fill('7').catch(() => {});
            }
            if (task.upload) {
                await page.locator('[data-upload]').first().setInputFiles(path.join(options.out, 'probe.png')).catch(() => {});
                await page.waitForTimeout(400);
            }
            let hasAskedForAFile = false;
            page.once('filechooser', () => { hasAskedForAFile = true; });
            const before = await page.evaluate(facts);
            const [stateBefore, heldBefore] = [await page.evaluate(stateOf), await page.evaluate(heldByTheBrowser)];
            const [linesBefore, openBefore] = [await page.evaluate(linesOf), await page.evaluate(openNow)];
            const place = page.url();
            const target = await page.evaluate(() => {
                const button = document.querySelector('[data-pressed]');
                return button.getAttribute('data-bs-target') || button.getAttribute('data-target') || '';
            });
            const wasOpen = target && await page.evaluate((selector) => { try { return document.querySelector(selector)?.getClientRects().length > 0; } catch { return false; } }, target);
            await page.locator('[data-pressed]').first().click({ timeout: 2500 }).catch(() => page.evaluate(() => document.querySelector('[data-pressed]')?.click()));
            await settle(page);
            const said = await page.evaluate(says).catch(() => '');
            const question = await page.locator('.swal2-confirm:visible').count().catch(() => 0);
            if (question > 0) {
                await page.locator('.swal2-confirm:visible').first().click({ timeout: 2500 }).catch(() => {});
                await settle(page);
            }
            const after = await page.evaluate(facts).catch(() => null);
            const fact = { said, asked: question > 0, arrived: page.url() === place ? undefined : page.url().slice(base.length), changed: after && Object.keys(before).filter((key) => before[key] !== after[key]), saidAfter: question > 0 ? await page.evaluate(says).catch(() => '') : undefined };
            const [linesAfter, openAfter] = [await page.evaluate(linesOf).catch(() => []), await page.evaluate(openNow).catch(() => [])];
            fact.appeared = linesAfter.filter((line) => !linesBefore.includes(line)).slice(0, 12).join(' ¦ ').slice(0, 400);
            fact.gone = linesBefore.filter((line) => !linesAfter.includes(line)).slice(0, 8).join(' ¦ ').slice(0, 250);
            fact.opened = openAfter.filter((one) => !openBefore.includes(one)).slice(0, 4);
            fact.shut = openBefore.filter((one) => !openAfter.includes(one)).slice(0, 4);
            const [stateAfter, heldAfter] = [await page.evaluate(stateOf).catch(() => []), await page.evaluate(heldByTheBrowser).catch(() => heldBefore)];
            fact.turned = stateAfter.length === stateBefore.length ? stateAfter.flatMap((state, at) => (state === stateBefore[at] ? [] : [whatIsNew(stateBefore[at], state)])).slice(0, 5) : [`${stateBefore.length} elements → ${stateAfter.length}`];
            fact.did = heldAfter.did.concat(heldAfter.focus !== heldBefore.focus && !heldAfter.focus.startsWith('button') ? [`the hand is on ${heldAfter.focus}`] : [], Math.abs(heldAfter.scroll - heldBefore.scroll) > 40 ? [`scrolled from ${heldBefore.scroll} to ${heldAfter.scroll}`] : []);
            fact.did.push(...await page.evaluate(() => {
                const [typed, upload] = [document.querySelector('[data-typed]'), document.querySelector('[data-upload]')];
                return [
                    typed && typed.value === typed.dataset.typed && `${typed.name || typed.id} was put back to «${typed.value}»`,
                    upload && upload.files.length === 0 && 'the chosen picture was taken off',
                ].filter(Boolean);
            }).catch(() => []), ...(hasAskedForAFile ? ['asked for a file'] : []));
            if (target) {
                const isOpen = await page.evaluate((selector) => { try { return document.querySelector(selector)?.getClientRects().length > 0; } catch { return false; } }, target).catch(() => false);
                Object.assign(fact, { target, works: Boolean(isOpen) !== Boolean(wasOpen) });
            }
            return fact;
        },
        async export(page, id, seen) {
            const address = await page.evaluate(() => document.querySelector('[data-pressed]').href || '');
            if (!isOurs(address)) {
                await page.evaluate(() => document.querySelector('[data-pressed]').click());
                await settle(page);
                return { address, pressed: true };
            }
            const answer = await context.request.get(address, { timeout: 120000 });
            const body = await answer.body();
            const type = (answer.headers()['content-type'] || '').split(';')[0];
            const file = path.join(options.out, 'files', id);
            fs.mkdirSync(path.dirname(file), { recursive: true });
            fs.writeFileSync(file, body);
            return { address: address.slice(base.length), status: answer.status(), type, bytes: body.length, name: answer.headers()['content-disposition'], rowsOnThePage: (await page.evaluate(rowsOf)).length };
        },
        async filter(page, id, seen) {
            const before = await page.evaluate(rowsOf);
            const field = await page.evaluate(() => {
                const form = document.querySelector('[data-pressed]');
                const search = [...form.elements].find((one) => one.tagName !== 'SELECT' && /search|^q$|keyword/i.test(one.name || '') && !['hidden', 'submit'].includes(one.type)) || null;
                search?.setAttribute('data-search', '');
                return { search: search?.name || null, others: [...form.elements].filter((one) => one.name && one !== search && one.type !== 'hidden').map((one) => one.name) };
            });
            const send = async () => {
                await page.evaluate(() => {
                    const form = document.querySelector('[data-pressed]');
                    form.noValidate = true;
                    form.requestSubmit();
                });
                await settle(page);
            };
            if (field.search) {
                const words = [...new Set(before.slice(0, 2).flatMap((row) => row.split(/[\s,()|:]+/)).filter((word) => /^[\p{L}\d][\p{L}\d._-]{2,}$/u.test(word)))].slice(0, 7);
                for (const word of words) {
                    await page.evaluate((text) => { document.querySelector('[data-search]').value = text; }, word);
                    await send();
                    const found = await page.evaluate(rowsOf);
                    const askedForTheWord = seen.readFor;
                    await page.goto(page.url().split('?')[0]).catch(() => {});
                    if (found.length > 0) {
                        await page.evaluate(reveal, id);
                        await page.evaluate((name) => document.querySelector('[data-pressed]')?.elements[name]?.setAttribute('data-search', ''), field.search);
                        await page.evaluate(() => { const search = document.querySelector('[data-search]'); if (search) { search.value = 'zzqxnothing'; } });
                        await send();
                        const none = await page.evaluate(rowsOf);
                        return { ...field, word, readFor: askedForTheWord, before: before.length, found: found.length, withTheWord: found.filter((row) => row.toLowerCase().includes(word.toLowerCase())).length, ofNothing: none.length };
                    }
                    await page.evaluate(reveal, id);
                    await page.evaluate((name) => document.querySelector('[data-pressed]')?.elements[name]?.setAttribute('data-search', ''), field.search);
                }
                return { ...field, before: before.length, words };
            }
            const chosen = await page.evaluate(() => {
                const form = document.querySelector('[data-pressed]');
                const select = [...form.elements].find((one) => one.tagName === 'SELECT' && one.options.length > 1);
                if (!select) {
                    return null;
                }
                const option = [...select.options].find((one) => one.value && !one.selected && !one.disabled && one.value !== 'custom_date');
                if (!option) {
                    return null;
                }
                select.value = option.value;
                return { name: select.name, value: option.value };
            });
            await send();
            const kept = chosen && await page.evaluate(({ name, value }) => document.querySelector(`[name="${CSS.escape(name)}"]`)?.value === value, chosen);
            return { ...field, chosen, kept, arrived: page.url().slice(base.length), before: before.length, after: (await page.evaluate(rowsOf)).length };
        },
        async form(page, id, seen) {
            const place = page.url();
            const word = `Probe${id.slice(3, 9)}`;
            const missing = await page.evaluate(() => {
                const form = document.querySelector('[data-pressed]');
                const required = [...form.elements].filter((field) => field.required && field.name && !['hidden', 'file', 'checkbox', 'radio'].includes(field.type) && field.tagName !== 'SELECT');
                required.forEach((field) => { field.value = ''; });
                return required.map((field) => field.name);
            });
            const fact = { required: missing };
            const send = async () => {
                const isAskedInADialog = await page.evaluate(() => {
                    const form = document.querySelector('[data-pressed]');
                    const asks = form.querySelector('.custom-modal-plugin') || (form.id && document.querySelector(`.custom-modal-plugin[data-modal-form="#${CSS.escape(form.id)}"], [data-id="${CSS.escape(form.id)}"], [data-form-id="${CSS.escape(form.id)}"]`));
                    asks && asks.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
                    return Boolean(asks);
                });
                if (isAskedInADialog) {
                    await page.waitForTimeout(700);
                    const dialog = page.locator('.modal.show, .swal2-popup').last();
                    if (await dialog.count() > 0) {
                        for (const secret of await dialog.locator('input[type=password]:visible').all()) {
                            await secret.fill(options.password);
                        }
                        await dialog.locator('.swal2-confirm, [type=submit]:visible, .btn-primary:visible, .btn--primary:visible').first().click({ timeout: 2500 }).catch(() => {});
                    }
                    await settle(page);
                    return;
                }
                await page.evaluate(() => {
                    const form = document.querySelector('[data-pressed]');
                    form.noValidate = true;
                    const buttons = [...form.querySelectorAll('button, input[type=submit]')].filter((one) => !one.disabled && one.type !== 'reset');
                    const sends = buttons.find((one) => one.type === 'submit') || buttons.find((one) => /submit|save|update|store/i.test(one.className + one.id));
                    sends ? sends.click() : form.requestSubmit();
                });
                await settle(page);
                if (await page.locator('.swal2-confirm:visible').count().catch(() => 0) > 0) {
                    await page.locator('.swal2-confirm:visible').first().click({ timeout: 2500 }).catch(() => {});
                    await settle(page);
                }
            };
            if (missing.length > 0) {
                await send();
                fact.refused = { said: await page.evaluate(says).catch(() => ''), requests: seen.requests.slice(0, 4) };
                await page.openAnew();
                forget(seen);
                if (await page.evaluate(reveal, id) === 'absent') {
                    return { ...fact, goneAfterRefusal: true };
                }
            }
            const fillTheForm = () => page.evaluate(fill, { id, word, password: options.password });
            let filled = await fillTheForm();
            await page.waitForTimeout(500);
            if (page.url() !== place) {
                await settle(page, 2000);
                await page.evaluate(reveal, id);
                filled = await fillTheForm();
            }
            const { probe } = filled;
            const files = filled.files.filter(([name]) => !Object.keys(given[id] || {}).some((selector) => selector.startsWith('file:') && selector.includes(name)));
            for (const [selector, value] of Object.entries(given[id] || {})) {
                if (selector.startsWith('file:')) {
                    await page.locator(`[data-pressed] ${selector.slice(5)}`).first().setInputFiles(value);
                    continue;
                }
                fact.given = await page.evaluate(({ selector: wanted, value: text }) => {
                    const field = document.querySelector('[data-pressed]').querySelector(wanted);
                    if (!field) {
                        return `no ${wanted}`;
                    }
                    if (['checkbox', 'radio'].includes(field.type)) {
                        field.checked = text !== false;
                    } else if (field.multiple) {
                        [...field.options].forEach((option) => { option.selected = [].concat(text).includes(option.value); });
                    } else {
                        field.value = text;
                    }
                    ['input', 'change'].forEach((kind) => field.dispatchEvent(new Event(kind, { bubbles: true })));
                    window.jQuery?.(field).trigger('change');
                    return fieldIsLeft(field.value);
                    function fieldIsLeft(now) { return [].concat(text).includes(now) || text === true ? 'as given' : `holds ${now}`; }
                }, { selector, value });
            }
            for (const [name, kinds] of files) {
                await page.locator(`[data-pressed] [name="${name}"]`).first().setInputFiles(aFileOf(kinds)).catch(() => {});
            }
            fact.probe = probe;
            forget(seen);
            await send();
            const others = await page.locator('[data-pressed] input[type=file]').count().catch(() => 0);
            if (page.url() === place && others > 0 && (fact.refused || fact.probe)) {
                for (let at = 0; at < others; at++) {
                    const field = page.locator('[data-pressed] input[type=file]').nth(at);
                    await field.setInputFiles(aFileOf(await field.getAttribute('accept'))).catch(() => {});
                }
                forget(seen);
                await send();
            }
            Object.assign(fact, { said: await page.evaluate(says).catch(() => ''), wrote: seen.wrote.slice(0, 4), requests: seen.requests.slice(0, 5), arrived: page.url() === place ? undefined : page.url().slice(base.length) });
            if (probe) {
                fact.kept = page.url() === place ? '' : await page.evaluate(isKept, { id, probe }).catch(() => '');
                if (!fact.kept) {
                    await page.openAnew();
                    fact.kept = await page.evaluate(isKept, { id, probe }).catch(() => '');
                }
            }
            return fact;
        },
    };

    /** A page may have changed the language or the market of the session, and the next one would be read in it. */
    const beginAnew = async () => {
        await context.clearCookies();
        await enter();
    };
    let isMoved = false;
    const mine = pages.filter((_, at) => at % parts === part - 1);
    for (const [at, line] of mine.entries()) {
        const [address, ...steps] = line.split(' | ');
        const page = await context.newPage();
        const seen = watch(page);
        const open = page.openAnew = async () => {
            if (isMoved) {
                isMoved = false;
                await beginAnew();
            }
            forget(seen);
            await page.goto(base + address, { waitUntil: 'load', timeout: 60000 });
            if (/login/.test(new URL(page.url()).pathname) && !/login/.test(address)) {
                await enter();
                await page.goto(base + address, { waitUntil: 'load', timeout: 60000 });
            }
            await settle(page, 2000);
            for (const step of steps) {
                if (step.startsWith('/')) {
                    await page.goto(base + step, { waitUntil: 'load', timeout: 60000 });
                    await settle(page);
                    continue;
                }
                const [selector, value] = step.split(' := ');
                const target = page.locator(`${selector}:visible`).first();
                const isAList = value !== undefined && await target.evaluate((element) => element.tagName === 'SELECT');
                await (value === undefined ? target.click({ timeout: 5000 }) : isAList ? target.selectOption(value, { timeout: 5000 }) : target.fill(value, { timeout: 5000 }));
                await settle(page);
            }
        };
        try {
            await open();
            const controls = await page.evaluate(() => [...new Set([...document.querySelectorAll('[data-feature]')].map((element) => element.dataset.feature))]);
            const order = ['tab', 'button', 'export', 'filter', 'form'];
            const list = controls.filter((id) => features.has(id) && tries[features.get(id).kind]).sort((one, other) => order.indexOf(features.get(one).kind) - order.indexOf(features.get(other).kind));
            let isFresh = true;
            for (const id of list) {
                const { kind, key } = features.get(id);
                if ((!('guest' in options) && ENDS_THE_RUN.test(key)) || !take(id)) {
                    continue;
                }
                const fact = { id, kind, page: address, after: steps.length ? steps : undefined };
                const began = Date.now();
                try {
                    if (!isFresh) {
                        await open();
                    }
                    isFresh = false;
                    fact.onOpening = seen.errors.slice(0, 2);
                    fact.place = await page.evaluate(reveal, id);
                    if (!['absent', 'disabled'].includes(fact.place)) {
                        await page.waitForTimeout(fact.place === 'shown' ? 0 : 400);
                        forget(seen);
                        Object.assign(fact, await tries[kind](page, id, seen));
                    }
                } catch (error) {
                    fact.stopped = error.message.split('\n')[0].slice(0, 250);
                }
                Object.assign(fact, { wrote: fact.wrote || seen.wrote.slice(0, 4), showed: seen.showed, readFor: fact.readFor || seen.readFor || undefined, errors: seen.errors.slice(0, 3), requests: fact.requests || seen.requests.slice(0, 5), download: seen.download || undefined, dialogs: seen.dialogs.length ? seen.dialogs : undefined });
                isMoved = /storefront|language|currenc|locale|direction/i.test(`${key} ${fact.requests.join(' ')}`);
                fact.ms = Date.now() - began;
                write(fact);
            }
        } catch (error) {
            console.log(`${address}: ${error.message.split('\n')[0]}`);
        }
        await page.close().catch(() => {});
        console.log(`${at + 1}/${mine.length} ${address}`);
    }
    await browser.close();
    console.log('done');
})();
