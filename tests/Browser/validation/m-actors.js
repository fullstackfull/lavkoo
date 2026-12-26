// The people of the money and concurrency scripts: customers with a basket of a chosen product, a seller of a market with a till, and the head office.
const fs = require('fs');
const path = require('path');
const { BASE, SHOTS, launch, signIn: signInAtThePanel } = require('./lib');
const { ask, signIn } = require('./shopper');
const t = require('./m-together');

const DECIMALS = { KW: 3, BH: 3, OM: 3 };
const placesOf = (market) => DECIMALS[market] || 2;
// An order keeps what a percentage gives and is paid in whole coins, so a half of one is the most the two differ by.
const near = (one, other, market) => Math.abs(Number(one) - Number(other)) <= 0.5 * 10 ** -placesOf(market) + 1e-9;

// Who has signed in is kept beside the pictures: a sign-in costs a second of the processor. A reset of the world takes the tokens with it, and then they are asked for again.
const KEPT = path.join(SHOTS, '.m-customers.json');
const tokens = fs.existsSync(KEPT) ? JSON.parse(fs.readFileSync(KEPT)) : {};
const isKnown = (who) => who && t.one(`select count(*) from oauth_access_tokens where user_id=${who.id} and revoked=0 and id='${JSON.parse(Buffer.from(who.token.split('.')[1], 'base64')).jti}'`) === '1';
/** A customer of the test world, signed in once: { market, number, id, token, address }. */
const customer = async (market, number) => {
    const name = `customer${number}`;
    if (!isKnown(tokens[market + name])) {
        const token = await signIn(market, name);
        const [address] = (await ask(market, 'GET', '/customer/address/list', null, token)).said;
        tokens[market + name] = { market, number, token, address: address?.id, id: t.one(`select id from users where email='${name}.${market.toLowerCase()}@world.test'`) };
        fs.writeFileSync(KEPT, JSON.stringify(tokens));
    }

    return tokens[market + name];
};

/** Customers of a market who can sign in and have an address. */
const customers = async (market, count, from = 1) => {
    const found = [];
    for (let number = from; found.length < count && number < from + 60; number++) {
        const who = await customer(market, number).catch(() => null);
        if (who?.address) found.push(who);
    }

    return found;
};

const onSale = {};
/** Goods of one shape of a market that its shop shows, with what stands on the shelf. */
const goods = async (market, where = 'current_stock > 20', limit = 5) => {
    onSale[market] ||= (await ask(market, 'GET', '/products/latest?limit=200&offset=1&guest_id=1')).said.products.map(({ id }) => id);

    return t.rows(`select id, added_by, user_id, current_stock, minimum_order_qty, unit_price, discount, discount_type, tax from products
    where slug regexp '-${market.toLowerCase()}[0-9]{5}$' and variation in ('','[]') and product_type='physical' and status=1 and request_status=1 and id in (${onSale[market]}) and ${where} order by id limit ${limit}`);
};
const stock = (product) => Number(t.one(`select current_stock from products where id=${product}`));

/** Fills the basket of a customer with exactly these goods and a way of sending them. */
const basket = async (who, lines) => {
    const said = async (method, address, body) => (await ask(who.market, method, address, body, who.token));
    const old = (await said('GET', '/cart')).said;
    for (const line of Array.isArray(old) ? old : []) await said('DELETE', '/cart/remove', { key: line.id });
    const answers = [];
    for (const [id, quantity] of lines) answers.push(await said('POST', '/cart/add', { id, quantity }));
    const now = (await said('GET', '/cart')).said;
    if (!Array.isArray(now) || now.length !== lines.length) throw new Error(`the basket of customer${who.number} of ${who.market} holds ${now.length} of ${lines.length}: ${JSON.stringify(answers.map(({ said: words }) => words)).slice(0, 300)}`);
    for (const line of now.filter((one, at) => now.findIndex((other) => other.cart_group_id === one.cart_group_id) === at)) {
        const [method] = (await said('GET', '/shipping-method/by-seller/1/admin')).said;
        if (method) await said('POST', '/shipping-method/choose-for-order', { cart_group_id: line.cart_group_id, id: method.id });
    }

    return now;
};

const place = (who, extra = '', headers = {}) => t.appRequest(who.market, who.token, 'GET', `/customer/order/place?address_id=${who.address}&billing_address_id=${who.address}${extra}`, undefined, headers);
const placeByWallet = (who, extra = '', headers = {}) => t.appRequest(who.market, who.token, 'GET', `/customer/order/place-by-wallet?address_id=${who.address}&billing_address_id=${who.address}${extra}`, undefined, headers);

const seller = async (market, number = 1) => {
    const answer = await fetch(`${BASE}/api/v3/seller/auth/login`, {
        method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ email: `seller${number}.${market.toLowerCase()}@world.test`, password: t.PASSWORD }),
    });
    const { token } = await answer.json();
    if (!token) throw new Error(`seller${number} of ${market} could not sign in: ${answer.status}`);

    return { token, market, id: t.one(`select id from sellers where email='seller${number}.${market.toLowerCase()}@world.test'`) };
};

/** A sale at the till of the seller's app. */
const till = (shop, { product, quantity = 1, customerId = 0, payment = 'card', paid = 100000, coupon = null, couponDiscount = 0 }, headers = {}) => t.sellerRequest(shop.token, 'POST', '/pos/place-order', {
    customer_id: customerId, cart: [{ id: product, quantity }], coupon_code: coupon, coupon_discount_amount: couponDiscount, extra_discount: 0, extra_discount_type: null, payment_method: payment, paid_amount: paid, fulfillment: 'instant', total_tax_amount: 0,
    modified_cart: [{ id: product, variant: null, quantity, price: 0, discounted_price: 0, discount: 0, applied_tax_amount: 0, coupon_discount: 0, extra_discount: 0, variation: [] }],
}, headers);

/** Somebody of the head office, or a shop, with the session and the key its forms carry: `form(address, fields)` is a request ready to be sent with others. */
const panel = async (who = 'owner', door = null) => {
    const browser = await launch();
    try {
        const page = door ? await door(browser) : await signInAtThePanel(browser, who);
        const key = await page.locator('meta[name="csrf-token"], meta[name="_token"]').first().getAttribute('content');
        const cookies = (await page.context().cookies()).map(({ name, value }) => `${name}=${value}`).join('; ');

        return {
            form: (address, fields, method = 'POST') => ({
                method, address, body: method === 'GET' ? undefined : new URLSearchParams({ _token: key, ...fields }).toString(), headers: { Cookie: cookies, 'X-CSRF-TOKEN': key, 'X-Requested-With': 'XMLHttpRequest' },
            }),
        };
    } finally {
        await browser.close();
    }
};

module.exports = { ask, placesOf, near, customer, customers, goods, stock, basket, place, placeByWallet, seller, till, panel };
