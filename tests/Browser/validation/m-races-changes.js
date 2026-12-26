// What changes under the hand of a customer who pays, and two hands on one order: `w js m-races-changes.js [CASE,CASE] [--markets=KW,AE] [--rounds=4]`.
const a = require('./m-actors');
const t = require('./m-together');
const { must, count, lastOrder, lastWalletRow, noServerError, wallet, walletIsItsLedger, run } = require('./m-races');

const later = (ms, act) => new Promise((resolve) => setTimeout(() => resolve(act()), ms));
const moments = [60, 180, 320, 480, 650, 900];
let turn = 0;
const aBuyer = async (market) => (await a.customers(market, 1, 40 + (turn++ % 20)))[0];
let head;
const desk = async () => (head ||= await a.panel());
const status = (id) => t.one(`select order_status from orders where id=${id}`);
const homeOf = (seller) => { const [, number, home] = t.one(`select email from sellers where id=${seller}`).match(/^seller(\d+)\.(\w+)@/); return a.seller(home.toUpperCase(), Number(number)); };

/** One wallet order while `change` happens in the middle of it. What left the wallet is what the order says. */
const paidFromTheWalletWhile = async (name, market, round, { change, back, extra = '' }) => {
    const [product] = await a.goods(market, "discount=0 and current_stock > 40 and unit_price < 60", 30);
    const who = await aBuyer(market);
    if (wallet(who.id) < product.unit_price * 3 + 60) await t.together([(await desk()).form('/admin/customer/wallet/add-fund', { customer_id: who.id, amount: 400, reference: 'For the races', market })]);
    await a.basket(who, [[product.id, 2]]);
    const [since, ledger, before] = [lastOrder(), lastWalletRow(), wallet(who.id)];
    const answers = (await Promise.all([t.together([a.placeByWallet(who, extra)]), later(moments[round % moments.length], () => change(product))]))[0];
    back(product);
    const total = Number(t.one(`select coalesce(sum(order_amount),0) from orders where id>${since} and customer_id=${who.id}`));
    must(name, market, round, {
        'left the wallet against the order': [a.near(before - wallet(who.id), total, market), true], 'balance against its ledger': walletIsItsLedger(who, ledger, before), 'server errors': noServerError(answers),
    }, answers);
};

/** A cash order that waits for its shop. */
const aWaitingOrder = async (market) => {
    const [product] = await a.goods(market, "added_by='seller' and current_stock > 40");
    const who = await aBuyer(market);
    await a.basket(who, [[product.id, 1]]);
    const since = lastOrder();
    const shelf = a.stock(product.id);
    await t.together([a.place(who)]);
    const id = t.one(`select id from orders where id>${since} and customer_id=${who.id}`);

    return { id, who, product, shelf, shop: await homeOf(t.one(`select seller_id from orders where id=${id}`)) };
};
const byItsCustomer = (order) => t.appRequest(order.who.market, order.who.token, 'GET', `/order/cancel-order?order_id=${order.id}`);
const byItsShop = (order, word) => t.sellerRequest(order.shop.token, 'PUT', `/orders/order-detail-status/${order.id}`, { order_status: word, reason: 'Test' });

const cases = {
    price: (market, round) => paidFromTheWalletWhile('the price changes while a wallet pays', market, round, {
        change: (product) => t.write(`update products set unit_price=unit_price*1.25 where id=${product.id}`), back: (product) => t.write(`update products set unit_price=${product.unit_price} where id=${product.id}`),
    }),
    coupon: async (market, round) => {
        const code = `M-OFF-${market}-${Date.now()}`;
        t.write(`insert into coupons (added_by,title,code,coupon_type,coupon_bearer,seller_id,customer_id,start_date,expire_date,min_purchase,max_discount,discount,discount_type,status,\`limit\`,storefront_country,created_at,updated_at)
            values ('admin','Off','${code}','discount_on_purchase','inhouse',0,0,date_sub(now(), interval 2 day),date_add(now(), interval 9 day),0,0,1,'amount',1,9,'${market}',now(),now())`);
        await paidFromTheWalletWhile('a coupon is switched off while a wallet pays', market, round, { extra: `&coupon_code=${code}`, change: () => t.write(`update coupons set status=0 where code='${code}'`), back: () => {} });
    },
    // Its customer and its shop cancel, and the platform too.
    cancel: async (market, round) => {
        const order = await aWaitingOrder(market);
        const answers = await t.together([byItsCustomer(order), byItsCustomer(order), byItsShop(order, 'canceled'), (await desk()).form('/admin/orders/status', { id: order.id, order_status: 'canceled', reason: 'Test' })]);
        must('cancelled by its customer, its shop and the platform', market, round, {
            status: [status(order.id), 'canceled'], 'pieces back on the shelf': [order.shelf - a.stock(order.product.id), 0], 'server errors': noServerError(answers),
        }, answers);
    },
    // Its shop takes it up while its customer cancels: the goods are held exactly while the order lives.
    confirm: async (market, round) => {
        const order = await aWaitingOrder(market);
        const answers = await t.together([byItsCustomer(order), byItsShop(order, 'confirmed')]);
        const now = status(order.id);
        must('confirmed by its shop and cancelled by its customer', market, round, {
            'one of the two words': [['confirmed', 'canceled'].includes(now), true], 'pieces off the shelf': [order.shelf - a.stock(order.product.id), now === 'canceled' ? 0 : 1], 'server errors': noServerError(answers),
        }, answers);
    },
    // The shop counts its shelf while six people buy.
    count: async (market, round) => {
        const [product] = await a.goods(market, "added_by='seller' and current_stock > 40 and (variation is null or variation='[]')");
        const shop = await homeOf(t.one(`select user_id from products where id=${product.id}`));
        const people = await a.customers(market, 6, 3);
        await Promise.all(people.map((who) => a.basket(who, [[product.id, 1]])));
        const since = lastOrder();
        const answers = await t.together([...people.map((who) => a.place(who)), { ...t.sellerRequest(shop.token, 'PUT', '/products/quantity-update', { product_id: product.id, current_stock: 30, variation: [] }), after: moments[round % moments.length] }]);
        const sold = count('orders', `id>${since}`);
        const left = a.stock(product.id);
        t.write(`update products set current_stock=100 where id=${product.id}`);
        must('the shelf is counted while six people buy', market, round, {
            sold: [sold, 6], 'left on the shelf': [left, (is) => is >= 30 - sold && is <= 30], 'server errors': noServerError(answers),
        }, answers);
    },
};

run(cases);
