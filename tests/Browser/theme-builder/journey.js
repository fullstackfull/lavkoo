/*
 * The life of every component in the real editor, by hand as a merchant does it, in a theme of its own on a test shop.
 *
 *   node tests/Browser/theme-builder/journey.js [component,component]
 *   node tests/Browser/theme-builder/journey.js publish          after the components: publish, compare with the preview, restore, look at the other themes
 *
 * STUDIO_MARKET names another market than SA whose shop shows the published theme for a while, with a STUDIO_OUT of its own.
 */
const { execFileSync } = require('child_process');
const { BASE, OUT, facts, haveLookedAt, picturesAreIn, read, schema, signIn, write } = require('./lib');

const plan = schema();
const PHP = process.env.STUDIO_PHP || 'php';
const shop = (...of) => JSON.parse(execFileSync(PHP, ['tests/Browser/theme-builder/shop.php', ...of.map(String)], { encoding: 'utf8' }).trim().split('\n').pop());
const world = read('world.json', null) || (() => { const made = shop('prepare'); made.others = shop('others', made.theme); write('world.json', made); return made; })();
const PICTURE = '/public/assets/lavkoo/placeholders/tall-forest.webp';
const ENGLISH = 'In English';

let page;
const errors = [];
const app = () => page.locator('.tb-app');
const rows = () => page.$$eval('#tb-structure .tb-item', (list) => list.map((row) => row.dataset.id));
const settled = async () => {
    await page.waitForTimeout(250);
    await page.waitForFunction(() => { const root = document.querySelector('.tb-app'); return root.dataset.busy === '0' && !root.classList.contains('has-unsaved'); }, null, { timeout: 30000 });
};
/* A change waits a moment before it is sent. */
const saved = async () => { await page.waitForTimeout(1100); await settled(); };
const preview = () => page.frameLocator('#tb-frame');
/* What these set is drawn on the cards of products and in the menu, and not in a place of its own: it is counted on the list of products of the same draft. */
const DRAWN_ELSEWHERE = { product_signs: '.lk-signs', main_menu: '.lk-menu-links .lk-menu-link' };
let elsewhere = null;
const onTheList = async (look) => {
    const address = new URL(frame().url());
    address.pathname = `${new URL(BASE).pathname.replace(/\/$/, '')}/products`;
    const list = await page.context().newPage();
    try { await list.goto(address.toString(), { waitUntil: 'load', timeout: 60000 }); return await look(list); } finally { await list.close(); }
};
/* Of two menus the first that is shown counts, so a copy adds nothing. */
const WITH_A_COPY = { product_signs: 2, main_menu: 1 };
const countThere = () => onTheList((list) => list.evaluate((at) => {
    const found = [...document.querySelectorAll(at)];
    // A product wears a sign on each of its cards, and the menu is there for a desk and for a phone.
    return at === '.lk-signs' ? new Set(found.flatMap((one) => one.dataset.lkSigns.split(' '))).size : found.filter((one) => one.closest('.lk-menu-links') === found[0].closest('.lk-menu-links')).length;
}, elsewhere));
const inPreview = async (id, there = true) => {
    if (elsewhere) return true;
    await preview().locator(`[data-tb-section="${id}"]`).first().waitFor({ state: there ? 'attached' : 'detached', timeout: 30000 });
    return true;
};
const frame = () => page.frames().find((one) => one.parentFrame() === page.mainFrame());
const seen = (id) => frame().evaluate(facts, id);
const openEditor = async (zone) => {
    await page.goto(`${BASE}/admin/theme/builder?version=${world.version}&page=${zone}`, { waitUntil: 'load', timeout: 90000 });
    await page.waitForFunction(() => window.themeBuilder && document.querySelector('.tb-app').dataset.busy === '0');
};
const tabs = () => page.$$eval('#tb-tabs [data-tab]', (list) => list.filter((tab) => !tab.hidden).map((tab) => tab.dataset.tab));
const openTab = async (tab) => { await page.click(`#tb-tabs [data-tab="${tab}"]`); await page.waitForTimeout(60); };

/* Another value than the one that is there, inside the field's rules. */
function another(key, field, now) {
    switch (field.type) {
        case 'select': case 'source': { if (key === 'section_motion') return now === 'rise' ? 'wipe' : 'rise'; const rest = field.options.filter((option) => option !== now && !(['section_motion', 'frame'].includes(key) && ['theme', 'none'].includes(option))); return key === 'when_over' && rest.includes('message') ? 'message' : rest.includes('best_selling') ? 'best_selling' : rest[0]; }
        case 'number': {
            if (key === 'min') return 0;
            if (key === 'max') return 900;
            const [low, high] = [field.min ?? 0, field.max ?? 100];
            const step = field.step || 1;
            const middle = low + Math.round((high - low) / 3 / step) * step;
            return middle === Number(now) ? Math.min(high, middle + step) : middle;
        }
        case 'boolean': return !now;
        case 'color': return '#a32638';
        case 'text': case 'textarea': return key === 'cutoff' ? '23:59' : key === 'links' ? 'Offers|/offers' : `Tried ${key.replace(/_/g, ' ')}`;
        case 'image': return PICTURE;
        case 'video': return '/public/assets/lavkoo/placeholders/film.mp4';
        case 'datetime': return new Date(Date.now() + (key === 'starts_on' ? -9 : 9) * 864e5).toISOString().slice(0, 16);
        default: return null;
    }
}

/* Uses the control the merchant sees. Answers what the control then holds. */
async function set(key, field) {
    const box = page.locator(`#tb-inspector [data-field="${key}"]`);
    const input = page.locator(`#tb-inspector [data-key="${key}"]`);
    const now = await input.evaluate((node) => (node.type === 'checkbox' ? node.checked : node.value));
    const value = another(key, field, now);
    if (field.type === 'boolean') await input.click({ force: true });
    else if (field.type === 'select' || field.type === 'source') await input.selectOption(value);
    else if (field.type === 'color') await input.evaluate((node, colour) => { node.value = colour; node.dispatchEvent(new Event('input', { bubbles: true })); node.dispatchEvent(new Event('change', { bubbles: true })); }, value);
    else if (field.type === 'markets') await box.locator('.tb-markets input[value="SA"]').check({ force: true });
    else if (field.type === 'richtext') { await box.locator('.tb-rich__paper').first().click(); await page.keyboard.type('Tried words'); }
    else if (field.type === 'focal') { await box.locator('.tb-focal__dot').focus(); for (let times = 0; times < 6; times++) await page.keyboard.press('ArrowDown'); }
    else if (field.type === 'banner') { const own = await input.locator('option').nth(1).getAttribute('value').catch(() => null); if (own === null) return undefined; await input.selectOption(own); }
    else if (field.type === 'link') {
        await box.locator('.tb-link > select').first().selectOption('url');
        await box.locator('.tb-link > input[type="text"]').first().fill('/brands');
        await page.waitForFunction((name) => document.querySelector(`#tb-inspector [data-key="${name}"]`).value !== '', key, { timeout: 15000 });
    } else if (field.type === 'resource') {
        // A shop that sells nothing in this market would leave the section empty.
        const found = box.locator('.tb-picker__results button', { hasNotText: /\(0\s/ });
        // A set of products needs more than one to be a set.
        for (let place = 0; place < (field.multiple ? 3 : 1); place++) {
            await page.keyboard.press('Tab');
            await box.locator('.tb-picker input[type="search"]').click();
            await found.first().waitFor({ timeout: 30000 });
            await found.nth(Math.max(0, await found.count() - 1 - place)).click();
        }
    } else { await input.fill(String(value)); await input.press('Tab'); }
    if (['text', 'textarea'].includes(field.type) && !field.plain) {
        const english = page.locator(`#tb-inspector [data-key="${key}_en"]`);
        if (await english.count()) await english.fill(`${ENGLISH} ${key}`);
    }
    return input.evaluate((node) => (node.type === 'checkbox' ? node.checked : node.value));
}

const holds = (key) => page.locator(`#tb-inspector [data-key="${key}"]`).evaluate((node) => (node.type === 'checkbox' ? node.checked : node.value));
/* Fields that would take the component out of sight, and what its look is decided by, go last. */
const LATE = ['visible', 'markets', 'banner_id'];

async function changeAll(fields, kept) {
    const places = (await tabs()).length ? await tabs() : [null];
    for (const place of places) {
        if (place) await openTab(place);
        for (const wrapper of await page.$$eval('#tb-inspector .tb-field', (list) => list.map((one) => one.dataset.field))) {
            if (kept[wrapper] || LATE.includes(wrapper) || !fields[wrapper] || !(await page.locator(`#tb-inspector [data-field="${wrapper}"]`).isVisible())) continue;
            kept[wrapper] = { place, value: await set(wrapper, fields[wrapper]) };
        }
        // What the choices above have just brought out.
        for (const wrapper of await page.$$eval('#tb-inspector .tb-field:not([hidden])', (list) => list.map((one) => one.dataset.field))) {
            if (!kept[wrapper] && !LATE.includes(wrapper) && fields[wrapper]) kept[wrapper] = { place, value: await set(wrapper, fields[wrapper]) };
        }
        await saved();
    }
}

async function stillHolds(kept) {
    const lost = [];
    for (const [key, { place, value }] of Object.entries(kept)) {
        if (value === undefined) continue;
        if (place && (await page.locator('#tb-tabs [data-tab].is-active').getAttribute('data-tab').catch(() => null)) !== place) await openTab(place);
        // The server writes the address of a picture for the folder it serves, with /public or without it.
        if (String(await holds(key)).replace(/^\/public(?=\/)/, '') !== String(value).replace(/^\/public(?=\/)/, '')) lost.push(`${key}: ${await holds(key)} for ${value}`);
    }
    return lost;
}

async function live(section) {
    const steps = {};
    const step = async (name, work) => {
        const began = Date.now();
        // The preview may be loading again just then, which is no answer about the component.
        try { const answer = await work().catch((error) => { if (/context was destroyed|reading 'getBoundingClientRect'/.test(error.message)) return page.waitForTimeout(2500).then(work); throw error; }); steps[name] = answer === true ? 'yes' : answer; } catch (error) { steps[name] = `no: ${error.message.split('\n')[0].slice(0, 200)}`; await page.screenshot({ path: `${OUT}/fail-${section.type}-${name}.png` }).catch(() => {}); }
        if (process.env.STUDIO_TIMES) console.log(`  ${name}: ${Date.now() - began} ms`);
    };
    const need = (truth, words) => { if (!truth) throw new Error(words); return true; };
    // The page of the shop itself: it stands there with the first section put beside it, and nobody may take it away, hide it or copy it.
    const isThePage = section.type === 'page_core';
    const zone = isThePage ? 'shop-products' : section.pages[0];
    const fields = Object.fromEntries(section.offered.map((key) => [key, section.own[key] || plan.common[key]]));
    let id; let first; let kept = {}; const cards = {};
    errors.length = 0;
    elsewhere = DRAWN_ELSEWHERE[section.type] || null;
    await openEditor(zone);
    if (section.type === 'recently_viewed') await haveLookedAt(page.context());
    const before = await rows();

    if (isThePage) await step('added', async () => {
        await page.click('#tb-open-picker');
        need(await page.locator('#tb-picker .tb-card[data-type="page_core"]').count() === 0, 'the library offers it a second time');
        await page.click('#tb-picker .tb-card[data-type="usp_strip"]');
        await page.locator('#tb-structure .tb-item[data-type="page_core"]').waitFor(); await settled();
        id = await page.locator('#tb-structure .tb-item[data-type="page_core"]').getAttribute('data-id');
        await page.click(`#tb-structure .tb-item[data-id="${id}"] .tb-item__label`);
        await page.locator('#tb-inspector [data-key]').first().waitFor({ state: 'attached' }); await settled();
        return 'stands on its page with the first section put beside it, and the library does not offer it';
    });
    else await step('added', async () => {
        await page.click('#tb-open-picker');
        await page.click(`#tb-picker .tb-card[data-type="${section.type}"]`);
        await page.waitForFunction((many) => document.querySelectorAll('#tb-structure .tb-item').length > many, before.length, { timeout: 30000 });
        await settled();
        id = (await rows()).find((one) => !before.includes(one));
        await page.waitForFunction((one) => String(window.themeBuilder.section()) === one && document.querySelector('#tb-inspector [data-key], #tb-inspector [data-adds], #tb-inspector .tb-hint'), id, { timeout: 30000 });
        await settled();
        return true;
    });
    if (!id) return steps;
    await step('its settings', async () => {
        const shown = [];
        for (const place of await tabs()) { await openTab(place); shown.push(...await page.$$eval('#tb-inspector .tb-field', (list) => list.map((one) => one.dataset.field))); }
        const missing = section.offered.filter((key) => !shown.includes(key)); const extra = shown.filter((key) => !section.offered.includes(key));
        need(!missing.length && !extra.length, `missing ${missing} extra ${extra}`);
        return `${shown.length} of ${section.offered.length}`;
    });
    await step('every setting changed', async () => {
        first = await seen(id).catch(() => null);
        await changeAll(fields, kept);
        const left = section.offered.filter((key) => !kept[key] && !LATE.includes(key));
        return `${Object.keys(kept).length} changed${left.length ? `, not shown with these choices: ${left.join(' ')}` : ''}`;
    });
    if (section.cards.length) await step('every card setting changed', async () => {
        await openTab('content');
        let count = 0;
        for (const kind of section.cards) {
            const row = page.locator(`#tb-inspector .tb-block[data-type="${kind}"] .tb-block__label`).first();
            if (await row.count()) await row.click();
            else {
                // What stands in an area is added in that area.
                const inAnArea = page.locator('#tb-inspector .tb-area-adds').first();
                if (await inAnArea.count() && !(await inAnArea.evaluate((one) => one.open))) await inAnArea.locator('summary').click();
                await page.locator(`#tb-inspector [data-adds="${kind}"]`).first().click();
            }
            await page.locator('#tb-inspector .tb-back').waitFor();
            await page.waitForTimeout(300);
            cards[kind] = {};
            for (const wrapper of await page.$$eval('#tb-inspector .tb-field', (list) => list.map((one) => one.dataset.field))) {
                if (LATE.includes(wrapper) || !plan.cards[kind][wrapper] || !(await page.locator(`#tb-inspector [data-field="${wrapper}"]`).isVisible())) continue;
                cards[kind][wrapper] = { place: null, value: await set(wrapper, plan.cards[kind][wrapper]) };
                count++;
            }
            await saved();
            await page.click('#tb-inspector .tb-back');
            await page.locator('#tb-tabs').waitFor(); await page.waitForTimeout(300);
        }
        return `${count} changed`;
    });
    await step('seen in the preview', async () => {
        if (elsewhere) { need(await countThere() === 1, 'it is not on the list of products'); return 'on the list of products, where it is drawn'; }
        await inPreview(id);
        await page.waitForTimeout(600);
        const after = await seen(id);
        const words = await preview().locator(`[data-tb-section="${id}"]`).first().innerText();
        need(!first || JSON.stringify(first) !== JSON.stringify(after), 'the preview looks as it did');
        need(!fields.title || section.type === 'countdown' || /Tried/.test(words) || !Object.keys(kept).includes('title'), 'the words are not in the preview');
        return true;
    });
    await step('saved as a draft', async () => need(!(await app().evaluate((root) => root.classList.contains('has-unsaved'))), await page.textContent('#tb-status')));
    await step('kept after reopening', async () => {
        await openEditor(zone);
        await page.click(`#tb-structure .tb-item[data-id="${id}"] .tb-item__label`);
        await settled();
        const lost = await stillHolds(kept);
        for (const kind of Object.keys(cards)) {
            await openTab('content');
            await page.locator(`#tb-inspector .tb-block[data-type="${kind}"] .tb-block__label`).first().click();
            await page.locator('#tb-inspector .tb-back').waitFor();
            lost.push(...await stillHolds(cards[kind]));
            await page.click('#tb-inspector .tb-back');
            await page.locator('#tb-tabs').waitFor(); await page.waitForTimeout(300);
        }
        need(!lost.length, `lost ${lost.join(', ')}`);
        return true;
    });
    let copy;
    const stays = async (names) => { for (const name of names) await step(name, async () => {
        const row = page.locator(`#tb-structure .tb-item[data-id="${id}"]`);
        need(!(await row.locator('[data-action="toggle"], [data-action="remove"]').count()) && !(await page.locator('#tb-duplicate').isVisible()) && !(await page.locator('#tb-delete').isVisible()), 'the page itself can be taken away');
        return 'not offered: what the page does is protected';
    }); };
    if (isThePage) await stays(['duplicated', 'moved with the keyboard', 'hidden and shown', 'deleted, undone, redone']);
    if (!isThePage) await step('duplicated', async () => {
        const there = await rows();
        await page.click('#tb-duplicate');
        await page.waitForFunction((many) => document.querySelectorAll('#tb-structure .tb-item').length > many, there.length);
        await settled();
        copy = (await rows()).find((one) => !there.includes(one));
        await inPreview(copy);
        if (elsewhere) need(await countThere() === WITH_A_COPY[section.type], 'the list of products does not show what two of them should');
        return true;
    });
    if (!isThePage) await step('moved with the keyboard', async () => {
        const order = await rows(); const at = order.indexOf(copy);
        await page.focus(`#tb-structure .tb-item[data-id="${copy}"] .tb-item__label`);
        await page.keyboard.press('Alt+ArrowUp');
        await page.waitForTimeout(900); await settled();
        need((await rows()).indexOf(copy) === at - 1, 'it stands where it stood');
        return true;
    });
    if (!isThePage) await step('hidden and shown', async () => {
        const eye = page.locator(`#tb-structure .tb-item[data-id="${copy}"] [data-action="toggle"]`);
        await eye.click(); await settled(); await inPreview(copy, false); if (elsewhere) need(await countThere() === 1, 'a hidden one is still shown');
        await eye.click(); await settled(); await inPreview(copy); if (elsewhere) need(await countThere() === WITH_A_COPY[section.type], 'it does not come back');
        return true;
    });
    if (!isThePage) await step('deleted, undone, redone', async () => {
        await page.click(`#tb-structure .tb-item[data-id="${copy}"] .tb-item__label`); await settled();
        const many = (await rows()).length;
        const count = (wanted) => page.waitForFunction((number) => document.querySelectorAll('#tb-structure .tb-item').length === number, wanted, { timeout: 30000 });
        await page.click('#tb-delete');
        const sure = page.locator('.ts-ask .tb-icon-btn--primary, .ts-ask .tb-icon-btn--danger'); if (await sure.count()) await sure.last().click();
        await count(many - 1); await settled();
        await page.click('#ts-undo'); await count(many); await settled(); await page.waitForTimeout(1200);
        await page.click('#ts-redo'); await count(many - 1); await settled();
        return true;
    });
    await step('on every screen size', async () => {
        await page.click(`#tb-structure .tb-item[data-id="${id}"] .tb-item__label`); await settled();
        const wide = [];
        for (const device of ['tablet', 'mobile', 'desktop']) {
            await page.click(`.tb-seg [data-device="${device}"]`);
            for (let before = 0, now = -1; before !== now;) { before = now; await page.waitForTimeout(350); now = await frame().evaluate(() => innerWidth); }
            await inPreview(id);
            const over = await frame().evaluate((one) => {
                const past = [...document.querySelectorAll('body *')].find((node) => { const box = node.getBoundingClientRect(); return (box.right > innerWidth + 1 || box.left < -1) && box.width && getComputedStyle(node).position !== 'fixed'; });
                const own = document.querySelector(`[data-tb-section="${one}"]`);
                return document.documentElement.scrollWidth - innerWidth > 1 || (own?.getBoundingClientRect().width ?? 0) > innerWidth + 1 ? `${innerWidth} px: ${past?.className || past?.tagName}` : '';
            }, id);
            if (over) wide.push(`${device} ${over}`);
        }
        need(!wide.length, `wider than the screen on ${wide}`);
        return true;
    });
    await step('Arabic and English', async () => {
        const directions = [];
        for (const language of ['en', 'sa']) {
            await page.selectOption('#ts-language', language);
            for (let tries = 0; tries < 60; tries++) { if (await frame()?.evaluate(() => document.documentElement.dir).catch(() => '') === (language === 'en' ? 'ltr' : 'rtl')) break; await page.waitForTimeout(300); }
            await inPreview(id);
            directions.push(await frame().evaluate(() => document.documentElement.dir));
            if (elsewhere) need(await onTheList((list) => list.locator(elsewhere).first().textContent()).then((words) => words.includes(ENGLISH) === (language === 'en')), `its words on the list are not those of ${language}`);
            if (language === 'en' && kept.title) need((await preview().locator(`[data-tb-section="${id}"]`).first().innerText()).toLowerCase().includes(ENGLISH.toLowerCase()), 'the English words are not in the English preview');
        }
        need(directions.join() === 'ltr,rtl', `directions ${directions}`);
        return true;
    });
    await step('light and dark', async () => {
        if (elsewhere) return onTheList(async (list) => { const worn = () => list.locator(elsewhere).first().evaluate((node) => [node, ...node.querySelectorAll('*')].map((one) => getComputedStyle(one).color + getComputedStyle(one).backgroundColor).join()); const light = await worn(); await list.evaluate(() => { document.documentElement.dataset.lkMode = document.documentElement.dataset.kTheme = 'dark'; }); await list.waitForTimeout(500); return await worn() !== light ? true : 'the same in both, its own colours cover it'; });
        const [light] = [await seen(id)];
        await page.click('#ts-mode [data-mode="dark"]'); await page.waitForTimeout(500);
        const dark = await seen(id);
        await page.click('#ts-mode [data-mode="light"]'); await page.waitForTimeout(300);
        return JSON.stringify(light) !== JSON.stringify(dark) || section.type === 'spacer' ? true : 'the same in both, its own colours cover it';
    });
    await step('in the app', async () => {
        await page.goto(`${BASE}/admin/theme/builder?version=${world.version}&page=${zone}&channel=customer_app`, { waitUntil: 'load', timeout: 90000 });
        await page.waitForFunction(() => window.themeBuilder && document.querySelector('.tb-app').dataset.busy === '0');
        const row = page.locator(`#tb-structure .tb-item[data-id="${id}"]`);
        need(await row.count() === 1, 'the section is not in the list');
        const marked = await row.locator('.tb-item__flag--webonly').count() > 0;
        if (section.app?.engine) { need(!marked, 'it is marked as one for the website only'); await inPreview(id); return section.app.engine > 1 ? `in the preview, for apps that say they can draw engine ${section.app.engine}` : 'in the preview, for every app'; }
        need(marked, 'nothing says that the app does not draw it');
        return `marked as website only (${section.app})`;
    });
    await step('no error on the page', async () => need(!errors.length, errors.join(' | ')));

    // The common look settings are put back so that the published page stays a page.
    write(`journey/${section.type}.json`, { id, steps, settings: Object.keys(kept), cards: Object.fromEntries(Object.entries(cards).map(([kind, held]) => [kind, Object.keys(held)])) });
    return steps;
}

/* What a shopper sees of the composed home, section by section, without the numbers that tell a draft's rows from the published ones. */
/* The banner of a campaign that is running stands on the home page too, and belongs to no theme. */
const shownHome = (target) => target.evaluate((read) => {
    const look = new Function(`return ${read}`)();
    return [...document.querySelectorAll('[data-tb-section]:not([data-tb-section=""])')].map((section) => look(section.dataset.tbSection));
}, facts.toString());

/* Where two drawings of a page part, in the words of the first difference. The secret a form carries belongs to its visitor. */
const partsAt = (one, other, counts = () => true) => {
    const differs = ([name, value], against) => counts(name, value) && !/INPUT value/.test(name) && !name.startsWith('behaviour') && !name.includes('data-') && value !== against[name];
    const places = one.map((section, place) => [place, Object.entries(section || {}).find((fact) => differs(fact, other[place] || {}))]).filter(([, fact]) => fact);
    if (one.length !== other.length) places.unshift([`${one.length} sections and ${other.length}`, ['', '']]);
    return places.length ? `${places.length} differ, first at ${places[0][0]}: ${places[0][1][0]}: ${String(places[0][1][1]).slice(0, 90)} / ${String((other[places[0][0]] || {})[places[0][1][0]]).slice(0, 90)}` : '';
};

async function publishing(session) {
    const SHOP = process.env.STUDIO_MARKET && process.env.STUDIO_MARKET !== 'SA' ? `${BASE}/${process.env.STUDIO_MARKET.toLowerCase()}` : BASE;
    const steps = {};
    const step = async (name, work) => { try { const answer = await work(); steps[name] = answer === true ? 'yes' : answer; } catch (error) { steps[name] = `no: ${error.message.split('\n')[0].slice(0, 260)}`; await page.screenshot({ path: `${OUT}/fail-publish-${name}.png` }).catch(() => {}); } console.log(`${name}: ${steps[name]}`); };
    const need = (truth, words) => { if (!truth) throw new Error(words); return true; };
    const buyer = await session.browser.newContext({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
    await buyer.route((url) => !url.href.startsWith(BASE), (route) => route.abort());
    const calm = await session.context.newPage();
    for (const one of [calm]) { await one.emulateMedia({ reducedMotion: 'reduce' }); await one.setViewportSize({ width: 1280, height: 900 }); }
    const customer = await buyer.newPage();
    for (const one of [calm, customer]) await one.addInitScript(() => { window.setInterval = () => 0; });
    const visit = async (one, address) => { await one.goto(address, { waitUntil: 'load', timeout: 90000 }); await picturesAreIn(one);
        // The shop lays its lower sections out one after the other; before that they stand at a height that is only reckoned.
        await one.waitForFunction(() => !document.querySelector('html.lk-js body.lk .tbs ~ .tbs:not(.is-laid)'), null, { timeout: 30000 });
        await one.waitForTimeout(800);
        // Two visits are never at the same second, and a clock is as wide as its digits.
        await one.evaluate(() => document.querySelectorAll('[class*="clock"] *, [data-ml-countdown] *').forEach((digit) => { if (!digit.children.length && /^\s*\d+\s*$/.test(digit.textContent)) digit.textContent = '00'; }));
        return shownHome(one); };
    // Both have looked at the same products, or a section that remembers them is there for one and not for the other.
    await buyer.addCookies((await session.context.cookies()).filter(({ name }) => name === 'k_vid'));
    const older = await visit(customer, SHOP);
    let previewed; let published;

    await step('the draft is not what customers see', async () => {
        await openEditor('home');
        previewed = await visit(calm, await page.getAttribute('#tb-frame', 'src'));
        need(previewed.length > 1, 'the preview shows no sections');
        return need(JSON.stringify(older) !== JSON.stringify(previewed), 'customers see the draft already');
    });
    await step('published and shown to customers', async () => {
        await page.click('#tb-publish');
        const form = page.locator('#tb-publish-panel form').first();
        need(await form.count(), `it cannot be published: ${(await page.textContent('#ts-notices')).replace(/\s+/g, ' ').trim().slice(0, 200)}`);
        await form.locator('input[name=change_note]').fill('Acceptance run');
        await form.locator('input[name=activate]').check({ force: true });
        await Promise.all([page.waitForNavigation({ timeout: 90000 }), form.locator('button[type=submit]').click()]);
        published = shop('versions', world.theme).filter((version) => version.status === 'published');
        return need(published.length === 1 && published[0].id === world.version, `published: ${JSON.stringify(published)}`);
    });
    await step('customers see what the preview showed', async () => {
        const now = await visit(customer, SHOP);
        const apart = partsAt(previewed, now);
        return need(!apart, apart);
    });
    await step('a published version cannot be edited', async () => {
        await page.goto(`${BASE}/admin/theme/builder?version=${world.version}&page=home`, { waitUntil: 'load' });
        return need(!(await page.locator('#tb-delete:visible:enabled').count()), 'the published version still offers to delete a section');
    });
    await step('an earlier version is restored', async () => {
        // A second version is published, so that there is an earlier one.
        const next = shop('second', world.theme);
        const changed = await visit(customer, SHOP);
        need(changed.length === 1, `the second version shows ${changed.length} sections`);
        await page.goto(`${BASE}/admin/theme`, { waitUntil: 'load' });
        const form = page.locator(`form[action$="version/restore"]:has(input[name=version_id][value="${world.version}"])`);
        await form.first().evaluate((node) => node.submit()); await page.waitForLoadState('load'); await page.waitForTimeout(1500);
        const draft = shop('versions', world.theme).filter((version) => version.status === 'draft').pop();
        need(draft && draft.id > next.version, 'no draft was made of it');
        need((await visit(customer, SHOP)).length === 1, 'restoring published it by itself');
        await page.goto(`${BASE}/admin/theme/builder?version=${draft.id}&page=home`, { waitUntil: 'load' });
        const restored = await visit(calm, await page.getAttribute('#tb-frame', 'src'));
        const apart = partsAt(previewed, restored, (name) => /^(words|size)/.test(name));
        return need(!apart, `the restored draft: ${apart}`);
    });
    await step('the other themes are untouched', async () => { const now = shop('others', world.theme); return need(JSON.stringify(now) === JSON.stringify(world.others), `${JSON.stringify(world.others)} became ${JSON.stringify(now)}`); });
    if (world.shown) await step('the earlier theme is shown again', async () => { shop('show', world.shown); return need(JSON.stringify(await visit(customer, SHOP)) === JSON.stringify(older), 'the shop does not look as it did before the run'); });
    write('publish.json', steps);
}

(async () => {
    require('fs').mkdirSync(`${OUT}/journey`, { recursive: true });
    const session = await signIn({ viewport: { width: 1600, height: 950 } });
    page = session.page;
    // Leaving a page while its view transition runs is reported by the browser itself and is nobody's error.
    page.on('pageerror', (error) => { if (!/Transition was (skipped|aborted)/.test(error.message)) errors.push(error.message.slice(0, 160)); });
    page.on('dialog', (dialog) => dialog.accept());
    // A new order of the test shop asks for attention wherever the admin is.
    await page.addLocatorHandler(page.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
    if (process.argv[2] === 'publish') { await publishing(session); await session.browser.close(); return; }
    const asked = (process.argv[2] || '').split(',').filter(Boolean);
    for (const section of plan.sections) {
        if (asked.length ? !asked.includes(section.type) : read(`journey/${section.type}.json`, null)) continue;
        const steps = await live(section).catch((error) => ({ run: `no: ${error.message.split('\n')[0]}` }));
        console.log(section.type, Object.entries(steps).filter(([, answer]) => /^no/.test(answer)).map(([name, answer]) => `${name} -> ${answer}`).join(' ; ') || `all ${Object.keys(steps).length}`, '|', steps['every setting changed'] || '');
    }
    await session.browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
