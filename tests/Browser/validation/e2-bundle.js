// A set of goods with its own price: a designer puts it in the shop of one market and publishes; the basket, the order and its lines carry what the set takes off, there and in no other
// market; when the look before it is put back, the price is the full one again.
//
//   w js e2-bundle.js [KW AE …] [--record]
const { BASE, launch, signIn, shot, rows, judge } = require('./lib');
const S = require('./shopper');

const markets = process.argv.slice(2).filter((said) => S.OF[said]);
const PERCENT = 15;

(async () => {
    const browser = await launch();
    const [desk, chief] = [await signIn(browser, 'designer'), await signIn(browser, 'owner')];
    const all = [];
    for (const market of markets) {
        const { check, faults, count } = judge('e2-bundle', { market, device: 'the theme builder on a desktop 1440, the app by its API' });
        const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(S.OF[market].decimals));
        const country = market === 'SA' ? 'is null' : `= '${market}'`;
        const stands = () => rows(`select v.id, v.theme_id from theme_versions v join themes t on t.id = v.theme_id where t.is_active = 1 and t.storefront_country ${country} and v.status = 'published' order by v.id desc limit 1`)[0];
        const send = (address, fields, who = desk) => S.askPanel(who, `${BASE}/admin/theme/${address}`, fields);
        const draftOf = async (id) => { await send('version/duplicate', { version_id: id }); return rows(`select max(id) as id from theme_versions where theme_id = ${before.theme_id}`)[0].id; };
        // A run that was cut off leaves its set on sale: this one begins from the look before it.
        const { theme_id: theme } = stands();
        const [plainLook] = rows(`select id from theme_versions v where theme_id = ${theme} and status in ('published', 'archived') and not exists (select 1 from theme_sections s where s.theme_version_id = v.id and s.type = 'bundle') order by id desc limit 1`);
        const before = { id: plainLook.id, theme_id: theme };
        const token = await S.signIn(market, 'customer3');
        const goods = rows(`select id, name, unit_price, discount, discount_type, minimum_order_qty as least from products where storefront_country = '${market}' and status = 1 and added_by = 'admin' and product_type = 'physical' and current_stock > 3 and variation in ('[]', '') order by current_stock desc limit 2`);
        const fill = async (some) => {
            for (const line of (await S.ask(market, 'GET', '/cart', null, token)).said) await S.ask(market, 'DELETE', '/cart/remove', { key: line.id }, token);
            for (const { id, least } of some) await S.ask(market, 'POST', '/cart/add', { id, quantity: least }, token);
            const lines = (await S.ask(market, 'GET', '/cart', null, token)).said;
            const groups = [...new Set(lines.map((line) => line.cart_group_id))];
            const [method] = (await S.ask(market, 'GET', '/shipping-method/by-seller/1/admin', null, token)).said;
            for (const group of groups) await S.ask(market, 'POST', '/shipping-method/choose-for-order', { cart_group_id: group, id: method.id }, token);

            return lines.reduce((sum, line) => sum + (line.price - line.discount) * line.quantity, 0);
        };

        for (const page of [desk, chief]) await page.goto(`${BASE}/admin/theme?storefront=${market}`, { waitUntil: 'domcontentloaded' });
        if (Number(stands().id) !== Number(before.id)) await send('version/publish', { version_id: await draftOf(before.id) }, chief);
        const stood = stands();
        const plain = await fill(goods);

        const draft = await draftOf(before.id);
        const added = await send('builder/section/add', { version_id: draft, page: 'home', type: 'bundle' });
        const [section] = rows(`select id from theme_sections where theme_version_id = ${draft} and type = 'bundle' order by id desc limit 1`);
        if (!section) { check('the set: it is put on the first page', [['POST', '/admin/theme/builder/section/add']], true, JSON.stringify(added).slice(0, 200)); all.push({ market, checks: count(), faults: faults().length }); continue; }
        const saved = await send('builder/section/update', { section_id: section.id, 'settings[title]': 'مجموعة العناية', 'settings[product_ids]': goods.map(({ id }) => id).join(), 'settings[discount]': PERCENT });
        check('the set: a draft of it changes no price', [['POST', '/admin/theme/builder/section/add'], ['POST', '/admin/theme/builder/section/update']], coins(plain), coins(await fill(goods)), { note: JSON.stringify(saved).slice(0, 120) });
        await send('version/publish', { version_id: draft });
        const held = stands();
        await send('version/publish', { version_id: draft }, chief);
        const live = stands();
        check('the set: who draws a shop does not publish it, the owner does', [['POST', '/admin/theme/version/publish']], [Number(stood.id), Number(draft)], [Number(held.id), Number(live.id)]);

        const sold = await fill(goods);
        // The basket counts whole coins on every line, so its total may stand a coin a line away from the share of the sum.
        const near = (asked, found) => (Math.abs(asked - found) <= goods.length * 10 ** -S.OF[market].decimals + 1e-9 ? asked : found);
        const expected = plain * PERCENT / 100;
        check(`the set: ${PERCENT} of a hundred off both goods in the basket`, [['GET', '/api/v1/cart']], coins(plain - expected), near(coins(plain - expected), coins(sold)), { note: `the basket asks ${coins(sold)}` });
        const site = await (await browser.newContext({ locale: 'ar', viewport: { width: 1440, height: 900 } })).newPage();
        const page = await S.open(site, S.shopOf(market) || '/').catch(() => null);
        await site.locator('.ml-bundle').first().scrollIntoViewIfNeeded().catch(() => null);
        // The part comes into view with a movement: what it says is read once it stands still.
        await site.waitForTimeout(1500);
        const words = page && page.status() === 200 ? await site.locator('body').innerText() : '';
        check('the set: the first page says what the set costs', [['GET', '/']], true, S.amounts(words).some((figure) => Math.abs(figure - coins(sold)) < 0.0005), { actual: page ? `${page.status()} ${coins(sold)} is not among ${S.amounts(words).slice(0, 12)}` : 'the page did not open', evidence: await shot(site, `e2-bundle-${market}`) });
        await site.context().close();
        const [address] = (await S.ask(market, 'GET', '/customer/address/list', null, token)).said;
        const placed = await S.ask(market, 'GET', `/customer/order/place?address_id=${address.id}&billing_address_id=${address.id}`, null, token);
        const id = placed.said.order_ids?.[0];
        if (id) {
            const [order] = rows(`select order_amount, shipping_cost, total_tax_amount from orders where id = ${id}`);
            const kept = rows(`select sum(bundle_discount) as off, sum(price * qty - discount) as goods from order_details where order_id = ${id}`)[0];
            check('the set: the lines of the order keep what it took off, and the order asks for the rest', [['GET', '/api/v1/customer/order/place']], [coins(expected), coins(sold)], [near(coins(expected), coins(kept.off)), coins(order.order_amount - order.shipping_cost - order.total_tax_amount)], { note: `order ${id} of ${order.order_amount}, sending ${order.shipping_cost}, tax ${order.total_tax_amount}` });
        } else check('the set: it is ordered', [['GET', '/api/v1/customer/order/place']], true, S.words(placed));
        const alone = await fill(goods.slice(0, 1));
        const [{ asked }] = rows(`select round((price - discount) * quantity, ${S.OF[market].decimals}) as asked from carts where customer_id = (select id from users where email = 'customer3.${market.toLowerCase()}@world.test') and is_guest = 0 order by id desc limit 1`);
        check('the set: one of the two goods alone is at its full price', [['GET', '/api/v1/cart']], Number(asked), near(Number(asked), coins(alone)));

        const again = await draftOf(before.id);
        await send('version/publish', { version_id: again }, chief);
        const last = stands();
        check('the set: the look before it is put back, and the goods cost their full price', [['POST', '/admin/theme/version/duplicate'], ['POST', '/admin/theme/version/publish']], [Number(again), coins(plain)], [Number(last.id), coins(await fill(goods))]);
        await fill([]);
        all.push({ market, checks: count(), faults: faults().length });
    }
    await browser.close();
    console.table(all);
    process.exit(all.some(({ faults }) => faults) ? 1 : 0);
})();
