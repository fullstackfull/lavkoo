/*
 * The look: every value a theme gives all of its pages, chosen by hand in the studio and looked for on the pages.
 *
 *   node tests/Browser/theme-builder/look.js controls                 each control of the panel is used, saved, and still says the same after reopening
 *   node tests/Browser/theme-builder/look.js effects [group.key,...]  each value beside the same pages without it: does a shopper see a difference?
 */
const { execFileSync } = require('child_process');
const { BASE, read, signIn, write } = require('./lib');

const shop = (...of) => JSON.parse(execFileSync(process.env.STUDIO_PHP || 'php', ['tests/Browser/theme-builder/shop.php', ...of.map(String)], { encoding: 'utf8' }).trim().split('\n').pop());
const world = read('look-world.json', null) || (() => { const made = shop('complete'); write('look-world.json', made); return made; })();
const [task = 'controls', only = ''] = process.argv.slice(2);
const EDITOR = `${BASE}/admin/theme/builder?version=${world.version}&page=home`;

/* What has to be chosen first for a value to have anything to act on. */
const FIRST = {
    'shape.gradient': { components: { button: 'gradient' } },
};
/* A page as a whole: what is drawn, by name, so that two drawings of it can be compared. */
const drawn = () => {
    const LOOK = ['color', 'backgroundColor', 'backgroundImage', 'borderRadius', 'borderTopWidth', 'borderTopColor', 'boxShadow', 'opacity', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'maxWidth', 'backdropFilter', 'columnGap', 'aspectRatio', 'transform', 'transitionDuration', 'transitionDelay', 'transitionTimingFunction', 'transitionProperty', 'animationName', 'animationDuration', 'viewTransitionName'];
    const facts = {};
    [...document.body.querySelectorAll('*')].forEach((node, place) => {
        if (['SCRIPT', 'STYLE', 'TEMPLATE', 'OPTION'].includes(node.tagName) || node.closest('svg') !== null && node.tagName !== 'svg') return;
        const style = getComputedStyle(node); const box = node.getBoundingClientRect();
        const parts = ['::before', '::after'].map((part) => { const own = getComputedStyle(node, part); return own.content === 'none' ? '' : own.backgroundColor + own.backgroundImage + own.opacity + own.width; });
        facts[place] = `${node.tagName}.${String(node.className.baseVal ?? node.className).slice(0, 60)}|${LOOK.map((key) => style[key]).join('|')}|${parts}|${[box.width, box.height].map(Math.round)}`;
    });
    const marked = getComputedStyle(document.querySelector('p, h2, h3, a'), '::selection');
    facts.marked = marked.color + marked.backgroundColor;
    return facts;
};
const apart = (one, other) => [...new Set([...Object.keys(one), ...Object.keys(other)])].filter((key) => one[key] !== other[key]);

function valuesOf(field) {
    if (field.type === 'number') return [field.min, field.max].filter((value) => value !== field.default);
    if (field.type === 'boolean') return [!field.default];
    if (field.type === 'color') return ['#A32638'];
    if (field.type === 'lines') return ['Probe words 7'];
    return field.options.filter((option) => option !== field.default);
}

const open = async (page) => {
    await page.goto(EDITOR, { waitUntil: 'load', timeout: 90000 });
    await page.waitForFunction(() => window.themeBuilder && document.querySelector('.tb-app').dataset.busy === '0');
    if (!(await page.evaluate(() => document.body.classList.contains('ts-looking')))) await page.click('#ts-tab-look');
};
const sent = (page) => page.waitForResponse((answer) => answer.url().includes('/studio/look') && answer.request().method() === 'POST', { timeout: 30000 });

async function controls(page) {
    await open(page);
    const { groups, web_only: webOnly } = await page.evaluate(() => JSON.parse(document.getElementById('ts-data').textContent).schema);
    await page.click('#ts-groups [data-group="preset"]');
    const found = { presets: {}, web: {}, app: {} };
    const presets = await page.$$eval('.ts-preset', (list) => list.map((one) => one.dataset.preset));
    for (const name of [...presets.slice(1), presets[0]]) {
        const [answer] = await Promise.all([sent(page), page.click(`.ts-preset[data-preset="${name}"]`)]);
        const { look } = await answer.json();
        // A look with another answer to movement is drawn by loading the page again.
        const body = page.frameLocator('#tb-frame').locator(`body[data-lk-hero="${look.web.components.hero}"][data-lk-product-card="${look.web.components.product_card}"]`);
        const worn = await body.waitFor({ state: 'attached', timeout: 30000 }).then(() => look.web.components.hero, () => 'another one');
        found.presets[name] = look.web.preset === name && worn === look.web.components.hero ? 'yes' : `no: ${look.web.preset}, the preview wears ${worn}`;
    }
    let above = 0;
    const goTo = async (part, surface) => {
        const group = ['light', 'dark'].includes(part) ? 'colors' : part === 'search' ? 'components' : part;
        // The examples of the search stand under the components.
        above = part === 'search' ? Object.keys(groups.components).filter((key) => surface === 'web' || !(webOnly.components || []).includes(key)).length : 0;
        await page.click(`#ts-groups [data-group="${group}"]`);
        await page.locator('#ts-inspector .ts-box .ts-seg button').nth(surface === 'app' ? 1 : 0).click();
        if (group === 'colors') await page.locator('#ts-inspector > .ts-seg button').nth(part === 'dark' ? 1 : 0).click();
    };
    const lineOf = (order) => page.locator('#ts-inspector .ts-row').nth(above + order);
    const holds = (order, field) => lineOf(order).evaluate((line, kind) => {
        if (kind === 'boolean') return line.querySelector('input[type=checkbox]').checked;
        if (kind === 'color') return line.querySelector('input[type=text]').value.toUpperCase();
        if (kind === 'number') return Number(line.querySelector('input[type=range]').value);
        if (kind === 'lines') return line.querySelector('textarea').value;
        const select = line.querySelector('select');
        return select ? select.value : [...line.querySelectorAll('.ts-seg button')].findIndex((button) => button.getAttribute('aria-pressed') === 'true');
    }, field.type);
    const chosen = {};
    for (const surface of ['web', 'app']) for (const [part, fields] of Object.entries(groups)) {
        const shown = Object.entries(fields).filter(([key]) => surface === 'web' || !(webOnly[part] || []).includes(key));
        await goTo(part, surface);
        for (const [order, [key, field]] of shown.entries()) {
            const now = await holds(order, field);
            const name = `${part}.${key}`;
            try {
                const line = lineOf(order);
                const wait = sent(page);
                if (field.type === 'number') await line.locator('input[type=range]').evaluate((node, value) => { node.value = value; node.dispatchEvent(new Event('input', { bubbles: true })); }, now === field.max ? field.min : field.max);
                else if (field.type === 'boolean') await line.locator('input[type=checkbox]').click({ force: true });
                else if (field.type === 'color') { await line.locator('input[type=text]').fill(surface === 'app' ? '#1D4A6B' : '#A32638'); await line.locator('input[type=text]').press('Tab'); }
                else if (field.type === 'lines') { await line.locator('textarea').fill(`Tried ${surface} ${key}`); await line.locator('textarea').press('Tab'); }
                else if (await line.locator('select').count()) await line.locator('select').selectOption(field.options.find((option) => option !== now));
                else await line.locator('.ts-seg button').nth(now === 0 ? 1 : 0).click();
                const { look } = await (await wait).json();
                await page.waitForTimeout(field.type === 'number' ? 250 : 120);
                const said = (surface === 'app' ? look.own.app : look.own)?.[part]?.[key];
                chosen[`${surface} ${name}`] = await holds(order, field);
                found[surface][name] = said === undefined ? 'no: the server did not keep it' : 'yes';
            } catch (error) { found[surface][name] = `no: ${error.message.split('\n')[0].slice(0, 160)}`; await goTo(part, surface).catch(() => {}); }
        }
    }
    await page.waitForTimeout(1200);
    await open(page);
    for (const surface of ['web', 'app']) for (const [part, fields] of Object.entries(groups)) {
        await goTo(part, surface);
        for (const [order, [key, field]] of Object.entries(fields).filter(([name]) => surface === 'web' || !(webOnly[part] || []).includes(name)).entries()) {
            const now = await holds(order, field); const name = `${part}.${key}`;
            if (found[surface][name] === 'yes' && String(now) !== String(chosen[`${surface} ${name}`])) found[surface][name] = `no: after reopening it says ${now} for ${chosen[`${surface} ${name}`]}`;
        }
    }
    write('look-controls.json', found);
    await Promise.all([sent(page), page.locator('#ts-inspector > .ts-wide').last().click()]);
    await page.waitForFunction(() => !document.querySelector('#ts-inspector .ts-row.is-own'), null, { timeout: 8000 }).catch(() => {});
    const left = await page.evaluate(() => document.querySelectorAll('#ts-inspector .ts-row.is-own').length);
    found.reset = left ? `no: ${left} are still changed` : 'yes';
    write('look-controls.json', found);
    for (const kind of ['presets', 'web', 'app']) console.log(kind, Object.keys(found[kind]).length, Object.entries(found[kind]).filter(([, answer]) => answer !== 'yes').map(([name, answer]) => `${name} ${answer}`).join(' | ') || 'all yes');
}

/* Movements that wait for something to happen: it is made to happen, and what the page then does is written down. */
const inTheField = (page) => page.evaluate(() => document.querySelector('[name="name"].search-bar-input').placeholder);
const PROBES = {
    examples: inTheField,
    examples_en: async (page) => {
        const address = new URL(page.url()); address.searchParams.set('studio_language', 'en');
        await page.goto(address.href, { waitUntil: 'load' }); return inTheField(page);
    },
    header: async (page) => { await page.evaluate(() => scrollTo({ top: 700, behavior: 'instant' })); await page.waitForTimeout(400); return page.evaluate(() => document.documentElement.classList.contains('lk-gathered')); },
    mobile_nav: async (page) => { await page.setViewportSize({ width: 390, height: 844 }); for (const top of [300, 600, 900]) { await page.evaluate((top) => scrollTo({ top, behavior: 'instant' }), top); await page.waitForTimeout(600); } await page.waitForTimeout(900); return page.evaluate(() => getComputedStyle(document.querySelector('.lk-dock')).opacity); },
    reveal: async (page) => page.evaluate(() => [...document.querySelectorAll('.ml-reveal')].filter((one) => !one.classList.contains('is-in')).map((one) => getComputedStyle(one).opacity).join()),
    theme_reveal: async (page) => page.evaluate(async () => {
        let turned = 0; const begin = document.startViewTransition; if (begin) document.startViewTransition = function (work) { turned++; return begin.call(document, work); };
        document.querySelector('[data-lk-toggle="mode"]').click(); await new Promise((done) => setTimeout(done, 300)); return turned;
    }),
    add_to_cart: async (page) => page.evaluate(async () => {
        let flown = 0; const animate = Element.prototype.animate; Element.prototype.animate = function (...of) { if (this.className === 'is-flying') flown++; return animate.apply(this, of); };
        const button = document.querySelector('.ml-card .product-add-to-cart-button') || document.querySelector('.product-add-to-cart-button');
        button.closest('.ml-card')?.scrollIntoView({ block: 'center', behavior: 'instant' }); button.dispatchEvent(new CustomEvent('click', { bubbles: true }));
        jQuery(document).trigger('ajaxSuccess', [{ responseJSON: { status: 1 } }, { url: document.getElementById('route-cart-add').dataset.url }]);
        await new Promise((done) => setTimeout(done, 120)); return [flown, document.querySelectorAll('.lk-done').length].join();
    }),
    wishlist: async (page) => page.evaluate(() => {
        const heart = document.querySelector('[class*="wishlist_icon_"]'); const id = /wishlist_icon_(\d+)/.exec(heart.className.baseVal ?? heart.className)[1];
        jQuery(document).trigger('ajaxSuccess', [{ responseJSON: { value: 1 } }, { url: document.getElementById('route-store-wishlist').dataset.url, data: `product_id=${id}` }]);
        return document.querySelectorAll('.lk-heart').length;
    }),
    page: async (page) => {
        // The browser gives up a movement between two pages when the second one takes more than four seconds to come, so that page is fetched first and then given at once.
        const next = await page.evaluate(() => { scrollTo(0, 0); return document.querySelector('.lk-top__logo').href; });
        const answer = await page.context().request.get(next, { timeout: 90000 }); const body = await answer.text();
        await page.route(next, (route) => (route.request().resourceType() === 'document' ? route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body }) : route.fallback()));
        await page.evaluate((to) => { location.href = to; }, next).catch(() => {}); await page.waitForTimeout(2500); return page.evaluate(() => window.__arrived);
    },
    gallery: async (page) => page.evaluate(async () => {
        const { swiper } = document.querySelector('.quickviewSlider2'); const pause = () => new Promise((done) => setTimeout(done, 500));
        swiper.slideTo(1); const time = getComputedStyle(swiper.wrapperEl).transitionDuration; await pause(); swiper.slideTo(0); await pause();
        return [time, swiper.activeIndex === 0 ? 'and back' : 'and stays'].join();
    }),
    // The notice of an address that is not complete and the state of a waiting ticket: both are behind a customer's sign-in, so their markup stands here.
    warning: async (page) => page.evaluate(() => {
        const notice = document.querySelector('.tb-section, main, body').appendChild(Object.assign(document.createElement('div'), { innerHTML: '<div class="alert alert-warning ua-notice">x</div><span class="py-2 badge badge-warning rounded">x</span>' }));
        const worn = ['light', 'dark'].flatMap((mode) => { document.documentElement.dataset.lkMode = mode; return [...notice.children].map((one) => getComputedStyle(one).color); }).join();
        notice.remove(); return worn;
    }),
    // A picture that does not come: what stands in its place?
    loading: async (page) => {
        await page.route((url) => /\.(webp|png|jpe?g)($|\?)/.test(url.href), () => {});
        await page.goto(page.url(), { waitUntil: 'domcontentloaded' }); await page.locator('.lk-waiting').first().waitFor({ state: 'attached' });
        return page.evaluate(() => { const own = getComputedStyle(document.querySelector('.lk-waiting')); return own.animationName + own.backgroundImage.slice(0, 15); });
    },
    celebration: async (page) => { await page.route('**/*', async (route) => { if (route.request().resourceType() !== 'document') return route.fallback(); const answer = await route.fetch(); return route.fulfill({ response: answer, body: (await answer.text()).replace('</main>', '</main><i data-lk-celebrate></i>').replace('</footer>', '</footer><i data-lk-celebrate></i>') }); }); await page.reload({ waitUntil: 'load' }); return page.evaluate(() => document.querySelectorAll('.lk-spark').length > 0); },
};

/* A name of the list below that is a movement, or the one part of the pages that is only seen while something is on its way. */
const isTried = (part, key) => PROBES[key] && (part === 'motion' || ['loading', 'warning', 'examples', 'examples_en'].includes(key));

async function effects({ browser, context, page }) {
    await open(page);
    const { groups } = await page.evaluate(() => JSON.parse(document.getElementById('ts-data').textContent).schema);
    const save = (look) => page.evaluate(async ([address, version, values]) => {
        const { ok, body } = await window.themeBuilder.post(address, { version_id: version, look: values });
        if (!ok || !body.look) throw new Error(`the look was not saved: ${JSON.stringify(body).slice(0, 200)}`);
        return { css: body.look.css, attributes: body.look.attributes, level: body.look.web.motion.level };
    }, [`${BASE}/admin/theme/studio/look`, world.version, look]);
    await save({});
    const product = shop('product').slug;
    const at = (path) => { const url = new URL(path, BASE); url.searchParams.set('studio_version', world.version); return url.toString(); };
    const PLACES = [['home', '/', 1280], ['a product', `/product/${product}`, 1280], ['the list of products', '/products?data_from=latest', 1280], ['home on a tablet', '/', 820], ['home on a phone', '/', 390], ['the list on a phone', '/products?data_from=latest', 390], ['the list on a tablet', '/products?data_from=latest', 820], ['a product on a phone', `/product/${product}`, 390], ['signing in', '/customer/auth/login', 1280]];
    const pages = [];
    const visit = async (one, path) => { await one.goto(at(path), { waitUntil: 'load', timeout: 90000 }); await one.waitForTimeout(700); };
    for (const [name, path, width] of PLACES) {
        const one = await context.newPage();
        await one.setViewportSize({ width, height: 900 });
        await one.addInitScript(() => { window.setInterval = () => 0; addEventListener('pagereveal', (event) => { window.__arrived = !!event.viewTransition; }); });
        await visit(one, path);
        // The drawer and the chips are looked at as if they were open.
        await one.evaluate(() => { document.querySelectorAll('img').forEach((picture) => { picture.loading = 'eager'; }); document.querySelectorAll('.ml-reveal, .lk-rise').forEach((item, order) => { item.classList.add('lk-rise', 'is-in'); item.style.setProperty('--lk-order', String(order % 7)); }); document.querySelector('.k-cart-drawer')?.classList.add('show'); });
        // A colour on its way to another one is no answer; the lengths of the movements are only looked at for the settings of movement.
        await one.addStyleTag({ content: '*,*::before,*::after{transition:none!important}' }).then((sheet) => sheet.evaluate((node) => { node.id = 'at-once'; }));
        await one.waitForTimeout(500);
        pages.push({ name, path, one });
    }
    const dress = (one, look, dark) => one.evaluate(([css, attributes, isDark, level]) => {
        document.getElementById('lk-experience').textContent = css;
        Object.entries(attributes).forEach(([name, value]) => document.body.setAttribute(name, value));
        document.documentElement.dataset.lkMode = document.documentElement.dataset.kTheme = isDark ? 'dark' : 'light';
        document.documentElement.dataset.lkMotion = level;
    }, [look.css, look.attributes, dark, look.level]);
    const found = only ? read('look-effects.json', {}) : {};
    const plain = await save({});
    const calm = await browser.newContext({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce', storageState: await context.storageState() });
    const probe = async (feature) => {
        const path = feature === 'gallery' ? `/product/${product}` : '/';
        const own = await browser.newContext({ viewport: { width: 1280, height: 900 }, storageState: await context.storageState() });
        await own.route((url) => !url.href.startsWith(BASE), (route) => route.abort());
        const one = await own.newPage(); await one.addInitScript(() => { addEventListener('pagereveal', (event) => { window.__arrived = !!event.viewTransition; }); });
        await visit(one, path); const answer = await PROBES[feature](one).catch((error) => `could not be tried: ${error.message.split('\n')[0].slice(0, 90)}`); await own.close(); return String(answer);
    };
    for (const [part, fields] of Object.entries(groups)) for (const [key, field] of Object.entries(fields)) {
        const name = `${part}.${key}`;
        if (only && !only.split(',').includes(name)) continue;
        const first = FIRST[name] || {};
        const dark = part === 'dark';
        found[name] = [];
        for (const value of valuesOf(field)) {
            const before = Object.keys(first).length ? await save(first) : plain;
            const after = await save({ ...first, [part]: { ...first[part], [key]: value } });
            let where = null; let parts = 0;
            if (isTried(part, key)) {
                const now = await probe(key); await save(first); const was = await probe(key);
                if (now !== was && !/could not/.test(now + was)) { where = 'when it happens'; parts = `${was} became ${now}`; } else if (/could not/.test(now + was)) parts = now;
            } else if (name === 'motion.reduced_motion') {
                const one = await calm.newPage(); await visit(one, '/'); await dress(one, before, false); const was = await one.evaluate(drawn); await dress(one, after, false); const differs = apart(was, await one.evaluate(drawn)); await one.close();
                if (differs.length) { where = 'for who asked for less movement'; parts = differs.length; }
            } else for (const { name: place, one } of pages) {
                await one.evaluate((moves) => { document.getElementById('at-once').sheet.disabled = moves; }, part === 'motion');
                if (name === 'glass.fallback') await one.evaluate(() => document.documentElement.classList.add('lk-lite'));
                await dress(one, before, dark); await one.waitForTimeout(30);
                const was = await one.evaluate(drawn); await one.waitForTimeout(30); const noise = new Set(apart(was, await one.evaluate(drawn)));
                await dress(one, after, dark); await one.waitForTimeout(60);
                let differs = apart(was, await one.evaluate(drawn)).filter((node) => !noise.has(node));
                if (differs.length) { await one.waitForTimeout(700); differs = apart(was, await one.evaluate(drawn)).filter((node) => !noise.has(node)); }
                await dress(one, plain, false);
                if (name === 'glass.fallback') await one.evaluate(() => document.documentElement.classList.remove('lk-lite'));
                if (differs.length) { where = place; parts = differs.length; break; }
            }
            // What the page's own script reads once is only seen by a page that is opened with it.
            // It is opened twice before and twice with the value, since no two visits are quite the same; what then differs has to differ a second time.
            if (!where && !(isTried(part, key))) for (const [place, path, width] of PLACES.slice(0, 5)) {
                const one = await context.newPage(); await one.setViewportSize({ width, height: 900 });
                await one.emulateMedia({ colorScheme: value === 'system' ? 'dark' : 'light' });
                await one.addInitScript(() => { window.setInterval = () => 0; });
                const twice = async (look) => { await save(look); const seen = []; for (let time = 0; time < 2; time++) { await visit(one, path); seen.push(await one.evaluate(drawn)); } return seen; };
                const once = async () => { const was = await twice(first); const now = await twice({ ...first, [part]: { ...first[part], [key]: value } }); const noise = new Set([...apart(...was), ...apart(...now)]); return apart(was[0], now[0]).filter((node) => !noise.has(node)); };
                let differs = await once();
                if (differs.length) { const again = await once(); differs = differs.filter((node) => again.includes(node)); }
                await one.close();
                if (differs.length) { where = `${place}, opened anew`; parts = differs.length; break; }
            }
            found[name].push({ value, where, parts });
        }
        write('look-effects.json', found);
        console.log(name, found[name].map(({ value, where, parts }) => `${value}: ${where ? `${where} (${parts})` : `NOTHING ${parts || ''}`}`).join(' ; '));
    }
    await save({});
}

(async () => {
    const session = await signIn({ session: 'session-look', viewport: { width: 1600, height: 950 } });
    session.page.on('dialog', (dialog) => dialog.accept().catch(() => {}));
    if (task === 'controls') await controls(session.page); else await effects(session);
    await session.browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
