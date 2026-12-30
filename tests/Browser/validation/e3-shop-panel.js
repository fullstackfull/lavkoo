// The trading day of a shop at its own website: goods written in the form with their pictures and a size, their price and stock, a coupon, a clearance, an order from new to delivered, one that is cancelled, goods that
// come back, a withdrawal and the pages of its figures. The customer buys as the customer app does. What the shop is shown is put beside the database.
//
//   w js e3-shop-panel.js [KW EG ...] [--record]
const { ALONE, BASE, launch, signIn: atTheDesk, go, send, rows, judge } = require('./lib');
const S = require('./shopper');
const { inThePanel } = require('./panels');
const { picture } = require('./pictures');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const one = (question) => rows(question)[0];
const SHOP = { role: 'seller' };
const day = (after) => new Date(Date.now() + after * 86400000).toISOString().slice(0, 10);
const wordsOf = async (page) => (await page.locator('body').innerText()).replaceAll('\u00a0', ' ').replace(/\s+/g, ' ');

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e3-shop-panel', { market, device: 'desktop 1440' });
    const { currency, decimals } = S.OF[market];
    const coins = (amount) => Number((Number(amount ?? 0) + 1e-9).toFixed(decimals));
    const cc = market.toLowerCase();
    const email = `seller2.${cc}@world.test`;
    const shop = one(`select id from sellers where email = '${email}'`).id;
    const page = await inThePanel(browser, email);
    page.who = email;
    const post = (address, fields) => S.askPanel(page, `${BASE}/vendor${address}`, fields);
    const stamp = Date.now().toString().slice(-7);
    const unit = { 2: 48.35, 3: 4.835 }[decimals] * (['SY', 'IQ'].includes(market) ? 1000 : 1);
    const code = `V3${market}${stamp}`;

    // The goods, written in the form.
    const sellsIn = rows(`select country from seller_market_scopes where seller_id = ${shop} and staff_id = 0`).length;
    await go(page, '/vendor/products/add');
    const isAsked = await page.locator('#market-of-a-new-row').count() > 0;
    if (isAsked) await Promise.all([page.waitForURL((url) => url.search.includes(`storefront=${market}`), { waitUntil: 'domcontentloaded' }), page.locator('#market-of-a-new-row').selectOption(market)]);
    const form = page.locator('#product_form');
    const label = (await form.locator('[name=unit_price]').locator('xpath=ancestor::div[contains(concat(" ", @class, " "), " k-field ")][1]').innerText()).replace(/\s+/g, ' ');
    const written = [currency, one(`select symbol from currencies where code = '${currency}'`).symbol];
    check('the shop\'s website: a shop of several markets is asked which one, and the form speaks its money', [['GET', '/vendor/products/add']], [sellsIn > 1, true], [isAsked, written.some((unitName) => label.includes(unitName))], { ...SHOP, note: `${sellsIn} ${label}` });
    const chosen = await form.evaluate((box) => { const field = box.querySelector('select[name=category_id]'); return [...field.options].map(({ value }) => value).find((value) => Number(value) > 0); });
    const names = form.locator('[name="name[]"]');
    await names.nth(0).evaluate((field, words) => { field.value = words; }, `Panel soap ${stamp}`);
    if (await names.count() > 1) await names.nth(1).evaluate((field, words) => { field.value = words; }, `صابون اللوحة ${stamp}`);
    for (const field of await form.locator('textarea[name="description[]"]').all()) await field.evaluate((box) => { box.value = '<p>Invented goods</p>'; });
    await form.locator('[name=image]').setInputFiles({ name: 'front.png', mimeType: 'image/png', buffer: picture(500) });
    await form.locator('[name="images[]"]').first().setInputFiles({ name: 'side.png', mimeType: 'image/png', buffer: picture(500) });
    await form.evaluate((box, fields) => {
        for (const [name, value] of Object.entries(fields)) { const field = box.querySelector(`[name="${name}"]`); field.value = value; window.jQuery(field).trigger('change'); }
    }, { category_id: chosen, code, unit_price: unit.toFixed(decimals), current_stock: '30', discount: '0', shipping_cost: '0' });
    const answered = page.waitForResponse((answer) => answer.request().method() === 'POST' && answer.url().endsWith('/vendor/products/add'));
    await page.locator('.product-add-requirements-check').first().evaluate((button) => button.click());
    await page.locator('.swal2-confirm').click();
    const first = await (await answered).text().catch(() => '');
    await page.waitForURL((url) => !url.pathname.endsWith('/products/add'), { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
    const product = () => one(`select * from products where code = '${code}'`);
    if (!check('the shop\'s website: goods are written in the form, with pictures', [['GET', '/vendor/products/add'], ['POST', '/vendor/products/add']], [String(shop), market, unit, 30, true], [product()?.user_id, S.countryOf(product()), Number(product()?.unit_price), Number(product()?.current_stock), JSON.parse(product()?.images ?? '[]').length > 0], { ...SHOP, note: first.slice(0, 300) })) {
        await page.context().close();

        return { market, checks: count(), faults: faults().length };
    }
    const { id } = product();
    if (Number(product().request_status) !== 1) {
        const desk = await atTheDesk(browser, `staff1.${cc}`);
        await S.askPanel(desk, `${BASE}/admin/products/approve-status`, { id });
        await desk.context().close();
    }
    if (Number(product().status) !== 1) await post('/products/status-update', { id, status: 1 });
    await go(page, `/vendor/products/list/approved?searchValue=${stamp}`);
    const list = await wordsOf(page);
    check('the shop\'s website: its list shows the goods with the price in the money of the market', [['GET', '/vendor/products/list/{type}']], [true, true], [list.includes(stamp), S.amounts(list).includes(coins(unit))], { ...SHOP, note: list.slice(-900) });
    const counted = await post('/products/update-quantity', { product_id: id, current_stock: 40 });
    const moved = one(`select qty_change, balance_after from stock_movements where product_id = ${id} order by id desc limit 1`);
    check('the shop\'s website: a count is typed and written down', [['POST', '/vendor/products/update-quantity']], [40, 10], [Number(product().current_stock), Number(moved?.qty_change)], { ...SHOP, note: JSON.stringify([counted, moved]).slice(0, 300) });

    // A coupon and a clearance.
    await go(page, `/vendor/coupon/index${isAsked ? `?storefront=${market}` : ''}`);
    const word = `V3${stamp}`;
    const offer = coins(unit / 10);
    const said = await send(page, 'form[action$="/vendor/coupon/add"]', { coupon_type: 'discount_on_purchase', title: 'A coupon of the shop', code: word, limit: 3, discount_type: 'amount', discount: offer.toFixed(decimals), min_purchase: unit.toFixed(decimals), start_date: day(0), expire_date: day(60), customer_id: '0' });
    const coupon = one(`select *, ifnull(storefront_country, '${S.HOME}') market from coupons where code = '${word}'`);
    check('the shop\'s website: a coupon is written in the money of the market', [['GET', '/vendor/coupon/index'], ['POST', '/vendor/coupon/add']], [market, offer], [coupon?.market, coins(coupon?.discount)], { ...SHOP, note: said });
    const american = (date) => date.toLocaleDateString('en-US', { year: 'numeric', month: '2-digit', day: '2-digit' });
    await post('/clearance-sale/update-config', { setup_by: 'vendor', clearance_sale_duration: `${american(new Date(Date.now() - 86400000))} 12:00:00 AM - ${american(new Date(Date.now() + 20 * 86400000))} 11:59:59 PM`, discount_type: 'flat', discount_amount: 20, offer_active_time: 'always' });
    const added = await post('/clearance-sale/add-clearance-product', { 'productIds[]': id });
    await post('/clearance-sale/status-update', { status: 1 });
    const sale = one(`select p.discount_type, p.discount_amount, s.is_active from stock_clearance_products p join stock_clearance_setups s on s.id = p.setup_id where p.product_id = ${id}`);
    const cheaper = coins(unit * 0.8);
    const { said: seen } = await S.ask(market, 'GET', `/products/details/${product().slug}?guest_id=1`);
    const clearance = seen?.clearance_sale;
    check('the shop\'s website: goods are put into a clearance, and the customer app is told so', [['POST', '/vendor/clearance-sale/update-config'], ['POST', '/vendor/clearance-sale/add-clearance-product'], ['POST', '/vendor/clearance-sale/status-update']], ['percentage', 20, '1', 20], [sale?.discount_type, Number(sale?.discount_amount), sale?.is_active, Number(clearance?.discount_amount)], { ...SHOP, note: JSON.stringify([added, clearance ?? null]).slice(0, 400) });

    // A customer buys two with the coupon.
    // Where points are given, a line is taken back only from who holds the points it recorded, and with a coupon those are more than the order gave (GCC_LOYALTY_POINTS_ON_THE_LINES, the owner's
    // open choice). Who buys here in a shop of one country holds points enough.
    const buyer = await S.signIn(market, ALONE ? one("select email from users where email like 'customer%@world.test' and is_active = 1 order by loyalty_point desc limit 1").email.split('.')[0] : 'customer1');
    const buy = async (quantity, couponCode = '') => {
        for (const line of (await S.ask(market, 'GET', '/cart', null, buyer)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, buyer);
        const put = await S.ask(market, 'POST', '/cart/add', { id, quantity }, buyer);
        const [line] = (await S.ask(market, 'GET', '/cart', null, buyer)).said;
        if (!line) return { answer: S.words(put) };
        const way = S.standardOf((await S.ask(market, 'GET', '/shipping-method/by-seller/1/admin', null, buyer)).said);
        await S.ask(market, 'POST', '/shipping-method/choose-for-order', { cart_group_id: line.cart_group_id, id: way.id }, buyer);
        const taken = couponCode ? (await S.ask(market, 'GET', `/coupon/apply?code=${couponCode}`, null, buyer)).said : {};
        const [address] = (await S.ask(market, 'GET', '/customer/address/list', null, buyer)).said;
        const placed = await S.ask(market, 'GET', `/customer/order/place?address_id=${address.id}&billing_address_id=${address.id}${couponCode ? `&coupon_code=${couponCode}&coupon_discount=${taken.coupon_discount}` : ''}`, null, buyer);

        return { id: placed.said.order_ids?.[0], answer: S.words(placed), sending: Number(way.cost) };
    };
    const order = (number) => one(`select * from orders where id = ${number}`);
    const bought = await buy(2, word);
    const wanted = () => coins(2 * cheaper - offer + bought.sending + Number(order(bought.id).total_tax_amount));
    if (!check('the customer app: the clearance and the coupon make the price', [['GET', '/api/v1/customer/order/place']], bought.id ? wanted() : 'an order', bought.id ? coins(order(bought.id).order_amount) : 'none', { note: bought.answer })) {
        await page.context().close();

        return { market, checks: count(), faults: faults().length };
    }
    await go(page, '/vendor/orders/list/pending');
    const pending = await wordsOf(page);
    await go(page, `/vendor/orders/details/${bought.id}`);
    const detail = await wordsOf(page);
    const total = coins(order(bought.id).order_amount);
    check('the shop\'s website: the new order stands in the list and opens with the same total', [['GET', '/vendor/orders/list/{status}'], ['GET', '/vendor/orders/details/{id}']], [true, true], [pending.includes(String(bought.id)), S.amounts(detail).includes(total)], { ...SHOP, note: `${total} ${detail.slice(400, 1800)}` });
    const wallet = () => Number(one(`select total_earning from seller_wallets where seller_id = ${shop}`)?.total_earning ?? 0);
    const steps = [];
    for (const status of ['confirmed', 'processing', 'out_for_delivery']) { await post('/orders/status', { id: bought.id, order_status: status }); steps.push(order(bought.id).order_status); }
    await post('/orders/payment-status', { id: bought.id, payment_status: 'paid' });
    const last = await post('/orders/status', { id: bought.id, order_status: 'delivered' });
    check('the shop\'s website: the order goes from new to delivered and is paid', [['POST', '/vendor/orders/status'], ['POST', '/vendor/orders/payment-status']], ['confirmed', 'processing', 'out_for_delivery', 'delivered', 'paid'], [...steps, order(bought.id).order_status, order(bought.id).payment_status], { ...SHOP, note: JSON.stringify(last.said).slice(0, 300) });
    const books = one(`select seller_amount, admin_commission, currency_code from order_transactions where order_id = ${bought.id}`);
    check('the books: what the shop earns and the platform keeps make the goods', [['POST', '/vendor/orders/status']], [currency, coins(2 * cheaper - offer)], [S.moneyOf(books), coins(Number(books?.seller_amount) + Number(books?.admin_commission))], { ...SHOP, note: JSON.stringify(books ?? null) });

    const shelf = () => Number(product().current_stock);
    const full = shelf();
    const second = await buy(3);
    const during = shelf();
    await post('/orders/status', { id: second.id, order_status: 'canceled' });
    check('the shop\'s website: a cancelled order gives its goods back', [['POST', '/vendor/orders/status']], [38, 35, 'canceled', 38], [full, during, order(second.id)?.order_status, shelf()], { ...SHOP, note: second.answer });

    // Goods that come back.
    const line = one(`select id, price from order_details where order_id = ${bought.id}`);
    await S.ask(market, 'POST', '/customer/order/refund-store', { order_details_id: line.id, amount: line.price, refund_reason: 'The invented goods were the wrong size' }, buyer);
    const request = () => one(`select * from refund_requests where order_id = ${bought.id}`);
    await go(page, '/vendor/refund/index/pending');
    const asked = await wordsOf(page);
    await post('/refund/update-status', { id: request()?.id, refund_status: 'approved', approved_note: 'It may come back' });
    const agreed = request()?.status;
    const earned = wallet();
    const desk = await atTheDesk(browser, `staff1.${cc}`);
    const given = await S.askPanel(desk, `${BASE}/admin/refund-section/refund/refund-status-update`, { id: request()?.id, refund_status: 'refunded', payment_method: 'cash', payment_info: 'Paid by hand in the test world', customer_id: request()?.customer_id });
    await desk.context().close();
    check('the shop\'s website: the goods asked back are shown and agreed to, the desk gives the money, and it leaves what the shop earned', [['GET', '/vendor/refund/index/{status}'], ['POST', '/vendor/refund/update-status'], ['POST', '/admin/refund-section/refund/refund-status-update']], [true, 'approved', 'refunded', true], [asked.includes(String(bought.id)), agreed, request()?.status, wallet() < earned], { ...SHOP, note: JSON.stringify([given.said, earned, wallet()]).slice(0, 400) });

    // What it is shown of its money.
    const open = [];
    for (const address of ['/vendor/dashboard', '/vendor/marketplace', '/vendor/marketplace/statement', '/vendor/marketplace/payouts', '/vendor/transaction/order-list', '/vendor/report/order-report', '/vendor/business-settings/withdraw/index', '/vendor/clearance-sale']) {
        const answer = await page.goto(BASE + address, { waitUntil: 'domcontentloaded' });
        open.push([address, answer.status()]);
        if (address === '/vendor/dashboard') {
            // Whoever has sold in several currencies opens the one sum of them behind its line.
            const folded = page.locator('.k-purse__old > summary');
            if (await folded.count()) await folded.click();
            const figures = S.amounts(await wordsOf(page));
            check('the shop\'s website: the wallet on its first page is the one of the books', [['GET', '/vendor/dashboard']], true, figures.some((figure) => Math.abs(figure - coins(wallet())) < 1.01 / 10 ** decimals), { ...SHOP, note: `${wallet()} ${figures.slice(0, 20)}` });
        }
    }
    console.log(`note  ${market} ${JSON.stringify(open)}`);
    await post(`/clearance-sale/status-update`, { status: 0 });
    await page.context().close();

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const told = [];
    for (const market of MARKETS.length ? MARKETS : Object.keys(S.OF)) {
        try { told.push(await theMarket(browser, market)); } catch (fault) { console.log(`FAULT ${market} the script stopped: ${fault.stack.slice(0, 700)}`); told.push({ market, stopped: true }); }
    }
    console.log(JSON.stringify(told));
    await browser.close();
})();
