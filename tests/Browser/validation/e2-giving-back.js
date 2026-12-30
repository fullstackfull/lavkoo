// What a customer of a shop of one country (WORLD_COUNTRY) does on the website after the order, by its buttons: calls one off, gets one delivered and gathers points for it, gives a part of it
// back and then the rest, reads the money in the wallet, and turns points into money. The desk is the owner in the panel, by the panel's buttons too. What comes back is worked out by hand
// from what was paid: the goods less what was taken off them, less the coupon's share of the part, and never the sending.
//
//   WORLD_COUNTRY=IQ node e2-giving-back.js [--record]
const { WAIT, ALONE, BASE, PASSWORD, launch, visitor, signIn, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const F = require('./figures');
const { askBack, payBack } = require('./returns');

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e2-giving-back', { market });
    const of = S.OF[market];
    const shop = S.shopOf(market);
    const small = market.toLowerCase();
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    // Two answers of the owner's that the money and the points of a return depend on (docs/gcc/OPEN-FINANCIAL-DECISIONS.md). The walk counts as the shop is set, and says what that costs.
    const { isWhole: isCreditedWhole, cut, credited: intoTheWallet } = S.intoTheWallet(market);
    const areOnTheLines = /true/.test(artisan('tinker', "--execute=echo json_encode((bool) config('gcc.loyalty.points_are_recorded_on_the_lines'));"));
    const order = (id) => rows(`select * from orders where id = ${id}`)[0];
    const browser = await launch();
    const [customer] = rows(`select u.id, u.email from users u join shipping_addresses a on a.customer_id = u.id and a.is_guest = 0 and a.country = '${of.country}' where u.email = 'customer5.${small}@world.test' limit 1`);
    const points = () => Number(Number(rows(`select loyalty_point as held from users where id = ${customer.id}`)[0].held).toFixed(4));
    const wallet = () => coins(S.walletOf(market, customer.id));
    const token = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: customer.email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
    const inOffers = 'id not in (select product_id from flash_deal_products) and id not in (select product_id from deal_of_the_days)';
    const goods = rows(`select id, slug, unit_price, discount, discount_type, current_stock from products where added_by = 'admin' and status = 1 and product_type = 'physical' and current_stock > 40 and (variation is null or variation in ('', '[]')) and ${inOffers} order by discount > 0 desc, unit_price desc limit 2`)
        .map((product) => ({ ...product, price: Number(product.unit_price), off: F.offOf(product) }));
    const stock = () => goods.map(({ id }) => Number(rows(`select current_stock from products where id = ${id}`)[0].current_stock));

    const page = await visitor(browser);
    page.setDefaultTimeout(WAIT);
    const broken = [];
    page.on('pageerror', (fault) => broken.push(`${new URL(page.url()).pathname}: ${fault.message}`));
    page.on('response', (answer) => answer.status() >= 400 && answer.url().startsWith(shop.slice(0, 21)) && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));
    await S.signInOnTheSite(page, market, { email: customer.email });
    const owner = await signIn(browser, 'owner');

    /** Buys so many pieces of each of the goods, for cash at the door. */
    const buys = async (pieces, coupon = null) => {
        for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
        for (const [at, quantity] of pieces.entries()) await S.intoTheBasket(page, market, goods[at].slug, { quantity });
        await S.toTheAddress(page, market);
        if (coupon) {
            await page.locator('#coupon-code-ajax [name=code]').fill(coupon);
            await Promise.all([page.waitForResponse((answer) => answer.url().includes('/coupon/apply')), page.locator('.lk-sums__coupon.is-taken').waitFor(), page.locator('#apply-coupon-code').click()]);
            await S.ready(page);
        }
        await S.toThePayment(page);
        const last = S.lastOrder();
        await S.payOnTheSite.cash(page);

        return S.ordersAfter(market, last)[0];
    };
    const reads = (id) => S.open(page, `${shop}/account-order-details?id=${id}`).then(() => S.ready(page));

    // One that is called off.
    const before = stock();
    const calledOff = await buys([2, 1]);
    check('called off: the goods have left the shelf', [['POST', '/checkout-complete']], [before[0] - 2, before[1] - 1], stock());
    await reads(calledOff.id);
    await page.locator('.lk-bill__do .call-route-alert').click();
    const yes = page.locator('.swal2-confirm:visible, .modal.show .is-main:visible, .lk-window[open] .is-main:visible').first();
    await yes.waitFor();
    await shot(page, `${market}-call-off`, false);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), yes.click()]);
    check('called off by its customer: the order is cancelled and the goods are back', [['GET', '/order-cancel/{id}']], ['canceled', before], [order(calledOff.id).order_status, stock()]);
    await reads(calledOff.id);
    await shot(page, `${market}-called-off`);

    // One that arrives.
    const coupon = rows(`select * from coupons where code = '${market}-TEST-01'`)[0];
    const pieces = [Math.max(2, Math.ceil(1.6 * Number(coupon.min_purchase) / goods[0].price)), 2];
    const held = points();
    const bought = await buys(pieces, coupon.code);
    const nets = goods.map((product, at) => coins(pieces[at] * product.price - coins(pieces[at] * product.off)));
    const taken = coins(Math.min((nets[0] + nets[1]) * Number(coupon.discount) / 100, Number(coupon.max_discount) || Infinity));
    const sending = Number(S.STANDARD.cost);
    const taxes = F.taxesOf(nets, taken).map(coins);
    const paid = F.together({ goods: goods[0].price * pieces[0] + goods[1].price * pieces[1], discount: coins(goods[0].off * pieces[0]) + coins(goods[1].off * pieces[1]), coupon: taken, tax: taxes[0] + taxes[1], shipping: sending });
    const working = `${goods.map((product, at) => `${pieces[at]} × ${product.price}${product.off ? ` − ${pieces[at]} × ${product.off}` : ''}`).join(' + ')} − coupon ${coupon.code} (${Number(coupon.discount)} %, at most ${Number(coupon.max_discount)}) + ${F.taxRate()} % tax + ${sending}`;
    F.beside({ market, check, about: [['POST', '/checkout-complete']], name: 'an order that will come back', order: bought.id, working, byHand: paid, places: { 'the page of the payment': page.toBePaid, 'the database': F.rowOf(bought) } });
    const steps = [];
    for (const status of ['confirmed', 'processing', 'out_for_delivery']) steps.push((await S.askPanel(owner, `${BASE}/admin/orders/status`, { id: bought.id, order_status: status })).said);
    steps.push((await S.askPanel(owner, `${BASE}/admin/orders/payment-status`, { id: bought.id, payment_status: 'paid' })).said);
    steps.push((await S.askPanel(owner, `${BASE}/admin/orders/status`, { id: bought.id, order_status: 'delivered' })).said);
    check('the desk: the order is delivered and paid', [['POST', '/admin/orders/status']], ['delivered', 'paid'], [order(bought.id).order_status, order(bought.id).payment_status], { note: JSON.stringify(steps).slice(0, 300) });
    // A hundredth of what was paid for the goods, as `a-shop-of-one-country.js` had the owner write it.
    const earned = Math.floor((paid.total - sending) / 100);
    check('a hundredth of what the goods cost is given in points', [['POST', '/admin/orders/status']], held + earned, points(), { note: `${paid.total} − ${sending}, of it one in a hundred` });

    // A part of it comes back, and after that the rest.
    const lines = goods.map(({ id }) => rows(`select id, qty from order_details where order_id = ${bought.id} and product_id = ${id}`)[0]);
    const share = coins(taken * nets[0] / (nets[0] + nets[1]));
    const shares = [share, coins(taken - share)];
    const back = [];
    for (const [at, line] of lines.entries()) {
        const part = at ? 'the rest' : 'a part';
        const byHand = coins(nets[at] - shares[at] + taxes[at]);
        // The desk shares the coupon out by what the lines came to with their tax, and keeps every digit of it.
        const costs = nets.map((net, line) => net + taxes[line]);
        const exact = costs[at] - taken * costs[at] / (costs[0] + costs[1]);
        const credited = intoTheWallet(exact);
        const [had, hadPoints] = [wallet(), points()];
        const { promised, request } = await askBack(page, market, { order: bought.id, line: line.id, picture: `${market}-give-back-${at + 1}` });
        if (!check(`${part} is asked back on the site`, [['POST', '/refund-store']], [byHand, 'pending'], [coins(request?.amount), request?.status], { note: await page.locator('body').innerText().then((text) => text.slice(0, 200)) })) break;

        const { atTheDesk, isLit, now } = await payBack(owner, { request: request.id, asked: `${market}-desk-return-${at + 1}`, picture: `${market}-desk-pays-back-${at + 1}` });
        check(`${part}: the way of paying back that is chosen is the lit one`, [['GET', '/admin/refund-section/refund/details/{id}']], true, isLit);
        check(`the desk pays ${part} back into the wallet`, [['POST', '/admin/refund-section/refund/refund-status-update']], ['refunded', coins(had + credited)], [now.status, wallet()], { note: credited === byHand ? '' : `${exact}: the shop cuts what goes into a wallet at the places it shows (GCC_HOW_A_STORED_FIGURE_REACHES_THE_WALLET)` });
        // As a shop is set at first a line keeps a share of its own points, not of the order's, so less is taken back than was given (GCC_LOYALTY_POINTS_ON_THE_LINES).
        // A customer who was given no whole point has none to give back.
        const recorded = nets[at] / 100 * nets[at] / (nets[0] + nets[1]);
        const lost = areOnTheLines ? hadPoints - points() : hadPoints >= Math.floor(recorded) ? Math.min(hadPoints, recorded) : recorded;
        check(`${part}: its points go back too`, [['POST', '/admin/refund-section/refund/refund-status-update']], Number((hadPoints - lost).toFixed(2)), Number(points().toFixed(2)), { note: areOnTheLines ? '' : `${nets[at]}, of it one in a hundred, and of that its part of the order` });
        if (areOnTheLines && at) check('all the points of the order are taken back', [['POST', '/admin/refund-section/refund/refund-status-update']], held, points());
        const [ledger] = rows(`select credit, debit from wallet_transactions where user_id = ${customer.id} order by id desc limit 1`);
        await S.open(page, `${shop}/wallet`);
        await S.ready(page);
        const onTheWallet = S.amounts(await page.locator('body').innerText());
        check(`the money and the points stand apart in the card of the account after ${part}`, [['GET', '/wallet']], true, await S.areApart(page, '.lk-self__holds:visible > a'));
        check(`the page of the wallet says the balance after ${part}`, [['GET', '/wallet']], true, onTheWallet.includes(wallet()), { note: `${wallet()} ${of.currency}` });
        await shot(page, `${market}-wallet-after-${at + 1}`);
        F.beside({ market, check, about: [['GET', '/account-order-details'], ['GET', '/admin/refund-section/refund/details/{id}'], ['GET', '/wallet']], name: `${part} comes back`, order: bought.id, working: `${nets[at]} − ${shares[at]}, the coupon's share of it`,
            byHand: { total: byHand }, places: { 'what the customer is promised': { total: promised }, 'the database': { total: now.amount } } });
        check(`${part}: the desk says it, cut at the places the shop shows`, [['GET', '/admin/refund-section/refund/details/{id}']], cut(exact), atTheDesk);
        check(`${part}: the movement of the wallet says the same`, [['POST', '/admin/refund-section/refund/refund-status-update']], credited, coins(ledger.credit));
        back.push(byHand);
        await reads(bought.id);
        await shot(page, `${market}-order-after-${at + 1}`);
    }
    check('all that came back is all that was paid for the goods, and not the sending', [['POST', '/admin/refund-section/refund/refund-status-update']], coins(paid.total - sending), coins(back.reduce((sum, amount) => sum + amount, 0)), { note: `${paid.total} − ${sending}` });

    // Points become money.
    const [own, purse] = [points(), wallet()];
    const rate = Number(rows("select value from business_settings where type = 'loyalty_point_exchange_rate'")[0].value);
    await S.open(page, `${shop}/loyalty`);
    await S.ready(page);
    await shot(page, `${market}-points`);
    if (own >= 25) {
        await page.locator('[data-lk-open=convertToCurrency]').first().click();
        await page.fill('#points-to-turn', '25');
        await page.waitForTimeout(900);
        await shot(page, `${market}-points-to-money`, false);
        await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('button[form=convert-form]').click()]);
        check('twenty-five points become money in the wallet', [['POST', '/loyalty-exchange-currency']], [own - 25, coins(purse + 25 / rate)], [points(), wallet()], { note: `one ${of.currency} for ${rate} point` });
    } else console.log(`      ${own} points are too few to be turned into money`);

    check('giving back: nothing on the pages fails', [['GET', '/account-order-details']], [], [...new Set(broken)]);
    // What the shop cuts off on the way into the wallet is missed by the books, and by nobody else: the page of the return and the refund name the whole of it.
    check('the books agree after it, but for what the wallet is cut by', [['POST', '/admin/refund-section/refund/refund-status-update']], [], S.missedByTheBooks(artisan('world:reconcile'), { isWhole: isCreditedWhole }));
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
