// A few dozen visitors of different kinds, spread over the markets: they look, search, compare, leave a basket, turn round at the payment, buy, and come back. What each one does is
// counted here, and then every figure of the analytics and of the sales reports is held against that count and against the database.
//
//   w js e2-visitors.js [--rounds=1] [--record]
const { BASE, launch, signIn: atTheDesk, shot, rows, judge, artisan } = require('./lib');
const S = require('./shopper');

const word = (name, other) => (process.argv.find((said) => said.startsWith(`--${name}=`)) ?? `=${other}`).split('=')[1];
const ROUNDS = Number(word('rounds', 1));
const MARKETS = Object.keys(S.OF);
// The browser of a person: one that says it is a machine is, rightly, not counted.
const DESKTOP = { userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', viewport: { width: 1366, height: 900 } };
const PHONE = { userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true };

const counted = {};
const did = (what, many = 1) => { counted[what] = (counted[what] ?? 0) + many; };

const KINDS = {
    looks: async ({ see, goods }) => { await see('/'); await see('/category/skin-care'); await product(see, goods[0]); await product(see, goods[1]); },
    searches: async ({ see, goods, term }) => { await see(`/products?name=${encodeURIComponent(term)}&data_from=search&page=1`); did('search_performed'); await product(see, goods[0]); },
    compares: async ({ see, goods }) => { for (const one of [goods[0], goods[1], goods[0], goods[2]]) await product(see, one); },
    leaves: async ({ see, goods, page, market }) => { await see('/'); await basket({ page, market, one: goods[0] }); await see('/shop-cart'); },
    turns: async ({ goods, page, market, number }) => { await basket({ page, market, one: goods[0] }); await till({ page, market, number }); },
    buys: async ({ goods, page, market, number }) => { await basket({ page, market, one: goods[1] }); await till({ page, market, number }); await S.payOnTheSite.cash(page); did('order_placed'); did('page_viewed'); },
};
const product = async (see, one) => { await see(`/product/${one.slug}`); did('product_viewed'); };
const basket = async ({ page, market, one }) => { await S.intoTheBasket(page, market, one.slug); did('page_viewed'); did('product_viewed'); did('cart_added'); };
const till = async ({ page, market, number }) => {
    await S.toTheAddress(page, market);
    await S.writeAddress(page, market, { name: 'Visitor Invented', number, email: `visitor${number}@world.test` });
    await S.toThePayment(page);
    did('checkout_started');
};

const enter = async (browser, options) => {
    const context = await browser.newContext({ ...options, locale: 'ar' });
    await context.route((url) => !url.href.startsWith(BASE) && /^https?:/.test(url.protocol), (route) => route.abort());
    await context.route(/\.(png|jpe?g|webp|gif|woff2?)(\?|$)/, (route) => route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(60000);

    return page;
};

const number = (text) => Number(String(text).replace(/[^\d.-]/g, ''));

(async () => {
    const browser = await launch();
    const [{ last: begun }] = rows('select coalesce(max(id), 0) as last from analytics_events');
    const firstOrder = S.lastOrder();
    const work = [];
    for (let round = 0; round < ROUNDS; round++) for (const market of MARKETS) for (const kind of Object.keys(KINDS)) work.push({ market, kind, number: 7000000 + Math.floor(Math.random() * 900000) + work.length });
    work.sort((one, other) => (one.number % 97) - (other.number % 97));
    const goodsOf = Object.fromEntries(MARKETS.map((market) => [market, rows(`select id, slug, name from products where storefront_country = '${market}' and status = 1 and added_by = 'admin' and product_type = 'physical' and current_stock > 3 and variation in ('[]', '') order by current_stock desc limit 3`)]));
    let [came, back, stopped] = [0, 0, 0];

    const live = async () => {
        for (let job = work.shift(); job; job = work.shift()) {
            const { market, kind } = job;
            const page = await enter(browser, came++ % 2 ? PHONE : DESKTOP);
            const at = S.shopOf(market);
            const see = async (address) => { const answer = await S.open(page, at + address); if (answer.status() === 200) did('page_viewed'); return answer; };
            try {
                await KINDS[kind]({ ...job, page, at, see, goods: goodsOf[market], term: 'سيروم' });
                // Every third one is there again, in the same browser.
                if (came % 3 === 0) { await page.waitForTimeout(1500); await see('/'); back++; }
            } catch (fault) {
                stopped++;
                console.log(`      ${market} ${kind} stopped: ${fault.message.split('\n')[0].slice(0, 200)} at ${page.url()}`);
            }
            await page.context().close();
        }
    };
    const start = Date.now();
    await Promise.all([live(), live()]);
    console.log(`      ${came} visitors in ${Math.round((Date.now() - start) / 1000)} seconds, ${back} of them came back, ${stopped} stopped; counted here: ${JSON.stringify(counted)}`);

    const { check, faults, count } = judge('e2-visitors', { market: 'all', device: 'desktop 1366 and phone 390' });
    const sinceThen = `id > ${begun} and is_bot = 0 and is_internal = 0`;
    const kept = Object.fromEntries(rows(`select name, count(*) as many from analytics_events where ${sinceThen} group by name`).map(({ name, many }) => [name, Number(many)]));
    const people = rows(`select count(distinct visitor_id) as people, count(distinct session_id) as visits from analytics_events where ${sinceThen} and visitor_id is not null`)[0];
    check('the visitors: nobody was stopped by a fault', [['GET', '/']], 0, stopped);
    check('the visitors: as many people are known as came', [['GET', '/admin/analytics']], came, Number(people.people), { note: `${people.visits} visits` });
    for (const [name, many] of Object.entries(counted)) check(`the events: ${name}`, [['GET', '/admin/analytics']], many, kept[name] ?? 0);

    // The screens of the owner, once the clock of the figures has struck.
    const struck = artisan('analytics:rollup');
    console.log(`      ${struck.trim().split('\n').slice(-2).join(' | ').slice(0, 300)}`);
    const owner = await atTheDesk(browser, 'owner');
    const today = rows("select date(convert_tz(utc_timestamp(), '+00:00', '+03:00')) as today")[0].today;
    const real = `is_bot = 0 and is_internal = 0 and date(started_at) = '${today}'`;
    const [visits] = rows(`select count(*) as sessions, count(distinct visitor_id) as visitors, sum(pageviews) as pageviews, sum(orders) as orders from analytics_sessions where ${real}`);
    await owner.goto(`${BASE}/admin/analytics?range=today`, { waitUntil: 'domcontentloaded' });
    const figure = async (place) => number(await owner.locator(place).first().innerText());
    const cards = [await figure('[data-k-metric="visitors"]'), await figure('.k-day-stage__visits'), await figure('[data-k-metric="pageviews"]'), await figure('[data-k-metric="orders"]')];
    check('the overview: people, visits, pages and orders of today are those of the database', [['GET', '/admin/analytics']], [visits.visitors, visits.sessions, visits.pageviews, visits.orders].map(Number), cards, { evidence: await shot(owner, 'e2-visitors-overview') });
    const [sold] = [rows(`select currency_code, round(sum(order_amount), 3) as amount, count(*) as many from orders where date(created_at) = '${today}' group by currency_code order by currency_code`)];
    const said = (await owner.locator('[data-k-metric="revenue"] strong').allInnerTexts()).map((text) => text.replace(/\s+/g, ' ').trim());
    console.log(`      the revenue of the overview: ${said.join(', ')}; the orders of today by money: ${sold.map(({ currency_code, amount, many }) => `${amount} ${currency_code} (${many})`).join(', ')}`);
    const taken = rows(`select currency, round(sum(value), 3) as amount from analytics_events where name = 'order_placed' and is_bot = 0 and is_internal = 0 and date(occurred_at) = '${today}' group by currency`);
    check('the overview: the revenue is said for each money by itself, and is the sum of its orders', [['GET', '/admin/analytics']], taken.map(({ amount }) => Number(amount)).sort((a, b) => a - b), said.map((text) => S.amounts(text)[0] ?? number(text)).sort((a, b) => a - b), { note: said.join(', ') });

    await owner.goto(`${BASE}/admin/analytics/funnel?range=today`, { waitUntil: 'domcontentloaded' });
    const steps = await owner.locator('[data-k-reached]').evaluateAll((all) => all.map((step) => Number(step.dataset.kReached)));
    const reached = (name) => Number(rows(`select count(distinct e.session_id) as many from analytics_events e join analytics_sessions s on s.id = e.session_id or s.session_id = e.session_id where e.name = '${name}' and e.is_bot = 0 and e.is_internal = 0 and s.is_bot = 0 and s.is_internal = 0 and date(e.occurred_at) = '${today}' and date(s.started_at) = '${today}'`)[0].many);
    check('the funnel: each step is the number of visits that got there', [['GET', '/admin/analytics/{section}']], [Number(visits.sessions), ...['product_viewed', 'cart_added', 'checkout_started', 'checkout_payment_selected', 'order_placed'].map(reached)], steps, { evidence: await shot(owner, 'e2-visitors-funnel') });

    const csv = async (dimension) => (await owner.evaluate(async (address) => (await fetch(address)).text(), `${BASE}/admin/analytics/export/${dimension}?range=today`)).split('\n').slice(1).filter(Boolean).map((line) => line.split(','));
    for (const [dimension, column] of [['device', 'device'], ['browser', 'browser'], ['language', 'language'], ['source', 'source']]) {
        const truth = Object.fromEntries(rows(`select coalesce(${column}, 'unknown') as name, count(*) as many from analytics_sessions where ${real} group by 1 order by 1`).map(({ name, many }) => [name.toLowerCase(), Number(many)]));
        const told = Object.fromEntries((await csv(dimension)).map(([name, many]) => [name.replaceAll('"', '').toLowerCase(), Number(many)]).sort(([one], [other]) => one.localeCompare(other)));
        check(`the export by ${dimension}: the visits of each`, [['GET', '/admin/analytics/export/{dimension}']], truth, told);
    }
    for (const section of ['live', 'acquisition', 'campaigns', 'audience', 'retention', 'behaviour', 'catalogue', 'search', 'vendors', 'revenue', 'timing', 'events', 'journeys', 'quality', 'settings']) {
        const answer = await owner.goto(`${BASE}/admin/analytics/${section}?range=today`, { waitUntil: 'domcontentloaded' });
        const text = await owner.locator('main, .content, body').first().innerText();
        check(`the section ${section}: opens and says no raw word`, [['GET', '/admin/analytics/{section}']], [200, []], [answer.status(), [...new Set(text.match(/\b[a-z]+(?:_[a-z]+){2,}\b/g) ?? [])].filter((raw) => !kept[raw])], { depth: 'opens' });
    }

    // The sales reports: today's orders by market money, and the count of each status.
    await owner.goto(`${BASE}/admin/report/order?date_type=today&seller_id=all`, { waitUntil: 'domcontentloaded' });
    const page = await owner.locator('body').innerText();
    const states = rows(`select sum(order_status in ('canceled', 'failed', 'returned')) as off, sum(order_status in ('pending', 'confirmed', 'processing', 'out_for_delivery')) as going, sum(order_status = 'delivered') as done, count(*) as everything from orders where date(created_at) = '${today}' and order_type = 'default_type'`)[0];
    const tiles = [await owner.locator('h4.subtitle').first().innerText(), ...(await owner.locator('strong.text-danger.fw-bold, strong.text-primary.fw-bold, strong.text-success.fw-bold').allInnerTexts()).slice(0, 3)].map(number);
    check('the order report: the orders of today and their states', [['GET', '/admin/report/order']], [states.everything, states.off, states.going, states.done].map(Number), tiles, { evidence: await shot(owner, 'e2-visitors-order-report') });
    const totals = sold.map(({ currency_code, amount }) => ({ currency_code, amount: Number(amount) }));
    const missing = totals.filter(({ amount }) => !S.amounts(page).some((figure) => Math.abs(figure - amount) < 0.006));
    check('the order report: the sum of each money', [['GET', '/admin/report/order']], [], missing, { note: `the report says ${[...new Set(S.amounts(page))].slice(0, 20).join(' ')}` });

    // The dashboard: the number of orders of each state, of today.
    const board = await S.askPanel(owner, `${BASE}/admin/dashboard/order-status`, { statistics_type: 'today' });
    const text = String(board.said.view ?? '').replace(/<[^>]+>/g, ' ');
    const state = Object.fromEntries(rows(`select order_status, count(*) as many from orders where date(created_at) = '${today}' and order_type = 'default_type' group by order_status`).map(({ order_status, many }) => [order_status, Number(many)]));
    const figures = (text.match(/\d+/g) ?? []).map(Number);
    check('the dashboard: the orders of today and each state', [['POST', '/admin/dashboard/order-status']], [], [Number(states.everything), ...Object.values(state)].filter((many) => !figures.includes(many)), { note: `${text.replace(/\s+/g, ' ').trim().slice(0, 300)} against ${JSON.stringify(state)}` });
    console.log(`      orders since the start: ${S.lastOrder() - firstOrder}`);
    await browser.close();
    console.table([{ checks: count(), faults: faults().length }]);
    process.exit(faults().length ? 1 : 0);
})();
