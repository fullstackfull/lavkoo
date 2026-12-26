// One refund asked for, approved and paid by more than one hand at one moment, over HTTP on MariaDB: `w js m-races-refunds.js [CASE,CASE] [--markets=KW,AE] [--rounds=3]`.
const a = require('./m-actors');
const t = require('./m-together');
const { must, count, lastWalletRow, noServerError, wallet, walletIsItsLedger, run } = require('./m-races');

const lower = (market) => market.toLowerCase();
let head;
const desk = async () => (head ||= await a.panel());

/** A delivered line of a customer of the test world for which no refund was asked, with who bought it. */
const aLineToGiveBack = async (market, soldBy = "o.seller_is='seller'") => {
    for (const line of t.rows(`select d.id, d.order_id, d.seller_id, o.customer_id, substring_index(substring(u.email, 9), '.', 1) number from order_details d join orders o on o.id=d.order_id join users u on u.id=o.customer_id join sellers s on s.id=d.seller_id and s.status='approved'
        where o.storefront_country='${market}' and o.order_status='delivered' and o.is_guest=0 and o.order_type='default_type' and d.delivery_status='delivered' and d.refund_request=0 and ${soldBy} and u.email like 'customer%.${lower(market)}@%' and o.payment_status='paid'
        and u.loyalty_point > 12 order by o.id desc limit 10`)) {
        const who = await a.customer(market, Number(line.number)).catch(() => null);
        if (who) return { ...line, who };
    }
    throw new Error(`no line to give back in ${market}`);
};
const ask = (line) => t.appRequest(line.who.market, line.who.token, 'POST', '/customer/order/refund-store', { order_details_id: line.id, amount: 1, refund_reason: 'It does not fit' });
const decide = async (id, status, more = {}) => (await desk()).form('/admin/refund-section/refund/refund-status-update', { id, refund_status: status, approved_note: 'Agreed', rejected_note: 'Not agreed', ...(status === 'refunded' ? { payment_method: 'customer_wallet', payment_info: 'To the wallet' } : {}), ...more });

const cases = {
    // The customer presses "ask for a refund" four times.
    ask: async (market, round) => {
        const line = await aLineToGiveBack(market);
        const answers = await t.together(Array.from({ length: 4 }, () => ask(line)));
        must('one refund asked for four times', market, round, { requests: [count('refund_requests', `order_details_id=${line.id}`), 1], 'server errors': noServerError(answers) }, answers);
    },
    // Two operators pay it, and a third presses twice.
    pay: async (market, round) => {
        const line = await aLineToGiveBack(market);
        await t.together([ask(line)]);
        const id = t.one(`select id from refund_requests where order_details_id=${line.id}`);
        await t.together([await decide(id, 'approved')]);
        const [ledger, before] = [lastWalletRow(), wallet(line.who.id)];
        const answers = await t.together(await Promise.all(Array.from({ length: 4 }, () => decide(id, 'refunded'))));
        must('one refund paid by four hands', market, round, {
            'credits of the wallet': [count('wallet_transactions', `id>${ledger} and user_id=${line.who.id} and credit>0`), 1], status: [t.one(`select status from refund_requests where id=${id}`), 'refunded'],
            'balance against its ledger': walletIsItsLedger(line.who, ledger, before), 'server errors': noServerError(answers),
        }, answers);
    },
    // One pays it while others approve and refuse it. Whoever is late finds it paid.
    decide: async (market, round) => {
        const line = await aLineToGiveBack(market);
        const [, number, home] = t.one(`select email from sellers where id=${line.seller_id}`).match(/^seller(\d+)\.(\w+)@/);
        const shop = await a.seller(home.toUpperCase(), Number(number));
        await t.together([ask(line)]);
        const id = t.one(`select id from refund_requests where order_details_id=${line.id}`);
        const [ledger, before] = [lastWalletRow(), wallet(line.who.id)];
        const answers = await t.together([await decide(id, 'refunded'), await decide(id, 'approved'), await decide(id, 'rejected'), t.sellerRequest(shop.token, 'POST', '/refund/refund-status-update', { refund_request_id: Number(id), refund_status: 'approved', note: 'Yes' })]);
        const paid = () => count('wallet_transactions', `id>${ledger} and user_id=${line.who.id} and credit>0`);
        const status = t.one(`select status from refund_requests where id=${id}`);
        const again = status === 'refunded' ? [] : await t.together([await decide(id, 'refunded')]);
        must('one pays a refund, others approve and refuse it', market, round, {
            'credits of the wallet, also after paying what is still open': [paid(), 1], 'a paid request that says another word': [paid() > 0 && t.one(`select status from refund_requests where id=${id}`) !== 'refunded', false],
            'balance against its ledger': walletIsItsLedger(line.who, ledger, before), 'server errors': noServerError(answers),
        }, [...answers, ...again]);
    },
};

run(cases);
