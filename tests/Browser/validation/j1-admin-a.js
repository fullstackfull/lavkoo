// The controls the redesign gave to the panel's pages of goods, orders, shops, deals, refunds, riders, customers, the till, fulfilment, costs and commerce: each is used by hand, and what the database, the file or the page says afterwards counts.
//   node tests/Browser/validation/j1-admin-a.js [--record] [--only=catalogue,deals] [--steps=BT-…]          (in a world as `reset clean` leaves it, whose templates scripts/validation/mark.php has marked after that)
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');
const { BASE, PASSWORD, launch, signIn, go: goTo, rows, artisan, judge } = require('./lib');
const { picture } = require('./pictures');

const words = (name) => process.argv.find((word) => word.startsWith(`--${name}=`))?.slice(name.length + 3).split(',').filter(Boolean);
const [only, steps] = [words('only'), words('steps')];
const { check, faults, count } = judge('j1-admin-a', { market: 'all', role: 'employee' });
const facts = { market: 'all', role: 'employee' };
const tick = `Tick ${String(Date.now()).slice(-6)}`;
const now = { created_at: 'NOW()', updated_at: 'NOW()' };
let page;

const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
const many = (question) => Number(one(question));
/** Puts a row there for a control to work on, and answers its id. */
const made = (table, values) => {
    rows(`INSERT INTO ${table} (${Object.keys(values).map((name) => `\`${name}\``).join(',')}) VALUES (${Object.values(values).map((value) => (value === null ? 'NULL' : /^(NOW|DATE_ADD|DATE_SUB)\(/.test(value) ? value : `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`)).join(',')})`);

    return one(`SELECT MAX(id) FROM ${table}`);
};
/** The same row once more, with other words in it. */
const copied = (table, id, values) => {
    const [row] = rows(`SELECT * FROM ${table} WHERE id=${id}`);
    delete row.id;

    return made(table, { ...Object.fromEntries(Object.entries(row).filter(([, value]) => value !== null)), ...values });
};
const pause = (time) => page.waitForTimeout(time);
/** A page still on its way from the press before is waited for, and the address is asked for again. */
const go = async (address) => {
    await goTo(page, address).catch(async (fault) => {
        if (!/interrupted by another navigation|ERR_ABORTED/.test(fault.message)) throw fault;
        await page.waitForLoadState('load');
        await pause(1500);
        await goTo(page, address);
    });
    await page.waitForLoadState('load');
    // A form takes note of what its fields hold a moment after it is drawn.
    await pause(700);
};
const at = (id, more = '') => page.locator(`[data-feature="${id}"]${more}`);
const seen = (id, more) => at(id, more).locator('visible=true').first();
const isShown = (selector) => page.locator(selector).first().isVisible();
const textOf = async (where) => (await where.first().innerText()).replace(/\s+/g, ' ').trim();
const step = async (ids, scenario, expected, act) => {
    const about = ids.split(',');
    if (steps && !about.some((id) => steps.includes(id))) return;
    let found;
    try { found = await act(); } catch (fault) { found = `stopped: ${`${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380)}`; }
    check(scenario, about.map((id) => ['id', id]), expected, found, facts);
};
/** Whatever asks again is answered: the button itself, a window, the word of whoever is there. The page that comes of it is waited for. */
const yes = async (button = null) => {
    await pause(350);
    const asks = async () => await button.evaluate((element) => element.classList.contains('is-asked')).catch(() => false);
    if (button && await asks()) { await button.click({ timeout: 3500 }).catch(() => {}); await pause(300); if (await asks()) await button.click({ timeout: 3500 }); }
    for (let turn = 0; turn < 3; turn++) {
        await pause(450);
        const proof = page.locator('.swal2-container input[type=password], .modal.show input[type=password]').locator('visible=true');
        if (await proof.count()) await proof.first().fill(PASSWORD);
        const why = page.locator('.swal2-container textarea, .modal.show.custom-modal-view textarea').locator('visible=true');
        if (await why.count() && !await why.first().inputValue()) await why.first().fill('A step of the test world');
        const sure = page.locator('.swal2-confirm, .modal.show [id$="-ok-button"]').locator('visible=true');
        if (!await sure.count()) break;
        await sure.first().click();
    }
    await page.waitForLoadState('load').catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
};
/** The word of who does it, wherever the page asks for it again. */
const signs = async () => { for (const proof of await page.locator('[name=step_up_password]').locator('visible=true').all()) await proof.fill(PASSWORD); };
const press = async (button) => { await signs(); await button.click(); await yes(button); };
/** What is made new is folded away until it is asked for. */
const unfolds = async () => { const fold = page.locator('[data-k-make]').locator('visible=true'); if (await fold.count()) { await fold.first().click(); await pause(600); } };
/** A row the control takes away. */
const removes = (ids, scenario, address, table, make, use) => step(ids, scenario, { before: 1, after: 0 }, async () => {
    const id = await make();
    const there = () => many(`SELECT COUNT(*) FROM ${table} WHERE id=${id}`);
    const before = there();
    await go(typeof address === 'function' ? address(id) : address);
    await use(id);

    return { before, after: there() };
});
/** A switch goes the other way, and back. */
const switches = (id, scenario, address, more, question) => step(id, scenario, { first: true, back: true }, async () => {
    const was = one(question());
    const turn = async () => { await go(typeof address === 'function' ? address() : address); const label = at(id, more()).first().locator('label.switcher').first(); await label.click(); await page.locator('.swal2-confirm, .modal.show [id$="-ok-button"]').locator('visible=true').first().waitFor({ timeout: 5000 }).catch(() => {}); await yes(label); return one(question()); };
    const first = await turn();

    return { first: first !== was && first !== null, back: await turn() === was };
});
/** The button opens the window or drawer it names, and that holds what belongs in it. */
const opens = (id, scenario, address, { more = '', before = async () => {}, holds = async () => true } = {}) => step(id, scenario, { before: false, after: true, holds: true }, async () => {
    await go(typeof address === 'function' ? address() : address);
    await before();
    const button = seen(id, more);
    const target = await button.getAttribute('data-bs-target');
    const was = await isShown(target);
    await button.click();
    await page.locator(target).first().waitFor({ state: 'visible', timeout: 8000 }).catch(() => {});
    await pause(400);

    return { before: was, after: await isShown(target), holds: await holds(page.locator(target).first()) };
});
/** A link leads to the page of the very thing it stands on. */
const leads = (id, scenario, address, more, to, holds = null) => step(id, scenario, { to: to(), holds: true }, async () => {
    await go(typeof address === 'function' ? address() : address);
    const link = seen(id, more);
    if (await link.getAttribute('target') === '_blank') await link.evaluate((element) => element.removeAttribute('target'));
    await Promise.all([page.waitForURL((url) => url.pathname + url.search !== new URL(BASE + (typeof address === 'function' ? address() : address)).pathname + new URL(BASE + (typeof address === 'function' ? address() : address)).search, { waitUntil: 'load' }), link.click()]);
    const { pathname, search } = new URL(page.url());

    return { to: pathname + (to().includes('?') ? search : ''), holds: holds ? (await page.content()).includes(holds()) : true };
});
/** A number to call or an address to write to is the one of the person it stands beside. */
const reaches = (id, scenario, address, kind, more, wanted) => step(id, scenario, `${kind}:${wanted()}`, async () => {
    await go(typeof address === 'function' ? address() : address);
    // What the press would hand to the telephone or the letters of the computer; a page that stops the press hands over nothing.
    await page.evaluate(() => addEventListener('click', (event) => { window.handedOver = event.defaultPrevented ? 'nothing' : event.target.closest('a')?.href; event.preventDefault(); }, { once: true }));
    await seen(id, more).click();

    return decodeURIComponent(await page.evaluate(() => window.handedOver)).replace(/\s/g, '');
});
/** The words of a downloaded sheet or paper. */
const wordsOf = (body) => {
    const file = path.join(os.tmpdir(), `j1-${process.pid}-${Date.now()}`);
    fs.writeFileSync(file, body);
    try {
        if (body.subarray(0, 2).toString() === 'PK') return execFileSync('unzip', ['-p', file, 'xl/*.xml'], { maxBuffer: 256 * 1024 * 1024 }).toString();

        return body.subarray(0, 4).toString() === '%PDF' ? execFileSync('pdftotext', ['-layout', file, '-'], { maxBuffer: 64 * 1024 * 1024 }).toString() : body.toString();
    } finally { fs.unlinkSync(file); }
};
/** Pressing the link brings a file, in this window or in one of its own, and the file holds what the database holds. */
const brings = (id, scenario, address, more, kind, word) => step(id, scenario, { kind, holds: true }, async () => {
    await go(typeof address === 'function' ? address() : address);
    const link = seen(id, more);
    const coming = new Promise((done) => {
        const take = async (answer) => { if (/pdf|sheet|excel|csv|octet|image/.test(answer.headers()['content-type'] || '') && answer.request().isNavigationRequest()) done(answer.url()); };
        page.context().on('response', take);
        page.once('download', (file) => done(file.url()));
        setTimeout(() => done(null), 60000);
    });
    await link.click();
    const url = await coming;
    const body = await (await page.request.get(url)).body();
    const isWhat = body.subarray(0, 4).toString() === '%PDF' ? 'pdf' : body.subarray(0, 2).toString() === 'PK' ? 'sheet' : 'other';
    page.context().removeAllListeners('response');
    for (const other of page.context().pages()) if (other !== page) await other.close();
    const wanted = String(await word());

    return { kind: isWhat, holds: wordsOf(body).includes(wanted) || wordsOf(body).replace(/\s+/g, '').includes(wanted.replace(/\s+/g, '')) };
});
/** The eye of a row lays what the row is about beside the list, and the place it was pressed at stays. */
const aside = (ids, scenario, address, more, says) => step(ids, scenario, { before: false, after: true, says: true, sameList: true }, async () => {
    await go(address);
    const before = await isShown('#k-side .k-glance');
    await seen(ids.split(',')[0], more).click();
    await page.locator('#k-side .k-glance').first().waitFor({ state: 'visible' });
    await pause(500);
    const said = (await page.locator('#k-side').textContent()).replace(/\s+/g, ' ');

    return { before, after: await isShown('#k-side .k-glance'), says: [says()].flat().every((word) => said.includes(word)) || said.slice(0, 200), sameList: page.url() === BASE + address };
});
/** What is copied is the number in full, though the page shows the end of it. */
const copies = (id, scenario, address, question) => step(id, scenario, true, async () => {
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
    await go(address);
    await seen(id).click();
    await pause(500);
    const copied = await page.evaluate(() => navigator.clipboard.readText());

    return many(question(copied)) === 1;
});

/** A product of a shop or of the house once more, whose pictures belong to nobody else: taking it away takes no file of another one. */
const aProduct = (values = {}, of = "added_by='admin' AND product_type='physical' AND length(variation)>10 AND status=1") => copied('products', one(`SELECT MAX(id) FROM products WHERE ${of} AND name NOT LIKE 'Tick%'`), {
    name: tick, slug: `tick-${Math.random().toString(36).slice(2)}`, code: Math.random().toString(36).slice(2, 10).toUpperCase(), images: JSON.stringify([1, 2, 3].map((place) => ({ image_name: `tick-${place}.png`, storage: 'public' }))),
    color_image: '[]', colors: '[]', thumbnail: 'tick-0.png', bought_together_ids: '[]', ...now, ...values,
});
const aPhotograph = (side) => ({ name: 'tick.png', mimeType: 'image/png', buffer: picture(side) });
/** Where the files of the world lie. */
const FILES = path.join(path.dirname(process.env.WORLD_ARTISAN), 'storage/app/public');
/** Two windows of the same page beside each other: which of them is open is what the press changes. */
const lit = (id, scenario, address, more = '') => step(id, scenario, { before: false, after: true }, async () => {
    await go(typeof address === 'function' ? address() : address);
    const seenNow = () => isShown('#lightbox, .lightbox');
    const before = await seenNow();
    await seen(id, more).click();
    await pause(1500);

    return { before, after: await seenNow() };
});

/** Every tongue shows its own fields alone. */
const tongues = (id, address, before = async () => {}) => step(id, `the text of ${address} is written in one language at a time`, { tongues: 2, eachAlone: true }, async () => {
    await go(address);
    await before();
    const tabs = await at(id).evaluateAll((all) => all.map((tab) => tab.dataset.bsTarget || tab.getAttribute('href')));
    let eachAlone = true;
    for (const mine of [...tabs].reverse()) {
        await at(id, `:is([data-bs-target="${mine}"], [href="${mine}"])`).first().click();
        await pause(400);
        for (const other of tabs) if (await isShown(other) !== (other === mine)) eachAlone = false;
    }

    return { tongues: tabs.length, eachAlone };
});

const groups = {
    catalogue: async () => {
        const search = (id, scenario, address, tile, name) => step(id, scenario, { fewer: true, onlyIt: true }, async () => {
            await go(address);
            const before = await page.locator(tile).count();
            const word = await textOf(page.locator(tile).last().locator(name));
            await at(id).locator('[name=searchValue]').fill(word);
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), at(id).locator('[name=searchValue]').press('Enter')]);
            const after = await page.locator(tile).count();

            return { fewer: after > 0 && after < before, onlyIt: await page.locator(tile).filter({ hasText: word }).count() === after };
        });
        const resets = (id, address) => step(id, `reset puts the fields of ${address} back as they were`, 'as it was', async () => {
            await go(address);
            const field = page.locator('[name="name[]"]').locator('visible=true').first();
            const was = await field.inputValue();
            await field.fill('Typed by hand');
            await seen(id).click();
            await pause(500);

            return await field.inputValue() === was ? 'as it was' : await field.inputValue();
        });
        /** What is deleted asks where its products go, and they go there. */
        const leaves = (ids, scenario, address, opener, table, make, column) => step(ids, scenario, { gone: true, products: 'where they were sent' }, async () => {
            const id = await make();
            const product = copied('products', 1, { name: tick, slug: `tick-${Date.now()}`, code: `T${Date.now()}`.slice(-9), [column]: id, category_ids: JSON.stringify([{ id: String(column === 'category_id' ? id : 1), position: 1 }]) });
            const to = one(`SELECT MIN(id) FROM ${table} WHERE id<>${id} ${table === 'categories' ? 'AND position=0' : ''}`);
            artisan('cache:clear');
            await go(address);
            await at(opener, `[data-k-leave="${id}"]`).click();
            await page.locator('#k-leaving').waitFor({ state: 'visible' });
            await page.locator(`#k-leaving .k-leaving__places input[value="${to}"]`).evaluate((element) => element.closest('label').click());
            await pause(300);
            await press(page.locator('#k-leaving [type=submit]'));
            const found = { gone: !many(`SELECT COUNT(*) FROM ${table} WHERE id=${id}`), products: one(`SELECT ${column} FROM products WHERE id=${product}`) === to ? 'where they were sent' : one(`SELECT ${column} FROM products WHERE id=${product}`) };
            rows(`DELETE FROM products WHERE id=${product}`);

            return found;
        });
        const plain = (ids, scenario, address, opener, table, make) => removes(ids, scenario, address, table, make, async (id) => {
            await at(opener, `[data-k-leave="${id}"]`).click();
            await page.locator('#k-leaving').waitFor({ state: 'visible' });
            await pause(300);
            await press(page.locator('#k-leaving [type=submit]'));
        });
        const fresh = () => { artisan('cache:clear'); };
        const aBrand = () => { const id = made('brands', { name: tick, slug: `tick-${Date.now()}`, status: 1, image: 'def.png', image_storage_type: 'public', ...now }); fresh(); return id; };
        const aCategory = (position, above) => () => { const id = made('categories', { name: `${tick} ${position}`, slug: `tick-${position}-${Date.now()}`, parent_id: above, position, home_status: 1, priority: 1, ...now }); fresh(); return id; };
        await leaves('BT-dcdb40412d,BT-58936dfe71,FM-2b9f383800', 'a brand is deleted and its product goes to the brand that was chosen', '/admin/brand/list', 'BT-dcdb40412d', 'brands', aBrand, 'brand_id');
        await leads('BT-4347889b68', 'the pencil on a brand leads to the page of that brand', '/admin/brand/list', '[href$="/update/3"]', () => '/admin/brand/update/3', () => one('SELECT name FROM brands WHERE id=3'));
        await opens('BT-02edd74d8f', 'the eye on a brand lays what is kept about it beside the wall', '/admin/brand/list', { more: '[data-k-reads="3"]', holds: async (drawer) => (await drawer.locator('a[href$="/admin/brand/update/3"]').count()) === 1 && (await textOf(drawer)).includes(one('SELECT COUNT(*) FROM products WHERE brand_id=3')) });
        await switches('FM-7580940c78', 'a brand is hidden from the shop and shown again', '/admin/brand/list', () => '[id="brand-status3-form"]', () => 'SELECT status FROM brands WHERE id=3');
        await search('FL-97e4e58f1e', 'the brands are searched by their name', '/admin/brand/list', '.k-brandplate', '.k-brandplate__name');
        await resets('BT-68ddefac42', '/admin/brand/add-new');
        await resets('BT-262330559c', '/admin/brand/update/3');
        await tongues('TB-b1f5e9778f', '/admin/brand/add-new');
        await leaves('BT-5ec7fb7a7b,BT-be9452f43a,FM-4b0ff56f6c', 'a main category is deleted and its product goes to the one that was chosen', '/admin/category/view', 'BT-5ec7fb7a7b', 'categories', aCategory(0, 0), 'category_id');
        await plain('BT-5ec7fb7a7b,BT-be9452f43a,FM-4b0ff56f6c', 'a category of the second level is deleted', `/admin/sub-category/view?searchValue=${encodeURIComponent(tick)}`, 'BT-5ec7fb7a7b', 'categories', aCategory(1, 1));
        await leads('BT-011d17271c', 'the pencil on a main category leads to its page', '/admin/category/view', '[href$="id=8"]', () => '/admin/category/update?id=8', () => one('SELECT name FROM categories WHERE id=8'));
        await switches('FM-a15607c9a7', 'a category leaves the home page and comes back', '/admin/category/view', () => `:has([name=id][value="8"])`, () => 'SELECT home_status FROM categories WHERE id=8');
        const second = one('SELECT MAX(id) FROM categories WHERE position=1');
        const found = `/admin/sub-category/view?searchValue=${encodeURIComponent(one(`SELECT name FROM categories WHERE id=${second}`))}`;
        await leads('BT-2cce60c76c', 'the pencil on a category of the second level leads to its page', found, `[href$="id=${second}"]`, () => `/admin/category/update?id=${second}`, () => one(`SELECT name FROM categories WHERE id=${second}`));
        await step('BT-a8911886ca', 'a third level is added under the category it was asked for at', { under: second }, async () => {
            await go(found);
            await Promise.all([page.waitForURL(/sub-sub-category/), at('BT-a8911886ca', `[href*="under=${second}"]`).click()]);
            await page.waitForLoadState('load');
            await pause(600);

            return { under: await page.locator('form[action*="sub-sub-category"] [name=parent_id]').first().inputValue() };
        });
        const third = aCategory(2, second)();
        await leads('BT-c0995a25b0', 'the pencil on a category of the third level leads to its page', '/admin/sub-sub-category/view', `[href$="id=${third}"]`, () => `/admin/category/update?id=${third}`, () => `${tick} 2`);
        rows(`DELETE FROM categories WHERE id=${third}`);
        const home = rows('SELECT id FROM categories WHERE home_status=1').map(({ id }) => id);
        await step('BT-7c3686c1fa', 'where no category stands on the home page the empty arch opens the form for a new one', { before: false, after: true }, async () => {
            rows('UPDATE categories SET home_status=0');
            fresh();
            await go('/admin/category/view');
            const form = 'form[action$="/admin/category/add-new"] [name="name[]"]';
            const before = await isShown(form);
            await seen('BT-7c3686c1fa').click();
            await pause(700);

            return { before, after: await isShown(form) };
        });
        rows(`UPDATE categories SET home_status=1 WHERE id IN (${home})`);
        fresh();
        await tongues('TB-0bf9c84b7e', '/admin/category/update?id=8');
        const anAttribute = () => { const id = made('attributes', { name: tick, ...now }); fresh(); return id; };
        await plain('BT-df39351d1f,BT-3d44bd712a,FM-84d3b91e75', 'an attribute is deleted', '/admin/attribute/view', 'BT-df39351d1f', 'attributes', anAttribute);
        await search('FL-4d07c6b378', 'the attributes are searched by their name', '/admin/attribute/view', '.k-trait', '.k-trait__name h2');
    },
    deals: async () => {
        const day = (days) => new Date(Date.now() + days * 864e5).toISOString().slice(0, 10);
        /** Each market has a poster of its own, and the button of a market shows that one alone. */
        const posters = (id, address) => step(id, `the button of a market shows its own poster on ${address}`, { before: false, shown: 'its own', alone: 1 }, async () => {
            await go(address);
            const button = at(id).nth(2);
            const deal = await button.getAttribute('data-k-poster-of');
            const before = await isShown(`[data-k-poster="${deal}"]`);
            await button.click();
            await pause(500);

            return { before, shown: await isShown(`[data-k-poster="${deal}"]`) ? 'its own' : 'another', alone: await page.locator('[data-k-poster]').locator('visible=true').count() };
        });
        await posters('BT-0037add775', '/admin/deal/day');
        await posters('BT-78926e5eb8', '/admin/deal/flash');
        const makes = (id, scenario, before) => step(id, scenario, { before: false, after: true }, async () => {
            await before();
            await go('/admin/deal/day');
            const was = await isShown('[data-k-maker] form [name="title[]"]');
            await seen(id).click();
            await pause(800);

            return { before: was, after: await isShown('[data-k-maker] form [name="title[]"]') };
        });
        await makes('BT-09243ec6eb', 'the place beside the niche of today opens the form for the next one', async () => {});
        const running = rows('SELECT id FROM deal_of_the_days WHERE status=1').map(({ id }) => id);
        await makes('BT-fc0e5ce170', 'where nothing stands in the niche of today it opens the form for one', async () => { rows('UPDATE deal_of_the_days SET status=0'); artisan('cache:clear'); });
        rows(`UPDATE deal_of_the_days SET status=1 WHERE id IN (${running})`);
        artisan('cache:clear');
        await leads('BT-f1fcd8ca42', 'the pencil on a deal of the day leads to its page', '/admin/deal/day', '[href$="/3"]', () => '/admin/deal/day-update/3', () => one('SELECT title FROM deal_of_the_days WHERE id=3'));
        await leads('BT-7d030f27ee', 'the pencil on a flash deal leads to its page', '/admin/deal/flash', '[href$="/3"]', () => '/admin/deal/update/3', () => one('SELECT title FROM flash_deals WHERE id=3'));
        await leads('BT-4383505cc5', 'the bottle on a flash deal leads to its products', '/admin/deal/flash', '[href$="/3"]', () => '/admin/deal/add-product/3', () => one('SELECT p.name FROM flash_deal_products d JOIN products p ON p.id=d.product_id WHERE d.flash_deal_id=3 ORDER BY d.id DESC LIMIT 1'));
        const featured = made('flash_deals', { title: `${tick} featured`, slug: `tick-${Date.now()}`, deal_type: 'feature_deal', status: 0, start_date: day(0), end_date: day(9), ...now });
        artisan('cache:clear');
        await leads('BT-f17aa1a9d2', 'the pencil on a featured deal leads to its page', '/admin/deal/feature', `[href$="/${featured}"]`, () => `/admin/deal/feature-update/${featured}`, () => `${tick} featured`);
        await tongues('TB-5d7d6dd3b2', '/admin/deal/flash/add');
        for (const [opener, address, type] of [['BT-4a9e9b2a6f', '/admin/deal/flash', 'flash_deal_priority'], ['BT-89c9addabc', '/admin/deal/feature', 'feature_deal_priority']]) {
            await step(`${opener},FM-b9ef31d5a3`, `the order of the products of a deal is opened and kept on ${address}`, { opened: [false, true], sort_by: 'z_to_a', custom_sorting_status: '1' }, async () => {
                const was = one(`SELECT value FROM business_settings WHERE type='${type}'`);
                await go(address);
                const opened = [await isShown('#prioritySetModal')];
                await seen(opener).click();
                await page.locator('#prioritySetModal').waitFor({ state: 'visible' });
                await pause(400);
                opened.push(await isShown('#prioritySetModal'));
                if (!await page.locator('#prioritySetModal [name=custom_sorting_status]').isChecked()) await page.locator('#prioritySetModal [name=custom_sorting_status]').evaluate((element) => element.click());
                await pause(400);
                await page.locator('#prioritySetModal [name=sort_by][value=z_to_a]').click();
                await press(page.locator('#prioritySetModal [type=submit]'));
                const kept = JSON.parse(one(`SELECT value FROM business_settings WHERE type='${type}'`));
                rows(was === null ? `DELETE FROM business_settings WHERE type='${type}'` : `UPDATE business_settings SET value='${was}' WHERE type='${type}'`);
                artisan('cache:clear');

                return { opened, sort_by: kept.sort_by, custom_sorting_status: String(kept.custom_sorting_status) };
            });
        }
        await step('BT-4cee903121,BT-c424bac8e1', 'a product that was chosen is put in a flash deal, and taken out of it again', { put: 1, takenOut: 0 }, async () => {
            await go('/admin/deal/add-product/1');
            const pick = page.locator('.select-product-item[data-id]').locator('visible=true').first();
            const product = await pick.getAttribute('data-id');
            await pick.click();
            await pause(1200);
            await press(at('BT-4cee903121'));
            const there = () => many(`SELECT COUNT(*) FROM flash_deal_products WHERE flash_deal_id=1 AND product_id=${product}`);
            const put = there();
            await go('/admin/deal/add-product/1');
            await press(at('BT-c424bac8e1', `[data-id="${product}"]`));
            await pause(1200);

            return { put, takenOut: there() };
        });
        if (!many("SELECT COUNT(*) FROM stock_clearance_setups WHERE setup_by='admin'")) made('stock_clearance_setups', { setup_by: 'admin', user_id: 1, shop_id: 0, is_active: 1, discount_type: 'flat', discount_amount: 10, offer_active_time: 'always', show_in_homepage: 1, show_in_shop: 1, duration_start_date: day(-1), duration_end_date: day(20), ...now });
        for (const shop of [1, 2, 3]) if (!many(`SELECT COUNT(*) FROM stock_clearance_setups WHERE setup_by='vendor' AND user_id=${shop}`)) made('stock_clearance_setups', { setup_by: 'vendor', user_id: shop, shop_id: one(`SELECT id FROM shops WHERE seller_id=${shop}`), is_active: 1, discount_type: 'flat', discount_amount: 10, offer_active_time: 'always', show_in_homepage: 1, show_in_homepage_once: 1, show_in_shop: 1, duration_start_date: day(-1), duration_end_date: day(20), ...now });
        artisan('cache:clear');
        await switches('FM-976dc49bd2', 'the clearance of the house is stopped and begun again', '/admin/deal/clearance-sale', () => '', () => "SELECT is_active FROM stock_clearance_setups WHERE setup_by='admin'");
        await step('BT-2aa231d30c,BT-17801675e8', 'the tag turns to the rules of the clearance and back to its pieces', ['pieces', 'rules', 'pieces'], async () => {
            await go('/admin/deal/clearance-sale');
            const side = async () => (await isShown('.k-last__rules') ? 'rules' : '') + (await isShown('.k-last__pieces') ? 'pieces' : '');
            const found = [await side()];
            for (const id of ['BT-2aa231d30c', 'BT-17801675e8']) { await seen(id).click(); await pause(900); found.push(await side()); }

            return found;
        });
        for (const [id, words] of [['BT-56ff1d20e4', 'the eye on a stall'], ['BT-f0338c410e', 'the front of a stall']]) await leads(id, `${words} leads to the clearance of that shop`, '/admin/deal/clearance-sale/vendor-offers', '[href*="/vendors/view/2/"]', () => '/admin/vendors/view/2/clearance_sale', () => one('SELECT name FROM shops WHERE seller_id=2'));
        const [a, b, c] = [1, 2, 3].map((shop) => one(`SELECT id FROM shops WHERE seller_id=${shop}`));
        await step('BT-7b7afd49ac,BT-d15a726bea,BT-f74f7d3856,BT-18cb7aae65', 'shops are put in the line of the clearance, change places, leave it, and the line is kept', { in: [a, b, c], down: [b, a, c], up: [b, c, a], out: [b, c], kept: [b, c] }, async () => {
            await go('/admin/deal/clearance-sale/priority-setup');
            const sorting = page.locator('form.clearance-order [name=custom_sorting_status]');
            if (await sorting.count() && !await sorting.isChecked()) { await sorting.evaluate((element) => element.click()); await pause(500); }
            const line = () => page.locator('[data-k-queue-line] input').evaluateAll((all) => all.map((shop) => shop.value));
            const shop = (id) => `[data-k-shop]:has(input[value="${id}"])`;
            const use = async (id, which) => { await page.locator(`${shop(which)} [data-feature="${id}"]`).click(); await pause(300); };
            for (const there of await line()) await use('BT-18cb7aae65', there);
            const found = {};
            for (const id of [a, b, c]) await use('BT-7b7afd49ac', id);
            found.in = await line();
            await use('BT-d15a726bea', a);
            found.down = await line();
            await use('BT-f74f7d3856', c);
            found.up = await line();
            await use('BT-18cb7aae65', a);
            found.out = await line();
            await press(page.locator('form.clearance-order [type=submit]'));
            found.kept = JSON.parse(one("SELECT value FROM business_settings WHERE type='stock_clearance_vendor_priority'") || 'null')?.map(String) ?? rows("SELECT type,value FROM business_settings WHERE type LIKE '%clearance%'");

            return found;
        });
        rows("DELETE FROM business_settings WHERE type IN ('stock_clearance_vendor_priority','stock_clearance_product_list_priority')");
        rows('DELETE FROM stock_clearance_setups');
        rows(`DELETE FROM flash_deals WHERE id=${featured}`);
        artisan('cache:clear');
    },
    commerce: async () => {
        const gone = (ids, scenario, address, table, make, opener, kind) => removes(ids, scenario, address, table, make, async (id) => {
            await at(opener, `[data-bs-target="#${kind}-${id}-delete"]`).click();
            await page.locator(`#${kind}-${id}-delete`).waitFor({ state: 'visible' });
            await pause(400);
            await press(page.locator(`#${kind}-${id}-delete [type=submit]`));
        });
        const turned = (id, scenario, address, table, row) => step(id, scenario, ['0', '1'], async () => {
            const found = [];
            for (let turn = 0; turn < 2; turn++) {
                await go(address);
                await press(at(id, `:has([name=id][value="${row}"])`).locator('[type=submit]').first());
                found.push(one(`SELECT status FROM ${table} WHERE id=${row}`));
            }

            return found;
        });
        const campaigns = '/admin/commerce/campaigns';
        const campaign = copied('experience_campaigns', 1, { name: tick, status: 'draft', starts_at: 'DATE_ADD(NOW(), INTERVAL 40 DAY)', ends_at: 'DATE_ADD(NOW(), INTERVAL 50 DAY)', ...now });
        const menu = async (id) => { await go(campaigns); if (!await isShown(`[popovertarget="campaign-${id}-more"]`)) await go(`${campaigns}?searchValue=${encodeURIComponent(tick)}`); await page.locator(`[popovertarget="campaign-${id}-more"]`).click(); await pause(400); };
        await step('FM-7bd1c1b2fa', 'the state of a campaign is changed from its menu', 'scheduled', async () => {
            await menu(campaign);
            const form = at('FM-7bd1c1b2fa', `[id="campaign-${campaign}-scheduled"]`);
            await press(form.locator('button'));

            return one(`SELECT status FROM experience_campaigns WHERE id=${campaign}`);
        });
        await removes('BT-709f24ba0d,FM-ccd3bcb605', 'a campaign is deleted from its menu once that is confirmed', campaigns, 'experience_campaigns', () => campaign, async (id) => { await menu(id); await press(at('BT-709f24ba0d', `[data-id="campaign-${id}-delete"]`)); });
        const shown = one("SELECT id FROM experience_campaigns WHERE status='active' ORDER BY id DESC LIMIT 1") || 1;
        await step('BT-dab1e734f5', 'the coupons of a campaign open from its card', { itsPage: true, itsName: true }, async () => {
            await go(campaigns);
            const link = seen('BT-dab1e734f5');
            const id = (await link.getAttribute('href')).match(/campaigns\/(\d+)\//)[1];
            await Promise.all([page.waitForURL(new RegExp(`campaigns/${id}/coupons`), { waitUntil: 'load' }), link.click()]);

            return { itsPage: page.url().endsWith(`/campaigns/${id}/coupons`), itsName: (await page.locator('body').innerText()).includes(one(`SELECT name FROM experience_campaigns WHERE id=${id}`)) };
        });
        await step('BT-5a7c26a791,BT-16b33dfc92', 'a collection is given a condition and moves the featured products forward, and both are kept', { conditions: [0, 1], forward: [0, 1], kept: { rules: [['price', 5]], boosts: [['featured', 44]] } }, async () => {
            await go('/admin/commerce/collections');
            const lines = async (where) => page.locator(`${where} .k-rule`).count();
            const found = { conditions: [await lines('#cx-rules')], forward: [await lines('#cx-boosts')] };
            await seen('BT-5a7c26a791').click();
            await pause(400);
            found.conditions.push(await lines('#cx-rules'));
            await seen('BT-16b33dfc92').click();
            await pause(400);
            found.forward.push(await lines('#cx-boosts'));
            await page.fill('#cx-name', tick);
            await page.locator('#cx-rules [data-k-rule=field]').selectOption('price');
            await page.locator('#cx-rules [data-k-rule=value]').fill('5');
            await page.locator('#cx-boosts [data-k-lift=kind]').selectOption('featured');
            await page.locator('#cx-boosts [data-k-lift=weight]').fill('44');
            await press(page.locator('#cx-submit'));
            const [kept] = rows(`SELECT rules, merchandising FROM product_collections WHERE name='${tick}'`);
            const [rules, boosts] = [JSON.parse(kept?.rules || '[]'), JSON.parse(kept?.merchandising || '{}').boosts || []];

            return { ...found, kept: { rules: rules.map(({ field, value }) => [field, Number(value)]), boosts: boosts.map(({ kind, weight }) => [kind, Number(weight)]) } };
        });
        rows(`DELETE FROM product_collections WHERE name='${tick}'`);
        const [mine, another] = rows('SELECT brand_id id FROM products WHERE status=1 AND request_status=1 AND brand_id>0 GROUP BY brand_id HAVING COUNT(*)>3 ORDER BY brand_id LIMIT 2').map(({ id }) => id);
        const aCollection = (name, brand) => made('product_collections', { name, slug: `tick-${brand}-${Date.now()}`, status: 1, rules: JSON.stringify([{ field: 'brand', operator: 'in', value: [Number(brand)] }]), sort_by: 'newest', merchandising: '{}', ...now });
        const [collection, neighbour] = [aCollection(tick, mine), aCollection(`${tick} beside`, another)];
        artisan('cache:clear');
        await step('BT-bdfd9ed1c3', 'a pile that is touched lays out the products of its own collection in the place of those of the first', { before: 'another', after: 'its own', some: true, ofAnotherBrand: 0 }, async () => {
            await go('/admin/commerce/collections');
            const first = await page.locator('.cx-preview-result').getAttribute('data-k-first');
            const [pile, brand] = first === collection ? [neighbour, another] : [collection, mine];
            const its = one(`SELECT name FROM product_collections WHERE id=${pile}`);
            const whose = async () => (await textOf(page.locator('[data-k-fan-name]')) === its ? 'its own' : 'another');
            await page.locator('.cx-preview-result img').first().waitFor({ state: 'visible' });
            const before = await whose();
            await at('BT-bdfd9ed1c3', `[data-id="${pile}"]`).click();
            await pause(1500);
            const laid = await page.locator('.cx-preview-result li').evaluateAll((all) => all.map((card) => card.dataset.name));

            return { before, after: await whose(), some: laid.length > 1, ofAnotherBrand: laid.filter((name) => !many(`SELECT COUNT(*) FROM products WHERE brand_id=${brand} AND name='${name.replace(/'/g, "''")}'`)).length };
        });
        rows(`DELETE FROM product_collections WHERE id=${neighbour}`);
        await turned('FM-1331745e6c', 'a collection is turned off and on', '/admin/commerce/collections', 'product_collections', collection);
        await gone('BT-21ca2d1d7b,FM-6a5ac5d7df', 'a collection is deleted once its window says so', '/admin/commerce/collections', 'product_collections', () => collection, 'BT-21ca2d1d7b', 'collection');
        const segment = made('customer_segments', { name: tick, key: `tick-${Date.now()}`, status: 1, rules: '[]', ...now });
        await turned('FM-d77e86bd2f', 'a group of customers is turned off and on', '/admin/commerce/segments', 'customer_segments', segment);
        await gone('BT-fb6d5ee873,FM-2a62ee2ed6', 'a group of customers is deleted once its window says so', '/admin/commerce/segments', 'customer_segments', () => segment, 'BT-fb6d5ee873', 'segment');
        const trial = made('experience_experiments', { name: tick, key: `tick-${Date.now()}`, status: 'draft', page: 'home', section_uuid: one("SELECT uuid FROM theme_sections WHERE type='hero_banner' ORDER BY id LIMIT 1"), variants: '[{"key":"a","weight":50},{"key":"b","weight":50,"settings":{}}]', ...now });
        await step('FM-296018d7c5,BT-2db618fdd7', 'an experiment is started, and stopped from its window', ['running', 'stopped'], async () => {
            const state = () => one(`SELECT status FROM experience_experiments WHERE id=${trial}`);
            await go('/admin/commerce/experiments');
            await press(at('FM-296018d7c5', `:has([name=id][value="${trial}"])`).locator('[type=submit]').first());
            const found = [state()];
            await go('/admin/commerce/experiments');
            await at('BT-2db618fdd7', `[data-bs-target="#experiment-${trial}-stop"]`).click();
            await page.locator(`#experiment-${trial}-stop`).waitFor({ state: 'visible' });
            await pause(400);
            await press(page.locator(`#experiment-${trial}-stop [type=submit]`));

            return [...found, state()];
        });
        await gone('BT-1ab02477a5,FM-600b73d952', 'an experiment is deleted once its window says so', '/admin/commerce/experiments', 'experience_experiments', () => trial, 'BT-1ab02477a5', 'experiment');
        await step('BT-c39eee7d9e', 'a code is made up for a coupon', { anotherOne: true, long: true }, async () => {
            await go('/admin/coupon/add');
            const code = page.locator('input[name=code]').first();
            const before = await code.inputValue();
            if (!await code.isVisible()) await page.locator('[data-k-make]').locator('visible=true').first().click();
            await pause(500);
            await seen('BT-c39eee7d9e').click();
            await pause(400);

            const after = await code.inputValue();

            return { anotherOne: after !== before, long: /^[A-Z0-9]{6,}$/i.test(after) };
        });
        const [ours] = rows("SELECT id, code FROM coupons WHERE added_by='admin' ORDER BY id DESC LIMIT 1");
        await switches('FM-a1ce09f43a', 'a coupon is switched off and on again', `/admin/coupon/add?searchValue=${encodeURIComponent(ours.code)}`, () => `[id="coupon_status${ours.id}-form"]`, () => `SELECT status FROM coupons WHERE id=${ours.id}`);
        await step('BT-67513aa510', 'a coupon that ends soon opens in a window of its own', { before: false, after: true, itsCode: true }, async () => {
            await go('/admin/coupon/add');
            const before = await isShown('#quick-view');
            const id = await seen('BT-67513aa510').getAttribute('data-id');
            await pause(900);
            await page.locator(`[data-feature="BT-67513aa510"][data-id="${id}"] .k-ticket__name`).click();
            await page.locator('#quick-view-modal').waitFor({ state: 'visible' });
            await pause(500);

            return { before, after: await isShown('#quick-view'), itsCode: (await page.locator('#quick-view-modal').innerText()).includes(one(`SELECT code FROM coupons WHERE id=${id}`)) };
        });
    },
    customers: async () => {
        const [person] = rows("SELECT id, f_name, l_name, email FROM users WHERE id IN (SELECT customer_id FROM orders WHERE is_guest=0) AND f_name<>'walking' ORDER BY id DESC LIMIT 1");
        const listed = `/admin/customer/list?searchValue=${encodeURIComponent(person.email)}`;
        await aside('BT-f037650b08,SC-7f21a1beba', 'the eye of a customer lays them beside the list', listed, `[href$="/view/${person.id}"]`, () => [person.f_name, person.l_name]);
        await step('FL-35698dfd0c', 'the filter on the customers narrows them to the one who is blocked', { some: true, notBlocked: 0, him: true }, async () => {
            rows(`UPDATE users SET is_active=0 WHERE id=${person.id}`);
            await go('/admin/customer/list');
            await page.locator('[data-bs-target="#offcanvasCustomersFilter"]').locator('visible=true').first().click();
            await page.locator('#offcanvasCustomersFilter').waitFor({ state: 'visible' });
            await pause(400);
            await at('FL-35698dfd0c').locator('[name=is_active]').selectOption('0');
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), at('FL-35698dfd0c').locator('[type=submit]').first().click()]);
            const shopsOwn = await at('BT-f037650b08').evaluateAll((all) => all.map((link) => link.href.split('/').pop()));
            const found = { some: shopsOwn.length > 0, notBlocked: many(`SELECT COUNT(*) FROM users WHERE is_active=1 AND id IN (${shopsOwn.join(',')})`), him: await at('BT-f037650b08', `[href$="/view/${person.id}"]`).count() === 1 };
            rows(`UPDATE users SET is_active=1 WHERE id=${person.id}`);

            return found;
        });
        await copies('BT-e51448b240', 'the number of a movement of points is copied in full', '/admin/customer/loyalty/report', (copied) => `SELECT COUNT(*) FROM loyalty_point_transactions WHERE transaction_id='${copied}'`);
        await copies('BT-8d4bec8ab8', 'the number of a movement of a wallet is copied in full', '/admin/customer/wallet/report', (copied) => `SELECT COUNT(*) FROM wallet_transactions WHERE transaction_id='${copied}'`);
        for (const [address, table] of [['/admin/customer/loyalty/report', 'loyalty_point_transactions'], ['/admin/customer/wallet/report', 'wallet_transactions']]) {
            await step('FL-ea08e8ce8c', `the filter on ${address} leaves the movements of the kind that was chosen`, { some: true, onlyThatKind: true }, async () => {
                await go(address);
                const drawer = await at('FL-ea08e8ce8c').evaluate((form) => form.closest('.offcanvas').id);
                const kind = one(`SELECT transaction_type FROM ${table} GROUP BY transaction_type ORDER BY COUNT(*) LIMIT 1`);
                await page.locator(`[data-bs-target="#${drawer}"]`).locator('visible=true').first().click();
                await page.locator(`#${drawer}`).waitFor({ state: 'visible' });
                await pause(400);
                await at('FL-ea08e8ce8c').locator('[name=transaction_type]').selectOption(kind);
                await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), at('FL-ea08e8ce8c').locator('[type=submit]').first().click()]);
                const numbers = await page.locator('[data-k-copies]').evaluateAll((all) => all.map((button) => button.dataset.kCopies));

                return { some: numbers.length > 0, onlyThatKind: many(`SELECT COUNT(*) FROM ${table} WHERE transaction_type='${kind}' AND transaction_id IN ('${numbers.join("','")}')`) === numbers.length };
            });
        }
        await step('BT-00a82a115f', 'the wallets of one currency are seen at a time', { before: false, chosen: true, alone: 1 }, async () => {
            await go('/admin/customer/wallet/report');
            const tab = at('BT-00a82a115f').nth(2);
            const counter = await tab.getAttribute('aria-controls');
            const before = await isShown(`[id="${counter}"]`);
            await tab.click();
            await pause(500);

            return { before, chosen: await isShown(`[id="${counter}"]`), alone: await page.locator('.k-counter').locator('visible=true').count() };
        });
        const who = one('SELECT customer_id FROM shipping_addresses WHERE customer_id>0 AND is_guest=0 GROUP BY customer_id ORDER BY COUNT(*) DESC LIMIT 1');
        const theirs = one(`SELECT address FROM shipping_addresses WHERE customer_id=${who} AND is_guest=0 ORDER BY id DESC LIMIT 1`);
        for (const [id, words] of [['BT-0610a75f98', 'the button under the labels'], ['BT-c0525fe7cb', 'the label of an address']]) await opens(id, `${words} opens every address of the customer`, `/admin/customer/view/${who}`, { holds: async (drawer) => (await drawer.textContent()).includes(theirs) });
        const aBonus = (title) => made('add_fund_bonus_categories', { title, description: 'Tick', bonus_type: 'percentage', bonus_amount: 5, min_add_money_amount: 10, max_bonus_amount: 50, start_date_time: 'DATE_SUB(NOW(), INTERVAL 1 DAY)', end_date_time: 'DATE_ADD(NOW(), INTERVAL 20 DAY)', is_active: 1, ...now });
        const bonus = aBonus(tick);
        const setup = '/admin/customer/wallet/bonus-setup';
        await leads('BT-8229b9ec2f', 'the pencil on a bonus of the wallet leads to its page', setup, `[href$="/edit/${bonus}"]`, () => `${setup}/edit/${bonus}`, () => tick);
        await switches('FM-08a1d724da', 'a bonus of the wallet is switched off and on', setup, () => `[id="bonus-setup-${bonus}-form"]`, () => `SELECT is_active FROM add_fund_bonus_categories WHERE id=${bonus}`);
        await removes('BT-ddfaf50ba8,FM-7f4183cbe8', 'a bonus of the wallet is deleted once that is confirmed', setup, 'add_fund_bonus_categories', () => bonus, async (id) => press(at('BT-ddfaf50ba8', `[data-id="wallet-bonus-${id}"]`)));
    },
    orders: async () => {
        const orderPage = (id) => `/admin/orders/details/${id}`;
        const lines = (id) => rows(`SELECT id FROM order_details WHERE order_id=${id} ORDER BY id`).map((row) => row.id);
        const writtenRow = [];
        /** An order of the platform once more, with its lines, so that no order of the shop is touched. */
        const anOrder = (values, of = one("SELECT id FROM orders WHERE seller_is='admin' AND is_guest=0 AND order_type='default_type' AND payment_method='cash_on_delivery' ORDER BY id DESC LIMIT 1")) => {
            const id = copied('orders', of, { order_status: 'pending', payment_status: 'unpaid', edited_status: 0, ...now, ...values });
            for (const line of lines(of)) copied('order_details', line, { order_id: id, delivery_status: 'pending', refund_request: 0 });
            writtenRow.push(id);

            return id;
        };
        const state = (id, column = 'order_status') => one(`SELECT ${column} FROM orders WHERE id=${id}`);
        const about = (id) => rows(`SELECT u.f_name, u.phone, u.email FROM orders o JOIN users u ON u.id=o.customer_id WHERE o.id=${id}`)[0];
        const fresh = anOrder({});
        await step('BT-8f141b30df', 'the next step of an order is taken from its page', { before: 'pending', after: 'confirmed' }, async () => {
            const before = state(fresh);
            await go(orderPage(fresh));
            await press(seen('BT-8f141b30df'));

            return { before, after: state(fresh) };
        });
        await step('BT-28f546cbdd', 'an order is cancelled from its page', 'canceled', async () => {
            const id = anOrder({});
            await go(orderPage(id));
            await press(at('BT-28f546cbdd', '[data-k-status="canceled"]').first());

            return state(id);
        });
        await step('BT-13d01ef63c', 'where the products of an order cannot be changed any more the button says why', { opens: false, said: true }, async () => {
            await go(orderPage(anOrder({ order_status: 'delivered', payment_status: 'paid' })));
            const why = await seen('BT-13d01ef63c').getAttribute('data-k-tip');
            await seen('BT-13d01ef63c').hover();
            await pause(500);
            const said = await page.locator('.k-tip').first().innerText();
            await seen('BT-13d01ef63c').click({ force: true });
            await pause(500);

            return { opens: await isShown('#confirm-edit-order-modal'), said: why.length > 20 && said.includes(why) };
        });
        const person = about(fresh);
        await reaches('BT-373208bcdb', 'the number of the buyer stands under the handset of an order', () => orderPage(fresh), 'tel', '', () => person.phone.replace(/\s/g, ''));
        await reaches('BT-bfb30e969f', 'the address of the buyer stands under the letter of an order', () => orderPage(fresh), 'mailto', '', () => person.email);
        const theirs = one("SELECT id FROM orders WHERE seller_is='seller' AND order_type='default_type' ORDER BY id DESC LIMIT 1");
        await reaches('BT-63353c7ac7', 'the number of the shop stands under its handset beside its goods', () => orderPage(theirs), 'tel', '', () => one(`SELECT s.contact FROM shops s JOIN orders o ON o.seller_id=s.seller_id WHERE o.id=${theirs} AND s.author_type='vendor' LIMIT 1`).replace(/\s/g, ''));
        const middle = rows("SELECT id FROM orders WHERE order_type='default_type' ORDER BY id DESC LIMIT 60").at(-1).id;
        await leads('BT-78af80e54a', 'the arrow forward leads to the order after this one', orderPage(middle), '', () => orderPage(one(`SELECT MIN(id) FROM orders WHERE id>${middle}`)));
        await leads('BT-e938d9d0c8', 'the arrow back leads to the order before this one', orderPage(middle), '', () => orderPage(one(`SELECT MAX(id) FROM orders WHERE id<${middle}`)));
        const proven = anOrder({ order_status: 'delivered', payment_status: 'paid', verification_status: 1 });
        rows(`INSERT INTO order_status_histories (order_id,user_id,user_type,status,created_at,updated_at) VALUES (${proven},0,'admin','delivered',NOW(),NOW())`);
        made('order_delivery_verifications', { order_id: proven, image: JSON.stringify({ image_name: 'tick-proof.png', storage: 'public' }), ...now });
        for (const [id, wording] of [['BT-1ef7874ec9', 'the button over the order'], ['BT-d759985a5e', 'the row of photographs in its story']]) await opens(id, `${wording} opens the photographs the rider took at the door`, orderPage(proven), { holds: async (window) => await window.locator('img').count() === 1 });
        const noted = anOrder({ payment_method: 'offline_payment', payment_note: `${'a long note '.repeat(25)}the end of it` });
        made('offline_payments', { order_id: noted, payment_info: JSON.stringify({ method_id: 1, method_name: 'Test bank transfer', payment_by: 'Tick' }), ...now });
        await opens('BT-4842d2f3bc', 'a long note about the payment of an order is read in full', orderPage(noted), { holds: async (window) => (await window.textContent()).includes('the end of it') });
        await step('BT-4dad226870', 'a bank transfer that arrived is written down as paid', { before: 'unpaid', opened: true, after: 'paid' }, async () => {
            const before = state(noted, 'payment_status');
            await go(orderPage(noted));
            await seen('BT-4dad226870').click();
            const window = page.locator(`[id="markAsPaidModal-${noted}"]`);
            await window.waitFor({ state: 'visible' });
            await pause(400);
            const opened = await window.isVisible();
            await press(window.locator('.k-btn--primary').first());

            return { before, opened, after: state(noted, 'payment_status') };
        });
        const digital = anOrder({ order_status: 'confirmed', payment_status: 'paid' });
        const [sold] = lines(digital);
        const film = aProduct({ product_type: 'digital', digital_product_type: 'ready_after_sell' });
        rows(`UPDATE order_details SET seller_id=1, product_id=${film}, digital_file_after_sell=NULL WHERE id=${sold}`);
        await step('BT-56bcc3c413,FM-dfe9aa746c', 'the file of a digital product is laid down for the customer who bought it', { opened: true, before: null, kept: true }, async () => {
            const kept = () => one(`SELECT digital_file_after_sell FROM order_details WHERE id=${sold}`);
            const before = kept();
            await go(orderPage(digital));
            await seen('BT-56bcc3c413').click();
            const window = page.locator(`#fileUploadModal-${sold}`);
            await window.waitFor({ state: 'visible' });
            await pause(400);
            await at('FM-dfe9aa746c').locator('[name=digital_file_after_sell]').setInputFiles(aPhotograph(300));
            await pause(600);
            await press(at('FM-dfe9aa746c').locator('[type=submit]').first());

            return { opened: true, before, kept: Boolean(kept()) };
        });
        rows(`DELETE FROM products WHERE id=${film}`);
        const moved = anOrder({ order_status: 'confirmed' });
        await step('BT-5a6a6f9822,FM-9d8abe0c94', 'the address of an order is changed in its drawer, and the order keeps the new one', { opened: [false, true], name: tick }, async () => {
            await go(orderPage(moved));
            const drawer = await seen('BT-5a6a6f9822').getAttribute('data-bs-target');
            const opened = [await isShown(drawer)];
            await seen('BT-5a6a6f9822').click();
            await page.locator(drawer).waitFor({ state: 'visible' });
            await pause(500);
            opened.push(await isShown(drawer));
            const form = page.locator(`${drawer} form`);
            await form.locator('[name=name]').fill(tick);
            const kind = await form.locator('[name=address_type]').inputValue();
            await press(form.locator('[type=submit]'));

            return { opened, name: JSON.parse(state(moved, kind === 'billing' ? 'billing_address_data' : 'shipping_address_data')).contact_person_name };
        });
        const carried = anOrder({ order_status: 'processing', delivery_type: 'self_delivery' });
        await step('BT-72d1e62348,BT-d5e64f614a', 'a rider is chosen for an order among all of them', { opened: true, before: null, after: true }, async () => {
            const before = state(carried, 'delivery_man_id');
            await go(orderPage(carried));
            await seen('BT-72d1e62348').click();
            await page.locator('#k-riders').waitFor({ state: 'visible' });
            await pause(500);
            const rider = seen('BT-d5e64f614a', ':not([aria-current])');
            const who = await rider.getAttribute('data-k-rider');
            await press(rider);
            await pause(1500);

            return { opened: true, before, after: state(carried, 'delivery_man_id') === who };
        });
        await step('BT-bd96381a1a', 'what the rider of an order gets for it is kept', 7, async () => {
            if (!Number(state(carried, 'delivery_man_id'))) rows(`UPDATE orders SET delivery_man_id=${one('SELECT id FROM delivery_men WHERE seller_id=0 LIMIT 1')} WHERE id=${carried}`);
            await go(orderPage(carried));
            await page.locator('[name=deliveryman_charge]').fill('7');
            await press(seen('BT-bd96381a1a'));
            await pause(1200);

            return Number(state(carried, 'deliveryman_charge')) / Number(state(carried, 'currency_rate') || 1);
        });
        await step('BT-74e3eb6cfc,FM-184204826c', 'the company that carries an order and its number are kept', { delivery_type: 'third_party_delivery', delivery_service_name: tick, third_party_delivery_tracking_id: '778899' }, async () => {
            const id = anOrder({ order_status: 'processing', delivery_type: 'third_party_delivery' });
            await go(orderPage(id));
            await seen('BT-74e3eb6cfc').click();
            const form = at('FM-184204826c');
            await form.waitFor({ state: 'visible' });
            await pause(400);
            await form.locator('[name=delivery_service_name]').fill(tick);
            await form.locator('[name=third_party_delivery_tracking_id]').fill('778899');
            await press(form.locator('[type=submit]'));

            return rows(`SELECT delivery_type, delivery_service_name, third_party_delivery_tracking_id FROM orders WHERE id=${id}`)[0];
        });
        const several = one("SELECT o.id FROM orders o JOIN order_details d ON d.order_id=o.id WHERE o.seller_is='admin' AND o.is_guest=0 AND o.order_type='default_type' AND o.payment_method='cash_on_delivery' GROUP BY o.id HAVING COUNT(*)>1 ORDER BY o.id DESC LIMIT 1");
        const changed = anOrder({}, several);
        await step('BT-5f5ab8d3c8', 'a product is taken out of an order that is being changed', { fewer: 1, gone: 0 }, async () => {
            await go(orderPage(changed));
            await page.locator('[data-bs-target="#confirm-edit-order-modal"]').locator('visible=true').first().click();
            await page.locator('#confirm-edit-order').waitFor({ state: 'visible' });
            await pause(500);
            await page.click('#confirm-edit-order');
            await page.locator('#offcanvasEditProducts').waitFor({ state: 'visible' });
            await pause(900);
            const before = await at('BT-5f5ab8d3c8').count();
            const route = await seen('BT-5f5ab8d3c8').getAttribute('data-route');
            await seen('BT-5f5ab8d3c8').click();
            await yes();
            await pause(1500);

            return { fewer: before - await at('BT-5f5ab8d3c8').count(), gone: await at('BT-5f5ab8d3c8', `[data-route="${route}"]`).count() };
        });
        const owed = anOrder({ edited_status: 1, edit_return_amount: 5, payment_status: 'paid', payment_method: 'paytabs', order_status: 'confirmed' });
        made('order_edit_histories', { u_id: `tick-${owed}`, order_id: owed, edit_by: 'admin', edited_user_id: 1, order_amount: 50, order_return_amount: 5, order_return_payment_status: 'pending', ...now });
        const second = anOrder({ edited_status: 1, edit_return_amount: 5, payment_status: 'paid', payment_method: 'paytabs', order_status: 'confirmed' });
        made('order_edit_histories', { u_id: `tick-${second}`, order_id: second, edit_by: 'admin', edited_user_id: 1, order_amount: 50, order_return_amount: 5, order_return_payment_status: 'pending', ...now });
        const givesBack = async (button, id) => {
            await button.click();
            const window = page.locator(`[id="returnDueAmountModal-${id}"]`).locator('visible=true');
            await window.waitFor({ state: 'visible' });
            await pause(500);
            await window.locator('[name=order_return_payment_note]').fill(tick);
            await press(window.locator('[type=submit]'));

            return { owed: Number(state(id, 'edit_return_amount')), note: one(`SELECT order_return_payment_note FROM order_edit_histories WHERE order_id=${id}`) };
        };
        const over = { owed: 0, note: tick };
        await step('BT-fba1ef2512', 'what a changed order left over is written down as given back, from its page', over, async () => { await go(orderPage(owed)); return givesBack(seen('BT-fba1ef2512'), owed); });
        const listOf = (id) => `/admin/orders/list/all?searchValue=${id}`;
        const beside = async (id) => {
            await go(listOf(id));
            await at('BT-4b0df82027', `[href$="/details/${id}"]`).first().click();
            await page.locator('#k-side .k-glance').first().waitFor({ state: 'visible' });
            await pause(500);
        };
        await step('BT-ddd029c8b5', 'what a changed order left over is written down as given back, beside the list', over, async () => { await beside(second); return givesBack(at('BT-ddd029c8b5').first(), second); });
        const readOrder = anOrder({});
        await aside('BT-4b0df82027,SC-470b6ae5b4', 'the eye of an order lays it beside the list', listOf(readOrder), `[href$="/details/${readOrder}"]`, () => [about(readOrder).f_name, about(readOrder).phone]);
        await step('BT-24b5649968,SC-acc44d234b', 'an order takes its next step beside the list, and the list says so without being read again', { before: 'pending', after: 'confirmed', theListSaysAnother: true }, async () => {
            await beside(readOrder);
            const word = () => page.locator(`[data-k-side-name="${readOrder}"] [data-k-state]`).first().innerText();
            const [before, said] = [state(readOrder), await word()];
            const button = page.locator('#k-side').locator('[data-feature="BT-24b5649968"]');
            await button.click();
            await pause(500);
            if (state(readOrder) === before) await button.click();
            await pause(3500);

            return { before, after: state(readOrder), theListSaysAnother: said !== await word() };
        });
        await step('EX-a90ba03f4b', 'the invoice of an order is brought from beside the list', { kind: 'pdf', holds: true }, async () => {
            await beside(readOrder);
            const address = await at('EX-a90ba03f4b').first().getAttribute('href');
            const [file] = await Promise.all([page.context().waitForEvent('response', { predicate: (answer) => answer.url() === address, timeout: 60000 }), at('EX-a90ba03f4b').first().click()]);
            const body = await (await page.request.get(address)).body();
            for (const other of page.context().pages()) if (other !== page) await other.close();

            return { kind: file.ok() && body.subarray(0, 4).toString() === '%PDF' ? 'pdf' : 'other', holds: wordsOf(body).includes(readOrder) };
        });
        await brings('EX-ef3eb455e2', 'the invoice of a delivered order is brought from its page', orderPage(one("SELECT MAX(id) FROM orders WHERE order_status='delivered' AND order_type='default_type'")), '', 'pdf', () => one("SELECT MAX(id) FROM orders WHERE order_status='delivered' AND order_type='default_type'"));
        for (const id of writtenRow) for (const [table, column] of [['order_details', 'order_id'], ['order_edit_histories', 'order_id'], ['order_status_histories', 'order_id'], ['offline_payments', 'order_id'], ['order_delivery_verifications', 'order_id'], ['orders', 'id']]) rows(`DELETE FROM ${table} WHERE ${column}=${id}`);
    },
    refunds: async () => {
        const base = one("SELECT r.id FROM refund_requests r JOIN orders o ON o.id=r.order_id WHERE r.status='pending' AND o.seller_is='seller' AND o.is_guest=0 AND o.order_type='default_type' ORDER BY r.id DESC LIMIT 1");
        const requests = [];
        const aRequest = (values = {}) => { const id = copied('refund_requests', base, { ...now, ...values }); requests.push(id); return id; };
        const state = (id, column = 'status') => one(`SELECT ${column} FROM refund_requests WHERE id=${id}`);
        const its = (id) => `/admin/refund-section/refund/details/${id}`;
        const decides = (ids, scenario, address, id, more, end, fill) => step(ids, scenario, { before: 'pending', after: end }, async () => {
            const before = state(id);
            await go(address);
            const button = seen(ids.split(',')[0], more);
            const target = await button.getAttribute('data-bs-target');
            await button.click();
            await page.locator(target).waitFor({ state: 'visible' });
            await pause(500);
            await fill(page.locator(target));
            await press(page.locator(target).locator('.form-submit'));
            await pause(1200);

            return { before, after: state(id) };
        });
        const [firstRequest, two] = [aRequest(), aRequest()];
        await decides('BT-81a93250c1,BT-b337356996', 'a request for money back is accepted from its page', its(firstRequest), firstRequest, '', 'approved', (window) => window.locator('[name=approved_note]').fill(tick));
        await decides('BT-fb732171b5,BT-d2327984bf', 'a request for money back is turned down from its page', its(two), two, '', 'rejected', (window) => window.locator('[name=rejected_note]').fill(tick));
        const paysBack = async (window) => { await window.locator('[name=payment_info]').fill(tick); await window.locator('[name=approved_note]').fill(tick); };
        const [ours, theirs] = ['admin', 'seller'].map((who) => one(`SELECT r.id FROM refund_requests r JOIN orders o ON o.id=r.order_id WHERE r.status='pending' AND o.seller_is='${who}' AND o.is_guest=0 AND r.id<>${base} AND NOT EXISTS (SELECT 1 FROM order_details_rewards w WHERE w.order_details_id=r.order_details_id) AND r.id NOT IN (${requests.join(',')}) ORDER BY r.id DESC LIMIT 1`));
        const listOf = (id) => `/admin/refund-section/refund/list/pending?searchValue=${state(id, 'order_id')}`;
        await decides('BT-6c020762ee,BT-be93236c7c', 'the money of a request is given back from its page', its(ours), ours, '', 'refunded', paysBack);
        await decides('BT-8a3a05b402', 'the money of a request is given back from the list', listOf(theirs), theirs, `[data-bs-target="#refundModal-${theirs}"]`, 'refunded', paysBack);
        const shown = aRequest({ images: JSON.stringify([{ image_name: 'tick.png', storage: 'public' }]) });
        const [person] = rows(`SELECT u.phone, u.email, u.f_name, s.phone shopPhone, s.email shopEmail, d.price FROM refund_requests r JOIN users u ON u.id=r.customer_id JOIN orders o ON o.id=r.order_id JOIN sellers s ON s.id=o.seller_id JOIN order_details d ON d.id=r.order_details_id WHERE r.id=${shown}`);
        await leads('BT-08f4cb6187', 'the arrow over a request leads back to the requests of its state', its(shown), '', () => '/admin/refund-section/refund/list/pending');
        await reaches('BT-ad522c7330', 'the number of who asks for the money stands under the handset', () => its(shown), 'tel', '', () => person.phone.replace(/\s/g, ''));
        await reaches('BT-1fcaa5d4da', 'the address of who asks for the money stands under the letter', () => its(shown), 'mailto', '', () => person.email);
        await reaches('BT-a6a5966840', 'the number of the shop stands beside the request', () => its(shown), 'tel', '', () => person.shopPhone.replace(/\s/g, ''));
        await reaches('BT-938c7c4aea', 'the address of the shop stands beside the request', () => its(shown), 'mailto', '', () => person.shopEmail);
        await opens('BT-2d47922fde', 'a photograph of the customer is seen at its full size', () => its(shown), { holds: async (window) => await window.locator('img').count() >= 1 });
        await aside('BT-8e28ed7bd0,SC-9a04002fe4', 'the eye of a request lays it beside the list', listOf(shown), `[href$="/details/${shown}"]`, () => [person.f_name]);
        rows(`DELETE FROM refund_requests WHERE id IN (${requests.join(',')})`);
        rows(`DELETE FROM refund_statuses WHERE refund_request_id IN (${requests.join(',')})`);
    },
    reviews: async () => {
        const list = '/admin/reviews/list';
        const [voice] = rows("SELECT r.id, r.comment, p.id product, p.name FROM reviews r JOIN products p ON p.id=r.product_id JOIN users u ON u.id=r.customer_id WHERE p.added_by='admin' AND r.id NOT IN (SELECT review_id FROM review_replies) AND r.comment<>'' ORDER BY r.id DESC LIMIT 1");
        const found = `${list}?product_id=${voice.product}`;
        rows(`UPDATE reviews SET attachment='${JSON.stringify([{ file_name: 'tick.png', storage: 'public' }])}' WHERE id=${voice.id}`);
        await step('BT-722c023839', 'a picture of a review is seen at its full size over the page', { before: false, after: true }, async () => {
            await go(found);
            const before = await isShown('#lightbox, .lightbox, .k-gallery');
            await at('BT-722c023839', `[data-lightbox="review-gallery${voice.id}"]`).first().click();
            await pause(1500);

            return { before, after: page.url().includes('/admin/reviews/list') && await isShown('#lightbox, .lightbox, .k-gallery') };
        });
        rows(`UPDATE reviews SET attachment='[]' WHERE id=${voice.id}`);
        await opens('BT-b5305d5b3b', 'a review is read in full in its window', found, { more: `[data-bs-target="#review-view-for-${voice.id}"]`, holds: async (window) => (await window.textContent()).includes(voice.comment.trim().slice(0, 60)) });
        await step('BT-df24e12ac1,FM-e62849d37b', 'the shop answers a review under it', { before: 0, open: [false, true], after: 1 }, async () => {
            const answers = () => many(`SELECT COUNT(*) FROM review_replies WHERE review_id=${voice.id} AND reply_text='${tick}'`);
            const before = answers();
            await go(found);
            const place = `#review-update-for-${voice.id}`;
            const open = [await isShown(place)];
            await at('BT-df24e12ac1', `[data-bs-target="${place}"]`).click();
            await pause(700);
            open.push(await isShown(place));
            await page.locator(`${place} [name=reply_text]`).fill(tick);
            await press(page.locator(`${place} [type=submit]`));

            return { before, open, after: answers() };
        });
        rows(`DELETE FROM review_replies WHERE reply_text='${tick}'`);
        await switches('FM-705f703806', 'a review is hidden from the shop and shown again', found, () => `[id="reviews-status${voice.id}-form"]`, () => `SELECT status FROM reviews WHERE id=${voice.id}`);
        const picks = (ids, scenario, button, pick, name, question) => step(ids, scenario, { opened: true, some: true, onlyTheirs: 0 }, async () => {
            await go(list);
            await page.locator('[data-bs-target="#reviewFilterOffcanvas"]').locator('visible=true').first().click();
            await page.locator('#reviewFilterOffcanvas').waitFor({ state: 'visible' });
            await pause(500);
            await seen(button).click();
            const choice = page.locator(pick).locator('visible=true').nth(1);
            await choice.waitFor({ state: 'visible' });
            await choice.click();
            await pause(400);
            const chosen = await page.locator(`#reviewFilterOffcanvas [name=${name}]`).inputValue();
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('#reviewFilterOffcanvas [type=submit]').click()]);
            const listedIds = await page.locator('[data-feature="BT-b5305d5b3b"]').evaluateAll((all) => all.map((button) => button.dataset.bsTarget.split('-').pop()));

            return { opened: true, some: chosen !== '' && listedIds.length > 0, onlyTheirs: listedIds.length ? many(`SELECT COUNT(*) FROM reviews r JOIN products p ON p.id=r.product_id WHERE r.id IN (${listedIds.join(',')}) AND NOT (${question(chosen)})`) : 0 };
        });
        await picks('BT-3835625dcb', 'the reviews of one product are chosen from the drawer', 'BT-3835625dcb', '.select-product-item', 'product_id', (id) => `r.product_id=${id}`);
        await picks('BT-18d0d11823,BT-ef0df4257c', 'the reviews of one shop are chosen from the drawer', 'BT-18d0d11823', '.select-vendor-item', 'vendor_id', (id) => (Number(id) ? `p.added_by='seller' AND p.user_id=${id}` : "p.added_by='admin'"));
    },
    till: async () => {
        await page.context().addInitScript(() => {
            window.print = () => { (window.top.papers ||= []).push(document.body.innerText); };
            const does = Document.prototype.execCommand;
            Document.prototype.execCommand = function (word, ...more) { return word === 'print' ? window.print() ?? true : does.call(this, word, ...more); };
        });
        const till = '/admin/pos';
        const papers = () => page.evaluate(() => window.papers || []);
        const [{ name }] = rows("SELECT name FROM products WHERE added_by='admin' AND storefront_country='SA' AND status=1 AND request_status=1 AND product_type='physical' AND current_stock>20 ORDER BY id LIMIT 1");
        const shelf = `${till}?searchValue=${encodeURIComponent(name)}`;
        const put = async () => {
            for (let place = 0; place < 8; place++) {
                await page.locator('.action-select-product').nth(place).click();
                await page.waitForSelector('#quick-view.show .quick-view-modal-add-cart-button');
                await pause(600);
                const canBeSold = await page.locator('#quick-view.show .cart-qty-field-plus').isVisible();
                if (canBeSold) { await page.locator('#quick-view .quick-view-modal-add-cart-button').click(); await pause(1800); }
                if (await isShown('#quick-view.show')) await page.locator('#quick-view.show [data-bs-dismiss]').first().click();
                await pause(500);
                if (canBeSold) return;
            }
        };
        await opens('BT-5fe93efda5', 'the help of the till opens and lists its keys', till, { holds: async (window) => (await window.textContent()).match(/Alt/g)?.length > 5 });
        await step('BT-c93135f672,BT-c5a24de8c1', 'the sale is written on a customer who is known, and on nobody again', { known: true, nobody: true }, async () => {
            await go(shelf);
            const choose = async (id, more) => {
                await page.locator('.k-whom .custom_dropdown_toggle').first().click();
                await pause(400);
                await at(id, more).first().scrollIntoViewIfNeeded().catch(() => {});
                await at(id, more).first().click();
                await pause(1800);

                return textOf(page.locator('.admin-pos-customer-info'));
            };
            const who = await at('BT-c5a24de8c1').first().getAttribute('data-id');
            const [person] = rows(`SELECT f_name, phone FROM users WHERE id=${who}`);
            const known = (await choose('BT-c5a24de8c1', `[data-id="${who}"]`)).includes(person.f_name);

            return { known, nobody: !(await choose('BT-c93135f672', '')).includes(person.phone) };
        });
        await go(`${till}/clear-cart-ids`);
        await go(shelf);
        await put();
        await step('BT-d0ab0796b5', 'on a phone the edge of the receipt pulls it up and lets it down', [false, true, false], async () => {
            await page.setViewportSize({ width: 390, height: 844 });
            await go(shelf);
            const edge = seen('BT-d0ab0796b5');
            const isUp = async () => await edge.getAttribute('aria-expanded') === 'true' && await page.locator('.k-till__roll').evaluate((element) => element.getBoundingClientRect().top < innerHeight - 100);
            const found = [await isUp()];
            for (let turn = 0; turn < 2; turn++) { await edge.click(); await pause(900); found.push(await isUp()); }

            return found;
        });
        await page.setViewportSize({ width: 1440, height: 900 });
        await step('BT-ad843abbeb', 'a new sale leaves the one before it held and begins empty', { held: 1, lines: [1, 0] }, async () => {
            await go(shelf);
            const held = async () => Number((await page.locator('.total_hold_orders').first().textContent()).trim());
            const lines = async () => page.locator('.product-qty').count();
            const before = [await held(), await lines()];
            await seen('BT-ad843abbeb').click();
            await yes();
            await pause(1200);

            return { held: await held() - before[0], lines: [before[1], await lines()] };
        });
        await step('BT-2fcb78a212', 'the receipt of a sale that was just made goes to the printer', { sold: 1, papers: 1, itsNumber: true }, async () => {
            const sales = () => many("SELECT COUNT(*) FROM orders WHERE order_type='POS'");
            const before = sales();
            await go(`${till}/clear-cart-ids`);
            await go(shelf);
            await put();
            const asksForMoney = page.locator('[name="paid_amount"], .pos-paid-amount-element').locator('visible=true').first();
            if (await asksForMoney.count() && !await asksForMoney.isDisabled()) await asksForMoney.fill('100000').catch(() => {});
            await page.keyboard.press('Alt+KeyO');
            await page.locator('.swal2-confirm').waitFor({ state: 'visible' });
            await Promise.all([page.waitForNavigation().catch(() => {}), page.locator('.swal2-confirm').click()]);
            await seen('BT-2fcb78a212').waitFor({ state: 'visible' });
            await pause(800);
            await seen('BT-2fcb78a212').click();
            await pause(2500);
            const given = await papers();

            return { sold: sales() - before, papers: given.length, itsNumber: given.join(' ').includes(one("SELECT MAX(id) FROM orders WHERE order_type='POS'")) };
        });
        const sale = one("SELECT id FROM orders WHERE order_type='POS' AND seller_is='admin' ORDER BY id DESC LIMIT 1 OFFSET 2");
        const beside = (compare, order) => `/admin/orders/details/${one(`SELECT ${order}(id) FROM orders WHERE id${compare}${sale}`)}`;
        await leads('BT-8477de3fd2', 'the arrow forward leads to the sale after this one', `/admin/orders/details/${sale}`, '', () => beside('>', 'MIN'));
        await leads('BT-e891ffe846', 'the arrow back leads to the sale before this one', `/admin/orders/details/${sale}`, '', () => beside('<', 'MAX'));
        await step('BT-e272dd16fa', 'the receipt of an old sale goes to the printer', { papers: 1, itsNumber: true }, async () => {
            await go(`/admin/orders/details/${sale}`);
            await seen('BT-e272dd16fa').click();
            await pause(2500);
            const given = await papers();

            return { papers: given.length, itsNumber: given.join(' ').includes(sale) };
        });
        const buyer = one("SELECT id FROM users WHERE email NOT LIKE '%walking%' AND is_active=1 ORDER BY id DESC LIMIT 1");
        const again = copied('orders', sale, { order_status: 'pending', payment_status: 'paid', customer_id: buyer, is_guest: 0, ...now });
        for (const { id } of rows(`SELECT id FROM order_details WHERE order_id=${sale}`)) copied('order_details', id, { order_id: again, delivery_status: 'pending' });
        await step('BT-97a39f5ce3', 'a sale at the till takes its next step from its page', { before: 'pending', after: 'confirmed' }, async () => {
            const state = () => one(`SELECT order_status FROM orders WHERE id=${again}`);
            const before = state();
            await go(`/admin/orders/details/${again}`);
            await press(seen('BT-97a39f5ce3'));

            return { before, after: state() };
        });
        const sold = one(`SELECT MIN(id) FROM order_details WHERE order_id=${again}`);
        const goods = JSON.parse(one(`SELECT product_details FROM order_details WHERE id=${sold}`));
        rows(`UPDATE order_details SET seller_id=1, product_details='${JSON.stringify({ ...goods, product_type: 'digital', digital_product_type: 'ready_after_sell', added_by: 'admin' }).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}' WHERE id=${sold}`);
        await step('BT-99ded430ab', 'the file of a digital product sold at the till is laid down for its buyer', { before: null, kept: true }, async () => {
            const kept = () => one(`SELECT digital_file_after_sell FROM order_details WHERE id=${sold}`);
            const before = kept();
            await go(`/admin/orders/details/${again}`);
            await seen('BT-99ded430ab').click();
            const window = page.locator(`#fileUploadModal-${sold}`);
            await window.waitFor({ state: 'visible' });
            await pause(400);
            await window.locator('[name=digital_file_after_sell]').setInputFiles(aPhotograph(300));
            await pause(600);
            await press(window.locator('[type=submit]').first());

            return { before, kept: Boolean(kept()) };
        });
        for (const [table, column] of [['order_details', 'order_id'], ['order_status_histories', 'order_id'], ['orders', 'id']]) rows(`DELETE FROM ${table} WHERE ${column}=${again}`);
    },
    products: async () => {
        const list = '/admin/products/list/in-house';
        const byName = (address) => `${address}${address.includes('?') ? '&' : '?'}searchValue=${encodeURIComponent(tick)}`;
        const its = (id, column) => one(`SELECT ${column} FROM products WHERE id=${id}`);
        const takesAway = (ids, scenario, address, values, of) => removes(ids, scenario, byName(address), 'products', () => aProduct(values, of), async (id) => press(at(ids.split(',')[0], `[data-id="product-${id}"]`)));
        await takesAway('BT-0a3822f429,FM-52e620c6f5', 'a product is deleted from its list once that is confirmed', list, {});
        const ofAShop = "added_by='seller' AND product_type='physical' AND status=1";
        await takesAway('BT-0d181ea97b,FM-c182c70afb', 'a product that waits for a yes is deleted once that is confirmed', '/admin/products/list/vendor?request_status=0', { request_status: 0 }, ofAShop);
        await takesAway('BT-888894620f,FM-69632eb706', 'a product that ran low is deleted from the list of those once that is confirmed', '/admin/products/stock-limit-list/in_house', { current_stock: 1, variation: '[]' });
        const product = aProduct();
        await switches('FM-bee12f2ff9', 'a product is taken out of the shop and put in again', byName(list), () => `[id="product-status${product}-form"]`, () => `SELECT status FROM products WHERE id=${product}`);
        await step('SC-a6798a9d7b', 'the eye of a product lays it beside the list', { before: false, after: true, name: true, sameList: true }, async () => {
            await go(byName(list));
            const before = await isShown('#k-side .k-glance');
            await page.locator(`[data-k-row="${product}"] td`).nth(2).click({ position: { x: 4, y: 4 } });
            await page.locator('#k-side .k-glance').first().waitFor({ state: 'visible' });
            await pause(500);

            return { before, after: await isShown('#k-side .k-glance'), name: (await page.locator('#k-side').textContent()).includes(tick), sameList: page.url().endsWith(byName(list)) };
        });
        const low = aProduct({ current_stock: 1, variation: '[]' });
        await step('BT-7473ace5d3,BT-752cd116a7', 'what is left of a product is counted up and down in place, and kept', { steps: ['1', '3', '2'], kept: '2' }, async () => {
            await go(byName('/admin/products/stock-limit-list/in_house'));
            const tally = page.locator(`[data-k-tally]:has(input[name=product_id][value="${low}"])`);
            const field = tally.locator('[name=current_stock]');
            const found = [await field.inputValue()];
            await tally.locator('[data-feature="BT-7473ace5d3"]').click({ clickCount: 2, delay: 40 });
            found.push(await field.inputValue());
            await tally.locator('[data-feature="BT-752cd116a7"]').click();
            found.push(await field.inputValue());
            await press(tally.locator('[type=submit]').first());

            return { steps: found, kept: its(low, 'current_stock') };
        });
        rows(`DELETE FROM products WHERE id=${low}`);
        const asked = aProduct({ is_shipping_cost_updated: 0, shipping_cost: 5, temp_shipping_cost: 9 }, ofAShop);
        for (const [id, wording, end] of [['BT-c7237adf20', 'refused', { is_shipping_cost_updated: '2', cost: 5 }], ['BT-078dfc0048', 'granted', { is_shipping_cost_updated: '1', cost: 9 }]]) {
            await step(id, `the cost of sending a shop asks for is ${wording}`, end, async () => {
                rows(`UPDATE products SET is_shipping_cost_updated=0 WHERE id=${asked}`);
                artisan('cache:clear');
                await go(byName('/admin/products/updated-product-list/seller'));
                await press(at(id, `[data-id="${asked}"]`));
                await pause(1500);

                return { is_shipping_cost_updated: its(asked, 'is_shipping_cost_updated'), cost: Number(its(asked, 'shipping_cost')) };
            });
        }
        rows(`UPDATE products SET request_status=0, status=0 WHERE id=${asked}`);
        await step('FM-c300e2de57', 'a product of a shop is refused with the reason the shop reads', { request_status: '2', denied_note: tick }, async () => {
            await go(`/admin/products/view/vendor/${asked}`);
            await page.locator('[data-bs-target="#publishNoteModal"]').locator('visible=true').first().click();
            await at('FM-c300e2de57').waitFor({ state: 'visible' });
            await pause(400);
            await at('FM-c300e2de57').locator('[name=denied_note]').fill(tick);
            await press(page.locator('#publishNoteModal').locator('[type=submit], .form-submit, .k-btn--danger, .k-btn--primary').locator('visible=true').last());

            return rows(`SELECT request_status, denied_note FROM products WHERE id=${asked}`)[0];
        });
        rows(`DELETE FROM products WHERE id=${asked}`);
        const someone = one("SELECT id FROM users WHERE is_active=1 ORDER BY id DESC LIMIT 1");
        const kinds = JSON.parse(its(product, 'variation'));
        const wanted = made('restock_products', { product_id: product, variant: kinds[0].type, ...now });
        made('restock_product_customers', { restock_product_id: wanted, customer_id: someone, variant: kinds[0].type, ...now });
        await step('BT-a6b7d38b0a,BT-9fd2dd9d30,BT-2a431a643e', 'the kinds of a product customers wait for are counted anew in the window', { steps: [0, 2, 1], sum: true, kept: Number(kinds[0].qty) + 1 }, async () => {
            await go(byName('/admin/products/request-restock-list'));
            await at('BT-a6b7d38b0a', `[id="${product}"]`).click();
            await page.locator('#update-stock [data-k-by]').first().waitFor({ state: 'visible' });
            await pause(600);
            const field = page.locator(`#update-stock [name="qty_${kinds[0].type}"]`);
            const was = Number(await field.inputValue());
            const total = async () => Number(await page.locator('#update-stock [name=current_stock]').inputValue());
            const before = await total();
            const line = page.locator(`#update-stock .k-tally__box:has([name="qty_${kinds[0].type}"])`);
            const found = [0];
            for (const [id, times] of [['BT-9fd2dd9d30', 2], ['BT-2a431a643e', 1]]) { for (let turn = 0; turn < times; turn++) await line.locator(`[data-feature="${id}"]`).click(); found.push(Number(await field.inputValue()) - was); }
            const sum = await total() - before === 1;
            await press(page.locator('#update-stock [type=submit]').first());
            await pause(800);

            return { steps: found, sum, kept: Number(JSON.parse(its(product, 'variation')).find((kind) => kind.type === kinds[0].type).qty) };
        });
        await removes('BT-fc041a41ac', 'a wish for a product is taken off the list of those', byName('/admin/products/request-restock-list'), 'restock_products', () => made('restock_products', { product_id: product, variant: kinds[1]?.type ?? '', ...now }), async (id) => press(at('BT-fc041a41ac', `[data-id="product-${id}"]`)));
        rows(`DELETE FROM restock_products WHERE product_id=${product}`);
        rows(`DELETE FROM restock_product_customers WHERE customer_id=${someone} AND variant='${kinds[0].type}'`);
        // The file of a product.
        const file = `/admin/products/view/in-house/${product}`;
        await lit('BT-42a891378b', 'the photograph of a product opens at its full size', file);
        await step('BT-4eb2578f33', 'another photograph is turned to the front of the niche', { first: '0', then: '1', alone: 1 }, async () => {
            await go(file);
            const front = () => page.locator('[data-k-photograph]').locator('visible=true').first().getAttribute('data-k-photograph');
            const first = await front();
            await at('BT-4eb2578f33', '[data-k-show="1"]').click();
            await pause(400);

            return { first, then: await front(), alone: await page.locator('[data-k-photograph]').locator('visible=true').count() };
        });
        await opens('BT-5303799d69', 'everything written about a product is read in its drawer', file, { holds: async (drawer) => (await drawer.textContent()).includes(tick) });
        await step('TB-e7e6346f00', 'what is written about a product is read in one language at a time', { tongues: 2, eachAlone: true }, async () => {
            await go(file);
            await seen('BT-5303799d69').click();
            await page.locator('#offcanvasProductDetails').waitFor({ state: 'visible' });
            await pause(500);
            const targets = await at('TB-e7e6346f00').evaluateAll((all) => all.map((tab) => tab.dataset.targetTab));
            let eachAlone = true;
            for (const mine of [...targets].reverse()) {
                await at('TB-e7e6346f00', `[data-target-tab="${mine}"]`).click();
                await pause(500);
                for (const other of targets) if (await isShown(other) !== (other === mine)) eachAlone = false;
            }

            return { tongues: targets.length, eachAlone };
        });
        await opens('BT-f565738b54', 'the photographs of a product open to be changed', file, { holds: async (drawer) => await drawer.locator('img').count() > 2 });
        await step('BT-2b688c991e', 'the first photograph of a product is put in the place of another', { asked: true, changed: true }, async () => {
            await go(file);
            await seen('BT-f565738b54').click();
            await page.locator('#offcanvasEditImages').waitFor({ state: 'visible' });
            await pause(600);
            const place = page.locator('#offcanvasEditImages .upload-file').first();
            await place.hover();
            const [chooser] = await Promise.all([page.waitForEvent('filechooser'), seen('BT-2b688c991e').click({ force: true })]);
            await chooser.setFiles(aPhotograph(500));
            await pause(800);
            await press(page.locator('#offcanvasEditImages [type=submit]').first());
            await pause(1200);

            return { asked: true, changed: its(product, 'thumbnail') !== 'tick-0.png' };
        });
        const paper = aProduct({ product_type: 'digital', digital_product_type: 'ready_product', variation: '[]', digital_product_file_types: '["Audio"]', digital_product_extensions: '{"Audio":["mp3"]}', preview_file: 'tick-sample.pdf', preview_file_storage_type: 'public' });
        const songRow = made('digital_product_variations', { product_id: paper, variant_key: 'Audio-mp3', sku: 'tick', price: 5, file: 'tick-song.mp3', ...now });
        fs.mkdirSync(path.join(FILES, 'product/digital-product'), { recursive: true });
        fs.writeFileSync(path.join(FILES, 'product/digital-product/tick-song.mp3'), `the song of ${tick}`);
        await step('BT-5c105b1c79', 'the file of a digital product is brought from its page', `the song of ${tick}`, async () => {
            await go(`/admin/products/view/in-house/${paper}`);
            const [brought] = await Promise.all([page.waitForEvent('download'), seen('BT-5c105b1c79').click()]);

            return fs.readFileSync(await brought.path(), 'utf8');
        });
        fs.unlinkSync(path.join(FILES, 'product/digital-product/tick-song.mp3'));
        fs.mkdirSync(path.join(FILES, 'product/preview'), { recursive: true });
        fs.writeFileSync(path.join(FILES, 'product/preview/tick-sample.pdf'), tick);
        await step('BT-a16e71d241', 'the sample of a digital product is taken off it', { before: 'tick-sample.pdf', after: null }, async () => {
            const before = its(paper, 'preview_file');
            await go(`/admin/products/update/${paper}`);
            await press(seen('BT-a16e71d241'));
            await pause(1500);

            return { before, after: its(paper, 'preview_file') };
        });
        rows(`DELETE FROM digital_product_variations WHERE id=${songRow}`);
        rows(`DELETE FROM products WHERE id=${paper}`);
        rows(`DELETE FROM products WHERE id=${product}`);
    },
    making: async () => {
        const [{ colors: colours, variation: itsKinds }] = rows("SELECT colors, variation FROM products WHERE added_by='admin' AND product_type='physical' AND length(variation)>10 AND status=1 AND name NOT LIKE 'Tick%' ORDER BY id DESC LIMIT 1");
        const kindsOfItsOwn = JSON.stringify(JSON.parse(itsKinds).map((kind, place) => ({ ...kind, sku: `TICK${tick.slice(-6)}-${place}` })));
        const inEveryColour = [...JSON.parse(colours).map((colour) => ({ color: colour.replace('#', ''), image_name: 'tick-1.png', storage: 'public' })), { color: null, image_name: 'tick-2.png', storage: 'public' }];
        fs.mkdirSync(path.join(FILES, 'product'), { recursive: true });
        for (const place of [1, 2, 3]) fs.writeFileSync(path.join(FILES, `product/tick-${place}.png`), picture(300));
        const product = aProduct({ colors: colours, color_image: JSON.stringify(inEveryColour), variation: kindsOfItsOwn });
        const its = (column) => one(`SELECT ${column} FROM products WHERE id=${product}`);
        const bench = `/admin/products/update/${product}`;
        await step('BT-c8daf5c72f,BT-ce7bfd46b1,BT-30105473a2', 'the product is looked at as a telephone, a computer and the list show it', { views: ['phone', 'computer', 'list'], drawnAnew: true }, async () => {
            await go(bench);
            const room = page.locator('[data-k-stage][data-view], .k-look [data-k-stage]').first();
            const size = () => room.locator('.k-stage__photo').evaluate((element) => `${Math.round(element.getBoundingClientRect().width)}x${Math.round(element.getBoundingClientRect().height)}`);
            const [views, sizes] = [[], []];
            for (const id of ['BT-c8daf5c72f', 'BT-ce7bfd46b1', 'BT-30105473a2']) { await seen(id).click(); await pause(900); views.push(await room.getAttribute('data-view')); sizes.push(await size()); }

            return { views, drawnAnew: new Set(sizes).size === 3 || sizes };
        });
        await step('BT-e39ccfddd6', 'a code is made up for a product', { anotherOne: true, long: true }, async () => {
            await go('/admin/products/add');
            const field = page.locator('#generate-sku-code');
            const before = await field.inputValue();
            await seen('BT-e39ccfddd6').click();
            await pause(400);
            const after = await field.inputValue();

            return { anotherOne: before !== after, long: after.length >= 5 };
        });
        await tongues('TB-897c174404', '/admin/products/add');
        const kinds = JSON.parse(its('variation'));
        await step('BT-c68affabc6', 'one number is written into every kind of a product, and is kept', { cells: true, sum: String(17 * kinds.length), kept: true }, async () => {
            await go(bench);
            const cells = page.locator('.k-matrix tbody [name^="qty_"]');
            await cells.first().waitFor({ state: 'visible' });
            await page.locator('.k-matrix [data-k-all="qty_"]').fill('17');
            await seen('BT-c68affabc6').click();
            await pause(900);
            const said = await cells.evaluateAll((all) => all.map((field) => field.value));
            const sum = await page.locator('[name=current_stock]').first().inputValue();
            await press(page.locator('.product-add-requirements-check').locator('visible=true').first());
            await pause(2500);

            return { cells: said.length === kinds.length && said.every((value) => value === '17'), sum, kept: JSON.parse(its('variation')).every((kind) => Number(kind.qty) === 17) || (await page.locator('.toast, .toast-item, .k-field__error').allInnerTexts()).join(' | ').slice(0, 200) };
        });
        await step('BT-75ea0a7449', 'on a phone a kind of a product opens to be written in', { before: false, after: true, again: false }, async () => {
            await page.setViewportSize({ width: 390, height: 844 });
            await go(bench);
            const button = seen('BT-75ea0a7449');
            const row = page.locator('.k-matrix tbody tr').first();
            const isOpen = async () => await row.locator('[name^="qty_"]').isVisible();
            await button.scrollIntoViewIfNeeded();
            const before = await isOpen();
            await button.click();
            await pause(500);
            const after = await isOpen();
            await button.click();
            await pause(500);

            return { before, after, again: await isOpen() };
        });
        await page.setViewportSize({ width: 1440, height: 900 });
        await step('BT-10662de6e2', 'a picture is taken off a product that is kept', { before: 3, after: 2 }, async () => {
            const howOften = () => JSON.parse(its('images')).length;
            const before = howOften();
            await go(bench);
            await page.locator('.k-contact-sheet__others .k-print').first().hover();
            await press(at('BT-10662de6e2').first());

            return { before, after: howOften() };
        });
        await step('BT-7a7d715c66', 'a picture is left out where a product is the pattern of a new one, and the pattern keeps it', { fewer: 1, pattern: 2 }, async () => {
            await go(`${bench}?product-gallery=1`);
            const prints = () => page.locator('.k-contact-sheet__others .k-print [name="existing_images[]"], .k-contact-sheet__others [name="existing_images[]"]').count();
            const before = await prints();
            await page.locator('.k-contact-sheet__others .k-print').first().hover();
            await at('BT-7a7d715c66').first().click();
            await pause(400);

            return { fewer: before - await prints(), pattern: JSON.parse(its('images')).length };
        });
        rows(`DELETE FROM products WHERE id=${product}`);
        const [{ id: printed }] = rows("SELECT id FROM products WHERE added_by='admin' AND status=1 ORDER BY id LIMIT 1");
        await step('BT-249f0060fe', 'the sheets of labels follow the number that is touched', { labels: [4, 42], sheets: 2, says: '42' }, async () => {
            await go(`/admin/products/barcode/${printed}`);
            const labels = () => page.locator('#print-area .item').count();
            const found = [await labels()];
            await at('BT-249f0060fe', '[data-k-many="42"]').click();
            await pause(600);

            return { labels: [...found, await labels()], sheets: await page.locator('#print-area .barcode-a4').count(), says: await page.locator('#limit').inputValue() };
        });
        await step('BT-b060a762b3', 'in a browser that runs no scripts the labels are drawn by the button', [4, 30], async () => {
            const quiet = await page.context().browser().newContext({ storageState: await page.context().storageState(), javaScriptEnabled: false, baseURL: BASE });
            const other = await quiet.newPage();
            await other.goto(`${BASE}/admin/products/barcode/${printed}`, { timeout: 90000 });
            const found = [await other.locator('#print-area .item').count()];
            await other.fill('#limit', '30');
            await Promise.all([other.waitForNavigation({ timeout: 90000 }), other.locator('[data-feature="BT-b060a762b3"]').click()]);
            found.push(await other.locator('#print-area .item').count());
            await quiet.close();

            return found;
        });
        await step('BT-c28e4d7ba0', 'a photograph of a pattern opens at its full size', { before: false, after: true }, async () => {
            await go('/admin/products/product-gallery');
            await page.locator('[data-bs-target^="#offcanvasProductGalleryDetails"]').locator('visible=true').first().click();
            await seen('BT-c28e4d7ba0').waitFor({ state: 'visible' });
            await pause(500);
            const before = await isShown('#lightbox, .lightbox');
            await seen('BT-c28e4d7ba0').click();
            await pause(1500);

            return { before, after: await isShown('#lightbox, .lightbox') };
        });
        for (const place of [1, 2, 3]) fs.rmSync(path.join(FILES, `product/tick-${place}.png`), { force: true });
    },
    riders: async () => {
        const rider = copied('delivery_men', 1, { f_name: tick, l_name: 'Rider', phone: String(500000000 + Number(tick.slice(-6))), email: `tick${tick.slice(-6)}@world.test`, image: 'tick.png', identity_image: JSON.stringify([{ image_name: 'tick-paper.png', storage: 'public' }]), ...now });
        const its = (column) => one(`SELECT ${column} FROM delivery_men WHERE id=${rider}`);
        const listed = `/admin/delivery-man/list?searchValue=${encodeURIComponent(tick)}`;
        await reaches('BT-075e46541e', 'the letter beside a rider writes to that rider', () => listed, 'mailto', '', () => its('email'));
        await switches('FM-3b463fcc14', 'a rider is switched off and on again', listed, () => `[id="deliveryman_status${rider}-form"]`, () => `SELECT is_active FROM delivery_men WHERE id=${rider}`);
        await step('BT-6fef16b7b8', 'what is written about a rider is kept once that is confirmed', 'Changed', async () => {
            await go(`/admin/delivery-man/update/${rider}`);
            await page.fill('[name=l_name]', 'Changed');
            await page.locator('.k-own-word input[type=password]').first().fill(PASSWORD);
            await press(seen('BT-6fef16b7b8'));
            await pause(1500);

            return its('l_name');
        });
        await step('BT-960d1cd6a6', 'a paper of a rider is looked at in its full size', { before: false, after: true, same: true }, async () => {
            await go(`/admin/delivery-man/update/${rider}`);
            const window = page.locator('.modal, .k-gallery, .imageModal').filter({ has: page.locator('img') }).locator('visible=true');
            const before = await window.count() > 0;
            const place = page.locator('.k-tabletop__look').first();
            await place.scrollIntoViewIfNeeded();
            await place.hover({ force: true });
            const photoAddress = await page.locator('.upload-file:has(.k-tabletop__look) img.upload-file-img').first().getAttribute('src');
            await at('BT-960d1cd6a6').first().click({ force: true });
            await pause(900);

            return { before, after: await window.count() > 0, same: await window.first().locator('img').first().getAttribute('src') === photoAddress };
        });
        await removes('BT-3d18180c6a,FM-12b0e304c7', 'a rider is deleted once that is confirmed', listed, 'delivery_men', () => rider, async (id) => press(at('BT-3d18180c6a', `[data-id="delivery-man-${id}"]`)));
        const [busy] = rows("SELECT delivery_man_id who, COUNT(*) many FROM orders WHERE delivery_man_id IS NOT NULL AND seller_is='admin' AND order_status='out_for_delivery' GROUP BY 1 ORDER BY 2 DESC LIMIT 1");
        await step('BT-9b6c7da92f', 'a rider on the road over the list leads to the account of that rider', { theirs: true, says: true }, async () => {
            await go('/admin/delivery-man/list');
            const link = seen('BT-9b6c7da92f');
            const who = (await link.getAttribute('href')).match(/(\d+)$/)[1];
            const [{ f_name, l_name }] = rows(`SELECT f_name,l_name FROM delivery_men WHERE id=${who}`);
            await Promise.all([page.waitForURL(/earning-statement-overview|order-history-log/, { waitUntil: 'load' }), link.click()]);

            return { theirs: page.url().endsWith(`/${who}`), says: (await page.content()).includes(`${f_name} ${l_name}`) };
        });
        const log = `/admin/delivery-man/order-history-log/${busy.who}`;
        await step('BT-196fad9468', 'a parcel on the shelf of a rider leads to its order', { theirs: true, itsPage: true }, async () => {
            await go(log);
            const link = seen('BT-196fad9468');
            const order = (await link.getAttribute('href')).match(/(\d+)$/)[1];
            await Promise.all([page.waitForURL(/orders\/details/, { waitUntil: 'load' }), link.click()]);

            return { theirs: one(`SELECT delivery_man_id FROM orders WHERE id=${order}`) === busy.who, itsPage: page.url().endsWith(`/${order}`) };
        });
        await step('BT-194b3dc1e0', 'the days of an order of a rider are read in their window', { opened: true, itsNumber: true, days: true }, async () => {
            await go(log);
            const button = seen('BT-194b3dc1e0');
            const order = await button.getAttribute('data-id');
            await button.click();
            await page.locator('#exampleModalLong .load-with-ajax > *').first().waitFor({ state: 'visible' });
            await pause(900);
            const said = await page.locator('#exampleModalLong').innerText();

            return { opened: true, itsNumber: said.includes(order), days: many(`SELECT COUNT(*) FROM order_status_histories WHERE order_id=${order}`) === await page.locator('#exampleModalLong .load-with-ajax li').count() || said.slice(0, 300) };
        });
        await step('BT-f32b868570', 'the question mark beside the balance of a rider says what the balance is', true, async () => {
            await go(`/admin/delivery-man/order-wise-earning/${busy.who}`);
            const wording = await seen('BT-f32b868570').getAttribute('data-k-tip');
            await seen('BT-f32b868570').hover();
            await pause(500);

            return wording.length > 10 && (await page.locator('.k-tip').first().innerText()).includes(wording);
        });
        const wallet = made('deliveryman_wallets', { delivery_man_id: busy.who, current_balance: 0, cash_in_hand: 100, pending_withdraw: 0, total_withdraw: 0, ...now });
        await step('BT-aba161d6b5,FM-7e2609b5f8', 'all the cash a rider has on them is handed over, and none stays with them', { before: 100, written: true, after: 0 }, async () => {
            const held = () => Number(one(`SELECT cash_in_hand FROM deliveryman_wallets WHERE id=${wallet}`));
            const before = held();
            await go(`/admin/delivery-man/collect-cash/${busy.who}`);
            await seen('BT-aba161d6b5').click();
            const written = Number(await page.inputValue('#cash-taken')) > 0;
            await press(at('FM-7e2609b5f8').locator('[type=submit]'));
            await pause(800);

            return { before, written, after: Math.round(held() * 100) / 100 };
        });
        rows(`DELETE FROM deliveryman_wallets WHERE id=${wallet}`);
        rows(`DELETE FROM delivery_man_transactions WHERE delivery_man_id=${busy.who} AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)`);
        await removes('BT-ab3ce2e3b2', 'a number for emergencies is deleted once that is confirmed', '/admin/delivery-man/emergency-contact', 'emergency_contacts', () => made('emergency_contacts', { user_id: 0, name: tick, country_code: '+966', phone: '555000111', status: 1, ...now }), async (id) => press(at('BT-ab3ce2e3b2', `[data-id="delete-contact-${id}"]`)));
    },
    sending: async () => {
        const ways = '/admin/business-settings/shipping-method/index';
        await step('FM-c1bbaecc4d', 'a new way of sending is written and kept', { duration: '3 to 4 days', status: '1' }, async () => {
            await go(ways);
            await unfolds();
            const form = at('FM-c1bbaecc4d');
            await form.locator('[name=title]').fill(tick);
            await form.locator('[name=duration]').fill('3 to 4 days');
            await form.locator('[name=cost]').fill('6');
            await press(form.locator('[type=submit]'));

            return rows(`SELECT duration, status FROM shipping_methods WHERE title='${tick}'`)[0] ?? textOf(page.locator('body'));
        });
        const way = one(`SELECT MAX(id) FROM shipping_methods WHERE title='${tick}'`) || made('shipping_methods', { creator_id: 1, creator_type: 'admin', title: tick, cost: 6, status: 1, duration: '3 to 4 days', ...now });
        await leads('BT-f00b20baaa', 'the pencil on a way of sending leads to its page', ways, `[href$="/update/${way}"]`, () => `/admin/business-settings/shipping-method/update/${way}`, () => tick);
        await switches('FM-dccd149764', 'a way of sending is taken from the customers and given back', ways, () => `[id="shipping-methods${way}-form"]`, () => `SELECT status FROM shipping_methods WHERE id=${way}`);
        await removes('BT-b209c301e4', 'a way of sending is deleted once that is confirmed', ways, 'shipping_methods', () => way, async (id) => press(at('BT-b209c301e4', `[data-id="${id}"]`)));
        const [carrier, type] = [() => one("SELECT value FROM business_settings WHERE type='shipping_method'"), () => one('SELECT shipping_type FROM shipping_types WHERE seller_id=0')];
        const [wasCarrier, wasType] = [carrier(), type()];
        const chooses = async (id) => { await page.locator(`label[for="${id}"]`).first().click(); await pause(700); const sure = page.locator('.modal.show [id$="-ok-button"]').locator('visible=true'); if (await sure.count()) await sure.first().click(); await pause(900); await page.waitForLoadState('load'); };
        await step('FM-9bd29a141d', 'every shop carries its own orders once that is confirmed and saved', ['inhouse_shipping', 'sellerwise_shipping'], async () => {
            await go(ways);
            await chooses('seller-wise-shipping');
            await press(at('FM-9bd29a141d').locator('[type=submit]'));

            return [wasCarrier, carrier()];
        });
        rows(`UPDATE business_settings SET value='${wasCarrier}' WHERE type='shipping_method'`);
        artisan('cache:clear');
        await step('FM-4cf2e4ecd8', 'the price of carrying hangs on the category once that is confirmed', [wasType, 'category_wise'], async () => {
            await go(ways);
            await chooses('category_wise');
            await pause(1200);

            return [wasType, type()];
        });
        rows("UPDATE shipping_types SET shipping_type='category_wise' WHERE seller_id=0");
        artisan('cache:clear');
        const [cost] = rows('SELECT id, cost, multiply_qty FROM category_shipping_costs WHERE seller_id=0 AND category_id IN (SELECT id FROM categories) ORDER BY id LIMIT 1');
        await step('FM-bc000d771c', 'what carrying costs for a category is kept, for every piece of it', { cost: true, multiply_qty: '1' }, async () => {
            await go(ways);
            const field = page.locator(`#category-cost-${cost.id}`);
            await field.scrollIntoViewIfNeeded();
            await field.fill('3.5');
            await page.locator(`[name="multiplyQTY[]"][value="${cost.id}"]`).check();
            await press(at('FM-bc000d771c').locator('[type=submit]'));
            const [kept] = rows(`SELECT cost, multiply_qty FROM category_shipping_costs WHERE id=${cost.id}`);
            await go(ways);

            return { cost: Number(kept.cost) > 0 && Number(await page.inputValue(`#category-cost-${cost.id}`)) === 3.5, multiply_qty: kept.multiply_qty };
        });
        rows(`UPDATE category_shipping_costs SET cost=0, multiply_qty=NULL WHERE id=${cost.id}`);
        rows(`UPDATE shipping_types SET shipping_type='${wasType}' WHERE seller_id=0`);
        artisan('cache:clear');
        await step('BT-95bfb39d6d', 'the border that is touched is opened, and touched again it is shut', ['1', '0'], async () => {
            const found = [];
            for (let turn = 0; turn < 2; turn++) {
                await go('/admin/shipping/cross-border-pairs');
                const place = at('BT-95bfb39d6d', '[data-k-from="SA"][data-k-into="AE"]').first();
                await place.click();
                await pause(500);
                await press(page.locator('.k-gate__do').first());
                found.push(one("SELECT is_open FROM storefront_destination_pairs WHERE source_country='SA' AND destination_country='AE'"));
            }

            return found;
        });
        rows("DELETE FROM storefront_destination_pairs WHERE source_country='SA' AND destination_country='AE'");
        const [{ id: product }] = rows("SELECT id FROM products WHERE added_by='admin' AND status=1 ORDER BY id LIMIT 1");
        await step('BT-a31a3e2854', 'the stamp that is touched is the country the product is allowed into', { chosen: 'KW', may_ship: '1', may_export: '1' }, async () => {
            await go(`/admin/shipping/destination-permissions?product_id=${product}`);
            await at('BT-a31a3e2854', '[data-k-stamp="KW"]').first().click();
            await pause(500);
            const chosen = await page.locator('.k-passport__desk [name=destination_country]').inputValue();
            for (const name of ['may_ship', 'may_export']) await page.locator(`.k-passport__desk label.switcher[for="${name}"]`).click();
            await press(page.locator('.k-passport__desk [type=submit]'));

            return { chosen, ...rows(`SELECT may_ship, may_export FROM product_destination_permissions WHERE product_id=${product} AND destination_country='KW'`)[0] };
        });
        rows(`DELETE FROM product_destination_permissions WHERE product_id=${product}`);
        artisan('cache:clear');
    },
    vendors: async () => {
        const aShop = (values = {}, shop = {}) => {
            const mark = Math.random().toString(36).slice(2, 9);
            const seller = copied('sellers', 1, { f_name: tick, email: `${mark}@world.test`, phone: `+9665${String(Date.now()).slice(-8)}`, auth_token: `tick-${mark}`, image: 'tick.png', ...now, ...values });
            copied('shops', one('SELECT MIN(id) FROM shops WHERE seller_id=1'), { seller_id: seller, name: `${tick} ${mark}`, slug: `tick-${mark}`, image: 'tick.png', ...now, ...shop });

            return seller;
        };
        const its = (id, column) => one(`SELECT ${column} FROM sellers WHERE id=${id}`);
        const list = '/admin/vendors/list';
        const [first] = rows('SELECT id, email, phone FROM sellers WHERE id=1');
        const street = `${list}?searchValue=${encodeURIComponent(first.email)}`;
        await reaches('BT-6d639c297b', 'the letter beside a shop writes to its owner', street, 'mailto', '', () => first.email);
        await reaches('BT-f7a2c8623f', 'the phone beside a shop calls its owner', street, 'tel', '', () => first.phone);
        const going = aShop();
        await step('BT-2766d0a828,FM-3b76716d4b', 'a shop is taken off the list once that is confirmed, and can sell no more', { before: 'approved', after: 'suspended', gone: true, listed: 0 }, async () => {
            const before = its(going, 'status');
            await go(`${list}?searchValue=${encodeURIComponent(its(going, 'email'))}`);
            await press(at('BT-2766d0a828', `[data-id="shop-away-${going}"]`).locator('visible=true').first());
            await go(`${list}?searchValue=${encodeURIComponent(its(going, 'email'))}`);

            return { before, after: its(going, 'status'), gone: its(going, 'deleted_at') !== null && its(going, 'deleted_at') !== 'NULL', listed: await at('BT-2766d0a828', `[data-id="shop-away-${going}"]`).count() };
        });
        const stopped = aShop({ status: 'suspended' });
        await step('BT-6bc5b53a08,FM-0fbaebf43e', 'a shop that was stopped is opened again once that is confirmed', { before: 'suspended', after: 'approved' }, async () => {
            const before = its(stopped, 'status');
            await go(`/admin/vendors/view/${stopped}`);
            await press(seen('BT-6bc5b53a08'));

            return { before, after: its(stopped, 'status') };
        });
        const papers = path.join(FILES, 'shop/documents');
        const paper = `tick-${Date.now()}.pdf`;
        fs.mkdirSync(papers, { recursive: true });
        fs.writeFileSync(path.join(papers, paper), `%PDF-1.4 ${tick}`);
        const shown = aShop({}, { tin_certificate: paper, tax_identification_number: '310000000000003', tin_expire_date: '2028-01-01 00:00:00' });
        await step('EX-656bb6784d', 'the tax paper of a shop is brought just as it was handed in', `%PDF-1.4 ${tick}`, async () => {
            await go(`/admin/vendors/view/${shown}`);
            const [file] = await Promise.all([page.waitForEvent('download'), seen('EX-656bb6784d').click()]);

            return fs.readFileSync(await file.path(), 'utf8');
        });
        fs.unlinkSync(path.join(papers, paper));
        await leads('BT-bd85107ccf', 'the arrow over a part of a shop leads back to the list of shops', '/admin/vendors/view/1/setting', '', () => list, () => 'k-street');
        await step('FM-3c04cde2f1', 'a shop loses the right to a till and is given it back', { was: true, first: true, back: true }, async () => {
            const right = () => its(shown, 'COALESCE(pos_status,0)');
            const was = right();
            const turn = async () => { await go(`/admin/vendors/view/${shown}/setting`); await press(at('FM-3c04cde2f1').locator('label.switcher').first()); await press(at('FM-3c04cde2f1').locator('[type=submit]')); return right(); };
            const next = await turn();

            return { was: ['0', '1'].includes(was), first: next !== was, back: await turn() === was };
        });
        const ware = aProduct({ user_id: 1 }, "added_by='seller' AND user_id=1 AND product_type='physical' AND status=1");
        const shelf = `/admin/vendors/view/1/product?searchValue=${encodeURIComponent(tick)}`;
        await switches('FM-2fb88f3cad', 'a product on the shelf of a shop is taken off sale and put back', shelf, () => `[id="product-status${ware}-form"]`, () => `SELECT status FROM products WHERE id=${ware}`);
        await removes('BT-6d56aba658,FM-c88a8b71c5', 'a product on the shelf of a shop is deleted once that is confirmed', shelf, 'products', () => ware, async (id) => press(at('BT-6d56aba658', `[data-id="product-${id}"]`)));
        const sold = one("SELECT MAX(id) FROM orders WHERE seller_is='seller' AND seller_id=1 AND order_status='delivered' AND order_type='default_type'");
        await brings('EX-2d7c589ba3', 'the invoice of an order is brought from the page of its shop', `/admin/vendors/view/1/order?searchValue=${sold}`, `[href$="/${sold}"]`, 'pdf', () => sold);
        const owed = copied('orders', sold, { edited_status: 1, edit_return_amount: 5, payment_status: 'paid', payment_method: 'paytabs', order_status: 'confirmed', ...now });
        made('order_edit_histories', { u_id: `tick-${owed}`, order_id: owed, edit_by: 'admin', edited_user_id: 1, order_amount: 50, order_return_amount: 5, order_return_payment_status: 'pending', ...now });
        await step('BT-a38c23f2b5', 'what a changed order of a shop left over is written down as given back', { before: 5, after: 0, note: tick }, async () => {
            const left = () => Number(one(`SELECT edit_return_amount FROM orders WHERE id=${owed}`));
            const before = left();
            await go(`/admin/vendors/view/1/order?searchValue=${owed}`);
            await at('BT-a38c23f2b5', `[data-bs-target="#returnDueAmountModal-${owed}"]`).first().click();
            const window = page.locator(`[id="returnDueAmountModal-${owed}"]`).locator('visible=true');
            await window.waitFor({ state: 'visible' });
            await pause(500);
            await window.locator('[name=order_return_payment_note]').fill(tick);
            await press(window.locator('[type=submit]'));

            return { before, after: left(), note: one(`SELECT order_return_payment_note FROM order_edit_histories WHERE order_id=${owed}`) };
        });
        for (const [table, column] of [['order_edit_histories', 'order_id'], ['order_status_histories', 'order_id'], ['orders', 'id']]) rows(`DELETE FROM ${table} WHERE ${column}=${owed}`);
        await step('BT-e274da199f', 'the book of a shop is opened at the page of one currency, and the others are shut', { pages: true, eachAlone: true, itsOwn: true }, async () => {
            await go('/admin/vendors/view/1/transaction');
            const codes = rows("SELECT DISTINCT currency_code code FROM order_transactions WHERE seller_is='seller' AND seller_id=1").map(({ code }) => code);
            const tabs = at('BT-e274da199f').locator('visible=true');
            const all = await tabs.count();
            let [eachAlone, itsOwn] = [true, true];
            for (let place = all - 1; place >= 0; place--) {
                await tabs.nth(place).click();
                await pause(500);
                if (await page.locator('.k-tome__pages').locator('visible=true').count() !== 1) eachAlone = false;
                if (!codes.includes(await textOf(tabs.nth(place))) || !await isShown(`#${await tabs.nth(place).getAttribute('aria-controls')}`)) itsOwn = false;
            }

            return { pages: all === codes.length && all > 1, eachAlone, itsOwn };
        });
        await step('FL-6f81fdae16', 'the search in the money asked for by shops leaves those of one shop', { before: true, some: true, others: 0 }, async () => {
            const [{ name, seller_id: whose }] = rows('SELECT s.name, s.seller_id FROM withdraw_requests w JOIN shops s ON s.seller_id=w.seller_id WHERE w.approved=0 ORDER BY w.id DESC LIMIT 1');
            await go('/admin/vendors/withdraw-list');
            const listed = () => page.locator('.k-cheques__open').evaluateAll((all) => all.map((link) => link.href.split('/').pop()));
            const before = (await listed()).some((id) => id !== whose);
            await at('FL-6f81fdae16').locator('[name=searchValue]').fill(name);
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), at('FL-6f81fdae16').locator('[name=searchValue]').press('Enter')]);
            const theirs = await listed();

            return { before, some: theirs.length > 0, others: theirs.filter((id) => id !== whose).length };
        });
        const paid = '/admin/third-party/withdraw-method/list';
        const way = copied('withdrawal_methods', 1, { method_name: tick, is_default: 0, ...now });
        await step('FL-159c51b8c4', 'the search finds one way of being paid among all of them', { before: true, after: [tick] }, async () => {
            await go(paid);
            const names = () => page.locator('[data-feature="BT-bf58c7e8cf"]').evaluateAll((all) => all.map((link) => link.href.split('/').pop()));
            const before = (await names()).length > 1;
            await at('FL-159c51b8c4').locator('[name=searchValue]').fill(tick);
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), at('FL-159c51b8c4').locator('[name=searchValue]').press('Enter')]);

            return { before, after: (await names()).map((id) => one(`SELECT method_name FROM withdrawal_methods WHERE id=${id}`)) };
        });
        await leads('BT-bf58c7e8cf', 'the pencil on a way of being paid leads to its form', paid, `[href$="/${way}"]`, () => `/admin/third-party/withdraw-method/update/${way}`, () => tick);
        await removes('BT-415fda827c', 'a way of being paid is deleted once that is confirmed', paid, 'withdrawal_methods', () => way, async (id) => press(at('BT-415fda827c', `[data-id="delete-${id}"]`)));
        for (const id of [going, stopped, shown]) { rows(`DELETE FROM shops WHERE seller_id=${id}`); rows(`DELETE FROM sellers WHERE id=${id}`); }
    },
    settled: async () => {
        const settled = '/admin/transaction/order-transaction-list';
        const spent = '/admin/transaction/expense-transaction-list';
        const gifts = '/admin/transaction/wallet-bonus';
        const firstOf = async (id, name) => new URL(await seen(id).getAttribute('href')).searchParams.get(name);
        const paper = (ids, scenario, address, name, wanted) => step(ids, scenario, { kind: 'pdf', holds: true }, async () => {
            await go(address);
            const number = await firstOf(ids, name);
            const coming = new Promise((done) => { page.once('download', (file) => done(file)); setTimeout(() => done(null), 60000); });
            await seen(ids).click();
            const file = await coming;
            const body = file ? fs.readFileSync(await file.path()) : await (await page.request.get(page.url())).body();

            return { kind: body.subarray(0, 4).toString() === '%PDF' ? 'pdf' : 'other', holds: wordsOf(body).includes(String(wanted(number))) };
        });
        await paper('EX-a32c42a4d2', 'the settlement of one order is brought on paper', settled, 'order_id', (id) => id);
        await paper('EX-81e7dbf6c2', 'what one order cost the platform is brought on paper', spent, 'id', (id) => id);
        const total = one("SELECT FORMAT(COUNT(*),0) FROM orders WHERE seller_is='seller' AND YEAR(created_at)=YEAR(NOW())");
        await brings('EX-b1821cda2f', 'all settlements are brought on paper', settled, '', 'pdf', () => total);
        const newest = (table = 'order_transactions') => one(`SELECT order_id FROM ${table} WHERE YEAR(created_at)=YEAR(NOW()) ORDER BY id DESC LIMIT 1`);
        await brings('EX-b09b46dc39', 'all settlements are brought in a sheet', settled, '', 'sheet', () => newest());
        // One order of which the platform bore 7.77 and nothing else: the paper of that order alone says that sum.
        const [{ id: of }] = rows("SELECT id FROM orders WHERE order_type='default_type' AND order_status='delivered' AND storefront_country='SA' AND id IN (SELECT order_id FROM order_transactions) AND IFNULL(discount_amount,0)=0 AND IFNULL(is_shipping_free,0)=0 AND IFNULL(extra_discount,0)=0 ORDER BY id DESC LIMIT 1");
        const borne = copied('orders', of, { refer_and_earn_discount: '7.77', coupon_code: '0', coupon_discount_bearer: 'inhouse', ...now });
        const entry = copied('order_transactions', one(`SELECT MAX(id) FROM order_transactions WHERE order_id=${of}`), { order_id: borne, ...now });
        await brings('EX-cdbe3e2d09', 'what the platform laid out for an order is brought on paper', `${spent}?search=${borne}`, '', 'pdf', () => '7.77');
        rows(`DELETE FROM order_transactions WHERE id=${entry}`);
        rows(`DELETE FROM orders WHERE id=${borne}`);
        await brings('EX-ce114a430a', 'what the platform laid out is brought in a sheet', spent, '', 'sheet', async () => {
            await go(spent);

            return firstOf('EX-81e7dbf6c2', 'id');
        });
        await step('BT-aa2d4d6b86', 'all the figures of a settlement open under its line, and shut again', { before: false, open: true, itsOwn: true, shut: false }, async () => {
            await go(settled);
            const button = seen('BT-aa2d4d6b86');
            const more = `#${await button.getAttribute('aria-controls')}`;
            const before = await isShown(more);
            await button.click();
            await pause(600);
            const open = await isShown(more);
            const said = Number((await textOf(page.locator(`${more} dd`))).replace(/,/g, '').match(/\d+(\.\d+)?/)[0]);
            const itsOwn = Math.abs(said - Number(one(`SELECT SUM(price*qty) FROM order_details WHERE order_id=${more.split('-').pop()}`))) < 0.01 || said;
            await button.click();
            await pause(900);

            return { before, open, itsOwn, shut: await isShown(more) };
        });
        const gift = made('wallet_transactions', { user_id: one("SELECT user_id FROM wallet_transactions WHERE transaction_type='add_fund' ORDER BY id DESC LIMIT 1"), transaction_id: `tick-${Date.now()}`, credit: 100, debit: 0, admin_bonus: 7, balance: 0, transaction_type: 'add_fund', payment_method: 'myfatoorah', storefront_country: 'SA', currency_code: 'SAR', ...now });
        const [{ user_id: whose, transaction_id: number }] = rows(`SELECT user_id, transaction_id FROM wallet_transactions WHERE id=${gift}`);
        await leads('BT-f1c528b7b9', 'the eye of a gift leads to every movement of that wallet', gifts, `[href$="customer_id=${whose}"]`, () => `/admin/customer/wallet/report?customer_id=${whose}`, () => 'k-table');
        await brings('EX-7b4022339a', 'the gifts laid on top of what was paid in are brought in a sheet', gifts, '', 'sheet', () => number);
        await opens('BT-2971f4afd6', 'how a gift comes about is told in a window', gifts, { holds: async (window) => (await window.innerText()).trim().length > 60 });
        rows(`DELETE FROM wallet_transactions WHERE id=${gift}`);
    },
    market: async () => {
        const M = '/admin/marketplace';
        const setting = (type) => one(`SELECT value FROM business_settings WHERE type='${type}'`);
        const state = (table, id, column = 'status') => one(`SELECT ${column} FROM ${table} WHERE id=${id}`);
        /** A press that moves one row on to its next state. */
        const moves = (ids, scenario, address, table, id, [from, to], use) => step(ids, scenario, [from, to], async () => {
            const was = state(table, id);
            await go(typeof address === 'function' ? address() : address);
            await use(id);

            return [was, state(table, id)];
        });
        const drawers = [
            ['BT-00cd56a885', 'the drawer for a new shipping zone opens with its fields', 'shipping-zones', 'base_cost'], ['BT-0a1be1dbf5', 'the drawer that lays an order on the packing table opens with its fields', 'fulfillments', 'order_id'],
            ['BT-1250bfddf3', 'the drawer for a new commission rule opens with its fields', 'commission-rules', 'percentage'], ['BT-5b6a1beab8', 'the drawer for a new warehouse opens with its fields', 'warehouses', 'code'],
            ['BT-aed7f6c559', 'the drawer for a new batch opens with its fields', 'batches', 'quantity'], ['BT-e37371bc2b', 'the drawer for a new rule for payments opens with its fields', 'payment-routing', 'gateway_code'],
            ['BT-e449938295', 'the drawer for a new supplier opens with its fields', 'suppliers', 'contact_name'], ['BT-ee54c3a4f6', 'the drawer for what a customer may send back opens with its fields', 'returns', 'qty'],
            ['BT-799afb235f', 'the drawer that says when shops are paid opens with its fields', 'settlements', 'payout_holding_days'], ['BT-c8b16a1255', 'the window that says which papers a shop owes opens with its fields', 'seller-verification', 'kyc_required_documents'],
        ];
        for (const [id, scenario, address, field] of drawers) await opens(id, scenario, `${M}/${address}`, { holds: async (drawer) => await drawer.locator(`[name="${field}"]`).count() === 1 });

        const rung = made('commission_rules', { scope_type: 'global', rate_type: 'percentage', percentage: 9, priority: 900, is_active: 0, label: tick, ...now });
        await step('FM-e725896d4c', 'a commission rule is switched on and off again', ['0', '1', '0'], async () => {
            const found = [state('commission_rules', rung, 'is_active')];
            for (let turn = 0; turn < 2; turn++) { await go(`${M}/commission-rules`); await press(at('FM-e725896d4c', `[action$="/${rung}/toggle"]`).locator('button')); found.push(state('commission_rules', rung, 'is_active')); }

            return found;
        });
        await removes('BT-5fb4a749e7,FM-6c86f6a142', 'a commission rule is deleted at the second press', `${M}/commission-rules`, 'commission_rules', () => rung, async (id) => press(at('FM-6c86f6a142', `[action$="/${id}"]`).locator('button')));
        await removes('BT-ab954c4b20,FM-39cacf8fcd', 'a shipping zone is deleted at the second press', `${M}/shipping-zones`, 'shipping_zones', () => made('shipping_zones', { name: tick, countries: '["SA"]', base_cost: 5, per_kg_cost: 0, priority: 900, status: 'inactive', ...now }), async (id) => press(at('FM-39cacf8fcd', `[action$="/${id}"]`).locator('button')));
        await removes('BT-1489bee78a', 'a supplier is deleted at the second press', `${M}/suppliers?search=${encodeURIComponent(tick)}`, 'suppliers', () => made('suppliers', { name: tick, status: 'active', ...now }), async (id) => press(page.locator(`form[action$="/suppliers/${id}"] [data-feature="BT-1489bee78a"]`)));
        await removes('BT-390d75c61d', 'a rule for payments is deleted at the second press', `${M}/payment-routing`, 'payment_routing_rules', () => made('payment_routing_rules', { name: tick, gateway_code: 'myfatoorah', action: 'prefer', priority: 900, status: 'inactive', ...now }), async (id) => press(page.locator(`form[action$="/payment-routing/${id}"] [data-feature="BT-390d75c61d"]`)));

        const wasZones = setting('zone_wise_shipping');
        await step('BT-98a20e5b73', 'delivery prices by zone are turned the other way at the second press, and back', { first: true, back: true }, async () => {
            const turn = async () => { await go(`${M}/shipping-zones`); await press(seen('BT-98a20e5b73')); return setting('zone_wise_shipping'); };
            const first = await turn();

            return { first: first === (wasZones === '1' ? '0' : '1'), back: await turn() === (wasZones === '1' ? '1' : '0') };
        });
        const guard = () => rows("SELECT type, value FROM business_settings WHERE type LIKE '%brand%enforce%' OR type LIKE '%enforce%brand%'").map(({ value }) => value).join();
        await step('BT-78823a79c7', 'only a sealed shop may sell a claimed brand once that is switched on and pressed twice, and off again', ['1', '0'], async () => {
            const found = [];
            for (let turn = 0; turn < 2; turn++) { await go(`${M}/brand-registry`); await page.locator('.k-watch [name=enforce]').click({ force: true }); await press(seen('BT-78823a79c7')); found.push(guard()); }

            return found;
        });

        const aPayout = () => { const said = artisan('tinker', '--execute=$r=app(App\\Services\\Marketplace\\PayoutService::class)->requestPayout(sellerId:1,amount:10,methodDetails:["account_name"=>"Tick"],account:"SAR-1"); echo $r["ok"] ? "id:".$r["request"]->id : $r["reason"];'); const [, id] = said.match(/id:(\d+)/) || []; if (!id) throw new Error(said.slice(0, 200)); return id; };
        const slip = (id) => `[action$="/payouts/${id}/approve"]`;
        const inWindow = async (button, target, form) => { await button.click(); const window = page.locator(target); await window.waitFor({ state: 'visible' }); await pause(500); return form(window); };
        try {
            const reserved = (id) => one(`SELECT e.status FROM vendor_payout_requests p JOIN vendor_ledger_entries e ON e.id=p.reserve_entry_id WHERE p.id=${id}`);
            const toPay = aPayout();
            await moves('FM-a1ac5b1d85', 'the money a shop asked for is allowed', `${M}/payouts`, 'vendor_payout_requests', toPay, ['requested', 'approved'], async (id) => press(at('FM-a1ac5b1d85', slip(id)).locator('button')));
            await step('BT-1e12372acd', 'money that was sent is written down with the number of the transfer', { status: 'paid', payment_reference: tick }, async () => {
                await go(`${M}/payouts?status=approved`);
                await inWindow(at('BT-1e12372acd', `[data-bs-target="#pay-${toPay}"]`), `#pay-${toPay}`, async (window) => { await window.locator('[name=payment_reference]').fill(tick); await press(window.locator('[type=submit]')); });

                return rows(`SELECT status, payment_reference FROM vendor_payout_requests WHERE id=${toPay}`)[0];
            });
            await moves('BT-08d9f3aa37', 'money the bank sent back is written down as failed', `${M}/payouts?status=paid`, 'vendor_payout_requests', toPay, ['paid', 'failed'], async (id) => inWindow(at('BT-08d9f3aa37', `[data-bs-target="#fail-${id}"]`), `#fail-${id}`, async (window) => { await window.locator('[name=note]').fill(tick); await press(window.locator('[type=submit]')); }));
            const refused = aPayout();
            await step('BT-291ef85a7a,FM-673ac78b97', 'money a shop asked for is refused with a reason, and what was set aside for it is free again', { before: 'reserved', status: 'rejected', review_note: tick, free: true }, async () => {
                const before = reserved(refused);
                await go(`${M}/payouts`);
                await inWindow(at('BT-291ef85a7a', `[data-bs-target="#reject-${refused}"]`), `#reject-${refused}`, async (window) => { await window.locator('[name=note]').fill(tick); await press(window.locator('[type=submit]')); });

                return { before, ...rows(`SELECT status, review_note FROM vendor_payout_requests WHERE id=${refused}`)[0], free: reserved(refused) !== 'reserved' };
            });
        } catch (fault) { console.log(`STOPPED payouts: ${fault.message.slice(0, 300)}`); process.exitCode = 1; }

        await step('BT-e8205bd713,FM-e21c94c763', 'what every shop is owed is counted into settlements at the second press', { before: 0, after: true, fewerWait: true }, async () => {
            const waits = () => many("SELECT COUNT(*) FROM vendor_ledger_entries WHERE settlement_id IS NULL AND status='available'");
            const before = many('SELECT COUNT(*) FROM vendor_settlements');
            const waited = waits();
            await go(`${M}/settlements`);
            await press(seen('BT-e8205bd713'));
            await page.waitForLoadState('load');

            return { before, after: many('SELECT COUNT(*) FROM vendor_settlements') > 0, fewerWait: waits() < waited };
        });
        const [toCancel, toSettle] = rows('SELECT id FROM vendor_settlements WHERE status IN (\'calculated\',\'draft\') ORDER BY id LIMIT 2').map(({ id }) => id);
        const theirs = (id) => `${M}/settlements/${id}`;
        const latest = one('SELECT MAX(id) FROM vendor_settlements');
        await leads('BT-f652b3ba05', 'the number of a settlement leads to it', `${M}/settlements`, `[href$="/${latest}"]`, () => theirs(latest), () => state('vendor_settlements', latest, 'reference'));
        await step('BT-4af1827dce,FM-c499b6c829', 'a settlement is called off at the second press, and what it held waits again', { status: 'cancelled', held: 0 }, async () => {
            await go(theirs(toCancel));
            await press(seen('BT-4af1827dce'));

            return { status: state('vendor_settlements', toCancel), held: many(`SELECT COUNT(*) FROM vendor_ledger_entries WHERE settlement_id=${toCancel}`) };
        });
        await step('BT-c928e446d9,FM-1ef7911b7e', 'a settlement is approved at the second press, by the one who is signed in', { status: 'approved', approved_by: '1' }, async () => {
            await go(theirs(toSettle));
            await press(seen('BT-c928e446d9'));

            return rows(`SELECT status, approved_by FROM vendor_settlements WHERE id=${toSettle}`)[0];
        });
        await step('BT-0db1db40bb,FM-983a5b130e', 'an approved settlement is written down as paid with the number of the transfer', { status: 'paid', payout_reference: tick }, async () => {
            await go(theirs(toSettle));
            await page.fill('#payout_reference', tick);
            await press(seen('BT-0db1db40bb'));

            return rows(`SELECT status, payout_reference FROM vendor_settlements WHERE id=${toSettle}`)[0];
        });
        const inTerms = async () => { await go(`${M}/settlements`); await page.locator('[data-bs-target="#payment-terms-drawer"]').first().click(); await page.locator('#payment-terms-drawer').waitFor({ state: 'visible' }); await pause(600); };
        // Turning it on needs somebody else who could approve, and turning it off waits for them.
        const wasApart = setting('settlement_maker_checker');
        const colleague = copied('admins', 1, { name: tick, email: `tick${tick.slice(-6)}@world.test`, phone: `+96650${tick.slice(-6)}`, remember_token: null, ...now });
        await step('FM-cd213c5ca3', 'whoever approves may not pay as well once that is turned on, and turning it off waits for a second person', { on: '1', asked: 1, still: '1' }, async () => {
            const requests = () => many('SELECT COUNT(*) FROM approval_requests');
            await inTerms();
            await press(at('FM-cd213c5ca3').locator('button'));
            const on = setting('settlement_maker_checker');
            const before = requests();
            await inTerms();
            await at('FM-cd213c5ca3').locator('textarea').fill(tick);
            await press(at('FM-cd213c5ca3').locator('button'));

            return { on, asked: requests() - before, still: setting('settlement_maker_checker') };
        });
        rows("DELETE FROM approval_requests WHERE id>0 AND created_at > NOW() - INTERVAL 5 MINUTE");
        rows(`DELETE FROM admins WHERE id=${colleague}`);
        rows(wasApart === null ? "DELETE FROM business_settings WHERE type='settlement_maker_checker'" : `UPDATE business_settings SET value='${wasApart}' WHERE type='settlement_maker_checker'`);
        artisan('cache:clear');
        const wasHeld = setting('payout_holding_days');
        await step('FM-d2be08f9e8', 'the days an earning is held are kept', '3', async () => {
            await inTerms();
            await at('FM-d2be08f9e8').locator('[name=payout_holding_days]').fill('3');
            await press(at('FM-d2be08f9e8').locator('button.k-btn--primary'));

            return setting('payout_holding_days');
        });
        rows(wasHeld === null ? "DELETE FROM business_settings WHERE type='payout_holding_days'" : `UPDATE business_settings SET value='${wasHeld}' WHERE type='payout_holding_days'`);
        const wasLimit = setting('sla_processing_hours');
        await step('FM-fd71485654', 'the hours a shop has for an order are kept', '61', async () => {
            await go(`${M}/sla`);
            const form = at('FM-fd71485654');
            await form.scrollIntoViewIfNeeded();
            await form.locator('[name=sla_processing_hours]').fill('61');
            await press(form.locator('[type=submit], button.k-btn--primary').first());

            return setting('sla_processing_hours');
        });
        rows(wasLimit === null ? "DELETE FROM business_settings WHERE type='sla_processing_hours'" : `UPDATE business_settings SET value='${wasLimit}' WHERE type='sla_processing_hours'`);
        artisan('cache:clear');

        const aRequest = () => made('approval_requests', { reference: `TICK-${Math.random().toString(36).slice(2, 8)}`, workflow: 'payout', status: 'pending', amount: 100, currency: 'SAR', required_approvals: 1, approvals_count: 0, requested_by_type: 'seller', requested_by: 1, request_note: tick, ...now });
        const [allowed, denied] = [aRequest(), aRequest()];
        await step('BT-93b796e45b', 'the paper that is chosen is the one that lies on the desk', { chosen: true, others: 0 }, async () => {
            await go(`${M}/approvals`);
            const tab = page.locator(`#paper-of-${allowed}`);
            if (await tab.getAttribute('aria-selected') === 'true') await page.locator(`#paper-of-${denied}`).click();
            await tab.click();
            await pause(600);

            return { chosen: await isShown(`#paper-${allowed}`), others: await isShown(`#paper-${denied}`) ? 1 : 0 };
        });
        const decides = (id) => async () => { await page.locator(`#paper-of-${id}`).click(); await pause(600); };
        await moves('FM-1ab9161d1b', 'what was asked for is allowed', `${M}/approvals`, 'approval_requests', allowed, ['pending', 'approved'], async (id) => { await decides(id)(); await press(at('FM-1ab9161d1b', `[action$="/${id}/approve"]`).locator('button')); });
        await moves('BT-f240b04a3f,FM-d12ff6087f', 'what was asked for is refused at the second press', `${M}/approvals`, 'approval_requests', denied, ['pending', 'rejected'], async (id) => { await decides(id)(); await press(at('FM-d12ff6087f', `[action$="/${id}/reject"]`).locator('button')); });
        rows(`DELETE FROM approval_decisions WHERE approval_request_id IN (${allowed},${denied})`);
        rows(`DELETE FROM approval_requests WHERE id IN (${allowed},${denied})`);

        const aClaim = (status) => made('brand_claims', { brand_id: one('SELECT MAX(id) FROM brands'), seller_id: 1, status, claim_type: 'authorized_reseller', statement: tick, submitted_at: 'NOW()', ...now });
        // The installation brings the table of the claims, no migration does. tests/Fixtures/whole-shop-structure.json says what it holds; the copy in this world lacks two of those columns.
        rows('ALTER TABLE brand_claims ADD COLUMN IF NOT EXISTS reviewed_by bigint NULL, ADD COLUMN IF NOT EXISTS review_note text NULL');
        const [refusedClaim, sealed] = [aClaim('submitted'), aClaim('approved')];
        await step('BT-85f12f35ec,FM-1cf988710b', 'what a shop says of a brand is refused with a reason', { shut: false, status: 'rejected' }, async () => {
            await go(`${M}/brand-registry`);
            const button = at('BT-85f12f35ec', `[data-bs-target="#claim-no-${refusedClaim}"]`);
            const shut = await isShown(`#claim-why-${refusedClaim}`);
            await button.click();
            await page.locator(`#claim-why-${refusedClaim}`).waitFor({ state: 'visible' });
            await pause(400);
            await page.fill(`#claim-why-${refusedClaim}`, tick);
            await press(page.locator(`#claim-no-${refusedClaim} form button`));

            return { shut, status: state('brand_claims', refusedClaim) };
        });
        await moves('BT-3b15ff0a8a,FM-3c53b60cb4', 'the seal of a brand is taken back at the second press', `${M}/brand-registry?status=approved`, 'brand_claims', sealed, ['approved', 'revoked'], async (id) => press(page.locator(`form:has([name=claim_id][value="${id}"]) [data-feature="BT-3b15ff0a8a"]`)));
        rows(`DELETE FROM brand_claims WHERE id IN (${refusedClaim},${sealed})`);

        const ware = aProduct({ current_stock: 20 });
        const stock = () => many(`SELECT current_stock FROM products WHERE id=${ware}`);
        const batch = made('product_batches', { product_id: ware, seller_id: 0, batch_number: tick, expiry_date: '2026-01-01', quantity: 4, initial_quantity: 4, status: 'active', ...now });
        await step('BT-3a29645bf9,FM-ebe5faa37c', 'an expired batch is written off at the second press, and its units leave the stock', { before: 20, after: 16, left: '0' }, async () => {
            const before = stock();
            await go(`${M}/batches`);
            await press(at('FM-ebe5faa37c', `[action$="/${batch}/write-off"]`).locator('button'));

            return { before, after: stock(), left: state('product_batches', batch, 'quantity') };
        });
        const [line] = rows("SELECT d.id line, d.order_id, d.seller_id FROM order_details d JOIN orders o ON o.id=d.order_id WHERE o.seller_is='admin' AND o.order_status='delivered' ORDER BY d.id DESC LIMIT 1");
        const aReturn = (values = {}) => made('return_shipments', { reference: `TICK-${Math.random().toString(36).slice(2, 8)}`, order_id: line.order_id, order_details_id: line.line, product_id: ware, seller_id: line.seller_id, qty: 1, reason: tick, status: 'authorized', restock: 0, ...now, ...values });
        const [comes, stays] = [aReturn(), aReturn()];
        await moves('BT-4431b9d58d,FM-bf738d5e26', 'what a customer sent back has arrived, at the second press', `${M}/returns`, 'return_shipments', comes, ['authorized', 'received'], async (id) => press(at('FM-bf738d5e26', `[action$="/${id}/receive"]`).locator('button')));
        await moves('BT-26b51e5c65,FM-46e2468fd9', 'what a customer wants to send back is not taken, at the second press', `${M}/returns`, 'return_shipments', stays, ['authorized', 'rejected'], async (id) => press(at('FM-46e2468fd9', `[action$="/${id}/reject"]`).locator('button')));
        rows(`DELETE FROM return_shipments WHERE id IN (${comes},${stays})`);
        const aParcel = () => made('order_fulfillments', { reference: `TICK-${Math.random().toString(36).slice(2, 8)}`, order_id: line.order_id, seller_id: 0, status: 'pending', ...now });
        const [goes, stops] = [aParcel(), aParcel()];
        await step('FM-10afd2a69d', 'a parcel goes from hand to hand until a carrier has it', { road: ['pending', 'picking', 'packed', 'ready', 'shipped'], tracking_number: tick }, async () => {
            const road = [state('order_fulfillments', goes)];
            for (let turn = 0; turn < 5 && road.at(-1) !== 'shipped'; turn++) {
                await go(`${M}/fulfillments`);
                const form = at('FM-10afd2a69d', `[action$="/${goes}/advance"]`);
                if (await form.locator('[name=tracking_number]').count()) { await form.locator('[name=carrier]').fill('Tick carrier'); await form.locator('[name=tracking_number]').fill(tick); }
                await press(form.locator('button'));
                road.push(state('order_fulfillments', goes));
            }

            return { road, tracking_number: state('order_fulfillments', goes, 'tracking_number') };
        });
        await moves('BT-ca9df2fe7c,FM-71cdb35760', 'a parcel is taken off the packing table at the second press', `${M}/fulfillments`, 'order_fulfillments', stops, ['pending', 'canceled'], async (id) => press(at('FM-71cdb35760', `[action$="/${id}/cancel"]`).locator('button')));
        rows(`DELETE FROM order_fulfillments WHERE id IN (${goes},${stops})`);

        const supplier = made('suppliers', { name: tick, status: 'active', ...now });
        const anOrder = () => { const id = made('purchase_orders', { reference: `TICK-${Math.random().toString(36).slice(2, 8)}`, supplier_id: supplier, status: 'ordered', currency: 'SAR', subtotal: 10, total: 10, ordered_at: 'NOW()', ...now }); made('purchase_order_items', { purchase_order_id: id, product_id: ware, description: tick, qty_ordered: 5, qty_received: 0, unit_cost: 2, line_total: 10, ...now }); return id; };
        const [bought, dropped] = [anOrder(), anOrder()];
        await step('BT-b15a579f04', 'all that was ordered has come at the second press, and lies in the stock', { status: 'received', more: 5 }, async () => {
            const before = stock();
            await go(`${M}/purchase-orders/${bought}`);
            await press(seen('BT-b15a579f04'));

            return { status: state('purchase_orders', bought), more: stock() - before };
        });
        await moves('BT-c5131c1af8', 'an order to a supplier is called off at the second press', `${M}/purchase-orders/${dropped}`, 'purchase_orders', dropped, ['ordered', 'canceled'], async () => press(seen('BT-c5131c1af8')));
        for (const id of [bought, dropped]) { rows(`DELETE FROM purchase_order_items WHERE purchase_order_id=${id}`); rows(`DELETE FROM purchase_orders WHERE id=${id}`); }
        rows(`DELETE FROM suppliers WHERE id=${supplier}`);

        await step('FL-70fab0748c', 'a product is called up by its number', { asked: true, itsOwn: true }, async () => {
            await go(`${M}/product-moderation`);
            await at('FL-70fab0748c').locator('[name=product]').fill(ware);
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), at('FL-70fab0748c').locator('[name=product]').press('Enter')]);

            return { asked: page.url().includes(`product=${ware}`), itsOwn: await page.locator('#product_id').inputValue() === ware };
        });
        await step('FM-532c3695d0', 'what is wrong with a product is told to its shop, with a reason', { request_status: '2', event: 'needs_changes', note: tick }, async () => {
            await go(`${M}/product-moderation?product=${ware}`);
            const form = at('FM-532c3695d0');
            await form.locator('[data-value="needs_changes"], label:has([value="needs_changes"]), [value="needs_changes"]').locator('visible=true').first().click();
            await form.locator('[name=note]').fill(tick);
            const reason = form.locator('label:has([name="reason_codes[]"])').first();
            if (await reason.count()) await reason.click();
            await press(form.locator('button.k-btn--primary'));
            const [event] = rows(`SELECT action, note FROM product_moderation_events WHERE product_id=${ware} ORDER BY id DESC LIMIT 1`);

            return { request_status: one(`SELECT request_status FROM products WHERE id=${ware}`), event: event?.action, note: event?.note };
        });
        for (const table of ['product_batches', 'product_moderation_events']) rows(`DELETE FROM ${table} WHERE product_id=${ware}`);
        rows(`DELETE FROM products WHERE id=${ware}`);
        const branch = one("SELECT c.id FROM categories c LEFT JOIN category_governance g ON g.category_id=c.id WHERE c.position=0 AND g.id IS NULL ORDER BY c.id LIMIT 1");
        const unfolds = async () => { await go(`${M}/category-governance`); const button = at('BT-f4884f98b5', `[data-bs-target="#cat-${branch}"]`); await button.scrollIntoViewIfNeeded(); const before = await isShown(`#cat-${branch}`); await button.click(); await page.locator(`#rw-${branch}`).waitFor({ state: 'visible' }); await pause(500); return before; };
        await step('BT-f4884f98b5', 'the rules of a category unfold under it', { before: false, after: true }, async () => ({ before: await unfolds(), after: await isShown(`#cat-${branch}`) }));
        await step('FM-b9dd566141', 'the rules of a category are kept', { return_window_days: '21', restriction_note: tick }, async () => {
            await unfolds();
            await page.fill(`#rw-${branch}`, '21');
            await page.fill(`#rn-${branch}`, tick);
            await press(at('FM-b9dd566141', `:has(#rw-${branch})`).locator('button.k-btn--primary'));

            return rows(`SELECT return_window_days, restriction_note FROM category_governance WHERE category_id=${branch}`)[0];
        });
        rows(`DELETE FROM category_governance WHERE category_id=${branch}`);
        const [key, hook] = [made('seller_api_keys', { seller_id: 1, name: tick, prefix: 'tick', token_hash: `tick-${Date.now()}`, scopes: '["orders.read"]', ...now }), made('seller_webhooks', { seller_id: 1, name: tick, url: 'http://127.0.0.1:9/tick', events: '["order.created"]', secret: 'tick', status: 'active', consecutive_failures: 0, ...now })];
        const machines = '/admin/marketplace/seller-operations/integrations';
        await step('BT-088130b17c', 'the key of a shop opens nothing more once it is taken back at the second press', { before: true, after: false }, async () => {
            const works = () => many(`SELECT COUNT(*) FROM seller_api_keys WHERE id=${key} AND revoked_at IS NULL`) === 1;
            const before = works();
            await go(machines);
            await press(page.locator(`form[action$="revoke-key"]:has([name=id][value="${key}"]) [data-feature="BT-088130b17c"]`));

            return { before, after: works() };
        });
        await moves('BT-4374da6764', 'the address of a shop is called no more, at the second press', machines, 'seller_webhooks', hook, ['active', 'disabled'], async (id) => press(page.locator(`form[action$="disable-webhook"]:has([name=id][value="${id}"]) [data-feature="BT-4374da6764"]`)));
        rows(`DELETE FROM seller_api_keys WHERE id=${key}`);
        rows(`DELETE FROM seller_webhooks WHERE id=${hook}`);
        artisan('cache:clear');
    },
    carriers: async () => {
        const F = '/admin/fulfillment-providers';
        const lines = rows("SELECT MAX(d.id) line, d.order_id, MAX(d.product_id) product_id FROM order_details d JOIN orders o ON o.id=d.order_id WHERE o.seller_is='admin' AND o.order_status='confirmed' GROUP BY d.order_id ORDER BY d.order_id DESC LIMIT 3");
        const parcels = [];
        /** A shipment in the state the button is there for, as if the carrier had been asked before. */
        const aParcel = (values) => {
            const line = lines[parcels.length];
            const id = made('provider_fulfillments', { reference: `TICK-${Math.random().toString(36).slice(2, 10)}`, order_id: line.order_id, provider: 'torod_point', generation: 90, idempotency_key: `tick-${Math.random().toString(36).slice(2)}`, currency: 'SAR', items_total: 10, total_amount: 10, attempts: 1, ...now, ...values });
            const item = made('provider_fulfillment_items', { provider_fulfillment_id: id, order_id: line.order_id, order_detail_id: line.line, product_id: line.product_id, variant_key: `tick-${id}`, provider: 'torod_point', name: tick, quantity: 1, status: 'assigned', ...now });
            parcels.push([id, item]);

            return [id, item];
        };
        const state = (id, column = 'status') => one(`SELECT ${column} FROM provider_fulfillments WHERE id=${id}`);
        const [over, itsItem] = aParcel({ status: 'cancelled', cancelled_at: 'NOW()' });
        await step('BT-0258ae7b93', 'the goods of a cancelled shipment are laid into a new one, once the reason is written and the button pressed twice, and nothing is sent while the carrier is off', { before: true, another: true, state: 'held', sent: null, written: 1 }, async () => {
            const held = () => one(`SELECT provider_fulfillment_id FROM provider_fulfillment_items WHERE id=${itsItem}`);
            const before = held();
            await go(`${F}/fulfillments/${over}`);
            await page.fill('#redispatch-reason', tick);
            const proof = page.locator('#shipment-redispatch, form:has(#redispatch-reason) input[type=password]').locator('visible=true');
            if (await proof.count()) await proof.first().fill(PASSWORD);
            await press(seen('BT-0258ae7b93'));
            const [another] = rows(`SELECT id, status, provider_reference sent FROM provider_fulfillments WHERE id=${held()}`);

            return { before: before === over, another: another.id !== over, state: another.status, sent: another.sent === 'NULL' ? null : another.sent, written: many(`SELECT COUNT(*) FROM audit_logs WHERE action='fulfillment.redispatched_new_generation' AND subject_id=${over}`) };
        });
        const [doubted] = aParcel({ status: 'reconcile_pending' });
        await step('BT-99f9bbcca2', 'that the carrier knows no such order is written down with who said so, and nothing is sent while the carrier is off', { before: 'reconcile_pending', moved: true, sent: null, written: 1 }, async () => {
            const before = state(doubted);
            await go(`${F}/fulfillments/${doubted}`);
            await page.fill('#not-created-reason', tick);
            const proof = page.locator('form:has(#not-created-reason) input[type=password]').locator('visible=true');
            if (await proof.count()) await proof.first().fill(PASSWORD);
            await press(seen('BT-99f9bbcca2'));
            const sent = state(doubted, 'provider_reference');

            return { before, moved: state(doubted) !== 'reconcile_pending', sent: sent === 'NULL' ? null : sent, written: many(`SELECT COUNT(*) FROM audit_logs WHERE action='fulfillment.confirmed_not_created' AND subject_id=${doubted}`) };
        });
        const [onTheWay] = aParcel({ status: 'submitted', provider_reference: `tick-${Date.now()}`, submitted_at: 'NOW()' });
        await step('BT-6976294b4b', 'that a shipment is wanted back is written down at the second press, and it is not called cancelled before the carrier says so', { asked: 1, state: 'submitted' }, async () => {
            await go(`${F}/fulfillments/${onTheWay}`);
            await press(seen('BT-6976294b4b'));

            return { asked: many(`SELECT COUNT(*) FROM audit_logs WHERE action='fulfillment.cancel_requested' AND subject_id=${onTheWay}`), state: state(onTheWay) };
        });
        rows(`DELETE FROM provider_fulfillments WHERE order_id=${lines[0].order_id} AND id NOT IN (${parcels.map(([id]) => id).join(',')})`);
        for (const [id, item] of parcels) { rows(`DELETE FROM provider_fulfillment_events WHERE provider_fulfillment_id=${id}`); rows(`DELETE FROM provider_fulfillment_items WHERE id=${item}`); rows(`DELETE FROM provider_fulfillments WHERE id=${id}`); }

        const [before38] = rows("SELECT COUNT(*) many, MAX(id) last FROM integration_settings WHERE provider='torod_point'");
        const keptBefore = one("SELECT HEX(credentials) FROM integration_settings WHERE provider='torod_point' ORDER BY id DESC LIMIT 1");
        await step('BT-38f5376f82', 'the secret a carrier signs with is made anew at the second press, and its addresses carry the new one', { changed: true, addresses: true, newOnes: true }, async () => {
            const kept = () => one("SELECT MD5(credentials) FROM integration_settings WHERE provider='torod_point' ORDER BY id DESC LIMIT 1");
            const said = () => page.locator('.k-dock__proof [id^="webhook-"]').evaluateAll((all) => all.map((field) => field.value));
            const was = kept();
            await go(`${F}/torod-point`);
            const proof = page.locator('details:has([data-feature="BT-38f5376f82"])');
            const before = await said();
            if (!await seen('BT-38f5376f82').isVisible()) await proof.locator('summary').click();
            await press(at('BT-38f5376f82'));
            const renewed = await said();

            return { changed: kept() !== was && kept() !== null, addresses: renewed.length > 0 && renewed.every((address) => /^https?:/.test(address)), newOnes: JSON.stringify(before) !== JSON.stringify(renewed) };
        });
        if (keptBefore && keptBefore !== 'NULL') rows(`UPDATE integration_settings SET credentials=UNHEX('${keptBefore}') WHERE provider='torod_point' ORDER BY id DESC LIMIT 1`);
        if (Number(before38.many) === 0) { rows("DELETE FROM integration_settings WHERE provider='torod_point'"); artisan('cache:clear'); }

        const goods = (provider, name, stock = 5) => made('provider_catalog_items', { provider, external_id: `tick-${Math.random().toString(36).slice(2, 9)}`, source: 'api', payload: '{}', payload_hash: 'tick', name, sku: `S${Date.now()}`, stock, cost: 1, status: 'staged', country: '', first_seen_at: 'NOW()', last_seen_at: 'NOW()', ...now });
        const atHome = "added_by='admin' AND product_type='physical' AND length(variation)>10 AND status=1 AND storefront_country='SA'";
        const [other, ours] = [aProduct({ name: `${tick} balm`, code: `C${Date.now()}`, barcode: null, fulfillment_provider: null }, atHome), aProduct({ name: `${tick} serum`, barcode: `9${Date.now()}`, fulfillment_provider: null }, atHome)];
        const [likes, apart, theirs, foreign] = [goods('torod_point', `${tick} serum`), goods('torod_point', 'Quite another thing'), goods('m5azn', `${tick} lotion`), goods('m5azn', 'Quite another thing')];
        const narrows = (id, scenario, address, tile, word) => step(id, scenario, { fewer: true, onlyIt: true }, async () => {
            await go(address);
            const before = await page.locator(tile).count();
            await at(id).locator('[name=q]').fill(word);
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), at(id).locator('[type=submit]').click()]);
            const said = await page.locator(tile).allInnerTexts();

            return { fewer: said.length > 0 && said.length < before, onlyIt: said.every((text) => text.includes(word)) };
        });
        await narrows('FL-677f232e94', 'the search among the goods of the warehouse finds the one that was named', `${F}/torod-point/matching`, '.k-match > li', `${tick} serum`);
        await narrows('FL-515fcb1507', 'the search among the goods of the supplier finds the one that was named', `${F}/m5azn/products`, 'main li:has(h2), main li:has(h3), main tbody tr', `${tick} lotion`);
        rows(`UPDATE provider_catalog_items SET sku=(SELECT code FROM products WHERE id=${other}), barcode=(SELECT barcode FROM products WHERE id=${ours}) WHERE id=${likes}`);
        const matching = `${F}/torod-point/matching?q=${encodeURIComponent(tick)}`;
        await step('BT-f421e18878', 'a likely product is taken for the goods of the warehouse by a press on it', ours, async () => {
            await go(matching);
            const offer = page.locator(`form:has([name=catalog_item_id][value="${likes}"]) [data-feature="BT-f421e18878"]`).filter({ hasText: `#${ours}` }).first();
            const change = page.locator(`form:has([name=catalog_item_id][value="${likes}"]) .k-find__one, form:has([name=catalog_item_id][value="${likes}"]) [data-k-find] button`).locator('visible=true');
            if (await change.count()) await change.first().click();
            await offer.click();
            await pause(400);

            return page.locator(`form:has([name=catalog_item_id][value="${likes}"]) [name=product_id]`).inputValue();
        });
        const tied = made('provider_product_mappings', { provider: 'torod_point', product_id: ours, variant_key: '', external_id: `tick-${Date.now()}`, external_name: tick, status: 'approved', stock_source: 'manual', approved_by: 1, approved_at: 'NOW()', country: '', ...now });
        await step('BT-5efc317cb7', 'a product is untied from the goods of the warehouse at the second press', ['approved', 'retired'], async () => {
            const was = one(`SELECT status FROM provider_product_mappings WHERE id=${tied}`);
            await go(matching);
            await press(page.locator(`form[action*="/matching/${tied}/retire"] [data-feature="BT-5efc317cb7"]`));

            return [was, one(`SELECT status FROM provider_product_mappings WHERE id=${tied}`)];
        });
        rows(`DELETE FROM provider_product_mappings WHERE id=${tied}`);
        rows(`DELETE FROM provider_catalog_items WHERE id IN (${likes},${apart},${theirs},${foreign})`);
        rows(`DELETE FROM products WHERE id IN (${ours},${other})`);

        const word = `tickville${tick.slice(-6)}`;
        const region = made('address_regions', { country_code: 'SA', code: `T${tick.slice(-6)}`, name_ar: 'منطقة تك', name_en: 'Tick region', normalized_ar: 'منطقه تك', normalized_en: 'tick region', is_active: 1, ...now });
        const city = made('address_cities', { region_id: region, name_ar: 'مدينة تك', name_en: word, normalized_ar: 'مدينه تك', normalized_en: word, is_active: 1, ...now });
        const carried = `T${Date.now()}`;
        made('provider_cities', { provider: 'torod_point', external_id: carried, name_ar: 'مدينة تك', name_en: word, normalized_ar: 'مدينه تك', normalized_en: word, is_selected: 1, last_seen_at: 'NOW()', synced_at: 'NOW()', country: '', ...now });
        await step('BT-c6710266f8', 'a city of ours is tied to the city of the carrier by hand, and only once both were found', { shut: true, tied: { status: 'approved', external_city_id: carried } }, async () => {
            await go(`${F}/torod-point/matching`);
            const form = page.locator('#manual-city-match');
            await form.scrollIntoViewIfNeeded();
            const shut = await page.locator('#manual-city-submit').isDisabled();
            for (const place of [0, 1]) {
                await form.locator('[data-k-find]').nth(place).locator('input').locator('visible=true').first().fill(word);
                await form.locator('[data-k-find]').nth(place).locator('[role=option]').locator('visible=true').first().click();
                await pause(400);
            }
            await press(page.locator('#manual-city-submit'));

            return { shut, tied: rows(`SELECT status, external_city_id FROM provider_city_mappings WHERE address_city_id=${city} ORDER BY id DESC LIMIT 1`)[0] };
        });
        const match = one(`SELECT MAX(id) FROM provider_city_mappings WHERE address_city_id=${city}`) || made('provider_city_mappings', { provider: 'torod_point', address_city_id: city, external_city_id: carried, country_code: 'SA', status: 'approved', method: 'manual', approved_slot: 1, approved_by: 1, approved_at: 'NOW()', ...now });
        await step('BT-4ff472b4aa', 'a city is untied from the city of the carrier at the second press', ['approved', 'retired'], async () => {
            const was = one(`SELECT status FROM provider_city_mappings WHERE id=${match}`);
            await go(`${F}/torod-point/matching`);
            await press(page.locator(`form[action*="/mappings/${match}/retire"] [data-feature="BT-4ff472b4aa"]`));

            return [was, one(`SELECT status FROM provider_city_mappings WHERE id=${match}`)];
        });
        rows(`DELETE FROM provider_city_mappings WHERE address_city_id=${city}`);
        rows(`DELETE FROM provider_cities WHERE external_id='${carried}'`);
        rows(`DELETE FROM address_cities WHERE id=${city}`);
        rows(`DELETE FROM address_regions WHERE id=${region}`);
        artisan('cache:clear');
    },
    costs: async () => {
        const C = '/admin/operational-costs';
        /** The arrow beside a question puts the question back to what it was before anything was asked. */
        const resets = (id, scenario, address, asked, to) => step(id, scenario, { asked: true, back: `${C}${to}` }, async () => {
            await go(`${C}${address}?${asked}`);
            const before = page.url().includes(asked.split('&')[0]);
            await Promise.all([page.waitForURL((url) => !url.search.includes(asked.split('&')[0]), { waitUntil: 'load' }), seen(id).click()]);

            return { asked: before, back: page.url().replace(BASE, '') };
        });
        await resets('BT-fa7ae5d230', 'the question to the costs is taken back', '', 'from=2020-01-01&to=2020-02-01', '');
        await resets('BT-35ae368ae0', 'the question to the profit is taken back', '/profit', 'from=2020-01-01&to=2020-02-01&dimension=product', '/profit?dimension=product');
        await resets('BT-ad827b2642', 'the question to the costs of the goods is taken back', '/product-costs', 'q=nothing', '/product-costs');
        await resets('BT-c33b8508ab', 'the question to the contracts is taken back', '/contracts', 'status=archived', '/contracts');
        await resets('BT-fc232b7b9f', 'the question to the entries is taken back', '/entries', 'state=estimated', '/entries?view=all');

        const contract = made('operational_cost_contracts', { party_type: 'fulfillment_provider', provider_code: 'torod_point', party_name: tick, version: 1, currency: 'SAR', effective_from: '2026-01-01', status: 'draft', created_by: 1, ...now });
        const rule = made('operational_cost_rules', { contract_id: contract, service_type: 'picking', label: tick, calc_method: 'fixed', params: '{"amount":"3"}', currency: 'SAR', priority: 100, is_active: 1, ...now });
        await leads('BT-051ed573b3', 'the pencil on a price of a contract leads to it', `${C}/contracts/${contract}`, `[href*="/rules/${rule}/"]`, () => `${C}/contracts/${contract}/rules/${rule}/edit`, () => tick);
        await removes('BT-4ce8e2f722', 'a price of a contract is taken away once that is confirmed', `${C}/contracts/${contract}`, 'operational_cost_rules', () => rule, async () => { page.once('dialog', (dialog) => dialog.accept()); await press(seen('BT-4ce8e2f722')); });
        rows(`DELETE FROM operational_cost_contract_revisions WHERE contract_id=${contract}`);
        rows(`DELETE FROM operational_cost_contracts WHERE id=${contract}`);

        const [{ id: order, day }] = rows("SELECT id, DATE(created_at) day FROM orders WHERE seller_is='admin' AND order_status='delivered' AND currency_code='SAR' ORDER BY id DESC LIMIT 1");
        const days = `from=${day}&to=${day}`;
        const anEntry = (component, kind, amount, state) => made('operational_cost_entries', { dedupe_key: `tick-${Math.random()}`, slot_key: `tick-${Math.random()}`, subject_type: 'order', subject_id: order, order_id: order, sales_channel: 'store', period_date: day, cost_component: component, cost_class: kind, state, is_effective: 1, amount, currency: 'SAR', fx_rate: 1, base_amount: amount, base_currency: 'SAR', quantity: 1, unit_amount: amount, allocation_status: 'direct', source: 'manual', note: tick, occurred_at: `${day} 10:00:00`, ...now });
        const [counted, heavier] = [anEntry('picking', 'fulfillment', 4, 'actual'), anEntry('payment_gateway', 'payment_fee', 9, 'actual')];
        await leads('BT-afd9ac71c8', 'the arrow of an entry leads to it', `${C}/entries?${days}`, `[href$="/entries/${counted}"]`, () => `${C}/entries/${counted}`, () => tick);
        await step('BT-09a25bfc70', 'an entry is approved from the list, by the one who is signed in', { before: 'NULL', after: '1' }, async () => {
            const who = () => String(one(`SELECT approved_by FROM operational_cost_entries WHERE id=${counted}`) ?? 'NULL');
            const before = who();
            await go(`${C}/entries?${days}`);
            await press(page.locator(`form[action$="/entries/${counted}/approve"] [data-feature="BT-09a25bfc70"]`));

            return { before, after: who() };
        });
        await step('BT-bd51adba84', 'a vial that is touched shows what its kind of cost is made of, and the one before it is shut', { opened: true, alone: 1, pressed: 'true' }, async () => {
            await go(`${C}?${days}`);
            const vial = at('BT-bd51adba84', '[aria-pressed="false"]').locator('visible=true').first();
            const kind = await vial.getAttribute('aria-controls');
            await page.locator(`[data-k-vial][aria-controls="${kind}"]`).click();
            await pause(500);

            return { opened: await isShown(`#${kind}`), alone: await page.locator('[data-k-vial-parts]').locator('visible=true').count(), pressed: await page.locator(`[data-k-vial][aria-controls="${kind}"]`).getAttribute('aria-pressed') };
        });
        await step('BT-211353feb8', 'other days of the costs are asked for by the button that then appears', { hidden: true, asked: true, none: true }, async () => {
            await go(`${C}?${days}`);
            const button = at('BT-211353feb8').first();
            const hidden = !await button.isVisible();
            const costs = await page.locator('[data-k-vial]').count();
            const asked = page.locator('[data-k-cost-ask]');
            await asked.locator('[name=from]').evaluate((field) => { field.value = '2019-03-01'; field.dispatchEvent(new Event('input', { bubbles: true })); field.dispatchEvent(new Event('change', { bubbles: true })); });
            await asked.locator('[name=to]').evaluate((field) => { field.value = '2019-03-31'; field.dispatchEvent(new Event('input', { bubbles: true })); field.dispatchEvent(new Event('change', { bubbles: true })); });
            await pause(400);
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), button.click()]);
            const { searchParams } = new URL(page.url());

            return { hidden, asked: searchParams.get('from') === '2019-03-01' && searchParams.get('to') === '2019-03-31', none: costs > 0 && await page.locator('[data-k-vial]').count() < costs || costs };
        });
        await leads('BT-e7dcc2a031', 'the arrow over what stays leads to the profit of the same days', `${C}?${days}`, '', () => `${C}/profit?${days}&seller=0`);
        rows(`DELETE FROM operational_cost_entries WHERE id IN (${counted},${heavier})`);

        const costless = aProduct({ purchase_price: 0, current_stock: 900000, variation: '[]' });
        await step('BT-b36b933219,FM-704f58da59', 'a product without a cost is chosen from the list, and what was paid for it is written down', { chosen: true, quantity_received: '7', cost: 2.5, currency: 'SAR' }, async () => {
            await go(`${C}/product-costs`);
            const link = seen('BT-b36b933219', `[data-k-cost-of="${costless}"]`);
            const product = costless;
            await link.click();
            await pause(900);
            const chosen = await page.inputValue('#product_id') === product;
            await page.selectOption('#location_id', { index: 1 }).catch(() => page.selectOption('#location_id', { index: 0 }));
            for (const [name, value] of [['quantity', '7'], ['unit_cost', '2.5'], ['currency', 'SAR'], ['reference', tick]]) await page.fill(`#${name}`, value);
            await page.selectOption('#source_type', { index: await page.locator('#source_type option').count() > 1 && !await page.locator('#source_type option').first().getAttribute('value') ? 1 : 0 });
            await press(at('FM-704f58da59').locator('[type=submit]').first());
            const [layer] = rows(`SELECT quantity_received, unit_cost, currency FROM inventory_cost_layers WHERE product_id=${product} ORDER BY id DESC LIMIT 1`);

            return { chosen, quantity_received: layer?.quantity_received, cost: Number(layer?.unit_cost), currency: layer?.currency };
        });
        const layer = one('SELECT MAX(id) FROM inventory_cost_layers') || made('inventory_cost_layers', { inventory_location_id: 1, product_id: 13, variant_key: '', source_type: 'opening_balance', dedupe_key: tick, received_at: 'NOW()', quantity_received: 4, quantity_remaining: 4, unit_cost: 12.5, currency: 'SAR', ...now });
        await leads('BT-72da98ef62', 'a batch of goods in the picture leads to its page', `${C}/product-costs`, `[href$="/product-costs/${layer}"]`, () => `${C}/product-costs/${layer}`, () => one(`SELECT name FROM products WHERE id=(SELECT product_id FROM inventory_cost_layers WHERE id=${layer})`));
        rows(`DELETE FROM inventory_cost_layers WHERE id=${layer}`);
        rows(`DELETE FROM products WHERE id=${costless}`);
        await step('BT-ff440dd42b', 'one more line is laid under the lines of an invoice at every press, empty and with names of its own', { more: 6, empty: true, itsOwn: true }, async () => {
            await go(`${C}/invoices/create`);
            const lines = page.locator('[data-repeat="items"] tbody > tr');
            const before = await lines.locator('visible=true').count();
            for (let turn = 0; turn < 6; turn++) { await seen('BT-ff440dd42b').click(); await pause(150); }
            const names = await lines.locator('input, select').evaluateAll((all) => all.map((field) => field.name));

            return { more: await lines.locator('visible=true').count() - before, empty: await lines.last().locator('input:not([type=hidden])').evaluateAll((all) => all.every((field) => field.value === '')), itsOwn: new Set(names).size === names.length };
        });
    },
    syria: async () => {
        const [{ id: order }] = rows("SELECT id FROM orders WHERE storefront_country='SY' AND order_status='confirmed' AND order_type='default_type' ORDER BY id DESC LIMIT 1");
        const was = one(`SELECT delivery_type FROM orders WHERE id=${order}`);
        rows(`UPDATE orders SET delivery_type='third_party_delivery' WHERE id=${order}`);
        const switched = made('business_settings', { type: 'delivery_syria', value: '{"status":1}', ...now });
        const rate = made('delivery_syria_governorate_rates', { governorate: tick, code: 9901, base_cost: 100, ...now });
        artisan('cache:clear');
        // Nothing is handed to the courier here: the window is opened, not sent.
        await opens('BT-a6bdc49db0', 'an order for Syria is made ready for the courier in a window that knows the order and the places it goes to', `/admin/orders/details/${order}`, { holds: async (window) => await window.locator('[name=order_id]').inputValue() === order && await window.locator('[name=governorate_code] option[value="9901"]').count() === 1 });
        rows(`DELETE FROM delivery_syria_governorate_rates WHERE id=${rate}`);
        rows(`DELETE FROM business_settings WHERE id=${switched}`);
        rows(`UPDATE orders SET delivery_type=${was === null || was === 'NULL' ? 'NULL' : `'${was}'`} WHERE id=${order}`);
        artisan('cache:clear');
    },
//GROUPS
};

(async () => {
    const browser = await launch();
    page = await signIn(browser, 'owner');
    page.setDefaultTimeout(20000);
    page.setDefaultNavigationTimeout(90000);
    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); process.exitCode = 1; } }
    console.log(`${count()} checks, ${faults().length} faults`);
    await browser.close();
    process.exit(faults().length || process.exitCode ? 1 : 0);
})();
