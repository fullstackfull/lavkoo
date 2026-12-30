// What a customer keeps in the shop: wishes, a comparison, reviews, points, a ticket and a talk with the shop; and the same customer in a second market, where basket, wallet,
// points and addresses are other ones. The answers of the shop are given by the support desk of the market and by a seller. Every fact is read in the database as well.
//
//   w js e2-account.js [KW EG ...] [--record]
const { ALONE, BASE, PASSWORD, launch, visitor, signIn: atTheDesk, shot, rows, judge } = require('./lib');
const S = require('./shopper');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const ALL = Object.keys(S.OF);

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e2-account', { market, device: 'the app by its API, the website on a desktop 1440' });
    // A shop of one country has no second market, and nothing is asked of one there.
    const [small, next] = [market.toLowerCase(), ALONE ? null : ALL[(ALL.indexOf(market) + 1) % ALL.length]];
    const of = S.OF[market];
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    const [buyer] = rows(`select o.customer_id as id, u.email, o.id as order_id, d.product_id, p.slug, p.name from orders o join order_details d on d.order_id = o.id join users u on u.id = o.customer_id and u.is_active = 1 join products p on p.id = d.product_id and p.status = 1 and ${S.isOf(market, 'p.storefront_country')} and (p.added_by = 'admin' or exists (select 1 from sellers s where s.id = p.user_id and s.status = 'approved')) left join reviews r on r.product_id = p.id and r.order_id = o.id where o.storefront_country = '${market}' and o.is_guest = 0 and o.order_status = 'delivered' and u.email like 'customer%.${small}@world.test' and r.id is null order by o.id desc limit 1`);
    const [stranger] = rows(`select id, email from users u where email like 'customer%.${small}@world.test' and is_active = 1 and not exists (select 1 from orders o join order_details d on d.order_id = o.id where o.customer_id = u.id and d.product_id = ${buyer.product_id}) order by id desc limit 1`);
    const tokenOf = async (email) => (await S.ask(market, 'POST', '/auth/login', { email_or_phone: email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
    const [token, other] = [await tokenOf(buyer.email), await tokenOf(stranger.email)];
    const app = (method, address, body, who = token, where = market) => S.ask(where, method, address, body, who);
    const hasPoints = async (where) => (await app('GET', '/config', null, null, where)).said.loyalty_point_status === 1;
    const held = (kind, where) => (ALONE ? (kind === 'wallet' ? S.walletOf(market, buyer.id) : S.pointsOf(buyer.id)) : Number(rows(`select ${kind === 'wallet' ? 'balance' : 'points'} as held from customer_market_${kind}_accounts where market = '${where}' and customer_id = ${buyer.id}`)[0]?.held ?? 0));
    const goodsOf = (where, many) => rows(`select id, slug, name from products where ${S.isOf(where)} and status = 1 and added_by = 'admin' and product_type = 'physical' and current_stock > 5 and variation in ('[]', '') order by id limit ${many}`).map((product) => ({ ...product, id: Number(product.id) }));
    const [one, two] = goodsOf(market, 2);
    const [foreign] = next ? goodsOf(next, 1) : [];

    // Wishes and a comparison.
    for (const wish of rows(`select product_id from wishlists where customer_id = ${buyer.id}`)) await app('DELETE', '/customer/wish-list/remove', { product_id: wish.product_id });
    const wished = [await app('POST', '/customer/wish-list/add', { product_id: one.id }), await app('POST', '/customer/wish-list/add', { product_id: one.id }), ...(foreign ? [await app('POST', '/customer/wish-list/add', { product_id: foreign.id })] : [])];
    const wishes = (await app('GET', '/customer/wish-list')).said.map((wish) => wish.product_id);
    check('the app: a wish is kept once, and goods of another market are not among them', [['POST', '/api/v1/customer/wish-list/add'], ['GET', '/api/v1/customer/wish-list']], [200, 409, [one.id]], [wished[0].status, wished[1].status, wishes], { note: foreign ? `a product of ${next} was answered ${S.words(wished[2])}` : '' });
    const compared = async () => (await app('GET', '/customer/compare/list')).said.compare_lists?.map((line) => line.product_id) ?? null;
    for (const id of (await compared()) ?? []) await app('POST', '/customer/compare/product-store', { product_id: id });
    for (const { id } of [one, two, ...(foreign ? [foreign] : [])]) await app('POST', '/customer/compare/product-store', { product_id: id });
    check('the app: two goods stand beside each other', [['POST', '/api/v1/customer/compare/product-store']], [one.id, two.id], (await compared())?.sort((a, b) => a - b) ?? null);

    // A review belongs to somebody who bought.
    const review = (who, rating, comment) => app('POST', '/products/reviews/submit', { product_id: buyer.product_id, order_id: buyer.order_id, rating, comment }, who);
    const refused = await review(other, 1, 'Never bought');
    const written = await review(token, 4, 'An honest test review');
    const again = await review(token, 5, 'An honest test review, second thoughts');
    const kept = rows(`select id, rating, comment, customer_id from reviews where product_id = ${buyer.product_id} and order_id = ${buyer.order_id}`);
    check('the app: a review comes from the one who bought, and there is one of it', [['POST', '/api/v1/products/reviews/submit']], [403, 200, 200, 1, 5, buyer.id], [refused.status, written.status, again.status, kept.length, Number(kept[0]?.rating), kept[0]?.customer_id]);
    const shown = (await app('GET', `/products/reviews/${buyer.slug}`)).said;
    check('the app: the review is read by the others', [['GET', '/api/v1/products/reviews/{slug}']], 1, (Array.isArray(shown) ? shown : shown.reviews ?? []).filter((line) => line.comment === kept[0]?.comment).length, { actual: JSON.stringify(shown).slice(0, 200) });

    // A ticket, which the desk of this market answers and the desk of the next one never sees.
    const subject = `A test question ${Date.now()}`;
    await app('POST', '/customer/support-ticket/create', { subject, type: 'Website problem', priority: 'low', description: 'Where is my parcel?' });
    const [ticket] = rows(`select * from support_tickets where subject = '${subject}'`);
    if (check('the app: a ticket is written', [['POST', '/api/v1/customer/support-ticket/create']], buyer.id, ticket?.customer_id)) {
        const seenBy = async (desk) => (await desk.goto(`${BASE}/admin/support-ticket/single-ticket/${ticket.id}`, { waitUntil: 'domcontentloaded' })).status() === 200 && (await desk.content()).includes(subject);
        const [ours, theirs] = [await atTheDesk(browser, `staff5.${small}`), next && await atTheDesk(browser, `staff5.${next.toLowerCase()}`)];
        check('the desk: the ticket is seen in its market only', [['GET', '/admin/support-ticket/single-ticket/{id}']], [true, ...(theirs ? [false] : [])], [await seenBy(ours), ...(theirs ? [await seenBy(theirs)] : [])], { evidence: await shot(ours, `e2-account-${market}-ticket`) });
        if (theirs) await S.askPanel(theirs, `${BASE}/admin/support-ticket/single-ticket/${ticket.id}`, { id: ticket.id, replay: 'From another market' }).catch(() => null);
        await S.askPanel(ours, `${BASE}/admin/support-ticket/single-ticket/${ticket.id}`, { id: ticket.id, adminId: 1, replay: 'It is on its way' });
        await app('POST', `/customer/support-ticket/reply/${ticket.id}`, { message: 'Thank you' });
        const talk = (await app('GET', `/customer/support-ticket/conv/${ticket.id}`)).said;
        const lines = JSON.stringify(talk);
        check('the app: the answer of the desk is read, and only that one', [['GET', '/api/v1/customer/support-ticket/conv/{ticket_id}']], [true, true, false], [lines.includes('It is on its way'), lines.includes('Thank you'), lines.includes('From another market')], { note: lines.slice(0, 200) });
        check('the app: nobody else reads or closes the ticket', [['GET', '/api/v1/customer/support-ticket/conv/{ticket_id}'], ['GET', '/api/v1/customer/support-ticket/close/{id}']], [false, true], [JSON.stringify((await app('GET', `/customer/support-ticket/conv/${ticket.id}`, null, other)).said).includes('on its way'), (await app('GET', `/customer/support-ticket/close/${ticket.id}`, null, other), rows(`select status from support_tickets where id = ${ticket.id}`)[0].status !== 'close')]);
        await app('GET', `/customer/support-ticket/close/${ticket.id}`);
        check('the app: the ticket is closed by its customer', [['GET', '/api/v1/customer/support-ticket/close/{id}']], 'close', rows(`select status from support_tickets where id = ${ticket.id}`)[0].status);
        await Promise.all([ours, theirs].filter(Boolean).map((page) => page.context().close()));
    }

    // A talk with a seller of the market.
    const [seller] = rows(`select id, email from sellers where email like 'seller%.${small}@%' and status = 'approved' order by id limit 1`);
    const question = `Is it in stock? ${Date.now()}`;
    const talked = await app('POST', '/customer/chat/send-message/seller', { id: seller.id, message: question });
    const shop = await visitor(browser);
    await shop.goto(`${BASE}/vendor/auth/login`, { waitUntil: 'domcontentloaded' });
    await shop.fill('[name=email]', seller.email);
    await shop.fill('[name=password]', PASSWORD);
    await Promise.all([shop.waitForURL((url) => !url.pathname.includes('login'), { waitUntil: 'domcontentloaded' }), shop.locator('[name=password]').press('Enter')]);
    await shop.goto(`${BASE}/vendor/messages/index/customer`, { waitUntil: 'domcontentloaded' });
    check('the seller: the question of the customer is in the list', [['POST', '/api/v1/customer/chat/send-message/{type}'], ['GET', '/vendor/messages/index/{type}']], [200, true], [talked.status, (await shop.content()).includes(question)], { evidence: await shot(shop, `e2-account-${market}-chat`) });
    const reply = `Yes, twelve pieces ${Date.now()}`;
    const answered = await S.askPanel(shop, `${BASE}/vendor/messages/message`, { user_id: buyer.id, message: reply });
    const told = await app('GET', `/customer/chat/get-messages/seller/${seller.id}?limit=10&offset=1`);
    check('the app: the seller answered', [['POST', '/vendor/messages/message'], ['GET', '/api/v1/customer/chat/get-messages/{type}/{id}']], true, JSON.stringify(told.said).includes(reply), { note: JSON.stringify(answered).slice(0, 200) });
    check('the app: nobody else reads the talk', [['GET', '/api/v1/customer/chat/get-messages/{type}/{id}']], false, JSON.stringify((await app('GET', `/customer/chat/get-messages/seller/${seller.id}?limit=10&offset=1`, null, other)).said).includes(reply));
    await shop.context().close();

    // Points become money of this market and of no other.
    const before = { points: held('loyalty', market), wallet: held('wallet', market), elsewhere: next && [held('loyalty', next), held('wallet', next)] };
    const rate = Number(rows("select value from business_settings where type = 'loyalty_point_exchange_rate'")[0].value);
    const changed = await app('POST', '/customer/loyalty/loyalty-exchange-currency', { point: 20 });
    if (before.points >= 20 && await hasPoints(market)) {
        check('the app: twenty points become money of this market', [['POST', '/api/v1/customer/loyalty/loyalty-exchange-currency']], [before.points - 20, coins(before.wallet + 20 / rate), before.elsewhere], [held('loyalty', market), coins(held('wallet', market)), next && [held('loyalty', next), held('wallet', next)]], { note: S.words(changed) });
    } else {
        check('the app: points that are not there, or of a market without the programme, are refused', [['POST', '/api/v1/customer/loyalty/loyalty-exchange-currency']], [true, before.points], [changed.status !== 200 || Boolean(changed.said.errors ?? changed.said.message), held('loyalty', market)], { note: JSON.stringify(changed).slice(0, 200) });
    }
    const tooMany = await app('POST', '/customer/loyalty/loyalty-exchange-currency', { point: 9999999 });
    check('the app: more points than there are change nothing', [['POST', '/api/v1/customer/loyalty/loyalty-exchange-currency']], 422, tooMany.status);

    // The same customer in the next market.
    const read = async (where) => ({
        wallet: Number((await app('GET', '/customer/wallet/list?limit=10&offset=1', null, token, where)).said.total_wallet_balance),
        points: (await hasPoints(where)) ? Number((await app('GET', '/customer/loyalty/list?limit=10&offset=1', null, token, where)).said.total_loyalty_point) : 'no programme',
        info: (await app('GET', '/customer/info', null, token, where)).said,
    });
    if (!next) {
        const here = await read(market);
        check('the app: the account says the same money as the wallet, and the points that are held', [['GET', '/api/v1/customer/wallet/list'], ['GET', '/api/v1/customer/loyalty/list'], ['GET', '/api/v1/customer/info']],
            [coins(held('wallet', market)), coins(held('wallet', market)), await hasPoints(market) ? held('loyalty', market) : 'no programme'], [coins(here.wallet), coins(here.info.wallet_balance), here.points]);
    }
    if (next) {
        const [here, there] = [await read(market), await read(next)];
        const reads = [['GET', '/api/v1/customer/wallet/list'], ['GET', '/api/v1/customer/loyalty/list'], ['GET', '/api/v1/customer/info']];
        // The first market reads what the one old column holds beyond the accounts of the others.
        check('one customer, two markets: each says its own money and points', reads, [coins(held('wallet', market)), await hasPoints(market) ? held('loyalty', market) : 'no programme', held('wallet', next), await hasPoints(next) ? held('loyalty', next) : 'no programme'], [coins(here.wallet), here.points, there.wallet, there.points]);
        check('one customer, two markets: the account page says the same money as the wallet', reads, [here.wallet, there.wallet], [here.info.wallet_balance, there.info.wallet_balance].map(Number));

        const empty = async (where) => { for (const line of (await app('GET', '/cart', null, token, where)).said) await app('DELETE', '/cart/remove', { key: line.id }, token, where); };
        await empty(market);
        await empty(next);
        await app('POST', '/cart/add', { id: one.id, quantity: 1 });
        const wrong = await app('POST', '/cart/add', { id: foreign.id, quantity: 1 });
        await app('POST', '/cart/add', { id: foreign.id, quantity: 1 }, token, next);
        const basket = async (where) => (await app('GET', '/cart', null, token, where)).said.map((line) => line.product_id);
        check('one customer, two markets: a basket holds the goods of its market', [['GET', '/api/v1/cart'], ['POST', '/api/v1/cart/add']], [[one.id], [foreign.id]], [await basket(market), await basket(next)], { note: `goods of ${next} put in the basket of ${market}: ${S.words(wrong)}` });
        await empty(next);
        check('one customer, two markets: emptying one leaves the other', [['DELETE', '/api/v1/cart/remove']], [[one.id], []], [await basket(market), await basket(next)]);
        await empty(market);

        const [home] = (await app('GET', '/customer/address/list')).said;
        await S.fill(next, token);
        const abroad = await app('GET', `/customer/order/place?address_id=${home?.id}&billing_address_id=${home?.id}`, null, token, next);
        check('one customer, two markets: an order of one shop is not placed for cash to an address in the country of the other', [['GET', '/api/v1/customer/address/list'], ['GET', '/api/v1/customer/order/place']], [of.country, 403], [home?.country, abroad.status], { note: JSON.stringify(abroad.said).slice(0, 300) });
        await empty(next);
        const orders = async (where, word) => (await app('GET', `/customer/order/list?limit=50&offset=1&status=all${word ? `&storefront=${word}` : ''}`, null, token, where)).said.orders.map((order) => rows(`select storefront_country from orders where id = ${order.id}`)[0].storefront_country);
        check('one customer, two markets: the orders can be asked by market', [['GET', '/api/v1/customer/order/list']], [[market], []], [[...new Set(await orders(market, market))], [...new Set(await orders(market, next))]]);
    }

    // The website: what is in one shop is not in the other.
    const site = await S.signInOnTheSite(await visitor(browser), market, { email: buyer.email });
    for (const [where, page] of [[market, 'wallet'], [next, 'wallet'], [market, 'loyalty'], [next, 'loyalty']].filter(([where]) => where)) {
        await S.open(site, `${S.shopOf(where)}/${page}`);
        if (page === 'loyalty' && !(await hasPoints(where))) {
            check(`the website: ${where} has no points programme, and its page is not opened`, [['GET', '/loyalty']], false, new URL(site.url()).pathname.includes('loyalty'));
            continue;
        }
        const text = await site.locator('body').innerText();
        const amount = page === 'wallet' ? Number(held('wallet', where)).toLocaleString('en', { minimumFractionDigits: S.OF[where].decimals, maximumFractionDigits: S.OF[where].decimals }) : String(held('loyalty', where));
        check(`the website: the page of the ${page} of ${where} says what is held there`, [['GET', `/${page}`]], true, text.includes(amount), { actual: `looked for ${amount}`, evidence: await shot(site, `e2-account-${market}-${where}-${page}`) });
    }
    for (const [page, holds] of [['wishlists', one.slug], ['account-tickets', subject], ['account-oder', String(buyer.order_id)]]) {
        await S.open(site, `${S.shopOf(market)}/${page}`);
        check(`the website: ${page} shows what the app wrote`, [['GET', `/${page}`]], true, (await site.locator('body').innerText()).includes(holds) || (await site.content()).includes(holds), { actual: `looked for ${holds} at ${site.url()}`, evidence: await shot(site, `e2-account-${market}-${page}`) });
    }
    await site.context().close();

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const results = [];
    for (const market of MARKETS.length ? MARKETS : ALL) {
        results.push(await theMarket(browser, market).catch((fault) => { console.log(market, fault.stack.slice(0, 900)); return { market, checks: 0, faults: 'stopped' }; }));
    }
    await browser.close();
    console.table(results);
    process.exit(results.some(({ faults }) => faults) ? 1 : 0);
})();
