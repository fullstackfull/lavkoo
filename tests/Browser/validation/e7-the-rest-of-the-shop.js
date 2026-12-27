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
