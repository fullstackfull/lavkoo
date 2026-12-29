// A market that was not in the code: Jordan is made from nothing in the panel by the people whose steps they are, opened, given goods and prices from the phone, sold in, stopped, retired and taken back. Another one that
// nothing names is made and deleted, and the one that has an order is not. The shop, the public API and the platform's phone are asked after every step.
//
//   w js e3-new-market.js [--record]
const { execFileSync } = require('child_process');
const { BASE, PASSWORD, launch, signIn, go, isThere, send, rows, judge } = require('./lib');
const { API, phone, form, image, grant, enrol, operator } = require('./phone');

const CODE = 'JO';
const one = (question) => rows(question)[0];
const DESK = { role: 'platform admin' };
const REGISTER = [['POST', '/admin/storefronts/markets']];

(async () => {
    const browser = await launch();
    // The results know the eight markets of the test world: a ninth one belongs to the platform and is named in the words.
    const { check: judged, faults, count } = judge('e3-new-market', { market: 'all', device: 'desktop 1440, the apps by their API' });
    const check = (scenario, ...rest) => judged(`a ninth shop, Jordan: ${scenario}`, ...rest);
    const shop = async () => (await fetch(`${BASE}/jo`, { redirect: 'manual', headers: { Accept: 'text/html' } })).status;
    const ask = async (method, address, body, token) => {
        const answer = await fetch(`${BASE}/api/v1${address}`, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Storefront': CODE, lang: 'en', ...(token && { Authorization: `Bearer ${token}` }) }, body: body && JSON.stringify(body) });
        const text = await answer.text();
        try { return { status: answer.status, said: JSON.parse(text) }; } catch { return { status: answer.status, said: text.slice(0, 200) }; }
    };
    const row = (code = CODE) => one(`select value from business_settings where type = 'storefront_lifecycle_${code.toLowerCase()}'`)?.value;
    const [markets, owner] = [await signIn(browser, 'markets'), await signIn(browser, 'owner')];
    const move = async (step, fields) => {
        await go(markets, '/admin/storefronts');
        const answer = await send(markets, `form[action$="/admin/storefronts/${CODE}/${step}"]`, { reason: `A walk through the test world (${step})`, ...fields });
        await go(markets, '/admin/storefronts');

        return [await markets.locator(`#storefront-${CODE}`).getAttribute('data-state'), answer];
    };
    const register = async (form1, code = CODE) => {
        await go(markets, `/admin/storefronts/${code}/market/review`);

        return send(markets, `form[data-move="${form1}"]`, { reason: 'A walk through the test world' });
    };

    check('before it is made there is no such shop', [['GET', '/']], 404, await shop(), { role: 'visitor' });
    const said = execFileSync(process.execPath, ['add-the-two-markets.js', CODE], { cwd: __dirname, env: process.env, timeout: 900000 }).toString();
    console.log(said.replace(/^/gm, '      ').slice(0, 6000));
    const isMade = await isThere(markets, `/admin/storefronts/${CODE}/market/identity`);
    check('the market is made in the panel, with its money, its tax, its company, its texts and its ways to send and pay', REGISTER, [true, 404], [isMade, await shop()], DESK);
    // Goods and a price, from the phone: a market with nothing to sell is not declared ready.
    // A world that was emptied before 2026-12-27 lost the one row its migration had written for the chain of the trail.
    rows('insert ignore into platform_admin_audit_tail (id) values (1)');
    grant(1, '--confirm-owner', '--level=2', '--capabilities=markets,own_products,product_drafts,product_figures,product_prices,product_stock,product_visibility', '--owner-approval=docs/gcc/DECISIONS.md, 2026-12-26, a walk through the test world');
    const operates = await operator('owner@world.test', enrol(1));
    await operates.prove();
    const act = (method, address, body) => phone(operates.token, method, address, body);
    const known = (await act('GET', '/markets')).said;
    const category = (await act('GET', `/own-products?market=${CODE}`)).said.meta?.categories?.[0]?.id;
    const mark = Date.now().toString(36).slice(-6).toUpperCase();
    const made = await act('POST', `/own-products?market=${CODE}`, form({ 'words[en][name]': `Petra soap ${mark}`, 'words[sa][name]': `صابون البتراء ${mark}`, code: `JO${mark}`, category_id: category, picture: image() }));
    const id = made.data?.id;
    const figures = (await act('GET', `/own-products/${id}/figures`)).data;
    const priced = await act('POST', `/own-products/${id}/price`, { price: '7.125', discount: '0.000', discount_type: 'flat', seen: { price: figures?.price, discount: figures?.discount, discount_type: figures?.discount_type, variants: [] } });
    const stocked = await act('POST', `/own-products/${id}/stock`, { stock: 25, seen: 0, reason: 'count_correction', note: 'The first count' });
    const shown = await act('POST', `/own-products/${id}/visibility`, { state: 'visible' });
    check('the phone of the platform knows it, and gives it goods in dinars of three decimals', [['GET', `${API}/markets`], ['POST', `${API}/own-products`], ['POST', `${API}/own-products/1/price`]], [true, 'JOD', 3, 200, 200, 200], [JSON.stringify(known).includes('"JO"'), figures?.currency, figures?.decimals, priced.status, stocked.status, shown.status],
        { ...DESK, note: JSON.stringify([made.said, figures, priced.said, stocked.said, shown.said]).slice(0, 900) });

    const [ready, whyReady] = await move('ready');
    check('it is marked ready, and is still closed', [['POST', '/admin/storefronts/{country}/ready']], ['ready', false], [ready, (await shop()) === 200], { ...DESK, note: whyReady });
    const [active, whyActive] = await move('activate', { reference: 'TEST-OPEN-JO' });
    check('it is opened, and its shop answers', [['POST', '/admin/storefronts/{country}/activate'], ['GET', '/']], ['active', 200], [active, await shop()], { ...DESK, note: whyActive });
    const home = await browser.newPage();
    await home.goto(`${BASE}/`, { waitUntil: 'domcontentloaded' });
    const isOffered = (await home.content()).includes('/jo');
    const config = await ask('GET', '/config');
    check('the shop of another market and the apps offer it without a change of theirs', [['GET', '/api/v1/config'], ['GET', '/']], [true, true], [isOffered, JSON.stringify(config.said).includes('"JO"')], { role: 'visitor', note: JSON.stringify(config.said).slice(0, 200) });

    const slug = one(`select slug from products where id = ${id ?? 0}`)?.slug;
    await home.goto(`${BASE}/jo/product/${slug}`, { waitUntil: 'domcontentloaded' });
    const words = await home.locator('body').innerText();
    check('its shop sells them at that price', [['GET', '/product/{slug}']], [true, true], [words.includes(mark), words.includes('7.125')], { role: 'visitor', note: words.slice(0, 300) });
    await home.close();

    // A customer of it.
    const email = `customer.jo.${mark.toLowerCase()}@world.test`;
    const joined = await ask('POST', '/auth/register', { f_name: 'Invented', l_name: 'Customer', email, phone: `+9627${Date.now().toString().slice(-8)}`, password: PASSWORD, confirm_password: PASSWORD });
    const token = joined.said.token ?? (await ask('POST', '/auth/login', { email_or_phone: email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
    const lives = await ask('POST', '/customer/address/add', { contact_person_name: 'Invented Customer', address_type: 'home', address: 'Invented building 1, Example Street', city: 'Amman', zip: '11118', country: 'Jordan', phone: '+962790000001', latitude: '0', longitude: '0', is_billing: 0 }, token);
    const [address] = (await ask('GET', '/customer/address/list', null, token)).said;
    await ask('POST', '/cart/add', { id, quantity: 2 }, token);
    const [line] = (await ask('GET', '/cart', null, token)).said;
    const [way] = (await ask('GET', '/shipping-method/by-seller/1/admin', null, token)).said;
    await ask('POST', '/shipping-method/choose-for-order', { cart_group_id: line?.cart_group_id, id: way?.id }, token);
    const placed = await ask('GET', `/customer/order/place?address_id=${address?.id}&billing_address_id=${address?.id}`, null, token);
    const order = one(`select * from orders where storefront_country = '${CODE}' order by id desc limit 1`);
    // Twice 7.125, 16% on them, and the way of sending.
    check('a customer joins, writes an address in Amman and orders in dinars with the tax of the market', [['POST', '/api/v1/auth/register'], ['POST', '/api/v1/customer/address/add'], ['GET', '/api/v1/customer/order/place']], ['JOD', 2.28, 14.25 + 2.28 + 3.5], [order?.currency_code, Number(order?.total_tax_amount), Number(order?.order_amount)],
        { note: JSON.stringify([joined.said, lives.said, way, placed.said]).slice(0, 900) });

    // Stopped, resumed, retired.
    const [paused] = await move('pause', { mode: 'maintenance', message: 'A test of the shop.' });
    const stopped = await shop();
    const late = await ask('POST', '/cart/add', { id, quantity: 1 }, token);
    check('it is stopped: the shop answers that it is closed', [['POST', '/admin/storefronts/{country}/pause']], ['paused', 503], [paused, stopped], { ...DESK, note: JSON.stringify(late).slice(0, 200) });
    const refused = await register('delete');
    check('it has an order, so it is not deleted', [['POST', '/admin/storefronts/{country}/market/delete']], [true, 1], [await isThere(markets, `/admin/storefronts/${CODE}/market/identity`), Number(one(`select count(*) n from orders where storefront_country = '${CODE}'`).n)], { ...DESK, note: refused });
    const retired = await register('retire');
    const others = await Promise.all(['', 'ae', 'kw'].map(async (path) => (await fetch(`${BASE}/${path}`, { redirect: 'manual' })).status));
    await go(owner, `/admin/orders/details/${order?.id}`);
    check('it is retired: nobody reaches it, its order can still be read, and the other markets sell on', [['POST', '/admin/storefronts/{country}/market/retire'], ['GET', '/admin/orders/details/1']], [false, true, [200, 200, 200]], [(await shop()) === 200, (await owner.locator('body').innerText()).includes(String(order?.id)), others], { ...DESK, note: `${retired} ${await shop()}` });

    // One that nothing names.
    await go(markets, '/admin/storefronts/markets/new');
    const second = await send(markets, 'form[action$="/admin/storefronts/markets"]', { country: 'TN', name: 'Tunisia', path: 'tn', 'names[sa]': 'تونس', currency: 'JOD', timezone: 'Africa/Tunis', default_language: 'sa', 'languages[]': 'sa', dialling_code: 216, national_length: 8, mobile_beginnings: '2', postal_digits: 4, address_places: 'free_text' });
    const isAdded = await isThere(markets, '/admin/storefronts/TN/market/identity');
    const gone = await register('delete', 'TN');
    check('a market nothing names is deleted', [['POST', '/admin/storefronts/{country}/market/delete']], [true, false], [isAdded, await isThere(markets, '/admin/storefronts/TN/market/identity')], { ...DESK, note: `${second} / ${gone}` });

    console.log(JSON.stringify([{ market: CODE, checks: count(), faults: faults().length, state: row() ?? null }]));
    await browser.close();
})();
