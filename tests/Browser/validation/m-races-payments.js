// A payment that comes back twice, late, out of order, after a cancellation, or for a basket that changed on the way: `w js m-races-payments.js [CASE,CASE] [--markets=KW,AE] [--rounds=2]`.
// The provider is m-provider.js, a stand-in on 127.0.0.1. Nothing here says anything about PayTabs itself.
const a = require('./m-actors');
const provider = require('./m-provider');
const t = require('./m-together');
const { must, count, lastOrder, lastWalletRow, noServerError, wallet, walletIsItsLedger, run } = require('./m-races');

const ordersOf = (payment) => t.rows(`select id, order_status, payment_status, order_amount from orders where transaction_ref='${payment.reference}'`);
const isPaid = (payment) => Number(t.one(`select is_paid from payment_requests where id='${payment.id}'`));
const asPaid = (payment, market) => [a.near(ordersOf(payment).reduce((sum, { order_amount }) => sum + Number(order_amount), 0), payment.amount, market), true];
let turn = 20;
const aPayer = async (market, more = '', number = null) => {
    const who = number ? await a.customer(market, Number(number)) : (await a.customers(market, 1, (turn = 20 + ((turn - 19) % 15))))[0];
    const [product] = await a.goods(market, `current_stock > 40${more}`);
    await a.basket(who, [[product.id, 1]]);

    return { who, product, shelf: a.stock(product.id) };
};
const begun = (payment) => { if (!payment.reference) throw new Error(`no payment was begun: ${JSON.stringify(payment.begun).slice(0, 250)}`); return payment; };

const cases = {
    twice: async (market, round) => {
        provider.behave('takes');
        const { who, product, shelf } = await aPayer(market);
        const payment = begun(await provider.start(who));
        const answers = await t.together([provider.form(payment), provider.form(payment), provider.notification(payment), provider.notification(payment), provider.notification(payment)]);
        const late = await t.together([provider.form(payment), provider.notification(payment)]);
        must('a payment told of five times at once and twice later', market, round, {
            orders: [ordersOf(payment).length, 1], paid: [isPaid(payment), 1], 'order against what was taken': asPaid(payment, market), 'pieces taken': [shelf - a.stock(product.id), 1], 'server errors': noServerError([...answers, ...late]),
        }, [...answers, ...late]);
    },
    // The provider says "waiting", then "refused" for a first card, then "taken"; then an old "refused" arrives.
    order: async (market, round) => {
        const { who, product, shelf } = await aPayer(market);
        provider.behave('takes');
        const payment = begun(await provider.start(who));
        const answers = [];
        for (const [word, message] of [['waits', provider.notification], ['refuses', provider.form], ['takes', provider.notification], ['refuses', provider.form], ['refuses', provider.notification]]) {
            provider.behave(word);
            answers.push(...await t.together([message(payment, word === 'takes' ? 'A' : 'D')]));
        }
        provider.behave('takes');
        must('waiting, refused, taken, and refused once more', market, round, {
            orders: [ordersOf(payment).length, 1], paid: [isPaid(payment), 1], 'order against what was taken': asPaid(payment, market), 'pieces taken': [shelf - a.stock(product.id), 1], 'told to ask again while nothing is known': [answers[0].status, 503], 'server errors': noServerError(answers.slice(1)),
        }, answers);
    },
    // The shop cancels the order, and the provider tells of the payment again.
    cancelled: async (market, round) => {
        provider.behave('takes');
        const { who, product, shelf } = await aPayer(market);
        const payment = begun(await provider.start(who));
        await t.together([provider.form(payment)]);
        const [order] = ordersOf(payment);
        const desk = await a.panel();
        const [ledger, before] = [lastWalletRow(), wallet(who.id)];
        const cancelled = await t.together(Array.from({ length: 2 }, () => desk.form('/admin/orders/status', { id: order.id, order_status: 'canceled', reason: 'Asked for by telephone' })));
        const answers = await t.together([provider.form(payment), provider.notification(payment), provider.notification(payment)]);
        must('told of again after the order was cancelled', market, round, {
            orders: [ordersOf(payment).length, 1], status: [ordersOf(payment)[0].order_status, 'canceled'], 'pieces taken': [shelf - a.stock(product.id), 0],
            'balance against its ledger': walletIsItsLedger(who, ledger, before), 'given back at most once': [count('wallet_transactions', `id>${ledger} and user_id=${who.id} and credit>0`), (is) => is <= 1], 'server errors': noServerError([...cancelled, ...answers]),
        }, [...cancelled, ...answers]);
    },
    // A price that rises, a coupon that is switched off and a market that is paused while the customer stands at the provider.
    changed: async (market, round) => {
        provider.behave('takes');
        const { who, product } = await aPayer(market);
        const payment = begun(await provider.start(who));
        const price = t.one(`select unit_price from products where id=${product.id}`);
        t.write(`update products set unit_price=unit_price*1.5 where id=${product.id}`);
        t.artisan('cache:clear');
        const answers = await t.together([provider.form(payment), provider.notification(payment)]);
        t.write(`update products set unit_price=${price} where id=${product.id}`);
        t.artisan('cache:clear');
        must('the price rose while the customer paid', market, round, {
            // The order takes the price of the moment it is written and is marked paid. Nothing refuses it (WhatWasPaidMatchesTheOrder); the shop's own reconciliation names it.
            orders: [ordersOf(payment).length, 1], 'named by orders:reconcile': [/captured amount is not what its orders cost/.test(t.artisan('orders:reconcile')), true], 'server errors': noServerError(answers),
        }, answers);
    },
    paused: async (market, round) => {
        provider.behave('takes');
        const { who } = await aPayer(market);
        const payment = begun(await provider.start(who));
        t.artisan('gcc:storefront:state', market, 'pause', '--by=A tester', '--reason=Test', '--mode=browse_only');
        const state = t.one(`select value from business_settings where type='storefront_lifecycle_${market.toLowerCase()}'`);
        const since = lastOrder();
        const [refused] = await t.together([a.place(who)]);
        const answers = await t.together([provider.form(payment), provider.notification(payment)]);
        t.artisan('gcc:storefront:state', market, 'resume', '--by=A tester', '--reason=Test');
        must('the market was paused while the customer paid', market, round, {
            paused: [/paused/.test(state || ''), true], 'a new cash order': [refused.status >= 400, true], orders: [ordersOf(payment).length, 1], 'orders in all': [count('orders', `id>${since} and customer_id=${who.id}`), 1],
            'order against what was taken': asPaid(payment, market), 'server errors': noServerError(answers),
        }, [refused, ...answers]);
    },
    // The same basket ordered for cash in a second window while the first stands at the provider.
    both: async (market, round) => {
        provider.behave('takes');
        const { who, product, shelf } = await aPayer(market);
        const payment = begun(await provider.start(who));
        const since = lastOrder();
        const answers = await t.together([a.place(who), provider.form(payment), provider.notification(payment)]);
        const orders = count('orders', `id>${since} and customer_id=${who.id}`);
        must('paid, and ordered for cash in the same moment', market, round, { orders: [orders, 1], 'pieces taken': [shelf - a.stock(product.id), orders], paid: [isPaid(payment), 1], 'server errors': noServerError(answers) }, answers);
        if (!ordersOf(payment).length) console.log(`      ${market} #${round}: the money was taken and the basket went to the cash order; the shop's log says so`);
    },
    // The first order of a customer who was invited by a friend, 10% off, paid by card and then, for another customer, from the wallet.
    invited: async (market, round) => {
        provider.behave('takes');
        const news = t.rows(`select substring_index(substring(email, 9), '.', 1) number from users u where email like 'customer%.${market.toLowerCase()}@%' and is_active=1 and exists (select 1 from shipping_addresses s where s.customer_id=u.id and s.is_guest=0)
            and not exists (select 1 from orders o where o.customer_id=u.id and o.is_guest=0 and o.order_status='delivered') limit 2`);
        if (news.length < 2) { console.log(`      invited ${market}: too few customers without a delivered order`); return; }
        for (const way of ['card', 'wallet']) {
            const { who, product } = await aPayer(market, ' and discount=0', news.pop().number);
            t.write(`delete from referral_customers where user_id=${who.id}; insert into referral_customers (user_id, refer_by, customer_discount_amount, customer_discount_amount_type, customer_discount_validity, customer_discount_validity_type, created_at, updated_at)
                values (${who.id}, 1, 10, 'percentage', 30, 'day', now(), now())`);
            const [since, ledger, before] = [lastOrder(), lastWalletRow(), wallet(who.id)];
            let paid; let answers;
            if (way === 'card') {
                const payment = begun(await provider.start(who));
                answers = await t.together([provider.form(payment), provider.notification(payment)]);
                paid = payment.amount;
            } else {
                await t.together([(await a.panel()).form('/admin/customer/wallet/add-fund', { customer_id: who.id, amount: Math.ceil(product.unit_price * 3 + 100), reference: 'For the races', market })]);
                const filled = wallet(who.id);
                answers = await t.together([a.placeByWallet(who)]);
                paid = filled - wallet(who.id);
            }
            const [order] = t.rows(`select order_amount, refer_and_earn_discount from orders where id>${since} and customer_id=${who.id}`);
            must(`an invited customer pays by ${way}`, market, round, {
                'was given the discount': [Number(order?.refer_and_earn_discount) > 0, true], [`paid (${paid}) against the order (${Number(order?.order_amount)})`]: [a.near(paid, Number(order?.order_amount), market), true],
                'balance against its ledger': walletIsItsLedger(who, ledger, before), 'server errors': noServerError(answers),
            }, answers);
        }
    },
    // Money put into the wallet, told of four times.
    topup: async (market, round) => {
        provider.behave('takes');
        const [who] = await a.customers(market, 1, (turn = 20 + ((turn - 19) % 15)));
        if (market !== 'SA') [['minimum', 1], ['maximum', 1000]].forEach(([end, amount]) => t.artisan('gcc:storefront:money', market, `${end}_add_fund_amount`, String(amount)));
        const payment = begun(await provider.start(who, { amount: 12.5 }, '/add-to-fund'));
        const [ledger, before] = [lastWalletRow(), wallet(who.id)];
        const answers = await t.together([provider.form(payment), provider.form(payment), provider.notification(payment), provider.notification(payment)]);
        must('money for the wallet told of four times', market, round, {
            credits: [count('wallet_transactions', `id>${ledger} and user_id=${who.id} and transaction_type='add_fund'`), 1], 'balance against its ledger': walletIsItsLedger(who, ledger, before), 'server errors': noServerError(answers),
        }, answers);
    },
};

provider.open().then(() => run(cases, provider.close));
