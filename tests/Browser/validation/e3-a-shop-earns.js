// What a shop of the platform earns, in a shop of one country (WORLD_COUNTRY): it writes a product that comes in two sizes, each at its own price, which nobody sees until the owner lets it in; a
// customer buys both sizes on the website; the order goes to its door, the platform keeps its commission, and the shop asks for a part of what it earned and is paid. The product page, the
// basket, the order on both sides, the books, the wallet of the shop and the payout are held against the sum worked out by hand.
//
//   WORLD_COUNTRY=IQ node e3-a-shop-earns.js [--record]
const { WAIT, ALONE, BASE, PASSWORD, launch, visitor, signIn, signInShop, press, go, send, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const F = require('./figures');
const { seller, signInToTheApp } = require('./panels');
const { picture } = require('./pictures');

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e3-a-shop-earns', { market });
    const of = S.OF[market];
    const shop = S.shopOf(market);
    const small = market.toLowerCase();
    const one = (question) => rows(question)[0];
    const coins = (amount) => Number((Number(amount ?? 0) + 1e-9).toFixed(of.decimals));
    const said = (amount) => coins(amount).toFixed(of.decimals);
    const email = `seller1.${small}@world.test`;
    const { id: whose, share } = one(`select id, coalesce(sales_commission_percentage, (select value from business_settings where type = 'sales_commission')) as share from sellers where email = '${email}'`);
    const wallet = () => one(`select total_earning, commission_given, withdrawn, pending_withdraw, collected_cash, delivery_charge_earned from seller_wallets where seller_id = ${whose}`);
    const browser = await launch();
    const owner = await signIn(browser, 'owner');
    const panel = await signInShop(browser, `seller1.${small}`);
    const broken = [];
    for (const each of [owner, panel]) {
        each.setDefaultTimeout(WAIT);
        // Orders come in while they work, and a panel says so over whatever is open.
        await each.addLocatorHandler(each.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
        each.on('pageerror', (fault) => broken.push(`${new URL(each.url()).pathname}: ${fault.message}`));
        each.on('response', (answer) => answer.status() >= 500 && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));
    }
    const quiet = async (page) => { await page.waitForLoadState('networkidle'); await page.waitForTimeout(600); };

    // The owner wants to see new goods first.
    const isAsked = () => Number(one("select value from business_settings where type = 'new_product_approval'").value) === 1;
    const wantsToSee = async (wanted) => {
        if (isAsked() === wanted) return;
        await go(owner, '/admin/business-settings/product-settings');
        const field = owner.locator('[name=new_product_approval]');
        await press(owner, field);
        await Promise.all([owner.waitForNavigation({ waitUntil: 'domcontentloaded' }), field.locator('xpath=ancestor::form[1]').locator('button[type=submit]').first().click()]);
    };
    const stood = isAsked();
    await wantsToSee(true);
    check('the owner: new goods of the shops wait for a yes', [['POST', '/admin/business-settings/product-settings']], true, isAsked());

    // The product, in two sizes, each with its price and its stock.
    const dear = { 2: 1000, 3: 1 }[of.decimals];
    const SIZES = [{ size: '50 مل', price: coins(18.25 * dear), many: 12 }, { size: '100 مل', price: coins(29.5 * dear), many: 9 }];
    const stamp = Date.now().toString().slice(-6);
    const name = `سيروم الورد التجريبي ${stamp}`;
    await go(panel, '/vendor/products/add');
    await quiet(panel);
    const form = panel.locator('#product_form');
    for (const field of await form.locator('[name="name[]"]').all()) await field.evaluate((box, words) => { box.value = words; box.dispatchEvent(new Event('input', { bubbles: true })); }, name);
    /** One of the pictures the test world is sold with; a plain one where the shop has none of them. */
    const likeness = async (name) => {
        const answer = await panel.request.get(`${BASE}/storage/product/thumbnail/world-skincare-${name}.webp`).catch(() => null);
        return answer?.ok() ? { name: `${name}.webp`, mimeType: 'image/webp', buffer: await answer.body() } : { name: `${name}.png`, mimeType: 'image/png', buffer: picture(600) };
    };
    for (const field of await form.locator('textarea[name="description[]"]').all()) await field.evaluate((box) => { box.value = '<p>منتج مخترع للتجربة: سيروم بماء الورد للبشرة الجافة.</p>'; });
    await form.locator('[name=image]').setInputFiles(await likeness('rose'));
    await form.evaluate((box, fields) => {
        for (const [field, value] of Object.entries(fields)) { const at = box.querySelector(`[name="${field}"]`); if (at) { at.value = value; window.jQuery(at).trigger('change'); } }
    }, { category_id: await form.evaluate((box) => [...box.querySelector('select[name=category_id]').options].map(({ value }) => value).find((value) => Number(value) > 0)), code: `EARN${stamp}`, unit_price: said(SIZES[0].price), current_stock: '1', discount: '0', shipping_cost: '0' });
    // The part with the sizes is folded until its switch is pressed.
    const kinds = panel.locator('.variation_wrapper.physical_product_show');
    await kinds.scrollIntoViewIfNeeded();
    if (!await kinds.locator('.product_variation_content').isVisible()) await kinds.locator('label.switcher').first().click();
    const attribute = one("select id from attributes where name in ('Size', 'الحجم', 'size') order by id limit 1").id;
    await kinds.locator('#product-choice-attributes').selectOption(attribute, { force: true });
    const values = kinds.locator(`[name="choice_options_${attribute}[]"]`);
    await values.waitFor({ state: 'attached' });
    for (const { size } of SIZES) {
        const typed = kinds.locator('.bootstrap-tagsinput input').first();
        if (await typed.count()) { await typed.fill(size); await typed.press('Enter'); } else await values.fill(SIZES.map((each) => each.size).join());
        await quiet(panel);
    }
    const table = kinds.locator('#sku_combination');
    await table.locator('input[name^="price_"]').nth(1).waitFor();
    for (const [at, { price, many }] of SIZES.entries()) {
        await table.locator('input[name^="price_"]').nth(at).fill(said(price));
        await table.locator('input[name^="qty_"]').nth(at).fill(String(many));
    }
    await table.locator('input[name^="qty_"]').nth(1).press('Tab');
    await quiet(panel);
    // The other pictures are still missing, and the form says so where they belong.
    await panel.locator('.product-add-requirements-check').first().click();
    const told = panel.locator('#additional_Image_Section > .k-field__error[data-k-told]');
    await told.waitFor({ timeout: 5000 }).catch(() => {});
    check('the shop: what is still missing is said under the pictures it speaks of', [['GET', '/vendor/products/add']], [1, 1], [await told.count(), await form.locator('[data-k-told]').count()]);
    await form.locator('#additional_Image_Section input[type=file]').first().setInputFiles(await likeness('sage'));
    await quiet(panel);
    const codes = await table.locator('input[name^="sku_"]').evaluateAll((boxes) => boxes.map(({ value }) => value));
    check('the shop: the code of a size begins with letters', [['POST', '/vendor/products/sku-combination']], [], codes.filter((code) => code.includes('\uFFFD')));
    await shot(panel, `${market}-shop-writes-a-product`);
    const answered = panel.waitForResponse((answer) => answer.request().method() === 'POST' && answer.url().endsWith('/vendor/products/add'));
    await panel.locator('.product-add-requirements-check').first().click();
    await panel.locator('.swal2-confirm:visible').click();
    const heard = await (await answered).text().catch(() => '');
    await panel.waitForURL((url) => !url.pathname.endsWith('/products/add'), { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
    const product = () => one(`select * from products where code = 'EARN${stamp}'`);
    const kept = JSON.parse(product()?.variation ?? '[]');
    if (!check('the shop: a product in two sizes is written in the form, each with its price and stock', [['POST', '/vendor/products/add']], [String(whose), SIZES.map(({ price, many }) => [price, many]), SIZES[0].many + SIZES[1].many], [product()?.user_id, kept.map(({ price, qty }) => [coins(price), Number(qty)]), Number(product()?.current_stock)], { note: heard.slice(0, 400) })) process.exit(1);
    const { id, slug } = product();
    const page = await visitor(browser);
    page.setDefaultTimeout(WAIT);
    page.on('pageerror', (fault) => broken.push(`${new URL(page.url()).pathname}: ${fault.message}`));
    const isSeen = async () => { const answer = await page.goto(`${shop}/product/${slug}`, { waitUntil: 'domcontentloaded' }); return [answer.status() === 200 && (await page.locator('body').innerText()).includes(stamp), JSON.stringify((await S.ask(market, 'GET', `/products/details/${slug}?guest_id=1`)).said).includes(stamp)]; };
    check('the goods that wait are seen neither on the site nor in the app', [['GET', '/product/{slug}'], ['GET', '/api/v1/products/details/{slug}']], ['0', [false, false]], [product().request_status, await isSeen()]);
    await go(panel, `/vendor/products/list/new-request?searchValue=${stamp}`);
    check('the shop: its goods stand among those that wait', [['GET', '/vendor/products/list/{type}']], true, (await panel.locator('body').innerText()).includes(stamp));

    // The owner opens it and lets it in.
    await go(owner, `/admin/products/view/vendor/${id}`);
    await quiet(owner);
    await shot(owner, `${market}-owner-looks-at-the-product`);
    await owner.locator('.update-status[data-status="1"], [data-k-approve], .k-verdict .k-btn--primary').first().click();
    const sure = owner.locator('.swal2-confirm:visible, .modal.show .k-btn--primary:visible').first();
    await sure.waitFor({ timeout: 8000 }).then(() => sure.click(), () => {});
    await quiet(owner);
    check('the owner lets the product in, which does not put it on sale yet', [['GET', '/admin/products/view/{type}/{id}'], ['POST', '/admin/products/approve-status']], ['1', '0'], [product().request_status, product().status]);
    // The shop itself puts it on sale.
    await go(panel, `/vendor/products/list/all?searchValue=${stamp}`);
    await quiet(panel);
    const onSale = panel.locator(`form[data-from="product-status"]:has(input[name="id"][value="${id}"])`).first();
    await onSale.locator('label').first().click();
    await panel.locator('.swal2-confirm:visible, .modal.show .k-btn--primary:visible, .modal.show .btn--primary:visible').first().click({ timeout: 8000 }).catch(() => {});
    await quiet(panel);
    check('the shop puts it on sale, and now it is seen on the site and in the app', [['POST', '/vendor/products/status-update'], ['GET', '/product/{slug}'], ['GET', '/api/v1/products/details/{slug}']], ['1', [true, true]], [product().status, await isSeen()]);

    // A customer with a name buys two of the small and one of the large.
    const customer = one(`select id, email from users where email = 'customer7.${small}@world.test'`);
    await S.signInOnTheSite(page, market, { email: customer.email });
    const token = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: customer.email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
    for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
    const pieces = [2, 1];
    for (const [at, quantity] of pieces.entries()) {
        // The first size stands chosen already.
        const { total } = await S.intoTheBasket(page, market, slug, { quantity, option: at || null });
        check(`the site: the ${at ? 'large' : 'small'} size costs its own price`, [['GET', '/product/{slug}'], ['POST', '/cart/variant_price']], coins(quantity * SIZES[at].price), total);
        if (at) await shot(page, `${market}-product-in-two-sizes`, false);
    }
    await S.toTheAddress(page, market, 1, (site) => shot(site, `${market}-basket-of-the-shop`));
    const inTheBasket = page.inTheBasket;
    await S.toThePayment(page);
    const last = S.lastOrder();
    await S.payOnTheSite.cash(page);
    const order = S.ordersAfter(market, last)[0];
    const goods = coins(pieces[0] * SIZES[0].price + pieces[1] * SIZES[1].price);
    const sending = Number(S.STANDARD.cost);
    const byHand = F.together({ goods, shipping: sending });
    await go(panel, `/vendor/orders/details/${order.id}`);
    await quiet(panel);
    const seen = S.amounts((await panel.locator('body').innerText()).replaceAll('\u00a0', ' '));
    await S.open(page, `${shop}/account-order-details?id=${order.id}`);
    await S.ready(page);
    const onThePage = await F.billOn(page);
    const file = await S.paperOf(page, market, order.id);
    F.beside({ market, check, about: [['GET', '/shop-cart'], ['GET', '/checkout-payment'], ['GET', '/account-order-details'], ['GET', '/generate-invoice/1']], name: 'two sizes of a new product of a shop', order: order.id, working: `2 × ${SIZES[0].price} + 1 × ${SIZES[1].price} + ${sending}`, byHand,
        places: { 'the basket': inTheBasket, 'the page of the payment': page.toBePaid, 'the order page': onThePage, 'the invoice': F.billIn(market, file), 'the database': F.rowOf(order) } });
    const left = () => JSON.parse(product().variation).map(({ qty }) => Number(qty));
    check('each size leaves its own shelf', [['POST', '/checkout-complete']], SIZES.map(({ many }, at) => many - pieces[at]), left());
    check('the shop: the page of the order says the same total', [['GET', '/vendor/orders/details/{id}']], true, seen.includes(byHand.total), { note: `${byHand.total}` });

    // To the door, by the hands of the shop, and what each side has of it. The sending goes to the platform, which carries it.
    const before = wallet();
    const steps = [];
    for (const status of ['confirmed', 'processing', 'out_for_delivery']) steps.push((await S.askPanel(panel, `${BASE}/vendor/orders/status`, { id: order.id, order_status: status })).said);
    steps.push((await S.askPanel(panel, `${BASE}/vendor/orders/payment-status`, { id: order.id, payment_status: 'paid' })).said);
    steps.push((await S.askPanel(panel, `${BASE}/vendor/orders/status`, { id: order.id, order_status: 'delivered' })).said);
    check('the shop brings the order to its door', [['POST', '/vendor/orders/status']], ['delivered', 'paid'], rows(`select order_status, payment_status from orders where id = ${order.id}`).flatMap(Object.values), { note: JSON.stringify(steps).slice(0, 400) });
    const commission = coins(goods * Number(share) / 100);
    const earned = coins(goods - commission);
    const books = one(`select seller_amount, admin_commission, delivery_charge from order_transactions where order_id = ${order.id}`);
    const after = wallet();
    const working = `${goods}, of it ${Number(share)} in a hundred for the platform = ${commission}; the rest = ${earned}`;
    check('the books: the commission and what the shop earns', [['POST', '/vendor/orders/status']], [commission, earned], [coins(books?.admin_commission), coins(books?.seller_amount)], { note: working });
    check('the wallet of the shop grows by what it earned, and by nothing else', [['POST', '/vendor/orders/status']], [earned, commission, 0, 0], ['total_earning', 'commission_given', 'delivery_charge_earned', 'withdrawn'].map((part) => coins(after[part] - before[part])), { note: JSON.stringify([before, after]) });
    await go(panel, '/vendor/dashboard');
    await quiet(panel);
    const onTheFirstPage = S.amounts((await panel.locator('body').innerText()).replaceAll('\u00a0', ' '));
    check('the shop: its first page says what stands in its wallet', [['GET', '/vendor/dashboard']], true, onTheFirstPage.some((figure) => Math.abs(figure - coins(after.total_earning)) < 0.011), { note: `${after.total_earning} ${onTheFirstPage.slice(0, 14)}` });
    await shot(panel, `${market}-shop-dashboard`);
    await go(panel, '/vendor/transaction/order-list');
    await quiet(panel);
    const line = S.amounts(await panel.locator('tr, .k-row, li').filter({ hasText: String(order.id) }).first().innerText().catch(() => ''));
    check('the shop: the list of its sales says the commission and the rest', [['GET', '/vendor/transaction/order-list']], [true, true], [line.includes(commission), line.includes(earned)], { note: `${line}` });
    await shot(panel, `${market}-shop-sales`);

    // A part of it is asked for, seen by the owner, agreed to and paid.
    const { token: key } = await signInToTheApp(email);
    const mayTake = async () => coins((await seller({ token: key, market }, 'GET', '/seller-center/payouts')).said.withdrawable);
    await go(panel, '/vendor/business-settings/payouts');
    const free = await mayTake();
    const wanted = coins(Math.floor(earned / 2));
    if (check('the shop may take out more than half of what it just earned', [['GET', '/vendor/business-settings/payouts']], true, free >= wanted, { note: `${free}, wanted ${wanted}` })) {
        const choice = panel.locator('.k-payout-ask [name=account]');
        const answer = await send(panel, '.k-payout-ask', { ...(await choice.count() ? { account: await choice.locator('option').last().getAttribute('value') } : {}), amount: said(wanted), method: 'bank_transfer' });
        const request = () => one(`select * from vendor_payout_requests where seller_id = ${whose} order by id desc limit 1`);
        const { id: slip } = request();
        check('the shop asks for it, and it is set aside', [['POST', '/vendor/business-settings/payouts']], [wanted, coins(free - wanted), 'open'], [coins(request().amount), await mayTake(), ['paid', 'rejected'].includes(request().status) ? request().status : 'open'], { note: answer });
        await go(panel, '/vendor/business-settings/payouts');
        await quiet(panel);
        await shot(panel, `${market}-shop-asks-for-its-money`);
        await go(owner, '/admin/marketplace/payouts');
        await quiet(owner);
        check('the owner: the request is on the desk with its amount', [['GET', '/admin/marketplace/payouts']], true, S.amounts((await owner.locator('body').innerText()).replaceAll('\u00a0', ' ')).includes(wanted));
        await shot(owner, `${market}-owner-payouts`);
        await Promise.all([owner.waitForNavigation({ waitUntil: 'domcontentloaded' }), owner.locator(`form[action$="/marketplace/payouts/${slip}/approve"] button[type=submit]`).click()]);
        const agreed = request().status;
        await quiet(owner);
        await owner.locator(`[data-bs-target="#pay-${slip}"]`).first().click();
        const window_ = owner.locator(`#pay-${slip}`);
        await window_.locator('[name=payment_reference]').waitFor();
        await window_.locator('[name=payment_reference]').fill('TEST-PAYOUT-1');
        await shot(owner, `${market}-owner-pays-the-shop`, false);
        await Promise.all([owner.waitForNavigation({ waitUntil: 'domcontentloaded' }), window_.locator('button[type=submit]').click()]);
        check('the owner agrees to it and marks it as paid', [['POST', '/admin/marketplace/payouts/1/approve'], ['POST', '/admin/marketplace/payouts/1/mark-paid']], ['approved', 'paid', 'TEST-PAYOUT-1', coins(free - wanted)], [agreed, request().status, request().payment_reference, await mayTake()]);
        await go(panel, '/vendor/business-settings/payouts');
        await quiet(panel);
        await shot(panel, `${market}-shop-is-paid`);
        F.beside({ market, check, about: [['GET', '/vendor/dashboard'], ['GET', '/admin/marketplace/payouts']], name: 'what the shop earns of it', order: order.id, working, byHand: { total: earned }, places: { 'the books': { total: books.seller_amount }, 'the wallet of the shop': { total: after.total_earning - before.total_earning } } });
        F.beside({ market, check, about: [['GET', '/admin/marketplace/payouts']], name: 'what the platform keeps of it', order: order.id, working: `${goods} × ${Number(share)} %`, byHand: { total: commission }, places: { 'the books': { total: books.admin_commission }, 'the wallet of the shop': { total: after.commission_given - before.commission_given } } });
        F.beside({ market, check, about: [['GET', '/admin/marketplace/payouts']], name: 'the shop is paid half of it', order: order.id, working: `half of ${earned}, whole ${of.currency}`, byHand: { total: wanted }, places: { 'the request': { total: request().amount }, 'less to take out': { total: free - await mayTake() } } });
    }

    await wantsToSee(stood);
    check('a shop earns: nothing on the pages fails', [['GET', '/vendor/dashboard']], [], [...new Set(broken)]);
    check('the books agree after it, but for what a wallet was cut by', [['POST', '/admin/marketplace/payouts/1/mark-paid']], [], S.missedByTheBooks(artisan('world:reconcile'), S.intoTheWallet(market)));
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
