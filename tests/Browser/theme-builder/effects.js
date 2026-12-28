/*
 * Every setting of every component, one value at a time, laid beside the same component without it: does a shopper see a difference?
 *
 *   node tests/Browser/theme-builder/effects.js desktop|tablet|mobile|dark|app|motion|arrangements|footer [component,component]
 *
 * Two untouched copies stand on each page, and whatever differs between those two is noise, not an effect.
 */
const { execFileSync } = require('child_process');
const { BASE, facts, haveLookedAt, isSeen, picturesAreIn, read, schema, signIn, write } = require('./lib');

const pass = process.argv[2] || 'desktop';
const only = (process.argv[3] || '').split(',').filter(Boolean);
const PASSES = {
    desktop: { width: 1280, suffixes: [''] },
    tablet: { width: 820, suffixes: ['_tablet'] },
    mobile: { width: 390, suffixes: ['_mobile'] },
    dark: { width: 1280, suffixes: ['_dark'], dark: true },
    app: { width: 390, suffixes: ['_app'], app: true },
    motion: { width: 1280, suffixes: [''], motion: true },
    // Every own setting again in each arrangement the component offers: one that does nothing in an arrangement must not be shown in it.
    arrangements: { width: 1280, suffixes: [''], arranged: true },
    // A component of the pages that may stand in the footer as well is drawn by the footer there.
    footer: { width: 1280, suffixes: [''], footer: true },
};
const { width, suffixes, dark, app, motion, arranged, footer } = PASSES[pass];
const plan = schema();
const WORDS = 'Probe <i>words</i> 7';
const PICTURE = '/public/assets/lavkoo/placeholders/tall-forest.webp';

const STRETCH = motion ? 24 : 36;

function valuesOf(key, field) {
    const other = (list, seen) => (list || []).filter((id) => !(seen || []).includes(id));
    switch (field.type) {
        case 'select': return field.options.filter((option) => option !== field.default);
        case 'source': return ['best_selling', 'new_arrival', 'top_rated'];
        case 'boolean': return [field.default ? '0' : '1'];
        case 'number': return [...new Set([field.min, field.max, field.default === null ? Math.round((field.min + field.max) / 2) : null].filter((value) => value !== null && value !== undefined && value !== field.default))];
        case 'color': return ['#A32638'];
        case 'text': case 'textarea': return [key === 'cutoff' ? '23:30' : WORDS];
        case 'richtext': return ['<h3>Probe words 7</h3><script>window.__probe=1</script><p onclick="window.__probe=1">Text</p>'];
        case 'image': return [PICTURE];
        case 'video': return ['/public/assets/lavkoo/placeholders/probe.mp4'];
        case 'link': return ['/brands?probe=7'];
        case 'focal': return ['5,95'];
        case 'datetime': return [new Date(Date.now() + 12 * 864e5).toISOString().slice(0, 16), '2026-01-01T10:00'];
        case 'banner': return [String(plan.rows.banner[2])];
        case 'resource': { const ids = other(plan.rows[field.resource || 'category'], []); return field.multiple ? [ids.slice(-2).reverse().join(',')] : [...new Set([ids[0], ids[ids.length - 1]])].map(String); }
        case 'markets': return ['AE'];
        default: return [];
    }
}

/* What has to be chosen first for a setting to have anything to act on, beyond what its own `depends_on` says. */
const FIRST = require('./context.json');

const ARRANGEMENTS = ['style', 'layout', 'display', 'hero_style'];
const isShownIn = (field, name, option) => !field.depends_on?.[name] || field.depends_on[name].includes(option);

function trialsOf(section) {
    const trials = [{}, {}];
    const asked = [];
    const placed = new Map([['{}', 0]]);
    const place = (trial) => {
        const name = JSON.stringify(trial);
        if (!placed.has(name)) { placed.set(name, trials.length); trials.push(trial); }
        return placed.get(name);
    };
    const ask = (key, field, value, wrap, kind) => {
        const needed = {};
        Object.entries(field.depends_on || {}).forEach(([on, allowed]) => { needed[on] = allowed[0] === true ? '1' : allowed[0] === false ? '0' : allowed[0]; });
        const first = FIRST[`${section.type}.${kind ? `${kind}.` : ''}${key}`] || FIRST[section.type] || {};
        const standing = (trial) => {
            const settings = { ...first.settings, ...trial.settings };
            const cards = { ...first.cards };
            Object.entries(trial.cards || {}).forEach(([name, held]) => { cards[name] = { ...cards[name], ...held }; });
            return { ...(Object.keys(settings).length ? { settings } : {}), ...(Object.keys(cards).length ? { cards } : {}) };
        };
        asked.push({ key: kind ? `${kind}.${key}` : key, value, base: place(standing(wrap(needed))), tried: place(standing(wrap({ ...needed, [key]: value }))) });
    };
    const through = (fields, wrap, kind) => Object.entries(fields).forEach(([key, field]) => suffixes.forEach((suffix) => {
        if (!suffix && (field.group === 'motion') !== Boolean(motion)) return;
        if (suffix && !(field.responsive ? suffix !== '_dark' : field.versions && suffix !== '_tablet')) return;
        valuesOf(key, field).slice(0, suffix ? 2 : 20).forEach((value) => ask(key + suffix, field, value, wrap, kind));
    }));
    if (arranged) {
        ARRANGEMENTS.filter((name) => section.own[name]).forEach((name) => section.own[name].options.forEach((option) => {
            const ofSection = Object.fromEntries(Object.entries(section.own).filter(([key, field]) => section.offered.includes(key) && key !== name && isShownIn(field, name, option)));
            Object.entries(ofSection).forEach(([key, field]) => valuesOf(key, field).slice(0, 2).forEach((value) => {
                ask(key, field, value, (settings) => ({ settings: { ...settings, [name]: option } }), null);
                asked[asked.length - 1].key = `${key} @${name}=${option}`;
            }));
            section.cards.forEach((kind) => Object.entries(plan.cards[kind]).forEach(([key, field]) => valuesOf(key, field).slice(0, 2).forEach((value) => {
                ask(key, field, value, (settings) => ({ settings: { [name]: option }, ...(Object.keys(settings).length ? { cards: { [kind]: settings } } : {}) }), kind);
                asked[asked.length - 1].key = `${kind}.${key} @${name}=${option}`;
            })));
        }));
        return { trials, asked };
    }
    const offered = Object.fromEntries((footer ? section.inTheFooter : section.offered).map((key) => [key, section.own[key] || plan.common[key]]));
    through(offered, (settings) => (Object.keys(settings).length ? { settings } : {}));
    section.cards.forEach((kind) => through(plan.cards[kind], (settings) => (Object.keys(settings).length ? { cards: { [kind]: settings } } : {}), kind));
    return { trials, asked };
}

/* Writes down every entrance a section plays, as the browser is told to play it. */
const watchMotion = () => {
    // Everything starts below the screen, so what waits to be seen can be told from what does not.
    document.addEventListener('DOMContentLoaded', () => { document.querySelector('[data-tb-section^="-"]')?.style.setProperty('margin-top', '1600px'); });
    const played = [];
    const animate = Element.prototype.animate;
    Element.prototype.animate = function (frames, timing) {
        const move = animate.call(this, frames, timing);
        played.push({ move, item: this, scrolled: window.scrollY > 0, frames: JSON.stringify(frames), timing: JSON.stringify(timing) });
        return move;
    };
    window.__entrances = (id) => {
        const section = document.querySelector(`[data-tb-section="${id}"]`);
        if (!section) return null;
        const own = played.filter((one) => one.move.id === 'lk-enter' && section.contains(one.item));
        const items = new Set(own.map((one) => one.item)).size;
        return {
            'plays entrance': [...new Set(own.map((one) => one.frames + one.timing))].join(' '),
            // Two parts that are seen in different moments both start at once, and still are two.
            'arrives in': `${items} parts`,
            'waits for': own.length ? (own[0].scrolled ? 'being seen' : 'the page') : 'nothing',
            'repeats': items && own.length > items ? 'every time' : 'once',
            'arrives as the theme says': section.dataset.before,
        };
    };
};

/* Where everything of the page stands and what it wears, for a setting that arranges the page itself. */
const standing = () => [...document.body.querySelectorAll('*')].filter((node) => node.offsetParent).map((node) => {
    const { x, width, height } = node.getBoundingClientRect(); const worn = getComputedStyle(node);
    return [node.tagName, Math.round(x), Math.round(width), Math.round(height), worn.textAlign, worn.backgroundColor, worn.borderTopWidth, node.alt || ''].join(' ');
}).join('\n');

/* The editor shows a stand-in for a page that needs a customer or a basket first, so the draft is read on the page itself, by a customer. */
const FOR_A_CUSTOMER = { 'shop-cart': 'shop-cart', 'shop-checkout': 'checkout-details', 'shop-account': 'user-account', 'shop-wishlist': 'wishlists', 'shop-orders': 'account-oder', 'shop-wallet': 'wallet', 'shop-loyalty': 'loyalty' };
async function asACustomer(page, address) {
    for (let tries = 0; tries < 2; tries++) {
        const answer = await page.goto(`${BASE}/${address}`, { waitUntil: 'load', timeout: 60000 });
        if (answer.status() === 200 && page.url().includes(address) && await page.locator('.lk-screen[data-tb-section]').count()) return;
        await page.goto(`${BASE}/customer/auth/login`, { waitUntil: 'load' });
        if (!/login/.test(page.url())) continue;
        await page.fill('input[name=user_identity]:visible', process.env.STUDIO_CUSTOMER || 'customer@example.test');
        await page.fill('input[name=password]:visible', process.env.STUDIO_CUSTOMER_PASSWORD || '12345678');
        await page.locator('form:has(input[name=user_identity]) button[type=submit]').first().click();
        await page.waitForTimeout(5000);
    }
    throw new Error(`${address} was not reached: ${page.url()}`);
}

/* What a page is there for has no place in a list of trials: each value is chosen in the editor of each page that offers it, and the page is read beside itself without it. */
async function onEachPage(page, section) {
    const { version } = JSON.parse(execFileSync(process.env.STUDIO_PHP || 'php', ['tests/Browser/theme-builder/shop.php', 'prepare'], { encoding: 'utf8' }).trim().split('\n').pop());
    const found = [], broken = [];
    page.on('pageerror', (error) => { if (!/Transition was (skipped|aborted)/.test(error.message)) broken.push(error.message.slice(0, 120)); });
    const settled = async () => {
        await page.waitForTimeout(1100);
        await page.waitForFunction(() => { const root = document.querySelector('.tb-app'); return root.dataset.busy === '0' && !root.classList.contains('has-unsaved'); });
        await page.waitForTimeout(1200);
    };
    // Wide enough that the page has room to be wider than the theme makes it.
    await page.setViewportSize({ width: 2300, height: 1000 });
    // A session of its own: signing in as a customer renews the one it happens in, and the editor could no longer save.
    const { page: customer, browser: another } = await signIn({ session: 'session-customer', viewport: { width: 1920, height: 1000 }, reducedMotion: 'reduce' });
    await customer.goto(`${BASE}/admin/theme/builder?version=${version}`, { waitUntil: 'load', timeout: 90000 }); // A draft is seen by whoever has its editor open.
    let zone;
    const drawn = async () => {
        if (FOR_A_CUSTOMER[zone]) {
            await asACustomer(customer, `${FOR_A_CUSTOMER[zone]}?studio_version=${version}`);
            await customer.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
            return customer.evaluate(standing);
        }
        const frame = page.frames().find((one) => one.parentFrame() === page.mainFrame());
        await frame.waitForLoadState('load', { timeout: 30000 }).catch(() => {});
        return frame.evaluate(standing);
    };
    for (zone of plan.screens) {
        if (process.env.STUDIO_PAGES && !process.env.STUDIO_PAGES.split(',').includes(zone)) continue;
        await page.goto(`${BASE}/admin/theme/builder?version=${version}&page=${zone}`, { waitUntil: 'load', timeout: 90000 });
        await page.waitForFunction(() => window.themeBuilder && document.querySelector('.tb-app').dataset.busy === '0');
        // The page itself takes its place in the list with the first section that is put beside it.
        await page.click('#tb-open-picker'); await page.click('.tb-card[data-type="divider"]'); await settled();
        await page.locator(`#tb-structure .tb-item[data-type="${section.type}"] .tb-item__label`).click();
        await page.locator('#tb-inspector [data-key]').first().waitFor(); await settled();
        const offered = [];
        for (const tab of await page.$$eval('#tb-tabs [data-tab]', (list) => list.filter((one) => !one.hidden).map((one) => one.dataset.tab))) {
            await page.click(`#tb-tabs [data-tab="${tab}"]`);
            const keys = await page.$$eval('#tb-inspector [data-key]', (list) => [...new Set(list.filter((one) => one.offsetParent).map((one) => one.dataset.key))]);
            const asked = process.env.STUDIO_KEYS?.split(',');
            for (const key of keys.filter((one) => section.own[one] && (!asked || asked.includes(one)))) {
                const before = Object.entries(FIRST[`${section.type}.${key}`]?.settings || {});
                for (const [name, value] of before) { await page.locator(`#tb-inspector [data-key="${name}"]`).first().fill(value); await settled(); }
                const field = section.own[key];
                const control = page.locator(`#tb-inspector [data-key="${key}"]`).first();
                const choose = async (value) => { if (field.type === 'select') await control.selectOption(String(value)); else if (field.type === 'boolean') await control.setChecked(value === '1' || value === true, { force: true }); else if (field.type === 'color' && value === '') {
                    // A colour is given back with the button beside it, which stands there when the form is drawn with one.
                    for (const type of ['divider', section.type]) { await page.locator(`#tb-structure .tb-item[data-type="${type}"] .tb-item__label`).first().click(); await settled(); }
                    await page.click(`#tb-tabs [data-tab="${tab}"]`);
                    await page.click(`#tb-inspector [data-field="${key}"] .ts-back`);
                } else await control.fill(String(value)); await settled(); return drawn(); };
                const without = await drawn();
                // A page offers only the choices it has something for.
                const there = field.type === 'select' ? await control.locator('option').evaluateAll((list) => list.map((one) => one.value)) : null;
                for (const value of valuesOf(key, field).filter((one) => !there || there.includes(String(one)))) found.push({ key: `${key} @page=${zone}`, value, changes: await choose(value) === without ? [] : ['look'] });
                if (await choose(field.default ?? '') !== without) broken.push(`${key} on ${zone} does not go back`);
                for (const [name] of before) { await page.locator(`#tb-inspector [data-key="${name}"]`).first().fill(''); await settled(); }
                offered.push(key);
            }
        }
        console.log(zone, offered.join(' '));
    }
    await another.close();
    return { settings: found, broken: [...new Set(broken)], ranForeignScript: false };
}

(async () => {
    const { browser, context, page } = await signIn({ viewport: { width, height: 900 }, reducedMotion: motion ? 'no-preference' : 'reduce' });
    await page.goto(`${BASE}/admin/theme/builder/components?version=${plan.version}`, { waitUntil: 'domcontentloaded' });
    const results = read(`effects-${pass}.json`, {});
    const address = (type, trials) => {
        const url = new URL(BASE);
        url.searchParams.set('studio_version', plan.version);
        url.searchParams.set('component', type);
        url.searchParams.set('trials', JSON.stringify(trials));
        if (app) url.searchParams.set('studio_surface', 'customer_app');
        if (footer) url.searchParams.set('component_place', 'footer');
        return url.toString();
    };
    for (const section of plan.sections) {
        // They are drawn on the cards of products and in the menu, and the tests of those say what each setting does.
        if (['product_signs', 'main_menu'].includes(section.type)) continue;
        if (only.length ? !only.includes(section.type) : results[section.type]) continue;
        if (app && !section.app?.engine) continue;
        if (footer && !section.inTheFooter.length) continue;
        if (section.pages.includes('screen')) {
            if (pass === 'desktop') results[section.type] = await onEachPage(await context.newPage(), section); else delete results[section.type];
            write(`effects-${pass}.json`, results);
            console.log(section.type, 'none:', (results[section.type]?.settings || []).filter((one) => !one.changes.length).map((one) => `${one.key}=${one.value}`).join(', ') || '-', results[section.type]?.broken || '');
            continue;
        }
        const { trials, asked } = trialsOf(section);
        const found = [];
        const shop = await context.newPage();
        if (section.type === 'recently_viewed') await haveLookedAt(context);
        // What moves by a clock would look like a change that a setting made.
        await shop.addInitScript(motion ? watchMotion : () => { window.setInterval = () => 0; });
        const broken = [];
        shop.on('pageerror', (error) => broken.push(error.message.slice(0, 120)));
        for (let from = 0; asked.length && from < trials.length; from += STRETCH) {
            // Each page holds whole pairs: the two controls and the trials of this stretch with the ones they are compared to.
            const inThis = asked.filter((one) => one.tried >= from && one.tried < from + STRETCH);
            const needed = [0, 1, ...new Set(inThis.flatMap((one) => [one.base, one.tried]))].filter((value, place, all) => all.indexOf(value) === place);
            if (!inThis.length) continue;
            // What a trial is laid beside is drawn twice: whatever differs between those two is noise.
            const bases = [...new Set(inThis.map((one) => one.base))];
            // The section a page opens with may be drawn otherwise than the ones under it: an untouched one takes that place and is not looked at.
            const placed = [0, ...needed, ...bases];
            const open = () => shop.goto(address(section.type, placed.map((place) => trials[place])), { waitUntil: 'domcontentloaded', timeout: 90000 });
            const answer = await open().catch(open);
            await shop.waitForLoadState('load', { timeout: 20000 }).catch(() => {});
            if (dark) await shop.evaluate(() => { document.documentElement.dataset.lkMode = document.documentElement.dataset.kTheme = 'dark'; });
            if (motion) {
                await shop.evaluate(async () => {
                    const sections = [...document.querySelectorAll('[data-tb-section^="-"]')];
                    sections.forEach((section) => { section.dataset.before = [...section.querySelectorAll('.ml-reveal')].some((item) => getComputedStyle(item).transitionDuration !== '0s'); });
                    const pause = (time) => new Promise((done) => setTimeout(done, time));
                    for (const list of [sections, [...sections].reverse(), sections]) {
                        for (const section of list) { section.scrollIntoView({ block: 'center', behavior: 'instant' }); await pause(45); }
                        // Back to where none of them is on the screen, however low they are.
                        window.scrollTo({ top: 0, behavior: 'instant' }); await pause(60);
                    }
                });
            } else { await picturesAreIn(shop); await shop.addStyleTag({ content: '*,*::before,*::after{transition:none!important}img{content-visibility:visible}' }); }
            await shop.waitForTimeout(250);
            const seen = [];
            for (let place = 1; place < placed.length; place++) seen.push(await shop.evaluate(motion ? (id) => window.__entrances(id) : facts, -1 - place));
            const at = (trial) => seen[needed.indexOf(trial)];
            const apart = (one, other) => [...new Set([...Object.keys(one || {}), ...Object.keys(other || {})])].filter((name) => (one || {})[name] !== (other || {})[name]);
            const noiseOf = new Map(bases.map((base, place) => [base, new Set([...apart(at(0), at(1)), ...apart(at(base), seen[needed.length + place])])]));
            inThis.forEach((one) => {
                const [before, after] = [at(one.base), at(one.tried)];
                const noise = noiseOf.get(one.base);
                const kinds = !before || !after ? (before === after ? [] : [after ? 'appears' : 'gone'])
                    : [...new Set([...new Set([...Object.keys(before), ...Object.keys(after)])].filter((name) => before[name] !== after[name] && !noise.has(name)).map((name) => (motion ? name : name.split(' ')[0])))];
                found.push({ key: one.key, value: one.value, changes: kinds.sort() });
            });
            const drawn = seen.some(Boolean);
            if (answer.status() !== 200 || !drawn) broken.push(`status ${answer.status()}${drawn ? '' : ', nothing drawn'}`);
        }
        const probed = await shop.evaluate(() => window.__probe === 1).catch(() => false);
        await shop.close();
        results[section.type] = { settings: found, broken: [...new Set(broken)], ranForeignScript: probed };
        write(`effects-${pass}.json`, results);
        const still = found.filter((one) => !one.changes.length).map((one) => `${one.key}=${String(one.value).slice(0, 14)}`);
        const written = [...new Set(found.map(({ key }) => key))].filter((key) => { const all = found.filter((one) => one.key === key); return all.some(({ changes }) => changes.length) && !all.some(({ changes }) => isSeen(changes)); });
        console.log(section.type, found.length, 'none:', still.join(' ') || '-', motion || !written.length ? '' : `| written and not seen: ${written.join(' ')}`, broken.length ? `BROKEN ${broken[0]}` : '');
    }
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
