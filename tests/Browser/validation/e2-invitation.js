// One customer invites another: the newcomer's first order is cheaper, the one who invited gets the reward in the purse of that shop, once, when it is delivered. The owner switches the
// programme on for this and every setting is put back at the end.
//
//   w js e2-invitation.js [KW SA …] [--record]
const { ALONE, BASE, PASSWORD, launch, signIn, visitor, shot, rows, judge } = require('./lib');
const S = require('./shopper');

const markets = process.argv.slice(2).filter((said) => S.OF[said]);
const REWARD = 5;
const SHARE = 10;

(async () => {
    const browser = await launch();
    const owner = await signIn(browser, 'owner');
    const SETTINGS = `${BASE}/admin/business-settings/customer-settings`;
    const kept = () => rows("select type, value from business_settings where type like 'ref_earning%' or type like 'wallet_%' or type like 'loyalty_point%' or type in ('add_funds_to_wallet', 'minimum_add_fund_amount', 'maximum_add_fund_amount') order by type");
    const before = kept();
    const send = async (changes) => {
        const answer = await owner.goto(SETTINGS, { waitUntil: 'domcontentloaded' });
        if (answer.status() !== 200) throw new Error(`the settings of the customers answer ${answer.status()}`);

        return owner.evaluate(async (what) => {
            const form = document.querySelector('#update-settings');
            const data = new FormData(form);
            for (const [name, value] of Object.entries(what)) value === null ? data.delete(name) : data.set(name, value);
            const answered = await fetch(form.action, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: data });

            return answered.status;
        }, changes);
    };
    const all = [];
    try {
        const on = await send({ ref_earning_status: 1, ref_earning_exchange_rate: REWARD, ref_earning_discount_status: 1, discount_amount: SHARE, discount_type: 'percentage', validity: 7, validity_type: 'day' });
        for (const market of markets.length ? markets : [ALONE ?? 'KW']) {
            const { check, faults, count } = judge('e2-invitation', { market });
            const of = S.OF[market];
            const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
            check('the owner: the programme is switched on', [['POST', '/admin/business-settings/customer-settings']], [true, 1], [on < 400, (await S.ask(market, 'GET', '/config')).said.ref_earning_status * 1]);
            const [host] = rows(`select id, email from users where email like 'customer%.${market.toLowerCase()}@world.test' and is_active = 1 order by id desc limit 1`);
            const purse = () => coins(ALONE ? S.walletOf(market, host.id) : rows(`select balance from customer_market_wallet_accounts where market = '${market}' and customer_id = ${host.id}`)[0]?.balance ?? 0);

            const site = await S.signInOnTheSite(await visitor(browser), market, { email: host.email });
            const answer = await S.open(site, `${S.shopOf(market)}/refer-earn`);
            const { referral_code: code } = rows(`select referral_code from users where id = ${host.id}`)[0];
            check('the website: the page of the invitation shows the code of this customer', [['GET', '/refer-earn']], [200, true], [answer.status(), (await site.content()).includes(code)], { evidence: await shot(site, `e2-invitation-${market}`) });
            await site.context().close();

            const number = Date.now() % 1000000;
            const newcomer = { ...(ALONE ? { f_name: S.PEOPLE.newcomer[0], l_name: S.PEOPLE.newcomer[1] } : { f_name: 'Invented', l_name: 'Guest' }), email: `invited${number}.${market.toLowerCase()}@world.test`, phone: `+${S.OF[market].dial}${S.phoneOf(market, number)}`, password: PASSWORD, referral_code: code };
            const made = await S.ask(market, 'POST', '/auth/register', newcomer);
            const [account] = rows(`select id, referred_by from users where email = '${newcomer.email}'`);
            check('the app: the one who signs up with the code is known as invited', [['POST', '/api/v1/auth/register']], [200, host.id], [made.status, account?.referred_by], { note: S.words(made) });
            const token = made.said.token ?? (await S.ask(market, 'POST', '/auth/login', { email_or_phone: newcomer.email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;

            const place = async () => {
                const [home] = rows(`select address, city, zip from shipping_addresses where country = '${of.country}' and is_guest = 0 order by id limit 1`);
                if (!((await S.ask(market, 'GET', '/customer/address/list', null, token)).said ?? []).length) {
                    const added = await S.ask(market, 'POST', '/customer/address/add', { contact_person_name: ALONE ? S.PEOPLE.newcomer.join(' ') : 'Invented Guest', address_type: 'home', address: home.address, city: home.city, zip: home.zip, country: of.country, phone: newcomer.phone, latitude: '25.1', longitude: '48.1', is_billing: 0 }, token);
                    if (added.status !== 200) return { answer: `the address: ${JSON.stringify(added.said).slice(0, 300)}` };
                }
                const quoted = await S.fill(market, token);
                const off = (await S.ask(market, 'POST', '/cart/get-referral-discount-redeem', {}, token)).said;
                const basket = (await S.ask(market, 'GET', '/cart', null, token)).said;
                if (!quoted.address) return { answer: `${quoted.step}: ${quoted.answer}` };
                const placed = await S.ask(market, 'GET', `/customer/order/place?address_id=${quoted.address.id}&billing_address_id=${quoted.address.id}`, null, token);

                return { id: placed.said.order_ids?.[0], answer: S.words(placed), off, goods: basket.reduce((sum, line) => sum + (line.price - line.discount) * line.quantity, 0) };
            };
            const first = await place();
            const order = first.id ? rows(`select * from orders where id = ${first.id}`)[0] : {};
            const quoted = Number(first.off?.amount ?? 0);
            check(`the app: ${SHARE} of a hundred are off the first order, as was said`, [['POST', '/api/v1/cart/get-referral-discount-redeem'], ['GET', '/api/v1/customer/order/place']], [coins(first.goods * SHARE / 100), coins(first.goods * SHARE / 100)], [coins(quoted), coins(order.refer_and_earn_discount)], { note: `${first.answer} ${JSON.stringify(first.off ?? {})}` });

            if (!first.id) { all.push({ market, checks: count(), faults: faults().length }); continue; }
            const stood = purse();
            const desk = await signIn(browser, `staff2.${market.toLowerCase()}`);
            const move = (id, status) => S.askPanel(desk, `${BASE}/admin/orders/status`, { id, order_status: status });
            const arrives = async (id) => {
                for (const status of ['confirmed', 'processing', 'out_for_delivery']) await move(id, status);
                await S.askPanel(desk, `${BASE}/admin/orders/payment-status`, { id, payment_status: 'paid' });

                return (await move(id, 'delivered')).said;
            };
            const said = await arrives(first.id);
            check('the desk: the first order arrives and the purse of the one who invited grows by the reward', [['POST', '/admin/orders/status']], ['delivered', coins(stood + REWARD)], [rows(`select order_status from orders where id = ${first.id}`)[0]?.order_status, purse()], { note: JSON.stringify(said).slice(0, 200) });
            const elsewhere = rows(`select market, balance from customer_market_wallet_accounts where customer_id = ${host.id} and market <> '${market}' and updated_at > date_sub(utc_timestamp(), interval 1 minute) and balance > 0`);
            check('the purses of the other shops do not move', [['POST', '/admin/orders/status']], [], elsewhere);

            const second = await place();
            await arrives(second.id);
            const next = second.id ? rows(`select * from orders where id = ${second.id}`)[0] : {};
            check('a second order is at the full price and pays no second reward', [['GET', '/api/v1/customer/order/place'], ['POST', '/admin/orders/status']], ['delivered', 0, coins(stood + REWARD)], [next.order_status, coins(next.refer_and_earn_discount), purse()], { note: second.answer });
            await desk.context().close();
            all.push({ market, checks: count(), faults: faults().length });
        }
    } finally {
        const was = Object.fromEntries(before.map(({ type, value }) => [type, value]));
        const share = JSON.parse(was.ref_earning_customer ?? '{}');
        await send({ ref_earning_status: Number(was.ref_earning_status ?? 0) || null, ref_earning_exchange_rate: was.ref_earning_exchange_rate ?? 0, ref_earning_discount_status: Number(share.ref_earning_discount_status ?? 0) || null });
        const changed = kept().filter(({ type, value }) => was[type] !== undefined && was[type] !== value);
        console.log(`      the settings are back; what still differs: ${JSON.stringify(changed)}`);
    }
    console.table(all);
    await browser.close();
    process.exit(all.some(({ faults }) => faults) || !all.length ? 1 : 0);
})();
