// The buttons of the admin panel that no journey goes by: each is pressed by hand in the state it was made for, and what the page or the database says afterwards is what counts.
//
//   node tests/Browser/validation/f1-the-buttons-of-the-panel.js [--record] [--only=pictures,forms]
//   Its controls are named by the mark `scripts/validation/mark.php` writes into the world's copy of the code, after every deploy. The orders and shops it opens are those of the full world (--size=full).
const { BASE, launch, signIn, go: goTo, rows, artisan, judge } = require('./lib');
const { picture } = require('./pictures');

const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults, count } = judge('f1-the-buttons-of-the-panel', { market: 'SA', role: 'employee' });
const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
let page;
/** A page still on its way from the button before is waited for, and the address is asked for again. */
const go = (who, address) => goTo(who, address).catch(async (fault) => {
    if (!/interrupted by another navigation|ERR_ABORTED/.test(fault.message)) throw fault;
    await who.waitForLoadState('load');
    await who.waitForTimeout(1500);
    await goTo(who, address);
});

// What is drawn with a part of the design system carries no mark of its own: it is said as [the feature it opens or belongs to, where it stands].
const featureOf = (id) => [id].flat()[0];
const button = (id) => page.locator(Array.isArray(id) ? id[1] : `[data-feature="${id}"]`);
// Every place for a picture has the same pencil: it is found beside the field it stands over.
const over = (field) => ['BT-2a9a949027', `.upload-file:has(input[type=file][name="${field}"]) .edit_btn`];
const seen = (id) => button(id).locator('visible=true').first();
const pause = (time) => page.waitForTimeout(time);
const isShown = (selector) => page.locator(selector).first().isVisible();
const onlySteps = (process.argv.find((word) => word.startsWith('--steps=')) || '').slice(8).split(',').filter(Boolean);
const step = async (id, scenario, expected, act) => {
    if (onlySteps.length && !onlySteps.includes(featureOf(id))) return;
    try { check(scenario, [['id', featureOf(id)]], expected, await act(), { market: 'all' }); } catch (fault) { check(scenario, [['id', featureOf(id)]], expected, `stopped: ${`${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380)}`, { market: 'all' }); }
};
/** The pencil on a picture opens the window that chooses a file. */
const pencil = (id, address, before = async () => {}) => step(id, `the pencil on the picture of ${address} opens the window that chooses a file`, 'a file can be chosen', async () => {
    await go(page, address);
    await pause(800);
    await before();
    await Promise.all([page.waitForEvent('filechooser', { timeout: 8000 }), button(id).first().evaluate((element) => element.click())]);

    return 'a file can be chosen';
});

const groups = {
    pictures: async () => {
        for (const [field, address] of [
            ['image', '/admin/blog/add'], ['meta_image', '/admin/blog/add'], ['image', '/admin/banner/list'], ['image', '/admin/brand/add-new'],
            ['section_1_image', '/admin/pages-and-media/vendor-registration-settings/business-process'], ['image', '/admin/pages-and-media/vendor-registration-settings/index'],
            ['image', '/admin/category/update?id=1'], ['meta_image', '/admin/deal/clearance-sale'], ['meta_image', '/admin/deal/feature-update/9'], ['image', '/admin/deal/flash/add'],
            ['image', '/admin/delivery-man/update/1'], ['image', '/admin/delivery-man/add'], ['image', '/admin/employee/update/2'], ['image', '/admin/notification/update/1'],
            ['banner', '/admin/pages-and-media/add'], ['banner', '/admin/pages-and-media/update?slug=our-story'], ['image', '/admin/products/add'], ['meta_image', '/admin/products/add'],
            ['meta_image', '/admin/seo-settings/robots-meta-content/page-content-view?page_name=default'], ['gateway_image', '/admin/third-party/payment-method'], ['image', '/admin/vendors/add'],
            ['image', '/admin/profile/update/1'],
        ]) await pencil(over(field), address);
        const draft = one("SELECT id FROM blogs WHERE is_draft=1 ORDER BY id DESC LIMIT 1");
        if (draft) await pencil(over('image'), `/admin/blog/draft-edit/${draft}`);
    },
    resets: async () => {
        for (const [id, address, field, before = async () => {}] of [['BT-70150b9302', '/admin/blog/add', 'input[name="writer"]'], ['BT-c727965a48', '/admin/blog/edit?id=1', 'input[name="writer"]'], [['FM-b2b11856e9', '#social-media-links [type=reset]'], '/admin/pages-and-media/social-media', '#link', () => page.locator('.k-hearth__mark.is-missing').first().click()], [['FM-b42d6684fc', '.k-found:not([hidden]) [type=reset]'], '/admin/pages-and-media/social-media', '.k-found:not([hidden]) form.k-found__link input[name=link]', () => page.locator('.k-hearth__mark:not(.is-missing)').first().click()]]) {
            await step(id, `reset puts ${address} back as it was`, 'as it was', async () => {
                await go(page, address);
                await pause(900);
                await before();
                const box = page.locator(`main ${field}, .content ${field}, ${field}`).first();
                const was = await box.inputValue();
                await box.fill('Typed by hand');
                await seen(id).click();
                await pause(1500);

                return await page.locator(field).first().inputValue() === was ? 'as it was' : await page.locator(field).first().inputValue();
            });
        }
    },
    commerce: async () => {
        for (const [cancel, store, address, submit, key, table, name] of [
            ['BT-9549b74942', 'BT-c2dc68ded0', '/admin/commerce/campaigns', '#cp-submit', 'cp', 'experience_campaigns', 'name'],
            ['BT-f9e510352b', 'BT-c92a872456', '/admin/commerce/collections', '#cx-submit', 'cx', 'dynamic_collections', 'name'],
            ['BT-7d0a270aaa', 'BT-d2a52ca4b6', '/admin/commerce/segments', '#sg-submit', 'sg', 'customer_segments', 'name'],
        ]) {
            await step(cancel, `${address}: stopping an edit makes the form a new one again`, { onEditing: true, after: false, empty: '', label: true }, async () => {
                await go(page, address);
                await pause(600);
                const label = (await page.locator(submit).textContent()).trim();
                await page.locator(`.${key}-edit, [data-${key}-edit], [data-edit]`).locator('visible=true').first().click();
                await pause(400);
                const onEditing = await seen(cancel).isVisible();
                await seen(cancel).click();
                await pause(300);

                return { onEditing, after: await button(cancel).first().isVisible(), empty: await page.locator(`form:has(${submit}) [name="${name}"]`).first().inputValue(), label: (await page.locator(submit).textContent()).trim() === label };
            });
        }
    },
    dialogs: async () => {
        for (const [id, address, opened] of [
            ['BT-f3bd37ac44', '/admin/marketplace/suppliers', '[id^="edit-"]'],
        ]) {
            await step(id, `${address}: the button opens its form`, [false, true], async () => {
                await go(page, address);
                await pause(600);
                const before = await isShown(opened);
                await seen(id).click();
                await pause(700);

                return [before, await isShown(opened)];
            });
        }
        const linked = one("SELECT value FROM business_settings WHERE type='social_login'");
        const link = (value) => { rows(`UPDATE business_settings SET value='${value}' WHERE type='social_login'`); artisan('cache:clear'); };
        if (linked) link('[]');
        for (const [id, address, about] of ['apple', 'facebook', 'google'].map((about) => [['FM-49c72941f7', '#customerLoginConfigValidation .modal-footer a'], '/admin/system-setup/login-settings/customer-login-setup', about])) {
            await step(id, `the dialog that says ${about} is not set up leads to its settings`, true, async () => {
                await go(page, address);
                await pause(600);
                await page.locator(`#${about}_login`).evaluate((element) => element.click());
                await seen(id).waitFor();
                await pause(600);
                const popup = page.context().waitForEvent('page', { timeout: 6000 }).catch(() => null);
                await button(id).first().click();
                const other = await popup;
                await pause(1500);
                const url = (other || page).url();
                await other?.close();

                return /social|login|third-party/.test(url) && !url.endsWith('customer-login-setup');
            });
        }
        if (linked) link(linked);
        await step('BT-917fc72c03', 'an offline payment method loses the line that was taken out', -1, async () => {
            await go(page, `/admin/third-party/offline-payment-method/update/${one('SELECT id FROM offline_payment_methods LIMIT 1')}`);
            await pause(600);
            // One line stays; the button that takes a line out comes with the second.
            await page.locator('#add-customer-input-fields-group').click();
            await pause(400);
            const many = await button('BT-917fc72c03').count();
            await seen('BT-917fc72c03').click();
            await pause(500);

            return await button('BT-917fc72c03').count() - many;
        });
        await step('BT-40dd51c579', 'a line taken out of a purchase order is gone and the last one stays', [2, 1, 1], async () => {
            await go(page, '/admin/marketplace/purchase-orders/create');
            await pause(500);
            const lines = () => page.locator('.remove-line').count();
            await page.locator('#add-line, .add-line, [data-add-line]').first().click();
            const found = [await lines()];
            await page.locator('.remove-line').first().click();
            found.push(await lines());
            // The last line hides its cross; even a press sent to it straight takes nothing away.
            await page.locator('.remove-line').first().evaluate((element) => element.click());
            found.push(await lines());

            return found;
        });
        await step('BT-76445be560', 'the tabs of an endpoint show one part each', true, async () => {
            await go(page, '/admin/developer/endpoint/dd6e20da3fa4d227');
            await pause(500);
            const tabs = button('BT-76445be560');
            const words = () => page.evaluate(() => document.querySelector('main, .content').innerText);
            const before = await words();
            await tabs.nth(1).click();
            await pause(400);

            return before !== await words();
        });
    },
    header: async () => {
        await go(page, '/admin/accounting/odoo');
        await pause(700);
        await step('BT-1c963dea6c', 'the panel turns dark and light again', [true, true], async () => {
            const look = () => page.evaluate(() => `${document.documentElement.className}|${document.body.className}|${JSON.stringify({ ...document.documentElement.dataset })}|${JSON.stringify({ ...document.body.dataset })}|${getComputedStyle(document.body).backgroundColor}`);
            const first = await look();
            await seen('BT-1c963dea6c').click();
            await pause(500);
            const second = await look();
            await seen('BT-1c963dea6c').click();
            await pause(500);

            return [first !== second, (await look()).split('|').pop() === first.split('|').pop()];
        });
        await step('BT-d3c823e17e', 'the picture of the person opens their menu', true, async () => {
            await seen('BT-d3c823e17e').click();
            await pause(500);

            return page.locator('[data-v2-dropdown] a, .v2-dropdown a, .dropdown-menu a').locator('visible=true').count().then((many) => many > 0);
        });
        await step('BT-9585ecad3b', 'the shop opens from the header', true, async () => {
            await go(page, '/admin/accounting/odoo');
            const other = page.context().waitForEvent('page', { timeout: 8000 }).catch(() => null);
            await seen('BT-9585ecad3b').click();
            const shop = await other || page;
            await shop.waitForLoadState('domcontentloaded');
            const url = shop.url();
            if (shop !== page) await shop.close();

            return url.includes('/admin') ? url : true;
        });
        await step('BT-66f5264661', 'the list of what is left to set up is closed', [true, false], async () => {
            await go(page, '/admin/accounting/odoo/mapping');
            await pause(700);
            if (!await seen('BT-66f5264661').isVisible().catch(() => false)) await page.locator('[data-v2-setup-trigger]:visible').first().click();
            await pause(400);
            const open = await button('BT-66f5264661').first().isVisible();
            await button('BT-66f5264661').first().click();
            await pause(500);

            return [open, await button('BT-66f5264661').first().isVisible()];
        });
    },
    work: async () => {
        await step('BT-3a77c80b06', 'a return that was agreed is written as on its way, with the carrier', { before: false, after: true, status: 'in_transit', carrier: 'Tick courier' }, async () => {
            rows("UPDATE return_shipments SET status='authorized' WHERE id=1");
            await go(page, '/admin/marketplace/returns');
            const before = await isShown('#tr-1');
            await page.locator('[data-feature="BT-3a77c80b06"][data-bs-target="#tr-1"]').click();
            await pause(600);
            const after = await isShown('#tr-1');
            await page.fill('#tr-1 [name=carrier]', 'Tick courier');
            await Promise.all([page.waitForNavigation(), page.locator('#tr-1 button').click()]);

            return { before, after, status: one('SELECT status FROM return_shipments WHERE id=1'), carrier: one('SELECT carrier FROM return_shipments WHERE id=1') };
        });
        await step('BT-33f6e62153', 'a document of a seller is refused with a reason', ['rejected', 'The page is cut off'], async () => {
            rows("INSERT INTO seller_verification_documents (seller_id, document_type, document_number, status, country, created_at, updated_at) VALUES (1,'commercial_registration','TICK-1','pending','SA',NOW(),NOW())");
            const id = one("SELECT MAX(id) FROM seller_verification_documents");
            await go(page, '/admin/marketplace/seller-verification?status=pending');
            await page.locator(`[data-bs-target="#reject-${id}"]`).click();
            await pause(600);
            await page.fill(`#reject-${id} [name=rejection_reason]`, 'The page is cut off');
            await Promise.all([page.waitForNavigation(), page.locator(`#reject-${id} button`).click()]);
            const [row] = rows(`SELECT status, rejection_reason FROM seller_verification_documents WHERE id=${id}`);

            return [row.status, row.rejection_reason];
        });
        const aRiderAsks = () => rows("INSERT INTO withdraw_requests (delivery_man_id, admin_id, amount, approved, transaction_note, created_at, updated_at) VALUES (1, 0, '1', 0, '', NOW(), NOW())");
        await step('BT-18ed85d99e', 'a rider is paid what they asked for, with a note', ['1', 'Tick: paid today'], async () => {
            aRiderAsks();
            await go(page, '/admin/delivery-man/withdraw-list');
            await pause(600);
            const id = one('SELECT id FROM withdraw_requests WHERE delivery_man_id IS NOT NULL AND seller_id IS NULL AND approved=0 ORDER BY id LIMIT 1');
            await page.locator(`[data-action$="withdraw-view/${id}"]`).locator('visible=true').first().click();
            await pause(1200);
            await seen('BT-18ed85d99e').click();
            await pause(500);
            await page.locator('#approval-note-form textarea').first().fill('Tick: paid today');
            await page.locator('#approval-note-form .form-submit').click();
            await pause(700);
            await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm').click()]);
            const [row] = rows(`SELECT approved, transaction_note FROM withdraw_requests WHERE id=${id}`);

            return [row.approved, row.transaction_note];
        });
        await step('BT-34bba9675c', 'a rider is refused what they asked for, with a note', ['2', 'Tick: refused today'], async () => {
            aRiderAsks();
            await go(page, '/admin/delivery-man/withdraw-list');
            await pause(600);
            const id = one('SELECT id FROM withdraw_requests WHERE delivery_man_id IS NOT NULL AND seller_id IS NULL AND approved=0 ORDER BY id LIMIT 1');
            await page.locator(`[data-action$="withdraw-view/${id}"]`).locator('visible=true').first().click();
            await pause(1200);
            await seen('BT-34bba9675c').click();
            await pause(500);
            await page.locator('#denial-note-form textarea').first().fill('Tick: refused today');
            await page.locator('#denial-note-form .form-submit').click();
            await pause(700);
            await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm').click()]);
            const [row] = rows(`SELECT approved, transaction_note FROM withdraw_requests WHERE id=${id}`);

            return [row.approved, row.transaction_note];
        });
        await step('BT-e5785e58ff', 'a ticket is answered from its page', 'Tick answers', async () => {
            await go(page, `/admin/support-ticket/single-ticket/${one("SELECT id FROM support_tickets WHERE status<>'close' ORDER BY id LIMIT 1")}`);
            await pause(600);
            await page.locator('[data-feature="FM-7a03a26c50"] textarea').first().fill('Tick answers');
            await Promise.all([page.waitForResponse((response) => response.request().method() === 'POST'), seen('BT-e5785e58ff').click()]);
            await pause(700);

            return one('SELECT admin_message FROM support_ticket_convs ORDER BY id DESC LIMIT 1');
        });
        await step('BT-e49a8bc5cf', 'an old city name is given one of our cities', [true, false, 'moved'], async () => {
            await go(page, '/admin/address-system/legacy');
            await pause(500);
            const form = page.locator('form[data-city-picker]').first();
            const submit = form.locator('[data-picker-submit]');
            const isShut = await submit.isDisabled();
            const about = await form.evaluate((element) => JSON.stringify(Object.fromEntries([...new FormData(element)].filter(([name]) => !/_token|_method/.test(name)))));
            await form.locator('[data-picker-input]').pressSequentially('Riyadh', { delay: 40 });
            await form.locator('[data-picker-results] button, [data-picker-results] a, [data-picker-results] [role=button]').first().click();
            const isStillShut = await submit.isDisabled();
            const answer = page.waitForResponse((response) => response.request().method() === 'POST');
            await submit.click();
            await page.locator('.swal2-confirm').click();
            console.log(`      ${about}`);

            return [isShut, isStillShut, (await answer).status() === 302 ? 'moved' : (await answer).status()];
        });
    },
    lists: async () => {
        await step('BT-d27b6f0fbf', 'the path of a file is copied', true, async () => {
            await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
            await go(page, `/admin/system-setup/file-manager/index?storage=public&targetFolder=${encodeURIComponent(Buffer.from('banner').toString('base64'))}`);
            await pause(900);
            await button('BT-d27b6f0fbf').first().evaluate((element) => element.click());
            await pause(300);
            const path = await button('BT-d27b6f0fbf').first().getAttribute('data-path');

            return (await page.evaluate(() => navigator.clipboard.readText())).includes(path);
        });
        await step('BT-bf7d708305', 'a file is looked at in a window of its own', true, async () => {
            await button('BT-bf7d708305').first().evaluate((element) => element.click());
            await pause(800);

            return page.locator('.modal.show img').first().isVisible();
        });
        await step('BT-71e2af4c71', 'a product is chosen for a flash deal and taken out again', [1, 0], async () => {
            await go(page, `/admin/deal/add-product/${one("SELECT id FROM flash_deals WHERE deal_type='flash_deal' ORDER BY id DESC LIMIT 1")}`);
            await pause(700);
            await page.locator('.select-product-search .select-product-item[data-id]').locator('visible=true').first().click();
            await pause(900);
            const many = await button('BT-71e2af4c71').count();
            await seen('BT-71e2af4c71').click();
            await pause(700);

            return [many, await button('BT-71e2af4c71').count()];
        });
        await step('BT-5e9d10f8b2', 'reset empties the products that were chosen', [1, 0], async () => {
            await page.locator('.select-product-search .select-product-item[data-id]').locator('visible=true').first().click();
            await pause(900);
            const many = await button('BT-71e2af4c71').count();
            await seen('BT-5e9d10f8b2').click();
            await pause(700);

            return [many, await button('BT-71e2af4c71').count()];
        });
        await step('BT-b1453c0aff', 'see more brings the rest of the categories into the filter', true, async () => {
            await go(page, '/admin/sub-category/view');
            await pause(600);
            await page.locator('[data-bs-target="#offcanvasSubCatFilter"], [data-bs-toggle="offcanvas"][data-bs-target*="ilter"]').locator('visible=true').first().click();
            await pause(700);
            const boxes = () => page.locator('.offcanvas.show input[type=checkbox]').count();
            const before = await boxes();
            await seen('BT-b1453c0aff').click();
            await pause(1500);

            return await boxes() > before;
        });
        await step('BT-4f0eec6190', 'a page that was not found is sent to another address', 'http://127.0.0.1:8420/sa/products', async () => {
            rows("UPDATE error_logs SET redirect_url='http://127.0.0.1:8420/sa/brands', redirect_status='301', updated_at=NOW() ORDER BY id DESC LIMIT 2");
            await go(page, '/admin/seo-settings/error-logs/index');
            await pause(500);
            const id = await seen('BT-4f0eec6190').getAttribute('data-id');
            await seen('BT-4f0eec6190').click();
            await pause(700);
            await page.locator('.modal.show input[name="redirect_url"]').fill('http://127.0.0.1:8420/sa/products');
            await Promise.all([page.waitForNavigation(), page.locator('.modal.show [data-feature="BT-d2cc20ffbd"], .modal.show [type=submit]').first().click()]);

            return one(`SELECT redirect_url FROM error_logs WHERE id=${id}`);
        });
        await step('BT-ebeca17dfd', 'a line of the pages that were not found is deleted', [1, 0], async () => {
            await go(page, '/admin/seo-settings/error-logs/index');
            await pause(500);
            const id = String(await seen('BT-ebeca17dfd').getAttribute('data-id')).replace(/\D/g, '');
            const before = Number(one(`SELECT COUNT(*) FROM error_logs WHERE id=${id}`));
            await seen('BT-ebeca17dfd').click();
            await pause(500);
            await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm, .modal.show .btn-danger, .modal.show .btn-primary').locator('visible=true').first().click()]);

            return [before, Number(one(`SELECT COUNT(*) FROM error_logs WHERE id=${id}`))];
        });
    },
    counter: async () => {
        const inTheBasket = () => page.locator('.product-qty').count();
        // The first of the shelf that can still be sold: the others open as sold out.
        const look = async () => {
            for (let at = 0; at < 12; at++) {
                await page.locator('.action-select-product').nth(at).click();
                await page.waitForSelector('#quick-view.show .quick-view-modal-add-cart-button');
                await pause(500);
                if (await page.locator('#quick-view.show .cart-qty-field-plus').isVisible()) return;
                await shut();
            }
            throw new Error('nothing on the shelf can be sold');
        };
        const shut = async () => {
            await page.locator('#quick-view.show .k-dialog__close').first().click().catch(() => {});
            await page.waitForSelector('#quick-view', { state: 'hidden' });
            await pause(200);
        };
        const put = async () => {
            await look();
            await page.locator('#quick-view .quick-view-modal-add-cart-button').click();
            await pause(1500);
            if (await page.locator('#quick-view').isVisible()) await shut();
        };
        await go(page, '/admin/pos');
        await pause(900);
        await step('BT-d2ef9f8560', 'more and fewer of a product, before it goes into the basket', ['1', '2', '1'], async () => {
            await look();
            const many = () => page.locator('.modal.show [name=quantity]').first().inputValue();
            const found = [await many()];
            await page.locator('.modal.show [data-feature="BT-d2ef9f8560"]').first().click();
            await pause(700);
            found.push(await many());
            await page.locator('.modal.show [data-feature="BT-ce8ec8fbd4"]').first().click();
            await pause(700);
            found.push(await many());
            await shut();

            return found;
        });
        await step('BT-ca94298b1f', 'a line of the basket goes down by one', ['2', '1'], async () => {
            await put();
            const many = () => page.locator('.product-qty').first().inputValue();
            await page.locator('[data-action="plus"]').locator('visible=true').first().click();
            await pause(1300);
            const found = [await many()];
            await seen('BT-ca94298b1f').click();
            await pause(1300);

            return [...found, await many()];
        });
        const yes = async (opener, dialog) => {
            await page.locator(opener).locator('visible=true').first().click();
            await page.waitForSelector(`${dialog}.show`);
            await pause(400);
            await page.locator(`${dialog} button:not([data-bs-dismiss]), ${dialog} a.btn`).locator('visible=true').last().click();
            await pause(2200);
        };
        const waiting = async () => {
            await go(page, '/admin/pos');
            await pause(900);
            await page.locator('.action-view-all-hold-orders, [class*="hold-order"], [data-bs-target*="hold-orders"]').locator('visible=true').first().click();
            await pause(1500);
        };
        await step('BT-85c21cd092', 'a sale is put aside and taken up again', [true, 0, true], async () => {
            const before = await inTheBasket();
            await yes('[data-bs-target="#holdOrderModal"]', '#holdOrderModal');
            const aside = await inTheBasket();
            await waiting();
            await seen('BT-85c21cd092').click();
            await pause(2200);

            return [before > 0, aside, await inTheBasket() > 0];
        });
        await step('BT-07d93a388c', 'a sale that was put aside is dropped', true, async () => {
            await go(page, '/admin/pos');
            await pause(700);
            if (!await inTheBasket()) await put();
            await yes('[data-bs-target="#holdOrderModal"]', '#holdOrderModal');
            await waiting();
            const many = await button('BT-07d93a388c').count();
            // The button itself asks: the second press means it.
            await seen('BT-07d93a388c').click();
            await pause(900);
            await seen('BT-07d93a388c').click();
            await pause(1800);

            return await button('BT-07d93a388c').count() < many;
        });
        await step('BT-264c034f6a', 'over an empty basket nothing can be emptied or put aside, and each says why', [true, true], async () => {
            await go(page, '/admin/pos');
            await pause(700);
            if (await inTheBasket()) await yes('[data-bs-target="#clearCartModal"]', '#clearCartModal');

            return Promise.all(['BT-264c034f6a', 'BT-aef07566e6'].map(async (id) => await seen(id).isDisabled() && await seen(id).evaluate((press) => Boolean(press.title) && press.title !== press.getAttribute('aria-label'))));
        });
    },
    sellers: async () => {
        for (const [id, status] of [['BT-34092656da', 'approved'], ['BT-5f992a56c9', 'rejected']]) {
            await step(id, `a seller who waits is ${status}`, status, async () => {
                const seller = one("SELECT id FROM sellers WHERE status='suspended' ORDER BY id DESC LIMIT 1");
                rows(`UPDATE sellers SET status='pending' WHERE id=${seller}`);
                await go(page, `/admin/vendors/view/${seller}`);
                await pause(600);
                await seen(id).click();
                await pause(700);
                const proof = page.locator('.swal2-container input[type=password], .modal.show input[type=password]').locator('visible=true');
                if (await proof.count()) await proof.first().fill(process.env.WORLD_PASSWORD);
                await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm').click()]);
                const now = one(`SELECT status FROM sellers WHERE id=${seller}`);
                rows(`UPDATE sellers SET status='suspended' WHERE id=${seller}`);

                return now;
            });
        }
        await step('BT-41d9d51755', 'a field of a withdrawal method is taken out', -1, async () => {
            await go(page, '/admin/third-party/withdraw-method/update/1');
            await pause(600);
            await page.locator('#add-field, .add-field, [id*="add"][class*="btn"]').locator('visible=true').first().click();
            await pause(500);
            const many = await page.locator('.remove-field').count();
            await page.locator('.remove-field').last().click();
            await pause(500);

            return await page.locator('.remove-field').count() - many;
        });
        await step('BT-180522f578', 'a role nobody holds is deleted after the password', [1, 0], async () => {
            rows("INSERT INTO admin_roles (name, module_access, status, created_at, updated_at) VALUES ('Tick role','[\"order_management\"]',1,NOW(),NOW())");
            const role = one("SELECT MAX(id) FROM admin_roles WHERE name='Tick role'");
            await go(page, '/admin/custom-role/add');
            await pause(700);
            await page.locator(`.delete-data-without-form[data-id="${role}"]`).first().click();
            await pause(600);
            const before = Number(one(`SELECT COUNT(*) FROM admin_roles WHERE id=${role}`));
            await page.locator('.swal2-container input[type=password]').fill(process.env.WORLD_PASSWORD);
            // The page says it and draws itself again two seconds later.
            const drawnAgain = page.waitForEvent('load', { timeout: 15000 });
            await page.locator('.swal2-confirm').click();
            await drawnAgain;
            await pause(600);

            return [before, Number(one(`SELECT COUNT(*) FROM admin_roles WHERE id=${role}`))];
        });
        await step('BT-9a60c80ac1', 'an offline payment method is deleted', [1, 0], async () => {
            rows("INSERT INTO offline_payment_methods (method_name, method_fields, method_informations, status, created_at, updated_at) VALUES ('Tick transfer','[]','[]',0,NOW(),NOW())");
            const id = one("SELECT MAX(id) FROM offline_payment_methods WHERE method_name='Tick transfer'");
            await go(page, '/admin/third-party/offline-payment-method/index');
            await pause(600);
            const before = Number(one(`SELECT COUNT(*) FROM offline_payment_methods WHERE id=${id}`));
            await page.locator(`.delete-data[data-id="delete-method-name-${id}"]`).click();
            await pause(700);
            const proof = page.locator('.swal2-container input[type=password], .modal.show input[type=password]').locator('visible=true');
            if (await proof.count()) await proof.first().fill(process.env.WORLD_PASSWORD);
            await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm, .modal.show .btn-danger').locator('visible=true').first().click()]);

            return [before, Number(one(`SELECT COUNT(*) FROM offline_payment_methods WHERE id=${id}`))];
        });
        await step(['FM-a5b99116e1', '#add-wallet-bonus-setup .form-submit'], 'a wallet bonus is corrected on its page', 'Tick bonus corrected', async () => {
            const id = one('SELECT id FROM add_fund_bonus_categories LIMIT 1') || (rows("INSERT INTO add_fund_bonus_categories (title, description, bonus_type, bonus_amount, min_add_money_amount, max_bonus_amount, start_date_time, end_date_time, is_active, created_at, updated_at) VALUES ('Tick bonus','Tick','percentage',5,10,50,NOW(),DATE_ADD(NOW(), INTERVAL 9 DAY),1,NOW(),NOW())"), one('SELECT MAX(id) FROM add_fund_bonus_categories'));
            await go(page, `/admin/customer/wallet/bonus-setup/edit/${id}`);
            await pause(600);
            await page.fill('[name=title]', 'Tick bonus corrected');
            await seen(['FM-a5b99116e1', '#add-wallet-bonus-setup .form-submit']).click();
            await pause(700);
            const confirm = page.locator('.swal2-confirm');
            await Promise.all([page.waitForNavigation(), (await confirm.isVisible().catch(() => false)) ? confirm.click() : null]);

            return one(`SELECT title FROM add_fund_bonus_categories WHERE id=${id}`);
        });
        await step(['FM-24a1afdfc7', '#add-wallet-bonus-setup .form-submit'], 'a wallet bonus is added', 1, async () => {
            await go(page, '/admin/customer/wallet/bonus-setup');
            await pause(600);
            const before = Number(one('SELECT COUNT(*) FROM add_fund_bonus_categories'));
            const day = (more) => new Date(Date.now() + more * 864e5).toISOString().slice(0, 10);
            await page.locator('[data-k-make]').first().click();
            await pause(700);
            for (const [name, value] of Object.entries({ title: 'Tick bonus two', description: 'Tick', bonus_amount: '5', min_add_money_amount: '10', max_bonus_amount: '50', start_date_time: day(0), end_date_time: day(9) })) await page.locator(`#add-wallet-bonus-setup [name=${name}]`).fill(value);
            await seen(['FM-24a1afdfc7', '#add-wallet-bonus-setup .form-submit']).click();
            await pause(700);
            const confirm = page.locator('.swal2-confirm');
            if (await confirm.isVisible().catch(() => false)) await confirm.click();
            await pause(2500);

            return Number(one('SELECT COUNT(*) FROM add_fund_bonus_categories')) - before;
        });
        await step('BT-68866ced66', 'a social address is saved', 1, async () => {
            await go(page, '/admin/pages-and-media/social-media');
            await pause(700);
            const free = await page.locator('#social-media-links select[name=name] option').evaluateAll((options) => options.map((option) => option.value).filter(Boolean));
            const taken = rows('SELECT name FROM social_medias').map((row) => row.name);
            const name = free.find((one) => !taken.includes(one)) || free[0];
            rows(`DELETE FROM social_medias WHERE name='${name}'`);
            await page.locator(`[data-k-network="${name}"]`).click();
            await page.locator('#social-media-links select[name=name]').selectOption(name, { force: true });
            await page.fill('#link', 'https://example.test/lavkoo');
            await seen('BT-68866ced66').click();
            await pause(1800);

            return Number(one(`SELECT COUNT(*) FROM social_medias WHERE name='${name}' AND link='https://example.test/lavkoo'`));
        });
        await step('BT-38b62e9b79', 'a product attribute is added, opened for editing and left as it was', [1, true, false], async () => {
            await go(page, '/admin/attribute/view');
            await pause(700);
            const name = `Tick ${Date.now() % 100000}`;
            const boxes = page.locator('form:has(#submit-btn) input[name="name[]"]');
            for (let at = 0; at < await boxes.count(); at++) await boxes.nth(at).evaluate((element, value) => { element.value = value; element.dispatchEvent(new Event('input', { bubbles: true })); }, name);
            await seen('BT-38b62e9b79').click();
            await pause(1800);
            const many = Number(one(`SELECT COUNT(*) FROM attributes WHERE name='${name}'`));
            await go(page, '/admin/attribute/view');
            await pause(600);
            await page.locator('.edit-attribute, [class*="attribute-edit"], [data-action*="attribute"], table .btn-outline-primary, table .btn-outline-info').locator('visible=true').first().click();
            await pause(1200);
            const onEditing = await isShown('#cancel-edit-btn');
            if (onEditing) await page.click('#cancel-edit-btn');
            await pause(400);

            return [many, onEditing, await isShown('#cancel-edit-btn')];
        });
        await step('BT-6c9578b80a', 'a test mail is sent from the mail settings', 200, async () => {
            await go(page, '/admin/third-party/mail');
            await pause(600);
            await page.locator('#test-email').evaluateAll((boxes) => boxes.forEach((box) => { box.value = 'tick@world.test'; }));
            const answer = page.waitForResponse((response) => response.request().method() === 'POST');
            await button('BT-6c9578b80a').first().evaluate((element) => element.click());

            return (await answer).status();
        });
        await step('BT-0d03fae174', 'a rider is added', 1, async () => {
            const riders = () => Number(one('SELECT COUNT(*) FROM delivery_men'));
            const before = riders();
            await go(page, '/admin/delivery-man/add');
            await pause(700);
            const phone = `5${String(Date.now()).slice(-8)}`;
            for (const [name, value] of Object.entries({ f_name: 'Tick', l_name: 'Rider', address: 'Test street', identity_number: 'T-1', email: `tick${phone}@world.test`, password: 'Aa!23456789', confirm_password: 'Aa!23456789' })) { const box = page.locator(`[name="${name}"]`).first(); if (await box.count()) await box.fill(value); }
            await page.locator('input[type=tel]').first().fill(phone);
            for (const box of await page.locator('form:has([data-feature="BT-0d03fae174"]) input[type=file]').all()) await box.setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(300) });
            await page.locator('form:has([data-feature="BT-0d03fae174"]) [name=step_up_password]').fill(process.env.WORLD_PASSWORD);
            await seen('BT-0d03fae174').click();
            await pause(800);
            const confirm = page.locator('.swal2-confirm');
            if (await confirm.isVisible().catch(() => false)) await confirm.click();
            await pause(3000);
            // The page leaves for the list once the rider is written, so what it says is read only where none was.
            for (let waited = 0; riders() === before && waited < 12000; waited += 500) await pause(500);

            return riders() - before || page.evaluate(() => [...document.querySelectorAll('.toast, .toast-item, .toast-message, .invalid-feedback')].map((one) => one.innerText.trim()).filter(Boolean).join(' | ').slice(0, 200));
        });
    },
    orders: async () => {
        const order = one('SELECT id FROM orders WHERE edit_due_amount>0 ORDER BY id LIMIT 1');
        await step('BT-33937aee25', 'a long note of a payment is read in full', true, async () => {
            rows(`UPDATE order_edit_histories SET order_due_payment_method='offline_payment', order_due_payment_status='unpaid', order_due_payment_info=JSON_OBJECT('method_id', 1, 'method_name', 'Test bank transfer', 'payment_note', REPEAT('a long note of the customer ', 20)) WHERE order_id=${order}`);
            await go(page, `/admin/orders/details/${order}`);
            await pause(700);
            // What was asked for later stands under the first payment, behind "see more".
            await page.click('#paymentInfoCollapse');
            await pause(600);
            await seen('BT-33937aee25').click();
            await pause(700);

            return (await page.locator('.modal.show').innerText()).includes('a long note of the customer '.repeat(20).trim());
        });
        await step('BT-8b7da3702e', 'an amount that is due is moved to the rider', [true, 'cash_on_delivery'], async () => {
            rows(`UPDATE order_edit_histories SET order_due_payment_method=NULL, order_due_payment_info=NULL WHERE order_id=${order}`);
            await go(page, `/admin/orders/details/${order}`);
            await pause(700);
            await seen('BT-8b7da3702e').click();
            await pause(700);
            const isOpen = await isShown('#switchToCODModal');
            await Promise.all([page.waitForNavigation(), page.locator('#switchToCODModal [type=submit], #switchToCODModal a.btn-primary').first().click()]);

            return [isOpen, one(`SELECT order_due_payment_method FROM order_edit_histories WHERE order_id=${order} ORDER BY id DESC LIMIT 1`)];
        });
    },
    goods: async () => {
        await step('BT-1307587e87', 'an edit of a blog category is left as it was', [true, false], async () => {
            await go(page, '/admin/blog/add');
            await pause(900);
            await page.locator('[href="#offcanvasCategory"]').first().click();
            await pause(1500);
            await page.locator('.edit-category-btn').locator('visible=true').first().click();
            await pause(1300);
            const open = await isShown('.category-edit-form');
            await seen('BT-1307587e87').click();
            await pause(400);

            return [open, await isShown('.category-edit-form')];
        });
        await step('BT-16063faaca', 'a product is chosen for the clearance and taken out, chosen again and added', [1, 0, 1], async () => {
            const product = () => Number(one("SELECT COUNT(*) FROM stock_clearance_products WHERE added_by='admin'"));
            const before = product();
            await go(page, '/admin/deal/clearance-sale');
            await pause(800);
            await page.locator('[href="#product-add-modal"], [data-bs-target="#product-add-modal"]').locator('visible=true').first().click();
            await pause(900);
            const choose = async () => {
                await page.locator('.select-clearance-product-item').locator('visible=true').last().click();
                await pause(1300);
            };
            await choose();
            const found = [await button('BT-16063faaca').count()];
            await seen('BT-16063faaca').click();
            await pause(700);
            found.push(await button('BT-16063faaca').count());
            await page.keyboard.press('Escape');
            await go(page, '/admin/deal/clearance-sale');
            await pause(800);
            await page.locator('[href="#product-add-modal"], [data-bs-target="#product-add-modal"]').locator('visible=true').first().click();
            await pause(900);
            await choose();
            for (const box of await page.locator('#product-add-modal input[type=number]').locator('visible=true').all()) await box.fill('5');
            await seen('BT-80e458766b').click();
            await pause(2500);

            return [...found, product() - before];
        });
        await step('BT-13be4c3b79', 'a product of a seller is refused with a reason', ['2', 'Tick: the picture is not of the product'], async () => {
            const id = one("SELECT id FROM products WHERE added_by='seller' AND request_status=0 LIMIT 1");
            await pause(3500);
            await go(page, `/admin/products/view/vendor/${id}`);
            await pause(700);
            await page.locator('[data-bs-target="#publishNoteModal"]').click();
            await pause(700);
            await page.locator('#product-status-denied textarea').fill('Tick: the picture is not of the product');
            await seen('BT-13be4c3b79').click();
            await pause(800);
            const confirm = page.locator('.swal2-confirm');
            if (await confirm.isVisible().catch(() => false)) await Promise.all([page.waitForNavigation(), confirm.click()]); else await pause(2500);
            const [row] = rows(`SELECT request_status, denied_note FROM products WHERE id=${id}`);
            rows(`UPDATE products SET request_status=0, denied_note=NULL WHERE id=${id}`);

            return [row.request_status, row.denied_note];
        });
        await step('BT-6bc204af9e', 'the picture for search engines opens large', true, async () => {
            const id = one("SELECT id FROM products WHERE added_by='admin' AND thumbnail IS NOT NULL LIMIT 1");
            artisan('tinker', `--execute=$p=App\\Models\\Product::withoutGlobalScopes()->find(${id}); Illuminate\\Support\\Facades\\Storage::disk("public")->put("product/meta/".$p->getRawOriginal("thumbnail"), Illuminate\\Support\\Facades\\Storage::disk("public")->get("product/thumbnail/".$p->getRawOriginal("thumbnail")));`);
            rows(`UPDATE products SET meta_image=thumbnail WHERE id=${id}`);
            await go(page, `/admin/products/view/in-house/${id}`);
            await pause(700);
            await seen('BT-6bc204af9e').click();
            await pause(900);

            return page.locator('.modal.show img, .lightbox img, .lb-image').locator('visible=true').count().then((many) => many > 0);
        });
        await step(['FM-172ca3a695', '.delete-page-setup-image'], 'the picture of a page is taken away', [true, false], async () => {
            await go(page, '/admin/pages-and-media/update?slug=our-story');
            await pause(700);
            const chosen = page.locator('form input[type=file]').first();
            await chosen.setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(600) });
            await pause(500);
            await page.locator('form:has([name=banner]) [name=step_up_password]').fill(process.env.WORLD_PASSWORD);
            await Promise.all([page.waitForNavigation(), page.locator('form:has([name=banner]) [type=submit]').click()]);
            await go(page, '/admin/pages-and-media/update?slug=our-story');
            await pause(700);
            const before = await button(['FM-172ca3a695', '.delete-page-setup-image']).count() > 0;
            await button(['FM-172ca3a695', '.delete-page-setup-image']).first().evaluate((element) => element.click());
            await pause(900);
            const confirm = page.locator('.swal2-confirm, .modal.show .btn-danger, .modal.show .btn-primary').locator('visible=true');
            if (await confirm.count()) await confirm.first().click();
            await pause(2000);
            await go(page, '/admin/pages-and-media/update?slug=our-story');

            return [before, await button(['FM-172ca3a695', '.delete-page-setup-image']).count() > 0];
        });
        await step('BT-5d89029cbd', 'a sitemap that was made elsewhere is uploaded', 1, async () => {
            const files = () => page.locator('li:has(.k-maps__name)').count();
            await go(page, '/admin/seo-settings/sitemap');
            const before = await files();
            await page.locator('[data-bs-target="#sitemap-upload-modal"]').first().click();
            await pause(700);
            await page.locator('#sitemap-upload-modal input[type=file]').setInputFiles({ name: 'tick.xml', mimeType: 'text/xml', buffer: Buffer.from('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>http://127.0.0.1:8420/</loc></url></urlset>') });
            await pause(500);
            await seen('BT-5d89029cbd').click();
            await pause(3500);
            await go(page, '/admin/seo-settings/sitemap');

            return await files() - before;
        });
        await step('BT-3ffa937743', 'a line more is given to a rule of a contract', 1, async () => {
            await go(page, `/admin/operational-costs/contracts/1/rules/create`);
            await pause(700);
            const box = button('BT-3ffa937743').first();
            const rowsOf = () => box.evaluate((element) => [...element.closest('form').querySelectorAll('input')].filter((one) => !one.closest('.is-spare')).length);
            const before = await rowsOf();
            await box.evaluate((element) => element.click());
            await pause(400);

            return Math.sign(await rowsOf() - before);
        });
    },
    settings: async () => {
        for (const [id, address, part] of [['/admin/system-setup/environment-setup', '#collapseES_01'], ['/admin/business-settings/web-config', '#collapseGeneralSetup_01'], ['/admin/system-setup/login-settings/login-url-setup', '#collapseLoginUrl_01'], ['/admin/system-setup/software-update', '#collapseSoftwareUpdate_01']].map(([address, part]) => [['BT-ee27b4cc64', `${part} > summary`], address, `${part} > p`])) {
            await step(id, `the guide of ${address} folds and unfolds its part`, [true, false, true], async () => {
                await go(page, address);
                await page.locator('.view-guideline-btn').first().click();
                await pause(900);
                const found = [await isShown(part)];
                for (let time = 0; time < 2; time++) { await seen(id).click(); await pause(700); found.push(await isShown(part)); }

                return found;
            });
        }
        await step('BT-bc464d33bf', 'the maintenance dialog is left and nothing changed', [true, false, '0'], async () => {
            await go(page, '/admin/business-settings/web-config');
            await pause(600);
            await page.locator('.maintenance-mode-show').first().evaluate((element) => element.click());
            await pause(900);
            const open = await seen('BT-bc464d33bf').isVisible();
            await seen('BT-bc464d33bf').click();
            await pause(900);

            return [open, await seen('BT-bc464d33bf').isVisible(), one("SELECT value FROM business_settings WHERE type='maintenance_mode'")];
        });
        await step('BT-210cc10ed0', 'reset of the bulk import lets the chosen file go', [1, 0], async () => {
            await go(page, '/admin/products/bulk-import');
            const chosen = () => page.locator('input[type=file]').first().evaluate((element) => element.files.length);
            await page.locator('input[type=file]').first().setInputFiles({ name: 'tick.xlsx', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', buffer: Buffer.from('tick') });
            const before = await chosen();
            await seen('BT-210cc10ed0').click();
            await pause(2500);

            return [before, await chosen()];
        });
        await step('BT-59b92afc08', 'a banner is added and corrected', [1, 'https://example.test/tick'], async () => {
            const many = () => Number(one('SELECT COUNT(*) FROM banners'));
            const before = many();
            await go(page, '/admin/banner/list');
            await page.click('#main-banner-add');
            await pause(900);
            const form = page.locator('form:has([data-feature="BT-59b92afc08"])');
            await form.locator('[name=resource_type]').selectOption('custom', { force: true });
            await pause(400);
            await form.locator('[name=url]').fill('https://example.test/first');
            for (const box of await form.locator('input[type=file]').all()) await box.setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(700) });
            await pause(500);
            await Promise.all([page.waitForNavigation(), seen('BT-59b92afc08').click()]);
            const added = many() - before;
            const id = one('SELECT MAX(id) FROM banners');
            await go(page, `/admin/banner/update/${id}`);
            await pause(600);
            await page.fill('[name=url]', 'https://example.test/tick');
            await Promise.all([page.waitForNavigation(), page.locator('form:has([name=url]) [type=submit]').first().click()]);

            return [added, one(`SELECT url FROM banners WHERE id=${id}`)];
        });
        await step('BT-9a635ba22e', 'a line of an order that is edited goes up and down by one', [1, 0], async () => {
            const order = one("SELECT o.id FROM orders o JOIN order_details d ON d.order_id=o.id WHERE o.seller_is='admin' AND o.order_status='pending' AND o.payment_status='unpaid' AND o.payment_method='cash_on_delivery' AND o.order_type='default_type' ORDER BY o.id DESC LIMIT 1");
            await go(page, `/admin/orders/details/${order}`);
            await pause(700);
            await page.locator('[data-bs-target="#confirm-edit-order-modal"]').first().click();
            await pause(700);
            await page.click('#confirm-edit-order');
            await pause(2500);
            const many = () => page.locator('.offcanvas.show input[type=number], .offcanvas.show .input-number, .offcanvas.show [name*=quantity], .offcanvas.show [name*=qty]').locator('visible=true').first().inputValue().then(Number);
            const before = await many();
            await page.locator('.offcanvas.show [data-action="plus"]').locator('visible=true').first().click();
            await pause(1500);
            const more = await many();
            await seen('BT-9a635ba22e').click();
            await pause(1500);

            return [more - before, await many() - before];
        });
    },
    taxes: async () => {
        const narrowed = (id, address, act) => step(id, `the filter on ${address.split('?')[0]} narrows what is listed`, true, async () => {
            await go(page, address);
            await pause(700);
            const many = () => page.locator('table tbody tr').count();
            const was = await many();
            await Promise.all([page.waitForNavigation(), act(button(id))]);
            await pause(700);

            return was > 0 && await many() < was ? true : [was, await many()];
        });
        const taken = (id, address) => step(id, `the file of ${address.split('?')[0]} is taken`, true, async () => {
            await go(page, address);
            await pause(700);
            await button(id).first().waitFor({ state: 'attached' });
            const file = page.waitForEvent('download', { timeout: 60000 });
            await button(id).first().evaluate((element) => element.click());

            return require('fs').statSync(await (await file).path()).size > 1000;
        });
        const nothing = async (form) => { await form.locator('[name=search]').first().fill('zzzz'); await form.locator('[name=search]').first().press('Enter'); };
        await narrowed('FL-5d5815dec9', '/admin/report/vendor-wise-taxes', nothing);
        await narrowed('FL-7d30129689', '/admin/report/vendor-wise-taxes', async (form) => { await form.locator('[name=shop_id]').selectOption('3', { force: true }); await form.locator('[type=submit]').click(); });
        await taken('EX-94c0ebe12f', '/admin/report/vendor-wise-taxes');
        await narrowed('FL-5d5815dec9', '/admin/report/vendor-tax-report?shop_id=3', nothing);
        const line = one('SELECT order_details_id FROM refund_requests ORDER BY id LIMIT 1');
        rows(`UPDATE order_details SET digital_file_after_sell='tick.zip' WHERE id=${line}`);
        artisan('tinker', '--execute=Illuminate\\Support\\Facades\\Storage::disk("public")->put("product/digital-product/tick.zip", str_repeat("tick", 500));');
        await taken(['SC-a4605afc6b', 'a[download][href*="tick.zip"], a[href*="tick.zip"]'], `/admin/refund-section/refund/details/${one('SELECT id FROM refund_requests ORDER BY id LIMIT 1')}`);
        rows(`UPDATE order_details SET digital_file_after_sell=NULL WHERE id=${line}`);
    },
    filters: async () => {
        const old = { date_type: 'custom_date', from: '2020-01-01', to: '2020-01-31' };
        // What stands once for every thing that is listed: a line of a table, or the card, the slip or the word it has become.
        const listed = (rowsOf = 'table tbody tr') => page.evaluate((one) => [...document.querySelectorAll(one)].filter((row) => !row.closest('.modal, .offcanvas')).length, rowsOf);
        const ask = async (id, fields) => {
            await button(id).first().evaluate((form, wanted) => {
                Object.entries(wanted).forEach(([name, value]) => {
                    [...form.elements].filter((field) => field.name === name).forEach((field) => {
                        if (field.type === 'checkbox') field.checked = value; else field.value = value;
                        field.disabled = false;
                        // The days of this form bound each other as they are chosen.
                        if (field.type === 'date' && form.matches('[data-k-cost-ask]')) field.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                });
            }, fields);
            await Promise.all([page.waitForNavigation(), button(id).first().evaluate((form) => {
                const send = [...form.elements].find((field) => field.type === 'submit') || document.querySelector(`[type=submit][form="${form.id}"]`);
                if (send) send.click(); else form.requestSubmit();
            })]);
            await pause(700);
        };
        const fewer = (id, address, fields, rowsOf) => step(id, `the filter on ${address.split('?')[0]} narrows what is listed`, true, async () => {
            await go(page, address);
            await pause(600);
            const was = await listed(rowsOf);
            await ask(id, fields);
            const now = await listed(rowsOf);

            return was > 0 && now < was ? true : [was, now];
        });
        const answers = (id, address, fields, words) => step(id, `the question asked on ${address.split('?')[0]} is answered`, true, async () => {
            await go(page, address);
            await pause(600);
            const said = () => button(id).first().evaluate((form) => (form.closest('.k-tried, .k-pane') || form.closest('.content')).innerText);
            const was = await said();
            await ask(id, fields);
            const now = await said();

            return !words.test(was) && words.test(now) ? true : [was.slice(-80), now.slice(-120)];
        });
        // The list of the clearance is searched once a product stands in it.
        rows("INSERT INTO stock_clearance_products (added_by,product_id,setup_id,is_active,discount_type,discount_amount,created_at,updated_at) SELECT 'admin',13,1,1,'percentage',5,NOW(),NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM stock_clearance_products WHERE added_by='admin')");
        artisan('cache:clear');
        await fewer('FL-5d5815dec9', '/admin/deal/clearance-sale', { searchValue: 'zzzz' });
        await fewer('FL-d315237bf4', '/admin/delivery-man/rating/1', { searchValue: 'zzzz' }, '.k-words-of > li');
        await fewer('FL-0551728cf8', '/admin/marketplace/seller-verification', { status: 'expired' }, '.k-proof');
        rows("INSERT INTO inventory_cost_layers (inventory_location_id,product_id,variant_key,sku,source_type,dedupe_key,received_at,quantity_received,quantity_remaining,unit_cost,currency,created_at) VALUES (1,2,'','TICK-1','manual','tick-1',NOW(),5,5,10,'SAR',NOW()),(1,2,'','TICK-2','manual','tick-2',NOW(),5,5,10,'SAR',NOW())");
        await fewer('FL-ff60d38a1f', '/admin/operational-costs/product-costs', { q: 'TICK-2' }, '.k-batches__list > li');
        rows("DELETE FROM inventory_cost_layers WHERE dedupe_key LIKE 'tick-%'");
        await fewer('FL-9af0eaab1b', '/admin/operational-costs/profit', { from: old.from, to: old.to });
        await fewer('FL-0742a95ff6', '/admin/report/all-product', old);
        await fewer('FL-4e4b652757', '/admin/report/order', old);
        await fewer('FL-6281ff441c', '/admin/report/vendor-earning', { date_type: 'today' });
        await fewer('FL-a6cd3b5b07', '/admin/reviews/list', { to: old.to }, '.k-voice');
        await fewer('FL-7825d687c4', '/admin/transaction/expense-transaction-list', old);
        await fewer('FL-e2212edea4', '/admin/transaction/order-transaction-list', old);
        await fewer('FL-92ddc7e2ec', '/admin/customer/subscriber-list', { choose_first: '3' }, 'li:has(> a[href^="mailto:"])');
        await answers('FL-6c86e4196b', '/admin/marketplace/commission-rules', { preview_amount: '100', preview_seller_id: '1' }, /يبقى للمتجر/);
        await answers('FL-619fbd8075', '/admin/marketplace/shipping-zones', { country: 'SA', weight: '2', order_value: '100' }, /يقع في منطقة:/);
        await answers('FL-1a439cff9e', '/admin/marketplace/payment-routing', { amount: '100', country: 'SA' }, /بالترتيب/);
        await step('FL-508a057c86', 'as many barcodes are drawn as were asked for', 9 / 4, async () => {
            await go(page, '/admin/products/barcode/2');
            const drawn = () => page.locator('.barcode_image, .barcodea4 .item, [class*=barcode] .item').count();
            const was = await drawn();
            // The sheet is drawn anew while the number is typed.
            await page.locator('[data-feature="FL-508a057c86"] [name=limit]').fill('9');
            await pause(700);

            return await drawn() / was;
        });
        rows("INSERT INTO categories (name,slug,icon,parent_id,position,created_at) VALUES ('Tick deep','tick-deep','',39,2,NOW()),('Other deep','other-deep','',39,2,NOW())");
        await fewer('FL-7ba15ae3cb', '/admin/sub-sub-category/view', { searchValue: 'Tick' }, '.k-leaf');
        rows("DELETE FROM categories WHERE slug IN ('tick-deep','other-deep')");
        await answers('FL-efdc802e96', '/admin/support-ticket/view', { searchValue: 'zzzz' }, /لا يوجد|لا توجد|لم /);
        rows("INSERT INTO restock_products (product_id,created_at,updated_at) VALUES (2,NOW(),NOW()),(2,'2021-05-05','2021-05-05')");
        await fewer('FL-959b68bbad', '/admin/products/request-restock-list', { to: '2022-01-01' }, '.k-queue');
        rows('DELETE FROM restock_products WHERE product_id=2');
        rows("INSERT INTO provider_api_logs (provider,operation,correlation_id,method,url,success,created_at) VALUES ('m5azn','tick','tick','GET','https://tick.test',1,NOW()),('torod_point','tick','tick','GET','https://tick.test',0,NOW())");
        await fewer('FL-c706ec4ba4', '/admin/fulfillment-providers/logs', { provider: 'm5azn', operation: 'tick' }, '.k-talk__pair');
        rows("DELETE FROM provider_api_logs WHERE operation='tick'");
        await answers('FL-18262d1601', '/admin/analytics/journeys', { visitor: one('SELECT visitor_id FROM analytics_events GROUP BY 1 ORDER BY COUNT(*) DESC LIMIT 1') }, /أول ظهور/);
        await answers('FL-c0eb615eb7', '/admin/operational-costs/contracts/1', { on: '2020-01-01' }, /لم تكن/);
        await step('FL-913870f9f9', 'the question asked on /admin/shipping/destination-permissions is answered', true, async () => {
            await go(page, '/admin/shipping/destination-permissions');
            const passport = async () => (await page.locator('.k-passport').allInnerTexts()).join(' ');
            const was = await passport();
            await page.fill('#product_id', one('SELECT name FROM products WHERE id=2'));
            await Promise.all([page.waitForNavigation(), page.locator('.k-passport__found a[href$="product_id=2"]').click()]);

            return !/Elvane/.test(was) && /Elvane/.test(await passport());
        });
        const holds = (id, address, field, value, opened) => step(id, `the choice made on ${address.split('?')[0]} is kept by the page it opens`, [value, true], async () => {
            await go(page, address);
            await pause(700);
            await button(id).first().locator(`[name=${field}]`).evaluate((select, wanted) => { select.value = wanted; }, value);
            await Promise.all([page.waitForNavigation(), button(id).first().evaluate((form) => { const send = form.querySelector('[type=submit]'); if (send) send.click(); else form.requestSubmit(); })]);
            await pause(700);

            return [new URL(page.url()).searchParams.get(field), await opened()];
        });
        await holds('FL-def2bbf5d5', '/admin/system-setup/email-templates/customer/registration-verification', 'market', 'KW', async () => await button('FL-def2bbf5d5').first().locator('[name=market]').inputValue() === 'KW');
        await holds('FL-edc46cd6cb', '/admin/push-notification/index', 'market', 'KW', async () => await button('FL-edc46cd6cb').first().locator('[name=market]').inputValue() === 'KW');
        await holds('FL-4f845a2b39', '/admin/seo-settings/translations', 'entity_type', 'brand', async () => await button('FL-4f845a2b39').first().locator('[name=entity_type]').inputValue() === 'brand');
        await step('FL-2babd58cb6', 'the search of the chats keeps the customers who fit', true, async () => {
            await go(page, '/admin/messages/index/customer');
            await pause(700);
            const shown = () => page.locator('.k-parley__one').locator('visible=true').count();
            const was = await shown();
            await page.fill('#myInput', 'zzzz');
            await page.locator('#myInput').press('Enter');
            await pause(700);
            const now = await shown();

            return was > 0 && now === 0 ? true : [was, now];
        });
        await step('FM-7a03a26c50', 'an answer to a customer is sent and stands in the chat', 1, async () => {
            await go(page, '/admin/messages/index/customer');
            await pause(700);
            const form = button('FM-7a03a26c50').first();
            await form.locator('[name=message]').fill('Tick answer');
            await form.locator('button[type=submit], #msgSendBtn').first().click();
            await pause(3000);
            const many = Number(one("SELECT COUNT(*) FROM chattings WHERE message='Tick answer'"));
            rows("DELETE FROM chattings WHERE message='Tick answer'");

            return many;
        });
        await step('FL-21427f75d2', 'the four sheets of the costs are taken for the days that are asked for', [true, true, true, true], async () => {
            await go(page, '/admin/operational-costs/reports');
            await pause(700);
            const taken = [];
            for (const form of await button('FL-21427f75d2').all()) {
                const file = page.waitForEvent('download', { timeout: 60000 });
                await form.evaluate((sheet) => sheet.requestSubmit());
                taken.push(require('fs').statSync(await (await file).path()).size > 100);
            }

            return taken;
        });
        const customer = one('SELECT id FROM users WHERE is_active=1 ORDER BY id LIMIT 1');
        rows(`INSERT INTO wallet_transactions (user_id,transaction_id,credit,debit,admin_bonus,balance,transaction_type,created_at,updated_at) VALUES (${customer},'tick-1',10,0,2,12,'add_fund',NOW(),NOW()),(${customer},'tick-2',10,0,3,12,'add_fund','2021-02-02','2021-02-02')`);
        await fewer('FL-88e3136002', '/admin/transaction/wallet-bonus?date_type=custom_date&from=2020-01-01&to=2030-01-01', { date_type: 'custom_date', from: '2021-01-01', to: '2021-12-31' });
        rows("DELETE FROM wallet_transactions WHERE transaction_id LIKE 'tick-%'");
        const goods = () => page.locator('.pos-product-item, .pos-item-wrap .action-select-product, .action-select-product').count();
        await step('FL-e47e353d10', 'the search of the till keeps the products that fit', true, async () => {
            await go(page, '/admin/pos');
            await pause(700);
            const was = await goods();
            await ask('FL-e47e353d10', { searchValue: 'Glowmere Aloe mascara 13' });
            const now = await goods();

            return was > now && now > 0 ? true : [was, now];
        });
        await step('FL-75bee940d8', 'the till shows the kind of product that is asked for', true, async () => {
            await go(page, '/admin/pos');
            await pause(700);
            const was = await goods();
            await ask('FL-75bee940d8', { product_type: 'digital' });
            const now = await goods();

            return now > 0 && now !== was ? true : [was, now];
        });
        const lines = () => page.locator('.product-qty').count();
        await step('FL-4e4e9a2749', 'a product is put in the basket of the till from its quick view', true, async () => {
            await go(page, '/admin/pos?searchValue=Glowmere+Aloe+mascara+13');
            await pause(900);
            await page.locator('.action-select-product, .pos-product-item').first().click();
            await pause(2000);
            await button('FL-4e4e9a2749').first().locator('.quick-view-modal-add-cart-button').locator('visible=true').click();
            await pause(2500);

            return await lines() > 0;
        });
        await step('BT-bb57b16606', 'the basket of the till is emptied once that is confirmed', 0, async () => {
            await go(page, '/admin/pos');
            await pause(900);
            await page.locator('[data-bs-target="#clearCartModal"]').first().click();
            await pause(600);
            await seen('BT-bb57b16606').click();
            await pause(1800);

            return lines();
        });
        await step('FL-5d5815dec9', 'the search of the tax details keeps the order that fits', true, async () => {
            await go(page, `/admin/report/get-tax-report?date_range_type=this_fiscal_year&calculate_tax_on=all_source&tax_rate[]=${one('SELECT id FROM taxes ORDER BY id LIMIT 1')}`);
            await pause(700);
            const [details, form] = await page.evaluate(() => [document.querySelector('a[href*="get-tax-details"]')?.href, document.querySelector('form')?.outerHTML.length]);
            if (!details) return `no line of the report leads to its details (${form})`;
            await go(page, details.replace(/^https?:\/\/[^/]+/, ''));
            await pause(700);
            const was = await listed();
            await ask('FL-5d5815dec9', { search: 'zzzz' });

            return was > await listed() ? true : [was, await listed()];
        });
        await step(['SC-ab2d4213bf', '.lang_tab .lang-link'], 'the words of a message are written in each language', true, async () => {
            await go(page, '/admin/push-notification/index');
            await pause(700);
            const shown = () => page.locator('.lang-form:visible').first().getAttribute('class');
            const was = await shown();
            await page.locator('.lang_tab .lang-link:not(.active)').first().click();
            await pause(500);

            return await shown() !== was;
        });
    },

    /** Forms of the administration that need words of their own: each is filled as a person fills it, sent by its own button, and the row it writes is read. */
    async rare() {
        await step('TB-b2367ce34c', 'the words of a product are read in another language in its page', [true, true], async () => {
            await go(page, '/admin/products/view/in-house/2');
            await pause(700);
            const tab = page.locator('[data-feature="TB-b2367ce34c"]:not(.active)').locator('visible=true').first();
            const target = page.locator(await tab.getAttribute('data-target-tab'));
            await tab.click();
            await pause(600);

            return [await target.isVisible(), await page.locator('.language-wise-details').locator('visible=true').count() === 1];
        });
        await step(over('image'), 'the pencil on the picture of a brand opens the window that chooses a file', 'a file can be chosen', async () => {
            await go(page, `/admin/brand/update/${one('SELECT MIN(id) FROM brands')}`);
            await pause(900);
            await Promise.all([page.waitForEvent('filechooser', { timeout: 8000 }), button(over('image')).first().evaluate((element) => element.click())]);

            return 'a file can be chosen';
        });
        for (const [id, address, prefix, table] of [['BT-c2dc68ded0', '/admin/commerce/campaigns', 'cp', 'experience_campaigns'], ['BT-c92a872456', '/admin/commerce/collections', 'cx', 'product_collections']]) {
            await step(id, `${address}: a new one is made by its form`, 1, async () => {
                await go(page, address);
                await pause(600);
                const name = `Tick ${Date.now()}`;
                const form = page.locator(`form:has(#${prefix}-submit)`);
                await page.locator('[data-k-make]').locator('visible=true').first().click();
                await pause(600);
                for (const box of await form.locator('input[required], input[type=text], input[name*=name]').locator('visible=true').all()) {
                    const type = await box.getAttribute('type');
                    if (type === 'datetime-local') await box.fill('2027-01-01T10:00'); else if (type === 'number') await box.fill('5'); else if (type !== 'checkbox' && type !== 'radio' && !await box.inputValue()) await box.fill(name.replace(/ /g, '-').toLowerCase());
                }
                await form.locator('[name=name]').first().fill(name);
                await seen(id).click();
                await pause(3500);
                const made = Number(one(`SELECT COUNT(*) FROM ${table} WHERE name='${name}'`));
                if (!made) console.log((await page.locator('.toast-message, .toast, .invalid-feedback, .alert').locator('visible=true').allInnerTexts()).join(' / ').slice(0, 300));
                rows(`DELETE FROM ${table} WHERE name='${name}'`);

                return made;
            });
        }
        await step('BT-b68de422c8', 'the number of a product goes down by one in the window that adds it to an order', [2, 1], async () => {
            const order = one("SELECT o.id FROM orders o JOIN order_details d ON d.order_id=o.id WHERE o.seller_is='admin' AND o.order_status='pending' AND o.payment_status='unpaid' AND o.payment_method='cash_on_delivery' AND o.order_type='default_type' AND o.storefront_country='SA' LIMIT 1");
            await go(page, `/admin/orders/details/${order}`);
            await pause(700);
            await page.locator('[data-bs-target="#confirm-edit-order-modal"]').first().click();
            await pause(700);
            await page.click('#confirm-edit-order');
            await pause(2500);
            await page.locator('.offcanvas.show input[type=search], .offcanvas.show input[type=text], .offcanvas.show [name=searchValue]').locator('visible=true').first().pressSequentially('Glowmere', { delay: 60 });
            await pause(2500);
            await page.locator('.offcanvas.show [data-product-id], .offcanvas.show .search-result-product, .offcanvas.show .select-order-product, .offcanvas.show [class*=search-result] [data-id]').locator('visible=true').first().click();
            await seen('BT-b68de422c8').waitFor({ timeout: 9000 });
            const box = page.locator('.modal.show [name=quantity]').first();
            await page.locator('.modal.show [data-type=plus]').first().click();
            await pause(1200);
            const up = Number(await box.inputValue());
            await seen('BT-b68de422c8').click();
            await pause(1200);

            return [up, Number(await box.inputValue())];
        });
        await step('BT-aef07566e6', 'an empty basket of the till cannot be put aside', [true, true], async () => {
            await go(page, '/admin/pos');
            await pause(1500);

            return [await button('BT-aef07566e6').first().isDisabled(), await button('BT-aef07566e6').first().isVisible()];
        });
        await step('BT-0b87cf1430', 'a value recorded for the sizes is added to the sizes of a product by one press', true, async () => {
            rows("INSERT INTO attribute_option_values (attribute_id,market,value,label,sort_order,is_active,created_at,updated_at) VALUES (1,'SA','75 ml','75 ml',8,1,NOW(),NOW())");
            await go(page, '/admin/products/update/2');
            await pause(1500);
            rows("DELETE FROM attribute_option_values WHERE value='75 ml'");
            const chip = button('BT-0b87cf1430').first();
            const value = await chip.getAttribute('data-value');
            const field = page.locator(`#${await chip.evaluate((one) => one.closest('[data-target-input]').dataset.targetInput)}`);
            const before = await field.inputValue();
            await chip.evaluate((one) => one.click());
            await pause(800);

            return !before.split(',').includes(value) && (await field.inputValue()).split(',').includes(value);
        });
        await step('BT-bdaadd3f7f', 'a file chosen for a kind of a digital product is let go', [true, 0], async () => {
            await go(page, '/admin/products/update/16003');
            await pause(1500);
            await page.locator('#digital-product-type-input').evaluate((list) => { list.value = 'ready_product'; $(list).trigger('change'); });
            await page.locator('#digital-product-type-select').evaluate((list) => { list.options[1].selected = true; $(list).trigger('change'); });
            await pause(900);
            await page.locator('[name^="extensions_options"]').first().evaluate((list) => $(list).tagsinput('add', 'pdf'));
            await pause(3500);
            const field = page.locator('.variation-upload-item input[type=file]').first();
            await field.setInputFiles({ name: 'tick.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 tick') });
            await pause(900);
            const taken = await field.evaluate((one) => one.files.length === 1);
            await button('BT-bdaadd3f7f').first().evaluate((one) => one.click());

            return [taken, await field.evaluate((one) => one.files.length)];
        });
        await step('BT-eb47095254', 'a door of the interface that only reads is asked from its page and its answer is shown', ['200', true], async () => {
            const open = (yes) => artisan('tinker', `--execute=app(App\\Services\\Platform\\Policy::class)->save(['developer_console_enabled' => ${yes}]);`);
            open(true);
            await go(page, '/admin/developer/customer_app');
            await pause(700);
            const doors = await page.locator('a[href*="/admin/developer/endpoint/"]').evaluateAll((all) => all.filter((one) => /v1\/config(\s|$)/.test(one.innerText)).map((one) => one.getAttribute('href')));
            await go(page, new URL(doors[0], BASE).pathname);
            await pause(500);
            await seen('BT-eb47095254').click();
            await page.waitForFunction(() => /\d/.test(document.querySelector('[data-console-status]').textContent), null, { timeout: 15000 });

            open(false);

            return [(await page.locator('[data-console-status]').textContent()).trim(), (await page.locator('[data-console-body]').textContent()).includes('{')];
        });
        await step('EX-cc971e4bbf', 'a picture of a claim for money back is brought from its window', true, async () => {
            await go(page, '/admin/refund-section/refund/details/2536');
            await pause(600);
            const address = await button('EX-cc971e4bbf').first().evaluate((one) => one.href);

            return /^image\//.test((await page.request.get(address)).headers()['content-type'] || '');
        });
        await step('BT-e1b6696aa7', 'a film sent in a conversation is seen in the window of its message', true, async () => {
            await go(page, '/admin/messages/index/customer');
            await pause(1500);
            const film = page.locator('[data-feature="BT-e1b6696aa7"]:has(video)').first();
            const target = await film.getAttribute('data-bs-target');
            await film.evaluate((one) => one.click());
            await pause(900);

            return await page.locator(`${target}.show`).count() === 1;
        });
    },
    async gateway() {
        await step('FM-d20533b7e7', 'the name a gateway shows is changed in its window', 'Tick gateway', async () => {
            const kept = () => rows("SELECT additional_data, live_values, is_active FROM addon_settings WHERE key_name='paytabs'")[0];
            const before = kept();
            rows(`UPDATE addon_settings SET live_values='{"gateway":"paytabs","mode":"test","status":0,"profile_id":"1","server_key":"1","base_url":"https://example.test"}' WHERE key_name='paytabs'`);
            artisan('cache:clear');
            await go(page, '/admin/third-party/payment-method');
            await pause(800);
            const form = page.locator('form[data-feature="FM-d20533b7e7"]:has([name=gateway][value=paytabs])').first();
            const pane = await form.evaluate((one) => (one.closest('.offcanvas') || one.querySelector('.offcanvas')).id);
            await page.locator(`[href="#${pane}"], [data-bs-target="#${pane}"]`).first().evaluate((one) => one.click());
            await pause(900);
            for (const field of await form.locator('input:not([type=hidden]):not([type=file]):not([type=checkbox]):not([type=radio])').all()) if (!await field.inputValue()) await field.fill('1');
            await form.locator('[name=gateway_title]').fill('Tick gateway');
            const secret = form.locator('[name=step_up_password]');
            if (await secret.count()) await secret.first().fill(process.env.WORLD_PASSWORD);
            await form.locator('[type=submit]').first().click();
            await pause(3500);
            const now = kept();
            if (now.additional_data === before.additional_data) console.log((await page.locator('[class*=toast], .invalid-feedback').allInnerTexts()).join(' / ').slice(0, 300));
            rows(`UPDATE addon_settings SET additional_data='${String(before.additional_data).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}' WHERE key_name='paytabs'`);
            rows(`UPDATE addon_settings SET live_values='${before.live_values}', is_active=${before.is_active} WHERE key_name='paytabs'`);
            artisan('cache:clear');

            return JSON.parse(now.additional_data).gateway_title;
        });
    },
    async filled() {
        const day = (more) => new Date(Date.now() + more * 864e5).toISOString().slice(0, 10);
        const mark = `Tick ${Date.now() % 1e6}`;
        const image = (side) => ({ name: 'tick.png', mimeType: 'image/png', buffer: picture(side) });
        const fill = async (form, fields) => {
            for (const [name, value] of Object.entries(fields)) {
                const field = form.locator(`[name="${name.replace(/^\d+:/, '')}"]`).nth(Number((name.match(/^(\d+):/) || [0, 0])[1]));
                if (value && value.buffer) await field.setInputFiles(value);
                else await field.evaluate((element, wanted) => {
                    if (element.tagName === 'SELECT') for (const option of element.options) option.selected = [].concat(wanted).includes(option.value);
                    else if (element.type === 'checkbox' || element.type === 'radio') element.checked = wanted;
                    else element.value = wanted;
                    for (const kind of ['input', 'change', 'keyup']) element.dispatchEvent(new Event(kind, { bubbles: true }));
                    if (window.jQuery) window.jQuery(element).trigger('change');
                }, value);
            }
        };
        // An answer that takes its time is waited for, so that the next page is not asked for over it.
        const onItsWay = new Set();
        page.on('request', (request) => { if (request.isNavigationRequest() && request.frame() === page.mainFrame()) onItsWay.add(request); });
        for (const end of ['requestfinished', 'requestfailed']) page.on(end, (request) => onItsWay.delete(request));
        const posted = (id, scenario, address, fields, expected, check, { before = async () => {}, submit = '[type=submit], button:not([type]), .form-submit, .discount-amount-submit, .btn-primary', nth = 0, then = null } = {}) => step(id, scenario, expected, async () => {
            await go(page, address);
            await pause(900);
            await before();
            const form = button(id).nth(nth);
            await fill(form, fields);
            await pause(400);
            await form.locator(submit).last().evaluate((element) => element.click());
            await pause(900);
            // A press that needs a second one says so on the button itself.
            const asked = form.locator('button.is-asked');
            if (await asked.count()) await asked.first().evaluate((element) => element.click());
            if (then) { await form.locator(then).click(); await pause(900); }
            const word = page.locator('.swal2-container input[type=password], .modal.show input[type=password]').locator('visible=true');
            if (await word.count()) await word.first().fill(process.env.WORLD_PASSWORD);
            const sure = page.locator('.swal2-confirm, .modal.show [id$="-ok-button"]').locator('visible=true');
            if (await sure.count()) await sure.first().click();
            await pause(2500);
            const proof = page.locator('.swal2-container input[type=password], .modal.show input[type=password]').locator('visible=true');
            if (await proof.count()) {
                await proof.first().fill(process.env.WORLD_PASSWORD);
                await page.locator('.swal2-confirm, .modal.show [type=submit], .modal.show .btn-primary').locator('visible=true').first().click();
                await pause(2500);
            }
            for (let waited = 0; onItsWay.size && waited < 30000; waited += 200) await pause(200);
            await page.waitForLoadState('load', { timeout: 30000 }).catch(() => null);
            const found = await check();
            if (JSON.stringify(found) === JSON.stringify(expected)) return found;

            return [found, await page.evaluate(() => [...document.querySelectorAll('.toast, .toast-container, .toastify, .invalid-feedback, .alert-danger, .text-danger, .error')].map((one) => one.innerText.trim()).filter((text) => text.length > 2).slice(0, 4))];
        });
        const count = (question) => Number(one(question));
        const was = {};
        await posted(['RT-a294cc2dde', 'form.k-sheet[action$="/admin/category/add-new"]'], 'a category is added', '/admin/category/view', { 'name[]': mark, '1:name[]': 'فئة تك', priority: '9', image: image(500), mobile_image: image(500) }, 1, () => count(`SELECT COUNT(*) FROM categories WHERE name='${mark}'`));
        await posted('FM-3f4136a23e', 'a featured deal is added', '/admin/deal/feature/new', { 'title[]': mark, start_date: day(0), end_date: day(5), 'storefront_countries[]': ['SA'] }, 1, () => count(`SELECT COUNT(*) FROM flash_deals WHERE title='${mark}' AND deal_type='feature_deal'`));
        await posted('FM-34b8e4fc73', 'a featured deal is corrected', `/admin/deal/feature-update/${one(`SELECT id FROM flash_deals WHERE title='${mark}' AND deal_type='feature_deal'`) || 9}`, { 'title[]': `${mark} b`, end_date: day(6), 'storefront_countries[]': ['SA'] }, 1, () => count(`SELECT COUNT(*) FROM flash_deals WHERE title='${mark} b'`));
        await posted('FM-52b0de0601', 'a flash deal is added', '/admin/deal/flash/add', { 'title[]': `${mark} f`, start_date: day(0), end_date: day(5), 'storefront_countries[]': ['SA'], image: image(600) }, 1, () => count(`SELECT COUNT(*) FROM flash_deals WHERE title='${mark} f' AND deal_type='flash_deal'`));
        await posted('FM-ed6d544869', 'a flash deal is corrected', `/admin/deal/update/${one(`SELECT id FROM flash_deals WHERE title='${mark} f'`) || 1}`, { 'title[]': `${mark} g`, end_date: day(6), 'storefront_countries[]': ['SA'] }, 1, () => count(`SELECT COUNT(*) FROM flash_deals WHERE title='${mark} g'`));
        await posted('FM-441b5f0629', 'money is added to the wallet of a customer', '/admin/customer/wallet/report', { customer_id: '1', market: 'SA', amount: '7', reference: mark }, 1, () => count(`SELECT COUNT(*) FROM wallet_transactions WHERE user_id=1 AND credit=7 AND reference='${mark}'`), { submit: '[data-k-step=ask][type=submit]', then: '[data-k-step=say][type=submit]', before: async () => { await page.locator('[data-bs-target="#add-fund-modal"]').first().click(); await pause(700); } });
        await posted('FM-ed737abc9e', 'a rider is added', '/admin/delivery-man/add', { f_name: 'Tick', l_name: mark, phone: `+96655${String(Date.now()).slice(-7)}`, identity_type: 'nid', identity_number: '1012345678', address: 'Olaya', image: image(300), email: `tick${Date.now()}@world.test`, password: process.env.WORLD_PASSWORD, confirm_password: process.env.WORLD_PASSWORD, step_up_password: process.env.WORLD_PASSWORD }, 1, () => count(`SELECT COUNT(*) FROM delivery_men WHERE l_name='${mark}'`));
        await posted('FM-1edee4b71c', 'a shop is added', '/admin/vendors/add', { f_name: 'Tick', l_name: mark, phone: `+96656${String(Date.now()).slice(-7)}`, email: `shop${Date.now()}@world.test`, password: process.env.WORLD_PASSWORD, confirm_password: process.env.WORLD_PASSWORD, shop_name: mark, shop_address: 'Olaya', image: image(300), logo: image(300), banner: image(600), step_up_password: process.env.WORLD_PASSWORD }, 1, () => count(`SELECT COUNT(*) FROM sellers WHERE l_name='${mark}'`));
        await posted('FM-76c093f0c0', 'a purchase order is drafted', '/admin/marketplace/purchase-orders/create', { supplier_id: '1', currency: 'SAR', expected_at: day(9), notes: mark, 'items[0][product_id]': '2', 'items[0][description]': 'Tick', 'items[0][sku]': 'T-1', 'items[0][qty_ordered]': '3', 'items[0][unit_cost]': '4' }, 12, () => count(`SELECT total FROM purchase_orders WHERE notes='${mark}'`));
        await posted('FM-c228450df3', 'a notification is written for every market', '/admin/notification/index', { title: mark, description: 'Tick', image: image(300) }, 1, () => count(`SELECT COUNT(*) FROM notifications WHERE title='${mark}'`));
        await posted('FM-e38277b3b8', 'a way of withdrawing is added', '/admin/third-party/withdraw-method/add', { storefront_country: 'SA', method_name: mark, 'field_type[]': 'string', 'field_name[]': 'account', 'placeholder_text[]': 'Account' }, 1, () => count(`SELECT COUNT(*) FROM withdrawal_methods WHERE method_name='${mark}'`));
        await posted('FM-507c9843a0', 'a way of withdrawing is corrected', `/admin/third-party/withdraw-method/update/${one(`SELECT id FROM withdrawal_methods WHERE method_name='${mark}'`) || 1}`, { method_name: `${mark} b` }, 1, () => count(`SELECT COUNT(*) FROM withdrawal_methods WHERE method_name='${mark} b'`));
        await posted('FM-eb329bc6a8', 'a paper of a shop is accepted', '/admin/marketplace/seller-verification', { expires_at: day(300) }, 1, () => count("SELECT COUNT(*) FROM seller_verification_documents WHERE status='approved'"), { before: async () => { rows("UPDATE seller_verification_documents SET status='pending' WHERE id=5"); rows("UPDATE seller_verification_documents SET status='rejected' WHERE status='approved'"); await go(page, '/admin/marketplace/seller-verification'); await pause(700); }, submit: 'button' });
        rows("INSERT INTO provider_cities (provider,external_id,name_en,country,created_at,updated_at) VALUES ('torod_point','tick-1','Tick city','',NOW(),NOW())");
        await posted('FM-e4bdd794d4', 'the name a carrier gives to a city is kept', '/admin/fulfillment-providers/torod-point/matching', { alias: mark, external_city_id: 'tick-1' }, 1, () => count(`SELECT COUNT(*) FROM provider_city_aliases WHERE alias='${mark}' OR alias='${mark.toLowerCase()}'`));
        rows("DELETE FROM provider_city_aliases WHERE external_city_id='tick-1'");
        rows("DELETE FROM provider_cities WHERE external_id='tick-1'");
        await posted('FM-dc657d9431', 'a snapshot of the doors is taken', '/admin/developer/overview', { label: mark }, true, async () => (await page.evaluate(() => document.body.innerText)).length > 200 && new URL(page.url()).pathname.startsWith('/admin/developer'));
        await posted('FM-f90ebe6909', 'the rules for robots are written', '/admin/seo-settings/robot-txt', { robot_text: `User-agent: *\nDisallow: /${mark.replace(' ', '-')}` }, true, async () => { await go(page, '/admin/seo-settings/robot-txt'); return (await page.locator('[name=robot_text]').inputValue()).includes(mark.replace(' ', '-')); });
        await posted('FM-5b6c0c36d8', 'the tax number of a shop is kept', '/admin/vendors/view/21/setting', { gst_status: true, gst: '300123456700003' }, '300123456700003', () => String(one('SELECT gst FROM sellers WHERE id=21')));
        await posted('FM-acc042dc6b', 'a shop is stopped', '/admin/vendors/view/141', {}, 'suspended', () => String(one('SELECT status FROM sellers WHERE id=141')), { submit: 'button' });
        rows("UPDATE sellers SET status='approved' WHERE id=141");
        await posted('FM-611d8ae008', 'a product is copied to another market', '/admin/products/product-gallery', { storefront_country: 'AE' }, 1, () => count('SELECT COUNT(*) FROM products') - was.products, { before: async () => { was.products = count('SELECT COUNT(*) FROM products'); await pause(1500); } });
        await posted('FM-dc36a432e6', 'the pages that were not found are cleared', '/admin/seo-settings/error-logs/index', {}, 0, () => count("SELECT COUNT(*) FROM error_logs WHERE url LIKE '%tick-lost%'"), { before: async () => {
            rows("INSERT INTO error_logs (status_code,url,hit_counts,storefront_country,created_at,updated_at) VALUES (404,'http://127.0.0.1:8420/tick-lost',1,'SA',NOW(),NOW())");
            await go(page, '/admin/seo-settings/error-logs/index');
            await pause(700);
            await page.locator('#master-check-box').evaluate((element) => element.click());
            await pause(400);
        } });
        for (const [id, tab] of ['order', 'product', 'review', 'setting', 'transaction'].map((tab) => ['FM-edcb5ff153', tab])) {
            if (!onlySteps.length || onlySteps.includes(id)) rows("UPDATE sellers SET status='pending' WHERE id=141");
            await posted(id, `a shop that waits is accepted from its page of ${tab}s`, `/admin/vendors/view/141/${tab}`, {}, 'approved', () => String(one('SELECT status FROM sellers WHERE id=141')), { submit: 'button' });
        }
        rows("UPDATE sellers SET status='approved' WHERE id=141");
        await posted('FM-a5b99116e1', 'the terms of a wallet bonus are corrected', `/admin/customer/wallet/bonus-setup/edit/${one('SELECT MIN(id) FROM add_fund_bonus_categories')}`, { title: mark }, 1, () => count(`SELECT COUNT(*) FROM add_fund_bonus_categories WHERE title='${mark}'`));
        await posted('FM-e9496eb083', 'the words of a message are written for one market', '/admin/push-notification/index?market=AE', { 'message_order_pending_message[]': mark }, 1, () => count(`SELECT COUNT(*) FROM notification_messages WHERE storefront_country='AE' AND message='${mark}'`));
        const rests = () => count('SELECT COALESCE(SUM(quantity),0) FROM warehouse_stock WHERE product_id=2');
        rows("INSERT INTO warehouses (name,code,status,created_at,updated_at) SELECT n,n,'active',NOW(),NOW() FROM (SELECT 'Tick A' n UNION SELECT 'Tick B') t WHERE NOT EXISTS (SELECT 1 FROM warehouses WHERE name LIKE 'Tick %')");
        await posted('FM-aaef38d8a5', 'units of a product are put in a warehouse', '/admin/marketplace/warehouses?product_id=2', { quantity: '2' }, 2, () => rests() - was.rests, { before: async () => { was.rests = rests(); }, submit: 'button' });
        await posted('FM-65c015b9b7', 'units of a product are moved to another warehouse', '/admin/marketplace/warehouses?product_id=2', { quantity: '1' }, 1, () => was.first - count(`SELECT COALESCE(SUM(quantity),0) FROM warehouse_stock WHERE product_id=2 AND warehouse_id=${was.from}`), { before: async () => {
            await page.locator('[data-feature="FM-65c015b9b7"] [name=to_warehouse_id]').evaluate((list) => { list.selectedIndex = 1; });
            was.from = await page.locator('[data-feature="FM-65c015b9b7"] [name=from_warehouse_id]').inputValue();
            was.first = count(`SELECT COALESCE(SUM(quantity),0) FROM warehouse_stock WHERE product_id=2 AND warehouse_id=${was.from}`);
        }, submit: 'button' });
        rows('DELETE FROM warehouse_stock WHERE product_id=2');
        await posted('FM-884f6bf8e1', 'the records of one table are cleaned', '/admin/system-setup/db-index', { step_up_password: process.env.WORLD_PASSWORD }, 0, () => count('SELECT COUNT(*) FROM ai_setting_logs'), { before: async () => {
            rows("INSERT INTO ai_setting_logs (seller_id,total_generated_count,total_image_generated_count,limit_at_time,created_at,updated_at) VALUES (1,0,0,0,NOW(),NOW())");
            await page.locator('[name="tables[]"][value="ai_setting_logs"]').evaluate((box) => box.click());
        }, submit: '.k-btn--danger' });
        rows("UPDATE seller_automation_rules SET status='active', suspended_by=NULL WHERE status='suspended'");
        await posted('FM-8838893c88', 'a rule of a shop is stopped by the platform', '/admin/marketplace/seller-operations/automation', {}, 1, () => count("SELECT COUNT(*) FROM seller_automation_rules WHERE status='suspended'") - was.stopped, { before: async () => { was.stopped = count("SELECT COUNT(*) FROM seller_automation_rules WHERE status='suspended'"); } });
        rows("UPDATE seller_automation_rules SET status='active', suspended_by=NULL WHERE status='suspended'");
        const ofAE = () => count("SELECT COUNT(*) FROM email_templates WHERE storefront_country='AE' AND template_name='order-place' AND user_type='customer' AND status=1");
        await posted('FM-fd0c0ab23a', 'one market is given its own message', '/admin/system-setup/email-templates/customer/order-place?market=AE', {}, 1, ofAE, { before: async () => { rows("DELETE FROM email_templates WHERE storefront_country='AE'"); await go(page, '/admin/system-setup/email-templates/customer/order-place?market=AE'); await pause(700); }, submit: '[type=checkbox]' });
        const lost = (id) => rows(`INSERT INTO stock_clearance_products (added_by,product_id,setup_id,is_active,discount_type,discount_amount,created_at,updated_at) VALUES ('admin',${id},1,1,'percentage',5,NOW(),NOW())`);
        const cleared = () => count("SELECT COUNT(*) FROM stock_clearance_products WHERE added_by='admin' AND product_id IN (13,15)");
        const twoForSale = async () => { rows("DELETE FROM stock_clearance_products WHERE added_by='admin' AND product_id IN (13,15)"); lost(13); lost(15); artisan('cache:clear'); await go(page, '/admin/deal/clearance-sale'); await pause(900); };
        await posted('FM-b5bf94cc4f', 'the discount of a product of the sale is corrected', '/admin/deal/clearance-sale', { discount_amount: '7' }, 1, () => count("SELECT COUNT(*) FROM stock_clearance_products WHERE added_by='admin' AND discount_amount=7"), { before: async () => {
            await twoForSale();
            await page.locator('.discount-edit-btn').first().evaluate((element) => element.click());
            await pause(900);
        }, submit: 'button' });
        await posted('FM-d248be6df9', 'a product of the sale is taken out of sight', '/admin/deal/clearance-sale', {}, 1, () => count("SELECT COUNT(*) FROM stock_clearance_products WHERE added_by='admin' AND product_id IN (13,15) AND is_active=0"), { before: twoForSale, submit: '[type=checkbox]' });
        await step('FM-c51936fbad', 'one product leaves the sale', 1, async () => {
            await twoForSale();
            await page.locator('.stock-clearance-delete-data').first().evaluate((element) => element.click());
            await pause(900);
            await page.locator('.swal2-confirm').first().click();
            await pause(2500);

            return cleared();
        });
        await step('FM-7e73aabeb7', 'every product leaves the sale', 0, async () => {
            await twoForSale();
            await page.locator('.stock-clearance-delete-all-products').first().evaluate((element) => element.click());
            await pause(900);
            await page.locator('.swal2-confirm').first().click();
            await pause(2500);

            return cleared();
        });
        const shipment = (state) => rows(`UPDATE provider_fulfillments SET status='${state}' WHERE id=1`);
        const stands = () => String(one('SELECT status FROM provider_fulfillments WHERE id=1'));
        await posted('FM-adf6c1e28b', 'a shipment made at the carrier is tied to its order', '/admin/fulfillment-providers/fulfillments/1', { reference: 'T-900', tracking_number: 'TR-900', reason: mark }, 'T-900', () => String(one('SELECT provider_reference FROM provider_fulfillments WHERE id=1')), { before: async () => { shipment('held'); await go(page, '/admin/fulfillment-providers/fulfillments/1'); await pause(500); }, submit: 'button' });
        await posted('FM-901a4ce1f4', 'a shipment is marked delivered by hand', '/admin/fulfillment-providers/fulfillments/1', { reason: mark }, 'delivered', stands, { submit: 'button' });
        rows("UPDATE provider_fulfillments SET status='held', provider_reference=NULL, tracking_number=NULL WHERE id=1");
        await posted('FM-45b8984ffc', 'a shipment whose order is not ready stays held and says why', '/admin/fulfillment-providers/fulfillments/1', { step_up_password: process.env.WORLD_PASSWORD }, ['held', true], async () => [stands(), (await page.evaluate(() => document.body.innerText)).includes('لم يُرسل')], { submit: '[type=submit], button' });
        const draft = () => String(one('SELECT state FROM channel_listing_drafts WHERE id=1'));
        await posted('FM-0b83d199d8', 'what a listing still needs is said before anything is sent', '/admin/sales-channels/listings/2', {}, 'listing_product_type_missing', () => String(one('SELECT refusal_code FROM channel_listing_drafts WHERE id=1')), { before: async () => { rows("UPDATE channel_listing_drafts SET state='draft', refusal_code=NULL, problems=NULL WHERE id=1"); } });
        await posted('FM-c3ef191f0c', 'the draft of a listing is withdrawn', '/admin/sales-channels/listings/2', {}, 'withdrawn', draft);
        rows("UPDATE channel_listing_drafts SET state='draft' WHERE id=1");
        await posted('FM-3ad41304b1', 'nothing is sent to a channel while sending is off, and the page says so', '/admin/sales-channels/listings/2', {}, ['draft', true], async () => [draft(), (await page.evaluate(() => document.body.innerText)).includes('رفع القوائم معطّل')]);
        await posted('FM-276b06bfbb', 'a payout is marked paid with the number of its transfer', '/admin/marketplace/payouts', { payment_reference: mark }, ['paid', mark], () => rows('SELECT status, payment_reference FROM vendor_payout_requests WHERE id=1').flatMap((row) => Object.values(row)).map(String), { before: async () => { rows("UPDATE vendor_payout_requests SET status='approved' WHERE id=1"); await go(page, '/admin/marketplace/payouts'); await pause(600); } });
        await posted('FM-40d9670104', 'a payout that failed is asked for again', '/admin/marketplace/payouts', {}, 1, () => count('SELECT COUNT(*) FROM vendor_payout_requests') - was.payouts, { before: async () => {
            rows('UPDATE vendor_bank_change_logs SET cooling_until=NOW() WHERE seller_id=1');
            // A payout that failed had put its amount aside in one balance of the shop: that is the one it is asked from again.
            rows("INSERT INTO vendor_ledger_entries (seller_id,seller_is,entry_type,status,credit,debit,balance_after,currency,description,legal_entity_id,created_at,updated_at) SELECT 1,'seller','payout_reversal','available',0.5,0,balance_after+0.5,'SAR','tick',legal_entity_id,NOW(),NOW() FROM vendor_ledger_entries WHERE seller_id=1 AND currency='SAR' ORDER BY id DESC LIMIT 1");
            rows("UPDATE vendor_payout_requests SET status='failed', amount=0.5, reserve_entry_id=(SELECT MAX(id) FROM vendor_ledger_entries WHERE seller_id=1 AND currency='SAR') WHERE id=2");
            was.payouts = count('SELECT COUNT(*) FROM vendor_payout_requests');
            await go(page, '/admin/marketplace/payouts');
            await pause(600);
        } });
        await step('FM-6670896d6c', 'the number of a product in an order is changed', 1, async () => {
            await go(page, '/admin/orders/details/102782');
            await pause(900);
            const units = () => count('SELECT SUM(qty) FROM order_details WHERE order_id=102782');
            const before = units();
            const line = button('FM-6670896d6c').locator('.product-qty').first();
            await line.evaluate((box) => { box.value = Number(box.value) + 1; box.dispatchEvent(new Event('input', { bubbles: true })); });
            await pause(2000);
            await button('FM-6670896d6c').locator('.update-cart-btn').last().evaluate((element) => element.click());
            await pause(2500);

            return units() - before;
        });
        const shown = () => count("SELECT show_in_homepage FROM stock_clearance_setups WHERE setup_by='vendor' ORDER BY id LIMIT 1");
        const offered = async () => { rows("UPDATE stock_clearance_setups SET show_in_homepage=1, show_in_homepage_once=1, is_active=1 WHERE setup_by='vendor'"); artisan('cache:clear'); await go(page, '/admin/deal/clearance-sale/vendor-offers'); await pause(900); };
        await posted('FM-c1af65d004', 'the sale of a shop leaves the home page', '/admin/deal/clearance-sale/vendor-offers', {}, 0, shown, { before: offered, submit: '[type=checkbox]' });
        await step('FM-c926a0413e', 'a shop is taken off the list of the sale', 0, async () => {
            await offered();
            await page.locator('[data-id^="vendor-"]').first().evaluate((element) => element.click());
            await pause(900);
            await page.locator('.swal2-confirm').first().click();
            await pause(2500);

            return count("SELECT show_in_homepage_once FROM stock_clearance_setups WHERE setup_by='vendor' ORDER BY id LIMIT 1");
        });
        await posted('FM-58a1ef9335', 'one market goes back to the message of the platform', '/admin/system-setup/email-templates/customer/order-place?market=AE', {}, 0, () => count("SELECT COUNT(*) FROM email_templates WHERE storefront_country='AE' AND template_name='order-place'"), { before: async () => { rows("DELETE FROM email_templates WHERE storefront_country='AE'"); rows("CREATE TEMPORARY TABLE t AS SELECT * FROM email_templates WHERE template_name='order-place' AND user_type='customer' LIMIT 1; UPDATE t SET id=0, storefront_country='AE', status=1; ALTER TABLE t MODIFY id INT NULL; UPDATE t SET id=NULL; INSERT INTO email_templates SELECT * FROM t"); await go(page, '/admin/system-setup/email-templates/customer/order-place?market=AE'); await pause(700); } });
        await posted('FM-c09cec5486', 'a snapshot of the doors is taken from the settings', '/admin/developer/settings', {}, true, () => new URL(page.url()).pathname.startsWith('/admin/developer'), { submit: 'button' });
        await posted('FM-f465e2b903', 'a promise of the shop is written', '/admin/pages-and-media/company-reliability', { title_1: mark }, 1, () => count(`SELECT COUNT(*) FROM business_settings WHERE type='company_reliability' AND value LIKE '%${mark}%'`), { submit: '.btn-primary', before: async () => {
            const four = ['delivery_info', 'safe_payment', 'return_policy', 'authentic_product'].map((item) => ({ item, title: item, image: '', status: 1 }));
            rows(`UPDATE business_settings SET value='${JSON.stringify(four)}' WHERE type='company_reliability'`);
            artisan('cache:clear');
            await go(page, '/admin/pages-and-media/company-reliability');
            await pause(700);
        } });
        const composed = (id, scenario, address, sql, build) => step(id, scenario, 1, async () => {
            await go(page, address);
            await pause(900);
            await page.locator('[data-k-make]').locator('visible=true').first().click();
            await pause(600);
            await button(id).locator('[name=name]').fill(mark);
            await build(button(id));
            await button(id).locator('[type=submit]').first().evaluate((element) => element.click());
            await pause(2500);

            return count(sql);
        });
        await composed('FM-de87126178', 'a group of customers is described by a rule', '/admin/commerce/segments', `SELECT COUNT(*) FROM customer_segments WHERE name='${mark}' AND rules LIKE '%orders_count%'`, async (form) => {
            await page.locator('#sg-add-rule').click();
            await form.locator('#sg-rules [data-k-rule=value]').first().fill('2');
        });
        await composed('FM-c76a19dd60', 'two faces of a section are compared', '/admin/commerce/experiments', `SELECT COUNT(*) FROM experience_experiments WHERE name='${mark}'`, async (form) => {
            await page.locator('#xp-add-variant').click();
            await form.locator('.xp-variant [data-k-share]').first().fill('50');
            for (const sheet of await form.locator('.xp-variant').all()) await sheet.locator('[data-patch-key][type=text]').locator('visible=true').first().fill('Tick');
        });
        await posted('FM-60f9f6bb79', 'a category of the blog is renamed', '/admin/blog/edit?id=1', { 'name[en]': mark, 'name[sa]': mark, id: String(one('SELECT MIN(id) FROM blog_categories')) }, 1, () => count(`SELECT COUNT(*) FROM blog_categories WHERE name='${mark}'`));
        await posted('FM-a78e8e9305', 'a picture is put in the files of the shop', '/admin/system-setup/file-manager/index?storage=public', { file: { name: `tick${Date.now()}.png`, mimeType: 'image/png', buffer: picture(200) } }, true, async () => !/خطأ|error/i.test(await page.evaluate(() => document.title)) && page.url().includes('file-manager'));
        await posted('FM-49c72941f7', 'how customers sign in is kept', '/admin/system-setup/login-settings/customer-login-setup', { email_verification: true }, '1', () => String(one("SELECT value FROM login_setups WHERE `key`='email_verification'")));
        rows("UPDATE login_setups SET value='0' WHERE `key`='email_verification'");
        await posted('FM-e4f67b8519', 'products are taken in from a sheet', '/admin/products/bulk-import', { products_file: { name: 'sheet.xlsx', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', buffer: require('fs').readFileSync(`${process.env.WORLD_TREE || '.'}/public/assets/product_bulk_format.xlsx`) } }, true, () => count('SELECT COUNT(*) FROM products') > was.many, { before: async () => { was.many = count('SELECT COUNT(*) FROM products'); } });
        const closed = () => String(one("SELECT value FROM business_settings WHERE type='maintenance_mode'"));
        const turn = (id, on, name) => posted(id, name, '/admin/business-settings/web-config', { maintenance_mode: on, vendor_app: true, step_up_password: process.env.WORLD_PASSWORD }, on ? '1' : '0', closed, { before: async () => { await page.locator('[name=maintenance_duration][value=one_day]').evaluate((choice) => choice.click()); await pause(400); } });
        await turn('FM-7e291c0d92', true, 'the shop is closed for maintenance');
        await turn('FM-7e291c0d92', false, 'the shop is opened again');
        await posted('FM-86891dd372', 'while no conversation service is connected the page says why a number cannot be checked', '/admin/integrations/manual-message', { phone: `+9665${'5'.repeat(8)}` }, true, async () => (await page.evaluate(() => document.body.innerText)).includes('ربط Lynomia Chat غير مفعّل'));
        await posted('FM-5ce3f6e849', 'a price of a contract is written', '/admin/operational-costs/contracts/1/rules/create', { service_type: 'receiving', calc_method: 'fixed', label: mark, amount: '3' }, 1, () => count(`SELECT COUNT(*) FROM operational_cost_rules WHERE label='${mark}'`));
        await posted('FM-6cb567398b', 'a payment to a shop is marked as failed', '/admin/marketplace/payouts', { note: mark }, 1, () => count(`SELECT COUNT(*) FROM vendor_payout_requests WHERE review_note='${mark}'`), { before: async () => { rows("UPDATE vendor_payout_requests SET review_note=NULL, status='paid' WHERE id=1"); await go(page, '/admin/marketplace/payouts'); await pause(700); } });
        const watched = async (name) => {
            rows(`INSERT INTO monitoring_incidents (reference,title,severity,status,started_at,detected_at,created_at,updated_at) VALUES ('T${Date.now()}','${name}','warning','open',NOW(),NOW(),NOW(),NOW())`);
        };
        await posted('FM-6752d0771d', 'a link of a campaign is made on its page', '/admin/analytics/campaigns', { name: mark, destination_url: `${BASE}/products`, utm_source: 'tick', utm_medium: 'print', utm_campaign: 'tick' }, 1, () => count(`SELECT COUNT(*) FROM analytics_campaigns WHERE name='${mark}'`), { before: () => page.locator('[data-k-make]').first().click() });
        await posted('FM-be3f08a163', 'the link of a campaign is taken out of service on its page', '/admin/analytics/campaigns', {}, 1, () => count('SELECT COUNT(*) FROM analytics_campaigns WHERE is_active=0') - was.off, { before: async () => { rows('UPDATE analytics_campaigns SET is_active=1'); was.off = 0; }, submit: 'button' });
        await posted('FM-55c4cc8fca', 'an address to be looked at is added on its page', '/admin/monitoring/synthetics', { name: 'tick page', url: `${BASE}/` }, true, () => JSON.stringify(rows('SELECT value FROM monitoring_settings')).includes('tick page'));
        await posted('FM-301e25df24', 'an address is looked at no more', '/admin/monitoring/synthetics', {}, false, () => JSON.stringify(rows('SELECT value FROM monitoring_settings')).includes('tick page'), { submit: 'button' });
        rows("INSERT INTO monitoring_backups (kind,status,started_at,finished_at,created_at,updated_at) VALUES ('database','success',NOW(),NOW(),NOW(),NOW())");
        await posted('FM-69980d16f8', 'a restore that was tried is written down on its page', '/admin/monitoring/backups', { result: mark }, 1, () => count(`SELECT COUNT(*) FROM monitoring_backups WHERE restore_test_result='${mark}'`), { submit: 'button' });
        await watched(mark);
        await posted(['FM-411b40caad', `[action*="/acknowledge"][action$="/${one(`SELECT MAX(id) FROM monitoring_incidents WHERE title='${mark}'`)}"]`], 'an incident is taken on from its page', '/admin/monitoring/incidents', {}, 1, () => count(`SELECT COUNT(*) FROM monitoring_incidents WHERE title='${mark}' AND acknowledged_at IS NOT NULL`), { submit: 'button' });
        await posted(['FM-4d500b91a1', '[action$="/silence"], [action$="/enable"]'], 'a rule that warns is silenced or set back', '/admin/monitoring/alerts', {}, true, () => JSON.stringify(rows('SELECT * FROM monitoring_alert_rules')) !== was.rules, { before: async () => { was.rules = JSON.stringify(rows('SELECT * FROM monitoring_alert_rules')); }, submit: 'button' });
        await posted('FM-b974840943', 'a setting of the monitoring is kept', '/admin/monitoring/settings', {}, true, () => JSON.stringify(rows('SELECT * FROM monitoring_settings')) !== was.settings, { before: async () => {
            was.settings = JSON.stringify(rows('SELECT * FROM monitoring_settings'));
            await button('FM-b974840943').locator('input[type=number]').first().evaluate((field) => { field.value = Number(field.value) + 1; });
        }, submit: 'button' });
        await posted('FM-2d625ed6cc', 'a product is deleted from its own page', '/admin/products/list/in-house', {}, 0, () => count(`SELECT COUNT(*) FROM products WHERE id=${was.gone}`), { before: async () => {
            was.gone = one("SELECT id FROM products WHERE added_by='admin' AND NOT EXISTS (SELECT 1 FROM order_details o WHERE o.product_id=products.id) ORDER BY id DESC LIMIT 1");
            await go(page, `/admin/products/view/in-house/${was.gone}`);
            await page.locator(`[data-id="product-${was.gone}"]`).first().evaluate((element) => element.click());
        }, submit: '[type=submit], input' });
        rows(`INSERT INTO attribute_option_values (attribute_id,market,value,label,sort_order,is_active,created_at,updated_at) VALUES (1,'SA','${mark}','${mark}',9,1,NOW(),NOW())`);
        const option = () => rows("SELECT id,attribute_id,is_active FROM attribute_option_values WHERE label LIKE 'Tick%' ORDER BY id DESC LIMIT 1")[0];
        await posted('FM-0cd6d9fe2b', 'a value of an attribute is switched', `/admin/attribute/${option()?.attribute_id}/option-values`, {}, true, () => count('SELECT SUM(is_active) FROM attribute_option_values') !== was.shown, { before: async () => { was.shown = count('SELECT SUM(is_active) FROM attribute_option_values'); }, submit: '[type=checkbox]' });
        await posted('FM-e0ea45c133', 'a value of an attribute is taken away', `/admin/attribute/${option()?.attribute_id}/option-values`, {}, 1, () => was.values - count('SELECT COUNT(*) FROM attribute_option_values'), { before: async () => { was.values = count('SELECT COUNT(*) FROM attribute_option_values'); await page.locator('.delete-data[data-id^="option-value-"]').first().click(); await pause(900); }, submit: 'input' });
        await posted('FM-2cd2a46bc5', 'a number for emergencies is corrected', '/admin/delivery-man/emergency-contact', { name: mark, phone: '+966501234567' }, 1, () => count(`SELECT COUNT(*) FROM emergency_contacts WHERE name='${mark}'`), { before: async () => { await page.locator('[href*="emergency-contact/update"], [data-action*="emergency-contact"], .edit-emergency-contact').first().evaluate((element) => element.click()); await pause(1200); } });
        for (const [id, form, wanted] of [['FM-60e22f45f3', 'approval', '1'], ['FM-46008ba7ad', 'denial', '2']]) {
            rows("INSERT INTO withdraw_requests (delivery_man_id,admin_id,amount,transaction_note,approved,withdrawal_method_fields,created_at,updated_at) VALUES (25,0,1,'','0','{}',NOW(),NOW())");
            rows('UPDATE deliveryman_wallets SET pending_withdraw=pending_withdraw+1,current_balance=current_balance+1 WHERE delivery_man_id=25');
            const asked = one('SELECT MAX(id) FROM withdraw_requests WHERE delivery_man_id=25');
            await posted(id, `the ${form} of a rider's request keeps its note`, '/admin/delivery-man/withdraw-list', { note: mark }, [wanted, mark], () => Object.values(rows(`SELECT approved,transaction_note FROM withdraw_requests WHERE id=${asked}`)[0]), { before: async () => {
                await page.locator(`[data-action*="withdraw-view/${asked}"], [href*="withdraw-view/${asked}"], [data-url*="withdraw-view/${asked}"]`).first().evaluate((element) => element.click());
                await pause(1500);
            } });
        }
        rows("INSERT INTO brand_claims (brand_id,seller_id,claim_type,status,created_at,updated_at) VALUES (24,1,'distributor','submitted',NOW(),NOW())");
        await posted('FM-9bbb946545', 'a claim to a brand is accepted', '/admin/marketplace/brand-registry', { expires_at: day(300) }, 1, () => count("SELECT COUNT(*) FROM brand_claims WHERE status='approved'") - was.claims, { before: async () => { was.claims = count("SELECT COUNT(*) FROM brand_claims WHERE status='approved'"); }, submit: 'button' });
        // A difference always belongs to a line of the invoice, and it is settled beside that line.
        const difference = one('SELECT MAX(id) FROM operational_cost_reconciliations WHERE invoice_id=3 AND invoice_item_id IS NOT NULL');
        rows(`UPDATE operational_cost_reconciliations SET status='variance',resolution=NULL WHERE id=${difference}`);
        await posted('FM-decc390ec6', 'a difference on an invoice of a carrier is settled', '/admin/operational-costs/invoices/3', { note: mark }, mark, () => one(`SELECT note FROM operational_cost_reconciliations WHERE id=${difference}`));
        await posted('FM-9b8c5ea71e', 'the price of a road between two countries is written', '/admin/shipping/route-rates', { source: 'SA', destination: 'KW', is_active: true }, true, () => JSON.stringify(rows('SELECT * FROM cross_border_shipping_rates')) !== was.roads, { before: async () => { was.roads = JSON.stringify(rows('SELECT * FROM cross_border_shipping_rates')); await page.locator('[data-k-make]').locator('visible=true').first().click(); await pause(600); for (const field of await button('FM-9b8c5ea71e').locator('input[inputmode=decimal]').all()) await field.fill((await field.getAttribute('name')).startsWith('max_') ? '24' : '12'); } });
        await posted('FM-c39a52ff4a', 'the price of a road is switched', '/admin/shipping/route-rates', {}, true, () => JSON.stringify(rows('SELECT * FROM cross_border_shipping_rates')) !== was.roads, { before: async () => { was.roads = JSON.stringify(rows('SELECT * FROM cross_border_shipping_rates')); }, submit: 'button, input[type=checkbox]' });
        await posted('FM-0d53284061', 'the price of a road is deleted', '/admin/shipping/route-rates', {}, 1, () => was.many - count('SELECT COUNT(*) FROM cross_border_shipping_rates'), { before: async () => { was.many = count('SELECT COUNT(*) FROM cross_border_shipping_rates'); }, submit: 'button' });
        rows("UPDATE business_settings SET value='multi_currency' WHERE type='currency_model'"); artisan('cache:clear');
        await step('FM-f16bf33b04', 'the currency of the platform is chosen in its own window, which names it', ['3', true], async () => {
            await go(page, '/admin/system-setup/currency/view');
            await page.locator('.mark-as-default-currency[data-code=AED], [data-ajax*="check-currency-update"][data-code=AED]').first().evaluate((element) => element.click());
            await seen('FM-f16bf33b04').waitFor();
            const named = (await seen('FM-f16bf33b04').innerText()).includes('(AED)');
            await seen('FM-f16bf33b04').locator('[type=submit]').click();
            await pause(3000);

            return [String(one("SELECT value FROM business_settings WHERE type='system_default_currency'")), named];
        });
        rows("UPDATE business_settings SET value='1' WHERE type='system_default_currency'"); rows("UPDATE business_settings SET value='single_currency' WHERE type='currency_model'"); artisan('cache:clear');
        await step('FM-13d5b0c0d2', 'a file that is no addition is refused on its page', 'error', async () => {
            await go(page, '/admin/system-setup/addon');
            await button('FM-13d5b0c0d2').locator('input[type=file]').setInputFiles({ name: 'tick.zip', mimeType: 'application/zip', buffer: Buffer.from('504b0506000000000000000000000000000000000000', 'hex') });
            const [answer] = await Promise.all([page.waitForResponse((one) => one.request().method() === 'POST' && one.url().includes('addon')), button('FM-13d5b0c0d2').locator('[type=submit]').evaluate((element) => element.click())]);

            return (await answer.json()).status;
        });
        await posted('FM-be550a8cf9', 'the words sent to riders are corrected', '/admin/push-notification/index?type=deliveryman', { 'message36[]': mark }, 1, () => count(`SELECT COUNT(*) FROM notification_messages WHERE id=36 AND message='${mark}'`));
        const taken = () => one("SELECT is_active FROM addon_settings WHERE key_name='paytabs' AND settings_type='payment_config' LIMIT 1");
        await step('FM-c86443e594', 'a way to pay is switched off on the list', '0', async () => {
            rows("UPDATE addon_settings SET is_active=1 WHERE key_name='paytabs'");
            await go(page, '/admin/third-party/payment-method');
            await page.locator('#payment-paytabs-status').evaluate((box) => box.click());
            await pause(900);
            await page.locator('.modal.show input[type=password]').locator('visible=true').first().fill(process.env.WORLD_PASSWORD);
            await page.locator('.modal.show [id$="-ok-button"]').locator('visible=true').first().click();
            await pause(2500);

            return String(taken());
        });
        rows("UPDATE addon_settings SET is_active=1 WHERE key_name='paytabs'");
        if (process.env.WORLD_ENV_FILE) await posted('FM-c4288b584d', 'the mode of the application is chosen on its page', '/admin/system-setup/environment-setup', { app_mode: 'dev' }, true, () => require('fs').readFileSync(process.env.WORLD_ENV_FILE, 'utf8').includes('APP_MODE=dev'));
        await step('FM-9777e7787d', 'a product of the platform is written in the form, with pictures', ['12.5', 30], async () => {
            await go(page, '/admin/products/add');
            if (await page.locator('#market-of-a-new-row').count()) await Promise.all([page.waitForURL((url) => url.search.includes('storefront=SA'), { waitUntil: 'domcontentloaded' }), page.locator('#market-of-a-new-row').selectOption('SA')]);
            const form = page.locator('#product_form');
            const code = `T${Date.now().toString().slice(-8)}`;
            for (const field of await form.locator('[name="name[]"]').all()) await field.evaluate((box, words) => { box.value = words; }, mark);
            for (const field of await form.locator('textarea[name="description[]"]').all()) await field.evaluate((box) => { box.value = '<p>Tick</p>'; });
            for (const name of ['image', 'images[]']) await form.locator(`[name="${name}"]`).first().setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: image(500).buffer });
            await form.evaluate((box, fields) => {
                fields.category_id = [...box.querySelector('select[name=category_id]').options].map(({ value }) => value).find((value) => Number(value) > 0);
                for (const [name, value] of Object.entries(fields)) { const field = box.querySelector(`[name="${name}"]`); field.value = value; window.jQuery(field).trigger('change'); }
            }, { code, unit_price: '12.5', current_stock: '30', discount: '0', shipping_cost: '0' });
            await page.locator('.product-add-requirements-check').first().evaluate((element) => element.click());
            await pause(900);
            const sure = page.locator('.swal2-confirm, .modal.show [id$="-ok-button"]').locator('visible=true');
            if (await sure.count()) await sure.first().click();
            await pause(6000);
            const kept = rows(`SELECT unit_price,current_stock FROM products WHERE code='${code}'`)[0];

            return kept ? [String(Number(kept.unit_price)), Number(kept.current_stock)] : await page.locator('.toast, .toast-container, .toastify').allInnerTexts();
        });
    },
    links: async () => {
        /** A link of a page that brings a file or leads to another page: its own address is asked for, and what comes is looked at. */
        const follows = (id, address, kind, before = async () => {}) => step(id, `the link on ${address.split('?')[0]} brings what it names`, true, async () => {
            await go(page, address);
            await pause(700);
            await before();
            const target = await button(id).evaluateAll((links) => { const link = links.find((one) => /^http/.test(one.href)) || links[0]; return link.href || new URL(link.dataset.kSrc, location).href; });
            const answer = await page.request.get(target);
            const type = answer.headers()['content-type'] || '';

            return answer.status() === 200 && kind.test(type) && (await answer.body()).length > 0 ? true : [target, answer.status(), type];
        });
        const chat = async (words) => { await page.locator('.k-parley__one button', { hasText: words }).first().evaluate((one) => one.click()); await pause(2500); };
        const sent = (files) => rows(`INSERT INTO chattings (user_id,admin_id,message,attachment,sent_by_customer,seen_by_customer,seen_by_seller,seen_by_admin,status,created_at,updated_at) VALUES (1,0,'Tick files','${JSON.stringify(files.map((name) => ({ file_name: name, storage: 'public' })))}',1,1,1,0,1,NOW(),NOW())`);
        sent(['world-notes.pdf']); sent(['world-picture.webp']); sent(['world-clip.mp4', 'world-picture.webp']);
        const talk = '/admin/messages/index/customer';
        await follows(['RT-9a3cc65313', '.k-way-to[href$="/admin/blog/app-download-setup"], main a[href$="/admin/blog/app-download-setup"], .content a[href$="/admin/blog/app-download-setup"]'], '/admin/blog/view', /html/);
        await follows(['RT-43af327aae', '.content a[href$="/admin/business-settings/invoice-settings"]'], '/admin/business-settings/web-config', /html/);
        await follows(['RT-6a9a11da1f', '.content a[href$="/vendor-registration-settings/download-app"]'], '/admin/pages-and-media/vendor-registration-settings/index', /html/);
        await follows('EX-ef2a7e30c6', `/admin/operational-costs/entries/${one('SELECT id FROM operational_cost_entries WHERE invoice_item_id IS NOT NULL LIMIT 1')}`, /html/);
        for (const id of ['EX-8de607c0e8', 'EX-8313d77f74']) await follows(id, '/admin/operational-costs', /html/);
        await follows('EX-837bfa24c2', '/admin/operational-costs/invoices/create', /html/);
        for (const id of ['EX-8a9ac8cee5', 'EX-378824b5a8', 'EX-e8783a0a66']) await follows(id, '/admin/operational-costs/invoices?status=approved', /html/);
        for (const id of ['BT-374107b7f9', 'EX-6582085464']) await follows(id, '/admin/operational-costs/invoices/3', /html/);
        for (const id of ['EX-9f7414b1dc', 'EX-9e65ece1f6']) await follows(id, '/admin/products/bulk-import', /sheet|octet|excel/);
        rows("INSERT INTO wallet_transactions (user_id,transaction_id,credit,debit,admin_bonus,balance,transaction_type,created_at,updated_at) VALUES (1,'tick-3',10,0,2,12,'add_fund',NOW(),NOW())");
        await follows('EX-9232d0aef2', '/admin/transaction/wallet-bonus', /pdf/);
        rows("DELETE FROM wallet_transactions WHERE transaction_id='tick-3'");
        await follows(['SC-1f9dfcd517', '.content a[download]'], '/admin/system-setup/file-manager/index?storage=public', /./);
        await follows(['SC-1f9dfcd517', 'a.file-manager-download'], '/admin/system-setup/file-manager/index?storage=public', /./, async () => {
            await Promise.all([page.waitForNavigation(), page.locator('a[href*="targetFolder"]', { hasText: 'chatting' }).first().evaluate((link) => link.click())]);
        });
        for (const id of ['EX-b1e6dd9621']) await follows(id, '/admin/report/get-tax-report?date_range_type=this_fiscal_year&calculate_tax_on=all_source&tax_rate[]=1', /sheet|octet|excel/);
        await step('EX-efe7ad8eb2', 'the sheet of one source of the tax holds the choice made on its page', [200, true], async () => {
            await go(page, '/admin/report/get-tax-report?date_range_type=this_fiscal_year&calculate_tax_on=all_source&tax_rate[]=1');
            const details = await page.locator('a[href*="get-tax-details"]').first().evaluate((link) => link.href);
            await go(page, details.replace(BASE, ''));
            const target = await button('EX-efe7ad8eb2').first().evaluate((link) => link.href);
            const answer = await page.request.get(target);

            return [answer.status(), /sheet|octet|excel/.test(answer.headers()['content-type']) && target.includes('this_fiscal_year')];
        });
        // The paper of a message, the way to keep a picture, the picture itself and the film.
        const inTheTalk = [['SC-0dece13ddb', 'a.k-spoke__paper'], ['EX-cc971e4bbf', '#said-pictures [data-k-gallery-keep]'], ['SC-0dece13ddb', '.k-spoke__pictures button:has(img)'], ['BT-e1b6696aa7', '.k-spoke__pictures button:has(video)']];
        for (const id of inTheTalk) await follows(id, talk, /./, () => chat(one('SELECT f_name FROM users WHERE id=1')));
    },
    looks: async () => {
        /** A filter of a page is chosen, sent, and the address and the page carry the choice. */
        const chosen = (id, address, field, value) => step(id, `the filter on ${address.split('?')[0]} is applied`, [true, true], async () => {
            await go(page, address);
            await pause(700);
            const box = button(id).first().locator(`[name="${field}"]`).first();
            await box.evaluate((one, wanted) => { one.value = wanted ?? [...one.options].map((option) => option.value).filter(Boolean).pop(); one.dataset.asked = one.value; }, value);
            const asked = await box.evaluate((one) => one.dataset.asked);
            await Promise.all([page.waitForURL((url) => url.searchParams.get(field) === asked, { timeout: 20000 }), button(id).first().evaluate((form) => form.requestSubmit())]);
            await page.waitForLoadState('load');

            return [Boolean(asked), await button(id).first().locator(`[name="${field}"]`).first().evaluate((one) => one.value) === asked];
        });
        // The diary of the errors is searched once an error stands in it.
        rows("INSERT INTO monitoring_error_groups (fingerprint,exception_class,message,occurrences,first_seen_at,last_seen_at,created_at,updated_at) VALUES ('tick','TickException','Tick',1,NOW(),NOW(),NOW(),NOW())");
        await chosen('FL-e29f63b7c8', '/admin/monitoring/errors', 'q', 'zzzz');
        rows("DELETE FROM monitoring_error_groups WHERE fingerprint='tick'");
        await chosen('FL-9dbab91871', '/admin/monitoring/incidents', 'severity');
        // The houses the shop asks are sifted once one of them was asked in the hours shown.
        rows("INSERT INTO monitoring_dependency_buckets (resolution,bucket_at,service,operation,calls,failures,timeouts,client_errors,server_errors,rate_limited,duration_buckets,duration_sum_ms) VALUES ('minute',DATE_FORMAT(NOW(),'%Y-%m-%d %H:%i:00'),'tick.example','GET /tick',1,0,0,0,0,0,'[1,0,0,0,0,0,0,0,0,0,0,0,0]',5)");
        await chosen('FL-1b0c477d96', '/admin/monitoring/integrations', 'service');
        rows("DELETE FROM monitoring_dependency_buckets WHERE service='tick.example'");
        // Why a request was kept is chosen by a press on its word; the search beside it carries that choice on.
        await step('FL-c19083e409', 'the filter on /admin/monitoring/traces is applied', [true, true], async () => {
            await go(page, '/admin/monitoring/traces');
            await pause(700);
            await Promise.all([page.waitForURL((url) => url.searchParams.get('captured') === 'slow'), page.locator('.k-diary-levels a[href*="captured=slow"]').click()]);
            await page.waitForLoadState('load');
            const isMarked = await page.locator('.k-diary-levels a[aria-current=true]').evaluate((one) => one.href.includes('captured=slow'));
            await button('FL-c19083e409').locator('[name=min_ms]').fill('50');
            await Promise.all([page.waitForURL((url) => url.searchParams.get('min_ms') === '50'), button('FL-c19083e409').locator('[type=submit]').click()]);
            await page.waitForLoadState('load');

            return [isMarked, new URL(page.url()).searchParams.get('captured') === 'slow' && await button('FL-c19083e409').locator('[name=min_ms]').inputValue() === '50'];
        });
        await chosen('FL-f6d15bb39f', '/admin/developer/customer_app', 'search', 'cart');
        await chosen('FL-4865b96865', '/admin/developer/debugger', 'request_id', 'tick-request');
        rows("INSERT INTO stock_clearance_products (setup_id,product_id,added_by,user_id,discount_type,discount_amount,is_active,created_at,updated_at) SELECT id,845,'vendor',user_id,'percentage',5,1,NOW(),NOW() FROM stock_clearance_setups WHERE setup_by='vendor' LIMIT 1");
        await chosen('FL-5d5815dec9', `/admin/vendors/view/${one("SELECT user_id FROM stock_clearance_setups WHERE setup_by='vendor' LIMIT 1")}/clearance_sale`, 'searchValue', 'zzzz');
    },
};

(async () => {
    const browser = await launch();
    page = await signIn(browser, 'owner');
    page.setDefaultTimeout(9000);
    page.setDefaultNavigationTimeout(40000);
    // A new order asks for attention wherever somebody of the head office is.
    page.addLocatorHandler(page.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
    page.on('dialog', (dialog) => dialog.accept());
    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); } }
    console.log(`${count()} checks, ${faults().length} faults`);
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
