// A customer of a market who buys the way the app does, over HTTP: what may be bought and what is refused is asked of the server and never of the panel.
// The second half is the same customer on the website, in a browser.
const { BASE, PASSWORD, rows } = require('./lib');

// What a person of each market writes in a form.
const OF = {
    SA: { country: 'Saudi Arabia', currency: 'SAR', decimals: 2, phone: '55', digits: 9, city: 'Riyadh' },
    AE: { country: 'United Arab Emirates', currency: 'AED', decimals: 2, phone: '50', digits: 9, city: 'Dubai' },
    KW: { country: 'Kuwait', currency: 'KWD', decimals: 3, phone: '9', digits: 8, city: 'Salmiya' },
    QA: { country: 'Qatar', currency: 'QAR', decimals: 2, phone: '66', digits: 8, city: 'Doha' },
    BH: { country: 'Bahrain', currency: 'BHD', decimals: 3, phone: '39', digits: 8, city: 'Riffa' },
    OM: { country: 'Oman', currency: 'OMR', decimals: 3, phone: '95', digits: 8, city: 'Muscat' },
    EG: { country: 'Egypt', currency: 'EGP', decimals: 2, phone: '11', digits: 10, city: 'Cairo' },
    SY: { country: 'Syrian Arab Republic', currency: 'SYP', decimals: 2, phone: '99', digits: 9, city: 'Damascus' },
};
const phoneOf = (market, number) => OF[market].phone + String(number).padStart(OF[market].digits - OF[market].phone.length, '0');

// Every amount written on a page, as a number.
const amounts = (said) => [...said.matchAll(/\d[\d,]*\.\d{2,3}/g)].map(([figure]) => Number(figure.replaceAll(',', '')));

// The market that is the first one has no part of its own in the address.
const shopOf = (market) => (market === 'SA' ? BASE : `${BASE}/${market.toLowerCase()}`);

const ask = async (market, method, address, body, token) => {
    const answer = await fetch(`${BASE}/api/v1${address}`, {
        method, redirect: 'manual', body: body ? JSON.stringify(body) : undefined,
        headers: { 'X-Storefront': market, Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    });
    const text = await answer.text();
    let said = text;
    try { said = JSON.parse(text); } catch { said = text.slice(0, 200); }

    return { status: answer.status, said };
};

const signIn = async (market, who = 'customer1') => {
    const { status, said } = await ask(market, 'POST', '/auth/login', { email_or_phone: `${who}.${market.toLowerCase()}@world.test`, password: PASSWORD, type: 'email', guest_id: '1' });
    if (!said.token) throw new Error(`${who} of ${market} could not sign in: ${status} ${JSON.stringify(said).slice(0, 200)}`);

    return said.token;
};

const words = ({ status, said }) => `${status} ${said.message || said.errors?.[0]?.message || said.order_ids?.join() || ''}`.trim();

/** Puts one thing of the market in the basket and picks a way of sending it. What stands in the way is answered, and nothing is worked around. */
const fill = async (market, token) => {
    const list = await ask(market, 'GET', '/products/latest?limit=60&offset=1&guest_id=1', null, token);
    if (!Array.isArray(list.said.products)) return { step: 'list', answer: words(list) };
    // The code of the goods of the test world, which ends their address, begins with their market.
    const ofTheMarket = new RegExp(`-${market.toLowerCase()}\\d{5}$`);
    const goods = list.said.products.filter((product) => ofTheMarket.test(product.slug) && !product.variation.length && product.current_stock > product.minimum_order_qty);
    if (!goods.length) return { step: 'list', answer: `nothing of ${market} among ${list.said.products.length} products` };

    const basket = await ask(market, 'GET', '/cart', null, token);
    for (const line of Array.isArray(basket.said) ? basket.said : []) await ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
    const added = await ask(market, 'POST', '/cart/add', { id: goods[0].id, quantity: goods[0].minimum_order_qty }, token);
    const [line] = (await ask(market, 'GET', '/cart', null, token)).said;
    if (!line) return { step: 'basket', answer: words(added) };

    const methods = await ask(market, 'GET', '/shipping-method/by-seller/1/admin', null, token);
    if (!methods.said.length) return { step: 'sending', answer: words(methods) };
    await ask(market, 'POST', '/shipping-method/choose-for-order', { cart_group_id: line.cart_group_id, id: methods.said[0].id }, token);
    const [address] = (await ask(market, 'GET', '/customer/address/list', null, token)).said;

    return { address };
};

/** Fills the basket and orders it for cash. */
const buy = async (market, token) => {
    const { address, step, answer } = await fill(market, token);
    if (!address) return { orders: [], step, answer };
    const placed = await ask(market, 'GET', `/customer/order/place?address_id=${address.id}&billing_address_id=${address.id}`, null, token);

    return { orders: placed.said.order_ids || [], step: 'order', answer: words(placed) };
};

/** What the buttons of a panel page send, sent from a page of the panel that is open. */
const askPanel = (page, address, fields) => page.evaluate(async ([where, what]) => {
    const answer = await fetch(where, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="_token"], meta[name="csrf-token"]').content, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, body: new URLSearchParams(what) });
    const text = await answer.text();
    try { return { status: answer.status, said: JSON.parse(text) }; } catch { return { status: answer.status, said: text.slice(0, 200) }; }
}, [address, fields]);

const open = (page, address) => page.goto(address, { waitUntil: 'domcontentloaded' });
const ready = (page) => page.waitForFunction(() => window.jQuery && document.readyState === 'complete');
const after = (page, address, act) => Promise.all([page.waitForURL(address, { waitUntil: 'domcontentloaded' }), act()]);

const signInOnTheSite = async (site, market, { email = `customer1.${market.toLowerCase()}@world.test`, password = PASSWORD } = {}) => {
    await open(site, `${shopOf(market)}/customer/auth/login`);
    await site.locator('input[name="user_identity"]:visible').first().fill(email);
    await site.locator('input[name="password"]:visible').first().fill(password);
    await after(site, (url) => !url.pathname.includes('login'), () => site.locator('input[name="password"]:visible').first().press('Enter'));

    return site;
};

/** Opens a product, picks an option by its position, sets how many, and puts it in the basket. Answers the total the page showed for that choice. */
const intoTheBasket = async (site, market, slug, { option = null, quantity = 1 } = {}) => {
    await open(site, `${shopOf(market)}/product/${slug}`);
    await ready(site);
    const form = site.locator('.add-to-cart-details-form');
    const priced = () => site.waitForResponse((answer) => answer.url().includes('/cart/variant_price'));
    if (option !== null) await Promise.all([priced(), form.locator('label[for^="choice_"], .checkbox-alphanumeric label').nth(option).click()]);
    for (let more = 1; more < quantity; more++) await Promise.all([priced(), form.locator('.btn-number[data-type="plus"], .action-get-variant-price-plus, button[data-type="plus"]').first().click()]);
    await site.waitForTimeout(1200);
    const total = amounts(await form.locator('.product-details-chosen-price-amount').first().innerText()).at(0);
    const [added] = await Promise.all([site.waitForResponse((answer) => answer.url().includes('/cart/add')), form.locator('.product-add-to-cart-button').click()]);

    return { total, answer: await added.json() };
};

/** Ticks a box or takes a choice the way a hand does: the control itself is a point nobody sees, its mark in the label is pressed. */
const tick = async (control) => {
    if (await control.isChecked()) return;
    const label = control.locator('xpath=ancestor::label[1]');
    const mark = label.locator('.lk-choice__mark');
    await (await mark.count() ? mark : label).first().click();
    if (!await control.isChecked()) throw new Error(`${control} was pressed and is not chosen`);
};

const NEXT = '.action-checkout-function:visible, .proceed_to_next_button:visible';

/** From the basket, by the buttons, to the page of the address. */
const toTheAddress = async (site, market, method = 1) => {
    await open(site, `${shopOf(market)}/shop-cart`);
    await ready(site);
    const sending = site.locator('.setShippingIdFunctionCartDetails:visible').nth(method - 1);
    if (await sending.count()) {
        await Promise.all([site.waitForResponse((answer) => answer.url().includes('set-shipping-method')), sending.click()]);
        await site.waitForFunction(() => !document.querySelector('[data-lk-sums].is-counting'));
    }
    const basket = await site.locator('body').innerText();
    await after(site, /checkout-details/, () => site.locator(NEXT).first().click());
    await ready(site);

    return basket;
};

/** Agrees to the terms of the page of the payment, once, on the box that stands in sight: its other place, beside the receipt or under the thumb, follows it. */
const agreeToTheTerms = async (site) => {
    await site.locator('.lk-choice:has(.payment-input-checkbox:not(:checked)) .lk-choice__mark:visible').first().click();
    await site.waitForFunction(() => [...document.querySelectorAll('.payment-input-checkbox')].every((box) => box.checked), null, { timeout: 5000 });
};

/** Writes a new address the way a person does: the country the page offers is left as it is. */
const writeAddress = async (site, market, { name, number, email }) => {
    // Whoever has saved addresses is shown those, and writes a new one behind the blank label.
    const blank = site.locator('[data-lk-new-address="shipping"]:visible');
    if (await blank.count()) await blank.click();
    await site.fill('#name', name);
    await site.fill('#phone', phoneOf(market, number));
    if (email) await site.fill('#email', email);
    await site.fill('#city', OF[market].city);
    await site.fill('#address', 'Invented building 7, Example Street');
};

const toThePayment = async (site) => {
    await after(site, /checkout-payment/, () => site.locator(NEXT).first().click());
    await ready(site);
    await agreeToTheTerms(site);

    return site.locator('body').innerText();
};

const isBack = (url) => url.href.startsWith(BASE) && !/checkout-payment|payment\/paytabs/.test(url.pathname);
const payOnTheSite = {
    cash: async (site) => {
        await site.locator('#cash_on_delivery').check({ force: true });
        await after(site, isBack, () => site.locator(NEXT).first().click());
    },
    card: async (site) => {
        await site.locator('input[type=radio]#paytabs').check({ force: true });
        await after(site, isBack, () => site.locator(NEXT).first().click());
    },
    wallet: async (site) => {
        await site.locator('#wallet').check({ force: true });
        await after(site, isBack, () => site.locator(NEXT).first().click());
    },
    offline: async (site) => {
        await site.locator('#pay_offline').check({ force: true });
        // The only way to pay by hand is opened by itself; of several one is chosen.
        if (await site.locator('.offline_payment_button').count() > 1) await site.locator('.offline_payment_button').first().click();
        const form = site.locator('#pay_offline_form');
        await form.locator('input[type=text]:visible').first().waitFor();
        for (const field of await form.locator('input[type=text]:visible').all()) await field.fill('TEST-REFERENCE-1');
        await after(site, isBack, () => site.locator(NEXT).first().click());
    },
};

/** The newest orders of the market after this number, with the money of each as the database keeps it. */
const ordersAfter = (market, number) => rows(`select * from orders where id > ${number} and storefront_country = '${market}' order by id`);
const lastOrder = () => Number(rows('select coalesce(max(id), 0) as last from orders')[0].last);

/** What a customer owns in a market. The market the platform started in keeps it with the customer; the account beside it is a copy that is switched off there. */
const HOME = 'SA';
const walletOf = (market, customer) => Number((market === HOME
    ? rows(`select wallet_balance as balance from users where id = ${customer}`)
    : rows(`select balance from customer_market_wallet_accounts where market = '${market}' and customer_id = ${customer}`))[0]?.balance ?? 0);

module.exports = { walletOf, ask, askPanel, signIn, fill, buy, words, OF, phoneOf, amounts, shopOf, open, ready, after, signInOnTheSite, intoTheBasket, tick, toTheAddress, writeAddress, agreeToTheTerms, toThePayment, payOnTheSite, ordersAfter, lastOrder };
