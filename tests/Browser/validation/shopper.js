// A customer of a market who buys the way the app does, over HTTP: what may be bought and what is refused is asked of the server and never of the panel.
const { BASE, PASSWORD } = require('./lib');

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

module.exports = { ask, signIn, fill, buy, words };
