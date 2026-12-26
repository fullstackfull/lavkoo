// The till of a shop in the money of every market: through the address the seller app speaks to, and at the till of the panel with the mouse. A discount with the smallest coin, a sale sent
// twice at once, one kept on the phone and sent later, one written off, a cart put on hold, an order that comes back. What was charged is read from the database.
//
//   w js e3-till.js [KW EG ...] [--record]
const { launch, rows, judge, BASE } = require('./lib');
const { OF } = require('./shopper');
const { seller, signInToTheApp, inThePanel } = require('./panels');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const API = '/api/v3/seller';
// The smallest coin counts in each of these.
const OFF = { SA: 1.25, AE: 1.25, QA: 1.25, EG: 1.25, SY: 1.25, KW: 0.125, BH: 0.125, OM: 0.125 };

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e3-till', { market, device: 'the seller app by its API, the panel on a desktop 1440' });
    const { decimals } = OF[market];
    const coins = (amount) => Number((Number(amount ?? 0) + 1e-9).toFixed(decimals));
    // The till of the panel leaves off what is smaller than a coin, where the app and the shop on the web round it (gcc.pos.how_a_till_counts_a_sale).
    const cut = (amount) => Math.floor(Number((amount * 10 ** decimals).toFixed(6))) / 10 ** decimals;
    const email = `seller1.${market.toLowerCase()}@world.test`;
    const one = (question) => rows(question)[0];
    const shop = one(`select id from sellers where email = '${email}'`);
    const { token } = await signInToTheApp(email);
    const app = (method, address, body, headers = {}) => seller({ token, market, headers }, method, address, body);
    const goods = rows(`select id, name, current_stock, unit_price, code from products where user_id = ${shop.id} and added_by = 'seller' and storefront_country ${market === 'SA' ? "<=> 'SA'" : `= '${market}'`} and product_type = 'physical' and status = 1 and request_status = 1 and current_stock > 12 and (variation is null or variation = '[]') order by id limit 2`).map((product) => ({ ...product, id: Number(product.id) }));
    if (!check('the shop has goods to sell at the till', [['GET', `${API}/pos/product-list`]], 2, goods.length)) return { market, checks: count(), faults: 1 };
    const stockOf = (id) => Number(one(`select current_stock from products where id = ${id}`).current_stock);
    const order = (id) => one(`select * from orders where id = ${id}`);
    const line = (product, quantity) => ({ id: product.id, quantity, price: 1, discount: 0, variant: '', variant_key: null, digital_variation_price: 0, variation: [] });
    const quoted = async (cart, extra = {}) => {
        const { status, said } = await app('POST', '/pos/get-tax-amount', { cart, ...extra });
        const before = (said.modified_cart ?? []).reduce((sum, { price, discount, quantity }) => sum + (price - discount) * quantity, 0);
        const off = extra.extra_discount_type === 'percent' ? Number(((extra.extra_discount / 100) * before).toFixed(decimals)) : extra.extra_discount ?? 0;

        return { status, lines: said.modified_cart, exact: before - off + Number(said.total_tax_amount ?? 0), total: coins(before - off + Number(said.total_tax_amount ?? 0)) };
    };
    const sale = (cart, lines, paid, more = {}) => ({ cart, modified_cart: lines, customer_id: 0, payment_method: 'cash', paid_amount: paid, coupon_code: null, coupon_discount_amount: 0, extra_discount: 0, extra_discount_type: 'amount', fulfillment: 'instant', ...more });
    const ring = (body, key) => app('POST', '/pos/place-order', body, key ? { 'Idempotency-Key': key } : {});
    const stamp = `${market}-${Date.now()}`;
    const ROAD = [['POST', `${API}/pos/place-order`], ['POST', `${API}/pos/get-tax-amount`]];

    const list = await app('GET', '/pos/product-list?limit=50&offset=1&name=&category_id=');
    const shown = (list.said.products ?? []).find(({ id }) => id === goods[0].id);
    check('the app: the shelf of the till shows the price that is stored', [['GET', `${API}/pos/product-list`]], [200, coins(goods[0].unit_price)], [list.status, coins(shown?.unit_price)], { note: JSON.stringify((list.said.products ?? list.said)).slice(0, 200) });

    // A discount with the smallest coin.
    const cart = [line(goods[0], 2), line(goods[1], 1)];
    const discount = { extra_discount: OFF[market], extra_discount_type: 'amount' };
    const quote = await quoted(cart, discount);
    const [before, beside] = goods.map(({ id }) => stockOf(id));
    const sold = await ring(sale(cart, quote.lines, coins(quote.total + 1), discount));
    const first = sold.said.order_id && order(sold.said.order_id);
    check('the app: a cash sale with a discount costs what the quote said', ROAD, [200, coins(quote.total), OFF[market], OF[market].currency, 'delivered', 'paid'],
        [sold.status, coins(first?.order_amount), Number(first?.extra_discount), first?.currency_code, first?.order_status, first?.payment_status], { note: JSON.stringify([quote, sold.said]).slice(0, 700) });
    check('the app: the cash that was handed over is on record', ROAD, coins(quote.total + 1), coins(first?.paid_amount));
    check('the app: the shelf gives what was sold', ROAD, [before - 2, beside - 1], goods.map(({ id }) => stockOf(id)));
    const receipt = await app('GET', `/pos/get-invoice?id=${sold.said.order_id}`);
    check('the app: the receipt says the same', [['GET', `${API}/pos/get-invoice`]], [200, quote.total], [receipt.status, coins(receipt.said.order_amount)], { note: JSON.stringify(receipt.said).slice(0, 300) });

    const tenth = { extra_discount: 10, extra_discount_type: 'percent' };
    const cheaper = await quoted([line(goods[0], 1)], tenth);
    const sold2 = await ring(sale([line(goods[0], 1)], cheaper.lines, cheaper.total, tenth));
    // The app takes a whole coin off and the server the exact tenth, so the two may be one coin apart (gcc.pos.how_a_till_counts_a_sale).
    check('the app: a tenth off is a tenth, to a coin', ROAD, [200, true], [sold2.status, Math.abs(Number(order(sold2.said.order_id ?? 0)?.order_amount) - cheaper.total) * 10 ** decimals < 1.001], { note: JSON.stringify([cheaper.total, order(sold2.said.order_id ?? 0)?.order_amount]) });

    // Sent twice in the same moment, and once more later, as the phone does after a lost connection.
    const plain = await quoted([line(goods[0], 1)]);
    const stockBefore = stockOf(goods[0].id);
    const body = sale([line(goods[0], 1)], plain.lines, plain.total);
    const twice = await Promise.all([ring(body, `E3-${stamp}`), ring(body, `E3-${stamp}`)]);
    const later = await ring(body, `E3-${stamp}`);
    const ids = [...twice, later].map(({ said }) => said.order_id);
    check('the app: a sale sent three times is one order, sold once', ROAD, [true, 1, stockBefore - 1], [ids.every(Boolean), new Set(ids).size, stockOf(goods[0].id)], { note: JSON.stringify([...twice, later].map(({ status, said }) => [status, said])).slice(0, 400) });
    check('the app: a sale kept on the phone is booked when it is sent', ROAD, plain.total, coins(order(ids[0] ?? 0)?.order_amount));

    // Given up for good, and then sent after all.
    const given = await app('POST', '/pos/unsent-sales/write-off', { sale_key: `E3-OFF-${stamp}`, amount: plain.total, reason: 'The customer left the goods' });
    const after = await ring(body, `E3-OFF-${stamp}`);
    if (given.status === 404) check('the app: the writing off of unsent sales is switched off', [['POST', `${API}/pos/unsent-sales/write-off`]], 404, given.status);
    else check('the app: a sale that was written off is never recorded', [['POST', `${API}/pos/unsent-sales/write-off`]], [200, false], [given.status, Boolean(after.said.order_id)], { note: JSON.stringify([given.said, after.status, after.said]).slice(0, 400) });

    // What a till must refuse.
    const count1 = Number(one(`select count(*) n from orders where seller_id = ${shop.id}`).n);
    const short = await ring(sale([line(goods[0], 1)], plain.lines, coins(plain.total - 2 / 10 ** decimals)));
    const stranger = one(`select id from products where user_id not in (${shop.id}) and added_by = 'seller' and status = 1 order by id limit 1`);
    const foreign = await ring(sale([line(stranger, 1)], [{ ...plain.lines[0], id: stranger.id }], plain.total));
    const many = stockOf(goods[0].id) + 1;
    const tooMany = await ring(sale([line(goods[0], many)], [{ ...plain.lines[0], quantity: many }], plain.total * many));
    const cheap = await ring(sale([line(goods[0], 1)], [{ ...plain.lines[0], price: 0.01, discounted_price: 0.01 }], 0.01));
    const under = await ring(sale([line(goods[0], 1)], plain.lines, plain.total, { extra_discount: -1 }));
    check('the app: two coins too little, the goods of another shop, more than there is, a price of one\'s own and a negative discount are refused', ROAD,
        [false, false, false, false, false, 0], [...[short, foreign, tooMany, cheap, under].map(({ said }) => Boolean(said.order_id)), Number(one(`select count(*) n from orders where seller_id = ${shop.id}`).n) - count1],
        { note: JSON.stringify([short, foreign, tooMany, cheap, under].map(({ status, said }) => [status, said])).slice(0, 900) });

    // Brought back to the counter.
    const held = stockOf(goods[0].id);
    const back = await app('PUT', `/orders/order-detail-status/${ids[0]}`, { order_status: 'returned' });
    check('the app: a till sale is not turned back by a status alone, or the shelf has it again', [['PUT', `${API}/orders/order-detail-status/1`]], true, back.said.success === 1 ? stockOf(goods[0].id) === held + 1 : order(ids[0]).order_status === 'delivered', { note: JSON.stringify([back.status, back.said, order(ids[0]).order_status, held, stockOf(goods[0].id)]) });

    // The till of the panel, with the mouse.
    const page = await inThePanel(browser, email, { home: '/vendor/pos' });
    page.on('dialog', (dialog) => dialog.accept());
    const PANEL = [['GET', '/vendor/pos'], ['POST', '/vendor/pos/add-to-cart'], ['POST', '/vendor/pos/order-place']];
    const pick = async (product) => {
        await page.fill('#pos-search-box, .search-bar-input', product.name.slice(0, 40)).catch(() => {});
        const tile = page.locator(`.action-select-product[data-id="${product.id}"]:visible`).first();
        if (!(await tile.isVisible().catch(() => false))) await page.goto(`${BASE}/vendor/pos?searchValue=${encodeURIComponent(product.name)}`, { waitUntil: 'networkidle' });
        await page.locator(`.action-select-product[data-id="${product.id}"]:visible`).first().click();
        await page.locator('.action-add-to-cart:visible').click();
        await page.waitForTimeout(1200);
        await page.keyboard.press('Escape');
        await page.waitForTimeout(500);
    };
    const total = async () => coins(await page.locator('#order-place [name=amount]').inputValue());
    await page.waitForLoadState('networkidle');
    await pick(goods[0]);
    const alone = await total();
    check('the panel: the cart costs what the app says', PANEL, cut(plain.exact), alone);
    await page.click('#extra_discount');
    await page.fill('#dis_amount', String(OFF[market]));
    await page.locator('.action-extra-discount').click();
    await page.waitForTimeout(1800);
    const less = await total();
    check('the panel: the discount is off to the last coin', [['POST', '/vendor/pos/update-discount']], cut((await quoted([line(goods[0], 1)], discount)).exact), less, { note: (await page.locator('#cart-summary').innerText()).replace(/\s+/g, ' ').slice(0, 500) });
    await page.locator('.pos-hold-btn').click();
    await page.locator('#holdOrderModal [type=submit]').click();
    await page.waitForLoadState('networkidle');
    const empty = await total();
    await page.locator('.action-view-all-hold-orders').first().click();
    await page.locator('.action-cart-change:visible').first().click();
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(800);
    check('the panel: a cart on hold comes back as it was', [['GET', '/vendor/pos/new-cart-id'], ['GET', '/vendor/pos/view-hold-orders']], [0, less], [empty, await total()]);
    const last = Number(one(`select max(id) id from orders`).id);
    await page.locator('#submit_order').click();
    await page.locator('.swal2-confirm').click();
    await page.waitForTimeout(3500);
    const rung = one(`select * from orders where id > ${last} and seller_id = ${shop.id} order by id desc limit 1`);
    check('the panel: the sale is booked as the screen said', PANEL, [less, OFF[market], OF[market].currency, 'paid', 'POS'], [coins(rung?.order_amount), coins(rung?.extra_discount), rung?.currency_code, rung?.payment_status, rung?.order_type], { note: JSON.stringify(rung ?? null).slice(0, 300) });
    await page.context().close();

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const told = [];
    for (const market of MARKETS.length ? MARKETS : Object.keys(OF)) {
        try { told.push(await theMarket(browser, market)); } catch (fault) { console.log(`FAULT ${market} the script stopped: ${fault.stack.slice(0, 700)}`); told.push({ market, stopped: true }); }
    }
    console.log(JSON.stringify(told));
    await browser.close();
})();
