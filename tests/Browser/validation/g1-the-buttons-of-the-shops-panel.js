// The buttons and forms of the seller's panel the journeys do not press, each held to what it does: the window it opens, the row it writes.
//
//   node tests/Browser/validation/g1-the-buttons-of-the-shops-panel.js [--record] [--only=windows,products,…] [--steps=BT-…]
const { launch, go, rows, judge, PASSWORD } = require('./lib');
const { inThePanel } = require('./panels');

const said = (name) => (process.argv.find((word) => word.startsWith(`--${name}=`)) || '').split('=')[1]?.split(',');
const only = said('only');
const onlySteps = said('steps');
const { check, faults, count } = judge('g1-the-buttons-of-the-shops-panel', { market: 'SA', role: 'seller' });
const one = (sql) => { const row = rows(sql)[0]; return row ? String(Object.values(row)[0]) : null; };
const SELLER = 'seller1.sa@world.test';
let page;
let browser;

const button = (id) => page.locator(`[data-feature="${id}"]`);
const seen = (id) => button(id).locator('visible=true').first();
const pause = (time) => page.waitForTimeout(time);
const isShown = (selector) => page.locator(selector).locator('visible=true').count().then((many) => many > 0);
const step = async (id, scenario, expected, act) => {
    if (onlySteps && !onlySteps.includes(id)) return;
    try { check(scenario, [['id', id]], expected, await act()); } catch (fault) { check(scenario, [['id', id]], expected, `stopped: ${`${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380)}`); }
};
/** What a button says it opens: the window it names, or the list that hangs from it. */
const whatItOpens = (id) => seen(id).evaluate((element) => {
    const names = element.closest('[data-target]') || element;
    const name = names.dataset.target || element.dataset.bsTarget || (element.getAttribute('href') || '').replace(/^[^#]*/, '');
    const opened = name.length > 1 ? document.querySelector(name) : element.parentElement.querySelector('.dropdown-menu, .offcanvas, .modal');
    if (!opened) return null;
    opened.setAttribute('data-opened-by', element.dataset.feature);

    return name || 'the list under it';
});
const opens = (id, address, before = async () => {}) => step(id, `the button on ${address} opens what it names`, [false, true], async () => {
    await go(page, address);
    await pause(700);
    await before();
    if (await whatItOpens(id) === null) throw new Error('it names nothing that is on the page');
    const opened = () => page.locator(`[data-opened-by="${id}"]`).evaluate((element) => [element, ...element.querySelectorAll('*')].some((part) => {
        const box = part.getBoundingClientRect();
        if (box.width < 40 || box.height < 16) return false;

        return element.contains(document.elementFromPoint(box.left + box.width / 2, box.top + Math.min(box.height / 2, 200)));
    }));
    const was = await opened();
    await seen(id).click();
    await pause(900);

    return [was, await opened()];
});

const groups = {
    windows: async () => {
        const reviewed = one("SELECT r.product_id FROM reviews r JOIN products p ON p.id=r.product_id WHERE p.added_by='seller' AND p.user_id=1 AND p.storefront_country='SA' AND p.request_status=1 GROUP BY 1 ORDER BY COUNT(*) DESC, 1 DESC LIMIT 1");
        for (const [id, address] of Object.entries({
            'BT-bc6a98af8c': '/vendor/report/get-vat-report', 'BT-846be059e8': '/vendor/report/get-vat-report', 'BT-37668ecf16': '/vendor/products/product-gallery', 'BT-4109b7b518': '/vendor/products/product-gallery',
            'BT-dcd0634212': '/vendor/products/request-restock-list', 'BT-0e15417db6': `/vendor/products/view/${reviewed}`, 'BT-f4bc85e36f': '/vendor/refund/index/approved', 'BT-6659dd9aa9': '/vendor/reviews/index',
            'BT-4bb74b66f6': '/vendor/shop/index', 'BT-05cc05b44a': '/vendor/shop/payment-information',         })) await opens(id, address);
        rows("UPDATE order_edit_histories SET order_due_payment_method=NULL, order_due_payment_info=NULL WHERE order_id=124001");
        await opens('BT-eaa64feb4b', '/vendor/orders/details/124001');
    },
    product: async () => {
        const id = one("SELECT r.product_id FROM reviews r JOIN products p ON p.id=r.product_id WHERE p.added_by='seller' AND p.user_id=1 AND p.storefront_country='SA' AND p.request_status=1 GROUP BY 1 ORDER BY COUNT(*) DESC, 1 DESC LIMIT 1");
        const address = `/vendor/products/view/${id}`;
        const { details, video_url: film, images } = rows(`SELECT details, video_url, images FROM products WHERE id=${id}`)[0];
        rows(`UPDATE products SET details=CONCAT('<p>', REPEAT('A long description of an invented product. ', 200), '</p>'), video_url='https://www.youtube.com/embed/none' WHERE id=${id}`);
        const review = one(`SELECT id FROM reviews WHERE product_id=${id} ORDER BY id LIMIT 1`);
        rows(`DELETE FROM review_replies WHERE review_id=${review}`);
        rows(`INSERT INTO review_replies (review_id, added_by, added_by_id, reply_text, created_at, updated_at) VALUES (${review}, 'seller', 1, 'Thank you', NOW(), NOW())`);
        await opens('BT-19bbf5af83', address);
        await opens('BT-16b106cef0', address);
        await opens('BT-054636edda', address);
        await opens('BT-14b62dcfe3', address, async () => { await button('BT-14b62dcfe3').first().locator('xpath=ancestor::*[contains(@class,"hover")or contains(@class,"upload")or contains(@class,"position-relative")][1]').hover(); await pause(400); });
        await step('BT-0b7c68aeb3', 'the other language of a product is shown on its page', [true, true], async () => {
            await go(page, address);
            await pause(600);
            const tabs = button('BT-0b7c68aeb3');
            const texts = [];
            for (let at = 0; at < 2; at++) {
                await tabs.nth(at).click();
                await pause(400);
                texts.push(await page.locator('.form-system-language-form:visible, .lang-form:visible').first().innerText());
            }

            return [texts[0].length > 0, texts[0] !== texts[1]];
        });
        await step('FM-3dfba06fe5', 'the switch on the page of a product turns it off and on', [1, 0], async () => {
            rows(`UPDATE products SET status=1 WHERE id=${id}`);
            const seenNow = [];
            for (let time = 0; time < 1; time++) {
                await go(page, address);
                await pause(600);
                seenNow.push(Number(one(`SELECT status FROM products WHERE id=${id}`)));
                await page.locator(`#product-status${id}-form input[type=checkbox]`).first().evaluate((box) => box.click());
                await pause(900);
                if (await isShown('#toggle-status-modal.show')) await page.locator('#toggle-status-modal-ok-button').locator('visible=true').first().click();
                await pause(2500);
                seenNow.push(Number(one(`SELECT status FROM products WHERE id=${id}`)));
            }
            rows(`UPDATE products SET status=1 WHERE id=${id}`);

            return seenNow;
        });
        const quoted = (text) => (text === null ? 'NULL' : `'${String(text).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`);
        rows(`UPDATE products SET details=${quoted(details)}, video_url=${quoted(film)}, images=${quoted(images)} WHERE id=${id}`);
    },
    withdraw: async () => {
        const address = '/vendor/business-settings/withdraw/index';
        const page = await inThePanel(browser, 'seller1.sy@world.test');
        page.setDefaultTimeout(9000);
        const ONE_MONEY = one("SELECT id FROM sellers WHERE email='seller1.sy@world.test'");
        const seen = (id) => page.locator(`[data-feature="${id}"]`).locator('visible=true').first();
        const pause = (time) => page.waitForTimeout(time);
        const kept = rows(`SELECT total_earning, pending_withdraw FROM seller_wallets WHERE seller_id=${ONE_MONEY}`)[0];
        rows("INSERT INTO withdrawal_methods (method_name, method_fields, is_default, is_active, vendor_status, customer_status, storefront_country, created_at, updated_at) SELECT 'Tick bank', method_fields, 0, 1, 1, 0, 'SY', NOW(), NOW() FROM withdrawal_methods WHERE id=1");
        const bank = one("SELECT MAX(id) FROM withdrawal_methods WHERE method_name='Tick bank'");
        rows(`INSERT INTO vendor_withdraw_method_infos (user_id, withdraw_method_id, method_name, method_info, is_active, is_default, country, created_at, updated_at) SELECT ${ONE_MONEY}, ${bank}, 'Tick account', method_info, 1, 1, 'SY', NOW(), NOW() FROM vendor_withdraw_method_infos WHERE id=1`);
        const asked = () => rows(`SELECT id, amount FROM withdraw_requests WHERE seller_id=${ONE_MONEY} AND delivery_man_id IS NULL AND approved=0 ORDER BY id DESC`);
        const ask = async (amount) => {
            await go(page, address);
            await pause(700);
            await page.locator('.offcanvas-withdraw, [data-target*="withdraw" i]').locator('visible=true').first().click();
            await pause(900);
            const form = page.locator('[data-feature="FM-e212e7940b"]');
            for (const field of await form.locator('input:visible:not([name=amount])').all()) if (!await field.inputValue()) await field.fill('1234567890');
            await form.locator('[name=amount]').fill(String(amount));
            await form.locator('button[type=submit]').click();
            await pause(3000);
        };
        await step('FM-e212e7940b', 'money is asked for, and the wallet sets it aside', [1, 40], async () => {
            await ask(40);
            const wallet = rows(`SELECT pending_withdraw FROM seller_wallets WHERE seller_id=${ONE_MONEY}`)[0];

            return [asked().length, Number(wallet.pending_withdraw) - Number(kept.pending_withdraw)];
        });
        const look = async () => {
            await go(page, address);
            await pause(700);
            await page.locator('[data-target^="#withdrawInfoViewOffcanvas"]').locator('visible=true').first().click();
            await pause(900);
        };
        await step('BT-534b775f1e', 'the details of a request open its correction, and the new amount is kept', [true, '55'], async () => {
            await look();
            await seen('BT-534b775f1e').click();
            await pause(900);
            const form = page.locator('[data-feature="FM-bf7e29fb5d"]').locator('visible=true').first();
            const open = await form.isVisible();
            await form.locator('[name=amount]').fill('55');
            await form.locator('button[type=submit]').click();
            await pause(3000);

            return [open, String(Number(asked()[0].amount))];
        });
        await step('BT-5bcf73061f', 'a request is deleted from its details, and the money is free again', [0, 0], async () => {
            await look();
            await seen('BT-5bcf73061f').click();
            await pause(700);
            await page.locator('.swal2-confirm, .modal.show .btn--primary, .modal.show .btn-danger').locator('visible=true').first().click();
            await pause(3000);
            const wallet = rows(`SELECT pending_withdraw FROM seller_wallets WHERE seller_id=${ONE_MONEY}`)[0];

            return [asked().length, Number(wallet.pending_withdraw) - Number(kept.pending_withdraw)];
        });
        await step('BT-f5feb815ba', 'without a balance the button says why nothing can be asked for', true, async () => {
            rows(`UPDATE seller_wallets SET total_earning=0 WHERE seller_id=${ONE_MONEY}`);
            await go(page, address);
            await pause(700);
            await seen('BT-f5feb815ba').hover({ force: true });
            await pause(700);
            const said = await page.locator('.tooltip').innerText().catch(() => '');
            rows(`UPDATE seller_wallets SET total_earning=${kept.total_earning} WHERE seller_id=${ONE_MONEY}`);

            return said.length > 5;
        });
        rows("DELETE FROM withdrawal_methods WHERE method_name='Tick bank'");
        rows("DELETE FROM vendor_withdraw_method_infos WHERE method_name='Tick account'");
        rows(`UPDATE seller_wallets SET total_earning=${kept.total_earning} WHERE seller_id=${ONE_MONEY}`);
    },
    payment: async () => {
        const address = '/vendor/shop/payment-information';
        const many = () => Number(one('SELECT COUNT(*) FROM vendor_withdraw_method_infos WHERE user_id=1 AND deleted_at IS NULL'));
        await step('BT-675a06f55b', 'an account for the payouts is added', 1, async () => {
            const before = many();
            await go(page, address);
            await pause(700);
            await seen('BT-05cc05b44a').click();
            await pause(900);
            const form = page.locator('#add-payment-info-form');
            await form.locator('select').first().evaluate((box) => { box.value = [...box.options].map((option) => option.value).find(Boolean); window.jQuery(box).trigger('change'); });
            await pause(1800);
            for (const field of await form.locator('input:visible:not([type=checkbox])').all()) await field.fill(await field.getAttribute('type') === 'email' ? 'tick@world.test' : '1234567890');
            await form.locator('input[name=method_name]').fill('Tick account');
            await seen('BT-675a06f55b').click();
            await pause(3000);

            return many() - before;
        });
        const openMenu = async () => {
            await page.locator('.dynamic_dropdown_btn').locator('visible=true').first().click();
            await pause(500);
        };
        await opens('BT-0abec5473b', address, openMenu);
        await step('BT-bff99f0e75', 'the account is corrected and kept', 1, async () => {
            await go(page, address);
            await pause(700);
            await openMenu();
            await seen('BT-0abec5473b').click();
            await pause(900);
            const form = page.locator('.edit-payment-info-form').locator('visible=true').first();
            await form.locator('input[name=method_name]').fill('Tick account corrected');
            await form.locator('[data-feature="BT-bff99f0e75"]').click();
            await pause(3000);

            return Number(one("SELECT COUNT(*) FROM vendor_withdraw_method_infos WHERE user_id=1 AND method_name='Tick account corrected'"));
        });
        rows("UPDATE vendor_withdraw_method_infos SET method_name='World way' WHERE method_name='Tick account corrected'");
        rows("DELETE FROM vendor_withdraw_method_infos WHERE method_name='Tick account'");
    },
    shell: async () => {
        const address = '/vendor/analytics';
        const theme = () => page.evaluate(() => [document.documentElement.getAttribute('data-bs-theme'), document.documentElement.getAttribute('data-k-theme'), document.body.className, getComputedStyle(document.body).backgroundColor].join('|'));
        for (const [id, place] of [['BT-032e044512', address], ['BT-0d6aa8fe90', '/vendor/audit']]) {
            await step(id, `the moon of ${place} darkens the panel and gives the light back`, [true, true], async () => {
                await go(page, place);
                await pause(900);
                const light = await page.evaluate(() => getComputedStyle(document.body).backgroundColor + getComputedStyle(document.querySelector('.card, .sc-card, main') || document.body).backgroundColor);
                const now = await theme();
                await seen(id).click();
                await pause(1800);
                const dark = await theme();
                await seen(id).click();
                await pause(1800);

                return [light.length > 0 && now !== dark, await theme() === now];
            });
        }
        await step('BT-232f8b8f5e', 'the shop opens from the header', true, async () => {
            await go(page, address);
            const other = page.context().waitForEvent('page', { timeout: 9000 }).catch(() => null);
            await seen('BT-232f8b8f5e').click();
            const shop = await other || page;
            await shop.waitForLoadState('domcontentloaded');
            const url = shop.url();
            if (shop !== page) await shop.close();

            return url.includes('shop-1') || url;
        });
        await step('BT-220f78026c', 'the list of what is left to set up is closed', [true, false], async () => {
            await go(page, address);
            await pause(900);
            if (!await seen('BT-220f78026c').isVisible().catch(() => false)) await page.locator('[data-v2-setup-trigger]').locator('visible=true').first().click();
            await pause(500);
            const open = await seen('BT-220f78026c').isVisible();
            await seen('BT-220f78026c').click();
            await pause(600);

            return [open, await button('BT-220f78026c').first().isVisible()];
        });
        await page.setViewportSize({ width: 390, height: 844 });
        for (const id of ['BT-c22737c6f5', 'BT-8853151d92']) await step(id, 'on a phone the button opens the menu of the panel', [false, true], async () => {
            await go(page, '/vendor/audit');
            await pause(900);
            const open = () => page.evaluate(() => { const link = [...document.querySelectorAll('nav a, aside a, nav button, aside button, nav summary, aside summary')].filter((one) => { const box = one.getBoundingClientRect(); return box.width > 60 && box.left >= -2 && box.right <= innerWidth + 2 && box.top > 60 && box.top < innerHeight - 120 && one.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2)); }); return link.length > 3; });
            const before = await open();
            await seen(id).click();
            await pause(900);

            return [before, await open()];
        });
        await page.setViewportSize({ width: 1440, height: 1000 });
    },
    clearance: async () => {
        rows("DELETE FROM stock_clearance_products WHERE user_id=1 AND added_by='vendor'");
        const put = async (many, isTakenOut = false) => {
            await go(page, '/vendor/clearance-sale');
            await pause(700);
            await page.locator('[href="#product-add-modal"]').locator('visible=true').first().click();
            await pause(700);
            await page.locator('#searchInput').click();
            await page.locator('#searchInput').fill('a');
            await pause(1500);
            for (let at = 0; at < many; at++) {
                if (!await isShown('.search-result-box .select-clearance-product-item')) await page.locator('.select-clearance-product-search [data-toggle=dropdown], #searchInput').first().click();
                await pause(700);
                await page.locator('.search-result-box .select-clearance-product-item').nth(at).evaluate((item) => item.click());
                await pause(1200);
            }
        };
        const chosen = () => page.locator('#selected-products input[name="productIds[]"]').count();
        await step('BT-434a3969e7', 'a chosen product is taken out before it is added', [2, 1], async () => {
            await put(2);
            const before = await chosen();
            await button('BT-434a3969e7').locator('visible=true').first().click();
            await pause(900);

            return [before, await chosen()];
        });
        await step('BT-e637f63dc6', 'the chosen products are added to the clearance', 2, async () => {
            await put(2);
            for (const field of await page.locator('#selected-products input[type=number]:visible').all()) await field.fill('5');
            await seen('BT-e637f63dc6').click();
            await pause(3000);

            return Number(one("SELECT COUNT(*) FROM stock_clearance_products WHERE user_id=1 AND added_by='vendor'"));
        });
        await opens('BT-2f0ae0eb6e', '/vendor/clearance-sale');
        const remove = async (id) => {
            await go(page, '/vendor/clearance-sale');
            await pause(700);
            const before = Number(one("SELECT COUNT(*) FROM stock_clearance_products WHERE user_id=1 AND added_by='vendor'"));
            await seen(id).click();
            await pause(700);
            await page.locator('.swal2-confirm, .modal.show .btn--primary, .modal.show .btn-danger').locator('visible=true').first().click();
            await pause(2500);

            return [before, Number(one("SELECT COUNT(*) FROM stock_clearance_products WHERE user_id=1 AND added_by='vendor'"))];
        };
        await step('FL-17c07cbe2b', 'the search of the clearance keeps the products it names', [2, 1], async () => {
            const [first] = rows("SELECT p.name FROM products p JOIN stock_clearance_products c ON c.product_id=p.id WHERE c.user_id=1 AND c.added_by='vendor' LIMIT 1");
            await go(page, '/vendor/clearance-sale');
            await pause(700);
            const many = () => page.locator('.stock-clearance-delete-data:visible').count();
            const before = await many();
            await page.locator('#datatableSearch_:visible').fill(first.name);
            await Promise.all([page.waitForNavigation(), page.locator('#datatableSearch_:visible').press('Enter')]);
            await pause(700);

            return [before, await many()];
        });
        await step('BT-faa8191559', 'one product leaves the clearance', [2, 1], () => remove('BT-faa8191559'));
        await step('BT-929c956597', 'all products leave the clearance', [1, 0], () => remove('BT-929c956597'));
    },
};

(async () => {
    browser = await launch();
    page = await inThePanel(browser, SELLER);
    page.setDefaultTimeout(9000);
    page.setDefaultNavigationTimeout(40000);
    page.on('dialog', (dialog) => dialog.accept());
    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); } }
    console.log(`${count()} checks, ${faults().length} faults`);
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
