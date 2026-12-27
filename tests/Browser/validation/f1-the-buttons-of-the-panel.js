// The buttons of the admin panel that no journey goes by: each is pressed by hand in the state it was made for, and what the page or the database says afterwards is what counts.
//
//   node tests/Browser/validation/f1-the-buttons-of-the-panel.js [--record] [--only=pictures,forms]
const { launch, signIn, go, rows, artisan, judge } = require('./lib');
const { picture } = require('./pictures');

const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults, count } = judge('f1-the-buttons-of-the-panel', { market: 'SA', role: 'employee' });
const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
let page;

const button = (id) => page.locator(`[data-feature="${id}"]`);
const seen = (id) => button(id).locator('visible=true').first();
const pause = (time) => page.waitForTimeout(time);
const isShown = (selector) => page.locator(selector).first().isVisible();
const onlySteps = (process.argv.find((word) => word.startsWith('--steps=')) || '').slice(8).split(',').filter(Boolean);
const step = async (id, scenario, expected, act) => {
    if (onlySteps.length && !onlySteps.includes(id)) return;
    try { check(scenario, [['id', id]], expected, await act(), { market: 'all' }); } catch (fault) { check(scenario, [['id', id]], expected, `stopped: ${`${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380)}`, { market: 'all' }); }
};
/** The pencil on a picture opens the window that chooses a file. */
const pencil = (id, address, before = async () => {}) => step(id, `the pencil on the picture of ${address} opens the window that chooses a file`, 'a file can be chosen', async () => {
    await go(page, address);
    await pause(800);
    await before();
    const chooser = page.waitForEvent('filechooser', { timeout: 8000 });
    await button(id).first().evaluate((element) => element.click());

    return await chooser.then(() => 'a file can be chosen');
});

const groups = {
    pictures: async () => {
        for (const [id, address] of Object.entries({
            'BT-77d9b8108d': '/admin/blog/add', 'BT-ffef19034e': '/admin/blog/add', 'BT-3b65fce065': '/admin/banner/list', 'BT-b59faeb0fb': '/admin/brand/list',
            'BT-c423f71a5d': '/admin/pages-and-media/vendor-registration-settings/business-process', 'BT-3797e9867d': '/admin/pages-and-media/vendor-registration-settings/index',
            'BT-d45cc219eb': '/admin/category/update?id=1', 'BT-d1772dc37b': '/admin/deal/clearance-sale', 'BT-5d5b88fbd3': '/admin/deal/feature-update/9', 'BT-9e4dc1d5de': '/admin/deal/flash/add',
            'BT-cf7bfc1f7d': '/admin/delivery-man/update/1', 'BT-26cb58ddbc': '/admin/delivery-man/add', 'BT-948b6870a1': '/admin/employee/update/2', 'BT-612e015006': '/admin/notification/update/1',
            'BT-311b4bb5a5': '/admin/pages-and-media/add', 'BT-a6c607632e': '/admin/pages-and-media/update?slug=our-story', 'BT-5736c0a0cc': '/admin/products/add', 'BT-ba9c1c1a4e': '/admin/products/add',
            'BT-acf22bd31d': '/admin/seo-settings/robots-meta-content/page-content-view?page_name=default', 'BT-b2ca6abae1': '/admin/third-party/payment-method', 'BT-c4add8ee84': '/admin/vendors/add',
            'BT-7be69e728f': '/admin/profile/update/1',
        })) await pencil(id, address);
        const draft = one("SELECT id FROM blogs WHERE is_draft=1 ORDER BY id DESC LIMIT 1");
        if (draft) await pencil('BT-4f8f46174f', `/admin/blog/draft-edit/${draft}`);
    },
    resets: async () => {
        for (const [id, address, field] of [['BT-58e332a73a', '/admin/blog/add', 'input[name="writer"]'], ['BT-71b6c40a59', '/admin/blog/edit?id=1', 'input[name="writer"]'], ['BT-e376fa5c42', '/admin/pages-and-media/social-media', 'input[name="link"]']]) {
            await step(id, `reset puts ${address} back as it was`, 'as it was', async () => {
                await go(page, address);
                await pause(900);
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
            ['BT-79c757b1b6', 'BT-ccccd5b00c', '/admin/commerce/campaigns', '#cp-submit', 'cp', 'experience_campaigns', 'name'],
            ['BT-88a65410a0', 'BT-a8392fb674', '/admin/commerce/collections', '#cx-submit', 'cx', 'dynamic_collections', 'name'],
            ['BT-7d0a270aaa', 'BT-d2a52ca4b6', '/admin/commerce/segments', '#sg-submit', 'sg', 'customer_segments', 'name'],
        ]) {
            await step(cancel, `${address}: stopping an edit makes the form a new one again`, { onEditing: true, after: false, empty: '', label: true }, async () => {
                await go(page, address);
                await pause(600);
                const label = (await page.locator(submit).innerText()).trim();
                await page.locator(`.${key}-edit, [data-${key}-edit], [data-edit]`).locator('visible=true').first().click();
                await pause(400);
                const onEditing = await seen(cancel).isVisible();
                await seen(cancel).click();
                await pause(300);

                return { onEditing, after: await button(cancel).first().isVisible(), empty: await page.locator(`form:has(${submit}) [name="${name}"]`).first().inputValue(), label: (await page.locator(submit).innerText()).trim() === label };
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
        for (const [id, address, about] of [['BT-9afb265ff8', 'apple'], ['BT-fffc220670', 'facebook'], ['BT-51da46f5d0', 'google']].map(([id, about]) => [id, '/admin/system-setup/login-settings/customer-login-setup', about])) {
            await step(id, `the dialog that says ${about} is not set up leads to its settings`, true, async () => {
                await go(page, address);
                await pause(600);
                await button(id).first().evaluate((element) => { window.jQuery(element.closest('.modal')).modal('show'); });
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
        await step('BT-15af0c4c85', 'an offline payment method loses the line that was taken out', -1, async () => {
            await go(page, `/admin/third-party/offline-payment-method/update/${one('SELECT id FROM offline_payment_methods LIMIT 1')}`);
            await pause(600);
            const many = await button('BT-15af0c4c85').count();
            await seen('BT-15af0c4c85').click();
            await pause(500);

            return await button('BT-15af0c4c85').count() - many;
        });
        await step('BT-3482a8bcbc', 'a line taken out of a purchase order is gone and the last one stays', [2, 1, 1], async () => {
            await go(page, '/admin/marketplace/purchase-orders/create');
            await pause(500);
            const lines = () => page.locator('.remove-line').count();
            await page.locator('#add-line, .add-line, [data-add-line]').first().click();
            const found = [await lines()];
            await page.locator('.remove-line').first().click();
            found.push(await lines());
            await page.locator('.remove-line').first().click();
            found.push(await lines());

            return found;
        });
        await step('BT-b070c98e0c', 'the tabs of an endpoint show one part each', true, async () => {
            await go(page, '/admin/developer/endpoint/dd6e20da3fa4d227');
            await pause(500);
            const tabs = button('BT-b070c98e0c');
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
        await step('BT-546ee37c60', 'a return that was agreed is written as on its way, with the carrier', { before: false, after: true, status: 'in_transit', carrier: 'Tick courier' }, async () => {
            rows("UPDATE return_shipments SET status='authorized' WHERE id=1");
            await go(page, '/admin/marketplace/returns');
            const before = await isShown('#tr-1');
            await seen('BT-546ee37c60').click();
            await pause(600);
            const after = await isShown('#tr-1');
            await page.fill('#tr-1 [name=carrier]', 'Tick courier');
            await Promise.all([page.waitForNavigation(), page.locator('#tr-1 button').click()]);

            return { before, after, status: one('SELECT status FROM return_shipments WHERE id=1'), carrier: one('SELECT carrier FROM return_shipments WHERE id=1') };
        });
        await step('BT-25591d0ad7', 'a document of a seller is refused with a reason', ['rejected', 'The page is cut off'], async () => {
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
        await step('BT-735c02c3ee', 'a rider is paid what they asked for, with a note', ['1', 'Tick: paid today'], async () => {
            aRiderAsks();
            await go(page, '/admin/delivery-man/withdraw-list');
            await pause(600);
            const id = one('SELECT id FROM withdraw_requests WHERE delivery_man_id IS NOT NULL AND seller_id IS NULL AND approved=0 ORDER BY id LIMIT 1');
            await page.locator(`[data-action$="withdraw-view/${id}"]`).locator('visible=true').first().click();
            await pause(1200);
            await seen('BT-735c02c3ee').click();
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
        await step('BT-0431c69de8', 'a ticket is answered from its page', 'Tick answers', async () => {
            await go(page, `/admin/support-ticket/single-ticket/${one("SELECT id FROM support_tickets WHERE status<>'close' ORDER BY id LIMIT 1")}`);
            await pause(600);
            await page.locator('form:has(.send-btn) textarea').first().fill('Tick answers');
            await Promise.all([page.waitForNavigation(), seen('BT-0431c69de8').click()]);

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
            console.log(`      ${about}`);

            return [isShut, isStillShut, (await answer).status() === 302 ? 'moved' : (await answer).status()];
        });
    },
    lists: async () => {
        await step('BT-e9e287b46d', 'the path of a file is copied', true, async () => {
            await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
            await go(page, `/admin/system-setup/file-manager/index?storage=public&targetFolder=${encodeURIComponent(Buffer.from('banner').toString('base64'))}`);
            await pause(900);
            await button('BT-e9e287b46d').first().evaluate((element) => element.click());
            await pause(300);
            const path = await button('BT-e9e287b46d').first().getAttribute('data-path');

            return (await page.evaluate(() => navigator.clipboard.readText())).includes(path);
        });
        await step('BT-88f3a7e0ad', 'a file is looked at in a window of its own', true, async () => {
            await button('BT-88f3a7e0ad').first().evaluate((element) => element.click());
            await pause(800);

            return page.locator('.modal.show img').first().isVisible();
        });
        await step('BT-06288894e0', 'a product is chosen for a flash deal and taken out again', [1, 0], async () => {
            await go(page, `/admin/deal/add-product/${one("SELECT id FROM flash_deals WHERE deal_type='flash_deal' ORDER BY id DESC LIMIT 1")}`);
            await pause(700);
            await page.locator('.select-product-button').first().click();
            await pause(700);
            await page.locator('.select-product-search .select-product-item[data-id]').locator('visible=true').first().click();
            await pause(900);
            const many = await button('BT-06288894e0').count();
            await seen('BT-06288894e0').click();
            await pause(700);

            return [many, await button('BT-06288894e0').count()];
        });
        await step('BT-5e9d10f8b2', 'reset empties the products that were chosen', [1, 0], async () => {
            await page.locator('.select-product-button').first().click();
            await pause(700);
            await page.locator('.select-product-search .select-product-item[data-id]').locator('visible=true').first().click();
            await pause(900);
            const many = await button('BT-06288894e0').count();
            await seen('BT-5e9d10f8b2').click();
            await pause(700);

            return [many, await button('BT-06288894e0').count()];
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
        await step('BT-de36232156', 'a page that was not found is sent to another address', 'http://127.0.0.1:8420/sa/products', async () => {
            rows("UPDATE error_logs SET redirect_url='http://127.0.0.1:8420/sa/brands', redirect_status='301', updated_at=NOW() ORDER BY id DESC LIMIT 2");
            await go(page, '/admin/seo-settings/error-logs/index');
            await pause(500);
            const id = await seen('BT-de36232156').getAttribute('data-id');
            await seen('BT-de36232156').click();
            await pause(700);
            await page.locator('.modal.show input[name="redirect_url"]').fill('http://127.0.0.1:8420/sa/products');
            await Promise.all([page.waitForNavigation(), page.locator('.modal.show [data-feature="BT-7c1b2a24a8"], .modal.show [type=submit]').first().click()]);

            return one(`SELECT redirect_url FROM error_logs WHERE id=${id}`);
        });
        await step('BT-6adacd1498', 'a line of the pages that were not found is deleted', [1, 0], async () => {
            await go(page, '/admin/seo-settings/error-logs/index');
            await pause(500);
            const id = String(await seen('BT-6adacd1498').getAttribute('data-id')).replace(/\D/g, '');
            const before = Number(one(`SELECT COUNT(*) FROM error_logs WHERE id=${id}`));
            await seen('BT-6adacd1498').click();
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
            await page.locator('#quick-view.show .btn-close').first().click().catch(() => {});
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
        await step('BT-7ddcc7b5f5', 'more and fewer of a product, before it goes into the basket', ['1', '2', '1'], async () => {
            await look();
            const many = () => page.locator('.modal.show [name=quantity]').first().inputValue();
            const found = [await many()];
            await page.locator('.modal.show [data-feature="BT-7ddcc7b5f5"]').first().click();
            await pause(700);
            found.push(await many());
            await page.locator('.modal.show [data-feature="BT-6df2ef4de2"]').first().click();
            await pause(700);
            found.push(await many());
            await shut();

            return found;
        });
        await step('BT-46d491485a', 'a line of the basket goes down by one', ['2', '1'], async () => {
            await put();
            const many = () => page.locator('.product-qty').first().inputValue();
            await page.locator('[data-action="plus"]').locator('visible=true').first().click();
            await pause(1300);
            const found = [await many()];
            await seen('BT-46d491485a').click();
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
        await step('BT-994c87d624', 'a sale is put aside and taken up again', [true, 0, true], async () => {
            const before = await inTheBasket();
            await yes('[data-bs-target="#holdOrderModal"]', '#holdOrderModal');
            const aside = await inTheBasket();
            await waiting();
            await seen('BT-994c87d624').click();
            await pause(2200);

            return [before > 0, aside, await inTheBasket() > 0];
        });
        await step('BT-5efe9a5542', 'a sale that was put aside is dropped', true, async () => {
            await go(page, '/admin/pos');
            await pause(700);
            if (!await inTheBasket()) await put();
            await yes('[data-bs-target="#holdOrderModal"]', '#holdOrderModal');
            await waiting();
            const many = await button('BT-5efe9a5542').count();
            await seen('BT-5efe9a5542').click();
            await pause(900);
            if (await page.locator('.swal2-confirm').isVisible().catch(() => false)) await page.locator('.swal2-confirm').click();
            await pause(1800);

            return await button('BT-5efe9a5542').count() < many;
        });
        await step('BT-759a69c9b0', 'over an empty basket nothing can be emptied or put aside, and each says why', [true, true], async () => {
            await go(page, '/admin/pos');
            await pause(700);
            if (await inTheBasket()) await yes('[data-bs-target="#clearCartModal"]', '#clearCartModal');

            return Promise.all(['BT-759a69c9b0', 'BT-b0061b1e03'].map(async (id) => await seen(id).isDisabled() && Boolean(await seen(id).locator('..').evaluate((box) => box.title || box.dataset.bsOriginalTitle))));
        });
    },
    sellers: async () => {
        for (const [id, status] of [['BT-93c137955d', 'approved'], ['BT-af397016ba', 'rejected']]) {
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
        await step('BT-5aad63fad0', 'a field of a withdrawal method is taken out', -1, async () => {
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
            await page.locator('.swal2-confirm').click();
            await pause(2600);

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
        await step('BT-8950d61e6e', 'a wallet bonus is corrected on its page', 'Tick bonus corrected', async () => {
            const id = one('SELECT id FROM add_fund_bonus_categories LIMIT 1') || (rows("INSERT INTO add_fund_bonus_categories (title, description, bonus_type, bonus_amount, min_add_money_amount, max_bonus_amount, start_date_time, end_date_time, is_active, created_at, updated_at) VALUES ('Tick bonus','Tick','percentage',5,10,50,NOW(),DATE_ADD(NOW(), INTERVAL 9 DAY),1,NOW(),NOW())"), one('SELECT MAX(id) FROM add_fund_bonus_categories'));
            await go(page, `/admin/customer/wallet/bonus-setup/edit/${id}`);
            await pause(600);
            await page.fill('[name=title]', 'Tick bonus corrected');
            await seen('BT-8950d61e6e').click();
            await pause(700);
            const confirm = page.locator('.swal2-confirm');
            await Promise.all([page.waitForNavigation(), (await confirm.isVisible().catch(() => false)) ? confirm.click() : null]);

            return one(`SELECT title FROM add_fund_bonus_categories WHERE id=${id}`);
        });
        await step('BT-da55897a67', 'a wallet bonus is added', 1, async () => {
            await go(page, '/admin/customer/wallet/bonus-setup');
            await pause(600);
            const before = Number(one('SELECT COUNT(*) FROM add_fund_bonus_categories'));
            const day = (more) => new Date(Date.now() + more * 864e5).toISOString().slice(0, 10);
            for (const [name, value] of Object.entries({ title: 'Tick bonus two', description: 'Tick', bonus_amount: '5', min_add_money_amount: '10', max_bonus_amount: '50', start_date_time: day(0), end_date_time: day(9) })) await page.locator(`#add-wallet-bonus-setup [name=${name}]`).fill(value);
            await seen('BT-da55897a67').click();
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
            await page.locator('#social-media-links select[name=name]').selectOption(name, { force: true });
            await page.fill('#link', 'https://example.test/lavkoo');
            await seen('BT-68866ced66').click();
            await pause(1800);

            return Number(one(`SELECT COUNT(*) FROM social_medias WHERE name='${name}' AND link='https://example.test/lavkoo'`));
        });
        await step('BT-6727d7e6de', 'a product attribute is added, opened for editing and left as it was', [1, true, false], async () => {
            await go(page, '/admin/attribute/view');
            await pause(700);
            const name = `Tick ${Date.now() % 100000}`;
            const boxes = page.locator('form:has(#submit-btn) input[name="name[]"]');
            for (let at = 0; at < await boxes.count(); at++) await boxes.nth(at).evaluate((element, value) => { element.value = value; element.dispatchEvent(new Event('input', { bubbles: true })); }, name);
            await seen('BT-6727d7e6de').click();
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
        await step('BT-c0edb887b6', 'a rider is added', 1, async () => {
            const before = Number(one('SELECT COUNT(*) FROM delivery_men'));
            await go(page, '/admin/delivery-man/add');
            await pause(700);
            const phone = `5${String(Date.now()).slice(-8)}`;
            for (const [name, value] of Object.entries({ f_name: 'Tick', l_name: 'Rider', address: 'Test street', identity_number: 'T-1', email: `tick${phone}@world.test`, password: 'Aa!23456789', confirm_password: 'Aa!23456789' })) { const box = page.locator(`[name="${name}"]`).first(); if (await box.count()) await box.fill(value); }
            await page.locator('input[type=tel]').first().fill(phone);
            for (const box of await page.locator('form:has([data-feature="BT-c0edb887b6"]) input[type=file]').all()) await box.setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(300) });
            await seen('BT-c0edb887b6').click();
            await pause(800);
            const proof = page.locator('.swal2-container input[type=password], form input[name=step_up_password]').locator('visible=true');
            if (await proof.count()) await proof.first().fill(process.env.WORLD_PASSWORD);
            const confirm = page.locator('.swal2-confirm');
            if (await confirm.isVisible().catch(() => false)) await confirm.click();
            await pause(3000);
            const said = await page.evaluate(() => [...document.querySelectorAll('.toast, .toast-item, .toast-message, .invalid-feedback')].map((one) => one.innerText.trim()).filter(Boolean).join(' | ').slice(0, 200));
            const more = Number(one('SELECT COUNT(*) FROM delivery_men')) - before;

            return more || said;
        });
    },
    orders: async () => {
        const order = one('SELECT id FROM orders WHERE edit_due_amount>0 ORDER BY id LIMIT 1');
        await step('BT-cd4830a8d3', 'a long note of a payment is read in full', true, async () => {
            rows(`UPDATE order_edit_histories SET order_due_payment_method='offline_payment', order_due_payment_status='unpaid', order_due_payment_info=JSON_OBJECT('method_id', 1, 'method_name', 'Test bank transfer', 'payment_note', REPEAT('a long note of the customer ', 20)) WHERE order_id=${order}`);
            await go(page, `/admin/orders/details/${order}`);
            await pause(700);
            await seen('BT-cd4830a8d3').click();
            await pause(700);

            return (await page.locator('.modal.show').innerText()).includes('a long note of the customer '.repeat(20).trim());
        });
        await step('BT-eb78446bf7', 'an amount that is due is moved to the rider', [true, 'cash_on_delivery'], async () => {
            rows(`UPDATE order_edit_histories SET order_due_payment_method=NULL, order_due_payment_info=NULL WHERE order_id=${order}`);
            await go(page, `/admin/orders/details/${order}`);
            await pause(700);
            await seen('BT-eb78446bf7').click();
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
        await step('BT-ec8b2e74b1', 'a product is chosen for the clearance and taken out, chosen again and added', [1, 0, 1], async () => {
            const product = () => Number(one("SELECT COUNT(*) FROM stock_clearance_products WHERE added_by='admin'"));
            const before = product();
            await go(page, '/admin/deal/clearance-sale');
            await pause(800);
            await page.locator('[href="#product-add-modal"], [data-bs-target="#product-add-modal"]').locator('visible=true').first().click();
            await pause(900);
            const choose = async () => {
                await page.locator('.select-clearance-product-search [data-bs-toggle="dropdown"], .select-clearance-product-search button').first().click();
                await pause(500);
                await page.locator('.select-clearance-product-item').locator('visible=true').last().click();
                await pause(1300);
            };
            await choose();
            const found = [await button('BT-ec8b2e74b1').count()];
            await seen('BT-ec8b2e74b1').click();
            await pause(700);
            found.push(await button('BT-ec8b2e74b1').count());
            await page.keyboard.press('Escape');
            await go(page, '/admin/deal/clearance-sale');
            await pause(800);
            await page.locator('[href="#product-add-modal"], [data-bs-target="#product-add-modal"]').locator('visible=true').first().click();
            await pause(900);
            await choose();
            for (const box of await page.locator('#product-add-modal input[type=number]').locator('visible=true').all()) await box.fill('5');
            await seen('BT-9b0db38bdd').click();
            await pause(2500);

            return [...found, product() - before];
        });
        await step('BT-8041a51cf1', 'a product of a seller is refused with a reason', ['2', 'Tick: the picture is not of the product'], async () => {
            const id = one("SELECT id FROM products WHERE added_by='seller' AND request_status=0 LIMIT 1");
            await pause(3500);
            await go(page, `/admin/products/view/vendor/${id}`);
            await pause(700);
            await page.locator('[data-bs-target="#publishNoteModal"]').click();
            await pause(700);
            await page.locator('#product-status-denied textarea').fill('Tick: the picture is not of the product');
            await seen('BT-8041a51cf1').click();
            await pause(800);
            const confirm = page.locator('.swal2-confirm');
            if (await confirm.isVisible().catch(() => false)) await Promise.all([page.waitForNavigation(), confirm.click()]); else await pause(2500);
            const [row] = rows(`SELECT request_status, denied_note FROM products WHERE id=${id}`);
            rows(`UPDATE products SET request_status=0, denied_note=NULL WHERE id=${id}`);

            return [row.request_status, row.denied_note];
        });
        await step('BT-73c057fad6', 'the picture for search engines opens large', true, async () => {
            const id = one("SELECT id FROM products WHERE added_by='admin' AND thumbnail IS NOT NULL LIMIT 1");
            artisan('tinker', `--execute=$p=App\\Models\\Product::withoutGlobalScopes()->find(${id}); Illuminate\\Support\\Facades\\Storage::disk("public")->put("product/meta/".$p->getRawOriginal("thumbnail"), Illuminate\\Support\\Facades\\Storage::disk("public")->get("product/thumbnail/".$p->getRawOriginal("thumbnail")));`);
            rows(`UPDATE products SET meta_image=thumbnail WHERE id=${id}`);
            await go(page, `/admin/products/view/in-house/${id}`);
            await pause(700);
            await seen('BT-73c057fad6').click();
            await pause(900);

            return page.locator('.modal.show img, .lightbox img, .lb-image').locator('visible=true').count().then((many) => many > 0);
        });
        await step('BT-e1da7668dc', 'the picture of a page is taken away', [true, false], async () => {
            await go(page, '/admin/pages-and-media/update?slug=our-story');
            await pause(700);
            const chosen = page.locator('form input[type=file]').first();
            await chosen.setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(600) });
            await pause(500);
            await page.locator('form:has([name=banner]) [name=step_up_password]').fill(process.env.WORLD_PASSWORD);
            await Promise.all([page.waitForNavigation(), page.locator('form:has([name=banner]) [type=submit]').click()]);
            await go(page, '/admin/pages-and-media/update?slug=our-story');
            await pause(700);
            const before = await button('BT-e1da7668dc').count() > 0;
            await button('BT-e1da7668dc').first().evaluate((element) => element.click());
            await pause(900);
            const confirm = page.locator('.swal2-confirm, .modal.show .btn-danger, .modal.show .btn-primary').locator('visible=true');
            if (await confirm.count()) await confirm.first().click();
            await pause(2000);
            await go(page, '/admin/pages-and-media/update?slug=our-story');

            return [before, await button('BT-e1da7668dc').count() > 0];
        });
        await step('BT-404873e7d1', 'a sitemap that was made elsewhere is uploaded', 1, async () => {
            const files = () => page.locator('table tbody tr').count();
            await go(page, '/admin/seo-settings/sitemap');
            const before = await files();
            await page.locator('[data-bs-target="#sitemap-upload-modal"]').first().click();
            await pause(700);
            await page.locator('#sitemap-upload-modal input[type=file]').setInputFiles({ name: 'tick.xml', mimeType: 'text/xml', buffer: Buffer.from('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>http://127.0.0.1:8420/</loc></url></urlset>') });
            await pause(500);
            await seen('BT-404873e7d1').click();
            await pause(3500);
            await go(page, '/admin/seo-settings/sitemap');

            return await files() - before;
        });
        await step('BT-3ffa937743', 'a line more is given to a rule of a contract', 1, async () => {
            await go(page, `/admin/operational-costs/contracts/1/rules/create`);
            await pause(700);
            const box = button('BT-3ffa937743').first();
            const rowsOf = () => box.evaluate((element) => (element.closest('fieldset, .cost-group, .card, form') || document).querySelectorAll('input').length);
            const before = await rowsOf();
            await box.evaluate((element) => element.click());
            await pause(400);

            return Math.sign(await rowsOf() - before);
        });
    },
    settings: async () => {
        for (const [id, address, part] of [['BT-c472c69f60', '/admin/system-setup/environment-setup', '#collapseES_01'], ['BT-e6b287cdfd', '/admin/business-settings/web-config', '#collapseGeneralSetup_01'], ['BT-34e36d76c2', '/admin/system-setup/login-settings/login-url-setup', '#collapseLoginUrl_01'], ['BT-f8f7de22d6', '/admin/system-setup/software-update', '#collapseSoftwareUpdate_01']]) {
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
        await step('BT-4c0aca7ac6', 'a banner is added and corrected', [1, 'https://example.test/tick'], async () => {
            const many = () => Number(one('SELECT COUNT(*) FROM banners'));
            const before = many();
            await go(page, '/admin/banner/list');
            await page.click('#main-banner-add');
            await pause(900);
            const form = page.locator('form:has([data-feature="BT-4c0aca7ac6"])');
            await form.locator('[name=resource_type]').selectOption('custom', { force: true });
            await pause(400);
            await form.locator('[name=url]').fill('https://example.test/first');
            for (const box of await form.locator('input[type=file]').all()) await box.setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(700) });
            await pause(500);
            await Promise.all([page.waitForNavigation(), seen('BT-4c0aca7ac6').click()]);
            const added = many() - before;
            const id = one('SELECT MAX(id) FROM banners');
            await go(page, `/admin/banner/update/${id}`);
            await pause(600);
            await page.fill('[name=url]', 'https://example.test/tick');
            await Promise.all([page.waitForNavigation(), page.locator('form:has([name=url]) [type=submit]').first().click()]);

            return [added, one(`SELECT url FROM banners WHERE id=${id}`)];
        });
        await step('BT-79ad01d585', 'a line of an order that is edited goes up and down by one', [1, 0], async () => {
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
            await seen('BT-79ad01d585').click();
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
        await narrowed('FL-61c1885594', '/admin/report/vendor-wise-taxes', nothing);
        await taken('EX-94c0ebe12f', '/admin/report/vendor-wise-taxes');
        await narrowed('FL-74cb6823f8', '/admin/report/vendor-tax-report?shop_id=3', nothing);
        const line = one('SELECT order_details_id FROM refund_requests ORDER BY id LIMIT 1');
        rows(`UPDATE order_details SET digital_file_after_sell='tick.zip' WHERE id=${line}`);
        await taken('EX-7723a74643', `/admin/refund-section/refund/details/${one('SELECT id FROM refund_requests ORDER BY id LIMIT 1')}`);
        rows(`UPDATE order_details SET digital_file_after_sell=NULL WHERE id=${line}`);
    },
};

(async () => {
    const browser = await launch();
    page = await signIn(browser, 'owner');
    page.setDefaultTimeout(9000);
    page.setDefaultNavigationTimeout(40000);
    page.on('dialog', (dialog) => dialog.accept());
    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); } }
    console.log(`${count()} checks, ${faults().length} faults`);
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
