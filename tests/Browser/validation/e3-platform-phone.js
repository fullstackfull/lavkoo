// The platform administration of the phone: the second factor, a product from nothing to the shelf, an offer, a coupon and a theme in each market, a capability for each act, no new power for an account that was there before,
// and no road at all to what the owner has not opened (level 3). What was done is read from the website a customer opens and from the database, the figures before and after from the audit trail.
//
//   w js e3-platform-phone.js [KW EG ...] [--record]
const { BASE, launch, rows, artisan, judge } = require('./lib');
const { OF, shopOf } = require('./shopper');
const { API, phone, form, image, grant, enrol, operator } = require('./phone');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const one = (question) => rows(question)[0];
const DAY = 86400000;
const day = (after) => new Date(Date.now() + after * DAY).toISOString().slice(0, 10);

const said = ({ status, code, reason }) => [status, code, reason].filter((word) => word !== null).join(' ');
const lastAct = (market, act) => one(`select action, market, context from platform_admin_audit_logs where action like '%${act}%' and market = '${market}' order by id desc limit 1`);

const OPERATOR = { role: 'platform admin' };

const theMarket = async (browser, market, owner, fresh) => {
    const { check, faults, count } = judge('e3-platform-phone', { market, device: 'the platform app by its API, the website on a desktop 1440' });
    const act = (method, address, body) => phone(owner.token, method, address, body);
    const at = `?market=${market}`;
    const { decimals, currency } = OF[market];
    const amount = (figure) => figure.toFixed(decimals);
    const site = shopOf(market);
    const mark = Date.now().toString(36).slice(-6).toUpperCase();
    await fresh();

    // A product, from nothing to the shelf.
    const list = await act('GET', `/own-products${at}`);
    const category = list.said.meta?.categories?.[0]?.id;
    const made = await act('POST', `/own-products${at}`, form({ 'words[en][name]': `Phone soap ${mark}`, 'words[sa][name]': `صابون الهاتف ${mark}`, 'words[en][description]': 'Written on the phone', code: `PH${mark}${market}`, category_id: category, picture: image() }));
    const id = made.data?.id;
    const row = () => one(`select status, unit_price, current_stock, storefront_country, added_by, code from products where id = ${id ?? 0}`);
    if (!check('a product is made hidden, without a price and without stock', [['POST', `${API}/own-products`]], [true, { status: '0', stock: '0', price: 0, market }], [made.status < 300, { status: row()?.status, stock: row()?.current_stock, price: Number(row()?.unit_price), market: row()?.storefront_country }], { ...OPERATOR, note: JSON.stringify(made.said).slice(0, 500) })) return { market, checks: count(), faults: faults().length };
    check('a product without a price is not shown', [['POST', `${API}/own-products/1/visibility`]], '409 not_possible product_has_no_price', said(await act('POST', `/own-products/${id}/visibility`, { state: 'visible' })), OPERATOR);

    const price = { KW: 3.125, BH: 3.125, OM: 3.125, EG: 312.5, SY: 31250 }[market] ?? 31.25;
    const figures = async () => (await act('GET', `/own-products/${id}/figures`)).data;
    const seenOf = (read) => ({ price: read.price, discount: read.discount, discount_type: read.discount_type, variants: (read.variants ?? []).map(({ key, price: figure }) => ({ key, price: figure })) });
    const before = await figures();
    const priced = await act('POST', `/own-products/${id}/price`, { price: amount(price), discount: amount(0), discount_type: 'flat', seen: seenOf(before) });
    const read = await figures();
    check('a price is written in the money of the market', [['POST', `${API}/own-products/1/price`], ['GET', `${API}/own-products/1/figures`]], [200, currency, amount(price), price], [priced.status, read.currency, read.price, Number(row().unit_price)], { ...OPERATOR, note: `${said(priced)} ${JSON.stringify([before, priced.said]).slice(0, 600)}` });
    const tooFine = await act('POST', `/own-products/${id}/price`, { price: `${amount(price)}5`, discount: amount(0), discount_type: 'flat', seen: seenOf(read) });
    const late = await act('POST', `/own-products/${id}/price`, { price: amount(price * 2), discount: amount(0), discount_type: 'flat', seen: seenOf(before) });
    check('a price finer than the coin, and one written over a figure that was not seen, are refused', [['POST', `${API}/own-products/1/price`]], [true, 409, price], [[409, 422].includes(tooFine.status), late.status, Number(row().unit_price)], { ...OPERATOR, note: `${said(tooFine)} ${said(late)}` });

    const stocked = await act('POST', `/own-products/${id}/stock`, { stock: 40, seen: 0, reason: read.reasons?.[0], note: 'The first count' });
    const movement = one(`select qty_change as moved, balance_after as after from stock_movements where product_id = ${id} order by id desc limit 1`);
    check('a stock is one movement of the ledger', [['POST', `${API}/own-products/1/stock`]], [200, 40, 40, 40], [stocked.status, Number(row().current_stock), Number(movement?.moved), Number(movement?.after)], { ...OPERATOR, note: JSON.stringify([read.reasons, stocked.said]).slice(0, 500) });
    const trail = lastAct(market, 'own_products.stock');
    check('the audit trail says the stock before and after', [['GET', `${API}/audit-logs`]], true, /"before".*0/.test(trail?.context ?? '') && /"after".*40/.test(trail?.context ?? ''), { ...OPERATOR, note: JSON.stringify(trail) });

    const shown = await act('POST', `/own-products/${id}/visibility`, { state: 'visible' });
    const slug = one(`select slug from products where id = ${id}`).slug;
    const page = await browser.newPage();
    const opened = await page.goto(`${site}/product/${slug}`, { waitUntil: 'domcontentloaded' });
    const words = (await page.locator('body').innerText()).replaceAll(',', '').replaceAll('٫', '.');
    check('customers of the market see the product at its price', [['POST', `${API}/own-products/1/visibility`], ['GET', '/product/{slug}']], [200, 200, true, true], [shown.status, opened.status(), words.includes(mark), words.includes(amount(price))], { ...OPERATOR, note: `${said(shown)} ${amount(price)} ${words.slice(0, 200)}` });
    const beside = market === 'SA' ? `${BASE}/ae` : BASE;
    const elsewhere = await (await browser.newContext()).newPage();
    const there = await elsewhere.goto(`${beside}/product/${slug}`, { waitUntil: 'domcontentloaded' });
    check('the next market does not sell it', [['GET', '/product/{slug}']], false, there.status() === 200 && elsewhere.url().includes(slug) && (await elsewhere.locator('body').innerText()).includes(`Phone soap ${mark}`), { ...OPERATOR, note: `${there.status()} ${elsewhere.url()}` });

    // An offer.
    const offer = await act('POST', `/offers${at}`, form({ kind: 'flash_deal', 'words[en]': `Phone offer ${mark}`, start_date: day(-1), end_date: day(5), picture: image(1200) }));
    const offerId = offer.data?.id;
    const early = await act('POST', `/offers/${offerId}/state${at}`, { stamp: offer.data?.stamp, state: 'active' });
    const filled = await act('POST', `/offers/${offerId}/products${at}`, { add: [id] });
    const foreign = one(`select id from products where storefront_country <> '${market}' and status = 1 limit 1`).id;
    const stranger = await act('POST', `/offers/${offerId}/products${at}`, { add: [Number(foreign)] });
    const switched = await act('POST', `/offers/${offerId}/state${at}`, { stamp: filled.data?.stamp, state: 'active' });
    check('an offer is prepared switched off, takes products of its market alone and is switched on', [['POST', `${API}/offers`], ['POST', `${API}/offers/1/products`], ['POST', `${API}/offers/1/state`]], [true, 'draft', true, 200, true, 200, '1'],
        [offer.status < 300, offer.data?.state, early.reason === 'offer_has_no_products', filled.status, stranger.status >= 400, switched.status, one(`select status from flash_deals where id = ${offerId ?? 0}`)?.status], { ...OPERATOR, note: [offer, early, filled, stranger, switched].map(said).join(' | ') + JSON.stringify(offer.said).slice(0, 400) });
    const deal = await page.goto(`${site}/flash-deals/${offerId}`, { waitUntil: 'domcontentloaded' });
    check('customers of the market see the offer with the product', [['GET', '/flash-deals/{id}']], [200, true], [deal.status(), (await page.locator('body').innerText()).includes(mark)], { ...OPERATOR, note: page.url() });
    const off = await act('POST', `/offers/${offerId}/state${at}`, { stamp: switched.data?.stamp, state: 'draft' });
    for (const other of switched.data?.stood_down ?? []) {
        const { data } = await act('GET', `/offers/${other}${at}`);
        await act('POST', `/offers/${other}/state${at}`, { stamp: data?.stamp, state: 'active' });
    }
    check('an offer is switched off again', [['POST', `${API}/offers/1/state`]], [200, '0'], [off.status, one(`select status from flash_deals where id = ${offerId ?? 0}`)?.status], { ...OPERATOR, note: said(off) });

    // A coupon.
    const tenth = { title: `Phone coupon ${mark}`, code: `PC${mark}${market}`, discount_type: 'amount', discount: amount(price / 10), min_purchase: amount(price), limit: 3, start_date: day(-1), expire_date: day(5) };
    const draft = await act('POST', `/coupon-drafts${at}`, tenth);
    const coupon = () => one(`select id, status, discount, min_purchase, storefront_country from coupons where code = '${tenth.code}'`);
    const on = await act('GET', `/coupons${at}&per_page=50`);
    const mine = (on.data ?? []).find((each) => each.code === tenth.code);
    const live = await act('POST', `/coupons/${mine?.id}/state${at}`, { stamp: mine?.stamp, state: 'active' });
    check('a coupon is stored switched off in the money of the market, and then switched on', [['POST', `${API}/coupon-drafts`], ['GET', `${API}/coupons`], ['POST', `${API}/coupons/1/state`]], [true, 200, '1', Number(amount(price / 10)), price], [draft.status < 300, live.status, coupon()?.status, Number(coupon()?.discount), Number(coupon()?.min_purchase)],
        { ...OPERATOR, note: `${said(draft)} ${said(live)} ${JSON.stringify([draft.said, mine, live.said]).slice(0, 700)}` });
    await act('POST', `/coupons/${mine?.id}/state${at}`, { stamp: live.data?.stamp, state: 'draft' });

    await fresh();
    // The theme: a word on the first page, kept, published, seen, and the version of before brought back.
    const publication = await act('GET', `/theme-publication${at}`);
    if (!publication.data?.live?.web || publication.data.markets?.some((each) => each !== market)) {
        console.log(`note  ${market} has no theme of its own in use: ${said(publication)} ${JSON.stringify(publication.data ?? publication.said).slice(0, 300)}`);
        const starts = await act('GET', `/theme-starts${at}`);
        check('a market without a theme of its own is told so and shown what it can begin with', [['GET', `${API}/theme-publication`], ['GET', `${API}/theme-starts`]], [200, true], [starts.status, (starts.data?.starters ?? []).length > 0], { ...OPERATOR, note: JSON.stringify(starts.said).slice(0, 400) });
    } else {
        const live1 = publication.data.live;
        let home = await act('GET', `/theme-draft${at}&page=home`);
        const begun = home.status === 404 ? await act('POST', `/theme-draft${at}`, {}) : null;
        if (begun) home = await act('GET', `/theme-draft${at}&page=home`);
        let changed = null;
        for (const section of (home.data?.sections ?? []).filter(({ is_visible: isVisible }) => isVisible)) {
            const { data } = await act('GET', `/theme-sections/${section.id}${at}`);
            const field = (data?.fields ?? []).find(({ key, type }) => type === 'text' && /title|heading/.test(key));
            if (!field) continue;
            const fields = Object.fromEntries((field.languages.length ? field.languages : [field]).map(({ key }) => [key, `Phone ${mark}`]));
            const answer = await act('POST', `/theme-sections/${section.id}/words${at}`, { stamp: home.data.stamp, fields });
            changed = { section, field, answer };
            break;
        }
        const ready = await act('GET', `/theme-publication${at}`);
        const published = await act('POST', `/theme-publication${at}`, { draft_id: ready.data?.draft?.id ?? home.data?.draft_id, stamp: ready.data?.draft?.stamp ?? changed?.answer.data?.stamp, seen: { web: live1.web?.id ?? live1.web, app: live1.app?.id ?? live1.app ?? null }, note: 'A walk through the test world' });
        await page.goto(site || BASE, { waitUntil: 'domcontentloaded' });
        const isSeen = (await page.content()).includes(`Phone ${mark}`);
        check('a title of the home page is changed in the draft, published and seen by customers', [['POST', `${API}/theme-draft`], ['POST', `${API}/theme-sections/1/words`], ['POST', `${API}/theme-publication`]], [200, 200, true], [changed?.answer.status ?? null, published.status, isSeen],
            { ...OPERATOR, note: `${changed ? `${changed.section.label} ${JSON.stringify(changed.field)} ${said(changed.answer)} ${JSON.stringify(changed.answer.said)}` : 'no section with a title'} | ${said(published)} ${JSON.stringify(published.said)} | ${JSON.stringify(ready.data)}`.slice(0, 1600) });
        const standing = (await act('GET', `/theme-draft${at}&page=home`)).data?.draft_id ?? null;
        const back = await act('POST', `/theme-versions/${live1.web?.id ?? live1.web}/restoration${at}`, { draft_id: standing });
        const next = await act('GET', `/theme-publication${at}`);
        const again = await act('POST', `/theme-publication${at}`, { draft_id: next.data?.draft?.id, stamp: next.data?.draft?.stamp, seen: { web: next.data?.live?.web?.id ?? next.data?.live?.web, app: next.data?.live?.app?.id ?? next.data?.live?.app ?? null }, note: 'Back as it was' });
        await page.goto(site || BASE, { waitUntil: 'domcontentloaded' });
        check('the version of before is brought back and published', [['POST', `${API}/theme-versions/1/restoration`], ['POST', `${API}/theme-publication`]], [true, 200, false], [back.status < 300, again.status, (await page.content()).includes(`Phone ${mark}`)], { ...OPERATOR, note: `${said(back)} ${JSON.stringify(back.said).slice(0, 300)} | ${said(again)} ${JSON.stringify(again.said).slice(0, 300)}` });
    }
    await act('POST', `/own-products/${id}/visibility`, { state: 'hidden' });
    await page.close();

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const { check, faults, count } = judge('e3-platform-phone', { market: 'KW', device: 'the platform app by its API' });
    const capabilities = artisan('gcc:platform-admin:grant', '--help').replace(/\s+/g, ' ').match(/includes: ([a-z_, ]+)\. Leave/)[1].split(', ');
    const asking = '--owner-approval=docs/gcc/DECISIONS.md, 2026-12-26, a walk through the test world';
    const id = (email) => Number(one(`select id from admins where email = '${email}'`).id);

    // A world that was emptied before 2026-12-27 lost the one row its migration had written for the chain of the trail.
    rows('insert ignore into platform_admin_audit_tail (id) values (1)');
    // The owner, with everything there is to give.
    console.log(grant(1, '--confirm-owner', '--level=2', `--capabilities=${capabilities.join()}`, asking).slice(0, 200));
    const spare = enrol(1);
    const owner = await operator('owner@world.test', spare);
    const wrong = await phone(null, 'POST', '/auth/login', { email: 'owner@world.test', password: 'not the password', device_name: 'x' });
    check('a password alone opens no session; the second factor does', [['POST', `${API}/auth/login`], ['POST', `${API}/auth/mfa`]], [200, true, false, 200, true, 401], [owner.door.status, owner.door.data?.mfa_required ?? null, Boolean(owner.door.data?.token), owner.opened.status, Boolean(owner.token), wrong.status], OPERATOR);
    const unproven = await phone(owner.token, 'POST', `/own-products/${one("select id from products where added_by = 'admin' and storefront_country = 'KW' and product_type = 'physical' order by id limit 1").id}/price`, { price: '1.000', discount: '0.000', discount_type: 'flat', seen: {} });
    check('a price asks for the second factor again', [['POST', `${API}/own-products/1/price`]], '403 step_up_required', said(unproven), OPERATOR);
    let codes = spare;
    let proven = 0;
    const fresh = async () => {
        if (Date.now() - proven < 60000) return;
        if (!codes.length) {
            codes = enrol(1);
            Object.assign(owner, await operator('owner@world.test', codes));
        }
        const status = await owner.prove();
        if (status !== 200) throw new Error(`the second factor was not taken: ${status}`);
        proven = Date.now();
    };

    // An account that was there before: a grant that names nothing.
    const old = id('staff1.kw@world.test');
    grant(old, '--countries=KW');
    const veteran = await operator('staff1.kw@world.test', enrol(old));
    const holds = (await phone(veteran.token, 'GET', '/me')).data?.capabilities ?? [];
    const NEW = [['GET', '/own-products?market=KW'], ['POST', '/own-products?market=KW'], ['POST', '/own-products/1/price'], ['POST', '/own-products/1/stock'], ['GET', '/own-products/1/figures'], ['GET', '/offers?market=KW'], ['POST', '/offers?market=KW'], ['POST', '/offers/1/state?market=KW'], ['GET', '/coupons?market=KW'],
        ['POST', '/coupons/1/state?market=KW'], ['GET', '/themes'], ['POST', '/theme-publication?market=KW'], ['POST', '/theme-draft?market=KW'], ['GET', '/product-sets?market=KW'], ['POST', '/orders/1/step'], ['GET', '/orders?market=KW'], ['GET', '/reports?market=KW'], ['GET', '/exports/orders?market=KW']];
    const refused = [];
    for (const [method, address] of NEW) refused.push([address, said(await phone(veteran.token, method, address, method === 'POST' ? {} : undefined))]);
    check('an account that names no capability has the five of before and no new one', NEW.map(([method, address]) => [method, API + address.split('?')[0]]), [['overview', 'markets', 'alerts', 'audit', 'sessions'], NEW.map(([, address]) => [address, '403 capability_not_allowed'])], [holds, refused], OPERATOR);

    // One capability, one market, one role.
    const oneAct = id('staff3.kw@world.test');
    grant(oneAct, '--countries=KW', '--level=2', '--capabilities=own_products,product_figures,product_prices', asking);
    const pricer = await operator('staff3.kw@world.test', enrol(oneAct));
    await pricer.prove();
    const [here, there] = ['KW', 'AE'].map((market) => one(`select id from products where added_by = 'admin' and storefront_country = '${market}' and product_type = 'physical' and status = 1 and (variation is null or variation in ('', '[]')) and unit_price > 0 order by id limit 1`).id);
    const read = (await phone(pricer.token, 'GET', `/own-products/${here}/figures`)).data;
    const same = { price: read?.price, discount: read?.discount, discount_type: read?.discount_type, variants: [] };
    const allowed = await phone(pricer.token, 'POST', `/own-products/${here}/price`, { ...same, seen: same });
    const others = [await phone(pricer.token, 'POST', `/own-products/${here}/stock`, { stock: 1 }), await phone(pricer.token, 'POST', `/own-products/${here}/visibility`, { state: 'hidden' }), await phone(pricer.token, 'GET', '/offers?market=KW'), await phone(pricer.token, 'GET', `/own-products/${there}/figures`), await phone(pricer.token, 'GET', '/own-products?market=AE')];
    check('who may set prices in Kuwait sets prices in Kuwait and nothing else', [['POST', `${API}/own-products/1/price`], ['POST', `${API}/own-products/1/stock`]], ['200', '403 capability_not_allowed', '403 capability_not_allowed', '403 capability_not_allowed', '404 product_not_found', true], [said(allowed), ...others.slice(0, 4).map(said), others[4].status === 403], { ...OPERATOR, note: JSON.stringify([allowed.said, others[4].said]).slice(0, 500) });
    const cashier = id('staff8.kw@world.test');
    grant(cashier, '--countries=KW', '--level=2', '--capabilities=own_products,product_figures,product_prices', asking);
    const outside = await operator('staff8.kw@world.test', enrol(cashier));
    check('a capability does not give what the role at the panel withholds', [['GET', `${API}/own-products`]], '403 panel_permission_missing', said(await phone(outside.token, 'GET', '/own-products?market=KW')), OPERATOR);
    const beyond = [artisan('gcc:platform-admin:grant', String(old), '--countries=KW', '--level=3', asking), artisan('gcc:platform-admin:grant', String(old), '--countries=KW', '--level=2', '--capabilities=product_prices')];
    check('level 3 is not given to anybody, and level 2 not without a written approval', [['POST', `${API}/auth/login`]], [1, []], [Number(one(`select level from platform_admin_grants where admin_id = ${old}`).level), beyond.filter((words) => /may use the platform admin API/.test(words))], { ...OPERATOR, note: beyond.join(' ').slice(0, 400) });

    // Level 3: what has no road, with everything there is in hand.
    await fresh();
    const order = one("select id, order_status from orders where storefront_country = 'KW' and seller_is = 'admin' and order_status in ('pending','confirmed','processing','out_for_delivery') order by id desc limit 1") ?? one("select id, order_status from orders where storefront_country = 'KW' and order_status in ('pending','confirmed') order by id desc limit 1");
    const ends = [];
    for (const to of ['delivered', 'canceled', 'returned', 'failed']) ends.push((await phone(owner.token, 'POST', `/orders/${order.id}/step`, { from: order.order_status, to })).status);
    const closed = [];
    for (const [method, address] of [['POST', '/returns/1/refund'], ['POST', '/refunds/1'], ['POST', '/orders/1/refund'], ['POST', '/markets/KW/open'], ['POST', '/markets/KW'], ['POST', '/grants'], ['POST', '/configuration'], ['POST', '/legal'], ['POST', '/customers/1/wallet'], ['POST', '/sellers/1/payouts'], ['POST', '/messages'], ['POST', '/campaign-drafts/1/state']]) closed.push((await phone(owner.token, method, `${address}?market=KW`, {})).status);
    check('the end of an order, refunds, opening a market, permissions, keys, law and messages have no road', [['POST', `${API}/orders/1/step`]], [[422, 422, 422, 422], true, order.order_status], [ends, closed.every((status) => [404, 405].includes(status)), one(`select order_status from orders where id = ${order.id}`).order_status], { ...OPERATOR, note: JSON.stringify(closed) });
    const told = [{ market: 'the platform', checks: count(), faults: faults().length }];

    for (const market of MARKETS.length ? MARKETS : Object.keys(OF)) {
        try { told.push(await theMarket(browser, market, owner, fresh)); } catch (fault) { console.log(`FAULT ${market} the script stopped: ${fault.stack.slice(0, 700)}`); told.push({ market, stopped: true }); }
    }
    check('the chain of the audit trail is whole', [['GET', `${API}/audit-logs`]], true, !/broken|does not|mismatch|FAIL/i.test(artisan('gcc:platform-admin:audit:verify')), { ...OPERATOR, note: artisan('gcc:platform-admin:audit:verify').slice(0, 300) });
    const left = await phone(owner.token, 'POST', '/auth/logout');
    check('who signs out is out', [['POST', `${API}/auth/logout`]], [true, 401], [left.status < 300, (await phone(owner.token, 'GET', '/me')).status], OPERATOR);
    console.log(JSON.stringify(told));
    await browser.close();
})();
