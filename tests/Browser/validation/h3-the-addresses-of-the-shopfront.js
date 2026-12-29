// The small addresses of the website that write or answer something and that no page led to in another script: each is sent what its page sends, by a customer who is signed
// in or by a guest, and what the database holds afterwards (or what the answer carries) is what counts.
//
//   node tests/Browser/validation/h3-the-addresses-of-the-shopfront.js [--record] [--only=basket,lists] [--steps=RT-…]
const { BASE, launch, visitor, rows, artisan } = require('./lib');
const { signInOnTheSite } = require('./shopper');
const { one, made, there, use, send, step, holds, now, aPicture, run } = require('./addresses')({
    script: 'h3-the-addresses-of-the-shopfront', market: 'SA', role: 'customer', home: '/',
});
// The small world has no customer of that number: there the first one asks.
const WHO = one("SELECT email FROM users WHERE email IN ('customer2141.sa@world.test','customer1.sa@world.test') ORDER BY email='customer2141.sa@world.test' DESC LIMIT 1");
const HER = one(`SELECT id FROM users WHERE email='${WHO}'`);
const [first, second] = rows("SELECT id, name, slug, minimum_order_qty FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND product_type='physical' AND current_stock>50 AND (variation IS NULL OR variation IN ('','[]')) ORDER BY id LIMIT 2");
const mine = (table, column = 'customer_id') => Number(one(`SELECT COUNT(*) FROM ${table} WHERE ${column}=${HER}`));
const add = (product, quantity = 1) => send('POST', '/cart/add', { id: product.id, quantity }, { asked: true });
let browser;
let site;

const groups = {
    basket: async () => {
        rows(`DELETE FROM carts WHERE customer_id=${HER} AND is_guest=0`);
        await add(first, first.minimum_order_qty);
        await add(second, second.minimum_order_qty);
        const line = (product) => one(`SELECT id FROM carts WHERE customer_id=${HER} AND is_guest=0 AND product_id=${product.id}`);
        await step('RT-bcf1b8d41d', 'the quantity of a line is changed', Number(first.minimum_order_qty) + 2, async () => {
            await send('POST', '/cart/updateQuantity', { key: line(first), product_id: first.id, quantity: Number(first.minimum_order_qty) + 2 }, { asked: true });

            return Number(one(`SELECT quantity FROM carts WHERE id=${line(first)}`));
        });
        await step('RT-10e6f1b449', 'only the chosen lines go to the checkout', [1, 0], async () => {
            await send('POST', '/cart/select-cart-items', { 'ids[]': line(first) }, { asked: true });

            return [first, second].map((product) => Number(one(`SELECT is_checked FROM carts WHERE id=${line(product)}`)));
        });
        await step('RT-babd276366', 'a coupon is taken off again', { messages: true }, async () => ({ messages: Boolean((await send('GET', '/coupon/remove', {}, { asked: true })).json?.messages) }));
        await step('RT-d1fab92d7d', 'one line is taken out of the basket', [2, 1], async () => {
            const before = mine('carts');
            await send('POST', '/cart/remove', { key: line(second) }, { asked: true });

            return [before, mine('carts')];
        });
        await step('RT-b4297304df', 'the basket is emptied', 0, async () => {
            await send('POST', '/cart/remove-all');

            return mine('carts');
        });
    },
    variation: async () => {
        await step('RT-194b5c0ac0', 'the kind of a product in the basket is changed', [true, true], async () => {
            const [product] = rows("SELECT id, variation, choice_options, colors, minimum_order_qty FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND product_type='physical' AND current_stock>50 AND variation LIKE '%type%' AND (colors IS NULL OR colors='[]') AND JSON_LENGTH(choice_options)=1 ORDER BY id LIMIT 1");
            const [choice] = JSON.parse(product.choice_options);
            const kinds = JSON.parse(product.variation).filter((kind) => Number(kind.qty) >= 5).map((kind) => choice.options.find((option) => option.replace(/ /g, '') === kind.type)).filter(Boolean);
            await send('POST', '/cart/add', { id: product.id, quantity: product.minimum_order_qty, [choice.name]: kinds[0] }, { asked: true });
            const cart = one(`SELECT id FROM carts WHERE customer_id=${HER} AND product_id=${product.id}`);
            const was = one(`SELECT variant FROM carts WHERE id=${cart}`);
            await send('POST', '/cart/update-variation', { id: cart, product_id: product.id, quantity: product.minimum_order_qty, [choice.name]: kinds[1] }, { asked: true });
            const is = one(`SELECT variant FROM carts WHERE customer_id=${HER} AND product_id=${product.id}`);
            rows(`DELETE FROM carts WHERE customer_id=${HER} AND is_guest=0`);

            return [Boolean(was), was !== is];
        });
    },
    lists: async () => {
        rows(`DELETE FROM product_compares WHERE user_id=${HER}`);
        await step('RT-8f81d98cba', 'a product is put beside another to compare', 2, async () => {
            for (const product of [first, second]) await send('POST', '/product-compare/index', { product_id: product.id }, { asked: true });

            return mine('product_compares', 'user_id');
        });
        await step('RT-eb6b4960a3', 'one product is taken out of the comparison', 1, async () => {
            await send('GET', `/product-compare/delete?id=${one(`SELECT id FROM product_compares WHERE user_id=${HER} LIMIT 1`)}`);
            if (mine('product_compares', 'user_id') === 2) await send('POST', '/product-compare/delete', { id: one(`SELECT id FROM product_compares WHERE user_id=${HER} LIMIT 1`) });

            return mine('product_compares', 'user_id');
        });
        await step('RT-0740b523fd', 'the comparison is emptied', 0, async () => {
            await send('POST', '/product-compare/delete-all');
            if (mine('product_compares', 'user_id')) await send('GET', '/product-compare/delete-all');

            return mine('product_compares', 'user_id');
        });
        await step('RT-7658cdac39', 'every product is taken off the wish list', [2, 0], async () => {
            rows(`DELETE FROM wishlists WHERE customer_id=${HER}`);
            for (const product of [first, second]) made('wishlists', { customer_id: HER, product_id: product.id, ...now });
            const before = mine('wishlists');
            await send('POST', '/delete-wishlist-all');

            return [before, mine('wishlists')];
        });
        await step('RT-94b1bd8f90', 'the visitor chooses how the products are laid out', true, async () => Boolean((await send('POST', '/products-view-style', { value: 'list-view' }, { asked: true })).json?.message));
        for (const [id, address] of [['RT-c031bc260f', 'best-selling'], ['RT-03deba3a97', 'discounted'], ['RT-767e71e4d0', 'featured-deal'], ['RT-2461613b68', 'featured'], ['RT-471ea5dc34', 'latest'], ['RT-1eef4de3fb', 'most-favorite'], ['RT-a67214ee9c', 'top-rated'], ['RT-53741e469d', 'clearance-sale']]) {
            await holds(id, `the page of the ${address} products lists products of the market`, `/${address}-products`, () => (['featured-deal', 'clearance-sale'].includes(address) ? `${address}-products` : '/product/'));
        }
        await holds('RT-b82c264095,SC-4facecb12d', 'the parts of a category are drawn when it is chosen', `/category-ajax/${one('SELECT parent_id FROM categories WHERE position=1 LIMIT 1')}`, () => one('SELECT slug FROM categories WHERE position=1 LIMIT 1'));
        await step('RT-1c8639d3f7', 'the products of one category of a shop are asked for', [200, true], async () => {
            const { status, json } = await send('POST', '/vendor-shop/1', { category_id: one("SELECT category_id FROM products WHERE user_id=1 AND added_by='seller' AND status=1 LIMIT 1") }, { asked: true });

            return [status, Boolean(json?.view)];
        });
        await step('RT-666c14e11b', 'more of what was said of a shop is asked for', 200, async () => (await send('POST', '/review-list-shop', { shop_id: 1, offset: 1 }, { asked: true })).status);
    },
    account: async () => {
        await step('RT-e753d33aea', 'the old address of the account leads to the account', true, async () => (await send('GET', '/user-profile')).url.includes('user-account') || (await send('GET', '/user-profile')).url);
        await step('RT-06580d2e1c', 'what the points are worth is answered', [200, true], async () => {
            const { status, text } = await send('GET', '/ajax-loyalty-currency-amount?amount=100');

            return [status, /\d/.test(text)];
        });
        await step('RT-43932cdc4a', 'the way to pay is remembered', 1, async () => (await send('GET', '/customer/set-payment-method/cash_on_delivery')).json?.status);
        const last = one(`SELECT id FROM orders WHERE customer_id=${HER} AND is_guest=0 ORDER BY id DESC LIMIT 1`);
        await holds('RT-43ba54ec8d', 'the last order is followed', '/track-order/last', () => last);
        await holds('RT-375245ff5d', 'an order is followed by its number and the phone', `/track-order/result-view?order_id=${last}&phone_number=${encodeURIComponent(one(`SELECT phone FROM users WHERE id=${HER}`))}`, () => last);
        await holds('RT-614af3f390,SC-4856073550', 'the page after an order names it', `/order-placed-success?orderIds=${encodeURIComponent(`[${last}]`)}`, () => last);
        await step('RT-b2fba95216', 'the page after an order opens by its old address', 200, async () => (await send('GET', '/order-placed')).status);
        await holds('SC-c13d882f6e', 'what can be said of an order is in the account', `/account-order-details-reviews?id=${last}`, () => last);
        made('wishlists', { customer_id: HER, product_id: first.id, ...now });
        await holds('SC-cd28b063c8', 'the wish list names its products', '/wishlists', () => `product/${first.slug}`);
        const invited = one("SELECT value FROM business_settings WHERE type='ref_earning_status'");
        rows("UPDATE business_settings SET value='1' WHERE type='ref_earning_status'");
        artisan('cache:clear');
        await holds('SC-31aa22603f', 'the code to invite a friend with is on its page', '/refer-earn', () => one(`SELECT referral_code FROM users WHERE id=${HER}`));
        rows(`UPDATE business_settings SET value='${invited}' WHERE type='ref_earning_status'`);
        artisan('cache:clear');
        await step('SC-6d807bd207', 'the invoice of an order is brought', [200, '%PDF'], async () => {
            const { status, body } = await send('GET', `/generate-invoice/${last}`);

            return [status, body.subarray(0, 4).toString()];
        });
        const ticket = made('support_tickets', { customer_id: HER, subject: 'Tick question', type: 'Website problem', priority: 'low', description: 'Tick', status: 'close', ...now });
        await step('RT-26b520d14c', 'the customer answers in a ticket, and it opens again', [1, 'open'], async () => {
            await send('POST', `/support-ticket/${ticket}`, { comment: 'Tick answers' });

            return [Number(one(`SELECT COUNT(*) FROM support_ticket_convs WHERE support_ticket_id=${ticket} AND customer_message='Tick answers'`)), one(`SELECT status FROM support_tickets WHERE id=${ticket}`)];
        });
        await step('RT-61dc2494b7', 'a ticket is deleted', [1, 0], async () => {
            const before = there('support_tickets', ticket);
            await send('POST', `/support-ticket/delete/${ticket}`);
            if (there('support_tickets', ticket)) await send('GET', `/support-ticket/delete/${ticket}`);

            return [before, there('support_tickets', ticket)];
        });
        const bought = rows(`SELECT o.id AS order_id, d.product_id FROM orders o JOIN order_details d ON d.order_id=o.id WHERE o.customer_id=${HER} AND o.is_guest=0 AND o.order_status='delivered' AND d.delivery_status='delivered' ORDER BY o.id DESC LIMIT 1`)[0];
        await step('RT-f98bd20846,RT-2cea0f5384', 'a customer says what they think of a product with a picture, and takes the picture off', [1, 1, 0], async () => {
            const review = () => one(`SELECT id FROM reviews WHERE customer_id=${HER} AND product_id=${bought.product_id} AND order_id=${bought.order_id} AND delivery_man_id IS NULL`);
            const pictures = () => JSON.parse(one(`SELECT attachment FROM reviews WHERE id=${review()}`) || '[]');
            rows(`DELETE FROM reviews WHERE customer_id=${HER} AND product_id=${bought.product_id} AND order_id=${bought.order_id} AND delivery_man_id IS NULL`);
            await send('POST', '/review', { rating: 4, comment: 'Tick is content', product_id: bought.product_id, order_id: bought.order_id, 'fileUpload[]': aPicture });
            const found = [review() ? 1 : 0, pictures().length];
            await send('POST', '/review-delete-image', { id: review(), name: pictures()[0]?.file_name || pictures()[0] }, { asked: true });

            return [...found, pictures().length];
        });
    },
    doors: async () => {
        const guest = await visitor(browser);
        await use(guest);
        await step('RT-8d4ddbd9d0', 'who is not signed in is told so', 401, async () => (await send('GET', '/authentication-failed')).status);
        await holds('RT-780ea54c4b', 'the page for a forgotten password asks who it is', '/customer/auth/recover-password', () => 'name="identity"');
        await step('RT-f7726bb93b', 'the page for the code opens only after a code was asked for', [true, 200], async () => {
            const without = (await send('GET', '/customer/auth/otp-verification')).url.includes('recover-password');
            const asked = made('password_resets', { identity: '+966500000999', token: '4321', user_type: 'customer', created_at: 'NOW()' });
            const { status } = await send('GET', `/customer/auth/otp-verification?identity=${encodeURIComponent('+966500000999')}`);
            rows("DELETE FROM password_resets WHERE identity='+966500000999'");

            return [without, asked ? status : status];
        });
        await step('RT-00b6a01bbf', 'an e-mail is proven by the code that was sent to it, and by no other', ['error', 'success', 1], async () => {
            const person = made('users', { f_name: 'Tick', l_name: 'Proof', email: 'tick.proof@world.test', phone: '+966500000998', password: 'x', is_email_verified: 0, ...now });
            made('phone_or_email_verifications', { phone_or_email: 'tick.proof@world.test', token: '246813', otp_hit_count: 0, is_temp_blocked: 0, ...now });
            rows("UPDATE phone_or_email_verifications SET created_at=DATE_ADD(NOW(), INTERVAL 3 HOUR) WHERE phone_or_email='tick.proof@world.test'");
            const told = [];
            for (const token of ['111111', '246813']) told.push((await send('POST', '/customer/auth/ajax-verify', { id: person, token }, { asked: true })).json?.status);
            told.push(Number(one(`SELECT is_email_verified FROM users WHERE id=${person}`)));
            rows(`DELETE FROM users WHERE id=${person}`);
            rows("DELETE FROM phone_or_email_verifications WHERE phone_or_email='tick.proof@world.test'");

            return told;
        });
        await step('RT-463e92c311', 'a new code to open a bought file is made when it is asked for', true, async () => {
            const line = one(`SELECT d.id FROM order_details d JOIN orders o ON o.id=d.order_id WHERE o.customer_id=${HER} AND o.is_guest=0 LIMIT 1`);
            rows(`DELETE FROM digital_product_otp_verifications WHERE order_details_id=${line}`);
            await send('POST', '/digital-product-download-otp-reset', { order_details_id: line }, { asked: true });
            const kept = Number(one(`SELECT COUNT(*) FROM digital_product_otp_verifications WHERE order_details_id=${line} AND CHAR_LENGTH(token)>=4`));
            rows(`DELETE FROM digital_product_otp_verifications WHERE order_details_id=${line}`);

            return kept > 0;
        });
        await step('RT-61ed49e6aa', 'the payment company is told that its notice arrived', 200, async () => (await send('GET', '/payment/paytabs/response')).status);
        await step('RT-1d8442a35c', 'the answer of the picture test is kept for the form', 'tick', async () => (await send('POST', '/g-recaptcha-response-store', { g_recaptcha_response: 'tick' }, { asked: true })).json?.recaptcha);
        await step('RT-4ea59e79d0', 'a visitor chooses the currency and the prices follow it, and one that is not there is refused', [true, 404], async () => {
            await send('POST', '/currency', { currency_code: 'USD' }, { asked: true });
            const shown = (await send('GET', `/product/${first.slug}`)).text;
            const symbol = one("SELECT symbol FROM currencies WHERE code='USD'");

            return [shown.includes(symbol), (await send('POST', '/currency', { currency_code: 'XXX' }, { asked: true })).status];
        });
        await step('RT-93c6f6c962', 'a link of a campaign counts who followed it and brings them to its page', [true, 1], async () => {
            const code = one('SELECT code FROM analytics_campaigns WHERE is_active=1 ORDER BY id LIMIT 1');
            const count = () => Number(one(`SELECT COUNT(*) FROM analytics_campaign_clicks k JOIN analytics_campaigns c ON c.id=k.campaign_id WHERE c.code='${code}'`));
            const before = count();
            const { url } = await send('GET', `/go/${code}`);

            return [url.startsWith(BASE), count() - before];
        });
        await step('RT-feddcc2aae', 'what a visitor does on a page is counted', [204, true], async () => {
            const count = () => Number(one('SELECT COUNT(*) FROM analytics_events'));
            const before = count();
            const answer = await guest.request.post(`${BASE}/analytics/collect`, { headers: { Origin: BASE, Referer: `${BASE}/`, 'Sec-Fetch-Site': 'same-origin' }, data: { events: [{ name: 'product_list_viewed', path: '/products' }] } });
            await guest.waitForTimeout(1500);

            return [answer.status(), count() > before];
        });
        await holds('RT-34fb473181,SC-6834fad590', 'a payment that failed is told in words', '/payment-fail', () => '<html');
        await step('RT-975e234406', 'the app is told that a payment went through', 'Payment succeeded', async () => (await send('GET', '/payment-success')).json?.message);
        await step('RT-c5199a0388', 'who comes back from a payment without one is brought to the shop', true, async () => (await send('GET', '/web-payment?flag=success')).url.startsWith(BASE));
    },
    away: async () => {
        await use(site);
        await step('RT-12926968c2', 'the customer signs out', [true, true], async () => {
            const inside = (await send('GET', '/user-account')).url.includes('user-account');
            await send('GET', '/customer/auth/logout');

            return [inside, !(await send('GET', '/user-account')).url.includes('user-account')];
        });
    },
};

(async () => {
    browser = await launch();
    site = await visitor(browser);
    await signInOnTheSite(site, 'SA', { email: WHO });
    await use(site);
    await run(groups);
})();
