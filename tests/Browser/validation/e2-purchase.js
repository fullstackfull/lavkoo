// The whole purchase of a market on the website, by the buttons: looking, choosing, a guest who pays at the door, a new customer with a coupon who pays by card, one who pays from
// the wallet and one who transfers. What the basket, the payment page, the order page, the invoice and the app say of each order is put beside its row in the database.
//
// In a shop of one country (WORLD_COUNTRY) the page offers no country to choose, the basket of two sellers is walked too, and every figure of an order stands in a table beside its sum by hand.
//
//   w js e2-purchase.js [KW EG ...] [--record] [--width=390] [--language=en] [--dark] [--only=guest,card]
const { execFileSync } = require('child_process');
const fs = require('fs');
const { WAIT, ALONE, PASSWORD, launch, visitor, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const F = require('./figures');

const option = (name, otherwise) => process.argv.find((word) => word.startsWith(`--${name}=`))?.split('=')[1] ?? otherwise;
const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const ONLY = option('only')?.split(',');
const width = Number(option('width', 1440));
const language = option('language', S.TONGUE);
const isDark = process.argv.includes('--dark');
const device = `${width < 600 ? 'phone' : 'desktop'} ${width} ${{ en: 'English', fr: 'French', it: 'Italian' }[language] ?? 'Arabic'}${isDark ? ' dark' : ''}`;
const run = Date.now().toString().slice(-7);

// The goods a visitor may buy: shown, approved, in stock, and of a shop that trades.
const goodsOf = (market) => rows(`select p.id, p.slug, p.unit_price, p.discount, p.discount_type, p.variation, p.current_stock, p.added_by, p.user_id, p.category_id
    from products p left join sellers s on s.id = p.user_id and p.added_by = 'seller'
    where p.storefront_country = '${market}' and p.status = 1 and p.request_status = 1 and (p.added_by = 'admin' or s.status = 'approved') order by p.id`)
    .map((product) => ({ ...product, variation: JSON.parse(product.variation || '[]'), stock: Number(product.current_stock) }));

/** Words nobody should read on a page of this language: a key of the language files, and what a missing value turns into. */
const strange = (text) => [...new Set([...text.matchAll(/\b[a-z]+(?:_[a-z]+)+\b|\bundefined\b|\bNaN\b|\bnull\b|New-messages\.\S+|messages\.\w+/gi)].map(([word]) => word))].filter((word) => !/@|test/.test(word));
const marksOf = (text) => [...new Set([...text.matchAll(/\b(SAR|AED|KWD|QAR|BHD|OMR|EGP|SYP|IQD|USD)\b|ر\.س|E£|﷼|€/g)].map(([mark]) => mark))];

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e2-purchase', { market, device });
    const [shop, of] = [S.shopOf(market), S.OF[market]];
    const goods = goodsOf(market);
    const plain = goods.filter((product) => !product.variation.length && product.stock > 20);
    const optional = goods.find((product) => product.variation.length > 1 && product.variation.every(({ qty }) => qty > 20) && new Set(product.variation.map(({ price }) => price)).size > 1);
    // Half a coin goes up, as the shop rounds it; a figure of a computer is a hair under the half it stands for.
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    // What is taken off is itself kept in whole coins.
    const net = (product, full = Number(product.unit_price)) => full - coins(product.discount_type === 'flat' || product.discount_type === 'amount' ? Number(product.discount) : full * Number(product.discount) / 100);
    const price = (product, full) => coins(net(product, full));
    // What the standard way of sending costs, as its row says it: the one the shopper picks.
    const sending = Number((S.STANDARD ?? rows(`select cost from shipping_methods where title = 'Standard delivery' and creator_type = 'admin' and storefront_country = '${market}' and status = 1 order by id limit 1`)[0])?.cost ?? 0);
    // A picture of a page in another language than the one that was chosen proves nothing about it. The shops call their Arabic after their country: sa, sy, iq.
    const evidence = async (page, name) => {
        if (ALONE) check(`${name}: the page is in the language that was chosen`, [['POST', '/change-language']], ['en', 'fr', 'it'].includes(language) ? language : 'ar', await page.evaluate(() => document.documentElement.lang.split('-')[0]));
        await shot(page, `${market}-${name}-${width}${language === S.TONGUE ? '' : `-${language}`}${isDark ? '-dark' : ''}`);
    };
    /** Chooses the language of the walk, which the cookies of the visit keep. */
    const speaks = async (page) => {
        if (language === S.TONGUE) return;
        if (page.url() === 'about:blank') await S.open(page, `${shop}/`);
        await S.ready(page);
        await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.evaluate((code) => document.querySelector(`[data-language-code="${code}"]`).click(), language)]);
    };
    const enter = async () => {
        const page = await visitor(browser, { width, height: width < 600 ? 844 : 1000, context: { colorScheme: isDark ? 'dark' : 'light', isMobile: width < 600, hasTouch: width < 600 } });
        page.setDefaultTimeout(WAIT);
        const broken = [];
        page.on('pageerror', (fault) => broken.push(`${new URL(page.url()).pathname}: ${fault.message}`));
        page.on('response', (answer) => answer.status() >= 400 && answer.url().startsWith(shop.slice(0, 21)) && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));
        page.broken = broken;
        await S.open(page, `${shop}/`);
        if (ALONE) check('the page offers no country to choose', [['GET', '/']], 0, await page.locator('input[name=storefront], a[href*="storefront/choose"]').count());
        await speaks(page);

        return page;
    };
    const wanted = (part) => !ONLY || ONLY.includes(part);

    /** One order as everybody tells it: the page before the payment, the row, the page after it, the invoice and the app. */
    const everybodySays = async (page, name, { shown, orders, token = null, isGuest = false, byHand = null, places = {}, working = '' }) => {
        const placed = coins(orders.reduce((sum, order) => sum + Number(order.order_amount), 0));
        const about = [['GET', '/checkout-payment'], ['GET', '/shop-cart']];
        check(`${name}: the payment page shows what the order holds`, about, true, S.amounts(shown).includes(placed), { actual: `the order holds ${placed} ${of.currency}` });
        // Where there is one country, an order names none, and its money is the shop's own.
        check(`${name}: the order is in the money of the market`, about, ALONE ? [] : [of.currency, market], [...new Set(orders.flatMap((order) => [order.currency_code, order.storefront_country]))].filter((said) => !ALONE || ![null, 'NULL', of.currency, market].includes(said)));
        for (const order of orders) {
            const lines = rows(`select qty, price, discount, tax from order_details where order_id = ${order.id}`);
            const sum = lines.reduce((total, line) => total + Number(line.qty) * Number(line.price) - Number(line.discount), 0);
            // The tax of the order is added where the prices do not hold it already.
            const made = sum + Number(order.total_tax_amount) + Number(order.shipping_cost) - Number(order.discount_amount) - Number(order.extra_discount) - Number(order.refer_and_earn_discount);
            check(`${name}: the lines, the tax, the sending and the discounts make the amount of the order`, about, coins(order.order_amount), coins(made));
            if (isGuest) continue;
            await S.open(page, `${shop}/account-order-details?id=${order.id}`);
            const text = await page.locator('body').innerText();
            const onThePage = ALONE && await F.billOn(page);
            check(`${name}: the order page says the amount`, [['GET', '/account-order-details']], true, S.amounts(text).includes(coins(order.order_amount)));
            check(`${name}: the order page has no raw word`, [['GET', '/account-order-details']], [], strange(text));
            await evidence(page, `${name}-order`);
            const file = await S.paperOf(page, market, order.id);
            const invoice = execFileSync('pdftotext', ['-layout', file, '-']).toString();
            check(`${name}: the invoice says the amount`, [['GET', '/generate-invoice/1']], true, S.amounts(invoice).includes(coins(order.order_amount)));
            const inTheApp = (await S.ask(market, 'GET', '/customer/order/list?limit=20&offset=1', null, token)).said.orders?.find(({ id }) => id === Number(order.id));
            check(`${name}: the app says the amount`, [['GET', '/api/v1/customer/order/list']], coins(order.order_amount), coins(inTheApp?.order_amount));
            if (ALONE) F.beside({ market, check, about, name: orders.length > 1 ? `${name} ${orders.indexOf(order) + 1}` : name, order: order.id, byHand: F.together(orders.length > 1 ? byHand[orders.indexOf(order)] : byHand), working: orders.length > 1 ? working[orders.indexOf(order)] : working,
                places: { ...places, 'the order page': onThePage, 'the invoice': F.billIn(market, file), 'the database': F.rowOf(order), 'the app': { total: inTheApp?.order_amount, silentOn: ['goods', 'discount', 'coupon', 'tax', 'shipping'] } } });
        }
    };

    if (wanted('looking')) {
        const page = await enter();
        const seen = [];
        for (const [name, address] of [['home', '/'], ['category', '/category/skin-care'], ['search', `/products?name=${({ en: 'serum', fr: 'serum', it: 'siero' })[language] ?? 'سيروم'}&data_from=search&page=1`], ['all goods', '/products']]) {
            await S.open(page, shop + address);
            const text = await page.locator('body').innerText();
            const slugs = await page.locator('a[href*="/product/"]').evaluateAll((links) => [...new Set(links.map((link) => link.href.split('/product/')[1].split('?')[0]))]);
            check(`${name}: every price is in the money of the market`, [['GET', address.split('?')[0]]], [rows(`select symbol from currencies where code = '${of.currency}'`)[0].symbol], marksOf(text));
            check(`${name}: only goods of the market`, [['GET', address.split('?')[0]]], [], slugs.filter((slug) => rows(`select storefront_country from products where slug = '${slug.replace(/[^\w-]/g, '')}'`)[0]?.storefront_country !== market));
            check(`${name}: goods are shown`, [['GET', address.split('?')[0]]], true, slugs.length > 0, { actual: `${slugs.length} products` });
            check(`${name}: no raw word on the page`, [['GET', address.split('?')[0]]], [], strange(text));
            seen.push(text);
            await evidence(page, name.replace(' ', '-'));
        }
        const cards = () => page.locator('.product-single-hover').evaluateAll((boxes) => boxes.map((box) => ({ slug: box.querySelector('a[href*="/product/"]').href.split('/product/')[1], price: box.querySelector('.lk-price__now').innerText })));
        const inDatabase = new Map(goods.map((product) => [product.slug, product]));
        const wrong = (await cards()).filter(({ slug, price: said }) => !inDatabase.get(slug) || S.amounts(said).at(-1) !== price(inDatabase.get(slug)));
        // A deal of the day or a flash deal lowers the price of its own goods, and says so.
        const onOffer = new Set(rows(`select p.slug from flash_deal_products f join products p on p.id = f.product_id union select p.slug from deal_of_the_days d join products p on p.id = d.product_id`).map(({ slug }) => slug));
        check('all goods: a card says the price of the database', [['GET', '/products']], [], wrong.filter(({ slug }) => !onOffer.has(slug)));
        const results = Number((await page.locator('.view-page-item-count:visible').first().innerText()).replaceAll(',', ''));
        check('all goods: as many as may be bought in the market', [['GET', '/products']], goods.length, results);

        const prices = async () => (await cards()).map(({ price: said }) => S.amounts(said).at(-1));
        const upwards = (list) => [...list].sort((one, other) => one - other);
        await S.ready(page);
        // The list is asked for beside the page: it is read once it no longer says that it is busy.
        const listed = () => page.waitForFunction(() => !document.querySelector('#ajax-products-view').hasAttribute('aria-busy'));
        await S.after(page, /sort_by=low-high/, () => page.locator('select[name=sort_by]').first().selectOption('low-high', { force: true }));
        await listed();
        const cheapFirst = await prices();
        check('sorted from the cheapest', [['GET', '/products']], upwards(cheapFirst), cheapFirst);
        if (width > 990) {
            await S.ready(page);
            const upTo = Math.ceil(upwards(goods.map((product) => price(product)))[Math.floor(goods.length / 2)]);
            await page.fill('#max_price', String(upTo));
            await Promise.all([page.waitForResponse((answer) => answer.url().includes('max_price=')), page.locator('.action-search-products-by-price:visible').first().click()]);
            await listed();
            const within = await prices();
            check('filtered by price: nothing dearer', [['GET', '/products']], true, within.length > 0 && within.every((amount) => amount <= upTo), { actual: `${within.length} products up to ${upTo}: ${within.join(' ')}` });
            check('filtered by price: the chosen order stays', [['GET', '/products']], upwards(within), within);
        }
        check('looking: nothing on the pages fails', [['GET', '/']], [], [...new Set(page.broken)]);
        await page.context().close();
    }

    if (wanted('guest')) {
        const page = await enter();
        const chosen = optional.variation[1];
        const { total } = await S.intoTheBasket(page, market, optional.slug, { option: 1, quantity: 2 });
        check('guest: two of the second option cost twice its price', [['POST', '/cart/variant_price']], coins(2 * net(optional, chosen.price)), total);
        await evidence(page, 'product');
        await S.toTheAddress(page, market, 1, ALONE && ((site) => evidence(site, 'basket')));
        check('guest: the address starts in the country of the shop', [['GET', '/checkout-details']], of.country, await page.locator('#country').inputValue());
        await S.writeAddress(page, market, { name: S.PEOPLE.guest, number: run, email: `guest${run}.${market.toLowerCase()}@world.test` });
        await evidence(page, 'address');
        const shown = await S.toThePayment(page);
        await evidence(page, 'payment');
        const last = S.lastOrder();
        await S.payOnTheSite.cash(page);
        await evidence(page, 'thanks');
        const orders = S.ordersAfter(market, last);
        // Whoever is not signed in takes the invoice from the page that thanks for the order, for as long as the visit lasts.
        const paper = ALONE && orders.length ? await S.paperOf(page, market, orders[0].id) : null;
        check('guest, cash: one order', [['POST', '/checkout-complete']], [1, 'pending', 'unpaid', 'cash_on_delivery'], [orders.length, orders[0]?.order_status, orders[0]?.payment_status, orders[0]?.payment_method]);
        if (orders.length) {
            await everybodySays(page, 'guest, cash', { shown, orders, isGuest: true });
            const kept = JSON.parse(orders[0].shipping_address_data);
            check('guest: the phone is kept with the dialling code of the market', [['POST', '/customer/choose-shipping-address-other']], true, kept.phone.endsWith(S.phoneOf(market, run)) && rows(`select 1 as is_right from shipping_addresses where id = ${kept.id} and country = '${of.country}'`).length === 1, { actual: `${kept.phone}, ${kept.country}` });
            const left = JSON.parse(rows(`select variation from products where id = ${optional.id}`)[0].variation)[1].qty;
            check('guest: two pieces left the stock of the option', [['POST', '/checkout-complete']], chosen.qty - 2, left);
            // The guest looks for the order with its number and the phone.
            await S.open(page, `${shop}/track-order`);
            await S.ready(page);
            const form = page.locator('form[action*="track-order"]').first();
            await form.locator('[name=order_id]').fill(orders[0].id);
            await form.locator('input[type=tel]').first().fill(S.phoneOf(market, run));
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), form.locator('button[type=submit]').click()]);
            const found = await page.locator('body').innerText();
            check('guest: the order is found with its number and the phone', [['GET', '/track-order/result']], true, found.includes(orders[0].id), { actual: page.url() });
            check('guest: the page of the order has no raw word', [['GET', '/track-order/result']], [], strange(found));
            if (ALONE) F.beside({ market, check, about: [['GET', '/shop-cart'], ['GET', '/checkout-payment'], ['GET', '/track-order/result'], ['GET', '/generate-invoice/1']], name: 'a guest pays at the door', order: orders[0].id,
                working: `2 × ${chosen.price}${Number(optional.discount) ? ` − 2 × ${coins(chosen.price - net(optional, chosen.price))}` : ''} + ${sending}`,
                byHand: F.together({ goods: 2 * chosen.price, discount: 2 * coins(chosen.price - net(optional, chosen.price)), tax: coins(F.taxesOf([2 * net(optional, chosen.price)])[0]), shipping: sending }),
                places: { 'the basket': page.inTheBasket, 'the page of the payment': page.toBePaid, 'the order page': await F.billOn(page), 'the invoice': F.billIn(market, paper), 'the database': F.rowOf(orders[0]) } });
            await evidence(page, 'tracking');
        }
        check('guest: nothing on the pages fails', [['GET', '/shop-cart']], [], [...new Set(page.broken)]);
        await page.context().close();
    }

    const email = `new${run}.${market.toLowerCase()}@world.test`;
    if (wanted('card')) {
        const page = await enter();
        await S.open(page, `${shop}/customer/auth/sign-up`);
        await S.ready(page);
        await page.fill('[name=f_name]', S.PEOPLE.newcomer[0]);
        await page.fill('[name=l_name]', S.PEOPLE.newcomer[1]);
        await page.locator('#customer-register-form [name=email]').fill(email);
        await page.locator('#customer-register-form input[type=tel]').fill(S.phoneOf(market, Number(run) + 1));
        await page.fill('[name=password]', PASSWORD);
        await page.fill('[name=con_password]', PASSWORD);
        await S.tick(page.locator('#inputChecked'));
        // A shop of one country asks for it only where its owner has switched the asking on.
        const letters = page.locator('input[type=checkbox][name=marketing_consent_email]');
        if (!ALONE || await letters.count()) await S.tick(letters);
        await evidence(page, 'sign-up');
        await Promise.all([page.waitForResponse((answer) => answer.url().endsWith('/customer/auth/sign-up') && answer.request().method() === 'POST'), page.locator('#sign-up').click()]);
        await page.waitForTimeout(2500);
        const [account] = rows(`select id, phone, f_name from users where email = '${email}'`);
        check('a new account is kept with the phone of the market', [['POST', '/customer/auth/sign-up']], true, account?.phone?.endsWith(S.phoneOf(market, Number(run) + 1)) ?? false, { actual: account?.phone ?? 'no account' });
        // The page left behind still tells what was looked at, and the answer to that would bring its session back over the one of the sign-in.
        await page.waitForLoadState('networkidle').catch(() => {}); await page.goto('about:blank').catch(() => page.goto('about:blank'));
        await page.waitForTimeout(1500);
        await page.context().clearCookies();
        await speaks(page);
        await S.signInOnTheSite(page, market, { email });
        const token = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;

        const coupon = rows(`select * from coupons where storefront_country = '${market}' and code like '%-07'`)[0];
        const dear = plain.filter((product) => product.added_by === 'admin').sort((one, other) => price(other) - price(one))[0];
        const pieces = Math.max(1, Math.ceil(Number(coupon.min_purchase) / price(dear)));
        await S.intoTheBasket(page, market, dear.slug, { quantity: pieces });
        const basket = await S.toTheAddress(page, market);
        await page.locator('#coupon-code-ajax [name=code]').fill(coupon.code);
        const [taken] = await Promise.all([page.waitForResponse((answer) => answer.url().includes('/coupon/apply')), page.locator('.lk-sums__coupon.is-taken').waitFor(), page.locator('#apply-coupon-code').click()]);
        check('new customer: the coupon is taken', [['POST', '/coupon/apply']], 200, taken.status());
        await S.ready(page);
        await S.writeAddress(page, market, { name: S.PEOPLE.newcomer.join(' '), number: Number(run) + 1 });
        const shown = await S.toThePayment(page);
        await evidence(page, 'payment-coupon');
        const last = S.lastOrder();
        const before = fs.readdirSync(process.env.WORLD_PAYMENTS);
        // A currency of three decimals goes only to a provider that somebody has verified for it, and an added market only to one that is confirmed in the register: nobody has either.
        const way = await page.locator('input[type=radio]#paytabs').count() ? 'card' : 'cash';
        check('the card is offered where the provider may count the money of the market', [['GET', '/checkout-payment']], ['SA', 'AE', 'QA'].includes(market) ? 'card' : 'cash', way);
        await S.payOnTheSite[way](page);
        await evidence(page, 'thanks-card');
        const orders = S.ordersAfter(market, last);
        check(`new customer, ${way} and coupon: one order`, [['POST', way === 'card' ? '/customer/web-payment-request' : '/checkout-complete']], way === 'card' ? [1, 'confirmed', 'paid', 'paytabs', coupon.code] : [1, 'pending', 'unpaid', 'cash_on_delivery', coupon.code], [orders.length, orders[0]?.order_status, orders[0]?.payment_status, orders[0]?.payment_method, orders[0]?.coupon_code]);
        if (orders.length) {
            const asked = fs.readdirSync(process.env.WORLD_PAYMENTS).filter((file) => !before.includes(file)).map((file) => JSON.parse(fs.readFileSync(path.join(process.env.WORLD_PAYMENTS, file), 'utf8'))).find((request) => request.cart_amount);
            if (way === 'card') check('new customer, card: the provider was asked for the amount of the order', [['POST', '/customer/web-payment-request']], [coins(orders[0].order_amount), of.currency], [Number(asked?.cart_amount), asked?.cart_currency]);
            const lines = rows(`select sum(qty * price - discount) as goods from order_details where order_id = ${orders[0].id}`)[0].goods;
            const due = coins(Math.min(coupon.discount_type === 'percentage' ? Number(lines) * Number(coupon.discount) / 100 : Number(coupon.discount), Number(coupon.max_discount) || Infinity));
            check('new customer: the coupon takes off what it promises', [['POST', '/coupon/apply']], due, coins(orders[0].discount_amount));
            const off = coins(Number(dear.unit_price) - net(dear));
            // The basket knows no coupon yet, so its tax is that of the whole price.
            if (ALONE && F.taxRate()) check('new customer: the basket says the tax of the goods before the coupon', [['GET', '/shop-cart']], coins(F.taxesOf([pieces * net(dear)])[0]), coins(page.inTheBasket.tax));
            await everybodySays(page, ALONE ? 'a new customer with a coupon' : 'card and coupon', { shown, orders, token, places: { 'the basket': { ...page.inTheBasket, silentOn: ['coupon', 'tax', 'total'] }, 'the page of the payment': page.toBePaid },
                working: `${pieces} × ${Number(dear.unit_price)}${off ? ` − ${pieces} × ${off}` : ''} − coupon ${coupon.code} (${Number(coupon.discount)} ${coupon.discount_type === 'percentage' ? '%' : of.currency}, at most ${Number(coupon.max_discount)}) + ${sending}`,
                byHand: { goods: pieces * Number(dear.unit_price), discount: pieces * off, coupon: due, tax: coins(F.taxesOf([pieces * net(dear)], due)[0]), shipping: sending } });
        }
        check('new customer: nothing on the pages fails', [['GET', '/checkout-details']], [], [...new Set(page.broken)]);
        await page.context().close();
    }

    if (wanted('wallet')) {
        const rich = S.richest(market);
        const page = await enter();
        await S.signInOnTheSite(page, market, { email: rich.email });
        const token = (await S.ask(market, 'POST', '/auth/login', { email_or_phone: rich.email, password: PASSWORD, type: 'email', guest_id: '1' })).said.token;
        const cheap = [...plain].sort((one, other) => price(one) - price(other));
        for (const [name, way, product] of [['wallet', 'wallet', cheap[0]], ['transfer', 'offline', cheap[1]]]) {
            for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
            await S.intoTheBasket(page, market, product.slug);
            await S.toTheAddress(page, market);
            const shown = await S.toThePayment(page);
            const owned = S.walletOf(market, rich.id);
            const last = S.lastOrder();
            if (way === 'offline' && !await page.locator('#pay_offline').count()) {
                console.log(`      ${market} offers no transfer`);
                continue;
            }
            await S.payOnTheSite[way](page);
            const orders = S.ordersAfter(market, last);
            check(`${name}: one order`, [['POST', way === 'wallet' ? '/checkout-complete-wallet' : '/offline-payment-checkout-complete']], way === 'wallet' ? [1, 'confirmed', 'paid', 'pay_by_wallet'] : [1, 'pending', 'unpaid', 'offline_payment'], [orders.length, orders[0]?.order_status, orders[0]?.payment_status, orders[0]?.payment_method]);
            if (!orders.length) continue;
            if (way === 'wallet') {
                const now = { balance: S.walletOf(market, rich.id) };
                check('wallet: the balance is less by the amount of the order', [['POST', '/checkout-complete-wallet']], coins(owned - coins(orders[0].order_amount)), coins(now.balance));
                await S.open(page, `${shop}/wallet`);
                const text = await page.locator('body').innerText();
                check('wallet: the page says the balance', [['GET', '/wallet']], true, S.amounts(text).includes(coins(now.balance)), { actual: `${now.balance} ${of.currency}` });
                check('wallet: the page has no raw word', [['GET', '/wallet']], [], strange(text));
                await evidence(page, 'wallet');
            }
            const off = coins(Number(product.unit_price) - net(product));
            await everybodySays(page, ALONE ? { wallet: 'paid from the wallet', transfer: 'paid by a bank transfer' }[name] : name, { shown, orders, token, places: { 'the basket': page.inTheBasket, 'the page of the payment': page.toBePaid },
                working: `${Number(product.unit_price)}${off ? ` − ${off}` : ''} + ${sending}`, byHand: { goods: Number(product.unit_price), discount: off, tax: coins(F.taxesOf([Number(product.unit_price) - off])[0]), shipping: sending } });
        }
        check('wallet and transfer: nothing on the pages fails', [['GET', '/wallet']], [], [...new Set(page.broken)]);
        await page.context().close();
    }

    const books = artisan('world:reconcile');
    check('the books agree at the end of the market', [['POST', '/checkout-complete']], [], S.missedByTheBooks(books, S.intoTheWallet(S.HOME ?? 'SA')));
    if (!/Differences: 0/.test(books)) console.log(books);

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const table = [];
    for (const market of MARKETS.length ? MARKETS : Object.keys(S.OF)) {
        try { table.push(await theMarket(browser, market)); } catch (fault) { console.error(market, fault.stack.split('\n').filter((line) => !/node_modules/.test(line)).slice(0, 14).join('\n'));
            for (const page of browser.contexts().flatMap((context) => context.pages())) await shot(page, `stopped-${market}`).catch(() => {}); table.push({ market, checks: 0, faults: 'stopped' }); }
    }
    await browser.close();
    console.table(table);
    process.exit(table.every(({ faults }) => faults === 0) ? 0 : 1);
})();
