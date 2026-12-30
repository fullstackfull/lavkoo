// A customer of a market who buys the way the app does, over HTTP: what may be bought and what is refused is asked of the server and never of the panel.
// The second half is the same customer on the website, in a browser.
const fs = require('fs');
const path = require('path');
const { ALONE, BASE, PASSWORD, SHOTS, rows, artisan } = require('./lib');

// What a person of each market writes in a form.
const EVERY = {
    SA: { country: 'Saudi Arabia', currency: 'SAR', decimals: 2, dial: '966', phone: '55', digits: 9, city: 'Riyadh' },
    AE: { country: 'United Arab Emirates', currency: 'AED', decimals: 2, dial: '971', phone: '50', digits: 9, city: 'Dubai' },
    KW: { country: 'Kuwait', currency: 'KWD', decimals: 3, dial: '965', phone: '9', digits: 8, city: 'Salmiya' },
    QA: { country: 'Qatar', currency: 'QAR', decimals: 2, dial: '974', phone: '66', digits: 8, city: 'Doha' },
    BH: { country: 'Bahrain', currency: 'BHD', decimals: 3, dial: '973', phone: '39', digits: 8, city: 'Riffa' },
    OM: { country: 'Oman', currency: 'OMR', decimals: 3, dial: '968', phone: '95', digits: 8, city: 'Muscat' },
    EG: { country: 'Egypt', currency: 'EGP', decimals: 2, dial: '20', phone: '11', digits: 10, city: 'Cairo' },
    SY: { country: 'Syrian Arab Republic', currency: 'SYP', decimals: 2, dial: '963', phone: '99', digits: 9, city: 'Damascus' },
};
// A country only shops of one country sell in. Such a shop writes its money with the number of decimals its owner typed in the panel.
const ELSEWHERE = { IQ: { country: 'Iraq', currency: 'IQD', dial: '964', phone: '77', digits: 10, city: 'Baghdad' }, IT: { country: 'Italy', currency: 'EUR', dial: '39', phone: '333', digits: 10, city: 'Milano' } };
const written = () => Number(rows("select value from business_settings where type = 'decimal_point_settings'")[0].value);
const OF = ALONE ? { [ALONE]: { ...(EVERY[ALONE] ?? ELSEWHERE[ALONE]), decimals: written() } } : EVERY;
/** The market the platform started in, which has no part of its own in the address. */
const HOME = ALONE ?? 'SA';
/** The way of sending the walks choose. A shop of one country may still offer the one of its first dump beside its own, and names its own in its own language: it is the cheapest of those. */
const STANDARD = ALONE ? rows("select id, cost from shipping_methods where creator_type = 'admin' and status = 1 and title <> 'Company Vehicle' order by cost limit 1")[0] ?? null : null;
/** What a person of a shop of one country writes about themselves is in the shop's language, as its pictures are shown to its owner. */
/** The language a shop opens in: the one its owner marked as the first, and Arabic in the first installation. */
const TONGUE = ALONE ? JSON.parse(rows("select value from business_settings where type = 'language'")[0].value).find((language) => language.default)?.code ?? 'sa' : 'sa';
const PEOPLE = ALONE && TONGUE === 'fr'
    ? { guest: 'Invitée Exemple', newcomer: ['Cliente', 'Exemple'], address: 'Via Esempio 7', city: 'Milano', courier: 'Livreur de la boutique', days: '1 à 2 jours', shop: 'Via Esempio 1, Milano' }
    : ALONE
    ? { guest: 'ضيفة تجريبية', newcomer: ['زبونة', 'تجريبية'], address: 'شارع المثال، مبنى 7', city: { IQ: 'بغداد', KW: 'السالمية', SY: 'دمشق' }[ALONE], courier: 'مندوب المتجر', days: 'من يوم إلى يومين' }
    : { guest: 'Test Guest', newcomer: ['Test', 'Newcomer'], address: 'Invented building 7, Example Street', courier: 'Own courier of shop', days: '1 to 2 days' };
const phoneOf = (market, number) => OF[market].phone + String(number).padStart(OF[market].digits - OF[market].phone.length, '0');

// Every amount written on a page, as a number.
const amounts = (said) => [...said.matchAll(/\d[\d,]*\.\d{2,3}/g)].map(([figure]) => Number(figure.replaceAll(',', '')));

const shopOf = (market) => (market === HOME ? BASE : `${BASE}/${market.toLowerCase()}`);

const ask = async (market, method, address, body, token) => {
    const answer = await fetch(`${BASE}/api/v1${address}`, {
        method, redirect: 'manual', body: body ? JSON.stringify(body) : undefined,
        headers: { ...(ALONE ? {} : { 'X-Storefront': market }), Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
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

const standardOf = (ways) => ways.find(({ id }) => String(id) === STANDARD?.id) ?? ways[0];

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
    await ask(market, 'POST', '/shipping-method/choose-for-order', { cart_group_id: line.cart_group_id, id: standardOf(methods.said).id }, token);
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

/** The receipt beside the basket and beside the page of the payment, by the names its sums carry. */
const sumsOn = async (site) => Object.fromEntries((await site.locator('[data-lk-sums] [data-lk-sum]').evaluateAll((sums) => sums.map((sum) => [sum.dataset.lkSum, sum.innerText])))
    .filter(([part]) => part !== 'saved').map(([part, text]) => [part, amounts(text).at(-1)]));

/** Takes a way of sending in the basket, and waits until the sums beside it are counted anew. */
const sendBy = async (site, way) => {
    await Promise.all([site.waitForResponse((answer) => answer.url().includes('set-shipping-method')), way.click()]);
    await site.waitForFunction(() => !document.querySelector('[data-lk-sums].is-counting'));
};

/** From the basket, by the buttons, to the page of the address. `method` is the place of the way of sending, or what chooses it; `look` sees the basket once it is chosen. */
const toTheAddress = async (site, market, method = 1, look = null) => {
    await open(site, `${shopOf(market)}/shop-cart`);
    await ready(site);
    if (typeof method === 'function') await method(site);
    else {
        const sending = STANDARD ? site.locator(`.setShippingIdFunctionCartDetails[data-id="${STANDARD.id}"]:visible`).first() : site.locator('.setShippingIdFunctionCartDetails:visible').nth(method - 1);
        if (await sending.count()) await sendBy(site, sending);
    }
    const basket = await site.locator('body').innerText();
    site.inTheBasket = await sumsOn(site);
    if (look) await look(site);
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
    await site.fill('#city', PEOPLE.city ?? OF[market].city);
    await site.fill('#address', PEOPLE.address);
};

const toThePayment = async (site) => {
    await after(site, /checkout-payment/, () => site.locator(NEXT).first().click());
    await ready(site);
    await agreeToTheTerms(site);
    site.toBePaid = await sumsOn(site);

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

/** Which rows are of a market. In a shop of one country what is written names none, for there is none to choose from: it is the shop's own. */
const isOf = (market, column = 'storefront_country') => (ALONE ? `(${column} = '${market}' or ${column} is null)` : `${column} = '${market}'`);

/** The money and the country a row is of: its own words, or those of the one country it could only be of. */
const moneyOf = (row) => row?.currency_code ?? (ALONE && row ? OF[ALONE].currency : undefined);
const countryOf = (row) => row?.storefront_country ?? (ALONE && row ? ALONE : undefined);

/** The newest orders of the market after this number, with the money of each as the database keeps it. */
const ordersAfter = (market, number) => rows(`select * from orders where id > ${number} and ${isOf(market)} order by id`);
const lastOrder = () => Number(rows('select coalesce(max(id), 0) as last from orders')[0].last);

/** What a customer owns in a market. The market the platform started in keeps it with the customer; the account beside it is a copy that is switched off there. */
const walletOf = (market, customer) => Number((market === HOME
    ? rows(`select wallet_balance as balance from users where id = ${customer}`)
    : rows(`select balance from customer_market_wallet_accounts where market = '${market}' and customer_id = ${customer}`))[0]?.balance ?? 0);

/** The points of a customer in a shop of one country, where they stand with the customer as the money does. */
const pointsOf = (customer) => Number(rows(`select loyalty_point as held from users where id = ${customer}`)[0]?.held ?? 0);

/**
 * What of an amount the desk gives back into the wallet. How a figure with more places than the shop shows gets there is the owner's open choice (docs/gcc/OPEN-FINANCIAL-DECISIONS.md): as
 * shipped it is cut, and with `every_path_as_stored` the whole of it arrives. A walk counts as the shop is set.
 */
const intoTheWallet = (market) => {
    const isWhole = /true/.test(artisan('tinker', "--execute=echo json_encode(config('gcc.wallet.how_a_stored_figure_reaches_the_wallet') === 'every_path_as_stored');"));
    const { decimals } = OF[market];
    const cut = (amount) => Number((Math.floor(amount * 10 ** decimals + 1e-4) / 10 ** decimals).toFixed(decimals));

    return { isWhole, cut, credited: (amount) => (isWhole ? Number((Number(amount) + 1e-9).toFixed(decimals)) : cut(amount)) };
};

const ofTheTills = (line) => {
    if (line.includes('The recorded tax rows are the tax of their orders')) return rows("select count(*) as others from orders o where o.order_type <> 'POS' and abs(o.total_tax_amount - (select coalesce(sum(t.tax_amount), 0) from order_taxes t where t.order_id = o.id)) > 0.005")[0].others === '0';
    const [, sales, missing] = line.match(/(\d+) rows?, ([\d.,]+)/) ?? [];
    const { decimals } = OF[HOME ?? 'SA'];

    return missing !== undefined && Number(missing.replaceAll(',', '')) <= Number(sales) / 10 ** decimals + 1e-9 && rows("select count(*) as sales from orders where order_type = 'POS' and order_amount <> 0")[0].sales >= Number(sales);
};

/** What the books miss, but for the parts of a coin the choice above leaves behind on the way into the wallet. */
const missedByTheBooks = (books, { isWhole }) => (/Differences: \d+/.test(books) ? books.split('\n').filter((line) => /\| +[1-9]\d* +\| [^|]*\|/.test(line) && !/\| +\d+ +\| +0 +\|/.test(line))
    .filter((line) => isWhole || !line.includes('given back to the wallet, and the wallet did not receive it'))
    // Till sales that were cut to whole coins: less than one coin for each, while the owner keeps the tills as each of them counts.
    .filter((line) => !(/the total is not its lines, tax, shipping and discounts|The recorded tax rows are the tax of their orders/.test(line) && ofTheTills(line))) : [books.slice(-400)]);

/** The customer of the test world who has the most in a market, and may sign in. */
const richest = (market) => rows(`select u.id, u.email from users u ${market === HOME ? '' : `join customer_market_wallet_accounts w on w.customer_id = u.id and w.market = '${market}'`}
    where u.email like '%.${market.toLowerCase()}@world.test' and u.is_active = 1 order by ${market === HOME ? 'u.wallet_balance' : 'w.balance'} desc limit 1`)[0];

/** The invoice of an order as whoever ordered is given it, kept beside the pictures. Its foot names the address it was asked at: for a picture its owner looks at that is the shop's own (WORLD_DOMAIN). */
const paperOf = async (page, market, order) => {
    const file = path.join(SHOTS, `invoice-${market}-${order}.pdf`);
    const answer = await page.context().request.get(`${shopOf(market)}/generate-invoice/${order}`, process.env.WORLD_DOMAIN ? { headers: { Host: process.env.WORLD_DOMAIN } } : {});
    const paper = await answer.body();
    if (paper.subarray(0, 5).toString() !== '%PDF-') throw new Error(`the invoice of order ${order} is no paper: the shop answered ${answer.status()}`);
    fs.writeFileSync(file, paper);

    return file;
};

/** Whether nothing written in one of these parts of the page lies over what is written in another. */
const areApart = (site, parts) => site.locator(parts).evaluateAll((found) => {
    const written = found.map((part) => {
        const range = document.createRange();
        range.selectNodeContents(part);

        return [...range.getClientRects()].filter((box) => box.width > 1);
    });

    return written.every((boxes, at) => written.slice(at + 1).every((others) => boxes.every((a) => others.every((b) => a.right <= b.left + 1 || b.right <= a.left + 1 || a.bottom <= b.top + 1 || b.bottom <= a.top + 1))));
});

module.exports = {
    TONGUE,
    paperOf, areApart, STANDARD, PEOPLE, HOME, isOf, moneyOf, countryOf, pointsOf, intoTheWallet, missedByTheBooks, standardOf, richest, walletOf, ask, askPanel, signIn, fill, buy, words, OF, phoneOf, amounts, shopOf, open, ready, after, signInOnTheSite, intoTheBasket, tick, sumsOn, sendBy, toTheAddress, writeAddress, agreeToTheTerms, toThePayment, payOnTheSite, ordersAfter, lastOrder };
