// Two shops in one basket, in a shop of one country (WORLD_COUNTRY). First the platform carries every order: one way of sending is chosen, and it is charged for the parcel of each shop. Then
// the owner lets every shop carry its own: each adds a way in its panel, the basket asks at each shop, and every order pays the way of its own shop. At the end the ways are gone again and
// the setting is what it was. Each order is an order of its own with an invoice of its own, and together they are what the payment page asked for.
//
//   WORLD_COUNTRY=IQ node e2-two-shops.js [--record]
const { WAIT, ALONE, BASE, PASSWORD, launch, visitor, signIn, signInShop, press, go, send, said, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const F = require('./figures');

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e2-two-shops', { market });
    const of = S.OF[market];
    const shop = S.shopOf(market);
    const small = market.toLowerCase();
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    const browser = await launch();
    const sellers = [1, 2].map((number) => rows(`select s.id, s.email, h.name from sellers s join shops h on h.seller_id = s.id where s.email = 'seller${number}.${small}@world.test'`)[0]);
    const goods = sellers.map((seller) => rows(`select id, slug, unit_price, discount, discount_type from products where added_by = 'seller' and user_id = ${seller.id} and status = 1 and request_status = 1 and current_stock > 20 and (variation is null or variation in ('', '[]')) order by discount desc, id limit 1`)[0])
        .map((product) => ({ ...product, price: Number(product.unit_price), off: coins(product.discount_type === 'percent' || product.discount_type === 'percentage' ? Number(product.unit_price) * Number(product.discount) / 100 : Number(product.discount)) }));
    const pieces = [2, 1];
    const buyer = `customer4.${small}@world.test`;
    const token = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: buyer, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
    const page = await visitor(browser);
    page.setDefaultTimeout(WAIT);
    const broken = [];
    page.on('pageerror', (fault) => broken.push(`${new URL(page.url()).pathname}: ${fault.message}`));
    page.on('response', (answer) => answer.status() >= 400 && answer.url().startsWith(shop.slice(0, 21)) && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));
    await S.signInOnTheSite(page, market, { email: buyer });

    /** Buys two pieces at the first shop and one at the second. `ways`: what each parcel costs; `choose` presses it in the basket. */
    const buyAtBoth = async (title, picture, carriedBy, ways, choose) => {
        for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
        for (const [at, product] of goods.entries()) await S.intoTheBasket(page, market, product.slug, { quantity: pieces[at] });
        await S.toTheAddress(page, market, choose, (site) => shot(site, `${market}-${picture}-basket`));
        await S.toThePayment(page);
        await shot(page, `${market}-${picture}-payment`);
        const last = S.lastOrder();
        await S.payOnTheSite.cash(page);
        await shot(page, `${market}-${picture}-thanks`, false);
        const orders = S.ordersAfter(market, last);
        const about = [['GET', '/shop-cart'], ['POST', '/customer/set-shipping-method'], ['GET', '/checkout-payment'], ['POST', '/checkout-complete']];
        check(`${title}: an order for each shop, each with its own sending`, about, goods.map((product, at) => [sellers[at].id, 'seller', carriedBy, ways[at]]), sellers.map((seller) => orders.find((order) => order.seller_id === seller.id)).map((order) => [order?.seller_id, order?.seller_is, order?.shipping_responsibility, Number(order?.shipping_cost)]));
        const byHand = goods.map((product, at) => F.together({ goods: pieces[at] * product.price, discount: pieces[at] * product.off, shipping: ways[at] }));
        const working = goods.map((product, at) => `${pieces[at]} × ${product.price}${product.off ? ` − ${pieces[at]} × ${product.off}` : ''} + ${ways[at]}`);
        const both = F.together(Object.fromEntries(['goods', 'discount', 'shipping'].map((part) => [part, byHand[0][part] + byHand[1][part]])));
        const inRows = orders.map((order) => F.rowOf(order));
        F.beside({ market, check, about, name: `${title}: together`, order: orders.map(({ id }) => id).join(' + '), working: working.map((sum) => `(${sum})`).join(' + '), byHand: both,
            places: { 'the basket': page.inTheBasket, 'the page of the payment': page.toBePaid, 'the database': Object.fromEntries(Object.keys(inRows[0]).map((part) => [part, inRows.reduce((sum, row) => sum + Number(row[part] ?? 0), 0)])) } });
        for (const [at, seller] of sellers.entries()) {
            const order = orders.find((one) => one.seller_id === seller.id);
            await S.open(page, `${shop}/account-order-details?id=${order.id}`);
            const onThePage = await F.billOn(page);
            await shot(page, `${market}-${picture}-order-${at + 1}`);
            const file = await S.paperOf(page, market, order.id);
            const inTheApp = (await S.ask(market, 'GET', '/customer/order/list?limit=20&offset=1', null, token)).said.orders?.find(({ id }) => id === Number(order.id));
            F.beside({ market, check, about: [['GET', '/account-order-details'], ['GET', '/generate-invoice/1'], ['GET', '/api/v1/customer/order/list']], name: `${title}: shop ${at + 1}`, order: order.id, working: working[at], byHand: byHand[at],
                places: { 'the order page': onThePage, 'the invoice': F.billIn(market, file), 'the database': F.rowOf(order), 'the app': { total: inTheApp?.order_amount, silentOn: ['goods', 'discount', 'shipping'] } } });
        }
    };

    const standard = Number(S.STANDARD.cost);
    const waysIn = (site, words = '') => site.locator(`.setShippingIdFunctionCartDetails:visible${words}`);
    await buyAtBoth('two shops, the platform carries', 'two-shops', 'inhouse_shipping', [standard, standard], async (site) => {
        check('the platform carries: the basket asks once, for all shops together', [['GET', '/shop-cart']], 1, new Set(await waysIn(site).evaluateAll((ways) => ways.map((way) => way.dataset.cartGroup))).size);
        await S.sendBy(site, waysIn(site, `[data-id="${S.STANDARD.id}"]`).first());
    });

    const owner = await signIn(browser, 'owner');
    const whoCarries = async (who) => {
        await go(owner, '/admin/business-settings/shipping-method/index');
        await owner.waitForFunction(() => window.jQuery && document.readyState === 'complete');
        const choice = owner.locator(`input[name=shipping_method][value=${who}]`);
        if (!await choice.isChecked()) {
            await press(owner, choice);
            await Promise.all([owner.waitForNavigation({ waitUntil: 'domcontentloaded' }), owner.locator('form[action$="update-shipping-responsibility"] button[type=submit], [data-k-bench-save]:visible').first().click()]);
        }

        return rows("select value from business_settings where type = 'shipping_method'")[0].value;
    };
    check('the owner: every shop carries its own orders', [['POST', '/admin/business-settings/shipping-method/update-shipping-responsibility']], 'sellerwise_shipping', await whoCarries('sellerwise_shipping'), { note: await said(owner) });
    await shot(owner, `${market}-who-carries`);

    // Dear enough to be told apart from the platform's own, and in whole coins of any of the currencies.
    const own = [[`${S.PEOPLE.courier} 1`, 0.8], [`${S.PEOPLE.courier} 2`, 1.4]].map(([title, share]) => ({ title, cost: coins(standard * share) }));
    const panels = [];
    for (const [at, way] of own.entries()) {
        const panel = await signInShop(browser, sellers[at].email.split('@')[0]);
        panels.push(panel);
        await go(panel, '/vendor/business-settings/shipping-method/index');
        await send(panel, 'form.k-ways__new', { title: way.title, duration: S.PEOPLE.days, cost: way.cost });
        const [kept] = rows(`select id, cost, status from shipping_methods where creator_type = 'seller' and creator_id = ${sellers[at].id} and title = '${way.title}' order by id desc limit 1`);
        way.id = kept?.id;
        check(`shop ${at + 1}: its own way of sending is kept`, [['POST', '/vendor/business-settings/shipping-method/index']], [way.cost, '1'], [Number(kept?.cost), kept?.status], { note: await said(panel) });
        if (at === 0) await shot(panel, `${market}-own-way`);
    }

    await buyAtBoth('two shops, each carries its own', 'two-couriers', 'sellerwise_shipping', own.map(({ cost }) => cost), async (site) => {
        check('each carries its own: the basket asks at each shop', [['GET', '/shop-cart']], own.map(({ title }) => title), await waysIn(site).evaluateAll((ways) => ways.map((way) => way.querySelector('.lk-choice__title').innerText).sort()));
        for (const { id } of own) await S.sendBy(site, waysIn(site, `[data-id="${id}"]`).first());
    });

    for (const [at, way] of own.entries()) {
        await go(panels[at], '/vendor/business-settings/shipping-method/index');
        await S.askPanel(panels[at], `${BASE}/vendor/business-settings/shipping-method/delete`, { id: way.id });
    }
    check('the shops: their ways are gone again', [['POST', '/vendor/business-settings/shipping-method/delete']], 0, rows(`select id from shipping_methods where id in (${own.map(({ id }) => id).join()})`).length);
    check('the owner: the platform carries every order again', [['POST', '/admin/business-settings/shipping-method/update-shipping-responsibility']], 'inhouse_shipping', await whoCarries('inhouse_shipping'));
    check('two shops: nothing on the pages fails', [['GET', '/shop-cart']], [], [...new Set(broken)]);
    check('the books agree after it, but for what the wallet is cut by', [['POST', '/checkout-complete']], [], S.missedByTheBooks(artisan('world:reconcile'), { isWhole: S.intoTheWallet(market).isWhole }));

    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
