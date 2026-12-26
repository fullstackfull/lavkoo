// What the marketing desk of a market makes in its panel, seen by the shoppers of that market and by no other, and gone when it is stopped or at its end: coupons, a flash deal,
// the deal of the day, the clearance sale, a banner, a push, the word to those who wait for goods, the reminder of a left basket and the newsletter, the last two only to those who agreed.
//
//   w js e2-marketing.js [KW EG ...] [--record]
const zlib = require('zlib');
const { BASE, PASSWORD, launch, signIn: atTheDesk, visitor, shot, rows, judge, artisan } = require('./lib');
const S = require('./shopper');

const OUTSIDE = process.env.WORLD_OUTSIDE;

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const ALL = Object.keys(S.OF);
const day = (more) => new Date(Date.now() + more * 86400000).toISOString().slice(0, 10);

/** A picture of one colour, so that nothing of anybody is uploaded. */
const picture = (width, height) => {
    const crc = (bytes) => { let sum = ~0; for (const byte of bytes) { sum ^= byte; for (let bit = 0; bit < 8; bit++) sum = (sum >>> 1) ^ (0xEDB88320 & -(sum & 1)); } return ~sum >>> 0; };
    const part = (name, data) => {
        const body = Buffer.concat([Buffer.from(name), data]);
        const [size, check] = [Buffer.alloc(4), Buffer.alloc(4)];
        size.writeUInt32BE(data.length); check.writeUInt32BE(crc(body));
        return Buffer.concat([size, body, check]);
    };
    const head = Buffer.alloc(13);
    head.writeUInt32BE(width, 0); head.writeUInt32BE(height, 4); head.set([8, 2, 0, 0, 0], 8);
    const line = Buffer.concat([Buffer.from([0]), Buffer.alloc(width * 3, 90)]);
    return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), part('IHDR', head), part('IDAT', zlib.deflateSync(Buffer.concat(Array(height).fill(line)))), part('IEND', Buffer.alloc(0))]);
};

/** Fills the form of a panel page and sends what its button sends. */
const send = async (page, where, form, fields, files = {}) => {
    await page.goto(BASE + where, { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => window.jQuery);
    for (const [name, size] of Object.entries(files)) await page.locator(`${form} [name="${name}"]`).setInputFiles({ name: 'plain.png', mimeType: 'image/png', buffer: picture(...size) });
    // A second time for the lists that the first choice asks the server for.
    for (const told of [true, false]) await page.evaluate(([which, values, tell]) => {
        const target = document.querySelector(which);
        for (const [name, value] of Object.entries(values)) {
            const found = [...target.querySelectorAll(`[name="${name}"]:not([type=hidden])`)];
            for (const field of found.length ? found : target.querySelectorAll(`[name="${name}"]`)) {
                if (field.type === 'radio' || field.type === 'checkbox') field.checked = [].concat(value).includes(field.value);
                else if (field.multiple) for (const option of field.options) option.selected = [].concat(value).includes(option.value);
                else field.value = value;
                if (tell) window.jQuery(field).trigger('change');
            }
        }
    }, [form, fields, told]).then(() => page.waitForFunction(([which, values]) => Object.entries(values).every(([name, value]) => {
        const list = document.querySelector(`${which} select[name="${name}"]:not([multiple])`);

        return !list || !list.offsetParent || !value || [...list.options].some((option) => option.value === String(value));
    }), [form, fields], { timeout: 15000 }).catch(() => null)).then(() => page.waitForTimeout(told ? 700 : 0));

    return page.evaluate(async (which) => {
        const target = document.querySelector(which);
        const answer = await fetch(target.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="_token"]').content, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, body: new FormData(target) });
        return `${answer.status} ${(await answer.text()).slice(0, 300)}`;
    }, form);
};
const outside = async (kind, limit = 100) => (await fetch(`${OUTSIDE}/received?kind=${kind}&limit=${limit}`)).json();
const settle = (time) => new Promise((done) => setTimeout(done, time));
const until = async (ask, tries = 12) => { for (; tries > 0; tries--) { const found = await ask(); if (found) return found; await settle(1500); } return null; };

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e2-marketing', { market, device: 'the panel on a desktop 1440, the app by its API, the website' });
    const [small, next] = [market.toLowerCase(), ALL[(ALL.indexOf(market) + 1) % ALL.length]];
    const of = S.OF[market];
    const desk = await atTheDesk(browser, `staff4.${small}`);
    const theirs = await atTheDesk(browser, `staff4.${next.toLowerCase()}`);
    desk.setDefaultTimeout(60000);
    const mark = `${market}${String(Date.now()).slice(-7)}`;
    const people = rows(`select id, email from users where email like 'customer%.${small}@world.test' and is_active = 1 order by id`);
    const [token, elsewhere] = [await S.signIn(market), await S.signIn(next)];
    const app = (method, address, body, who = token, where = market) => S.ask(where, method, address, body, who);
    const goods = rows(`select id, name, slug, unit_price from products where storefront_country = '${market}' and status = 1 and added_by = 'admin' and product_type = 'physical' and current_stock > 3 and variation in ('[]', '') order by unit_price desc limit 3`);
    const has = (said, word) => JSON.stringify(said).includes(word);

    // The word to those who wait, first: it needs goods that are gone. The basket of the coupon lines is the next one.
    const { address } = await S.fill(market, token);
    const lines = (await app('GET', '/cart')).said;
    const worth = lines.reduce((sum, line) => sum + (line.price - line.discount) * line.quantity, 0);
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));

    // Coupons of each kind.
    const coupon = async (kind, more = {}) => {
        const code = `${kind.slice(0, 2).toUpperCase()}${mark}${Object.keys(made).length}`;
        made[code] = await send(desk, '/admin/coupon/add', 'form[action$="/admin/coupon/add"][method=post]', {
            coupon_type: kind, title: `Test ${code}`, code, storefront_country: market, coupon_bearer: 'inhouse', seller_id: '0', customer_id: '0', limit: '5',
            discount_type: 'percentage', discount: '10', min_purchase: '0', max_discount: '100000', start_date: day(-1), expire_date: day(5), ...more,
        });
        const [row] = rows(`select * from coupons where code = '${code}'`);
        if (!row) console.log(`      ${kind} was not made: ${made[code]}`);
        return { code, row };
    };
    const made = {};
    const apply = async (code, who = token, where = market) => {
        const { status, said } = await S.ask(where, 'GET', `/coupon/apply?code=${code}`, null, who);
        return status === 200 ? coins(said.coupon_discount) : `refused: ${typeof said === 'string' ? said : Object.values(said).flat()[0]}`;
    };
    const percent = await coupon('discount_on_purchase');
    check('coupon: made in the panel, it is of this market', [['POST', '/admin/coupon/add']], market, percent.row ? percent.row.storefront_country ?? 'SA' : `nothing was made: ${made[percent.code]}`, { evidence: await shot(desk, `e2-marketing-${market}-coupon`) });
    check('coupon: ten percent of the basket', [['GET', '/api/v1/coupon/apply']], coins(worth / 10), await apply(percent.code));
    check('coupon: the shopper of the next market is refused', [['GET', '/api/v1/coupon/apply']], true, String(await apply(percent.code, elsewhere, next)).startsWith('refused'));
    check('coupon: the list of the app has it here and not there', [['GET', '/api/v1/coupon/list']], [true, false], [has((await app('GET', '/coupon/list?limit=100&offset=1')).said, percent.code), has((await app('GET', '/coupon/list?limit=100&offset=1', null, elsewhere, next)).said, percent.code)]);
    const fixed = await coupon('discount_on_purchase', { discount_type: 'amount', discount: '1', max_discount: '', min_purchase: '2' });
    check('coupon: one unit of the money of the market', [['GET', '/api/v1/coupon/apply']], Math.min(1, worth), await apply(fixed.code));
    const early = await coupon('discount_on_purchase', { start_date: day(2) });
    const dear = await coupon('discount_on_purchase', { discount_type: 'percentage', min_purchase: String(Math.ceil(worth * 3)) });
    const somebody = await coupon('discount_on_purchase', { customer_id: String(people[5].id) });
    check('coupon: not begun, too small a basket, somebody else\'s: all refused', [['GET', '/api/v1/coupon/apply']], [true, true, true], [await apply(early.code), await apply(dear.code), await apply(somebody.code)].map((said) => String(said).startsWith('refused')), { note: [early, dear, somebody].map(({ row }) => (row ? 'made' : 'NOT MADE')).join() });
    const sending = await coupon('free_delivery', { discount_type: 'amount', discount: '', max_discount: '' });
    const first = await coupon('first_order', { limit: '' });
    check('coupon: free delivery takes the cost of the sending', [['GET', '/api/v1/coupon/apply']], true, typeof await apply(sending.code) === 'number', { actual: `${await apply(sending.code)}` });
    const [{ earlier }] = rows(`select count(*) as earlier from orders where is_guest = 0 and storefront_country = '${market}' and customer_id = (select id from users where email = 'customer1.${small}@world.test')`);
    check('coupon: a coupon of the first order is refused to who has ordered here before, and to nobody else', [['GET', '/api/v1/coupon/apply']], Number(earlier) > 0, String(await apply(first.code)).startsWith('refused'), { actual: `${first.row ? 'made' : 'NOT MADE'}, ${await apply(first.code)}` });
    await S.askPanel(desk, `${BASE}/admin/coupon/status/${percent.row.id}/0`, {});
    check('coupon: switched off, it is refused', [['POST', '/admin/coupon/status/{id}/{status}']], true, String(await apply(percent.code)).startsWith('refused'));
    const taken = await S.askPanel(theirs, `${BASE}/admin/coupon/delete/${fixed.row.id}`, { _method: 'delete' });
    check('coupon: the desk of the next market cannot delete it', [['DELETE', '/admin/coupon/delete/{id}']], [404, 1], [taken.status, rows(`select id from coupons where id = ${fixed.row.id}`).length]);

    // A flash deal. The one that ran stands down for it and is switched on again at the end.
    const live = rows(`select f.id from flash_deals f join storefront_entity_visibility v on v.entity_id = f.id and v.entity_type = 'flash_deal' where f.status = 1 and f.deal_type = 'flash_deal' and v.storefront_country = '${market}'`).map(({ id }) => id);
    const deal = { title: `Flash ${mark}`, 'title[]': `Flash ${mark}`, start_date: day(0), end_date: day(3), 'storefront_countries[]': [market] };
    await send(desk, '/admin/deal/flash/add', 'form[action$="/admin/deal/flash"]', deal, { image: [1100, 200] });
    const [flash] = rows(`select * from flash_deals where title = '${deal.title}'`);
    if (check('flash deal: it is made', [['POST', '/admin/deal/flash']], true, Boolean(flash), { evidence: await shot(desk, `e2-marketing-${market}-flash`) })) {
        await desk.goto(`${BASE}/admin/deal/add-product/${flash.id}`, { waitUntil: 'domcontentloaded' });
        await S.askPanel(desk, `${BASE}/admin/deal/add-product/${flash.id}`, { 'product_id[]': goods[0].id });
        await S.askPanel(desk, `${BASE}/admin/deal/status-update`, { id: flash.id, status: 1 });
        const running = async (where, who) => (await app('GET', '/flash-deals', null, who, where)).said?.id;
        check('flash deal: the app of this market has it, the next one does not', [['GET', '/api/v1/flash-deals']], [Number(flash.id), false], [await running(market, token), await running(next, elsewhere) === Number(flash.id)]);
        check('flash deal: its goods', [['GET', '/api/v1/flash-deals/products/{deal_id}']], [Number(goods[0].id)], ((said) => (said.products ?? said).map?.(({ id }) => id))((await app('GET', `/flash-deals/products/${flash.id}?limit=20&offset=1&guest_id=1`)).said));
        const site = await visitor(browser);
        const [here, there] = [await S.open(site, `${S.shopOf(market)}/flash-deals/${flash.id}`).then(() => site.content()), await S.open(site, `${S.shopOf(next)}/flash-deals/${flash.id}`).then(() => site.content())];
        check('flash deal: the page of the website, here and in the next market', [['GET', '/flash-deals/{id}']], [true, false], [here.includes(goods[0].slug), there.includes(goods[0].slug)]);
        await S.open(site, S.shopOf(market));
        check('flash deal: the first page leads to it', [['GET', '/']], true, (await site.content()).includes(`flash-deals/${flash.id}`), { evidence: await shot(site, `e2-marketing-${market}-home`) });
        await site.context().close();
        await S.askPanel(theirs, `${BASE}/admin/deal/status-update`, { id: flash.id, status: 0 });
        check('flash deal: the desk of the next market cannot stop it', [['POST', '/admin/deal/status-update']], '1', String(rows(`select status from flash_deals where id = ${flash.id}`)[0].status));
        await send(desk, `/admin/deal/update/${flash.id}`, `form[action$="/admin/deal/update/${flash.id}"]`, { ...deal, start_date: day(-5), end_date: day(-1) });
        check('flash deal: after its last day it is gone', [['POST', '/admin/deal/update/{id}']], [day(-1), true], [String(rows(`select end_date from flash_deals where id = ${flash.id}`)[0].end_date).slice(0, 10), await running(market, token) !== Number(flash.id)]);
        for (const id of live) await S.askPanel(desk, `${BASE}/admin/deal/status-update`, { id, status: 1 });
    }

    // The deal of the day: one in each market.
    const deals = () => rows(`select p.storefront_country as market, d.id, d.product_id from deal_of_the_days d join products p on p.id = d.product_id where d.status = 1 order by d.id`);
    const [others, own] = [deals().filter((line) => line.market !== market), deals().filter((line) => line.market === market)];
    await send(desk, '/admin/deal/day', 'form[action$="/admin/deal/day"][method=post]', { 'title[]': `Day ${mark}`, product_id: goods[1].id });
    check('deal of the day: the new one runs alone in its market and the others run on', [['POST', '/admin/deal/day']], [[goods[1].id], others.map(({ id }) => id)], [deals().filter((line) => line.market === market).map((line) => line.product_id), deals().filter((line) => line.market !== market).map(({ id }) => id)]);
    check('deal of the day: the app shows it here, another there', [['GET', '/api/v1/dealsoftheday/deal-of-the-day']], [Number(goods[1].id), true], [(await app('GET', '/dealsoftheday/deal-of-the-day')).said.id, (await app('GET', '/dealsoftheday/deal-of-the-day', null, elsewhere, next)).said.id !== Number(goods[1].id)]);
    const [ofTheDay] = deals().filter((line) => line.market === market);
    await S.askPanel(desk, `${BASE}/admin/deal/day-delete`, { id: ofTheDay.id });
    for (const { id } of own) await S.askPanel(desk, `${BASE}/admin/deal/day-status-update`, { id, status: 1 });

    // The clearance sale of the house, whose switch is of all markets and is therefore not this desk's; its goods are.
    const switched = await S.askPanel(desk, `${BASE}/admin/deal/clearance-sale/status-update`, { status: 0 });
    check('clearance: the desk of one market does not switch the sale of all', [['POST', '/admin/deal/clearance-sale/status-update']], true, [403, 404].includes(switched.status), { actual: JSON.stringify(switched).slice(0, 160) });
    const onSale = async (where, who) => ((said) => (said.products ?? []).map(({ id }) => id))((await app('GET', '/products/clearance-sale?limit=100&offset=1&guest_id=1', null, who, where)).said);
    const [setup] = rows("select is_active, duration_start_date <= now() and duration_end_date >= now() as inside, discount_type from stock_clearance_setups where setup_by = 'admin'");
    const put = await S.askPanel(desk, `${BASE}/admin/deal/clearance-sale/add-clearance-product`, { 'productIds[]': goods[2].id, [`discount_amount[${goods[2].id}]`]: 10, [`discount_type[${goods[2].id}]`]: 'percentage' });
    const offered = rows(`select * from stock_clearance_products where product_id = ${goods[2].id}`)[0];
    check('clearance: goods put in the sale are on sale here and not in the next market', [['POST', '/admin/deal/clearance-sale/add-clearance-product'], ['GET', '/api/v1/products/clearance-sale']], [true, true, false], [Boolean(offered), (await onSale(market, token)).includes(Number(goods[2].id)), (await onSale(next, elsewhere)).includes(Number(goods[2].id))], { note: JSON.stringify([setup, put]).slice(0, 300) });
    await S.askPanel(desk, `${BASE}/admin/deal/clearance-sale/clearance-delete/${goods[2].id}`, { _method: 'DELETE' });
    check('clearance: taken out, it is gone', [['DELETE', '/admin/deal/clearance-sale/clearance-delete/{product_id}']], false, (await onSale(market, token)).includes(Number(goods[2].id)));

    // A banner.
    const newest = Number(rows('select coalesce(max(id), 0) as last from banners')[0].last);
    await send(desk, '/admin/banner/list', 'form[action$="/admin/banner/add"]', { banner_type: 'Main Banner', layout: 'full', resource_type: 'custom', url: `${BASE}/`, 'storefront_countries[]': [market] }, { image: [1500, 500] });
    const [banner] = rows(`select * from banners where id > ${newest}`);
    if (check('banner: it is made', [['POST', '/admin/banner/add']], true, Boolean(banner))) {
        await S.askPanel(desk, `${BASE}/admin/banner/status`, { id: banner.id, status: 1 });
        const hangs = async (where, who) => has((await app('GET', '/banners?banner_type=all', null, who, where)).said, banner.photo);
        check('banner: hangs here and not in the next market', [['GET', '/api/v1/banners']], [true, false], [await hangs(market, token), await hangs(next, elsewhere)]);
        await S.askPanel(desk, `${BASE}/admin/banner/status`, { id: banner.id, status: 0 });
        check('banner: switched off, it is gone', [['POST', '/admin/banner/status']], false, await hangs(market, token));
        await S.askPanel(desk, `${BASE}/admin/banner/delete`, { id: banner.id });
    }

    // A push to the phones of the market.
    const title = `Push ${mark}`;
    await send(desk, '/admin/notification/index', 'form[action$="/admin/notification/index"][method=post]', { title, description: 'A test message', 'storefront_countries[]': [market] });
    const pushes = await until(async () => { const found = (await outside('push')).filter((item) => has(item, title)); return found.length ? found : null; });
    const topics = [...new Set((pushes ?? []).map((item) => (typeof item.body === 'string' ? JSON.parse(item.body) : item.body)?.message?.topic))];
    check('push: it leaves for the phones of this market and no other', [['POST', '/admin/notification/index']], true, topics.length > 0 && topics.every((topic) => topic && topic.toLowerCase().includes(small)), { actual: JSON.stringify(topics) });
    const inbox = async (where, who) => has((await app('GET', '/notifications?limit=50&offset=1&guest_id=1', null, who, where)).said, title);
    check('push: the inbox of the app has it here and not there', [['GET', '/api/v1/notifications']], [true, false], [await inbox(market, token), await inbox(next, elsewhere)]);
    const [notice] = rows(`select id from notifications where title = '${title}'`);
    if (notice) {
        await S.askPanel(desk, `${BASE}/admin/notification/update-status`, { id: notice.id, status: 0 });
        check('push: taken back, the inbox has it no more', [['POST', '/admin/notification/update-status']], false, await inbox(market, token));
    }

    // Goods that are gone: one asks to be told, the shelf is filled, and the word goes out once.
    const [gone] = rows(`select id, name, unit_price, current_stock from products where storefront_country = '${market}' and status = 1 and added_by = 'admin' and current_stock = 0 and variation in ('[]', '') limit 1`);
    const [stock] = gone ? [gone] : rows(`select id, name, unit_price, current_stock from products where id = ${goods[2].id}`);
    const shelf = await atTheDesk(browser, `staff3.${small}`);
    const fillTo = (number) => S.askPanel(shelf, `${BASE}/admin/products/update-quantity`, { product_id: stock.id, current_stock: number });
    await fillTo(0);
    const asked = await app('POST', '/cart/product-restock-request', { id: stock.id });
    const waiting = () => rows(`select c.id from restock_product_customers c join restock_products r on r.id = c.restock_product_id where r.product_id = ${stock.id}`).length;
    const waited = waiting();
    const before = (await outside('push')).length;
    await fillTo(30);
    const word = await until(async () => (await outside('push')).slice(0, 100).find((item) => has(item, `restock`) && has(item, String(stock.id))) ?? null, 6);
    check('restock: one waits, and is told when the shelf is filled', [['POST', '/api/v1/cart/product-restock-request'], ['POST', '/admin/products/update-quantity']], [200, 1, 0, '30', true], [asked.status, waited, waiting(), String(rows(`select current_stock from products where id = ${stock.id}`)[0].current_stock), Boolean(word)], { note: `${before} pushes before, ${(await outside('push')).length} after` });
    // The books of the world count what was received less what was sold, and a figure typed in the panel is neither.
    await fillTo(stock.current_stock);
    await shelf.context().close();
    await Promise.all([desk, theirs].map((page) => page.context().close()));

    return { market, checks: count(), faults: faults().length, address: Boolean(address) };
};

/** The sale of the house is one setting of all markets, so the owner opens it; answered is what puts it back as it was. */
const openTheClearance = async (browser) => {
    const owner = await atTheDesk(browser, 'owner');
    const [before] = rows("select * from stock_clearance_setups where setup_by = 'admin'");
    if (!before) {
        const at = (more) => `${day(more).replace(/(\d+)-(\d+)-(\d+)/, '$2/$3/$1')} 12:00:00 AM`;
        await S.askPanel(owner, `${BASE}/admin/deal/clearance-sale/update-config`, { setup_by: 'admin', clearance_sale_duration: `${at(-1)} - ${at(20)}`, discount_type: 'product_wise', discount_amount: 0, offer_active_time: 'always', offer_active_range: '12:00:00 AM - 11:59:59 PM', show_in_homepage: 1 });
    }
    await S.askPanel(owner, `${BASE}/admin/deal/clearance-sale/status-update`, { status: 1 });

    return async () => {
        await S.askPanel(owner, `${BASE}/admin/deal/clearance-sale/status-update`, { status: before?.is_active ?? 0 });
        await owner.context().close();
    };
};

/** The two letters that go to people who agreed, for all markets in one run, because the switches are of the whole platform. */
const theLetters = async (browser, markets) => {
    const owner = await atTheDesk(browser, 'owner');
    const switchTo = (fields) => S.askPanel(owner, `${BASE}/admin/business-settings/abandoned-cart/update`, fields);
    const before = rows("select type, value from business_settings where type like 'abandoned_cart_reminder%'");
    const answer = await switchTo({ status: 1, idle_hours: 1, max_age_hours: 200, minimum_cart_value: 0 });
    console.log('      the reminder is switched on:', JSON.stringify(answer).slice(0, 160));
    for (const market of markets) {
        const { check } = judge('e2-marketing', { market, device: 'the letters in the local post' });
        const [small, of] = [market.toLowerCase(), S.OF[market]];
        // Two people with a basket left yesterday: one agreed to be written to by this shop and one did not.
        const [yes, no] = rows(`select id, email, f_name, l_name, phone from users where email like 'customer%.${small}@world.test' and is_active = 1 and not exists (select 1 from orders o where o.customer_id = users.id and o.created_at > now() - interval 1 day) order by id desc limit 2`);
        const [goods] = rows(`select id, name from products where storefront_country = '${market}' and status = 1 and added_by = 'admin' and product_type = 'physical' and current_stock > 20 and variation in ('[]', '') limit 1`);
        for (const who of [yes, no]) {
            const token = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: who.email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
            who.token = token;
            for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
            await S.ask(market, 'POST', '/cart/add', { id: goods.id, quantity: 1 }, token);
            who.said = await S.ask(market, 'PUT', '/customer/update-profile', { f_name: who.f_name, l_name: who.l_name, phone: who.phone, email: who.email, marketing_consent_email: who === yes ? 1 : 0 }, token);
        }
        rows(`update carts set updated_at = now() - interval 5 hour, created_at = now() - interval 5 hour where customer_id in (${yes.id}, ${no.id}) and is_guest = 0`);
        rows(`delete from abandoned_cart_reminders where customer_id in (${yes.id}, ${no.id})`);
        const posted = new Set((await outside('mail', 500)).map(({ file }) => file));
        const told = artisan('cart:remind-abandoned');
        const mail = (await outside('mail', 500)).filter((item) => !posted.has(item.file) && [yes.email, no.email].includes(item.to));
        check('the left basket: the one who agreed is written to and the other is not', [], [1, 0], [yes, no].map(({ email }) => mail.filter((item) => item.to === email).length), { note: `${told.trim().slice(-600)} ${JSON.stringify(yes.said).slice(0, 160)}` });
        const [letter] = mail;
        if (letter) {
            const body = String(letter.body ?? letter.html ?? '');
            check('the left basket: the letter is of this shop, in its money, and can be stopped', [], [true, true, true], [body.replaceAll('&amp;', '&').includes(goods.name), market === 'SA' || body.includes(`/${small}/`) || body.includes(`storefront=${market}`), body.includes('unsubscribe')], { actual: letter.subject });
            const [back, stop] = ['cart/recover', 'marketing/unsubscribe'].map((word) => body.match(new RegExp(`href="([^"]*${word}[^"]*)"`))?.[1].replaceAll('&amp;', '&'));
            const site = await visitor(browser);
            await S.open(site, back);
            check('the left basket: its button opens the basket in the shop of this market', [['GET', '/cart/recover/{reminder}']], [true, 1], [(await site.locator('body').innerText()).includes(of.currency), rows(`select id from abandoned_cart_reminders where customer_id = ${yes.id} and clicked_at is not null`).length], { actual: site.url(), evidence: await shot(site, `e2-marketing-${market}-left-basket`) });
            await S.open(site, stop);
            const button = site.locator('form[action*="unsubscribe"] button:visible');
            if (await button.count()) await Promise.all([site.waitForNavigation({ waitUntil: 'domcontentloaded' }), button.first().click()]);
            check('the left basket: its last line stops such letters', [['GET', '/marketing/unsubscribe/{token}']], 'withdrawn', rows(`select decision from customer_marketing_consents where customer_id = ${yes.id} and purpose = 'abandoned_cart' and storefront = '${market}' order by id desc limit 1`)[0]?.decision, { evidence: await shot(site, `e2-marketing-${market}-unsubscribe`) });
            await site.context().close();
        }
        artisan('cart:remind-abandoned');
        check('the left basket: a second run writes to nobody again', [], mail.length, (await outside('mail', 500)).filter((item) => !posted.has(item.file) && [yes.email, no.email].includes(item.to)).length);
    }
    for (const { type, value } of before) rows(`update business_settings set value = '${value}' where type = '${type}'`);
    if (!before.length) await switchTo({ status: 0, idle_hours: 6, max_age_hours: 168, minimum_cart_value: 0 });
    await owner.context().close();
};
const has = (said, word) => JSON.stringify(said ?? '').includes(word);

(async () => {
    const browser = await launch();
    const results = [];
    const markets = MARKETS.length ? MARKETS : ALL;
    const closeTheClearance = await openTheClearance(browser);
    if (!process.argv.includes('--letters')) for (const market of markets) {
        results.push(await theMarket(browser, market).catch((fault) => { console.log(market, fault.stack.slice(0, 900)); return { market, checks: 0, faults: 'stopped' }; }));
    }
    await closeTheClearance();
    await theLetters(browser, markets).catch((fault) => { console.log(fault.stack.slice(0, 900)); results.push({ market: 'letters', faults: 'stopped' }); });
    await browser.close();
    console.table(results);
    process.exit(results.some(({ faults }) => faults) ? 1 : 0);
})();
