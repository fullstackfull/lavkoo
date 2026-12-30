// The day of the office: a shop that asks to sell and is let in, the platform's own orders from new to delivered and cancelled, a refund that needs two people, a withdrawal that is turned down, the figures of the reports
// in each money beside the database, what an employee of one country and one desk sees, the audit log, and a market that has orders and is not taken away.
//
//   w js e3-office.js [KW EG ...] [--record]
const { BASE, PASSWORD, launch, visitor, signIn, go, isThere, send, rows, judge } = require('./lib');
const S = require('./shopper');
const { seller, signInToTheApp } = require('./panels');
const { picture } = require('./pictures');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const one = (question) => rows(question)[0];
const DESK = { role: 'platform admin' };
const textOf = async (page) => (await page.locator('body').innerText()).replaceAll('\u00a0', ' ').replace(/\s+/g, ' ');

/** The amounts a report prints on its cards for one money, in the panel's own writing. */
const figuresIn = (words, symbols) => symbols.flatMap((symbol) => [...words.matchAll(new RegExp(`${symbol.replace(/[£$]/g, '\\$&')}\\s?(\\d[\\d,]*\\.\\d+)`, 'g'))].map(([, figure]) => Number(figure.replaceAll(',', ''))));

const theMarket = async (browser, owner, market, desks) => {
    const { check, faults, count } = judge('e3-office', { market, device: 'desktop 1440' });
    const { currency, decimals } = S.OF[market];
    const cc = market.toLowerCase();
    const coins = (amount) => Number((Number(amount ?? 0) + 1e-9).toFixed(decimals));
    const order = (id) => one(`select * from orders where id = ${id}`);
    const post = (page, address, fields) => S.askPanel(page, BASE + address, fields);

    // The platform's own orders.
    const buyer = await S.signIn(market);
    const line = one(`select id, slug from products where added_by = 'admin' and storefront_country = '${market}' and status = 1 and product_type = 'physical' and current_stock > 20 and (variation is null or variation in ('', '[]')) order by id limit 1`);
    const buy = async () => {
        for (const each of (await S.ask(market, 'GET', '/cart', null, buyer)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: each.id }, buyer);
        await S.ask(market, 'POST', '/cart/add', { id: line.id, quantity: 2 }, buyer);
        const [basket] = (await S.ask(market, 'GET', '/cart', null, buyer)).said;
        const way = S.standardOf((await S.ask(market, 'GET', '/shipping-method/by-seller/1/admin', null, buyer)).said);
        if (!basket || !way) return { answer: 'nothing in the basket' };
        await S.ask(market, 'POST', '/shipping-method/choose-for-order', { cart_group_id: basket.cart_group_id, id: way.id }, buyer);
        const [address] = (await S.ask(market, 'GET', '/customer/address/list', null, buyer)).said;
        const placed = await S.ask(market, 'GET', `/customer/order/place?address_id=${address.id}&billing_address_id=${address.id}`, null, buyer);

        return { id: placed.said.order_ids?.[0], answer: S.words(placed) };
    };
    const stock = () => Number(one(`select current_stock from products where id = ${line.id}`).current_stock);
    const shelf = stock();
    const first = await buy();
    if (!check('a customer orders the platform\'s own goods', [['GET', '/api/v1/customer/order/place']], [true, shelf - 2], [Boolean(first.id), stock()], { note: first.answer })) return { market, checks: count(), faults: faults().length };
    await go(owner, `/admin/orders/details/${first.id}`);
    const page = await textOf(owner);
    check('the office: the order is shown with its number, its money and its total', [['GET', '/admin/orders/details/1']], [true, true], [page.includes(String(first.id)), S.amounts(page).includes(coins(order(first.id).order_amount))], { ...DESK, note: `${order(first.id).order_amount} ${page.slice(500, 1700)}` });
    const steps = [];
    for (const status of ['confirmed', 'processing', 'out_for_delivery']) steps.push((await post(owner, '/admin/orders/status', { id: first.id, order_status: status })).status, order(first.id).order_status);
    await post(owner, '/admin/orders/payment-status', { id: first.id, payment_status: 'paid' });
    const delivered = await post(owner, '/admin/orders/status', { id: first.id, order_status: 'delivered' });
    check('the office: the order goes from new to delivered and is paid', [['POST', '/admin/orders/status'], ['POST', '/admin/orders/payment-status']], [200, 'confirmed', 200, 'processing', 200, 'out_for_delivery', 'delivered', 'paid'], [...steps, order(first.id).order_status, order(first.id).payment_status], { ...DESK, note: JSON.stringify(delivered.said).slice(0, 300) });
    const booked = one(`select count(*) n, max(currency_code) c, max(order_amount) a from order_transactions where order_id = ${first.id}`);
    check('the office: it is one line of the books in its money', [['POST', '/admin/orders/status']], [1, currency, coins(order(first.id).order_amount)], [Number(booked.n), booked.c, coins(booked.a)], { ...DESK, note: JSON.stringify([booked, order(first.id).shipping_cost, order(first.id).total_tax_amount]) });
    const second = await buy();
    const during = stock();
    const cancelled = await post(owner, '/admin/orders/status', { id: second.id, order_status: 'canceled' });
    check('the office: a cancelled order gives its goods back', [['POST', '/admin/orders/status']], [shelf - 4, 'canceled', shelf - 2], [during, order(second.id)?.order_status, stock()], { ...DESK, note: JSON.stringify([second.answer, cancelled.said]).slice(0, 300) });

    // A refund that two people agree to. The amount from which it is asked was set on the page of the operating rules.
    const bought = one(`select id, price from order_details where order_id = ${first.id}`);
    await S.ask(market, 'POST', '/customer/order/refund-store', { order_details_id: bought.id, amount: bought.price, refund_reason: 'The invented goods arrived broken' }, buyer);
    const request = () => one(`select * from refund_requests where order_id = ${first.id}`);
    if (check('the customer app: the goods are asked back', [['POST', '/api/v1/customer/order/refund-store']], true, Boolean(request()))) {
        const giveBack = (note) => post(owner, '/admin/refund-section/refund/refund-status-update', { id: request().id, refund_status: 'refunded', payment_method: 'cash', payment_info: 'Paid by hand in the test world', customer_id: request().customer_id, approval_reason: note, step_up_password: PASSWORD });
        await post(owner, '/admin/refund-section/refund/refund-status-update', { id: request().id, refund_status: 'approved', approved_note: 'It may come back', step_up_password: PASSWORD });
        const waits = await giveBack('Broken on the way');
        const asked = one(`select id, reference, status, amount, currency, country, requested_by from approval_requests where workflow = 'panel_refund' order by id desc limit 1`);
        check('two people: one person alone gives no money back', [['POST', '/admin/refund-section/refund/refund-status-update']], ['approved', 'pending', currency, market], [request().status, asked?.status, asked?.currency, asked?.country], { ...DESK, note: JSON.stringify([waits.said, asked]).slice(0, 500) });
        await post(owner, `/admin/marketplace/approvals/${asked?.id}/approve`, { note: 'I agree with myself' });
        const alone = one(`select status from approval_requests where id = ${asked?.id ?? 0}`)?.status;
        const next = market === 'SA' ? 'ae' : 'sa';
        const stranger = await signIn(browser, `staff1.${next}`);
        await go(stranger, '/admin/marketplace/approvals');
        const isSeen = (await textOf(stranger)).includes(asked?.reference ?? 'nothing');
        await post(stranger, `/admin/marketplace/approvals/${asked?.id}/approve`, {});
        const abroad = one(`select status from approval_requests where id = ${asked?.id ?? 0}`)?.status;
        await stranger.context().close();
        const colleague = await signIn(browser, `staff1.${cc}`);
        await go(colleague, '/admin/marketplace/approvals');
        const isOffered = (await textOf(colleague)).includes(asked?.reference ?? 'nothing');
        await post(colleague, `/admin/marketplace/approvals/${asked?.id}/approve`, { note: 'Seen and agreed' });
        await colleague.context().close();
        const agreed = one(`select status from approval_requests where id = ${asked?.id ?? 0}`)?.status;
        const given = await giveBack('Broken on the way');
        const again = await giveBack('Broken on the way');
        const back = one(`select count(*) n, max(amount) a, max(currency_code) c from refund_transactions where refund_id = ${request().id}`);
        check('two people: neither the asker nor somebody of another country agrees, a colleague does, and the money goes once', [['POST', '/admin/marketplace/approvals/1/approve'], ['GET', '/admin/marketplace/approvals']], ['pending', false, 'pending', true, 'approved', 'refunded', 1, currency], [alone, isSeen, abroad, isOffered, agreed, request().status, Number(back.n), back.c],
            { ...DESK, note: JSON.stringify([given.said, again.said, back]).slice(0, 500) });
    }

    // A withdrawal that is turned down.
    const email = `seller2.${cc}@world.test`;
    const { token } = await signInToTheApp(email);
    const app = (method, address, body) => seller({ token, market }, method, address, body);
    const account = async () => { const { said } = await app('GET', '/seller-center/payouts'); return { ...(said.balances ?? said.balances_by_currency?.find(({ currency_code: code }) => code === currency)), key: said.accounts?.find((each) => each.currency === currency)?.key }; };
    const held = await account();
    const wanted = coins(Number(held.withdrawable) / 4);
    if (wanted > 0) {
        const sent = await app('POST', '/seller-center/payouts', { amount: wanted, method: 'bank_transfer', ...(held.key ? { account: held.key } : {}) });
        const payout = one(`select p.* from vendor_payout_requests p join sellers s on s.id = p.seller_id where s.email = '${email}' order by p.id desc limit 1`);
        const less = coins((await account()).withdrawable);
        const refused = await post(owner, `/admin/marketplace/payouts/${payout?.id}/reject`, { note: 'A test of a refusal' });
        const paid = await post(owner, `/admin/marketplace/payouts/${payout?.id}/mark-paid`, { payment_reference: 'TEST' });
        check('the office: a withdrawal that is turned down goes back to the shop and is not paid after it', [['POST', '/admin/marketplace/payouts/1/reject'], ['POST', '/admin/marketplace/payouts/1/mark-paid']], [200, coins(held.withdrawable - wanted), 'rejected', coins(held.withdrawable)], [sent.status, less, one(`select status from vendor_payout_requests where id = ${payout?.id ?? 0}`)?.status, coins((await account()).withdrawable)],
            { ...DESK, note: JSON.stringify([sent.said, refused.said, paid.said]).slice(0, 500) });
    } else console.log(`note  ${market} the second shop has nothing to withdraw`);

    // The reports, in the money of the market.
    const symbols = [currency, one(`select symbol from currencies where code = '${currency}'`).symbol];
    // A report stands in one money at a time, and the others are a press away.
    const inTheMoneyOfTheMarket = async () => {
        const choice = owner.locator(`[data-k-money] button:text-is("${currency}")`);
        await choice.click();
        await owner.waitForFunction((button) => button.getAttribute('aria-pressed') === 'true', await choice.elementHandle());
    };
    const YEAR = 'year(created_at) = year(now())';
    const sums = one(`select sum(case when order_status = 'delivered' then order_amount else 0 end) settled, sum(case when order_status in ('pending','confirmed','processing','out_for_delivery') then order_amount else 0 end) due from orders where currency_code = '${currency}' and ${YEAR}`);
    await go(owner, '/admin/report/order?date_type=this_year&seller_id=all');
    await inTheMoneyOfTheMarket();
    const report = figuresIn(await textOf(owner), symbols);
    // The panel cuts what is below the coin off a sum.
    const near = (figures, wantedSum) => figures.some((figure) => Math.abs(figure - Number(wantedSum)) < 1.01 / 10 ** decimals);
    check('the report of the orders: due and settled in this money are the sums of its orders', [['GET', '/admin/report/order']], [true, true], [near(report, sums.settled), near(report, sums.due)], { ...DESK, note: JSON.stringify([sums, report.slice(0, 12)]) });
    const earned = one(`select sum(t.admin_commission) commission from order_transactions t where t.currency_code = '${currency}' and t.seller_is = 'seller' and t.status = 'disburse' and year(t.created_at) = year(now())`);
    await go(owner, '/admin/report/admin-earning?date_type=this_year');
    await inTheMoneyOfTheMarket();
    const earning = figuresIn(await textOf(owner), symbols);
    check('the report of the earnings: the commission of this money is the sum of its books', [['GET', '/admin/report/admin-earning']], true, near(earning, earned.commission), { ...DESK, note: JSON.stringify([earned, earning.slice(0, 14)]) });

    // Who works for one country, and at one desk.
    const clerk = await signIn(browser, `staff2.${cc}`);
    await go(clerk, '/admin/orders/list/all');
    const numbers = [...new Set([...(await textOf(clerk)).matchAll(/\b1\d{5}\b/g)].map(([number]) => number))];
    const countries = numbers.length ? rows(`select distinct storefront_country c from orders where id in (${numbers.join()})`).map(({ c }) => c ?? 'SA') : [];
    const abroad = one(`select id, order_status from orders where storefront_country = '${market === 'SA' ? 'AE' : 'SA'}' and order_status = 'pending' order by id desc limit 1`);
    await clerk.goto(`${BASE}/admin/orders/details/${abroad.id}`, { waitUntil: 'domcontentloaded' });
    const opened = clerk.url().includes(abroad.id) && (await textOf(clerk)).includes(abroad.id);
    await go(clerk, '/admin/orders/list/all');
    await post(clerk, '/admin/orders/status', { id: abroad.id, order_status: 'canceled' });
    check('an employee of this country sees and moves its orders alone', [['GET', '/admin/orders/list/all'], ['GET', '/admin/orders/details/1'], ['POST', '/admin/orders/status']], [true, [market], false, abroad.order_status], [numbers.length > 0, countries, opened, order(abroad.id).order_status], { ...DESK, note: numbers.slice(0, 5).join() });
    const doors = [];
    for (const address of desks) {
        const answer = await clerk.goto(BASE + address, { waitUntil: 'domcontentloaded' });
        if (answer.status() === 200 && clerk.url().includes(address)) doors.push(address);
    }
    check('an order clerk opens no other desk', [['GET', '/admin/report/order'], ['GET', '/admin/employee/list'], ['GET', '/admin/storefronts']], [], doors, DESK);
    await clerk.context().close();

    // A market that has orders is not taken away.
    const markets = await signIn(browser, 'markets');
    await go(markets, `/admin/storefronts/${market}/market/identity`);
    const isOfferedToDelete = await markets.locator('form[action$="/market/delete"]').count() > 0;
    const answer = await post(markets, `/admin/storefronts/${market}/market/delete`, { reason: 'A try', confirm: market, step_up_password: PASSWORD, approval_reason: 'A try' });
    const stands = await fetch(`${S.shopOf(market)}/`, { redirect: 'manual' });
    check('a market that has orders is not deleted', [['POST', '/admin/storefronts/{country}/market/delete']], 200, stands.status, { ...DESK, note: `offered: ${isOfferedToDelete} ${JSON.stringify(answer).slice(0, 400)}` });
    await markets.context().close();

    await go(owner, '/admin/marketplace/audit-log?search=order.refund_decided');
    // A line of the trail is a sentence. The name of the action stands with the details that it opens.
    await owner.locator('.k-line-of-trail__told > details:not(.k-line-of-trail__more) > summary').first().click();
    check('the audit log names the refund', [['GET', '/admin/marketplace/audit-log']], [true, true], [(await textOf(owner)).includes('order.refund_decided'), Number(one(`select count(*) n from audit_logs where action like '%refund%' and storefront_country = '${market}'`)?.n ?? 0) > 0], { ...DESK });

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const owner = await signIn(browser, 'owner');
    const told = [];
    const { check, faults, count } = judge('e3-office', { market: 'SA', device: 'desktop 1440' });

    // A shop asks to sell.
    const email = `applicant${Date.now().toString().slice(-7)}@world.test`;
    const guest = await visitor(browser);
    await go(guest, '/vendor/auth/registration/index');
    const image = picture(300).toString('base64');
    const applied = await guest.evaluate(async ([address, words, bytes]) => {
        const form = new FormData();
        for (const [name, value] of Object.entries(words)) form.append(name, value);
        const file = new Blob([Uint8Array.from(atob(bytes), (letter) => letter.charCodeAt(0))], { type: 'image/png' });
        for (const name of ['image', 'logo', 'banner']) form.append(name, file, `${name}.png`);
        const answer = await fetch(address, { method: 'POST', body: form, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="_token"], meta[name="csrf-token"], input[name="_token"]').content ?? document.querySelector('input[name="_token"]').value, Accept: 'application/json' } });
        return { status: answer.status, said: (await answer.text()).slice(0, 400) };
    }, [`${BASE}/vendor/auth/registration/add`, { f_name: 'Invented', l_name: 'Applicant', phone: `+9665${Date.now().toString().slice(-8)}`, email, password: PASSWORD, confirm_password: PASSWORD, shop_name: `Applicant shop ${email.slice(9, 16)}`, shop_address: 'Invented street 1' }, image]);
    const shop = () => one(`select id, status from sellers where email = '${email}'`);
    const early = await signInToTheApp(email).catch(() => ({}));
    if (check('a shop that asks to sell waits, and cannot sign in', [['POST', '/vendor/auth/registration/add'], ['POST', '/api/v3/seller/auth/login']], ['pending', false], [shop()?.status, Boolean(early.token)], { role: 'seller', note: JSON.stringify(applied) })) {
        await go(owner, `/admin/vendors/view/${shop().id}`);
        await S.askPanel(owner, `${BASE}/admin/vendors/status`, { id: shop().id, status: 'approved' });
        const inside = await signInToTheApp(email).catch(() => ({}));
        const approved = shop().status;
        await S.askPanel(owner, `${BASE}/admin/vendors/status`, { id: shop().id, status: 'suspended' });
        const out = await signInToTheApp(email).catch(() => ({}));
        const still = inside.token ? (await seller({ token: inside.token, market: 'SA' }, 'GET', '/seller-info')).status : null;
        check('the office lets it in, and shuts it out again at once', [['POST', '/admin/vendors/status']], ['approved', true, 'suspended', false, true], [approved, Boolean(inside.token), shop().status, Boolean(out.token), still !== 200], { ...DESK, note: `the token of before: ${still}` });
    }
    await guest.context().close();

    // The rule of two asks for a second person who may answer for the whole platform: the office gives a role and an account.
    const helper = 'second@world.test';
    if (!one(`select id from admins where email = '${helper}'`)) {
        await go(owner, '/admin/custom-role/add');
        // The form for a new role is folded away behind its button until it is asked for.
        if (await owner.locator('.k-maker:not(.is-open)').count()) await owner.locator('[data-k-make]').first().click();
        for (const module of ['dashboard', 'orders', 'reports']) await owner.locator(`form[action$="/custom-role/add"] [name="modules[]"][value="${module}"]`).check({ force: true });
        const role = await send(owner, 'form[action$="/custom-role/add"]', { name: 'Second in the office', 'modules[]': 'system_settings' });
        await go(owner, '/admin/employee/add');
        const form = owner.locator('form[action$="/employee/add"]');
        await form.locator('[name=image]').setInputFiles({ name: 'face.png', mimeType: 'image/png', buffer: picture(200) });
        for (const name of ['password', 'confirm_password']) await form.locator(`[name=${name}]`).fill(PASSWORD);
        await form.locator('[name=step_up_password]').fill(PASSWORD);
        const hired = await send(owner, 'form[action$="/employee/add"]', { name: 'Second in the office', phone: '512345670', email: helper, role_id: String(one("select max(id) id from admin_roles where name = 'Second in the office'")?.id) });
        check('the office writes a role and hires somebody for it', [['POST', '/admin/custom-role/add'], ['POST', '/admin/employee/add']], ['1', ['dashboard', 'orders', 'reports', 'system_settings']], [one(`select status from admins where email = '${helper}'`)?.status, JSON.parse(one("select module_access from admin_roles where name = 'Second in the office'")?.module_access ?? '[]').sort()], { ...DESK, note: `${role} / ${hired}` });
    }

    // From which amount two people agree to a refund.
    const desk = 'second_approver';
    const setAmounts = async (amount) => {
        await go(owner, `/admin/settings/policies/${desk}`);

        return send(owner, `form[action$="/policies/${desk}"]`, Object.fromEntries(['sar', 'aed', 'kwd', 'qar', 'bhd', 'omr'].map((code) => [`second_approver_refund_amount_${code}`, amount])), '.k-save button[type=submit]');
    };
    const answer = await setAmounts('0.01');
    check('the amount from which a refund needs two people is set in the panel', [['POST', '/admin/settings/policies/{group}']], '0.01', String(Number(one("select value from business_settings where type = 'second_approver_refund_amount_kwd'")?.value)), { ...DESK, note: `${desk} ${answer}` });
    told.push({ market: 'the platform', checks: count(), faults: faults().length });

    const desks = [];
    for (const address of ['/admin/report/order', '/admin/products/list/in-house', '/admin/coupon/add', '/admin/employee/list', '/admin/vendors/list', '/admin/marketplace/payouts', '/admin/storefronts', '/admin/settings/policies', '/admin/business-settings/web-config', '/admin/system-setup/currency/view']) {
        if (await isThere(owner, address)) desks.push(address);
    }
    console.log(`note  desks the owner opens: ${desks.join(' ')}`);
    for (const market of MARKETS.length ? MARKETS : Object.keys(S.OF)) {
        try { told.push(await theMarket(browser, owner, market, desks)); } catch (fault) { console.log(`FAULT ${market} the script stopped: ${fault.stack.slice(0, 700)}`); told.push({ market, stopped: true }); }
    }

    // Weakening the rule needs a second person itself.
    const amount = () => Number(one("select value from business_settings where type = 'second_approver_refund_amount_kwd'")?.value);
    await setAmounts('0');
    const kept = amount();
    const asked = one("select id from approval_requests where workflow = 'panel_second_approver_setting' and status = 'pending' order by id desc limit 1");
    const second = await signIn(browser, 'second');
    await go(second, '/admin/marketplace/approvals');
    await S.askPanel(second, `${BASE}/admin/marketplace/approvals/${asked?.id}/approve`, { note: 'Agreed' });
    await second.context().close();
    await setAmounts('0');
    check('one person alone does not switch the rule of two off, two do', [['POST', '/admin/settings/policies/{group}'], ['POST', '/admin/marketplace/approvals/1/approve']], [0.01, 0], [kept, amount()], DESK);
    console.log(JSON.stringify([...told, { market: 'the platform at the end', checks: count(), faults: faults().length }]));
    await browser.close();
})();
