// What the shop does when two or more people do the same thing at one moment, over HTTP on MariaDB: `w js m-races.js [CASE,CASE] [--markets=KW,AE] [--rounds=3]`.
// With --record what was seen is written to docs/final-validation/results. Every case says what must be true of the DATABASE afterwards. `w artisan world:reconcile` is asked before and after, and the deadlocks the shop answered with are counted.
const fs = require('fs');
const path = require('path');
const a = require('./m-actors');
const t = require('./m-together');

const option = (name, otherwise) => (process.argv.find((word) => word.startsWith(`--${name}=`)) || `--${name}=${otherwise}`).split('=')[1];
const MARKETS = option('markets', 'KW,AE').split(',');
const ROUNDS = Number(option('rounds', 3));
const asked = (process.argv[2] || '').startsWith('--') ? [] : (process.argv[2] || '').split(',').filter(Boolean);

const rows = [];
let faults = 0;
const must = (name, market, round, checks, answers) => {
    const wrong = Object.entries(checks).filter(([, [is, should]]) => !(typeof should === 'function' ? should(is) : String(is) === String(should)));
    faults += wrong.length;
    rows.push({ name, market, round, wrong: wrong.map(([what, [is, should]]) => `${what}: ${is}, expected ${should}`), checks: Object.keys(checks), asked: answers.map(({ asked }) => asked).filter(Boolean), answered: t.tally(answers) });
    console.log(`${wrong.length ? 'WRONG' : 'ok   '} ${name} ${market} #${round}  ${t.tally(answers)}${wrong.map(([what, [is, should]]) => `\n        ${what}: ${is}, expected ${should}`).join('')}`);
};
const count = (table, where) => Number(t.one(`select count(*) from ${table} where ${where}`));
const lastOrder = () => Number(t.one('select max(id) from orders'));
const lastWalletRow = () => Number(t.one('select coalesce(max(id),0) from wallet_transactions'));
const noServerError = (answers) => [answers.filter(({ status }) => status >= 500).length, 0];
const wallet = (customer) => Number(t.one(`select wallet_balance from users where id=${customer}`));
const walletIsItsLedger = (who, since, before) => {
    const moved = Number(t.one(`select coalesce(sum(credit)-sum(debit),0) from wallet_transactions where user_id=${who.id} and id>${since}`));
    return [Math.round((wallet(who.id) - before - moved) * 1e9) / 1e9, 0];
};

/** The first shop of the market that signs in and has such goods. */
const aShopWith = async (market, where) => {
    for (let number = 1; number < 9; number++) {
        const shop = await a.seller(market, number).catch(() => null);
        const goods = shop ? await a.goods(market, `added_by='seller' and user_id=${shop.id} and ${where}`, 40) : [];
        if (goods.length) return { shop, goods };
    }
    throw new Error(`no shop of ${market} has goods with ${where}`);
};

const cases = {
    // A double tap and an app that sends again: five submits of one basket, with and without the key a client may send.
    same: async (market, round) => {
        const [who] = await a.customers(market, 1, 3 + round);
        const [product] = await a.goods(market);
        for (const headers of [{}, { 'Idempotency-Key': `m-${Date.now()}` }]) {
            await a.basket(who, [[product.id, 1]]);
            const [since, shelf] = [lastOrder(), a.stock(product.id)];
            const answers = await t.together(Array.from({ length: 5 }, () => a.place(who, '', headers)));
            must(`same basket five times${headers['Idempotency-Key'] ? ', with a key' : ''}`, market, round, {
                orders: [count('orders', `id>${since} and customer_id=${who.id}`), 1], 'pieces taken': [shelf - a.stock(product.id), 1], 'server errors': noServerError(answers),
            }, answers);
        }
    },
    // The last piece, and eight people who want it.
    last: async (market, round) => {
        const few = await a.goods(market, 'current_stock between 21 and 100', 40);
        const product = few[(round * 3) % few.length];
        const [first, ...others] = await a.customers(market, 9, 3);
        await a.basket(first, [[product.id, 1]]);
        await Promise.all(others.map((who) => a.basket(who, [[product.id, 1]])));
        await a.basket(first, [[product.id, a.stock(product.id) - 1]]);
        await t.together([a.place(first)]);
        const [since, shelf] = [lastOrder(), a.stock(product.id)];
        const answers = await t.together(others.map((who) => a.place(who)));
        must('the last piece and eight buyers', market, round, {
            'on the shelf before': [shelf, 1], orders: [count('orders', `id>${since}`), 1], 'on the shelf after': [a.stock(product.id), 0], 'server errors': noServerError(answers),
        }, answers);
    },
    // Two hands on one shelf: the website and the till of the shop.
    shelf: async (market, round) => {
        const { shop, goods: theirs } = await aShopWith(market, 'current_stock between 21 and 200');
        const product = theirs[(round * 2) % theirs.length];
        const buyers = await a.customers(market, 4, 3);
        await Promise.all(buyers.map((who) => a.basket(who, [[product.id, 1]])));
        await t.together([a.till(shop, { product: product.id, quantity: a.stock(product.id) - 2 })]);
        const [since, shelf] = [lastOrder(), a.stock(product.id)];
        const answers = await t.together([...buyers.map((who) => a.place(who)), ...Array.from({ length: 4 }, () => a.till(shop, { product: product.id }))]);
        must('two pieces, four buyers and four tills', market, round, {
            'on the shelf before': [shelf, 2], sales: [count('orders', `id>${since}`), 2], 'on the shelf after': [a.stock(product.id), 0], 'server errors': noServerError(answers),
        }, answers);
    },
    // One wallet: the app on one device, the app on another and the till of a shop, all at once, with money for one.
    wallet: async (market, round) => {
        const rich = t.rows(`select u.id, substring_index(substring(u.email, 9), '.', 1) number from users u where u.email regexp '^customer[0-9]+\\\\.${market.toLowerCase()}@' and u.is_active=1 and u.wallet_balance > 0 order by u.wallet_balance desc`)[round];
        const who = await a.customer(market, Number(rich.number));
        const before = wallet(who.id);
        const { shop, goods: affordable } = await aShopWith(market, `unit_price < ${before * 0.6} and discount=0 and current_stock > 40`);
        const [product] = affordable.sort((one, other) => other.unit_price - one.unit_price);
        const quantity = Math.floor(before * 0.75 / product.unit_price);
        // A till sells to those who have bought from its shop before.
        await a.basket(who, [[product.id, 1]]);
        await t.together([a.place(who)]);
        await a.basket(who, [[product.id, quantity]]);
        const [since, ledger, shelf] = [lastOrder(), lastWalletRow(), a.stock(product.id)];
        const answers = await t.together([a.placeByWallet(who), a.placeByWallet(who), ...Array.from({ length: 3 }, () => a.till(shop, { product: product.id, quantity, customerId: Number(who.id), payment: 'wallet' }))]);
        must('one wallet, two devices and three tills', market, round, {
            'orders paid from it': [count('orders', `id>${since} and customer_id=${who.id} and payment_status='paid'`), 1], 'pieces taken': [shelf - a.stock(product.id), quantity],
            'balance below nothing': [wallet(who.id) < 0, false], 'balance against its ledger': walletIsItsLedger(who, ledger, before), 'server errors': noServerError(answers),
        }, answers);
    },
    // The same points turned into money six times.
    points: async (market, round) => {
        const [holder] = t.rows(`select id, loyalty_point, substring_index(substring(email, 9), '.', 1) number from users where email regexp '^customer[0-9]+\\\\.${market.toLowerCase()}@' and is_active=1 and loyalty_point >= 12 order by loyalty_point desc limit 1 offset ${round}`);
        if (!holder) { console.log(`      points ${market} #${round}: nobody has any`); return; }
        const who = await a.customer(market, Number(holder.number));
        const point = Math.floor(Number(holder.loyalty_point));
        const [ledger, before] = [lastWalletRow(), wallet(who.id)];
        const answers = await t.together(Array.from({ length: 6 }, () => t.appRequest(market, who.token, 'POST', '/customer/loyalty/loyalty-exchange-currency', { point })));
        must('the same points six times', market, round, {
            credits: [count('wallet_transactions', `id>${ledger} and user_id=${who.id} and transaction_type='loyalty_point'`), 1],
            'points left': [Number(t.one(`select loyalty_point from users where id=${who.id}`)), Number(holder.loyalty_point) - point],
            'balance against its ledger': walletIsItsLedger(who, ledger, before), 'server errors': noServerError(answers),
        }, answers);
    },
    // A coupon that may be used twice by anybody and once by one person: six people on the website, then the tills of a shop. A coupon a counter has granted is kept, and
    // the shop bears it (SellerAppTillCoupon::ofASale): the website is held to the limit, and every use of either is in the ledger.
    coupon: async (market, round) => {
        const { shop, goods: [product] } = await aShopWith(market, 'current_stock > 40');
        const code = `M-RUSH-${market}-${Date.now()}`;
        t.write(`insert into coupons (added_by,title,code,coupon_type,coupon_bearer,seller_id,customer_id,start_date,expire_date,min_purchase,max_discount,discount,discount_type,status,\`limit\`,total_uses_limit,storefront_country,created_at,updated_at)
            values ('seller','Rush','${code}','discount_on_purchase','seller',${shop.id},0,date_sub(now(), interval 2 day),date_add(now(), interval 9 day),0,0,0.5,'amount',1,1,2,'${market}',now(),now())`);
        const people = await a.customers(market, 6, 3);
        await Promise.all(people.map((who) => a.basket(who, [[product.id, 1]])));
        let since = lastOrder();
        const used = () => count('orders', `id>${since} and coupon_code='${code}' and discount_amount>0`);
        let answers = await t.together(people.map((who) => a.place(who, `&coupon_code=${code}`)));
        must('a coupon for two and six buyers', market, round, { 'orders with it': [used(), 2], 'in its ledger': [count('coupon_redemptions', `coupon_code='${code}'`), 2], 'server errors': noServerError(answers) }, answers);

        for (const [name, limits, isOnePerson] of [["one person's own limit, app and tills", `\`limit\`=1, total_uses_limit=null`, true], ['a coupon for two at five tills', `\`limit\`=50, total_uses_limit=2`, false]]) {
            const another = `${code}-${isOnePerson ? 1 : 2}`;
            t.write(`insert into coupons (added_by,title,code,coupon_type,coupon_bearer,seller_id,customer_id,start_date,expire_date,min_purchase,max_discount,discount,discount_type,status,storefront_country,created_at,updated_at)
                values ('seller','Rush','${another}','discount_on_purchase','seller',${shop.id},0,date_sub(now(), interval 2 day),date_add(now(), interval 9 day),0,0,0.5,'amount',1,'${market}',now(),now()); update coupons set ${limits} where code='${another}'`);
            const [one] = await a.customers(market, 1, 12);
            await a.basket(one, [[product.id, 1]]);
            await t.together([a.place(one)]);
            await a.basket(one, [[product.id, 1]]);
            since = lastOrder();
            const sale = () => a.till(shop, { product: product.id, customerId: Number(one.id), coupon: another, couponDiscount: 0.5 });
            answers = await t.together([...(isOnePerson ? [a.place(one, `&coupon_code=${another}`)] : []), ...Array.from({ length: isOnePerson ? 4 : 5 }, sale)]);
            must(name, market, round, {
                'orders with it against its ledger': [count('orders', `id>${since} and coupon_code='${another}' and discount_amount>0`) - count('coupon_redemptions', `coupon_code='${another}'`), 0], 'server errors': noServerError(answers),
            }, answers);
        }
    },
    // One sale of a till that lost its line and sends again.
    till: async (market, round) => {
        const { shop, goods: [product] } = await aShopWith(market, 'current_stock > 40');
        const [since, shelf] = [lastOrder(), a.stock(product.id)];
        const key = `m-till-${market}-${round}-${Date.now()}`;
        const answers = await t.together(Array.from({ length: 6 }, () => a.till(shop, { product: product.id }, { 'Idempotency-Key': key })));
        must('one sale of a till six times', market, round, {
            sales: [count('orders', `id>${since}`), 1], 'pieces taken': [shelf - a.stock(product.id), 1], 'told of one order': [new Set(answers.map(({ said }) => said.order_id)).size, 1], 'server errors': noServerError(answers),
        }, answers);
    },
    // A shop asks for more than half of one of its balances five times, then takes one back twice.
    withdraw: async (market, round) => {
        const shop = await a.seller(market, 1 + (round % 3));
        const page = () => t.together([t.sellerRequest(shop.token, 'GET', '/seller-center/payouts')]).then(([answer]) => answer.said);
        const told = await page();
        const open = (told.accounts || [{ key: null, withdrawable: told.withdrawable }]).filter(({ withdrawable }) => Number(withdrawable) > 5);
        if (!open.length) { console.log(`      withdraw ${market} #${round}: nothing to be paid out`); return; }
        const [{ key, withdrawable }] = open.sort((one, other) => other.withdrawable - one.withdrawable);
        const amount = Number((withdrawable * 0.6).toFixed(a.placesOf(market)));
        const since = Number(t.one('select coalesce(max(id),0) from vendor_payout_requests'));
        const left = async () => { const after = await page(); return Number(after.accounts ? after.accounts.find((one) => one.key === key).withdrawable : after.withdrawable); };
        const answers = await t.together(Array.from({ length: 5 }, () => t.sellerRequest(shop.token, 'POST', '/seller-center/payouts', { amount, account: key })));
        const filed = t.rows(`select id, amount from vendor_payout_requests where id>${since} and seller_id=${shop.id}`);
        must('60% of a balance asked for five times', market, round, { requests: [filed.length, 1], 'left to be paid out': [a.near(await left(), withdrawable - amount, market), true], 'server errors': noServerError(answers) }, answers);
        if (filed.length !== 1) return;
        const backs = await t.together(Array.from({ length: 3 }, () => t.sellerRequest(shop.token, 'POST', `/seller-center/payouts/${filed[0].id}/cancel`)));
        must('a payout taken back three times', market, round, { 'back in the balance': [a.near(await left(), withdrawable, market), true], 'server errors': noServerError(backs) }, backs);
    },
};

module.exports = { cases, must, count, lastOrder, lastWalletRow, noServerError, wallet, walletIsItsLedger };

/** A market converts points once an operator gave it a programme. */
const prepare = () => {
    MARKETS.filter((market) => market !== 'SA').forEach((market) => [['loyalty_point_status', 1], ['loyalty_point_exchange_rate', 10], ['loyalty_point_minimum_point', 10]].forEach(([setting, value]) => t.artisan('gcc:storefront:money', market, setting, String(value))));
};

const record = (before, after, deadlocks) => {
    const script = path.basename(process.argv[1], '.js');
    const { Validation } = require('../../../scripts/validation/lib');
    const results = new Validation(script, { role: 'customer, shop and staff over HTTP', ...(script === 'm-races-payments' ? { mock: true, provider: 'PayTabs' } : {}) });
    for (const key of new Set(rows.map(({ name, market }) => `${market} ${name}`))) {
        const of = rows.filter(({ name, market }) => `${market} ${name}` === key);
        const wrong = of.flatMap((row) => row.wrong);
        const features = [...new Set(of.flatMap((row) => row.asked).map(([method, address]) => results.address(method, address)).filter(Boolean))];
        if (!features.length) { console.log(`not recorded, no address of the inventory: ${key}`); continue; }
        results[wrong.length ? 'failed' : 'passed'](features, of[0].name, {
            market: of[0].market, evidence: `tests/Browser/validation/${script}.js on MariaDB`,
            actual: `${of.length} rounds. ${wrong.length ? `Wrong: ${wrong.join('; ')}` : `True each time: ${of[0].checks.join(', ')}`}. Answers of the first: ${of[0].answered.slice(0, 260)}. Reconciliation ${before} before, ${after} after; ${deadlocks} deadlocks`,
        });
    }
};
const run = async (all, close = () => {}) => {
    prepare();
    const before = t.differences();
    const errorsBefore = deadlocksAnswered();
    for (const name of asked.length ? asked : Object.keys(all)) {
        for (const market of MARKETS) for (let round = 0; round < ROUNDS; round++) await all[name](market, round).catch((failed) => { faults++; console.log(`BROKE ${name} ${market} #${round}: ${failed.stack.slice(0, 300)}`); });
    }
    close();
    const after = t.differences();
    console.log(`\n${rows.length} rounds, ${rows.reduce((sum, row) => sum + row.checks.length, 0)} checks, ${faults} wrong. Reconciliation: ${before} differences before, ${after} after. Deadlocks and lock waits the shop gave up on: ${deadlocksAnswered() - errorsBefore}`);
    if (process.argv.includes('--record')) record(before, after, deadlocksAnswered() - errorsBefore);
    fs.writeFileSync(path.join(t.HOME, 'shots', `m-races-${Date.now()}.json`), JSON.stringify({ rows, before, after }));
    process.exit(faults || after ? 1 : 0);
};
/** Those written in the log of the shop: what a retry took care of is not among them. */
const deadlocksAnswered = () => fs.readdirSync(path.join(t.HOME, 'storage/logs')).filter((name) => name.startsWith('laravel'))
    .reduce((sum, name) => sum + (fs.readFileSync(path.join(t.HOME, 'storage/logs', name), 'utf8').match(/^\[.*(1213 Deadlock|1205 Lock wait)/gm) || []).length, 0);

if (require.main === module) run(cases);
else module.exports.run = run;
