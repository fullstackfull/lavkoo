// One basket of each market bought three times: with a card on the website, with a card in the app, and for cash in the app. What the basket and the payment page
// say, what the provider is asked for, and what the order page, the invoice and the app say of that order afterwards is put side by side. A customer who is
// charged another figure than the one they were shown is a fault.
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { BASE, PASSWORD, SHOTS, launch, visitor, shot } = require('./lib');
const { ask, signIn, fill, words } = require('./shopper');

const MARKETS = process.argv.slice(2).length ? process.argv.slice(2) : ['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'EG', 'SY'];
const DECIMALS = { KW: 3, BH: 3, OM: 3 };
// Where the stand-in for the provider keeps what it was asked: outside/payments of the test world.
const PROVIDER = process.env.WORLD_PAYMENTS;

// Every amount written on a page, as a number.
const amounts = (said) => [...said.matchAll(/\d[\d,]*\.\d{2,3}/g)].map(([figure]) => Number(figure.replaceAll(',', '')));
const onThePage = async (page) => amounts(await page.locator('body').innerText());
const asked = () => fs.readdirSync(PROVIDER);
const open = (page, address) => page.goto(address, { waitUntil: 'domcontentloaded' });

const signInOnTheSite = async (browser, shop, market) => {
    const site = await visitor(browser);
    await open(site, `${shop}/customer/auth/login`);
    await site.locator('input[name="user_identity"]:visible').first().fill(`customer1.${market.toLowerCase()}@world.test`);
    await site.locator('input[name="password"]:visible').first().fill(PASSWORD);
    await Promise.all([site.waitForURL((url) => !url.pathname.includes('login'), { waitUntil: 'domcontentloaded' }), site.locator('input[name="password"]:visible').first().press('Enter')]);

    return site;
};

/** From the basket to the page a customer pays on, the way the buttons lead. */
const toThePaymentPage = async (site, shop) => {
    await open(site, `${shop}/shop-cart`);
    const basket = await onThePage(site);
    await open(site, `${shop}/checkout-details`);
    await site.waitForFunction(() => window.jQuery);
    await Promise.all([site.waitForURL(/checkout-payment/, { waitUntil: 'domcontentloaded' }), site.locator('.action-checkout-function:visible').first().click()]);

    return { basket, payment: await onThePage(site) };
};

const paid = { waitUntil: 'domcontentloaded' };
const ways = {
    'card, website': async ({ site }) => {
        await site.waitForFunction(() => window.jQuery && document.readyState === 'complete');
        const card = site.locator('input[type=radio][value=paytabs], input[type=radio]#paytabs').first();
        if (!await card.count()) return 'the card is not offered';
        await card.check({ force: true });
        for (const box of await site.locator('.payment-input-checkbox').all()) await box.check({ force: true });
        await Promise.all([site.waitForURL((url) => url.href.startsWith(BASE) && !/checkout-payment|payment\/paytabs/.test(url.pathname), paid), site.locator('.action-checkout-function:visible').first().click()]);

        return null;
    },
    'card, app': async ({ browser, market, token, address }) => {
        const started = await ask(market, 'POST', '/digital-payment', {
            payment_method: 'paytabs', payment_platform: 'app', payment_request_from: 'app', customer_id: '1', is_guest: '0', external_redirect_link: '', address_id: address.id, billing_address_id: address.id,
        }, token);
        if (!started.said.redirect_link) return `refused: ${words(started)}`;
        const payer = await visitor(browser);
        await payer.goto(started.said.redirect_link, paid);
        await payer.waitForURL((url) => url.href.startsWith(BASE) && !/payment\/paytabs/.test(url.pathname), paid);
        await payer.context().close();

        return null;
    },
    'cash, app': async ({ market, token, address }) => {
        const placed = await ask(market, 'GET', `/customer/order/place?address_id=${address.id}&billing_address_id=${address.id}`, null, token);

        return placed.said.order_ids ? null : `refused: ${words(placed)}`;
    },
};

(async () => {
    const browser = await launch();
    const rows = [];

    for (const market of MARKETS) {
        // The market that is the first one has no part of its own in the address.
        const shop = market === 'SA' ? BASE : `${BASE}/${market.toLowerCase()}`;
        const token = await signIn(market);
        const site = await signInOnTheSite(browser, shop, market);
        const lastOrder = async () => (await ask(market, 'GET', '/customer/order/list?limit=1&offset=1', null, token)).said.orders[0];

        for (const [way, pay] of Object.entries(ways)) {
            const { address, answer } = await fill(market, token);
            if (!address) { rows.push({ market, way, says: answer }); continue; }
            const shown = await toThePaymentPage(site, shop);
            const [before, orderBefore] = [asked(), await lastOrder()];
            const refusal = await pay({ browser, site, market, token, address });
            const order = await lastOrder();
            if (refusal || order.id === orderBefore?.id) { rows.push({ market, way, says: refusal || 'no order was placed' }); continue; }

            const request = asked().find((file) => !before.includes(file));
            const provider = request ? JSON.parse(fs.readFileSync(path.join(PROVIDER, request))) : null;
            const inCoins = order.order_amount.toFixed(DECIMALS[market] || 2);
            const figure = Number(provider ? provider.cart_amount : inCoins);

            await open(site, `${shop}/account-order-details?id=${order.id}`);
            const page = await onThePage(site);
            await shot(site, `charged-${market}`);
            const file = path.join(SHOTS, `invoice-${market}.pdf`);
            fs.writeFileSync(file, await (await site.context().request.get(`${shop}/generate-invoice/${order.id}`)).body());
            const invoice = amounts(execFileSync('pdftotext', ['-layout', file, '-']).toString());

            const said = { basket: shown.basket, 'payment page': shown.payment, 'order page': page, invoice, app: [Number(inCoins)] };
            const others = Object.entries(said).filter(([, figures]) => !figures.includes(figure)).map(([where, figures]) => `${where}: ${figures.slice(-6).join(' ')}`);
            rows.push({ market, way, order: order.id, stored: order.order_amount, charged: provider ? `${provider.cart_amount} ${provider.cart_currency}` : `${inCoins} at the door`, says: others.length ? `ANOTHER FIGURE. ${others.join('; ')}` : 'one figure everywhere' });
        }
        await site.context().close();
        console.table(rows.filter((row) => row.market === market));
    }
    await browser.close();
    const faults = rows.filter((row) => row.says.startsWith('ANOTHER'));
    console.log(`${rows.length} purchases, ${faults.length} charged another figure than the one shown`);
    process.exit(faults.length ? 1 : 0);
})();
