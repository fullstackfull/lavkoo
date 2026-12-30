// The trading day of a shop through the address the seller app speaks to: a product with a variant and pictures, its price in the money of the market, stock, a coupon, a clearance, an
// order from new to delivered, one that is cancelled, one line that comes back, a withdrawal and the statement. The customer buys as the customer app does. Every amount is put beside the
// database and beside what the shop's own panel shows.
//
//   w js e3-seller-app.js [KW EG ...] [--record]
const { BASE, PASSWORD, launch, signIn: atTheDesk, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const { seller, signInToTheApp, inThePanel } = require('./panels');
const { picture } = require('./pictures');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
// The first shop of each market also sells in the market beside it, but for the last.
const BESIDE = { SA: 'AE', AE: 'KW', KW: 'QA', QA: 'BH', BH: 'OM', OM: 'EG', EG: 'SY' };
// A price with every decimal its money has.
const PRICES = { SA: ['41.35', '52.80'], AE: ['41.35', '52.80'], KW: ['4.135', '5.285'], QA: ['41.35', '52.80'], BH: ['4.135', '5.285'], OM: ['4.135', '5.285'], EG: ['541.35', '652.80'], SY: ['54135', '65280'] };
const API = '/api/v3/seller';

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e3-seller-app', { market, device: 'the seller app by its API, the panel on a desktop 1440' });
    const of = S.OF[market];
    const coins = (amount) => Number((Number(amount ?? 0) + 1e-9).toFixed(of.decimals));
    const email = `seller1.${market.toLowerCase()}@world.test`;
    const [shop] = rows(`select id from sellers where email = '${email}'`);
    const { token } = await signInToTheApp(email);
    if (!check('the app: the shop signs in', [['POST', `${API}/auth/login`]], true, Boolean(token))) return { market, checks: count(), faults: 1 };
    const app = (method, address, body, inMarket = market) => seller({ token, market: inMarket }, method, address, body);
    const one = (question) => rows(question)[0];
    const stamp = Date.now().toString().slice(-7);
    const seen = [];
    const done = () => ({ market, checks: count(), faults: faults().length });

    // A product.
    const upload = async (type, color = '') => {
        const form = new FormData();
        for (const [name, value] of Object.entries({ type, color, colors_active: color ? 'true' : 'false' })) form.append(name, value);
        form.append('image', new Blob([picture()], { type: 'image/png' }), 'picture.png');

        return (await app('POST', '/products/upload-images', form)).said.image_name;
    };
    const makeAProduct = async (inMarket, [small, large]) => {
        const [thumbnail, red, plain] = [await upload('thumbnail'), await upload('product', '#7A1F2B'), await upload('product')];

        return app('POST', '/products/add', {
            name: JSON.stringify([`Shop cream ${stamp}`, `كريم المتجر ${stamp}`]), description: JSON.stringify(['<p>Invented goods</p>', '<p>بضاعة وهمية</p>']), lang: JSON.stringify(['en', 'sa']),
            unit_price: small, discount: '10', discount_type: 'percent', tax_ids: '[]', tax_model: 'exclude', category_id: 1, sub_category_id: 2, unit: 'pc', brand_id: 1, colors: JSON.stringify(['#7A1F2B']),
            images: JSON.stringify([red, plain].map((image_name) => ({ image_name, storage: 'public' }))), thumbnail, colors_active: true, color_image: JSON.stringify([{ color: '7A1F2B', image_name: red, storage: 'public' }]),
            current_stock: 0, shipping_cost: '0', multiply_qty: 0, code: `E3${inMarket}${stamp}`, minimum_order_qty: 1, product_type: 'physical', tags: '["test"]', choice_no: '["1"]', choice: '["Size"]', choice_attributes: '["1"]', choice_options_1: ['S', 'M'],
            'price_Burgundy-S': small, 'sku_Burgundy-S': `E3-${inMarket}-S-${stamp}`, 'qty_Burgundy-S': '12', 'price_Burgundy-M': large, 'sku_Burgundy-M': `E3-${inMarket}-M-${stamp}`, 'qty_Burgundy-M': '15',
            currency: S.OF[inMarket].currency, publishing_house: '[]', authors: '[]',
        }, inMarket);
    };
    const made = await makeAProduct(market, PRICES[market]);
    const product = () => one(`select * from products where user_id = ${shop.id} and added_by = 'seller' and code = 'E3${market}${stamp}'`);
    if (!check('the app: a product with two variants and three pictures is added', [['POST', `${API}/products/add`], ['POST', `${API}/products/upload-images`]], [200, market, 27], [made.status, product()?.storefront_country, Number(product()?.current_stock)], { note: JSON.stringify(made.said).slice(0, 300) })) return done();
    const { id } = product();
    const variants = () => JSON.parse(product().variation).map(({ type, price, qty }) => [type, Number(price), Number(qty)]);
    check('the app: each variant keeps its price to the last coin', [['POST', `${API}/products/add`]], [['Burgundy-S', Number(PRICES[market][0]), 12], ['Burgundy-M', Number(PRICES[market][1]), 15]], variants());
    check('the app: the opening stock is one line of the ledger', [['POST', `${API}/products/add`]], 27, Number(one(`select sum(qty_change) moved from stock_movements where product_id = ${id}`).moved));
    const beside = BESIDE[market];
    if (beside) {
        const other = await makeAProduct(beside, PRICES[beside]);
        const row = one(`select unit_price, storefront_country from products where code = 'E3${beside}${stamp}'`);
        check(`the app: the same goods are sold in ${beside} at a price of that market`, [['POST', `${API}/products/add`]], [200, beside, Number(PRICES[beside][0])], [other.status, row?.storefront_country, Number(row?.unit_price)], { note: JSON.stringify(other.said).slice(0, 200) });
        const list = async (inMarket) => (await app('GET', `/products/${shop.id}/all-products?limit=20&offset=1&search=${stamp}`, null, inMarket)).said.products?.map(({ code }) => code);
        check('the app: each market lists its own goods', [['GET', `${API}/products/1/all-products`]], [[`E3${market}${stamp}`], [`E3${beside}${stamp}`]], [await list(market), await list(beside)]);
    }

    // The office lets it into the shop when it asks to see new goods first.
    if (Number(product().request_status) !== 1) {
        const desk = await atTheDesk(browser, `staff1.${market.toLowerCase()}`);
        await S.askPanel(desk, `${BASE}/admin/products/approve-status`, { id });
        await desk.context().close();
    }
    const opened = await app('PUT', '/products/status-update', { id, status: 1 });
    check('the app: the product is on sale', [['PUT', `${API}/products/status-update`]], [200, 1, 1], [opened.status, Number(product().status), Number(product().request_status)]);

    // Stock.
    const counted = JSON.parse(product().variation).map((variant) => ({ ...variant, qty: variant.type === 'Burgundy-S' ? 20 : 15 }));
    const typed = await app('PUT', '/products/quantity-update', { product_id: id, current_stock: 35, variation: counted });
    check('the app: a count is typed and written down', [['PUT', `${API}/products/quantity-update`]], [200, 35, 8], [typed.status, Number(product().current_stock), Number(one(`select qty_change from stock_movements where product_id = ${id} order by id desc limit 1`).qty_change)], { note: JSON.stringify(typed.said).slice(0, 200) });
    const refused = await app('PUT', '/products/quantity-update', { product_id: id, current_stock: -5, variation: counted });
    check('the app: a stock below nothing is refused', [['PUT', `${API}/products/quantity-update`]], [403, 35], [refused.status, Number(product().current_stock)]);

    // A coupon of the shop.
    const code = `E3${stamp}`;
    const today = new Date().toISOString().slice(0, 10);
    const couponBody = { coupon_type: 'discount_on_purchase', customer_id: 0, limit: 5, discount_type: 'percentage', discount: 5, min_purchase: PRICES[market][0], max_discount: PRICES[market][1], code, title: 'A coupon of the shop', start_date: today, expire_date: '2027-12-31' };
    const coupon = await app('POST', '/coupon/store', couponBody);
    check('the app: a coupon is written in the money of the market', [['POST', `${API}/coupon/store`]], [200, market, Number(PRICES[market][0])], [coupon.status, one(`select ifnull(storefront_country, 'SA') as market from coupons where code = '${code}'`)?.market, coins(one(`select min_purchase from coupons where code = '${code}'`)?.min_purchase)], { note: JSON.stringify(coupon.said).slice(0, 300) });

    // Three orders of a customer.
    const customer = one(`select u.id, u.email from users u join shipping_addresses a on a.customer_id = u.id and a.is_guest = 0 and a.country = '${of.country}' where u.email like 'customer%.${market.toLowerCase()}@world.test' and u.is_active = 1 group by u.id order by u.id limit 1`);
    const buyer = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: customer.email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
    const address = one(`select id from shipping_addresses where customer_id = ${customer.id} and is_guest = 0 and country = '${of.country}' limit 1`).id;
    const buy = async (quantity, size, couponCode = '') => {
        for (const line of (await S.ask(market, 'GET', '/cart', null, buyer)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, buyer);
        const added = await S.ask(market, 'POST', '/cart/add', { id, quantity, color: '#7A1F2B', choice_1: size }, buyer);
        const [line] = (await S.ask(market, 'GET', '/cart', null, buyer)).said;
        if (!line) return { answer: S.words(added) };
        const way = S.standardOf((await S.ask(market, 'GET', '/shipping-method/by-seller/1/admin', null, buyer)).said);
        await S.ask(market, 'POST', '/shipping-method/choose-for-order', { cart_group_id: line.cart_group_id, id: way.id }, buyer);
        const taken = couponCode ? (await S.ask(market, 'GET', `/coupon/apply?code=${couponCode}`, null, buyer)).said : {};
        const placed = await S.ask(market, 'GET', `/customer/order/place?address_id=${address}&billing_address_id=${address}${couponCode ? `&coupon_code=${couponCode}&coupon_discount=${taken.coupon_discount}` : ''}`, null, buyer);

        return { id: placed.said.order_ids?.[0], answer: S.words(placed), sending: Number(way.cost), gives: Number(taken.coupon_discount ?? 0) };
    };
    const order = (number) => one(`select * from orders where id = ${number}`);
    const wallet = () => one(`select * from seller_wallets where seller_id = ${shop.id}`);
    const figures = () => { const row = wallet(); return Object.fromEntries(['total_earning', 'commission_given', 'collected_cash', 'pending_withdraw', 'withdrawn', 'total_tax_collected'].map((name) => [name, Number(row[name])])); };
    const move = (number, status, payment = null) => app('POST', '/orders/order-detail-info-update', { order_id: number, order_status: status, payment_status: payment ?? order(number).payment_status });

    const first = await buy(2, 'S', code);
    if (!check('the customer app: the goods of the shop are ordered with the coupon of the shop', [['GET', '/api/v1/customer/order/place']], [true, true], [Boolean(first.id), first.gives > 0], { note: first.answer })) return done();
    seen.push(first.id);
    const lineOf = (number) => one(`select * from order_details where order_id = ${number} limit 1`);
    const line = lineOf(first.id);
    const goods = coins(2 * Number(PRICES[market][0]) * 0.9);
    check('the customer app: price, offer and coupon make the order', [['GET', '/api/v1/customer/order/place']], [goods, coins(goods * 0.05), coins(goods - first.gives + first.sending + Number(order(first.id).total_tax_amount))], [coins(line.qty * line.price - line.discount), coins(first.gives), coins(order(first.id).order_amount)]);
    const newest = await app('POST', '/orders/list?limit=10&offset=1', { limit: 10, offset: 1, status: 'pending' });
    check('the app: the new order is at the head of the list with its amount', [['POST', `${API}/orders/list`]], [first.id, coins(order(first.id).order_amount)], [newest.said.orders?.[0]?.id, coins(newest.said.orders?.[0]?.order_amount)], { note: JSON.stringify(newest.said).slice(0, 300) });
    const held = JSON.parse(product().variation).map((variant) => ({ ...variant, qty: 0 }));
    const under = await app('PUT', '/products/quantity-update', { product_id: id, current_stock: 0, variation: held });
    seen.push(`below what is held: ${under.status}`);
    if (under.status === 200) await app('PUT', '/products/quantity-update', { product_id: id, current_stock: 33, variation: counted.map((variant) => ({ ...variant, qty: variant.type === 'Burgundy-S' ? 18 : 15 })) });

    // From new to delivered.
    const before = figures();
    const answers = [];
    for (const status of ['confirmed', 'processing', 'out_for_delivery']) answers.push((await move(first.id, status)).status, order(first.id).order_status);
    check('the app: the order goes through its steps', [['POST', `${API}/orders/order-detail-info-update`]], [200, 'confirmed', 200, 'processing', 200, 'out_for_delivery'], answers);
    const paid = await move(first.id, 'delivered', 'paid');
    check('the app: it is delivered and paid', [['POST', `${API}/orders/order-detail-info-update`]], [200, 'delivered', 'paid'], [paid.status, order(first.id).order_status, order(first.id).payment_status], { note: JSON.stringify(paid.said).slice(0, 300) });
    const transaction = one(`select * from order_transactions where order_id = ${first.id}`);
    check('the books: what the shop earns and the platform keeps make the goods', [['POST', `${API}/orders/order-detail-info-update`]], coins(goods - first.gives), coins(Number(transaction?.seller_amount) + Number(transaction?.admin_commission)), { note: JSON.stringify(transaction ?? null).slice(0, 700) });
    const after = figures();
    seen.push(JSON.stringify({ before, after }));
    const breakdown = await app('GET', `/orders/${first.id}/breakdown`);
    check('the app: the breakdown of the order answers', [['GET', `${API}/orders/${first.id}/breakdown`]], 200, breakdown.status, { note: JSON.stringify(breakdown.said).slice(0, 200) });
    seen.push(JSON.stringify(breakdown.said).slice(0, 1500));

    // One that is cancelled.
    const stock = Number(product().current_stock);
    const second = await buy(3, 'M');
    const during = Number(product().current_stock);
    const cancelled = await move(second.id, 'canceled');
    check('the app: a cancelled order gives its goods back', [['POST', `${API}/orders/order-detail-info-update`]], [stock - 3, 200, 'canceled', stock], [during, cancelled.status, order(second.id)?.order_status, Number(product().current_stock)], { note: `${second.answer} ${JSON.stringify(cancelled.said).slice(0, 200)}` });

    // A line that comes back.
    const asked = await S.ask(market, 'POST', '/customer/order/refund-store', { order_details_id: line.id, amount: line.price, refund_reason: 'The invented goods were the wrong colour' }, buyer);
    const request = () => one(`select * from refund_requests where order_id = ${first.id}`);
    check('the customer app: the line is asked back', [['POST', '/api/v1/customer/order/refund-store']], true, Boolean(request()), { note: `${asked.status} ${JSON.stringify(asked.said).slice(0, 200)}` });
    if (request()) {
        const listed = await app('GET', '/refund/list?limit=50&offset=1&status=pending');
        check('the app: the shop sees the request', [['GET', `${API}/refund/list`]], true, JSON.stringify(listed.said).includes(`"order_id":${first.id}`) || JSON.stringify(listed.said).includes(`"order_id":"${first.id}"`), { note: JSON.stringify(listed.said).slice(0, 200) });
        const detail = await app('GET', `/refund/refund-details?order_details_id=${line.id}`);
        check('the app: the amount to give back is the one that was kept', [['GET', `${API}/refund/refund-details`]], coins(request().amount), coins(detail.said.refund_amount), { note: JSON.stringify(detail.said).slice(0, 300) });
        const agreed = await app('POST', '/refund/refund-status-update', { refund_status: 'approved', refund_request_id: request().id, note: 'It may come back' });
        check('the app: the shop agrees', [['POST', `${API}/refund/refund-status-update`]], [200, 'approved'], [agreed.status, request().status], { note: JSON.stringify(agreed.said).slice(0, 200) });
        const owner = await atTheDesk(browser, `staff1.${market.toLowerCase()}`);
        const given = await S.askPanel(owner, `${BASE}/admin/refund-section/refund/refund-status-update`, { id: request().id, refund_status: 'refunded', payment_method: 'cash', payment_info: 'Paid by hand in the test world', customer_id: customer.id });
        check('the desk: the money is given back', [['POST', '/admin/refund-section/refund/refund-status-update']], 'refunded', request().status, { note: JSON.stringify(given.said).slice(0, 300) });
        await owner.context().close();
        seen.push(JSON.stringify(figures()));
    }

    // What the shop is owed, on the phone and in the panel.
    const info = (await app('GET', '/seller-info')).said;
    const statement = await app('GET', '/seller-center/statement?limit=20&offset=1');
    check('the app: the wallet is the one of the books', [['GET', `${API}/seller-info`]], coins(wallet().total_earning), coins(info.wallet?.total_earning), { note: JSON.stringify(info.wallet ?? info).slice(0, 300) });
    check('the app: the statement answers', [['GET', `${API}/seller-center/statement`]], 200, statement.status, { note: JSON.stringify(statement.said).slice(0, 300) });
    seen.push(JSON.stringify(statement.said).slice(0, 1200));

    // The money is asked for, agreed and sent.
    const account = async () => (await app('GET', '/seller-center/payouts')).said;
    const mine = (said) => (said.balances ? { ...said.balances, currency_code: of.currency } : said.balances_by_currency?.find(({ currency_code }) => currency_code === of.currency));
    const held1 = await account();
    const balance = mine(held1);
    const ledger = one(`select coalesce(sum(credit - debit), 0) as net from vendor_ledger_entries where seller_id = ${shop.id} and currency = '${of.currency}'`);
    check('the app: the balance of this money is the sum of its ledger', [['GET', `${API}/seller-center/payouts`]], coins(ledger.net), coins(balance?.balance), { note: JSON.stringify(held1).slice(0, 400) });
    const amount = coins(Number(balance?.withdrawable) / 3);
    const key = held1.accounts?.find(({ currency }) => currency === of.currency)?.key;
    const asks = (sum) => app('POST', '/seller-center/payouts', { amount: sum, method: 'bank_transfer', ...(key ? { account: key } : {}) });
    const tooMuch = await asks(coins(Number(balance?.withdrawable) + 1));
    check('the app: more than there is is not paid out', [['POST', `${API}/seller-center/payouts`]], 403, tooMuch.status, { note: JSON.stringify(tooMuch.said).slice(0, 200) });
    if (amount > 0) {
        const wanted = await asks(amount);
        const row = () => one(`select * from vendor_payout_requests where seller_id = ${shop.id} order by id desc limit 1`);
        if (check('the app: a payout is asked for', [['POST', `${API}/seller-center/payouts`]], [200, amount, coins(Number(balance.withdrawable) - amount)], [wanted.status, coins(row()?.amount), coins(mine(await account())?.withdrawable)], { note: JSON.stringify(wanted.said).slice(0, 300) })) {
            const desk = await atTheDesk(browser, 'owner');
            await desk.goto(`${BASE}/admin/marketplace/payouts`, { waitUntil: 'domcontentloaded' });
            const steps = [];
            for (const act of ['approve', 'mark-paid']) steps.push(await S.askPanel(desk, `${BASE}/admin/marketplace/payouts/${row().id}/${act}`, { reference: `TEST-${stamp}`, provider_reference: `TEST-${stamp}`, note: 'Sent in the test world', password: PASSWORD }));
            check('the desk: the payout is agreed and sent', [['POST', '/admin/marketplace/payouts/1/mark-paid']], 'paid', row().status, { note: JSON.stringify(steps).slice(0, 500) });
            check('the app: what was sent is off the balance', [['GET', `${API}/seller-center/payouts`]], coins(ledger.net - amount), coins(mine(await account())?.balance), { note: JSON.stringify(mine(await account())) });
            await desk.context().close();
        }
    }

    // The same figures in the panel of the shop.
    const panel = await inThePanel(browser, email);
    const figuresOf = async (address) => {
        const answer = await panel.goto(BASE + address, { waitUntil: 'domcontentloaded' });

        return { status: answer.status(), said: await panel.locator('body').innerText().then((said) => ({ amounts: S.amounts(said), said })) };
    };
    const details = await figuresOf(`/vendor/orders/details/${first.id}`);
    check('the panel: the order shows the total of the app', [['GET', `/vendor/orders/details/${first.id}`]], [200, true], [details.status, details.said.amounts.includes(coins(order(first.id).order_amount))], { note: details.said.said.replace(/\s+/g, ' ').slice(-900) });
    const paidOut = await figuresOf('/vendor/business-settings/payouts');
    const now = mine(await account());
    check('the panel: the payouts page shows the balance of the app', [['GET', '/vendor/business-settings/payouts']], [200, true], [paidOut.status, paidOut.said.amounts.includes(coins(now?.withdrawable))], { note: `${JSON.stringify(now)} ${paidOut.said.said.replace(/\s+/g, ' ').slice(300, 1400)}` });
    await panel.context().close();

    const reconciled = artisan('world:reconcile');
    check('the books of the world agree', [['GET', `${API}/seller-center/statement`]], true, /Differences: 0/.test(reconciled), { note: reconciled.slice(-500) });
    if (process.argv.includes('--say')) console.log(seen.join('\n'));

    return done();
};

(async () => {
    const browser = await launch();
    const told = [];
    for (const market of MARKETS.length ? MARKETS : Object.keys(S.OF)) {
        try { told.push(await theMarket(browser, market)); } catch (fault) { console.log(`FAULT ${market} the script stopped: ${fault.stack.slice(0, 600)}`); told.push({ market, stopped: true }); }
    }
    console.log(JSON.stringify(told));
    await browser.close();
})();
