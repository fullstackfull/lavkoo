// What a customer of the app does after the payment: follows the order, cancels one, gets one delivered, gives a part of it back and then the rest. The desk is an employee of the
// market. Every amount is put beside the database, and the books are asked at the end.
//
//   w js e2-after-the-order.js [KW EG ...] [--record]
const fs = require('fs');
const path = require('path');
const { ALONE, BASE, PASSWORD, launch, signIn: atTheDesk, visitor, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));

/** What the app is told that a line brings back. */
const amountOf = ({ refund }) => refund?.refund_amount ?? NaN;

const settings = fs.readFileSync(path.join(path.dirname(process.env.WORLD_ARTISAN), 'world.env'), 'utf8');

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e2-after-the-order', { market, device: 'the app by its API, the desk on a desktop 1440' });
    const of = S.OF[market];
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    const [customer, stranger] = rows(`select u.id, u.email, u.phone from users u join shipping_addresses a on a.customer_id = u.id and a.is_guest = 0 and a.country = '${of.country}' where u.email like 'customer%.${market.toLowerCase()}@world.test' and u.is_active = 1 group by u.id order by u.id desc limit 2`);
    const tokenOf = async ({ email }) => (await S.ask(market, 'POST', '/auth/login', { email_or_phone: email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
    const [token, other] = [await tokenOf(customer), await tokenOf(stranger)];
    const address = rows(`select id from shipping_addresses where customer_id = ${customer.id} and is_guest = 0 and country = '${of.country}' limit 1`)[0].id;
    const held = (kind) => coins(kind === 'wallet' ? S.walletOf(market, customer.id) : rows(`select balance from customer_market_${kind}_accounts where market = '${market}' and customer_id = ${customer.id}`)[0]?.balance ?? 0);
    const goods = rows(`select id, current_stock from products where ${S.isOf(market)} and status = 1 and added_by = 'admin' and product_type = 'physical' and current_stock > 40 and variation in ('[]', '') and id not in (select product_id from flash_deal_products) order by id desc limit 2`);
    const stock = () => goods.map(({ id }) => Number(rows(`select current_stock from products where id = ${id}`)[0].current_stock));
    const order = (id) => rows(`select * from orders where id = ${id}`)[0];

    const place = async (quantities, { coupon = '', by = 'cash' } = {}) => {
        for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
        for (const [at, quantity] of quantities.entries()) await S.ask(market, 'POST', '/cart/add', { id: goods[at].id, quantity }, token);
        const basket = (await S.ask(market, 'GET', '/cart', null, token)).said;
        const way = S.standardOf((await S.ask(market, 'GET', '/shipping-method/by-seller/1/admin', null, token)).said);
        for (const group of new Set(basket.map((line) => line.cart_group_id))) await S.ask(market, 'POST', '/shipping-method/choose-for-order', { cart_group_id: group, id: way.id }, token);
        const taken = coupon ? (await S.ask(market, 'GET', `/coupon/apply?code=${coupon}`, null, token)).said : {};
        const placed = await S.ask(market, 'GET', by === 'wallet' ? `/customer/order/place-by-wallet?address_id=${address}&billing_address_id=${address}` : `/customer/order/place?address_id=${address}&billing_address_id=${address}${coupon ? `&coupon_code=${coupon}&coupon_discount=${taken.coupon_discount}` : ''}`, null, token);

        return { id: placed.said.order_ids?.[0], answer: S.words(placed), basket, sending: Number(way.cost), couponGives: Number(taken.coupon_discount ?? 0) };
    };

    // One that is cancelled.
    const before = stock();
    const first = await place([2, 1]);
    if (!check('the app: an order is placed', [['GET', '/api/v1/customer/order/place']], true, Boolean(first.id), { actual: first.answer })) return { market, checks: count(), faults: faults().length };
    check('the app: the goods leave the stock', [['GET', '/api/v1/customer/order/place']], [before[0] - 2, before[1] - 1], stock());
    const followed = await S.ask(market, 'GET', `/order/track?order_id=${first.id}`, null, token);
    check('the app: the order can be followed', [['GET', '/api/v1/order/track']], ['pending', coins(order(first.id).order_amount)], [followed.said.order_status, coins(followed.said.order_amount)]);
    check('the app: nobody else cancels it', [['GET', '/api/v1/order/cancel-order']], [404, 'pending'], [(await S.ask(market, 'GET', `/order/cancel-order?order_id=${first.id}`, null, other)).status, order(first.id).order_status]);
    // Two presses of one button.
    const twice = await Promise.all([1, 2].map(() => S.ask(market, 'GET', `/order/cancel-order?order_id=${first.id}`, null, token)));
    check('the app: a cancelled order gives its goods back once', [['GET', '/api/v1/order/cancel-order']], ['canceled', before], [order(first.id).order_status, stock()], { note: `the two answers were ${twice.map(({ status }) => status).join(' and ')}` });

    // One that arrives, and comes back.
    const coupon = `${market}-TEST-01`;
    const [least] = rows(`select min_purchase from coupons where code = '${coupon}'`);
    const [price] = rows(`select unit_price from products where id = ${goods[0].id}`);
    const pieces = Math.min(20, Math.ceil(1.6 * Number(least.min_purchase) / Number(price.unit_price)));
    const stood = stock();
    const second = await place([pieces, 2], { coupon });
    if (!check('the app: an order with a coupon is placed', [['GET', '/api/v1/customer/order/place']], true, Boolean(second.id), { actual: second.answer })) return { market, checks: count(), faults: faults().length };
    const row = order(second.id);
    const lines = rows(`select id, qty, price, discount from order_details where order_id = ${second.id} order by id`);
    const goodsCost = lines.reduce((sum, line) => sum + line.qty * line.price - line.discount, 0);
    check('the app: the coupon, the sending, the tax and the goods make the order', [['GET', '/api/v1/customer/order/place']], [coins(goodsCost - second.couponGives + second.sending + Number(row.total_tax_amount)), coupon, coins(second.couponGives)], [coins(row.order_amount), row.coupon_code, coins(row.discount_amount)]);
    const rate = Number(rows(`select t.tax_rate from system_tax_setups s join taxes t on json_contains(s.tax_ids, t.id) or json_contains(s.tax_ids, json_quote(cast(t.id as char))) where s.is_active = 1 and coalesce(s.country_code, '${S.HOME}') = '${market}' limit 1`)[0]?.tax_rate ?? 0);
    check(`the app: the tax is ${rate} per cent of the goods after the coupon`, [['GET', '/api/v1/customer/order/place']], coins((goodsCost - second.couponGives) * rate / 100), coins(row.total_tax_amount));

    const desk = await atTheDesk(browser, `staff1.${market.toLowerCase()}`);
    const move = (status) => S.askPanel(desk, `${BASE}/admin/orders/status`, { id: second.id, order_status: status });
    const steps = [];
    for (const status of ['confirmed', 'processing', 'out_for_delivery']) steps.push((await move(status)).said);
    const paid = await S.askPanel(desk, `${BASE}/admin/orders/payment-status`, { id: second.id, payment_status: 'paid' });
    steps.push((await move('delivered')).said);
    check('the desk: the order is delivered and paid', [['POST', '/admin/orders/status']], ['delivered', 'paid'], [order(second.id).order_status, order(second.id).payment_status], { note: JSON.stringify([...steps, paid.said]).slice(0, 300) });
    check('the app: the order is followed to the door', [['GET', '/api/v1/order/track']], 'delivered', (await S.ask(market, 'GET', `/order/track?order_id=${second.id}`, null, token)).said.order_status);
    check('the app: a delivered order is not cancelled', [['GET', '/api/v1/order/cancel-order']], 403, (await S.ask(market, 'GET', `/order/cancel-order?order_id=${second.id}`, null, token)).status);

    const giveBack = async (line) => {
        const promised = (await S.ask(market, 'GET', `/customer/order/refund?order_details_id=${line.id}`, null, token)).said;
        const asked = await S.ask(market, 'POST', '/customer/order/refund-store', { order_details_id: line.id, amount: amountOf(promised), refund_reason: 'A test of a return' }, token);
        const [request] = rows(`select * from refund_requests where order_details_id = ${line.id}`);

        return { promised, asked, request };
    };
    const { isWhole, cut } = S.intoTheWallet(market);
    const back = [];
    for (const line of lines) {
        const part = back.length ? 'the rest' : 'a part';
        const { promised, asked, request } = await giveBack(line);
        if (!check(`the app: ${part} is asked back`, [['POST', '/api/v1/customer/order/refund-store']], true, Boolean(request), { actual: JSON.stringify(asked).slice(0, 200) })) continue;
        check(`the app: ${part}: the amount that is promised is the one that is written`, [['GET', '/api/v1/customer/order/refund']], coins(request.amount), coins(amountOf(promised)), { note: JSON.stringify(promised).slice(0, 200) });
        const wallet = held('wallet');
        // The last part closes what the parts together owe to the coin.
        const owed = ALONE && !isWhole ? cut(Number(request.amount)) : coins(back.reduce((sum, amount) => sum + amount, 0) + Number(request.amount)) - coins(back.reduce((sum, amount) => sum + coins(amount), 0));
        const approved = await S.askPanel(desk, `${BASE}/admin/refund-section/refund/refund-status-update`, { id: request.id, refund_status: 'approved', approved_note: 'A test' });
        const paidBack = await S.askPanel(desk, `${BASE}/admin/refund-section/refund/refund-status-update`, { id: request.id, refund_status: 'refunded', approved_note: 'A test', payment_method: 'customer_wallet', payment_info: 'wallet' });
        const [now] = rows(`select status from refund_requests where id = ${request.id}`);
        check(`the desk: ${part} is paid back`, [['POST', '/admin/refund-section/refund/refund-status-update']], 'refunded', now.status, { note: JSON.stringify([approved.said, paidBack.said]).slice(0, 300) });
        check(`the wallet has ${part} of the money`, [['POST', '/admin/refund-section/refund/refund-status-update']], coins(wallet + owed), held('wallet'));
        await S.askPanel(desk, `${BASE}/admin/refund-section/refund/refund-status-update`, { id: request.id, refund_status: 'refunded', approved_note: 'A test', payment_method: 'customer_wallet', payment_info: 'wallet' });
        check(`the desk: ${part} is not paid back twice`, [['POST', '/admin/refund-section/refund/refund-status-update']], coins(wallet + owed), held('wallet'));
        back.push(Number(request.amount));
    }
    const total = back.reduce((sum, amount) => sum + amount, 0);
    check('what came back is what was paid for the goods', [['POST', '/admin/refund-section/refund/refund-status-update']], coins(Number(row.order_amount) - Number(row.shipping_cost)), coins(total), { note: `the order ${row.order_amount}, the sending ${row.shipping_cost}, given back ${back.join(' and ')}` });
    check('a thing given back comes only once', [['POST', '/api/v1/customer/order/refund-store']], back.length, (await giveBack(lines[0]), Number(rows(`select count(*) as n from refund_requests where order_id = ${second.id}`)[0].n)));
    const inTheApp = (await S.ask(market, 'GET', '/customer/wallet/list?limit=10&offset=1', null, token)).said;
    check('the app: the wallet says the balance', [['GET', '/api/v1/customer/wallet/list']], held('wallet'), coins(inTheApp.total_wallet_balance), { note: JSON.stringify(inTheApp).slice(0, 150) });

    // The money in the wallet buys again, and an order paid from it that the desk cancels gives it back.
    const purse = held('wallet');
    const third = await place([1], { by: 'wallet' });
    if (check('the app: an order is paid from the wallet', [['GET', '/api/v1/customer/order/place-by-wallet']], true, Boolean(third.id), { actual: third.answer })) {
        const cost = coins(order(third.id).order_amount);
        check('the wallet: less by the order', [['GET', '/api/v1/customer/order/place-by-wallet']], coins(purse - cost), held('wallet'));
        const cancelled = await S.askPanel(desk, `${BASE}/admin/orders/status`, { id: third.id, order_status: 'canceled' });
        // Whether the cancellation itself pays it back is the owner's open choice (GCC_CANCELLATION_REFUNDS_THE_WALLET); as shipped the desk gives it back by hand.
        const paysItself = /CANCELLATION_REFUNDS_THE_WALLET=(every_paid_cancellation|wallet_payments_only)/.test(settings);
        check(`the wallet: a cancelled order gives the money back ${paysItself ? 'by itself' : 'by hand only, as shipped'}`, [['POST', '/admin/orders/status']], ['canceled', paysItself ? purse : coins(purse - cost)], [order(third.id).order_status, held('wallet')], { note: JSON.stringify(cancelled.said).slice(0, 200) });
    }

    // The customer reads both on the website.
    const page = await S.signInOnTheSite(await visitor(browser), market, { email: customer.email });
    await S.open(page, `${S.shopOf(market)}/account-order-details?id=${second.id}`);
    const text = await page.locator('body').innerText();
    check('the website: the page of the returned order says its amount', [['GET', '/account-order-details']], true, S.amounts(text).includes(coins(row.order_amount)));
    await shot(page, `${market}-returned-order`);
    await page.context().close();
    await desk.context().close();

    const books = artisan('world:reconcile');
    if (ALONE) check('the books agree, but for what the wallet is cut by', [['POST', '/admin/refund-section/refund/refund-status-update']], [], S.missedByTheBooks(books, { isWhole }));
    else check('the books agree', [['POST', '/admin/refund-section/refund/refund-status-update']], 'Differences: 0', books.match(/Differences: \d+/)?.[0] ?? books.slice(-300));
    if (!ALONE && !/Differences: 0/.test(books)) console.log(books);

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const table = [];
    for (const market of MARKETS.length ? MARKETS : Object.keys(S.OF)) {
        try { table.push(await theMarket(browser, market)); } catch (fault) { console.error(market, fault.stack.split('\n').slice(0, 8).join('\n')); table.push({ market, checks: 0, faults: 'stopped' }); }
    }
    await browser.close();
    console.table(table);
    process.exit(table.every(({ faults }) => faults === 0) ? 0 : 1);
})();
