// One customer invites another on the website of a shop of one country (WORLD_COUNTRY): the owner switches the programme on, the one who invites reads the code on their own page, a newcomer
// opens an account with it and pays less for the first order, and once that order has arrived the reward stands in the wallet of the one who invited. A second order gives nothing to either.
// `e2-invitation.js` walks the same through the app. The settings are put back at the end.
//
//   WORLD_COUNTRY=KW node e6-d-an-invitation.js [--record]
const { WAIT, ALONE, BASE, PASSWORD, launch, visitor, signIn, go, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const F = require('./figures');

const SHARE = 10;

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e6-d-an-invitation', { market });
    const of = S.OF[market];
    const shop = S.shopOf(market);
    const small = market.toLowerCase();
    const one = (question) => rows(question)[0];
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    // One and a quarter in a dinar, twelve and a half where a coin is a hundredth, and a whole amount where the shop shows no coins.
    const REWARD = { 3: 1.25, 2: 12.5 }[of.decimals] ?? 5000;

    const browser = await launch();
    const owner = await signIn(browser, 'owner');
    const settings = '/admin/business-settings/customer-settings';
    const kept = () => Object.fromEntries(rows("select type, value from business_settings where type like 'ref_earning%' or type like 'wallet_%' or type like 'loyalty_point%' or type in ('add_funds_to_wallet', 'minimum_add_fund_amount', 'maximum_add_fund_amount')").map(({ type, value }) => [type, value]));
    const before = kept();
    const write = async (changes) => {
        await go(owner, settings);

        return owner.evaluate(async (what) => {
            const form = document.querySelector('#update-settings');
            const data = new FormData(form);
            for (const [name, value] of Object.entries(what)) value === null ? data.delete(name) : data.set(name, value);

            return (await fetch(form.action, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: data })).status;
        }, changes);
    };
    const page = await visitor(browser);
    const friend = await visitor(browser);
    const broken = [];
    for (const each of [owner, page, friend]) { each.setDefaultTimeout(WAIT); each.on('response', (answer) => answer.status() >= 500 && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`)); }
    try {
        await write({ ref_earning_status: 1, ref_earning_exchange_rate: REWARD, ref_earning_discount_status: 1, discount_amount: SHARE, discount_type: 'percentage', validity: 7, validity_type: 'day' });
        await go(owner, settings);
        await owner.locator('#ref-earning-status').evaluate((field) => field.scrollIntoView({ block: 'center' })).catch(() => {});
        check('the owner: the programme is on, with its two figures', [['POST', settings]], [1, REWARD, SHARE], [Number(kept().ref_earning_status), Number(kept().ref_earning_exchange_rate), Number(JSON.parse(kept().ref_earning_customer).discount_amount)]);
        const warned = async (wallet) => { await owner.evaluate((on) => { const field = document.querySelector('[name=customer_wallet]'); field.checked = on; field.dispatchEvent(new Event('change', { bubbles: true })); }, wallet); await owner.waitForTimeout(400); return owner.locator('.k-ruling__friend .k-ruling__must').isVisible(); };
        check('the owner: the settings warn while the wallet is off, and of nothing else', [['GET', settings]], [true, false], [await warned(false), await warned(true)]);
        await shot(owner, `${market}-invitation-settings`, false);

        // ---- the one who invites
        const host = one(`select id, email, referral_code as code from users where email = 'customer8.${small}@world.test'`);
        const held = { wallet: coins(S.walletOf(market, host.id)), points: S.pointsOf(host.id) };
        const hosts = () => ({ wallet: coins(S.walletOf(market, host.id)), points: S.pointsOf(host.id) });
        await S.signInOnTheSite(friend, market, { email: host.email });
        await S.open(friend, `${shop}/refer-earn`);
        await S.ready(friend);
        const invitation = await friend.locator('.lk-invite').first().innerText();
        check('the page of the invitation says the code, what the friend is given and what comes for it', [['GET', '/refer-earn']], [true, true, true], [invitation.includes(one(`select referral_code as code from users where id = ${host.id}`).code), invitation.includes(`${SHARE}%`), S.amounts(invitation).includes(REWARD)], { note: invitation.replace(/\s+/g, ' ').slice(0, 260) });
        await shot(friend, `${market}-invitation-of-the-host`);
        const { code } = one(`select referral_code as code from users where id = ${host.id}`);

        // ---- the newcomer
        const run = Number(String(Date.now()).slice(-6));
        const email = `invited${run}.${small}@world.test`;
        await S.open(page, `${shop}/customer/auth/sign-up`);
        await S.ready(page);
        await page.fill('[name=f_name]', S.PEOPLE.newcomer[0]);
        await page.fill('[name=l_name]', S.PEOPLE.newcomer[1]);
        await page.locator('#customer-register-form [name=email]').fill(email);
        await page.locator('#customer-register-form input[type=tel]').fill(S.phoneOf(market, run));
        await page.fill('[name=password]', PASSWORD);
        await page.fill('[name=con_password]', PASSWORD);
        await page.fill('#referral_code', code);
        await S.tick(page.locator('#inputChecked'));
        await shot(page, `${market}-sign-up-with-a-code`);
        await Promise.all([page.waitForResponse((answer) => answer.url().endsWith('/customer/auth/sign-up') && answer.request().method() === 'POST'), page.locator('#sign-up').click()]);
        await page.waitForTimeout(2500);
        const newcomer = one(`select id, referred_by from users where email = '${email}'`);
        check('the newcomer is known as invited by the one whose code it is', [['POST', '/customer/auth/sign-up']], Number(host.id), Number(newcomer?.referred_by));
        check('an account alone gives nothing to anybody', [['POST', '/customer/auth/sign-up']], [held, 0, 0], [hosts(), coins(S.walletOf(market, newcomer.id)), S.pointsOf(newcomer.id)]);
        await page.waitForLoadState('networkidle').catch(() => {});
        await page.goto('about:blank').catch(() => page.goto('about:blank'));
        await page.waitForTimeout(1000);
        await page.context().clearCookies();
        await S.signInOnTheSite(page, market, { email });

        const goods = ['discount > 0', 'discount = 0'].map((kind) => one(`select id, slug, unit_price, discount, discount_type from products where added_by = 'admin' and status = 1 and product_type = 'physical' and minimum_order_qty = 1 and current_stock > 40 and (variation is null or variation in ('', '[]')) and id not in (select product_id from flash_deal_products) and id not in (select product_id from deal_of_the_days) and ${kind} order by unit_price desc limit 1`))
            .map((product) => ({ ...product, price: Number(product.unit_price), off: F.offOf(product) }));
        const pieces = [2, 1];
        const sending = Number(S.STANDARD.cost);
        const nets = goods.map((product, at) => coins(pieces[at] * product.price - coins(pieces[at] * product.off)));
        const off = coins((nets[0] + nets[1]) * SHARE / 100);
        const parts = (off) => { const taxes = F.taxesOf(nets, off).map(coins); return F.together({ goods: coins(goods.reduce((sum, { price }, at) => sum + price * pieces[at], 0)), discount: coins(goods.reduce((sum, { off: each }, at) => sum + coins(each * pieces[at]), 0)), referral: off, tax: taxes[0] + taxes[1], shipping: sending }); };
        const buys = async (isFirst) => {
            for (const [at, quantity] of pieces.entries()) await S.intoTheBasket(page, market, goods[at].slug, { quantity });
            await S.toTheAddress(page, market, 1, async () => { if (isFirst) await shot(page, `${market}-basket-of-the-invited`); });
            if (await page.locator('#name:visible').count() || await page.locator('[data-lk-new-address="shipping"]:visible').count()) await S.writeAddress(page, market, { name: S.PEOPLE.newcomer.join(' '), number: run });
            await S.toThePayment(page);
            const saved = S.amounts(await page.locator('[data-lk-sum="saved"]').first().innerText()).at(-1);
            check(`${isFirst ? 'the first' : 'the second'} order: what it saves is all that is taken off it`, [['GET', '/checkout-payment']], coins(goods.reduce((sum, { off: each }, at) => sum + coins(each * pieces[at]), 0) + (isFirst ? off : 0)), saved);
            if (isFirst) await shot(page, `${market}-payment-of-the-invited`);
            const last = S.lastOrder();
            await S.payOnTheSite.cash(page);
            const [order] = S.ordersAfter(market, last);
            await S.open(page, `${shop}/account-order-details?id=${order.id}`);
            await S.ready(page);

            return order;
        };
        const goodsWords = goods.map((product, at) => `${pieces[at]} × ${product.price}${product.off ? ` − ${pieces[at]} × ${product.off}` : ''}`).join(' + ');
        const judged = async (name, order, off) => F.beside({ market, check, about: [['POST', '/checkout-complete'], ['GET', '/account-order-details']], name, order: order.id, working: `${goodsWords}${off ? ` − ${SHARE} % of ${coins(nets[0] + nets[1])} = ${off}` : ''} + ${sending}`, byHand: parts(off),
            places: { 'the page of the payment': page.toBePaid, 'the order page': await F.billOn(page), 'the invoice': F.billIn(market, await S.paperOf(page, market, order.id), { referral: off > 0 }), 'the database': F.rowOf(order) } });
        const first = await buys(true);
        await judged('the first order of the invited', first, off);
        await shot(page, `${market}-first-order-of-the-invited`);
        check('the reward waits until the order has arrived', [['POST', '/checkout-complete']], held, hosts());
        const second = await buys(false);
        await judged('the second order of the invited', second, 0);

        // ---- both arrive
        const arrives = async ({ id }) => {
            for (const status of ['confirmed', 'processing', 'out_for_delivery']) await S.askPanel(owner, `${BASE}/admin/orders/status`, { id, order_status: status });
            check(`order ${id === first.id ? 'one' : 'two'}: on its way it has given nothing`, [['POST', '/admin/orders/status']], id === first.id ? held : { ...held, wallet: coins(held.wallet + REWARD) }, hosts());
            await S.askPanel(owner, `${BASE}/admin/orders/payment-status`, { id, payment_status: 'paid' });
            await S.askPanel(owner, `${BASE}/admin/orders/status`, { id, order_status: 'delivered' });

            return one(`select order_status from orders where id = ${id}`).order_status;
        };
        check('the first order arrives, and the reward is in the wallet of the one who invited', [['POST', '/admin/orders/status']], ['delivered', { ...held, wallet: coins(held.wallet + REWARD) }], [await arrives(first), hosts()], { note: `${held.wallet} + ${REWARD}` });
        await S.askPanel(owner, `${BASE}/admin/orders/status`, { id: first.id, order_status: 'delivered' });
        check('said to have arrived a second time, it gives nothing more', [['POST', '/admin/orders/status']], coins(held.wallet + REWARD), hosts().wallet);
        check('the second order arrives and gives nothing more', [['POST', '/admin/orders/status']], ['delivered', { ...held, wallet: coins(held.wallet + REWARD) }], [await arrives(second), hosts()]);
        check('one reward is written down, and one movement of the wallet', [['POST', '/admin/orders/status']], [1, 1], [Number(one(`select count(*) as many from referral_reward_grants where referee_id = ${newcomer.id}`).many), Number(one(`select count(*) as many from wallet_transactions where user_id = ${host.id} and reference = 'earned_by_referral' and created_at > (select created_at from orders where id = ${first.id})`).many)]);
        check('the newcomer was given a cheaper order and no money', [['POST', '/admin/orders/status']], 0, coins(S.walletOf(market, newcomer.id)));
        console.log(`note  ${market} the newcomer's points after both orders: ${S.pointsOf(newcomer.id)}, given for the orders as to any customer`);
        await S.open(friend, `${shop}/wallet`);
        await S.ready(friend);
        const purse = S.amounts(await friend.locator('body').innerText());
        check('the page of the wallet says the balance and the reward', [['GET', '/wallet']], [true, true], [purse.includes(hosts().wallet), purse.includes(REWARD)]);
        await shot(friend, `${market}-wallet-of-the-host`);
        await S.open(page, `${shop}/wallet`);
        await S.ready(page);
        await shot(page, `${market}-wallet-of-the-invited`);
        await go(owner, `/admin/orders/details/${first.id}`);
        await owner.waitForTimeout(1500);
        await shot(owner, `${market}-desk-order-of-the-invited`, false);
    } finally {
        const share = JSON.parse(before.ref_earning_customer ?? '{}');
        await write({ ref_earning_status: Number(before.ref_earning_status ?? 0) || null, ref_earning_exchange_rate: before.ref_earning_exchange_rate ?? 0, ref_earning_discount_status: Number(share.ref_earning_discount_status ?? 0) || null, discount_amount: share.discount_amount ?? 0, validity: share.validity ?? 0 });
        console.log(`      the settings are back; what still differs: ${JSON.stringify(Object.entries(kept()).filter(([type, value]) => before[type] !== value))}`);
    }
    check('an invitation: nothing on the pages fails', [['GET', '/refer-earn']], [], [...new Set(broken)]);
    check('the books agree after it, but for what a wallet was cut by', [['POST', '/admin/orders/status']], [], S.missedByTheBooks(artisan('world:reconcile'), S.intoTheWallet(market)));
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
