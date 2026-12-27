// The small addresses of the shop's panel that write or answer something and that no page led to in another script: each is sent what its page sends, by the seller who is
// signed in, and what the database holds afterwards (or what the answer carries) is what counts.
//
//   node tests/Browser/validation/h2-the-addresses-of-the-shop.js [--record] [--only=automation,screens] [--steps=RT-…]
const { BASE, PASSWORD, launch, visitor, rows, artisan } = require('./lib');
const fs = require('fs');
const path = require('path');
const { inThePanel } = require('./panels');
const { one, made, there, use, send, step, removes, sheet, holds, now, aPicture, run } = require('./addresses')({
    script: 'h2-the-addresses-of-the-shop', market: 'SA', role: 'vendor', home: '/vendor/dashboard',
});
const SHOP = 1;
let browser;
let page;
const rule = () => made('seller_automation_rules', { seller_id: SHOP, name: 'Tick rule', trigger: 'low_stock', action: 'hide_listing', trigger_settings: '{"threshold":1}', action_settings: '[]', scope: '[]', status: 'active', max_actions_per_run: 5, cooldown_minutes: 15, ...now });
const gone = (id) => { for (const [table, column] of [['seller_automation_actions', 'rule_id'], ['seller_automation_runs', 'rule_id'], ['seller_automation_rules', 'id']]) rows(`DELETE FROM ${table} WHERE ${column}=${id}`); };
const aProduct = one(`SELECT id FROM products WHERE user_id=${SHOP} AND added_by='seller' AND status=1 AND request_status=1 AND current_stock>5 AND (variation IS NULL OR variation IN ('','[]')) ORDER BY id LIMIT 1`);
const itsName = one(`SELECT name FROM products WHERE id=${aProduct}`);
const order = one(`SELECT MAX(id) FROM orders WHERE seller_id=${SHOP} AND seller_is='seller' AND order_status='delivered'`);
const rider = one(`SELECT MIN(id) FROM delivery_men WHERE seller_id=${SHOP}`);

const carried = one(`SELECT MAX(id) FROM orders WHERE delivery_man_id=${rider}`);

const groups = {
    automation: async () => {
        const id = rule();
        await step('RT-8d02aac936', 'a rule is changed', 'Tick changed', async () => {
            await send('PUT', `/vendor/automation/${id}`, { name: 'Tick changed', trigger: 'low_stock', action: 'hide_listing', 'trigger_settings[threshold]': 1, max_actions_per_run: 5, cooldown_minutes: 60 });

            return one(`SELECT name FROM seller_automation_rules WHERE id=${id}`);
        });
        await step('RT-72999855c0', 'a rule is paused and goes on again', ['paused', 'active'], async () => {
            const states = [];
            for (const status of ['paused', 'active']) {
                await send('PUT', `/vendor/automation/${id}/status`, { status });
                states.push(one(`SELECT status FROM seller_automation_rules WHERE id=${id}`));
            }

            return states;
        });
        const stock = one(`SELECT current_stock FROM products WHERE id=${aProduct}`);
        rows(`UPDATE products SET current_stock=1 WHERE id=${aProduct}`);
        artisan('cache:clear');
        await holds('RT-c0d881ed39', 'what a rule would do is shown before it does it', `/vendor/automation/${id}/preview`, () => itsName);
        await step('RT-0d9d677361', 'a rule is run by hand and hides what is nearly sold out', [0, 1], async () => {
            await send('POST', `/vendor/automation/${id}/run`);

            return [Number(one(`SELECT status FROM products WHERE id=${aProduct}`)), Number(one(`SELECT COUNT(*) FROM seller_automation_actions WHERE rule_id=${id} AND subject_id=${aProduct} AND status='applied'`))];
        });
        await holds('RT-a95c0d2b74', 'what the rules did is in their history', `/vendor/automation/history?run=${one(`SELECT MAX(id) FROM seller_automation_runs WHERE rule_id=${id}`)}`, () => itsName);
        await holds('SC-df5c8dad65', 'the rules of the shop are listed', '/vendor/automation', () => one(`SELECT name FROM seller_automation_rules WHERE id=${id}`));
        await step('RT-3fd3d2516e', 'what a rule did is undone', [1, true], async () => {
            await send('POST', `/vendor/automation/history/${one(`SELECT id FROM seller_automation_actions WHERE rule_id=${id} AND subject_id=${aProduct}`)}/revert`);

            return [Number(one(`SELECT status FROM products WHERE id=${aProduct}`)), Boolean(one(`SELECT reverted_at FROM seller_automation_actions WHERE rule_id=${id} AND subject_id=${aProduct}`))];
        });
        rows(`UPDATE products SET current_stock=${stock}, status=1 WHERE user_id=${SHOP} AND id=${aProduct}`);
        await step('RT-7289202ed9', 'a rule is deleted', [1, 0], async () => {
            const before = there('seller_automation_rules', id);
            await send('DELETE', `/vendor/automation/${id}`);

            return [before, there('seller_automation_rules', id)];
        });
        gone(id);
    },
    riders: async () => {
        await removes('RT-55f3588268', 'a rider of the shop is deleted', 'delivery_men', { seller_id: SHOP, f_name: 'Tick', l_name: 'Rider', email: 'tick.rider@world.test', phone: '+966500000777', password: 'x', is_active: 1, ...now }, 'DELETE', '/vendor/delivery-man/delete/{id}');
        await sheet('RT-9ea11b841d', 'the riders of the shop are downloaded', '/vendor/delivery-man/export', () => one(`SELECT f_name FROM delivery_men WHERE id=${rider}`));
        const review = made('reviews', { product_id: 0, customer_id: 1, delivery_man_id: rider, order_id: order, comment: 'Tick came early', rating: 5, status: 1, ...now });
        await holds('RT-728c812492', 'what customers said of a rider is listed', `/vendor/delivery-man/rating/${rider}`, () => 'Tick came early');
        rows(`DELETE FROM reviews WHERE id=${review}`);
        const asked = made('withdraw_requests', { delivery_man_id: rider, seller_id: SHOP, amount: 17.25, approved: 0, ...now });
        const its = one(`SELECT f_name FROM delivery_men WHERE id=${rider}`);
        await step('RT-07f317b198', 'what the riders asked to be paid is filtered', [true, true], async () => {
            const { json } = await send('POST', '/vendor/delivery-man/withdraw/index', { status: 'pending' }, { asked: true });

            return [json?.count === Number(one(`SELECT COUNT(*) FROM withdraw_requests WHERE seller_id=${SHOP} AND delivery_man_id IS NOT NULL AND approved=0`)), String(json?.view).includes(its)];
        });
        await sheet('RT-2421d3d548', 'what the riders asked to be paid is downloaded', '/vendor/delivery-man/withdraw/export?status=pending', () => its);
        rows(`DELETE FROM withdraw_requests WHERE id=${asked}`);
        await step('RT-36a02b0309', 'the shop takes the cash a rider carries', [50, 30], async () => {
            const wallet = one(`SELECT id FROM deliveryman_wallets WHERE delivery_man_id=${rider}`) || made('deliveryman_wallets', { delivery_man_id: rider, cash_in_hand: 0, ...now });
            const kept = one(`SELECT cash_in_hand FROM deliveryman_wallets WHERE id=${wallet}`);
            rows(`UPDATE deliveryman_wallets SET cash_in_hand=50 WHERE id=${wallet}`);
            const before = Number(one(`SELECT cash_in_hand FROM deliveryman_wallets WHERE id=${wallet}`));
            await send('POST', `/vendor/delivery-man/wallet/cash-collect/${rider}`, { amount: 20 });
            const after = Number(one(`SELECT cash_in_hand FROM deliveryman_wallets WHERE id=${wallet}`));
            rows(`UPDATE deliveryman_wallets SET cash_in_hand=${kept} WHERE id=${wallet}`);

            return [before, after];
        });
        await holds('MN-8898b158f1', 'the wallet of a rider opens from their page', `/vendor/delivery-man/wallet/index/${rider}`, () => its);
        await holds('MN-07f5d825d7,SC-7392ac30fd', 'what a rider earned opens from their page', `/vendor/delivery-man/wallet/earning/${rider}`, () => carried);
        await holds('MN-915c8b1e8d', 'the orders of a rider open from their page', `/vendor/delivery-man/wallet/order-history/${rider}`, () => carried);
        await holds('SC-426f6200e1', 'the steps of an order are shown', `/vendor/delivery-man/wallet/order-history-status/${carried}`, () => 'timeline');
    },
    shop: async () => {
        await step('RT-70e892cc5e', 'the shop chooses how delivery is charged', ['category_wise', 'order_wise'], async () => {
            const kept = one(`SELECT shipping_type FROM shipping_types WHERE seller_id=${SHOP}`);
            const kinds = [];
            for (const shippingType of ['category_wise', 'order_wise']) {
                await send('POST', '/vendor/business-settings/shipping-type/index', { shippingType }, { asked: true });
                kinds.push(one(`SELECT shipping_type FROM shipping_types WHERE seller_id=${SHOP}`));
            }
            if (kept) rows(`UPDATE shipping_types SET shipping_type='${kept}' WHERE seller_id=${SHOP}`);

            return kinds;
        });
        await step('RT-c7b8cafda6', 'a way to deliver is changed', ['Tick way', 21], async () => {
            const method = made('shipping_methods', { creator_id: SHOP, creator_type: 'seller', title: 'Tick', cost: 10, duration: '2', status: 1, ...now });
            await send('POST', `/vendor/business-settings/shipping-method/update/${method}`, { title: 'Tick way', duration: '3', cost: 21 });
            const [row] = rows(`SELECT title, cost FROM shipping_methods WHERE id=${method}`);
            rows(`DELETE FROM shipping_methods WHERE id=${method}`);

            return [row.title, Number(row.cost)];
        });
        const setup = one(`SELECT id FROM stock_clearance_setups WHERE setup_by='vendor' AND user_id=${SHOP}`);
        await holds('SC-19c6e2bfa2', 'a product is looked for to put in the clearance sale', `/vendor/clearance-sale/search?searchValue=${encodeURIComponent(itsName)}`, () => itsName);
        await step('RT-7051a44814', 'every product is taken out of the clearance sale', [true, 0], async () => {
            const count = () => Number(one(`SELECT COUNT(*) FROM stock_clearance_products WHERE added_by='vendor' AND user_id=${SHOP}`));
            made('stock_clearance_products', { added_by: 'vendor', product_id: aProduct, setup_id: setup, user_id: SHOP, is_active: 1, discount_type: 'percentage', discount_amount: 5, ...now });
            const before = count();
            await send('DELETE', '/vendor/clearance-sale/clearance-products-delete');

            return [before > 0, count()];
        });
        await step('RT-e65dc7efed', 'the preview file of a digital product is taken off', [true, null], async () => {
            const kept = one(`SELECT preview_file FROM products WHERE id=${aProduct}`);
            rows(`UPDATE products SET preview_file='tick.pdf' WHERE id=${aProduct}`);
            artisan('cache:clear');
            const { json } = await send('POST', '/vendor/products/delete-preview-file', { product_id: aProduct }, { asked: true });
            const after = one(`SELECT preview_file FROM products WHERE id=${aProduct}`);
            if (kept && kept !== 'NULL') rows(`UPDATE products SET preview_file='${kept}' WHERE id=${aProduct}`);

            return [json?.status === 1, after === 'NULL' ? null : after];
        });
        await step('RT-cec99d5237,RT-4acd438e0f', 'a page is pinned to the side of the panel, and let go', [true, true, false], async () => {
            const listed = async () => (await send('GET', '/vendor/v2/sidebar-pins')).text.includes('tick-page');
            const { status } = await send('POST', '/vendor/v2/sidebar-pins/toggle', { id: 'tick-page', action: 'add' }, { asked: true });
            const pinned = await listed();
            await send('POST', '/vendor/v2/sidebar-pins/toggle', { id: 'tick-page', action: 'remove' }, { asked: true });

            return [status === 200, pinned, await listed()];
        });
        await step('RT-68ffaf3c57', 'the seller chooses how close the rows stand', [true, true], async () => {
            const shown = [];
            for (const value of ['compact', 'comfortable']) {
                await send('GET', `/vendor/preferences/density?value=${value}`);
                shown.push((await send('GET', '/vendor/overview')).text.includes(`data-density="${value}"`));
            }

            return shown;
        });
        await step('RT-1476084c98', 'the seller turns the page to the other side and back', ['ltr', 'rtl'], async () => {
            const sides = [];
            for (const value of ['ltr', 'rtl']) {
                await send('GET', `/vendor/preferences/direction?value=${value}`);
                sides.push((await send('GET', '/vendor/overview')).text.match(/<html[^>]*\bdir="(\w+)"/)?.[1]);
            }

            return sides;
        });
        await step('RT-e2a920dfe2', 'the account the shop is paid to is asked for before it is changed', [true, true], async () => {
            const info = one(`SELECT id FROM vendor_withdraw_method_infos WHERE user_id=${SHOP} LIMIT 1`);
            const { json } = await send('GET', `/vendor/shop/payment-information/edit/${info}`);

            return [json?.status, [json?.data].flat().concat(json?.data?.data || []).some((row) => Number(row?.id) === Number(info))];
        });
        await step('RT-fafa53cccb,SC-60e21a1cf2', 'the fields of a way to be paid are drawn when it is chosen', [true, true], async () => {
            const { json } = await send('GET', '/vendor/shop/payment-information/dynamic-fields?id=1');

            return [json?.status, /<input/.test(json?.htmlView || '')];
        });
    },
    counts: async () => {
        await step('RT-4a35487c40', 'the bell counts the orders nobody has opened', true, async () => {
            const { json } = await send('GET', '/vendor/get-order-data');

            return json?.data?.new_order === Number(one(`SELECT COUNT(*) FROM orders WHERE seller_is='seller' AND seller_id=${SHOP} AND checked=0`));
        });
        await step('RT-a3ee9f8614', 'a new message is told once', [1, 0], async () => {
            rows(`UPDATE chattings SET seen_notification=1 WHERE seller_id=${SHOP}`);
            const line = made('chattings', { user_id: 1, seller_id: SHOP, message: 'Tick asks', attachment: '[]', sent_by_customer: 1, seen_by_customer: 1, seen_by_seller: 0, status: 1, notification_receiver: 'seller', seen_notification: 0, ...now });
            const told = [];
            for (let turn = 0; turn < 2; turn++) told.push(Number((await send('GET', '/vendor/messages/new-notification')).json?.newMessagesExist));
            rows(`DELETE FROM chattings WHERE id=${line}`);

            return told;
        });
        await step('RT-7f1af1c1d0', 'the shop is told which products are nearly sold out', 200, async () => (await send('GET', '/vendor/products/stock-limit-status?status=1')).status);
        await step('RT-a55e69780f,SC-28f2ce076b', 'what was earned is drawn for the year', true, async () => String((await send('GET', '/vendor/dashboard/earning-statistics?type=yearEarn')).json?.view).includes('earn'));
        await step('RT-177c7b5e84,SC-ba422cb818', 'the orders are counted for the period that is chosen', true, async () => {
            const { json } = await send('GET', '/vendor/dashboard/order-status/overall');

            return String(json?.view).includes(String(one(`SELECT COUNT(*) FROM orders WHERE seller_is='seller' AND seller_id=${SHOP} AND order_status='pending'`)));
        });
    },
    sheets: async () => {
        await sheet('RT-375b0254de', 'the products of the shop are downloaded', '/vendor/products/export-excel/approved', () => itsName);
        await sheet('RT-b267500c30', 'the report of all products is downloaded', '/vendor/report/all-product-excel?date_type=this_year', () => itsName);
        await sheet('RT-a259a98229', 'the report of the orders is downloaded', '/vendor/report/order-report-excel?date_type=this_month', () => one(`SELECT MAX(id) FROM orders WHERE seller_id=${SHOP} AND seller_is='seller' AND YEAR(created_at)=YEAR(NOW()) AND MONTH(created_at)=MONTH(NOW())`));
        await sheet('RT-6ca7de4d36', 'the stock of the products is downloaded', '/vendor/report/product-stock-export', () => itsName);
        await sheet('RT-4bb23542ae', 'what the shop spent is downloaded', '/vendor/transaction/expense-transaction-export-excel?date_type=this_year', () => 'xf');
        const refund = one(`SELECT r.id FROM refund_requests r JOIN order_details d ON d.id=r.order_details_id WHERE d.seller_id=${SHOP} AND r.status='pending' LIMIT 1`);
        await sheet('RT-d0588a15ab', 'the refunds that were asked for are downloaded', '/vendor/refund/export/pending', () => (refund ? one(`SELECT order_id FROM refund_requests WHERE id=${refund}`) : 'xf'));
        await sheet('RT-42ba85e7c0', 'what customers wait for is downloaded', '/vendor/products/export-restock', () => 'xf');
    },
    screens: async () => {
        const insight = one(`SELECT id FROM seller_insights WHERE seller_id=${SHOP} AND resolved_at IS NULL ORDER BY id LIMIT 1`);
        await holds('RT-5d966f7c15,SC-e7f0edc580', 'the page of the shop for the marketplace is drawn', '/vendor/business-settings/seller-center', () => one(`SELECT name FROM shops WHERE seller_id=${SHOP} LIMIT 1`));
        await holds('RT-be59cc35a7,SC-0410cbc0b6', 'the shop reads how it is judged', '/vendor/business-settings/seller-scorecard', () => '%');
        await holds('RT-74b0905753,SC-eee00c6d2b', 'the page of help is drawn', '/vendor/help', () => '/vendor/');
        await holds('RT-a8d9910756,SC-8f084b4108', 'a problem of the shop is opened', `/vendor/issues/${insight}`, () => one(`SELECT id FROM seller_insights WHERE id=${insight}`));
        await holds('RT-dc1441d793,SC-a46a11b045', 'what the shop could do better is listed', '/vendor/opportunities', () => '/vendor/');
        await holds('RT-9fb4e1cfca', 'a product is found from the search of the panel', `/vendor/search?q=${encodeURIComponent(itsName)}`, () => itsName);
        await holds('SC-ad62fce87a', 'what was done in the shop is on record', '/vendor/audit', () => '/vendor/audit');
        await holds('SC-7b8601ef02', 'the tower of the shop shows its orders', '/vendor/control-tower', () => '/vendor/orders');
        await holds('SC-449df922b5', 'the first page of the shop names it', '/vendor/overview', () => one(`SELECT name FROM shops WHERE seller_id=${SHOP} LIMIT 1`));
        await holds('SC-9bf59979e9', 'the stock of a product is on the page of the stock', `/vendor/inventory?q=${encodeURIComponent(itsName)}`, () => itsName);
        await holds('SC-5b578c4049', 'the movements of the stock are listed', '/vendor/inventory/movements', () => '/vendor/inventory');
        await holds('SC-8333d7637c,SC-2d1abb3768', 'an order is found in the list of orders', `/vendor/orders?q=${order}`, () => order);
        await holds('SC-1db4384cd4', 'an order is opened', `/vendor/orders/${order}`, () => order);
        await step('SC-1fe02e42df', 'the labels of the orders that wait for a carrier are printed', [200, 'application/pdf', '%PDF'], async () => {
            const { status, headers, body } = await send('GET', '/vendor/orders/labels');

            return [status, headers['content-type'], body.subarray(0, 4).toString()];
        });
        await holds('SC-70a515fe9e,SC-9028a69960', 'the numbers of the shop are drawn for the period', '/vendor/analytics', () => one('SELECT DATE_SUB(CURDATE(), INTERVAL 29 DAY)'));
        const coupon = one(`SELECT id FROM coupons WHERE seller_id=${SHOP} ORDER BY id LIMIT 1`);
        await holds('SC-70a9a0b781', 'a coupon opened from the list shows its code', `/vendor/coupon/quick-view?id=${coupon}`, () => one(`SELECT code FROM coupons WHERE id=${coupon}`));
        await holds('SC-0f897f065f', 'a product is looked for to add to an order', `/vendor/orders/search-for-edit-order-product?order_id=${order}&searchValue=${encodeURIComponent(itsName)}`, () => itsName);
        await holds('SC-f8abc744fb', 'a product is looked for on the page of offers', `/vendor/products/search?searchValue=${encodeURIComponent(itsName)}`, () => itsName);
        await holds('SC-e628c2ad98', 'the labels of a product are drawn', `/vendor/products/barcode/${aProduct}?limit=4`, () => one(`SELECT code FROM products WHERE id=${aProduct}`));
        await holds('SC-3051b51a79', 'the stock of each kind of a product is asked for', `/vendor/products/get-variations?id=${aProduct}`, () => one(`SELECT current_stock FROM products WHERE id=${aProduct}`));
        await holds('SC-de20ce6842', 'the clearance sale of the shop is drawn with its form', '/vendor/clearance-sale', () => '/vendor/clearance-sale/');
        await step('RT-fe7d094a09', 'a paper the shop handed in is read again by the shop', [200, true], async () => {
            const file = path.join(path.dirname(process.env.WORLD_ARTISAN), 'storage/app/seller/kyc/tick-shop.png');
            fs.mkdirSync(path.dirname(file), { recursive: true });
            fs.writeFileSync(file, aPicture.buffer);
            const row = made('seller_verification_documents', { seller_id: SHOP, document_type: 'commercial_registration', file_path: 'tick-shop.png', country: 'SA', status: 'pending', ...now });
            const { status, body } = await send('GET', `/vendor/business-settings/seller-verification/document/${row}`);
            rows(`DELETE FROM seller_verification_documents WHERE id=${row}`);
            fs.rmSync(file);

            return [status, body.equals(aPicture.buffer)];
        });
    },
    staff: async () => {
        await step('RT-f97016e2c5,RT-1afb67da2c,SC-5ae259a8a3', 'someone who works for a shop signs in at their own door, meets what they may not open, and signs out', [true, 403, true], async () => {
            const worker = one("SELECT email FROM seller_staff WHERE status='active' AND seller_id=21 ORDER BY id LIMIT 1") || one("SELECT email FROM seller_staff WHERE status='active' ORDER BY id LIMIT 1");
            const theirs = await visitor(browser);
            await theirs.goto(`${BASE}/vendor/staff-auth/login`);
            await theirs.fill('[name=email]', worker);
            await theirs.fill('[name=password]', PASSWORD);
            await Promise.all([theirs.waitForNavigation(), theirs.locator('[name=password]').press('Enter')]);
            const inside = !theirs.url().includes('staff-auth');
            const answers = await Promise.all(['/vendor/shop/index', '/vendor/shop/payment-information', '/vendor/business-settings/withdraw/index'].map(async (address) => (await theirs.request.get(BASE + address)).status()));
            await theirs.goto(`${BASE}/vendor/staff-auth/logout`);
            const out = theirs.url().includes('staff-auth/login');
            await theirs.context().close();

            return [inside, answers.includes(403) ? 403 : answers, out];
        });
    },
};

(async () => {
    browser = await launch();
    page = await use(await inThePanel(browser, 'seller1.sa@world.test'));
    await run(groups);
})();
