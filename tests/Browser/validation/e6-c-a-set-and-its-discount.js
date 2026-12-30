// A set of goods with a discount of its own, on the website of a shop of one country (WORLD_COUNTRY): the owner puts it on the first page in Theme Studio, a customer takes it by its button and
// adds a piece that belongs to no set, orders for cash, gets the goods and gives one line back. What the set takes off is worked out by hand line by line, and at the end the earlier design is
// put back and the goods are at their full price again.
//
//   WORLD_COUNTRY=KW node e6-c-a-set-and-its-discount.js [--record]
const { WAIT, ALONE, BASE, PASSWORD, launch, visitor, signIn, go, send, shot, rows, artisan, judge } = require('./lib');
const { Studio } = require('./studio');
const S = require('./shopper');
const F = require('./figures');
const { askBack, payBack } = require('./returns');

const PERCENT = 15;

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e6-c-a-set-and-its-discount', { market });
    const of = S.OF[market];
    const shop = S.shopOf(market);
    const small = market.toLowerCase();
    const one = (question) => rows(question)[0];
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    // The first has a discount of its own and the second none: the set takes its part of what is left of the price.
    const goods = ['discount > 0', 'discount = 0'].map((kind) => one(`select id, name, slug, unit_price, discount, discount_type from products where added_by = 'admin' and status = 1 and product_type = 'physical' and minimum_order_qty = 1 and current_stock > 40 and (variation is null or variation in ('', '[]')) and id not in (select product_id from flash_deal_products) and id not in (select product_id from deal_of_the_days) and ${kind} order by unit_price desc limit 1`))
        .map((product) => ({ ...product, price: Number(product.unit_price), off: F.offOf(product) }));
    /** What so many pieces come to when so many sets are among them: the set's part of each line is counted in whole coins, and so is all that is taken off the line. */
    const lineOf = ({ price, off }, pieces, sets) => { const ofTheSet = coins(sets * (price - off) * PERCENT / 100); const discount = coins(pieces * off + ofTheSet); return { goods: coins(pieces * price), ofTheSet, discount, net: coins(pieces * price - discount) }; };
    const sumOf = (lines, part) => coins(lines.reduce((sum, line) => sum + line[part], 0));

    const browser = await launch();
    const owner = await signIn(browser, 'owner', { width: 1600, height: 950 });
    owner.setDefaultTimeout(WAIT);
    owner.on('dialog', (dialog) => dialog.accept());
    const studio = new Studio(owner);
    const page = await visitor(browser);
    page.setDefaultTimeout(WAIT);
    const broken = [];
    for (const each of [owner, page]) each.on('response', (answer) => answer.status() >= 500 && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));

    // ---- the owner puts the set on the first page
    const { id: worn } = one('select id from themes where is_active = 1');
    const before = one(`select id from theme_versions where theme_id = ${worn} and status = 'published'`).id;
    // A copy of what is worn, and not the draft some earlier work may have left.
    await go(owner, '/admin/theme');
    await S.askPanel(owner, `${BASE}/admin/theme/version/duplicate`, { version_id: before });
    await studio.open({ version: one(`select max(id) as id from theme_versions where theme_id = ${worn} and status = 'draft'`).id, zone: 'home' });
    const draft = studio.version;
    const set = await studio.add('bundle');
    await studio.fill({ title: 'روتين المساء', discount: PERCENT });
    await owner.click('#tb-tabs [data-tab="content"]');
    const picker = owner.locator('#tb-inspector .tb-picker', { has: owner.locator('[data-key="product_ids"]') });
    for (const { name } of goods) {
        await picker.locator('input[type=search]').fill(name);
        await owner.waitForTimeout(1500);
        await picker.locator('.tb-picker__results button').first().click();
        await studio.saved();
    }
    const kept = JSON.parse(one(`select settings from theme_sections where id = ${set}`).settings);
    check('the owner: the set holds both goods and its discount', [['POST', '/admin/theme/builder/section/update']], [goods.map(({ id }) => String(id)).join(), PERCENT], [String(kept.product_ids), Number(kept.discount)]);
    await studio.moveTo(set, 1);
    // Opened anew, so that the preview and the window that publishes are those of what is kept now.
    await studio.open({ version: draft, zone: 'home' });
    await studio.select(set);
    await owner.waitForTimeout(3000);
    await owner.frameLocator('#tb-frame').locator('.ml-bundle').first().scrollIntoViewIfNeeded();
    await owner.waitForTimeout(1500);
    await shot(owner, `${market}-studio-set`, false);
    await studio.publish('مجموعة بخصم');
    check('the owner: the set is on sale', [['POST', '/admin/theme/version/publish']], 'published', one(`select status from theme_versions where id = ${draft}`).status);

    // ---- a customer sees it, and takes it
    const customer = one(`select u.id, u.email from users u join shipping_addresses a on a.customer_id = u.id and a.is_guest = 0 and a.country = '${of.country}' where u.email = 'customer7.${small}@world.test' limit 1`);
    await S.signInOnTheSite(page, market, { email: customer.email });
    const { token } = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: customer.email, password: PASSWORD, type: 'email', guest_id: '1' })).said;
    for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
    await S.open(page, `${shop}/`);
    await S.ready(page);
    const offered = page.locator('.ml-bundle').first();
    await offered.scrollIntoViewIfNeeded();
    await page.waitForTimeout(1800);
    const single = goods.map((product) => lineOf(product, 1, 1));
    const plain = goods.map((product) => lineOf(product, 1, 0));
    const saidByTheSet = S.amounts(await offered.locator('.ml-bundle__price').innerText()).sort((a, b) => a - b);
    const by = goods.map((product, at) => `${product.price}${product.off ? ` − ${product.off}` : ''} − ${single[at].ofTheSet}`).join(' + ');
    check('the first page says what the set costs and what its goods cost apart', [['GET', '/']], [sumOf(single, 'net'), sumOf(plain, 'net')], saidByTheSet, { note: by });
    await shot(page, `${market}-set-on-the-first-page`, false);
    await S.open(page, `${shop}/product/${goods[0].slug}`);
    await S.ready(page);
    const onTheProduct = (await page.locator('body').innerText()).includes('روتين المساء');
    console.log(`note  ${market} the page of a product of the set ${onTheProduct ? 'names the set' : 'says nothing of the set: a set is a part of the first page (bundle.php, pages)'}`);
    await shot(page, `${market}-product-of-the-set`, false);
    await S.open(page, `${shop}/`);
    await S.ready(page);
    await page.locator('.ml-bundle [data-ml-bundle]').first().click();
    const inTheBasket = () => rows(`select product_id, quantity from carts where customer_id = ${customer.id} and is_guest = 0 order by id`).map((line) => [Number(line.product_id), Number(line.quantity)]);
    for (let waited = 0; waited < 40 && inTheBasket().length < 2; waited += 1) await page.waitForTimeout(250);
    check('its button puts one of each in the basket', [['POST', '/cart/add']], goods.map(({ id }) => [Number(id), 1]), inTheBasket().sort((a, b) => goods.findIndex(({ id }) => Number(id) === a[0]) - goods.findIndex(({ id }) => Number(id) === b[0])));

    // ---- the basket: one set, one of its goods left out, and then two sets and a piece more
    const basket = async () => { await S.open(page, `${shop}/shop-cart`); await S.ready(page); await page.waitForTimeout(800); return page.locator('[data-lk-line]').evaluateAll((lines) => lines.map((line) => ({ product: Number(line.dataset.productId), saved: line.querySelector('.lk-line__saved')?.innerText ?? '', sum: line.querySelector('.lk-line__sum').innerText }))); };
    const saysOf = (lines) => goods.map(({ id }) => lines.find((line) => line.product === Number(id))).map((line) => [S.amounts(line.saved).at(-1) ?? 0, S.amounts(line.sum).at(-1)]);
    const wants = (lines) => lines.map((line) => [line.ofTheSet, line.net]);
    check('the basket: each line of the set says what the set takes off it, and what is left', [['GET', '/shop-cart']], wants(single), saysOf(await basket()), { note: by });
    const change = async ({ id }, quantity) => { const [line] = (await S.ask(market, 'GET', '/cart', null, token)).said.filter((each) => Number(each.product_id ?? each.id) === Number(id)); return S.ask(market, 'PUT', '/cart/update', { key: line.id, quantity }, token); };
    const tick = page.locator(`[data-product-id="${goods[1].id}"] .lk-tick`).first();
    await tick.click();
    await page.waitForTimeout(3500);
    check('the basket: with one of the two left out there is no set', [['GET', '/shop-cart']], [0, plain[0].net], saysOf(await basket())[0]);
    await page.locator(`[data-product-id="${goods[1].id}"] .lk-tick`).first().click();
    await page.waitForTimeout(3500);
    const pieces = [3, 2];
    for (const [at, product] of goods.entries()) await change(product, pieces[at]);
    const lines = goods.map((product, at) => lineOf(product, pieces[at], 2));
    const working = goods.map((product, at) => `${pieces[at]} × ${product.price}${product.off ? ` − ${pieces[at]} × ${product.off}` : ''} − ${lines[at].ofTheSet} (${PERCENT} % of 2 × ${Number((product.price - product.off).toFixed(6))})`).join(' + ');
    check('the basket: two sets among three and two pieces, and the third piece is at its own price', [['GET', '/shop-cart']], wants(lines), saysOf(await basket()), { note: working });
    await shot(page, `${market}-basket-of-the-set`);

    // ---- bought
    await S.toTheAddress(page, market);
    await S.toThePayment(page);
    await shot(page, `${market}-payment-of-the-set`);
    const last = S.lastOrder();
    await S.payOnTheSite.cash(page);
    const [order] = S.ordersAfter(market, last);
    const sending = Number(S.STANDARD.cost);
    const taxes = F.taxesOf(lines.map(({ net }) => net)).map(coins);
    const paid = F.together({ goods: sumOf(lines, 'goods'), discount: sumOf(lines, 'discount'), tax: taxes[0] + taxes[1], shipping: sending });
    await S.open(page, `${shop}/account-order-details?id=${order.id}`);
    await S.ready(page);
    const paper = await S.paperOf(page, market, order.id);
    F.beside({ market, check, about: [['POST', '/checkout-complete'], ['GET', '/account-order-details']], name: 'two sets and a piece more', order: order.id, working: `${working} + ${sending}`, byHand: paid,
        places: { 'the basket': page.inTheBasket, 'the page of the payment': page.toBePaid, 'the order page': await F.billOn(page), 'the invoice': F.billIn(market, paper), 'the database': F.rowOf(order) } });
    await shot(page, `${market}-order-of-the-set`);
    const ofTheOrder = goods.map(({ id }) => one(`select id, discount, bundle_discount from order_details where order_id = ${order.id} and product_id = ${id}`));
    check('the lines of the order keep what the set took off them', [['POST', '/checkout-complete']], lines.map((line) => [line.discount, line.ofTheSet]), ofTheOrder.map((line) => [coins(line.discount), coins(line.bundle_discount)]));

    // ---- one line is given back
    for (const status of ['confirmed', 'processing', 'out_for_delivery']) await S.askPanel(owner, `${BASE}/admin/orders/status`, { id: order.id, order_status: status });
    await S.askPanel(owner, `${BASE}/admin/orders/payment-status`, { id: order.id, payment_status: 'paid' });
    await S.askPanel(owner, `${BASE}/admin/orders/status`, { id: order.id, order_status: 'delivered' });
    check('the desk: the order is delivered and paid', [['POST', '/admin/orders/status']], ['delivered', 'paid'], Object.values(one(`select order_status, payment_status from orders where id = ${order.id}`)));
    const { credited: intoTheWallet, isWhole } = S.intoTheWallet(market);
    const held = coins(S.walletOf(market, customer.id));
    const byHand = coins(lines[0].net + taxes[0]);
    const { promised, request } = await askBack(page, market, { order: order.id, line: ofTheOrder[0].id, picture: `${market}-give-back-a-line-of-the-set` });
    check('three pieces come back for what was paid for them, the set\'s part left out', [['POST', '/refund-store']], [byHand, byHand], [promised, coins(request?.amount)], { note: `${lines[0].goods} − ${lines[0].discount}` });
    const { atTheDesk, now } = await payBack(owner, { request: request.id, picture: `${market}-desk-pays-the-set-back` });
    check('the desk says it and pays it into the wallet', [['POST', '/admin/refund-section/refund/refund-status-update']], [byHand, 'refunded', coins(held + intoTheWallet(lines[0].net + taxes[0]))], [atTheDesk, now.status, coins(S.walletOf(market, customer.id))]);
    await S.open(page, `${shop}/wallet`);
    await S.ready(page);
    check('the page of the wallet says the balance', [['GET', '/wallet']], true, S.amounts(await page.locator('body').innerText()).includes(coins(S.walletOf(market, customer.id))));
    await shot(page, `${market}-wallet-after-the-set`);

    // ---- the earlier design again
    await go(owner, '/admin/theme');
    await send(owner, `form[action$="/version/restore"]:has([name=version_id][value="${before}"])`);
    await studio.open({ version: one(`select max(id) as id from theme_versions where theme_id = ${worn} and status = 'draft'`).id, zone: 'home' });
    await studio.publish('بلا المجموعة');
    for (const { slug } of goods) await S.intoTheBasket(page, market, slug, { quantity: 1 });
    check('when the set is gone its goods are at their own price again', [['POST', '/admin/theme/version/publish']], wants(plain), saysOf(await basket()));
    for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);

    check('a set: nothing on the pages fails', [['GET', '/']], [], [...studio.errors, ...new Set(broken)]);
    check('the books agree after it, but for what a wallet was cut by', [['POST', '/admin/refund-section/refund/refund-status-update']], [], S.missedByTheBooks(artisan('world:reconcile'), { isWhole }));
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
