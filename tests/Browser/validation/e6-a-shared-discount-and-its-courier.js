// A discount the platform and a shop pay together, in a shop of one country (WORLD_COUNTRY), and the code a parcel is handed over for. The owner writes a coupon of which the shop is asked to
// bear a part; until the shop has said yes the platform bears all of it. The shop agrees in its panel, a customer buys with the coupon, the owner gives the parcel to a courier, and the
// courier's app takes no word of a delivery before the customer's code: a wrong one is refused, five of them close the door for a while, the right one opens it. What each side bears and
// what the shop earns is held against the sum worked out by hand.
//
//   WORLD_COUNTRY=KW node e6-a-shared-discount-and-its-courier.js [--record]
const { WAIT, ALONE, BASE, PASSWORD, launch, visitor, signIn, signInShop, go, send, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const F = require('./figures');

const PERCENT = 15;
const OF_THE_SHOP = 40;

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e6-a-shared-discount-and-its-courier', { market });
    const of = S.OF[market];
    const shop = S.shopOf(market);
    const small = market.toLowerCase();
    const one = (question) => rows(question)[0];
    const coins = (amount) => Number((Number(amount ?? 0) + 1e-9).toFixed(of.decimals));
    const { id: whose, share } = one(`select id, coalesce(sales_commission_percentage, (select value from business_settings where type = 'sales_commission')) as share from sellers where email = 'seller1.${small}@world.test'`);
    const wallet = () => Number(one(`select total_earning from seller_wallets where seller_id = ${whose}`).total_earning);
    const browser = await launch();
    const owner = await signIn(browser, 'owner');
    const panel = await signInShop(browser, `seller1.${small}`);
    const page = await visitor(browser);
    const broken = [];
    for (const each of [owner, panel, page]) {
        each.setDefaultTimeout(WAIT);
        if (each !== page) await each.addLocatorHandler(each.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
        each.on('pageerror', (fault) => !fault.message.startsWith('play() failed because the user') && broken.push(`${new URL(each.url()).pathname}: ${fault.message}`));
        each.on('response', (answer) => answer.status() >= 500 && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));
    }
    const quiet = async (at) => { await at.waitForLoadState('networkidle'); await at.waitForTimeout(600); };

    // ---- the coupon, and what the shop is asked
    const stamp = Date.now().toString().slice(-6);
    const code = `BOTH${stamp}`;
    const day = (more) => new Date(Date.now() + more * 86400000).toISOString().slice(0, 10);
    await go(owner, '/admin/coupon/add');
    await quiet(owner);
    const form = owner.locator('form[action$="/admin/coupon/add"][method=post]').first();
    if (!await form.isVisible()) await owner.locator('[data-k-make]').first().click();
    await form.locator('[name=coupon_type]').selectOption('discount_on_purchase', { force: true });
    // The shops are read anew for every answer to who pays.
    await Promise.all([owner.waitForResponse((answer) => /vendor/.test(answer.url()) && answer.ok()), owner.locator('label[for^="k-choice-coupon_bearer"]').last().click()]);
    await owner.waitForTimeout(700);
    // The picker lies over its list, which is set as the picker sets it.
    await form.evaluate((box, answers) => { for (const [name, value] of Object.entries(answers)) window.jQuery(box).find(`[name=${name}]`).val(value).trigger('change'); }, { seller_id: String(whose), customer_id: '0' });
    await owner.locator('label[for^="k-choice-discount_type"]').last().click();
    const isLit = await owner.locator('[data-k-choose=coupon_bearer]').evaluate((group) => { const [pill, chosen] = [group.querySelector('.k-segments__lit'), group.querySelector('label:has(input:checked)')]; return Math.abs(pill.offsetLeft - chosen.offsetLeft) < 2; });
    check('the owner: the answer that was chosen is the lit one', [['GET', '/admin/coupon/add']], true, isLit);
    check('the owner: a shared discount asks how much of it the shop bears', [['GET', '/admin/coupon/add']], true, await form.locator('[name=shop_share_percent]').isVisible());
    await shot(owner, `${market}-shared-coupon`);
    const written = await send(owner, 'form[action$="/admin/coupon/add"][method=post]', {
        title: 'خصم مشترك', code, shop_share_percent: String(OF_THE_SHOP), limit: '9',
        discount: String(PERCENT), min_purchase: '1', max_discount: '100000', start_date: day(-1), expire_date: day(20),
    }).catch((fault) => fault.message.slice(0, 200));
    const coupon = one(`select * from coupons where code = '${code}'`);
    if (!check('the owner: the shared coupon is kept', [['POST', '/admin/coupon/add']], ['shared', OF_THE_SHOP, Number(whose)], [coupon?.coupon_bearer, Number(coupon?.shop_share_percent), Number(coupon?.seller_id)], { note: String(written) })) { await browser.close(); process.exit(1); }

    // ---- one purchase of the shop's goods with it
    const goods = rows(`select id, slug, unit_price from products where added_by = 'seller' and user_id = ${whose} and status = 1 and request_status = 1 and product_type = 'physical' and discount = 0 and current_stock > 20 and (variation is null or variation in ('', '[]')) order by unit_price limit 2`)
        .map((product) => ({ ...product, price: Number(product.unit_price) }));
    // As the platform ships, a coupon of 15 % is refused below 15 of the shop's money (GCC_COUPON_PERCENTAGE_OF_ELIGIBLE_TOTAL), whatever its least purchase says.
    const pieces = [Math.max(2, Math.ceil((PERCENT * 1.2 - goods[1].price) / goods[0].price)), 1];
    const nets = goods.map(({ price }, at) => coins(price * pieces[at]));
    const net = coins(nets[0] + nets[1]);
    const off = coins(net * PERCENT / 100);
    const market_ = `${market.toLowerCase()}`;
    const customer = one(`select id, email from users where email like 'customer%.${market_}@world.test' and is_active = 1 and phone like '+${of.dial}%' order by id desc limit 1`);
    await S.signInOnTheSite(page, market, { email: customer.email });
    const { said: { token } } = await S.ask(market, 'POST', '/auth/login', { email_or_phone: customer.email, password: PASSWORD, type: 'email', guest_id: '1' });
    const buys = async () => {
        for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
        for (const [at, quantity] of pieces.entries()) await S.intoTheBasket(page, market, goods[at].slug, { quantity });
        await S.toTheAddress(page, market);
        await page.locator('#coupon-code-ajax [name=code]').fill(code);
        await Promise.all([page.waitForResponse((answer) => answer.url().includes('/coupon/apply')), page.locator('.lk-sums__coupon.is-taken').waitFor(), page.locator('#apply-coupon-code').click()]);
        await S.ready(page);
        await S.toThePayment(page);
        const last = S.lastOrder();
        await S.payOnTheSite.cash(page);

        return S.ordersAfter(market, last)[0];
    };
    const sharesOf = (id) => { const row = one(`select sum(discount) as whole, sum(platform_amount) as platform, sum(shop_amount) as shop from order_discount_shares where order_id = ${id} and source = 'coupon' and replaced_at is null`); return [row.whole, row.platform, row.shop].map(Number).map((amount) => Number(amount.toFixed(6))); };
    const borne = coins(off * OF_THE_SHOP / 100);

    const early = await buys();
    check('before the shop has answered, the platform bears the whole discount', [['POST', '/checkout-complete']], [off, off, 0], sharesOf(early.id), { note: `${net} × ${PERCENT} % = ${off}` });

    // ---- the shop reads what it is asked, and agrees
    await go(panel, '/vendor/platform-offers');
    await quiet(panel);
    const letter = panel.locator('.k-letter', { hasText: code }).first();
    await letter.waitFor();
    await letter.scrollIntoViewIfNeeded();
    const asked = await letter.innerText();
    check('the shop: the letter names the discount and its own part of it', [['GET', '/vendor/platform-offers']], [true, true], [new RegExp(`\\b${PERCENT}\\b`).test(asked), new RegExp(`\\b${OF_THE_SHOP}\\b`).test(asked)], { note: asked.replace(/\s+/g, ' ').slice(0, 260) });
    await shot(panel, `${market}-offer-of-the-platform`, false);
    await letter.locator('button[value=accepted]').click();
    for (let waited = 0; waited < 40 && one(`select count(*) as many from discount_agreements where seller_id = ${whose} and reference = '${coupon.id}' and decision = 'accepted'`)?.many === '0'; waited += 1) await panel.waitForTimeout(250);
    const agreed = one(`select who_pays, shop_percent, decision from discount_agreements where seller_id = ${whose} order by id desc limit 1`);
    check('the shop: its yes is kept with its part', [['GET', '/vendor/platform-offers']], ['shared', OF_THE_SHOP, 'accepted'], [agreed?.who_pays, Number(agreed?.shop_percent), agreed?.decision]);

    const order = await buys();
    const working = `${pieces[0]} × ${goods[0].price} + ${pieces[1]} × ${goods[1].price} = ${net}; − ${PERCENT} % = ${off}, of it ${OF_THE_SHOP} % by the shop = ${borne}`;
    check('once it has agreed, each bears its part, and the two are the discount', [['POST', '/checkout-complete']], [off, coins(off - borne), borne], sharesOf(order.id), { note: working });
    const sending = Number(S.STANDARD.cost);
    const taxes = F.taxesOf(nets, off).map(coins);
    const paid = F.together({ goods: net, discount: 0, coupon: off, tax: taxes[0] + taxes[1], shipping: sending });
    await S.open(page, `${shop}/account-order-details?id=${order.id}`);
    await S.ready(page);
    const said = await page.locator('body').innerText();
    F.beside({ market, check, about: [['POST', '/checkout-complete']], name: 'a discount paid by both', order: order.id, working: `${working}; + ${sending}`, byHand: paid, places: { 'the page of the payment': page.toBePaid, 'the order page': await F.billOn(page), 'the database': F.rowOf(order) } });

    // ---- the parcel goes to a courier, who needs the code
    const secret = one(`select verification_code from orders where id = ${order.id}`).verification_code;
    check('the customer reads the code of the parcel on the page of the order', [['GET', '/account-order-details']], true, said.includes(String(secret)));
    await shot(page, `${market}-order-with-its-code`);
    const courier = one(`select id, phone, country_code from delivery_men where email = 'courier1.${small}@world.test'`);
    for (const status of ['confirmed', 'processing']) await S.askPanel(owner, `${BASE}/admin/orders/status`, { id: order.id, order_status: status });
    await go(owner, `/admin/orders/details/${order.id}`);
    const given = await owner.evaluate((where) => fetch(where, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="_token"], meta[name="csrf-token"]').content }, method: 'POST' }).then((answer) => answer.status), `${BASE}/admin/orders/add-delivery-man/${order.id}/${courier.id}`);
    check('the owner gives the parcel to a courier', [['POST', '/admin/orders/add-delivery-man/{order_id}/{d_man_id}']], Number(courier.id), Number(one(`select delivery_man_id from orders where id = ${order.id}`).delivery_man_id), { note: `answered ${given}` });
    const app = async (method, address, fields, as) => { const answer = await fetch(`${BASE}/api/v2/delivery-man${address}`, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(as ? { Authorization: `Bearer ${as}` } : {}) }, body: fields ? JSON.stringify(fields) : undefined }); const text = await answer.text(); try { return { status: answer.status, said: JSON.parse(text) }; } catch { return { status: answer.status, said: text.slice(0, 200) }; } };
    const { said: { token: his }, status: signedIn } = await app('POST', '/auth/login', { country_code: courier.country_code, phone: courier.phone, password: PASSWORD });
    if (!check('the courier signs in to the app', [['POST', '/api/v2/delivery-man/auth/login']], [200, true], [signedIn, Boolean(his)])) { await browser.close(); process.exit(1); }
    const stateOf = () => one(`select order_status from orders where id = ${order.id}`).order_status;
    await app('PUT', '/update-order-status', { order_id: order.id, status: 'out_for_delivery' }, his);
    check('the courier sets out', [['PUT', '/api/v2/delivery-man/update-order-status']], 'out_for_delivery', stateOf());
    const tooSoon = await app('PUT', '/update-order-status', { order_id: order.id, status: 'delivered' }, his);
    check('without the code nothing is delivered', [['PUT', '/api/v2/delivery-man/update-order-status']], ['out_for_delivery', 0], [stateOf(), tooSoon.said.success], { note: tooSoon.said.message });
    const wrong = String((Number(secret) + 1) % 1000000).padStart(String(secret).length, '1');
    const answers = [];
    for (let n = 0; n < 6; n += 1) answers.push((await app('POST', '/verify-order-delivery-otp', { order_id: order.id, verification_code: wrong }, his)).status);
    check('a wrong code is refused, and after five of them the door is closed for a while', [['POST', '/api/v2/delivery-man/verify-order-delivery-otp']], [403, 403, 403, 403, 403, 429], answers);
    const tooEarly = await app('POST', '/verify-order-delivery-otp', { order_id: order.id, verification_code: secret }, his);
    check('while it is closed not even the right code opens it', [['POST', '/api/v2/delivery-man/verify-order-delivery-otp']], [429, 'out_for_delivery'], [tooEarly.status, stateOf()]);
    artisan('cache:clear', 'limiter');   // the quarter of an hour is over
    const right = await app('POST', '/verify-order-delivery-otp', { order_id: order.id, verification_code: secret }, his);
    check('the right code opens it', [['POST', '/api/v2/delivery-man/verify-order-delivery-otp']], 200, right.status, { note: JSON.stringify(right.said) });

    // ---- what the shop earns
    const before = wallet();
    const done = await app('PUT', '/update-order-status', { order_id: order.id, status: 'delivered' }, his);
    check('the courier hands it over, and the cash is on the order', [['PUT', '/api/v2/delivery-man/update-order-status']], ['delivered', 'paid'], Object.values(one(`select order_status, payment_status from orders where id = ${order.id}`)), { note: JSON.stringify(done.said) });
    const again = await app('PUT', '/update-order-status', { order_id: order.id, status: 'delivered' }, his);
    // The order is charged its commission to two decimals, in a dinar shop of one country too; its lines are charged to the fils.
    const commission = Number(((net - off) * Number(share) / 100).toFixed(2));
    const books = one(`select count(*) as many, sum(admin_commission) as commission, sum(seller_amount) as shop from order_transactions where order_id = ${order.id}`);
    const earned = net - borne - commission;
    const how = `${net} − ${borne} − (${net} − ${off}) × ${Number(share)} % to two decimals (${commission}) = ${earned.toFixed(6)}`;
    check('the platform keeps its commission of what was paid for the goods', [['PUT', '/api/v2/delivery-man/update-order-status']], coins(commission), coins(books.commission), { note: how });
    console.log(`note  ${market} the commission of the order is ${coins(books.commission)}, and its lines come to ${coins(one(`select sum(commission_amount) as sum from order_item_commissions where order_id = ${order.id}`).sum)}`);
    check('the wallet of the shop grows once by the goods less its part and the commission', [['PUT', '/api/v2/delivery-man/update-order-status']], [coins(earned), '1'], [coins(wallet() - before), books.many], { note: `${how}; ${JSON.stringify(again.said)}` });
    await go(owner, `/admin/orders/details/${order.id}`);
    await quiet(owner);
    await shot(owner, `${market}-order-of-a-shared-discount`);
    await go(panel, `/vendor/orders/details/${order.id}`);
    await quiet(panel);
    await shot(panel, `${market}-shop-order-of-a-shared-discount`);

    check('a shared discount: nothing on the pages fails', [['GET', '/vendor/platform-offers']], [], [...new Set(broken)]);
    check('the books agree after it, but for what a wallet was cut by', [], [], S.missedByTheBooks(artisan('world:reconcile'), S.intoTheWallet(market)));
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
