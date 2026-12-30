// Who may do what in a shop: a packer who may only see orders, a manager without the money, a manager of one market, and the owner beside the shop next door. Each asks for what is theirs and
// for what is not, in the app and in the panel; what was refused is also looked for in the database, where nothing may have moved.
//
//   w js e3-staff.js [KW EG ...] [--record]
const { ALONE, BASE, launch, rows, artisan, judge } = require('./lib');
const { OF, isOf } = require('./shopper');
const { seller, signInToTheApp, inThePanel } = require('./panels');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const BESIDE = { SA: 'AE', AE: 'KW', KW: 'QA', QA: 'BH', BH: 'OM', OM: 'EG', EG: 'SY' };
const API = '/api/v3/seller';
const NO = [401, 403, 404, 422];

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e3-staff', { market, device: 'the seller app by its API, the panel on a desktop 1440' });
    const cc = market.toLowerCase();
    const one = (question) => rows(question)[0];
    const sellerId = (number) => Number(one(`select id from sellers where email = 'seller${number}.${cc}@world.test'`).id);
    const [mine, next] = [sellerId(1), sellerId(2)];
    const tokenOf = async (email) => (await signInToTheApp(email)).token;
    const [owner, manager, packer] = [await tokenOf(`seller1.${cc}@world.test`), await tokenOf(`shop1staff1.${cc}@world.test`), await tokenOf(`shop1staff2.${cc}@world.test`)];
    if (!check('the owner, the manager and the packer sign in to the app', [['POST', `${API}/auth/login`]], [true, true, true], [owner, manager, packer].map(Boolean))) return { market, checks: count(), faults: 1 };
    const as = (token, inMarket = market) => (method, address, body) => seller({ token, market: inMarket }, method, address, body);
    const latest = (table, where) => one(`select id from ${table} where ${where} order by id desc limit 1`)?.id;
    const own = { order: latest('orders', `seller_id = ${mine} and seller_is = 'seller' and ${ALONE ? `(currency_code = '${OF[market].currency}' or currency_code is null)` : `currency_code = '${OF[market].currency}'`} and order_status in ('pending', 'confirmed', 'processing')`), product: latest('products', `user_id = ${mine} and added_by = 'seller' and ${isOf(market)}`) };
    const theirs = {
        order: latest('orders', `seller_id = ${next} and seller_is = 'seller' and order_status not in ('delivered', 'canceled')`) ?? latest('orders', `seller_id = ${next} and seller_is = 'seller'`),
        product: latest('products', `user_id = ${next} and added_by = 'seller'`), coupon: latest('coupons', `seller_id = ${next}`),
        refund: one(`select r.id from refund_requests r join orders o on o.id = r.order_id where o.seller_id = ${next} order by r.id desc limit 1`)?.id ?? 0,
        role: latest('seller_roles', `seller_id = ${next}`), staff: latest('seller_staff', `seller_id = ${next}`),
    };

    // The packer.
    const pack = as(packer);
    const seen = await pack('POST', '/orders/list', { limit: 5, offset: 1, status: 'all' });
    const detail = await pack('GET', `/orders/${own.order}`);
    check('the app: the packer sees the orders of the shop', [['POST', `${API}/orders/list`], ['GET', `${API}/orders/1`]], [200, true, 200], [seen.status, (seen.said.orders ?? []).every((row) => Number(row.seller_id) === mine) && seen.said.orders?.length > 0, detail.status], { role: 'shop staff', note: JSON.stringify(detail.said).slice(0, 200) });
    const before = one(`select order_status, payment_status from orders where id = ${own.order}`);
    const KEPT = [
        ['PUT', `/orders/order-detail-status/${own.order}`, { order_status: 'canceled' }], ['GET', '/products/list?limit=5&offset=1'], ['PUT', '/products/quantity-update', { product_id: own.product, current_stock: 1 }], ['POST', '/products/add', {}],
        ['POST', '/pos/place-order', {}], ['GET', '/coupon/list?limit=5&offset=1'], ['GET', '/seller-center/statement'], ['GET', '/transactions'], ['GET', '/seller-center/payouts'], ['POST', '/seller-center/payouts', { amount: 1 }], ['POST', '/balance-withdraw', { amount: 1 }],
        ['POST', '/refund/refund-status-update', { refund_status: 'approved' }], ['GET', '/seller-center/security/staff'], ['POST', '/seller-center/security/staff', { name: 'x' }], ['PUT', '/shop-update', { name: 'x' }], ['PUT', '/seller-update', { password: 'x' }], ['DELETE', '/account-delete'],
    ];
    const answers = [];
    for (const [method, address, body] of KEPT) answers.push([address, (await pack(method, address, body)).status]);
    check('the app: the packer is refused everything else', KEPT.map(([method, address]) => [method, API + address.split('?')[0].replace(/\/\d+$/, '/1')]), KEPT.map(([, address]) => [address, 403]), answers, { role: 'shop staff' });
    check('the app: nothing of the shop moved', [['PUT', `${API}/orders/order-detail-status/1`]], before, one(`select order_status, payment_status from orders where id = ${own.order}`), { role: 'shop staff' });
    const about = await pack('GET', '/seller-info');
    const tax = await pack('GET', '/get-vat-tax-report-list?limit=5&offset=1');
    check('the app: the packer is not told the bank account, the wallet and the earnings of the shop', [['GET', `${API}/seller-info`], ['GET', `${API}/get-vat-tax-report-list`]], [null, null, 403], [about.said.account_no ?? null, about.said.wallet ? 'a wallet' : null, tax.status], { role: 'shop staff' });

    // The manager, free of a market an earlier walk held him to.
    const staff = latest('seller_staff', `email = 'shop1staff1.${cc}@world.test'`);
    const free = () => artisan('gcc:seller-market:revoke', String(mine), '--all', `--staff=${staff}`, '--revoked-by=1', '--reason=A walk through the test world', '--write');
    if (!ALONE) free();
    const manage = as(manager);
    const goods = await manage('GET', '/products/list?limit=5&offset=1');
    const money = [await manage('GET', '/seller-center/statement'), await manage('POST', '/seller-center/payouts', { amount: 1 }), await manage('GET', '/seller-center/security/staff'), await manage('PUT', '/shop-update', {})];
    check('the app: the manager runs the goods and not the money, the staff or the shop', [['GET', `${API}/products/list`], ['GET', `${API}/seller-center/statement`]], [200, 403, 403, 403, 403], [goods.status, ...money.map(({ status }) => status)], { role: 'shop staff' });

    // The shop next door, by its numbers.
    const state = () => [
        one(`select order_status, payment_status, order_amount from orders where id = ${theirs.order}`), one(`select status, current_stock, unit_price, name from products where id = ${theirs.product}`), theirs.coupon ? one(`select status, discount, title from coupons where id = ${theirs.coupon}`) : null,
        theirs.refund ? one(`select status from refund_requests where id = ${theirs.refund}`) : null, one(`select name, permissions from seller_roles where id = ${theirs.role}`), one(`select name, status, email from seller_staff where id = ${theirs.staff}`),
    ];
    const untouched = state();
    const own1 = as(owner);
    const NEXT = [
        ['GET', `/orders/${theirs.order}`], ['GET', `/orders/${theirs.order}/breakdown`], ['GET', `/orders/${theirs.order}/invoice`], ['GET', `/pos/get-invoice?id=${theirs.order}`], ['PUT', `/orders/order-detail-status/${theirs.order}`, { order_status: 'canceled' }],
        ['POST', '/orders/update-payment-status', { order_id: theirs.order, payment_status: 'paid' }], ['PUT', '/orders/assign-delivery-man', { order_id: theirs.order, delivery_man_id: 1 }], ['POST', '/orders/address-update', { order_id: theirs.order, address: 'x' }],
        ['GET', `/products/edit/${theirs.product}`], ['GET', `/products/details/${theirs.product}`], ['GET', `/products/review-list/${theirs.product}`], ['PUT', '/products/quantity-update', { product_id: theirs.product, current_stock: 1, variation: '[]' }], ['PUT', '/products/status-update', { id: theirs.product, status: 0 }],
        ['DELETE', `/products/delete/${theirs.product}`], ['POST', `/seller-center/inventory/products/${theirs.product}/adjust`, { quantity: 1, reason: 'a try' }], ['GET', `/products/${next}/all-products?limit=5&offset=1`],
        ...(theirs.coupon ? [['PUT', `/coupon/status-update/${theirs.coupon}`, { status: 0 }], ['DELETE', `/coupon/delete/${theirs.coupon}`]] : []),
        ...(theirs.refund ? [['GET', `/refund/refund-details?refund_request_id=${theirs.refund}`], ['POST', '/refund/refund-status-update', { refund_request_id: theirs.refund, refund_status: 'approved', note: 'a try' }]] : []),
        ['PUT', `/seller-center/security/staff/${theirs.staff}`, { name: 'taken', status: 'inactive' }], ['DELETE', `/seller-center/security/roles/${theirs.role}`],
    ];
    const told = [];
    for (const [method, address, body] of NEXT) {
        const { status, said } = await own1(method, address, body);
        const text = JSON.stringify(said);
        told.push([method, address, status, NO.includes(status) || text.length < 260 ? 'closed' : text.slice(0, 200)]);
    }
    const open = told.filter(([, , , how]) => how !== 'closed');
    check('the app: the shop next door is closed to the owner of this one', NEXT.map(([method, address]) => [method, API + address.split('?')[0].replace(/\/\d+/g, '/1')]), [], open.map(([method, address, status, how]) => [method, address, status, how]), { role: 'seller', note: JSON.stringify(told.map(([, address, status]) => [address, status])) });
    check('the app: nothing of the shop next door moved', NEXT.filter(([method]) => method !== 'GET').map(([method, address]) => [method, API + address.replace(/\/\d+/g, '/1')]), untouched, state(), { role: 'seller' });

    // The doors of the platform.
    const doors = [];
    for (const token of [owner, manager]) for (const address of ['/api/platform-admin/v1/markets', '/api/platform-admin/v1/orders', '/api/platform-admin/v1/own-products', '/api/v1/customer/info', '/api/v2/delivery-man/info', '/admin/dashboard', '/admin/orders/list/all', '/admin/system-setup/storefronts']) {
        const answer = await fetch(BASE + address, { redirect: 'manual', headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'X-Storefront': market } });
        if (answer.status < 300) doors.push([address, answer.status, (await answer.text()).slice(0, 120)]);
    }
    check('the token of a shop opens no door of the platform, of a customer or of a courier', [['GET', '/api/platform-admin/v1/markets'], ['GET', '/admin/dashboard']], [], doors, { role: 'seller' });

    // A manager of one market.
    const beside = BESIDE[market];
    if (beside) {
        const grant = (markets) => artisan('gcc:seller-market:assign', String(mine), markets, `--staff=${staff}`, '--granted-by=1', '--reason=A walk through the test world', '--write');
        const said = grant(beside);
        const [here, there] = [await as(manager, market)('GET', '/products/list?limit=5&offset=1'), await as(manager, beside)('GET', '/products/list?limit=50&offset=1')];
        const codes = [...new Set((Array.isArray(there.said) ? there.said : there.said.products ?? []).map(({ id }) => id))];
        const marketsShown = codes.length ? rows(`select distinct storefront_country c from products where id in (${codes.join()})`).map(({ c }) => c) : [];
        const byNumber = await as(manager, beside)('GET', `/orders/${own.order}`);
        const ownOrder = await as(manager, beside)('PUT', `/orders/order-detail-status/${own.order}`, { order_status: 'canceled' });
        check(`the app: a manager who was given ${beside} alone sees and does that alone`, [['GET', `${API}/products/list`], ['GET', `${API}/orders/1`]], [true, 200, [beside], true, true, before], [NO.includes(here.status), there.status, marketsShown, NO.includes(byNumber.status) || JSON.stringify(byNumber.said).length < 10, NO.includes(ownOrder.status), one(`select order_status, payment_status from orders where id = ${own.order}`)],
            { role: 'shop staff', note: `${said.slice(0, 200)} ${JSON.stringify([here.status, here.said, byNumber.status, byNumber.said, ownOrder.status]).slice(0, 400)}` });
        const inside = await inThePanel(browser, `shop1staff1.${cc}@world.test`, { door: '/vendor/staff-auth/login' });
        const page = await inside.goto(`${BASE}/vendor/orders/details/${own.order}`, { waitUntil: 'domcontentloaded' });
        const isShown = page.status() === 200 && (await inside.locator('body').innerText()).includes(own.order) && inside.url().includes(own.order);
        check('the panel: an order of the other market does not open for that manager', [['GET', '/vendor/orders/details/1']], false, isShown, { role: 'shop staff', note: `${page.status()} ${inside.url()}` });
        await inside.context().close();
        free();
    }

    // The packer in the panel.
    const page = await inThePanel(browser, `shop1staff2.${cc}@world.test`, { door: '/vendor/staff-auth/login' });
    const goes = async (address) => (await page.goto(BASE + address, { waitUntil: 'domcontentloaded' })).status();
    const PAGES = ['/vendor/products/list/all', '/vendor/products/add', '/vendor/pos', '/vendor/coupon/index', '/vendor/transaction/order-list', '/vendor/report/order-report', '/vendor/analytics', '/vendor/business-settings/payouts', '/vendor/business-settings/withdraw/index', '/vendor/business-settings/staff', '/vendor/shop/payment-information', '/vendor/profile/index', '/vendor/audit', '/vendor/refund/index/pending'];
    const opened = await goes('/vendor/orders/list/all');
    const closed = [];
    for (const address of PAGES) closed.push([address, await goes(address)]);
    check('the panel: the packer sees the orders and no other page', [['GET', '/vendor/orders/list/all'], ...PAGES.map((address) => ['GET', address])], [200, PAGES.map((address) => [address, 403])], [opened, closed], { role: 'shop staff' });
    await page.goto(`${BASE}/vendor/orders/details/${own.order}`, { waitUntil: 'domcontentloaded' });
    const tried = await page.evaluate(async ([address, id]) => {
        const token = document.querySelector('meta[name="_token"], meta[name="csrf-token"]')?.content;
        return (await fetch(address, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ id, order_status: 'canceled' }) })).status;
    }, ['/vendor/orders/status', own.order]);
    check('the panel: the packer cannot move an order', [['POST', '/vendor/orders/status']], [403, before], [tried, one(`select order_status, payment_status from orders where id = ${own.order}`)], { role: 'shop staff' });
    const link = await goes(`/vendor/orders/details/${theirs.order}`);
    check('the panel: an order of the shop next door does not open', [['GET', '/vendor/orders/details/1']], false, link === 200 && page.url().endsWith(`/${theirs.order}`) && (await page.locator('body').innerText()).includes(theirs.order), { role: 'shop staff', note: `${link} ${page.url()}` });
    const office = await goes('/admin/dashboard');
    check('the panel: the session of a shop does not open the office', [['GET', '/admin/dashboard']], true, office !== 200 || page.url().includes('login') || !page.url().includes('/admin/dashboard'), { role: 'shop staff', note: `${office} ${page.url()}` });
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
