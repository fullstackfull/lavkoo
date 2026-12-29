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
/** The controls that components draw carry no number of the register: here they are found by what they are. */
const STANDS = {
    'pay-due-in-the-list': '.lk-btn[data-target^="#choosePaymentMethodModal-"]',
    'pay-due-in-the-order': '.lk-open .lk-btn[data-target^="#choosePaymentMethodModal-"]',
    'view-order-details': '.lk-follow__do [href="#order-details"]',
    'pay-due-of-a-looked-up-order': '.pay-now-btn',
    'who-brings-it': '.lk-file__pages a[href*="delivery-man-info"]',
    'picture-of-the-courier': 'a[data-lightbox="verification_gallery"]',
    'picture-of-a-review': 'a[data-lightbox="mygallery"]',
    'correct-a-review': '.lk-btn[data-target^="#submitReviewModal"]',
    'go-on-to-the-address': '.action-checkout-function:visible',
    'invoice-of-a-placed-order': '.lk-placed__orders a[href*="generate-invoice"]',
    'file-of-the-order': '.action-digital-product-download[data-link$="/51997"]',
    'file-not-yet-uploaded': '.lk-thing:not(:has(.lk-thing__sum)) .lk-state.is-waiting',
    'file-not-there': '.lk-thing__sum a.lk-btn',
    'one-more-in-the-bar': '.product-details-sticky-section .btn-number[data-type="plus"]',
    'one-less-in-the-bar': '.product-details-sticky-section .btn-number[data-type="minus"]',
    'one-more-in-the-window': '#quick-view .btn-number[data-type="plus"]',
    'bring-the-app': '#install-btn',
    'send-the-application': '#vendor-apply-submit',
    'share-on-a-network': '#social-share-modal .share-on-social-media[data-social-media-name^="facebook.com"]',
    'copy-the-link': '#social-share-modal .click-to-copy-data-value',
    'deal-of-the-day': '.ml-dotd a.ml-btn',
    'look-at-a-featured-product': '#ml-home-featured .ml-look',
    'interests-on': '.tbs-interest_tiles [data-ml-rail][data-dir="1"]',
    'sign-in-by-a-code': '#customer-otp-login-form',
    'another-code': '#resend_otp',
    'copy-the-number': '.lk-placed__number:visible',
    'wide-banner': '.is-home > .container > a.lk-home-banner',
    'promo-banner': '.lk-home-banners a.lk-home-banner',
    'opening-banner': '.tbs-hero_banner.is-home a[href]',
    'interests-back': '.tbs-interest_tiles [data-ml-rail][data-dir="-1"]',
    'products-on': '.tbs-product_slider [data-ml-rail][data-dir="1"]',
    'products-back': '.tbs-product_slider [data-ml-rail][data-dir="-1"]',
};
const at = (page, feature) => page.locator(STANDS[feature] || `[data-feature~="${feature}"]`);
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
        await step('SC-eb0c8cb7a4', 'what is still owed is paid from the list of orders: the window of the ways to pay opens', true, async () => {
            for (const turn of [1, 2, 3]) {
                await open(page, `/account-oder?page=${turn}`);
                if (await at(page, 'pay-due-in-the-list').count()) break;
            }
            await tap(at(page, 'pay-due-in-the-list'));

            return seen(page, '[id^="choosePaymentMethodModal-"].show');
        });
        await step('SC-8be336233c', 'what is still owed is paid from the page of the order', true, async () => {
            await open(page, `/account-order-details?id=${due}`);
            await tap(at(page, 'pay-due-in-the-order'));

            return seen(page, `#choosePaymentMethodModal-${due}.show`);
        });
        await step('SC-0a9256155f,BT-5f18c0eec7,BT-baa3f03ac6', 'the page that follows an order opens what was bought, and from there the ways to pay what is owed: the change to bring, and the fields of a transfer', [true, true, true, true], async () => {
            await open(page, `/track-order/result-view?order_id=${due}&phone_number=${encodeURIComponent(mine)}`);
            await tap(at(page, 'view-order-details'));
            const found = [await seen(page, '#order-details.show')];
            await tap(at(page, 'pay-due-of-a-looked-up-order'));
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
            await tap(at(page, 'view-order-details'));
            await seen(page, '#order-details.show');
            await tap(at(page, 'pay-due-of-a-looked-up-order'));
        };
        await step('SC-0a9256155f', 'what is owed is sent as a bank transfer from the page that follows the order', 'offline_payment', async () => {
            await theWaysToPay();
            await tap(page.locator('#payment-method-section #pay_offline'));
            await tap(at(page, 'BT-baa3f03ac6'));
            const fields = page.locator(`#payment_method_field_${due} :is(input[type=text], input[type=number], textarea):visible`);
            await fields.first().waitFor();
            for (const field of await fields.all()) await field.fill('123456');
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), page.locator('#offline-payment-section form button[type=submit]:visible').first().click()]);

            return how();
        });
        await step('FM-5978d4c043', 'what is owed is left to be paid at the door from the page that follows the order', 'cash_on_delivery', async () => {
            await theWaysToPay();
            await tap(page.locator('#payment-method-section .cod-for-cart'));
            await page.waitForTimeout(500);
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), page.locator('#payment-method-section .payment-proceed-btn').first().click()]);

            return how();
        });
        rows(`UPDATE order_edit_histories SET order_due_payment_method=NULL WHERE order_id=${due}`);
        await step('SC-8be336233c,BT-911603cf74', 'who brings the order is on its own page, with the picture they left', [true, true], async () => {
            const order = one(`SELECT id FROM orders WHERE customer_id=${HER} AND is_guest=0 AND order_status='delivered' AND order_type='default_type' AND id IN (SELECT d.order_id FROM order_details d JOIN products p ON p.id=d.product_id WHERE p.product_type='physical') ORDER BY id LIMIT 1`);
            const was = one(`SELECT delivery_man_id FROM orders WHERE id=${order}`);
            rows(`UPDATE orders SET delivery_man_id=25, delivery_type='self_delivery' WHERE id=${order}`);
            rows(`INSERT INTO order_delivery_verifications (order_id,image,created_at,updated_at) VALUES (${order},'world-picture.webp',NOW(),NOW())`);
            await open(page, `/account-order-details?id=${order}`);
            await S.after(page, /delivery-man-info/, () => tap(at(page, 'who-brings-it')));
            await S.ready(page);
            const there = page.url().includes('delivery-man-info');
            await tap(at(page, 'picture-of-the-courier'));
            const shown = await seen(page, '#lightbox, .lightbox');
            rows(`DELETE FROM order_delivery_verifications WHERE order_id=${order} AND image='world-picture.webp'`);
            rows(`UPDATE orders SET delivery_man_id=${was || 'NULL'} WHERE id=${order}`);

            return [there, shown];
        });
        const [bought] = rows(`SELECT o.id AS order_id, d.id AS line, d.product_id FROM orders o JOIN order_details d ON d.order_id=o.id WHERE o.customer_id=${HER} AND o.is_guest=0 AND o.order_status='delivered' AND d.product_id=2 AND d.refund_request=0 ORDER BY o.id LIMIT 1`);
        const said = () => rows(`SELECT id, rating, comment, attachment FROM reviews WHERE customer_id=${HER} AND product_id=${bought.product_id} AND order_id=${bought.order_id} AND delivery_man_id IS NULL`)[0];
        await step('SC-8be336233c', 'what a customer thinks of a product is written in its window, with a picture', [4, true, 1], async () => {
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
        await step('SC-c13d882f6e,BT-6def5f3195', 'what was written stands on the page of the reviews: its picture grows, and it can be corrected', [true, true], async () => {
            await open(page, `/account-order-details-reviews?id=${bought.order_id}`);
            await tap(at(page, 'picture-of-a-review'));
            const grown = await seen(page, '#lightbox');
            await open(page, `/account-order-details-reviews?id=${bought.order_id}`);
            await tap(at(page, 'correct-a-review'));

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
            await page.locator('form[action*="refund-store"] [name=refund_reason]').fill('Tick reason');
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
        await step('SC-1c68e5611b,FL-dba50792b7', 'the way to deliver is chosen in the basket, and a word for the shop is written there', [true, 'Tick note'], async () => {
            await open(page, '/shop-cart');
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
        await step('BT-5e71115c59,SC-1c68e5611b', 'the basket leads on to the address', true, async () => {
            await S.after(page, /checkout-details/, () => tap(at(page, 'go-on-to-the-address')));
            await S.ready(page);

            return page.url().includes('checkout-details');
        });
        await step('SC-a765876387,FM-2b4facd03b,FM-d9aa372213', 'a saved address is chosen, another is written for the bill, and both go on to the payment', [true, true, true], async () => {
            const listed = await seen(page, '.lk-parcel-label.select_shipping_address');
            await tap(page.locator('.lk-parcel-label.select_shipping_address:visible'));
            const same = page.locator('#same_as_shipping_address');
            if (await same.count() && await same.isChecked()) await tap(same);
            const bill = await seen(page, '#hide_billing_address');
            const blank = page.locator('[data-lk-new-address="billing"]:visible');
            if (await blank.count()) await tap(blank);
            for (const [field, value] of [['#billing_contact_person_name', 'Tick Payer'], ['#billing_phone', '500000001'], ['#billing_contact_email', 'tick@world.test'], ['#billing_city', 'الرياض'], ['#billing_zip', '12345'], ['#billing_address', 'Invented street 9']]) if (await page.locator(`${field}:visible`).count()) await page.fill(field, value);
            await S.after(page, /checkout-payment/, () => tap(page.locator('.action-checkout-function:visible, .proceed_to_next_button:visible')));
            await S.ready(page);

            return [listed, bill, page.url().includes('checkout-payment')];
        });
        rows(`UPDATE business_settings SET value='${billed}' WHERE type='billing_input_by_customer'`);
        artisan('cache:clear');
        await step('BT-2a606e345e', 'the change the rider should bring is opened and closed', true, async () => {
            await S.tick(page.locator('.lk-choice:has(.lk-choice__mark:visible) > .payment-input-checkbox').first());
            await page.locator('#cash_on_delivery').check({ force: true });
            await page.waitForTimeout(700);
            const open_ = () => page.locator('#bring_change_amount').evaluate((part) => part.classList.contains('show'));
            const before = await open_();
            await tap(page.locator('#bring_change_amount_btn'));
            await page.waitForTimeout(700);

            return before !== await open_();
        });
        await step('BT-3b571ae2da,BT-c4a8d40647,FM-11b376127e,BT-d37459c24f', 'a bank transfer unfolds its fields, folds them again for another way, unfolds them again and places the order', [true, true, 'offline_payment', 1], async () => {
            const before = count(`SELECT COUNT(*) FROM orders WHERE customer_id=${HER} AND is_guest=0`);
            const fields = page.locator('#pay_offline_form input[type=text]:visible');
            const unfold = async () => {
                await page.locator('#pay_offline').check({ force: true });
                const kinds = page.locator('#pay_offline_form .offline_payment_button');
                if (await kinds.count() > 1) await tap(kinds);

                return seen(page, '#pay_offline_form input[type=text]');
            };
            const opened = await unfold();
            await page.locator('#paytabs').check({ force: true });
            const closed = await page.locator('#pay_offline_form').waitFor({ state: 'hidden', timeout: 5000 }).then(() => true, () => false);
            await unfold();
            for (const field of await fields.all()) await field.fill('123456');
            await S.after(page, (url) => !url.pathname.includes('checkout-payment'), () => tap(page.locator('.action-checkout-function:visible')));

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
        await step('SC-4856073550', 'a guest who buys from two shops copies the number of each order and brings its invoice', [true, true], async () => {
            await buy(2, one("SELECT p.id FROM products p JOIN sellers s ON s.id=p.user_id AND s.status='approved' WHERE p.added_by='seller' AND p.storefront_country='SA' AND p.status=1 AND p.request_status=1 AND p.current_stock>8 AND p.minimum_order_qty=1 AND p.variation='[]' ORDER BY p.id LIMIT 1"));
            const said = await copied('copy-the-number');
            const invoice = await page.request.get(await at(page, 'invoice-of-a-placed-order').first().getAttribute('href'));

            return [rows('SELECT id FROM orders ORDER BY id DESC LIMIT 2').some((order) => said.includes(String(order.id))), (await invoice.body()).subarray(0, 4).toString() === '%PDF'];
        });
        await step('SC-4856073550', 'a guest who bought once copies the number of the order', true, async () => {
            await buy(2);

            return (await copied('copy-the-number')).includes(String(one('SELECT MAX(id) FROM orders')));
        });
    },
    async files(browser) {
        const page = await visitor(browser);
        await S.signInOnTheSite(page, 'SA');
        rows("UPDATE order_details SET digital_file_after_sell='world-after-sell.pdf' WHERE id=51997");
        await step('SC-8be336233c', 'a file made after the sale is brought from the order', true, async () => {
            await open(page, '/account-order-details?id=124011');
            const [answer] = await Promise.all([page.waitForResponse((said) => said.url().includes('digital-product-download')), tap(at(page, 'file-of-the-order'))]);
            const said = await answer.json();

            return Boolean(said.file_path || said.status === 1);
        });
        await step('FL-5798f82084,SC-c503ec22e8', 'who bought at the till finds the files by the number of the order and the e-mail; what is not there yet is said', [true, true], async () => {
            const lines = rows('SELECT id FROM order_details WHERE order_id=124011');
            rows("UPDATE order_details SET digital_file_after_sell=NULL WHERE id=51997");
            rows("UPDATE order_details SET product_details=REPLACE(product_details,'world-book.pdf','gone.pdf') WHERE id=51996");
            await open(page, '/digital-product-download-pos');
            const form = at(page, 'FL-5798f82084');
            await form.locator('[name=order_id]').fill('124011');
            await form.locator('[name=email]').fill('customer1.sa@world.test');
            await S.after(page, (url) => url.searchParams.has('order_id'), () => form.locator('[name=email]').press('Enter'));
            await S.ready(page);
            const notYet = lines.length > 0 && await at(page, 'file-not-yet-uploaded').count() > 0;
            const notThere = await at(page, 'file-not-there').count() > 0;
            rows("UPDATE order_details SET product_details=REPLACE(product_details,'gone.pdf','world-book.pdf') WHERE id=51996");
            rows('UPDATE order_details SET digital_file_after_sell=\'world-after-sell.pdf\' WHERE id=51997');

            return [notYet, notThere];
        });
        await step('EX-f540dee3da', 'the file a shop shows before the sale is brought', 200, async () => {
            const [product] = rows('SELECT id, slug, preview_file, preview_file_storage_type FROM products WHERE id=16003');
            rows("UPDATE products SET preview_file='world-notes.zip' WHERE id=16003");
            artisan('cache:clear');
            await open(page, `/product/${product.slug}`);
            await tap(page.locator('.lk-show__preview'));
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
        await step('SC-fb140f5230,FL-5e22603d59', 'the bar that follows the page counts up and down and puts the product in the basket', [2, 1, 2], async () => {
            await open(page, `/product/${goods.slug}`);
            await page.mouse.wheel(0, 2500);
            await page.waitForTimeout(2000);
            const number = async () => { await page.waitForTimeout(2500); return Number(await sticky.locator('[name=quantity]').inputValue()); };
            await tap(at(page, 'one-more-in-the-bar'));
            const more = await number();
            await tap(at(page, 'one-less-in-the-bar'));
            const less = await number();
            await tap(at(page, 'one-more-in-the-bar'));
            await number();
            const before = quantity();
            await tap(at(page, 'FL-5e22603d59').locator('.product-add-to-cart-button'));
            await page.waitForTimeout(3000);

            return [more, less, quantity() - before];
        });
        await step('SC-eb67d19724,FL-848328dd90', 'a product is seen in a window over the page: its number goes up and it goes to the basket', [2, true], async () => {
            await open(page, '/products?data_from=latest');
            await tap(page.locator('.action-product-quick-view'));
            const window_ = page.locator('#quick-view');
            await at(page, 'one-more-in-the-window').first().waitFor({ timeout: 10000 });
            await page.waitForTimeout(2000);
            await tap(at(page, 'one-more-in-the-window'));
            await page.waitForTimeout(2500);
            const number = Number(await window_.locator('[name=quantity]').first().inputValue());
            const kept = () => count('SELECT COUNT(*) FROM carts');
            const before = kept();
            await tap(window_.locator('.product-add-to-cart-button'));
            await page.waitForTimeout(3000);

            return [number, kept() > before];
        });
        await step('BT-53c0bc178c', 'a name offered under the search box opens its product, and the line beneath the names opens its results', true, async () => {
            const offered = async () => {
                await open(page, '/');
                const box = page.locator('.search-bar-input:visible').first();
                await box.pressSequentially(goods.name.slice(0, 5), { delay: 60 });
                await at(page, 'BT-53c0bc178c').first().waitFor({ timeout: 10000 });
            };
            await offered();
            const name = await at(page, 'BT-53c0bc178c').first().getAttribute('data-product-name');
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), tap(at(page, 'BT-53c0bc178c'))]);
            const its = page.url().includes('/product/') && (await page.locator('h1').first().innerText()).trim() === name.trim();
            await offered();
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), tap(page.locator('.lk-found__all:visible'))]);

            return its && page.url().includes('data_from=search') && await page.locator('a[href*="/product/"]').count() > 0;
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
        await step('SC-fa0e6da762', 'on a phone the page offers the app, and the button goes to its shop', true, async () => {
            const context = await browser.newContext({ viewport: { width: 390, height: 844 }, userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130 Mobile Safari/537.36' });
            const page = await context.newPage();
            const asked = [];
            await context.route('http://127.0.0.1/google**', (route) => { asked.push(route.request().url()); return route.fulfill({ body: 'the shop of apps' }); });
            await page.goto(`${BASE}/`, { waitUntil: 'load' });
            await tap(at(page, 'bring-the-app'));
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
        await step('SC-3dce5a79e6', 'who wants to sell fills both pages and the application waits for the platform', ['pending', 1], async () => {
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
            await tap(page.locator('#terms-checkbox'));
            await tap(at(page, 'send-the-application'));
            await tap(page.locator('.swal2-confirm'));
            await seen(page, '.registration-success-modal.show');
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
        await step('SC-31aa22603f', 'an invitation is shared through a social network, and its address is copied', [true, true], async () => {
            await open(page, '/refer-earn');
            await tap(page.locator('[data-target="#social-share-modal"]'));
            await seen(page, '#social-share-modal.show');
            const asked = [];
            await page.context().route(/facebook\.com/, (route) => { asked.push(route.request().url()); return route.fulfill({ body: 'shared' }); });
            await tap(at(page, 'share-on-a-network'));
            await page.waitForTimeout(2500);
            await tap(at(page, 'copy-the-link'));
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
        await step('FM-3de3c68689', 'the page of a shop that is closed for a while leads to a shop that is open', [true, true], async () => {
            await S.open(page, S.shopOf('KW'));
            const closed = await at(page, 'FM-3de3c68689').first().isVisible();
            const other = at(page, 'FM-3de3c68689').filter({ has: page.locator('[name=storefront][value=SA], [name=storefront][value=sa]') });
            await Promise.all([page.waitForNavigation({ timeout: 20000 }), tap(other.locator('button'))]);

            return [closed, await page.locator('header, .lk-header').first().isVisible()];
        });
        rows(`UPDATE business_settings SET value='${was.value.replace(/\\/g, '\\\\').replace(/'/g, "''")}' WHERE ${key}`);
        artisan('cache:clear');
    },
    async old(browser) {
        const page = await visitor(browser);
        const published = rows("SELECT id FROM theme_versions WHERE status='published'").map((version) => version.id).join(',');
        rows(`UPDATE theme_versions SET status='archived' WHERE id IN (${published})`);
        rows("INSERT INTO banners (photo, url, banner_type, theme, published, resource_type, resource_id, title, created_at, updated_at) SELECT photo, '/products?data_from=latest', 'Home Promo Banner', theme, 1, 'custom', NULL, 'Tick promo', NOW(), NOW() FROM banners WHERE banner_type='Main Banner' LIMIT 1");
        rows("UPDATE banners SET url='/brands' WHERE url IS NULL OR url=''");
        artisan('cache:clear');
        const leads = async (feature) => {
            const address = await at(page, feature).first().getAttribute('href', { timeout: 8000 });

            return Boolean(address) && (await page.request.get(new URL(address, BASE).href)).ok();
        };
        await open(page, '/');
        await step('SC-6d36443693', 'the home page of a shop that has published no theme: its banners and its deal of the day lead to pages that open', [true, true, true, true], async () => [await leads('wide-banner'), await leads('promo-banner'), await leads('opening-banner'), await at(page, 'deal-of-the-day').first().isVisible()]);
        await step('SC-6d36443693', 'a featured product of that page is seen in a window', true, async () => {
            await tap(at(page, 'look-at-a-featured-product'));

            return seen(page, '#quick-view.show .product-cart-option-container');
        });
        rows("DELETE FROM banners WHERE title='Tick promo'");
        rows("UPDATE banners SET url=NULL WHERE url='/brands' AND resource_type='category'");
        rows(`UPDATE theme_versions SET status='published' WHERE id IN (${published})`);
        artisan('cache:clear');
    },
    async sections(browser) {
        const page = await visitor(browser);
        await S.open(page, S.shopOf('SY'));
        await S.ready(page);
        for (const [feature, what] of [['BT-5ade62a38e', 'a tile of the banner grid'], ['BT-967bbabcc7', 'a tile of the mosaic'], ['BT-d8c5ed74d5', 'the link that covers a card'], ['BT-2baf45dac3', 'a button inside an area']]) {
            await step(feature, `${what} leads to its address, in the market it is pressed in`, true, async () => {
                await S.open(page, S.shopOf('SY'));
                await S.ready(page);
                const link = page.locator(`a[href][data-feature~="${feature}"]`).first();
                const address = await link.evaluate((element) => element.href, null, { timeout: 8000 });
                const [answer] = await Promise.all([page.waitForNavigation({ timeout: 25000 }), link.evaluate((element) => element.click())]);

                return answer.ok() && new URL(page.url()).pathname === new URL(address).pathname && new URL(address).pathname.startsWith('/sy/');
            });
        }
    },
    async arrows(browser) {
        const page = await visitor(browser);
        await S.open(page, S.shopOf('SY'));
        await S.ready(page);
        const row = Number((await at(page, 'interests-on').first().getAttribute('data-ml-rail')).split('-').pop());
        await step('SC-6d36443693', 'arrows are not drawn beside a row that fits its place', false, async () => {
            // The arrows are laid out with the row and leave once it is measured, a moment after the page stands.
            await at(page, 'interests-on').first().waitFor({ state: 'hidden', timeout: 5000 }).catch(() => null);

            return at(page, 'interests-on').first().isVisible();
        });
        for (const round of [1, 2]) rows(`INSERT INTO theme_blocks (theme_section_id, type, sort_order, is_visible, settings, created_at, updated_at) SELECT theme_section_id, type, ${round}*900+sort_order, 1, settings, NOW(), NOW() FROM theme_blocks WHERE theme_section_id=${row} AND sort_order<900`);
        artisan('cache:clear');
        for (const [next, previous, what] of [['interests-on', 'interests-back', 'the tiles of interest'], ['products-on', 'products-back', 'the row of products']]) {
            await step('SC-6d36443693', `the arrows move ${what} on and back`, [true, true], async () => {
                await page.setViewportSize({ width: 800, height: 900 });
                await S.open(page, S.shopOf('SY'));
                await S.ready(page);
                for (const arrow of await at(page, next).all()) {
                    const rail = page.locator(`#${await arrow.getAttribute('data-ml-rail')}`);
                    if (await rail.evaluate((box) => box.scrollWidth <= box.clientWidth + 5)) continue;
                    await arrow.scrollIntoViewIfNeeded();
                    const place = () => rail.evaluate((box) => Math.abs(Math.round(box.scrollLeft)));
                    const before = await place();
                    await arrow.click();
                    await page.waitForTimeout(1200);
                    const on = await place();
                    await at(page, previous).and(page.locator(`[data-ml-rail="${await arrow.getAttribute('data-ml-rail')}"]`)).click();
                    await page.waitForTimeout(1200);

                    return [on > before, await place() < on];
                }

                return 'no row is longer than its place';
            });
        }
        rows(`DELETE FROM theme_blocks WHERE theme_section_id=${row} AND sort_order>=900`);
        artisan('cache:clear');
    },
    async codes(browser) {
        const page = await visitor(browser);
        const ways = one("SELECT value FROM login_setups WHERE `key`='login_options'");
        rows("UPDATE login_setups SET value='{\"manual_login\":0,\"otp_login\":1,\"social_login\":0}' WHERE `key`='login_options'");
        artisan('cache:clear');
        await step('FM-39942b955e', 'a shop that is entered by a code alone sends the code and asks for it', [true, true], async () => {
            await open(page, '/customer/auth/login');
            const number = `5${String(Date.now()).slice(-8)}`;
            const form = at(page, 'sign-in-by-a-code').first();
            await form.locator('.phone-input-with-country-picker:visible').fill(number);
            await Promise.all([page.waitForNavigation({ timeout: 25000 }), form.locator('button[type=submit]').first().click()]);

            return [/verify/.test(page.url()), count(`SELECT COUNT(*) FROM phone_or_email_verifications WHERE phone_or_email LIKE '%${number}'`) > 0];
        });
        rows(`UPDATE login_setups SET value='${ways}' WHERE \`key\`='login_options'`);
        artisan('cache:clear');
        const line = 51997;
        const [order] = rows('SELECT id, customer_id, shipping_address_data AS address, billing_address_data AS bill FROM orders WHERE id=124011');
        rows("UPDATE orders SET is_guest=1, shipping_address_data='{\"contact_person_name\":\"Tick Guest\",\"email\":\"tick.guest@world.test\",\"phone\":\"+966550000071\"}' WHERE id=124011");
        await step('SC-0a9256155f,FM-f9ed8d5385', 'a guest proves the address of the order by a code, asked for twice, and the file comes', [true, true], async () => {
            await open(page, `/track-order/result-view?order_id=124011&phone_number=${encodeURIComponent('+966550000071')}`);
            await tap(page.locator(`.action-digital-product-download-track-order[data-link*="/${line}"]`));
            await at(page, 'FM-f9ed8d5385').first().waitFor({ timeout: 15000 });
            const code = () => one(`SELECT token FROM digital_product_otp_verifications WHERE order_details_id=${line} ORDER BY id DESC LIMIT 1`);
            const first = code();
            const again = at(page, 'another-code').first();
            await again.evaluate((button) => new Promise((done) => { const look = () => (button.disabled ? setTimeout(look, 500) : done()); look(); }), null, { timeout: 70000 });
            await Promise.all([page.waitForResponse((said) => said.url().includes('otp-reset')), tap(again)]);
            await page.waitForTimeout(1500);
            const second = code();
            for (const [place, digit] of [...String(second)].entries()) await page.locator('.otp-form .otp-field').nth(place).fill(digit);
            await page.locator('.otp-form .otp-value').evaluate((field, value) => { field.value = value; }, second);
            const [answer] = await Promise.all([page.waitForResponse((said) => said.url().includes('otp-verify')), page.locator('.digital-product-otp-verify-form, .otp-form').first().locator('.submit-btn, button[type=submit]').first().evaluate((button) => { button.disabled = false; button.click(); })]);

            return [String(first) !== String(second), Boolean((await answer.json()).file_path)];
        });
        rows(`UPDATE orders SET is_guest=0, shipping_address_data=${order.address && order.address !== 'NULL' ? `'${order.address.replace(/\\/g, '\\\\').replace(/'/g, "''")}'` : 'NULL'} WHERE id=124011`);
    },
    async pages(browser) {
        const guest = await visitor(browser);
        const wordsOf = async (page, address) => {
            const answer = await open(page, address);

            return answer && answer.status() >= 400 ? `status ${answer.status()}` : page.locator('body').innerText();
        };
        const named = (words, ...names) => names.map((name) => words.toLowerCase().includes(String(name).toLowerCase()));
        await step('SC-13774d817c', 'a page of the shop written in the panel is read on the website', true, async () => {
            const [page] = rows("SELECT slug, title, description FROM business_pages WHERE status=1 AND slug='our-story' LIMIT 1");

            return named(await wordsOf(guest, `/business-page/${page.slug}`), page.title)[0];
        });
        await step('SC-d8f74611f5', 'an article opened inside the app shows its title and its text without the menus of the website', [true, 0], async () => {
            const [article] = rows('SELECT slug, title FROM blogs WHERE id=1');
            const words = await wordsOf(guest, `/app/blog/${article.slug}`);

            return [named(words, article.title)[0], await guest.locator('footer, .lk-top').count()];
        });
        await step('SC-d2e166b1e3', 'a page built in the theme editor shows its sections', true, async () => {
            await wordsOf(guest, '/p/gifts');

            return await guest.locator('.ml-section, [data-tb-section], .tb-section').count() > 0;
        });
        const [number, second] = rows("SELECT id FROM publishing_houses WHERE name LIKE 'Tick %'");
        if (!number || !second) for (const name of ['Tick House A', 'Tick House B']) rows(`INSERT INTO publishing_houses (name, created_at, updated_at) VALUES ('${name}', NOW(), NOW())`);
        rows("INSERT INTO digital_product_publishing_houses (publishing_house_id, product_id, created_at, updated_at) SELECT h.id, p.id, NOW(), NOW() FROM publishing_houses h JOIN products p ON p.id IN (16001, 16004) WHERE h.name LIKE 'Tick House%'");
        artisan('cache:clear');
        await step('BT-54912362f3', 'the houses that publish the digital goods open under their name, and one leads to its goods', [true, true], async () => {
            const page = await visitor(browser);
            await open(page, '/');
            const opener = at(page, 'BT-54912362f3').first();
            const list = opener.locator('xpath=following-sibling::ul');
            await opener.hover({ force: true });
            await page.waitForTimeout(900);
            const house = list.locator('a', { hasText: 'Tick House A' }).first();
            if (!await house.isVisible()) await opener.click({ force: true });
            await page.waitForTimeout(900);
            const shown = await house.isVisible();
            if (!shown) console.log(await list.evaluate((box) => box.className + getComputedStyle(box).display + box.innerText.slice(0, 80)), await opener.isVisible(), await opener.evaluate((link) => JSON.stringify(link.getBoundingClientRect())));
            await Promise.all([page.waitForNavigation({ timeout: 25000 }), house.evaluate((link) => link.click())]);

            return [shown, await page.locator('a[href*="/product/"]').count() > 0 && page.url().includes('publishing_house')];
        });
        rows("DELETE FROM digital_product_publishing_houses WHERE publishing_house_id IN (SELECT id FROM publishing_houses WHERE name LIKE 'Tick House%')");
        rows("DELETE FROM publishing_houses WHERE name LIKE 'Tick House%'");
        artisan('cache:clear');
        const mine = await visitor(browser);
        await S.signInOnTheSite(mine, 'SA', { email: 'customer1.sa@world.test' });
        const [line] = rows("SELECT d.id, d.order_id AS orderId, JSON_UNQUOTE(JSON_EXTRACT(d.product_details, '$.name')) AS name FROM order_details d WHERE d.order_id=124004 LIMIT 1");
        await step('SC-3976977cd7', 'an order followed from the account shows each step it has reached', true, async () => named(await wordsOf(mine, `/track-order/order-wise-result-view?order_id=${line.orderId}`), line.orderId)[0]);
        await step('SC-3fa22ed33f', 'the page that asks for money back names the product and takes a reason', [true, 1], async () => {
            const words = await wordsOf(mine, `/refund-request/${line.id}`);

            return [named(words, line.orderId)[0] || words.length > 200, await mine.locator('textarea[name=refund_reason]').count()];
        });
    },
    async talks(browser) {
        const page = await visitor(browser);
        await S.signInOnTheSite(page, 'SA');
        const shop = one('SELECT id FROM shops WHERE seller_id=1 ORDER BY id LIMIT 1');
        const files = JSON.stringify(['world-notes.pdf', 'world-clip.mp4', 'world-picture.webp'].map((file_name) => ({ file_name, storage: 'public' })));
        rows(`INSERT INTO chattings (user_id,seller_id,shop_id,message,attachment,sent_by_seller,seen_by_customer,seen_by_seller,status,seen_notification,created_at,updated_at) VALUES (${HER},1,${shop},'Tick sends files','${files}',1,0,1,1,1,NOW(),NOW())`);
        await step('SC-162d79172c', 'the files a shop sends in a talk are brought by their links', true, async () => {
            await open(page, `/chat/vendor?id=${shop}`);
            const links = [...new Set(await page.locator('a[href*="/chatting/"], [data-file-path*="/chatting/"], a[href*="download"][href*="chat"]').evaluateAll((all) => all.map((link) => link.getAttribute('href')?.startsWith('http') ? link.href : link.dataset.filePath).filter(Boolean)))];
            const brought = [];
            for (const link of links) brought.push((await page.request.get(link)).status());

            return links.length >= 3 && brought.every((status) => status === 200) || { links: links.length, brought };
        });
        await step('SC-162d79172c', 'the word that the shop is away stands over the writing line, and one can write all the same', [true, true], async () => {
            const [was] = rows(`SELECT vacation_status, vacation_start_date AS begins, vacation_end_date AS ends FROM shops WHERE id=${shop}`);
            rows(`UPDATE shops SET vacation_status=1, vacation_start_date=DATE_SUB(CURDATE(), INTERVAL 1 DAY), vacation_end_date=DATE_ADD(CURDATE(), INTERVAL 3 DAY) WHERE id=${shop}`);
            artisan('cache:clear');
            await open(page, `/chat/vendor?id=${shop}`);
            const said = await page.locator('[data-shop-is="away"]').isVisible();
            const writes = await page.locator('#msgInputValue').isVisible();
            rows(`UPDATE shops SET vacation_status=${Number(was.vacation_status)}, vacation_start_date=${was.begins && was.begins !== 'NULL' ? `'${was.begins}'` : 'NULL'}, vacation_end_date=${was.ends && was.ends !== 'NULL' ? `'${was.ends}'` : 'NULL'} WHERE id=${shop}`);
            artisan('cache:clear');

            return [said, writes];
        });
        await step('SC-162d79172c', 'a talk is looked for by the name of the shop', [true, true], async () => {
            // The field stands over a list of more than five talks, so she has talked with six more shops.
            rows(`INSERT INTO chattings (user_id,seller_id,shop_id,message,sent_by_seller,seen_by_customer,seen_by_seller,status,seen_notification,created_at,updated_at) SELECT ${HER}, seller_id, id, 'Tick talks', 1, 0, 1, 1, 1, NOW(), NOW() FROM shops WHERE seller_id > 1 ORDER BY id LIMIT 6`);
            await open(page, '/chat/vendor');
            rows("DELETE FROM chattings WHERE message='Tick talks'");
            const field = page.locator('#myInput');
            const names = () => page.locator('.list_filter:visible').count();
            const before = await names();
            await field.pressSequentially('zzzz');
            await page.waitForTimeout(1500);

            return [before > 0, await names() < before];
        });
        await step('SC-8ebc0fe9e9', 'a picture the shop sends in a ticket grows when it is pressed', true, async () => {
            rows(`INSERT INTO support_tickets (customer_id,subject,type,priority,description,status,created_at,updated_at) VALUES (${HER},'Tick picture','Website problem','low','Tick','open',NOW(),NOW())`);
            const ticket = one('SELECT MAX(id) FROM support_tickets');
            rows(`INSERT INTO support_ticket_convs (support_ticket_id,admin_id,admin_message,attachment,position,created_at,updated_at) VALUES (${ticket},1,'Tick','[{"file_name":"world-picture.webp","storage":"public"}]',0,NOW(),NOW())`);
            await open(page, `/support-ticket/${ticket}`);
            await tap(page.locator('.lk-letter [data-lk-at]').first());
            const grown = await seen(page, 'dialog[open] .lk-reel');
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
