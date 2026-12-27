// The controls of the website that stand only in a certain state of an order, of a talk or of a review: the state is put there, the control is pressed, and what it did is read.
//
//   node tests/Browser/validation/e7-the-rest-of-the-shop.js [--record] [--only=orders,talks]
const { launch, visitor, rows, artisan, judge, BASE } = require('./lib');
const S = require('./shopper');
const { picture } = require('./pictures');

const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults } = judge('e7-the-rest-of-the-shop', { market: 'SA', device: 'desktop 1440' });
const id = (...ids) => ids.map((one) => ['id', one]);
const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
const HER = 1;
const NOTE = 'Tick '.repeat(60);
const open = async (page, address) => { await S.open(page, BASE + address); await S.ready(page); };
const at = (page, feature) => page.locator(`[data-feature~="${feature}"]`);
const tap = (locator) => locator.first().evaluate((element) => element.click(), null, { timeout: 8000 });
const seen = (page, selector) => page.locator(selector).first().waitFor({ state: 'visible', timeout: 8000 }).then(() => true, () => false);
/** One press and what came of it; a control that is not there is a fault of its own. */
const step = async (ids, scenario, expected, act) => {
    const found = await act().catch((fault) => `stopped: ${fault.message.split('\n')[0]}`);
    check(scenario, id(...ids.split(',')), expected, found);
};
/** The number `field` of what a table holds. */
const count = (question) => Number(one(question));

const groups = {
    async orders(browser) {
        const page = await visitor(browser);
        await S.signInOnTheSite(page, 'SA');
        const due = one(`SELECT id FROM orders WHERE customer_id=${HER} AND is_guest=0 AND edited_status=1 AND edit_due_amount>0 ORDER BY id LIMIT 1`);
        const mine = one(`SELECT phone FROM users WHERE id=${HER}`);
        rows(`UPDATE order_edit_histories SET order_due_payment_method=NULL WHERE order_id=${due}`);
        await step('BT-fe2d24d35d', 'what is still owed is paid from the list of orders: the window of the ways to pay opens', true, async () => {
            for (const turn of [1, 2, 3]) {
                await open(page, `/account-oder?page=${turn}`);
                if (await at(page, 'BT-fe2d24d35d').count()) break;
            }
            await tap(at(page, 'BT-fe2d24d35d'));

            return seen(page, '[id^="choosePaymentMethodModal-"].show');
        });
        await step('BT-f873cf795c', 'what is still owed is paid from the page of the order', true, async () => {
            await open(page, `/account-order-details?id=${due}`);
            await tap(at(page, 'BT-f873cf795c'));

            return seen(page, `#choosePaymentMethodModal-${due}.show`);
        });
        await step('BT-812ade7e89,BT-d090fe4add,BT-5f18c0eec7,BT-baa3f03ac6', 'the page that follows an order opens what was bought, and from there the ways to pay what is owed: the change to bring, and the fields of a transfer', [true, true, true, true], async () => {
            await open(page, `/track-order/result-view?order_id=${due}&phone_number=${encodeURIComponent(mine)}`);
            await tap(at(page, 'BT-d090fe4add'));
            const found = [await seen(page, '#order-details.show')];
            await tap(at(page, 'BT-812ade7e89'));
            found.push(await seen(page, '#payment-method-section'));
            await tap(at(page, 'BT-5f18c0eec7'));
            await page.waitForTimeout(700);
            found.push(!await page.locator('#bring_change_amount').evaluate((part) => part.classList.contains('show')));
            await tap(page.locator('#payment-method-section #pay_offline'));
            await tap(at(page, 'BT-baa3f03ac6'));
            await page.waitForTimeout(1500);

            return [...found, await seen(page, `#payment_method_field_${due} :is(input, textarea):visible`)];
        });
        const how = () => one(`SELECT order_due_payment_method FROM order_edit_histories WHERE order_id=${due} ORDER BY id DESC LIMIT 1`);
        const theWaysToPay = async () => {
            rows(`UPDATE order_edit_histories SET order_due_payment_method=NULL WHERE order_id=${due}`);
            await open(page, `/track-order/result-view?order_id=${due}&phone_number=${encodeURIComponent(mine)}`);
            await tap(at(page, 'BT-d090fe4add'));
            await seen(page, '#order-details.show');
            await tap(at(page, 'BT-812ade7e89'));
        };
        await step('FM-e1fc182e49', 'what is owed is sent as a bank transfer from the page that follows the order', 'offline_payment', async () => {
            await theWaysToPay();
            await tap(page.locator('#payment-method-section #pay_offline'));
            await tap(at(page, 'BT-baa3f03ac6'));
            const fields = page.locator(`#payment_method_field_${due} :is(input[type=text], input[type=number], textarea):visible`);
            await fields.first().waitFor();
            for (const field of await fields.all()) await field.fill('123456');
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), page.locator('#offline-payment-section form button[type=submit]:visible').first().click()]);

            return how();
        });
        await step('FM-8b60baa240', 'what is owed is left to be paid at the door from the page that follows the order', 'cash_on_delivery', async () => {
            await theWaysToPay();
            await tap(page.locator('#payment-method-section .cod-for-cart'));
            await page.waitForTimeout(500);
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), page.locator('#payment-method-section .payment-proceed-btn').first().click()]);

            return how();
        });
        rows(`UPDATE order_edit_histories SET order_due_payment_method=NULL WHERE order_id=${due}`);
        await step('BT-ea0757ff40,BT-087a72492b', 'who brings the order is on its own page, with the picture they left', [true, true], async () => {
            const order = one(`SELECT id FROM orders WHERE customer_id=${HER} AND is_guest=0 AND order_status='delivered' AND order_type='default_type' AND id IN (SELECT d.order_id FROM order_details d JOIN products p ON p.id=d.product_id WHERE p.product_type='physical') ORDER BY id LIMIT 1`);
            const was = one(`SELECT delivery_man_id FROM orders WHERE id=${order}`);
            rows(`UPDATE orders SET delivery_man_id=25, delivery_type='self_delivery' WHERE id=${order}`);
            rows(`INSERT INTO order_delivery_verifications (order_id,image,created_at,updated_at) VALUES (${order},'world-picture.webp',NOW(),NOW())`);
            await open(page, `/account-order-details?id=${order}`);
            await S.after(page, /delivery-man-info/, () => tap(at(page, 'BT-ea0757ff40')));
            await S.ready(page);
            const there = page.url().includes('delivery-man-info');
            await tap(at(page, 'BT-087a72492b'));
            const shown = await seen(page, '#lightbox, .lightbox');
            rows(`DELETE FROM order_delivery_verifications WHERE order_id=${order} AND image='world-picture.webp'`);
            rows(`UPDATE orders SET delivery_man_id=${was || 'NULL'} WHERE id=${order}`);

            return [there, shown];
        });
        const [bought] = rows(`SELECT o.id AS order_id, d.id AS line, d.product_id FROM orders o JOIN order_details d ON d.order_id=o.id WHERE o.customer_id=${HER} AND o.is_guest=0 AND o.order_status='delivered' AND d.product_id=2 AND d.refund_request=0 ORDER BY o.id LIMIT 1`);
        const said = () => rows(`SELECT id, rating, comment, attachment FROM reviews WHERE customer_id=${HER} AND product_id=${bought.product_id} AND order_id=${bought.order_id} AND delivery_man_id IS NULL`)[0];
        await step('FM-26b785baf5', 'what a customer thinks of a product is written in its window, with a picture', [4, true, 1], async () => {
            rows(`DELETE FROM reviews WHERE customer_id=${HER} AND product_id=${bought.product_id} AND order_id=${bought.order_id}`);
            rows(`UPDATE order_details SET delivery_status='delivered' WHERE id=${bought.line}`);
            await open(page, `/account-order-details?id=${bought.order_id}`);
            await page.evaluate((modal) => window.jQuery(modal).modal('show'), `#submitReviewModal${bought.line}`);
            const window_ = page.locator(`#submitReviewModal${bought.line}`);
            await window_.waitFor({ state: 'visible' });
            await window_.locator('input[name="star-radio"][value="4"]').evaluate((star) => star.click());
            await window_.locator('textarea[name=comment]').fill(NOTE);
            await window_.locator('input[type=file]').first().setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(300) });
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), window_.locator('button[type=submit]').click()]);
            const it = said();

            return [Number(it?.rating), it?.comment.startsWith('Tick'), JSON.parse(it?.attachment || '[]').length];
        });
        await step('BT-825124dc7b,BT-a7eb7d41a3', 'what was written stands on the page of the reviews: its picture grows, and it can be corrected', [true, true], async () => {
            await open(page, `/account-order-details-reviews?id=${bought.order_id}`);
            await tap(at(page, 'BT-a7eb7d41a3'));
            const grown = await seen(page, '#lightbox');
            await open(page, `/account-order-details-reviews?id=${bought.order_id}`);
            await tap(at(page, 'BT-825124dc7b'));

            return [grown, await seen(page, '[id^="submitReviewModal"].show')];
        });
        await step('BT-f990797900,BT-eaa4985562', 'a long word of a customer and a long answer of the shop open whole', [true, true], async () => {
            const review = said().id;
            rows(`UPDATE reviews SET status=1 WHERE id=${review}`);
            rows(`INSERT INTO review_replies (review_id,added_by_id,added_by,reply_text,created_at,updated_at) VALUES (${review},1,'seller','${NOTE}',NOW(),NOW())`);
            artisan('cache:clear');
            await open(page, `/product/${one(`SELECT slug FROM products WHERE id=${bought.product_id}`)}`);
            const opened = [];
            await tap(page.locator('[data-toggle="tab"][href="#reviews"]'));
            for (const [feature, modal] of [['BT-f990797900', 'reviewCommentModal'], ['BT-eaa4985562', 'reviewReplyModal']]) {
                await tap(at(page, feature));
                opened.push(await seen(page, `[id^="${modal}"].show`));
                await page.evaluate(() => window.jQuery('.modal.show').modal('hide'));
                await page.waitForTimeout(600);
            }
            rows(`DELETE FROM review_replies WHERE review_id=${review}`);

            return opened;
        });
        await step('FM-16922df9a3', 'money back is asked for on its own page', [1, 'pending', true], async () => {
            await open(page, `/refund-request/${bought.line}`);
            await page.fill('#refund-reason', 'Tick reason');
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), page.locator('form[action*="refund-store"] button[type=submit]').first().click()]);
            const [asked] = rows(`SELECT id, status, refund_reason FROM refund_requests WHERE order_details_id=${bought.line} ORDER BY id DESC LIMIT 1`);
            const found = [asked ? 1 : 0, asked?.status, asked?.refund_reason === 'Tick reason'];
            if (asked) rows(`DELETE FROM refund_requests WHERE id=${asked.id}`);
            rows(`UPDATE order_details SET refund_request=0 WHERE id=${bought.line}`);

            return found;
        });
    },
    async checkout(browser) {
        const page = await visitor(browser);
        const [road] = rows("SELECT value FROM business_settings WHERE type='shipping_method'");
        rows("UPDATE business_settings SET value='sellerwise_shipping' WHERE type='shipping_method'");
        artisan('cache:clear');
        await S.signInOnTheSite(page, 'SA');
        rows(`DELETE FROM carts WHERE customer_id=${HER} AND is_guest=0`);
        const [goods] = rows('SELECT slug FROM products WHERE id=2');
        await S.intoTheBasket(page, 'SA', goods.slug);
        await step('BT-e6829d848b,FL-dba50792b7', 'the way to deliver is chosen in the basket, and a word for the shop is written there', [true, 'Tick note'], async () => {
            await open(page, '/shop-cart');
            await tap(at(page, 'BT-e6829d848b'));
            const ways = page.locator('.setShippingIdFunctionCartDetails:visible');
            const opened = await ways.first().waitFor({ timeout: 8000 }).then(() => true, () => false);
            const wanted = await ways.nth(1).getAttribute('data-id');
            await ways.nth(1).click();
            await page.waitForTimeout(3000);
            const kept = one(`SELECT shipping_method_id FROM cart_shippings WHERE cart_group_id IN (SELECT cart_group_id FROM carts WHERE customer_id=${HER} AND is_guest=0) ORDER BY id DESC LIMIT 1`);
            await open(page, '/shop-cart');
            await at(page, 'FL-dba50792b7').locator('textarea').fill('Tick note');

            return [opened && String(kept) === String(wanted), await at(page, 'FL-dba50792b7').locator('textarea').inputValue()];
        });
        rows(`UPDATE business_settings SET value='${road.value}' WHERE type='shipping_method'`);
        const billed = one("SELECT value FROM business_settings WHERE type='billing_input_by_customer'");
        rows("UPDATE business_settings SET value='1' WHERE type='billing_input_by_customer'");
        artisan('cache:clear');
        await step('BT-53461e4a3d,SC-1c68e5611b', 'the basket leads on to the address', true, async () => {
            await S.after(page, /checkout-details/, () => tap(at(page, 'BT-53461e4a3d')));
            await S.ready(page);

            return page.url().includes('checkout-details');
        });
        await step('BT-b813aface9,FM-2b4facd03b,FM-d9aa372213,BT-3d353c9921,SC-a765876387', 'a saved address is chosen, another is written for the bill, and both go on to the payment', [true, true, true], async () => {
            await tap(at(page, 'BT-b813aface9'));
            const listed = await seen(page, '.dropdown-menu.show .select_shipping_address');
            await tap(page.locator('.dropdown-menu.show .select_shipping_address'));
            const same = page.locator('#same_as_shipping_address');
            if (await same.count() && await same.isChecked()) await tap(same);
            const bill = await seen(page, '#hide_billing_address');
            for (const [field, value] of [['#billing_contact_person_name', 'Tick Payer'], ['#billing_phone', '500000001'], ['#billing_contact_email', 'tick@world.test'], ['#billing_city', 'الرياض'], ['#billing_zip', '12345'], ['#billing_address', 'Invented street 9']]) if (await page.locator(`${field}:visible`).count()) await page.fill(field, value);
            await S.after(page, /checkout-payment/, () => tap(page.locator('.action-checkout-function:visible, .proceed_to_next_button:visible')));
            await S.ready(page);

            return [listed, bill, page.url().includes('checkout-payment')];
        });
        rows(`UPDATE business_settings SET value='${billed}' WHERE type='billing_input_by_customer'`);
        artisan('cache:clear');
        await step('BT-d2b62b3850', 'the change the rider should bring is opened and closed', true, async () => {
            for (const box of await page.locator('.payment-input-checkbox').all()) await box.check({ force: true });
            await page.locator('#cash_on_delivery').check({ force: true });
            await page.waitForTimeout(700);
            const open_ = () => page.locator('#bring_change_amount').evaluate((part) => part.classList.contains('show'));
            const before = await open_();
            await tap(at(page, 'BT-d2b62b3850'));
            await page.waitForTimeout(700);

            return before !== await open_();
        });
        await step('BT-3b571ae2da,BT-c4a8d40647,FM-906c5496fe,BT-d37459c24f', 'a bank transfer opens its fields, is closed, is opened again and places the order', [true, true, 'offline_payment', 1], async () => {
            const before = count(`SELECT COUNT(*) FROM orders WHERE customer_id=${HER} AND is_guest=0`);
            await page.locator('#pay_offline').check({ force: true });
            await tap(at(page, 'BT-3b571ae2da'));
            const opened = await seen(page, '#selectPaymentMethod form [data-feature~="BT-c4a8d40647"]');
            await tap(at(page, 'BT-c4a8d40647'));
            const closed = await page.locator('#selectPaymentMethod').waitFor({ state: 'hidden', timeout: 5000 }).then(() => true, () => false);
            await page.waitForTimeout(500);
            await tap(at(page, 'BT-3b571ae2da'));
            const fields = page.locator('#selectPaymentMethod form input[type=text]:visible');
            await fields.first().waitFor();
            for (const field of await fields.all()) await field.fill('123456');
            await S.after(page, (url) => !url.pathname.includes('checkout-payment'), () => tap(at(page, 'BT-d37459c24f')));

            return [opened, closed, one(`SELECT payment_method FROM orders WHERE customer_id=${HER} AND is_guest=0 ORDER BY id DESC LIMIT 1`), count(`SELECT COUNT(*) FROM orders WHERE customer_id=${HER} AND is_guest=0`) - before];
        });
        await step('FM-a99ade3b0c', 'a payment by card is asked for with the amount of the basket', [1, 'paytabs'], async () => {
            await S.intoTheBasket(page, 'SA', goods.slug);
            await S.toTheAddress(page, 'SA');
            await S.toThePayment(page);
            const before = count('SELECT COUNT(*) FROM payment_requests');
            await page.locator('input[type=radio]#paytabs').check({ force: true });
            await Promise.all([page.waitForNavigation({ timeout: 20000 }).catch(() => {}), tap(page.locator('.action-checkout-function:visible, .proceed_to_next_button:visible'))]);
            await page.waitForTimeout(2000);

            return [count('SELECT COUNT(*) FROM payment_requests') - before, one('SELECT payment_method FROM payment_requests ORDER BY created_at DESC LIMIT 1')];
        });
        rows(`DELETE FROM carts WHERE customer_id=${HER} AND is_guest=0`);
    },
    async guests(browser) {
        const page = await visitor(browser);
        await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
        const buy = async (...products) => {
            for (const product of products) await S.intoTheBasket(page, 'SA', one(`SELECT slug FROM products WHERE id=${product}`));
            await S.toTheAddress(page, 'SA');
            await S.writeAddress(page, 'SA', { name: 'Tick Guest', number: 71, email: 'tick.guest@world.test' });
            await S.toThePayment(page);
            await S.payOnTheSite.cash(page);
            await S.ready(page);
        };
        const copied = async (feature) => { await tap(at(page, feature)); await page.waitForTimeout(500); return page.evaluate(() => navigator.clipboard.readText()); };
        await step('BT-e1eb28e40c,EX-8e8122f1ce', 'a guest who buys from two shops copies the number of each order and brings its invoice', [true, true], async () => {
            await buy(2, 653);
            const said = await copied('BT-e1eb28e40c');
            const invoice = await page.request.get(await at(page, 'EX-8e8122f1ce').first().getAttribute('href'));

            return [rows('SELECT id FROM orders ORDER BY id DESC LIMIT 2').some((order) => said.includes(String(order.id))), (await invoice.body()).subarray(0, 4).toString() === '%PDF'];
        });
        await step('BT-b25a8e0405', 'a guest who bought once copies the number of the order', true, async () => {
            await buy(2);

            return (await copied('BT-b25a8e0405')).includes(String(one('SELECT MAX(id) FROM orders')));
        });
    },
    async files(browser) {
        const page = await visitor(browser);
        await S.signInOnTheSite(page, 'SA');
        rows("UPDATE order_details SET digital_file_after_sell='world-after-sell.pdf' WHERE id=51997");
        await step('EX-af7f7aaa0b', 'a file made after the sale is brought from the order', true, async () => {
            await open(page, '/account-order-details?id=124011');
            const [answer] = await Promise.all([page.waitForResponse((said) => said.url().includes('digital-product-download')), tap(at(page, 'EX-af7f7aaa0b'))]);
            const said = await answer.json();

            return Boolean(said.file_path || said.status === 1);
        });
        await step('FL-5798f82084,BT-457c69ccfa,BT-087b81cfbd,SC-c503ec22e8', 'who bought at the till finds the files by the number of the order and the e-mail; what is not there yet is said', [true, true], async () => {
            const lines = rows('SELECT id FROM order_details WHERE order_id=124011');
            rows("UPDATE order_details SET digital_file_after_sell=NULL WHERE id=51997");
            rows("UPDATE order_details SET product_details=REPLACE(product_details,'world-book.pdf','gone.pdf') WHERE id=51996");
            await open(page, '/digital-product-download-pos');
            const form = at(page, 'FL-5798f82084');
            await form.locator('[name=order_id]').fill('124011');
            await form.locator('[name=email]').fill('customer1.sa@world.test');
            await S.after(page, (url) => url.searchParams.has('order_id'), () => form.locator('[name=email]').press('Enter'));
            await S.ready(page);
            const notYet = lines.length > 0 && await at(page, 'BT-087b81cfbd').count() > 0;
            const notThere = await at(page, 'BT-457c69ccfa').count() > 0;
            rows("UPDATE order_details SET product_details=REPLACE(product_details,'gone.pdf','world-book.pdf') WHERE id=51996");
            rows('UPDATE order_details SET digital_file_after_sell=\'world-after-sell.pdf\' WHERE id=51997');

            return [notYet, notThere];
        });
        await step('EX-f540dee3da', 'the file a shop shows before the sale is brought', 200, async () => {
            const [product] = rows('SELECT id, slug, preview_file, preview_file_storage_type FROM products WHERE id=16003');
            rows("UPDATE products SET preview_file='world-notes.zip' WHERE id=16003");
            artisan('cache:clear');
            await open(page, `/product/${product.slug}`);
            await tap(page.locator('.product-preview-modal-text'));
            const link = await at(page, 'EX-f540dee3da').first().getAttribute('href', { timeout: 8000 });
            rows(`UPDATE products SET preview_file=${product.preview_file && product.preview_file !== 'NULL' ? `'${product.preview_file}'` : 'NULL'} WHERE id=16003`);
            artisan('cache:clear');

            return (await page.request.get(link)).status();
        });
    },
    async product(browser) {
        const page = await visitor(browser);
        const quantity = () => count("SELECT IFNULL(SUM(quantity),0) FROM carts WHERE product_id=2 AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)");
        const [goods] = rows('SELECT slug, name, bought_together_ids AS companions FROM products WHERE id=2');
        const sticky = page.locator('.product-details-sticky-section');
        await step('BT-478c52e710,BT-a95d8d86e0,FL-5e22603d59', 'the bar that follows the page counts up and down and puts the product in the basket', [2, 1, 2], async () => {
            await open(page, `/product/${goods.slug}`);
            await page.mouse.wheel(0, 2500);
            await page.waitForTimeout(2000);
            const number = async () => { await page.waitForTimeout(2500); return Number(await sticky.locator('[name=quantity]').inputValue()); };
            await tap(at(page, 'BT-478c52e710'));
            const more = await number();
            await tap(at(page, 'BT-a95d8d86e0'));
            const less = await number();
            await tap(at(page, 'BT-478c52e710'));
            await number();
            const before = quantity();
            await tap(at(page, 'FL-5e22603d59').locator('.product-add-to-cart-button'));
            await page.waitForTimeout(3000);

            return [more, less, quantity() - before];
        });
        await step('BT-c26fe80438,FL-848328dd90', 'a product is seen in a window over the page: its number goes up and it goes to the basket', [2, true], async () => {
            await open(page, '/products?data_from=latest');
            await tap(page.locator('.action-product-quick-view'));
            const window_ = page.locator('#quick-view');
            await at(page, 'BT-c26fe80438').first().waitFor({ timeout: 10000 });
            await page.waitForTimeout(2000);
            await tap(at(page, 'BT-c26fe80438'));
            await page.waitForTimeout(2500);
            const number = Number(await window_.locator('[name=quantity]').first().inputValue());
            const kept = () => count('SELECT COUNT(*) FROM carts');
            const before = kept();
            await tap(window_.locator('.product-add-to-cart-button'));
            await page.waitForTimeout(3000);

            return [number, kept() > before];
        });
        await step('BT-53c0bc178c', 'a name offered under the search box opens its results', true, async () => {
            await open(page, '/');
            const box = page.locator('.search-bar-input:visible').first();
            await box.pressSequentially(goods.name.slice(0, 5), { delay: 60 });
            await at(page, 'BT-53c0bc178c').first().waitFor({ timeout: 10000 });
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), tap(at(page, 'BT-53c0bc178c'))]);

            return page.url().includes('data_from=search') && await page.locator('.product-card, [class*=product]').count() > 0;
        });
        await step('FL-942379e4e9', 'what goes with a product is added to the basket from its card', 1, async () => {
            const other = 40;
            rows(`UPDATE products SET bought_together_ids='${other}' WHERE id=2`);
            artisan('cache:clear');
            await open(page, `/product/${goods.slug}`);
            const kept = () => count(`SELECT COUNT(*) FROM carts WHERE product_id=${other} AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)`);
            const before = kept();
            await tap(page.locator('.bt-item, .bt-panel article').filter({ has: page.locator('[data-feature~="FL-942379e4e9"]') }).locator('.product-add-to-cart-button'));
            await page.waitForTimeout(3000);

            return kept() - before;
        });
        rows(`UPDATE products SET bought_together_ids=${goods.companions && goods.companions !== 'NULL' ? `'${goods.companions}'` : 'NULL'} WHERE id=2`);
    },
    async phone(browser) {
        const [links] = rows("SELECT value FROM business_settings WHERE type='app_deep_link'");
        rows(`UPDATE business_settings SET value='{"playstore_redirect_url":"http:\\/\\/127.0.0.1\\/google","app_store_redirect_url":"http:\\/\\/127.0.0.1\\/apple","android_package_name":"test.world.app","ios_bundle_id":"test.world.app"}' WHERE type='app_deep_link'`);
        artisan('cache:clear');
        await step('BT-307814d411', 'on a phone the page offers the app, and the button goes to its shop', true, async () => {
            const context = await browser.newContext({ viewport: { width: 390, height: 844 }, userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130 Mobile Safari/537.36' });
            const page = await context.newPage();
            const asked = [];
            await context.route('http://127.0.0.1/google**', (route) => { asked.push(route.request().url()); return route.fulfill({ body: 'the shop of apps' }); });
            await page.goto(`${BASE}/`, { waitUntil: 'load' });
            await tap(at(page, 'BT-307814d411'));
            await page.waitForTimeout(3000);
            await context.close();

            return asked.length > 0;
        });
        rows(`UPDATE business_settings SET value='${links.value.replace(/\\/g, '\\\\')}' WHERE type='app_deep_link'`);
        artisan('cache:clear');
    },
    async links(browser) {
        const page = await visitor(browser);
        const keep = rows("SELECT type, value FROM business_settings WHERE type LIKE 'blog_feature_download%' OR type='download_vendor_app'");
        const says = (type, value) => rows(`INSERT INTO business_settings (type, value, created_at, updated_at) VALUES ('${type}', '${value}', NOW(), NOW()) ON DUPLICATE KEY UPDATE value=VALUES(value)`);
        const mine = ['blog_feature_download_app_status', 'blog_feature_download_google_app_button_status', 'blog_feature_download_apple_app_button_status', 'blog_feature_download_app_title', 'download_vendor_app'];
        if (keep.length === 0) {
            for (const type of mine.slice(0, 3)) says(type, '1');
            says(mine[3], '{"en":"Tick app","sa":"Tick app"}');
            says(mine[4], '{"status":1,"title":"Tick","sub_title":"Tick","download_google_app":"http:\\/\\/127.0.0.1\\/google","download_google_app_status":1,"download_apple_app":"http:\\/\\/127.0.0.1\\/apple","download_apple_app_status":1}');
        }
        artisan('cache:clear');
        const leads = (feature) => at(page, feature).first().getAttribute('href', { timeout: 8000 });
        await step('EX-52bf50ad5c,EX-fb86568656', 'the blog offers the app of the shop in both shops of apps', ['http://127.0.0.1/google', 'http://127.0.0.1/apple'], async () => {
            await open(page, '/blog');

            return [await leads('EX-52bf50ad5c'), await leads('EX-fb86568656')];
        });
        await step('EX-08b7a041b4,EX-4afe32350e', 'the page of who wants to sell offers the app of the sellers in both shops of apps', ['http://127.0.0.1/google', 'http://127.0.0.1/apple'], async () => {
            await open(page, '/vendor/auth/registration/index');

            return [await leads('EX-08b7a041b4'), await leads('EX-4afe32350e')];
        });
        await step('BT-277ed6b06f', 'who wants to sell fills both pages and the application waits for the platform', ['pending', 1], async () => {
            const email = `tick${Date.now()}@world.test`;
            await open(page, '/vendor/auth/registration/index');
            await page.fill('#email', email);
            await page.locator('.phone-input-with-country-picker:visible').fill(`5${String(Date.now()).slice(-8)}`);
            await page.fill('#password', 'Tick-World-2026!');
            await page.fill('#confirm_password', 'Tick-World-2026!');
            await tap(page.locator('.proceed-to-next-btn'));
            await page.locator('[name=f_name]').waitFor({ state: 'visible' });
            for (const [name, value] of Object.entries({ f_name: 'Tick', l_name: 'Seller', shop_name: 'Tick shop', shop_address: 'Invented street 1' })) await page.fill(`[name=${name}]`, value);
            for (const side of ['image', 'logo', 'banner']) if (await page.locator(`input[type=file][name=${side}]`).count()) await page.setInputFiles(`input[type=file][name=${side}]`, { name: 'tick.png', mimeType: 'image/png', buffer: picture(400) });
            await page.locator('#terms-checkbox').check({ force: true });
            await tap(at(page, 'BT-277ed6b06f'));
            await page.waitForTimeout(6000);
            const [made] = rows(`SELECT id, status FROM sellers WHERE email='${email}'`);

            return [made?.status, made ? count(`SELECT COUNT(*) FROM shops WHERE seller_id=${made.id}`) : 0];
        });
        if (keep.length === 0) rows(`DELETE FROM business_settings WHERE type IN (${mine.map((type) => `'${type}'`).join(',')})`);
        artisan('cache:clear');
    },
    async invites(browser) {
        const page = await visitor(browser);
        await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
        const was = one("SELECT value FROM business_settings WHERE type='ref_earning_status'");
        rows("UPDATE business_settings SET value='1' WHERE type='ref_earning_status'");
        artisan('cache:clear');
        await S.signInOnTheSite(page, 'SA');
        await step('BT-42d526673a,BT-b355793034', 'an invitation is shared through a social network, and its address is copied', [true, true], async () => {
            await open(page, '/refer-earn');
            await tap(page.locator('[data-target="#social-share-modal"]'));
            await seen(page, '#social-share-modal.show');
            const asked = [];
            await page.context().route(/facebook\.com/, (route) => { asked.push(route.request().url()); return route.fulfill({ body: 'shared' }); });
            await tap(at(page, 'BT-42d526673a'));
            await page.waitForTimeout(2500);
            await tap(at(page, 'BT-b355793034'));
            await page.waitForTimeout(500);
            const code = one(`SELECT referral_code FROM users WHERE id=${HER}`);

            return [asked.some((address) => address.includes('sharer')), (await page.evaluate(() => navigator.clipboard.readText())).includes(code)];
        });
        rows(`UPDATE business_settings SET value='${was}' WHERE type='ref_earning_status'`);
        artisan('cache:clear');
    },
    async closed(browser) {
        const page = await visitor(browser);
        const key = "type='storefront_lifecycle_kw'";
        const [was] = rows(`SELECT value FROM business_settings WHERE ${key}`);
        rows(`UPDATE business_settings SET value=JSON_SET(value, '$.state', 'paused', '$.mode', 'maintenance') WHERE ${key}`);
        artisan('cache:clear');
        await step('FM-3de3c68689,SC-5005dbd251', 'the page of a shop that is closed for a while leads to a shop that is open', [true, true], async () => {
            await S.open(page, S.shopOf('KW'));
            const closed = await at(page, 'FM-3de3c68689').first().isVisible();
            const other = at(page, 'FM-3de3c68689').filter({ has: page.locator('[name=storefront][value=SA], [name=storefront][value=sa]') });
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), tap(other.locator('button'))]);

            return [closed, await page.locator('header, .lk-header').first().isVisible()];
        });
        rows(`UPDATE business_settings SET value='${was.value.replace(/\\/g, '\\\\').replace(/'/g, "''")}' WHERE ${key}`);
        artisan('cache:clear');
    },
    async talks(browser) {
        const page = await visitor(browser);
        await S.signInOnTheSite(page, 'SA');
        const shop = one('SELECT id FROM shops WHERE seller_id=1 ORDER BY id LIMIT 1');
        const files = JSON.stringify(['world-notes.pdf', 'world-clip.mp4', 'world-picture.webp'].map((file_name) => ({ file_name, storage: 'public' })));
        rows(`INSERT INTO chattings (user_id,seller_id,shop_id,message,attachment,sent_by_seller,seen_by_customer,seen_by_seller,status,seen_notification,created_at,updated_at) VALUES (${HER},1,${shop},'Tick sends files','${files}',1,0,1,1,1,NOW(),NOW())`);
        await step('EX-ba2f568db3,EX-e5a4229a75,EX-3acce038f7,EX-806e1a764f,EX-879517c85e', 'the files a shop sends in a talk are brought by their links', true, async () => {
            await open(page, `/chat/vendor?id=${shop}`);
            const links = [...new Set(await page.locator('a[href*="/chatting/"], [data-file-path*="/chatting/"], a[href*="download"][href*="chat"]').evaluateAll((all) => all.map((link) => link.getAttribute('href')?.startsWith('http') ? link.href : link.dataset.filePath).filter(Boolean)))];
            const brought = [];
            for (const link of links) brought.push((await page.request.get(link)).status());

            return links.length >= 3 && brought.every((status) => status === 200) || { links: links.length, brought };
        });
        await step('BT-29889959ca', 'the word that the shop is away can be closed', [true, false], async () => {
            const [was] = rows(`SELECT vacation_status, vacation_start_date AS begins, vacation_end_date AS ends FROM shops WHERE id=${shop}`);
            rows(`UPDATE shops SET vacation_status=1, vacation_start_date=DATE_SUB(CURDATE(), INTERVAL 1 DAY), vacation_end_date=DATE_ADD(CURDATE(), INTERVAL 3 DAY) WHERE id=${shop}`);
            artisan('cache:clear');
            await open(page, `/chat/vendor?id=${shop}`);
            const word = page.locator('.temporarily-closed-sticky-alert').first();
            const before = await word.isVisible();
            await tap(at(page, 'BT-29889959ca'));
            await page.waitForTimeout(700);
            const after = await word.isVisible();
            rows(`UPDATE shops SET vacation_status=${Number(was.vacation_status)}, vacation_start_date=${was.begins && was.begins !== 'NULL' ? `'${was.begins}'` : 'NULL'}, vacation_end_date=${was.ends && was.ends !== 'NULL' ? `'${was.ends}'` : 'NULL'} WHERE id=${shop}`);
            artisan('cache:clear');

            return [before, after];
        });
        await step('FL-8248f9658e', 'a talk is looked for by the name of the shop', [true, true], async () => {
            await open(page, '/chat/vendor');
            const field = page.locator('#myInput');
            const names = () => page.locator('.list_filter:visible').count();
            const before = await names();
            await field.pressSequentially('zzzz');
            await page.waitForTimeout(1500);

            return [before > 0, await names() < before];
        });
        await step('BT-9c4c22872d', 'a picture the shop sends in a ticket grows when it is pressed', true, async () => {
            rows(`INSERT INTO support_tickets (customer_id,subject,type,priority,description,status,created_at,updated_at) VALUES (${HER},'Tick picture','Website problem','low','Tick','open',NOW(),NOW())`);
            const ticket = one('SELECT MAX(id) FROM support_tickets');
            rows(`INSERT INTO support_ticket_convs (support_ticket_id,admin_id,admin_message,attachment,position,created_at,updated_at) VALUES (${ticket},1,'Tick','[{"file_name":"world-picture.webp","storage":"public"}]',0,NOW(),NOW())`);
            await open(page, `/support-ticket/${ticket}`);
            await tap(at(page, 'BT-9c4c22872d'));
            const grown = await seen(page, '#lightbox');
            rows(`DELETE FROM support_ticket_convs WHERE support_ticket_id=${ticket}`);
            rows(`DELETE FROM support_tickets WHERE id=${ticket}`);

            return grown;
        });
        rows("DELETE FROM chattings WHERE message='Tick sends files'");
    },
};

(async () => {
    const browser = await launch();
    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) await run(browser).catch((fault) => { process.exitCode = 1; console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); });
    console.log(`${faults().length} faults`);
    process.exit(faults().length || process.exitCode ? 1 : 0);
})();
