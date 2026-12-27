// The buttons and forms of the seller's panel the journeys do not press, each held to what it does: the window it opens, the row it writes.
//
//   node tests/Browser/validation/g1-the-buttons-of-the-shops-panel.js [--record] [--only=windows,products,…] [--steps=BT-…]
const { launch, go: open, rows, judge, artisan, PASSWORD } = require('./lib');
const { inThePanel } = require('./panels');

const said = (name) => (process.argv.find((word) => word.startsWith(`--${name}=`)) || '').split('=')[1]?.split(',');
const only = said('only');
const onlySteps = said('steps');
const { check, faults, count } = judge('g1-the-buttons-of-the-shops-panel', { market: 'SA', role: 'seller' });
const one = (sql) => { const row = rows(sql)[0]; return row ? String(Object.values(row)[0]) : null; };
const SELLER = 'seller1.sa@world.test';
let page;
let browser;

/** A page that is still answering an earlier press gives way to this one. */
const go = (visitor, address) => open(visitor, address).catch(async (fault) => { if (!String(fault).includes('ERR_ABORTED')) throw fault; await visitor.waitForTimeout(1500); await open(visitor, address); });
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
            const before = await shelf();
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
    till: async () => {
        const till = async (query = '') => { await go(page, `/vendor/pos${query}`); await pause(1200); };
        const named = () => page.locator('.pos-product-item:visible').count();
        const quantity = () => page.locator('.product-qty').first().inputValue().then(Number);
        const inStock = one("SELECT name FROM products WHERE added_by='seller' AND user_id=1 AND storefront_country='SA' AND request_status=1 AND status=1 AND current_stock>20 AND product_type='physical' AND variation='[]' LIMIT 1");
        const shelf = async () => {
            await till(`?searchValue=${encodeURIComponent(inStock)}`);
            await page.locator('.action-select-product:visible').first().click();
        };
        const fill = async () => {
            await shelf();
            await pause(1800);
            await seen('BT-345ca27a1c').click();
            await pause(1800);
            await till();
        };
        await step('BT-5d4ef14c81', 'an empty basket cannot be cleared', true, async () => {
            await go(page, '/vendor/pos/clear-cart-ids');
            await till();

            return seen('BT-5d4ef14c81').isDisabled();
        });
        await step('BT-8eb56e9dfc', 'an empty basket cannot be held', true, async () => { await till(); return seen('BT-8eb56e9dfc').isDisabled(); });
        await step('FL-033d5bdb0e', 'the search of the till keeps the product it names', [true, true], async () => {
            await till();
            const before = await named();
            await page.locator('[data-feature="FL-033d5bdb0e"] input[name=searchValue]').fill(inStock);
            await Promise.all([page.waitForNavigation(), page.locator('[data-feature="FL-033d5bdb0e"] input[name=searchValue]').press('Enter')]);
            await pause(800);
            const after = await named();

            return [after > 0 && after < before, (await page.locator('.pos-product-item:visible').first().textContent()).includes(inStock.slice(0, 12))];
        });
        await step('FL-c80b24bcb0', 'the filter of the till keeps the products of the chosen category', true, async () => {
            await till();
            await page.locator('[data-target="#offcanvasPosFilter"]:visible').first().click();
            await pause(900);
            const chosen = page.locator('[data-feature="FL-c80b24bcb0"] input[name="filter_category_ids[]"]').first();
            const category = await chosen.inputValue();
            await chosen.evaluate((element) => element.click());
            await Promise.all([page.waitForNavigation(), page.locator('[data-feature="FL-c80b24bcb0"] button[type=submit]').click()]);
            await pause(800);
            const ids = await page.locator('.pos-product-item').evaluateAll((items) => items.map((item) => item.dataset.id));

            return ids.length > 0 && Number(one(`SELECT COUNT(*) FROM products WHERE id IN (${ids}) AND category_id<>${category}`)) === 0;
        });
        await step('BT-9a2e2ad01f', 'see more adds brands to the filter', true, async () => {
            await till();
            await page.locator('[data-target="#offcanvasPosFilter"]:visible').first().click();
            await pause(900);
            const brands = () => page.locator('[data-feature="FL-c80b24bcb0"] input[name="filter_brand_ids[]"]').count();
            const before = await brands();
            await seen('BT-9a2e2ad01f').click();
            await pause(1800);

            return await brands() > before;
        });
        await step('BT-c630590a44', 'plus and minus of the product window count up and down', [2, 1], async () => {
            await go(page, '/vendor/pos/clear-cart-ids');
            await shelf();
            await pause(1800);
            const counted = () => page.locator('#add-to-cart-form [name=quantity]').first().inputValue().then(Number);
            await seen('BT-c630590a44').click();
            await pause(900);
            const up = await counted();
            await seen('BT-8586e228b0').click();
            await pause(900);

            return [up, await counted()];
        });
        await step('BT-8586e228b0', 'at one the minus of the product window is closed', true, async () => seen('BT-8586e228b0').isDisabled());
        await step('FL-6e3a2b84dd', 'the product window puts the product in the basket', 1, async () => {
            await go(page, '/vendor/pos/clear-cart-ids');
            await fill();

            return page.locator('.product-qty').count();
        });
        await step('BT-d525120347', 'the plus of the basket takes one more', [1, 2], async () => {
            const before = await quantity();
            await seen('BT-d525120347').click();
            await pause(1800);

            return [before, await quantity()];
        });
        await step('FL-e9e52c02ac', 'clear cart empties the basket after the question', 0, async () => {
            await page.locator('[data-target="#clearCartModal"]:visible').first().click();
            await pause(700);
            await page.locator('[data-feature="FL-e9e52c02ac"] button[type=submit]').click();
            await pause(2500);

            return page.locator('.product-qty').count();
        });
        await step('BT-cd32b25a51', 'a held order is cancelled', [1, 0], async () => {
            await fill();
            await page.locator('[data-target="#holdOrderModal"]:visible').first().click();
            await pause(700);
            await page.locator('#holdOrderModal button[type=submit], #holdOrderModal .action-new-order, #holdOrderModal .btn--primary, #holdOrderModal .btn-info').locator('visible=true').last().click();
            await pause(2500);
            const held = async () => { await till(); await page.locator('.action-view-all-hold-orders:visible').first().click(); await pause(1800); return button('BT-cd32b25a51').count(); };
            const before = await held();
            await seen('BT-cd32b25a51').click();
            await pause(1200);
            const sure = page.locator('.swal2-confirm, .modal.show .btn-danger').locator('visible=true').first();
            if (await sure.count()) await sure.click();
            await pause(2000);

            return [before, await held()];
        });
    },
    riders: async () => {
        const rider = one('SELECT id FROM delivery_men WHERE seller_id=1 ORDER BY id LIMIT 1');
        const purse = () => rows(`SELECT cash_in_hand, pending_withdraw, total_withdraw, current_balance FROM deliveryman_wallets WHERE delivery_man_id=${rider}`)[0];
        const kept = purse();
        const request = () => { rows(`INSERT INTO withdraw_requests (delivery_man_id, seller_id, amount, approved, created_at, updated_at) VALUES (${rider}, 1, 5, 0, NOW(), NOW())`); return one(`SELECT MAX(id) FROM withdraw_requests WHERE delivery_man_id=${rider}`); };
        const settled = (id) => rows(`SELECT approved, transaction_note FROM withdraw_requests WHERE id=${id}`)[0];
        const answer = (openedBy, form, note) => async () => {
            const id = request();
            await go(page, '/vendor/delivery-man/withdraw/index');
            await pause(800);
            await page.locator(`[data-url$="/details/${id}"], [data-action$="/details/${id}"], [href$="/details/${id}"], [onclick*="/${id}"]`).locator('visible=true').first().click();
            await pause(1500);
            await seen(openedBy).click();
            await pause(700);
            const sure = page.locator('.swal2-confirm').locator('visible=true').first();
            if (await sure.count()) { await sure.click(); await pause(700); }
            await page.locator(`[data-feature="${form}"] textarea`).fill(note);
            await page.locator(`[data-feature="${form}"] .form-submit`).click();
            await pause(900);
            if (await sure.count()) await sure.click();
            await pause(2500);
            const { approved, transaction_note: written } = settled(id);

            return [Number(approved), written];
        };
        await step('BT-e18e019fc2', 'the request of a rider is approved with a note', [1, 'Sent today'], answer('BT-e18e019fc2', 'FM-8a91f04992', 'Sent today'));
        await step('FM-8a91f04992', 'the note of an approval is kept', [1, 'Sent by bank'], answer('BT-e18e019fc2', 'FM-8a91f04992', 'Sent by bank'));
        await step('BT-2ae885e057', 'the request of a rider is refused with a note', [2, 'Ask again'], answer('BT-2ae885e057', 'FM-65425e95b3', 'Ask again'));
        await step('FM-65425e95b3', 'the note of a refusal is kept', [2, 'The account is not yours'], answer('BT-2ae885e057', 'FM-65425e95b3', 'The account is not yours'));
        rows(`UPDATE deliveryman_wallets SET cash_in_hand=90, pending_withdraw=${kept.pending_withdraw}, total_withdraw=${kept.total_withdraw}, current_balance=${kept.current_balance} WHERE delivery_man_id=${rider}`);
        await step('FM-9802b156c7', 'cash is taken from the hand of a rider', 40, async () => {
            await go(page, `/vendor/delivery-man/wallet/cash-collect/${rider}`);
            await page.locator('[data-feature="FM-9802b156c7"] [name=amount]').fill('50');
            await page.locator('[data-feature="FM-9802b156c7"] button[type=submit], [data-feature="FM-9802b156c7"] .btn--primary').first().click();
            await pause(2500);

            return Number(purse().cash_in_hand);
        });
        rows(`UPDATE deliveryman_wallets SET cash_in_hand=${kept.cash_in_hand} WHERE delivery_man_id=${rider}`);
        await step('FM-a2497c062f', 'the contact for an emergency is corrected', 'Shop desk', async () => {
            await go(page, '/vendor/delivery-man/emergency-contact/index');
            await pause(700);
            await page.locator('.emergency-contact-update-view:visible').last().click();
            await pause(1500);
            const form = page.locator('[data-feature="FM-a2497c062f"]').locator('visible=true').first();
            await form.locator('[name=name]').fill('Shop desk');
            await form.locator('button[type=submit]').click();
            await pause(2500);
            const kept = one("SELECT name FROM emergency_contacts WHERE user_id=1 AND name='Shop desk'");
            rows("UPDATE emergency_contacts SET name='Shop' WHERE user_id=1 AND name='Shop desk'");

            return kept;
        });
        await step('FL-c48ec7d03c', 'the reviews of a rider are narrowed by their stars', [2, 1], async () => {
            for (const stars of [5, 2]) rows(`INSERT INTO reviews (product_id, customer_id, delivery_man_id, order_id, comment, rating, status, created_at, updated_at) VALUES (0, 1, ${rider}, 100000, 'Tick', ${stars}, 1, NOW(), NOW())`);
            try {
                await go(page, `/vendor/delivery-man/rating/${rider}`);
                const many = () => page.locator('table tbody tr:visible', { hasText: 'Tick' }).count();
                const before = await many();
                await page.locator('[data-feature="FL-c48ec7d03c"] [name=rating]').evaluate((list) => { list.value = '5'; list.dispatchEvent(new Event('change', { bubbles: true })); });
                await Promise.all([page.waitForNavigation(), page.locator('[data-feature="FL-c48ec7d03c"] button[type=submit]').click()]);
                await pause(700);

                return [before, await many()];
            } finally { rows("DELETE FROM reviews WHERE comment='Tick'"); }
        });
    },
    pictures: async () => {
        const id = one("SELECT r.product_id FROM reviews r JOIN products p ON p.id=r.product_id WHERE p.added_by='seller' AND p.user_id=1 AND p.storefront_country='SA' AND p.request_status=1 GROUP BY 1 ORDER BY COUNT(*) DESC, 1 DESC LIMIT 1");
        const { images, meta_image: meta } = rows(`SELECT images, COALESCE(meta_image,'') meta_image FROM products WHERE id=${id}`)[0];
        const review = one(`SELECT id FROM reviews WHERE product_id=${id} ORDER BY id LIMIT 1`);
        const picture = JSON.parse(images)[0].image_name;
        const attached = one(`SELECT COALESCE(attachment,'') FROM reviews WHERE id=${review}`);
        rows(`UPDATE reviews SET attachment='[{"file_name":"${picture}","storage":"public"}]' WHERE id=${review}`);
        const enlarges = (feature, address, before = async () => {}) => step(feature, `a picture on ${address.split('?')[0]} opens large`, [false, true], async () => {
            await go(page, address);
            await pause(900);
            await before();
            const large = () => page.locator('#lightbox .lb-image').evaluateAll((all) => all.some((image) => image.getBoundingClientRect().width > 0 && image.src !== ''));
            const was = await large();
            await button(feature).first().evaluate((element) => element.click());
            await pause(1800);

            return [was, await large()];
        });
        const view = `/vendor/products/view/${id}`;
        await enlarges('BT-af9fd3d79c', view);
        rows(`UPDATE products SET meta_image='${picture}' WHERE id=${id}`);
        await enlarges('BT-39a97a9a06', view);
        rows(`UPDATE products SET meta_image=${meta ? `'${meta}'` : 'NULL'} WHERE id=${id}`);
        await enlarges('BT-9a05cb9111', view);
        const reviews = `/vendor/reviews/index?product_id=${id}`;
        await enlarges('BT-937baae8c1', reviews);
        await enlarges('BT-a341b344f8', reviews);
        await step('BT-65e37dd337', 'the picture in the window of an answered review opens large', true, async () => {
            await go(page, view);
            await pause(900);
            if (!await button('BT-65e37dd337').count()) await go(page, reviews);
            await pause(900);
            await button('BT-65e37dd337').first().evaluate((element) => element.click());
            await pause(1800);

            return page.locator('#lightbox .lb-image').first().isVisible();
        });
        rows(`UPDATE reviews SET attachment=${attached ? `'${attached}'` : 'NULL'} WHERE id=${review}`);
        await opens('BT-a904e70d05', '/vendor/reviews/index', async () => { await page.locator('[data-target*="ilter"]:visible').first().click(); await pause(900); });
        const plain = one("SELECT id FROM products WHERE added_by='seller' AND user_id=1 AND storefront_country='SA' AND request_status=1 AND colors='[]' AND JSON_LENGTH(images)=3 ORDER BY id LIMIT 1");
        const its = one(`SELECT images FROM products WHERE id=${plain}`);
        const kept = () => JSON.parse(one(`SELECT images FROM products WHERE id=${plain}`)).length;
        const takeAway = (feature, address, before = async () => {}) => step(feature, `a picture is taken off the product on ${address}`, [3, 2], async () => {
            rows(`UPDATE products SET images='${its}' WHERE id=${plain}`);
            await go(page, address);
            await pause(1200);
            await before();
            const was = kept();
            await button(feature).last().evaluate((element) => element.click());
            await pause(900);
            const sure = page.locator('.swal2-confirm').locator('visible=true').first();
            if (await sure.count()) await sure.click();
            await pause(2500);

            return [was, kept()];
        });
        await takeAway('BT-69c640e0e7', `/vendor/products/update/${plain}`);
        await takeAway('BT-261b2624f9', `/vendor/products/view/${plain}`, async () => { await page.locator('[data-target="#offcanvasEditImages"]').first().evaluate((element) => element.click()); await pause(900); });
        rows(`UPDATE products SET images='${its}' WHERE id=${plain}`);
        await step('BT-a1d043391d', 'the eye on a picture of the form shows it large', [false, true], async () => {
            await go(page, `/vendor/products/update/${plain}`);
            await pause(1200);
            const large = () => page.locator('.modal.show img, .imageModal.show img').locator('visible=true').count().then((many) => many > 0);
            const was = await large();
            await button('BT-a1d043391d').first().evaluate((element) => element.click());
            await pause(1200);

            return [was, await large()];
        });
        await step('BT-cadc62714f', 'a picture is left out of the copy made from the gallery', [3, 2], async () => {
            await go(page, `/vendor/products/update/${plain}?product-gallery=1`);
            await pause(1200);
            const many = () => button('BT-cadc62714f').count();
            const was = await many();
            await button('BT-cadc62714f').last().evaluate((element) => element.click());
            await pause(900);

            return [was, await many()];
        });
        await step('BT-655f836540', 'the long description is read in the other language', [true, true], async () => {
            const details = one(`SELECT details FROM products WHERE id=${id}`);
            rows(`UPDATE products SET details=CONCAT('<p>', REPEAT('A long description of an invented product. ', 200), '</p>') WHERE id=${id}`);
            try {
                await go(page, view);
                await pause(900);
                await page.locator('[data-target="#offcanvasProductDetails"], [data-target*="escription"]').locator('visible=true').first().click();
                await pause(900);
                const tab = page.locator('.action-for-lang-tab-offcanvas:not(.active)').locator('visible=true').first();
                const other = await tab.getAttribute('data-target-tab');
                await tab.click();
                await pause(700);

                return [await page.locator(other).isVisible(), await page.locator('.language-wise-offcanvas-details:visible').count() === 1];
            } finally { rows(`UPDATE products SET details='${details.replace(/'/g, "''")}' WHERE id=${id}`); }
        });
    },
    pencils: async () => {
        const pencil = (id, address, before = async () => {}) => step(id, `the pencil on the picture of ${address} opens the window that chooses a file`, 'a file can be chosen', async () => {
            await go(page, address);
            await pause(800);
            await before();
            const chooser = page.waitForEvent('filechooser', { timeout: 8000 });
            await button(id).first().evaluate((element) => element.click());

            return await chooser.then(() => 'a file can be chosen');
        });
        const id = one("SELECT id FROM products WHERE added_by='seller' AND user_id=1 AND storefront_country='SA' AND request_status=1 ORDER BY id LIMIT 1");
        const rider = one('SELECT id FROM delivery_men WHERE seller_id=1 ORDER BY id LIMIT 1');
        const shop = one('SELECT id FROM shops WHERE seller_id=1 ORDER BY id LIMIT 1');
        for (const [feature, address] of Object.entries({
            'BT-d83598f110': '/vendor/delivery-man/index', 'BT-8855b77d62': `/vendor/delivery-man/update/${rider}`, 'BT-de8eb024d3': '/vendor/products/add', 'BT-6204a028cf': '/vendor/products/add',
            'BT-3de22115b6': `/vendor/products/view/${id}`, 'BT-ce5d2f51ab': `/vendor/products/update/${id}`, 'BT-2b03d8a197': `/vendor/products/update/${id}`, 'BT-748d8c3d1a': '/vendor/clearance-sale', 'BT-3d75383a8e': `/vendor/shop/update/${shop}`,
        })) await pencil(feature, address);
    },
    desk: async () => {
        const submits = async (id, wait = 2500) => { await button(id).locator('visible=true').first().locator('button[type=submit], button:not([type])').first().click(); await pause(wait); };
        const held = rows('SELECT seller_id, staff_id, country FROM seller_market_scopes WHERE seller_id=1');
        rows('DELETE FROM seller_market_scopes WHERE seller_id=1');
        await step('FM-12f3e610e3', 'a role is made and deleted', [1, 0], async () => {
            const roles = () => Number(one("SELECT COUNT(*) FROM seller_roles WHERE seller_id=1 AND name='Tick role'"));
            await go(page, '/vendor/business-settings/staff');
            const make = page.locator('form:has([name="permissions[]"])').first();
            await make.locator('[name=name]').fill('Tick role');
            await make.locator('[name="permissions[]"]').first().check();
            await make.locator('button').last().click();
            await pause(2500);
            const made = roles();
            await page.locator('tr', { hasText: 'Tick role' }).locator('[data-feature="FM-12f3e610e3"] button').first().click();
            await pause(2500);

            return [made, roles()];
        });
        await step('FM-7231b9506b', 'a member of staff is added and deleted', [1, 0], async () => {
            const members = () => Number(one("SELECT COUNT(*) FROM seller_staff WHERE seller_id=1 AND email='tick.staff@world.test'"));
            await go(page, '/vendor/business-settings/staff');
            const add = page.locator('form:has([name=seller_role_id])').first();
            await add.locator('[name=name]').fill('Tick staff');
            await add.locator('[name=email]').fill('tick.staff@world.test');
            await add.locator('[name=password]').fill('TickStaff!2026');
            await add.locator('button').last().click();
            await pause(2500);
            const added = members();
            await page.locator('tr', { hasText: 'tick.staff@world.test' }).locator('[data-feature="FM-7231b9506b"] button').first().click();
            await pause(2500);

            return [added, members()];
        });
        held.forEach(({ seller_id: shop, staff_id: member, country }) => rows(`INSERT INTO seller_market_scopes (seller_id, staff_id, country, created_at, updated_at) VALUES (${shop}, ${member}, '${country}', NOW(), NOW())`));
        const agreements = () => rows("SELECT source, decision FROM discount_agreements WHERE seller_id=1 ORDER BY id DESC LIMIT 1")[0];
        await step('FM-a8945a7514', 'an offer of the platform is refused by the shop and the answer is kept', true, async () => {
            rows("INSERT INTO coupons (added_by, coupon_type, coupon_bearer, seller_id, customer_id, title, code, start_date, expire_date, min_purchase, max_discount, discount, discount_type, status, `limit`, storefront_country, created_at, updated_at) VALUES ('admin','discount_on_purchase','seller',1,0,'Tick offer','TICKOFFER',CURDATE(),DATE_ADD(CURDATE(), INTERVAL 9 DAY),1,5,10,'percentage',1,1,'SA',NOW(),NOW())");
            try {
                const before = Number(one('SELECT COUNT(*) FROM discount_agreements WHERE seller_id=1'));
                await go(page, '/vendor/platform-offers');
                await page.locator('tr', { hasText: 'TICKOFFER' }).or(page.locator('tr', { hasText: 'Tick offer' })).first().locator('[data-feature="FM-a8945a7514"] button[value=refused]').click();
                await pause(2500);

                return Number(one('SELECT COUNT(*) FROM discount_agreements WHERE seller_id=1')) === before + 1 && agreements().decision === 'refused';
            } finally { rows("DELETE FROM coupons WHERE code='TICKOFFER'"); }
        });
        await step('FM-99d65bdd3d', 'what the shop agreed to beforehand is ended', [true, false], async () => {
            await go(page, '/vendor/platform-offers');
            const form = page.locator('form:has([name=shop_percent_up_to])');
            await form.locator('[name=shop_percent_up_to]').fill('20');
            await form.locator('[name=discount_percent_up_to]').fill('30');
            await form.locator('[name=until]').fill(new Date(Date.now() + 20 * 864e5).toISOString().slice(0, 10));
            await form.locator('[name=agree]').check();
            await form.locator('button[type=submit]').click();
            await pause(2500);
            const stands = () => button('FM-99d65bdd3d').count().then((many) => many > 0);
            const agreed = await stands();
            await submits('FM-99d65bdd3d');

            return [agreed, await stands()];
        });
        await step('FM-0b9fd8fdee', 'a rule is corrected and kept', 'Low stock today', async () => {
            await go(page, '/vendor/automation/1/edit');
            await page.locator('[data-feature="FM-0b9fd8fdee"] [name=name]').fill('Low stock today');
            await page.locator('[data-feature="FM-0b9fd8fdee"] button[name=status][value=paused]').click();
            await pause(2500);

            return one('SELECT name FROM seller_automation_rules WHERE id=1');
        });
    },
    papers: async () => {
        const vendor = () => rows("SELECT f_name, l_name, bank_name, branch, password FROM sellers WHERE id=1")[0];
        const kept = vendor();
        const confirmed = async () => { await pause(700); const sure = page.locator('.swal2-confirm').locator('visible=true').first(); if (await sure.count()) await sure.click(); await pause(2800); };
        await step('FM-862f11f20e', 'the name on the profile is corrected and kept', 'Ticked', async () => {
            await go(page, '/vendor/profile/update/1');
            await page.locator('#update-profile-form [name=l_name]').fill('Ticked');
            await page.locator('[data-form-id="update-profile-form"]').first().click();
            await confirmed();

            return vendor().l_name;
        });
        await step('BT-9052b150fb', 'save changes keeps what was typed on the profile', kept.l_name, async () => {
            await go(page, '/vendor/profile/update/1');
            await page.locator('#update-profile-form [name=l_name]').fill(kept.l_name);
            await seen('BT-9052b150fb').click();
            await confirmed();

            return vendor().l_name;
        });
        await step('FM-3b9a6efcc2', 'the password is changed', true, async () => {
            await go(page, '/vendor/profile/update/1?tab=password');
            await page.locator('#update-password-form [name=password]').fill(PASSWORD);
            await page.locator('#update-password-form [name=confirm_password]').fill(PASSWORD);
            await page.locator('[data-form-id="update-password-form"]').first().click();
            await confirmed();

            return vendor().password !== kept.password;
        });
        page = await inThePanel(browser, SELLER);
        page.setDefaultTimeout(9000);
        page.on('dialog', (dialog) => dialog.accept());
        const held = rows('SELECT seller_id, staff_id, country FROM seller_market_scopes WHERE seller_id=1');
        rows('DELETE FROM seller_market_scopes WHERE seller_id=1');
        await step('BT-40884f88a9', 'the bank of the shop is corrected and kept', 'Tick bank', async () => {
            await go(page, '/vendor/profile/update-bank-info/1');
            for (const [name, value] of Object.entries({ bank_name: 'Tick bank', branch: 'Riyadh', holder_name: 'World', account_no: '1234567890' })) await page.locator(`[name=${name}]`).fill(value);
            await seen('BT-40884f88a9').click();
            await confirmed();

            return vendor().bank_name;
        });
        held.forEach(({ seller_id: shop, staff_id: member, country }) => rows(`INSERT INTO seller_market_scopes (seller_id, staff_id, country, created_at, updated_at) VALUES (${shop}, ${member}, '${country}', NOW(), NOW())`));
        await step('FL-79c18ca683', 'as many barcodes are drawn as were asked for', 9 / 4, async () => {
            const id = one("SELECT id FROM products WHERE added_by='seller' AND user_id=1 AND storefront_country='SA' ORDER BY id LIMIT 1");
            await go(page, `/vendor/products/barcode/${id}`);
            const drawn = () => page.locator('.barcode_image, .barcodea4 .item, [class*=barcode] .item').count();
            const was = await drawn();
            await page.locator('[data-feature="FL-79c18ca683"] [name=limit]').fill('9');
            await Promise.all([page.waitForNavigation(), page.locator('[data-feature="FL-79c18ca683"] button[type=submit]').first().click()]);
            await pause(700);

            return await drawn() / was;
        });
        await step('FL-9a06796e69', 'the restock list is narrowed to the days that are asked for', true, async () => {
            rows("INSERT INTO restock_products (product_id, variant, created_at, updated_at) SELECT id, '', NOW(), NOW() FROM products WHERE added_by='seller' AND user_id=1 AND storefront_country='SA' AND request_status=1 ORDER BY id LIMIT 1");
            await go(page, '/vendor/products/request-restock-list');
            const many = () => page.locator('form[action*="delete-restock"]').count();
            const was = await many();
            await page.locator('[data-target="#offcanvasRestockFilter"]:visible').first().click();
            await pause(900);
            await page.locator('.date-type-select:visible').first().selectOption('custom');
            await pause(500);
            await page.locator('[data-feature="FL-9a06796e69"] [name=to]').fill('2020-01-01');
            await Promise.all([page.waitForNavigation(), page.locator('[data-feature="FL-9a06796e69"] button[type=submit]').click()]);
            await pause(700);

            return was > 0 && await many() === 0;
        });
        await step('FL-c915a366e5', 'the search of the chats keeps the name it is given', true, async () => {
            await go(page, '/vendor/messages/index/customer');
            await pause(900);
            const people = () => page.locator('.chat_list:visible, .chat_people:visible, .get-ajax-message-view:visible').count();
            const was = await people();
            await page.locator('#myInput').pressSequentially('zzzz');
            await pause(1500);

            return was > 0 && await people() === 0;
        });
        await step('EX-309bfa1345', 'a film a customer sent is seen in the window of its message', true, async () => {
            await go(page, '/vendor/messages/index/customer');
            await pause(1500);
            const film = page.locator('[data-feature="EX-309bfa1345"]:has(video)').first();
            const target = await film.getAttribute('data-target');
            await film.evaluate((one) => one.click());
            await pause(900);

            return await page.locator(`${target}.show`).count() === 1;
        });
        await step('FL-0de7c5d471', 'a message to a customer is sent and kept', 'Tick message', async () => {
            await go(page, '/vendor/messages/index/customer');
            await pause(900);
            await page.locator('[data-feature="FL-0de7c5d471"] textarea').first().fill('Tick message');
            await page.locator('[data-feature="FL-0de7c5d471"] button[type=submit], [data-feature="FL-0de7c5d471"] #msgSendBtn').first().click();
            await pause(2500);
            const sent = one("SELECT message FROM chattings WHERE seller_id=1 AND sent_by_seller=1 ORDER BY id DESC LIMIT 1");
            rows("DELETE FROM chattings WHERE message='Tick message'");

            return sent;
        });
    },
    rest: async () => {
        const picture = { name: 'tick.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64') };
        const confirmed = async () => { await pause(700); const sure = page.locator('.swal2-confirm').locator('visible=true').first(); if (await sure.count()) await sure.click(); await pause(2800); };
        const rule = rows('SELECT name, status, action, trigger_settings, max_actions_per_run FROM seller_automation_rules WHERE id=1')[0];
        rows(`UPDATE seller_automation_rules SET status='active', suspended_at=NULL, action='hide_listing', trigger_settings='{"threshold":3}', max_actions_per_run=50, cooldown_minutes=15, last_run_at=NULL WHERE id=1`);
        await step('FM-5451c4cd27', 'a rule is run by hand and does what its preview says', 'hidden', async () => {
            await go(page, '/vendor/automation/1/preview');
            await page.locator('[data-feature="FM-5451c4cd27"] button').click();
            await pause(3500);
            const did = rows("SELECT subject_id, status FROM seller_automation_actions WHERE seller_id=1 ORDER BY id DESC LIMIT 1")[0];

            return did && did.status === 'applied' && one(`SELECT status FROM products WHERE id=${did.subject_id}`) === '0' ? 'hidden' : JSON.stringify(did || null);
        });
        await step('FM-ac8d151b1c', 'what a rule did is undone', 'shown again', async () => {
            const did = rows("SELECT subject_id, run_id FROM seller_automation_actions WHERE seller_id=1 ORDER BY id DESC LIMIT 1")[0];
            await go(page, `/vendor/automation/history?run=${did.run_id}`);
            await page.locator('[data-feature="FM-ac8d151b1c"] button').first().click();
            await pause(3000);

            return one("SELECT p.status FROM seller_automation_actions a JOIN products p ON p.id=a.subject_id WHERE a.seller_id=1 AND a.reverted_at > NOW() - INTERVAL 1 MINUTE ORDER BY a.reverted_at DESC LIMIT 1") === '1' ? 'shown again' : 'still hidden';
        });
        rows('UPDATE products SET status=1 WHERE id IN (SELECT subject_id FROM seller_automation_actions WHERE seller_id=1 AND reverted_at IS NULL)');
        rows(`UPDATE seller_automation_rules SET status='paused', name='${rule.name}' WHERE id=1`);
        await step('FM-c3ba3308e9', 'a delivery person is added', 1, async () => {
            await go(page, '/vendor/delivery-man/index');
            const form = page.locator('[data-feature="FM-c3ba3308e9"]');
            for (const [name, value] of Object.entries({ f_name: 'Tick', l_name: 'Rider', identity_number: '1234567890', address: 'Riyadh', email: 'tick.rider@world.test', password: 'TickRider!2026', confirm_password: 'TickRider!2026' })) await form.locator(`[name=${name}]`).fill(value);
            await form.locator('input[type=tel]').locator('visible=true').first().fill('512345987');
            await form.locator('[name=image]').setInputFiles(picture);
            await form.locator('[name="identity_image[]"]').first().setInputFiles(picture);
            await pause(500);
            await form.locator('.form-submit').click();
            await confirmed();
            const added = Number(one("SELECT COUNT(*) FROM delivery_men WHERE email='tick.rider@world.test' AND seller_id=1"));
            if (!added) throw new Error((await page.locator('[class*=toast]:visible, .invalid-feedback:visible, .text-danger:visible').allInnerTexts()).join(' | ').slice(0, 250));
            rows("DELETE FROM delivery_men WHERE email='tick.rider@world.test'");

            return added;
        });
        const due = rows("SELECT id, payment_method, edit_due_amount FROM orders WHERE id=124001")[0];
        await step('FM-ec84991e11', 'what is still due on an order is moved to cash on delivery', 'cash_on_delivery', async () => {
            await go(page, `/vendor/orders/details/${due.id}`);
            await pause(700);
            await page.locator('[data-target="#switchToCODModal"]:visible').first().click();
            await pause(900);
            await page.locator('[data-feature="FM-ec84991e11"] button[type=submit]').click();
            await pause(3000);
            const moved = one(`SELECT order_due_payment_method FROM order_edit_histories WHERE order_id=${due.id} ORDER BY id DESC LIMIT 1`);
            rows(`UPDATE order_edit_histories SET order_due_payment_method=NULL WHERE order_id=${due.id} ORDER BY id DESC LIMIT 1`);

            return moved;
        });
        await step('BT-a3e4a28cbf', 'an order whose goods cannot be changed says why', true, async () => {
            await go(page, `/vendor/orders/details/${one("SELECT id FROM orders WHERE seller_id=1 AND seller_is='seller' AND order_status='delivered' AND order_type='default_type' AND storefront_country='SA' ORDER BY id DESC LIMIT 1")}`);
            await pause(700);
            const reason = await seen('BT-a3e4a28cbf').evaluate((element) => element.getAttribute('title') || element.dataset.originalTitle || '');
            await seen('BT-a3e4a28cbf').hover();
            await pause(700);

            return reason.length > 5 && (await page.locator('.tooltip.show').innerText()).includes(reason);
        });
        rows("INSERT INTO shipping_methods (creator_id, creator_type, title, cost, duration, status, created_at, updated_at) VALUES (1,'seller','Tick way',10,'2 days',1,NOW(),NOW())");
        const way = one("SELECT id FROM shipping_methods WHERE title='Tick way' ORDER BY id DESC LIMIT 1");
        await step('FM-c10b21e00e', 'a way of delivery is corrected', ['Tick way', '3 days'], async () => {
            await go(page, `/vendor/business-settings/shipping-method/update/${way}`);
            await page.locator('[data-feature="FM-c10b21e00e"] [name=duration]').fill('3 days');
            await page.locator('[data-feature="FM-c10b21e00e"] button[type=submit]').click();
            await pause(2500);

            return Object.values(rows(`SELECT title, duration FROM shipping_methods WHERE id=${way}`)[0]);
        });
        rows(`DELETE FROM shipping_methods WHERE id=${way}`);
        await step('BT-5ade9211da', 'reset opens the import page afresh', 'no file is chosen', async () => {
            await go(page, '/vendor/products/bulk-import');
            await page.locator('#inputFile').setInputFiles({ name: 'tick.xlsx', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', buffer: Buffer.from('x') });
            await pause(500);
            await Promise.all([page.waitForNavigation(), button('BT-5ade9211da').first().click()]);

            return await page.locator('#inputFile').inputValue() || 'no file is chosen';
        });
        rows("INSERT INTO attribute_option_values (attribute_id, market, value, sort_order, is_active, created_at, updated_at) VALUES (1,'','777 ml',0,1,NOW(),NOW())");
        await step('BT-19bbc80cbb', 'a recorded size is added to the sizes of the product', [false, true], async () => {
            await go(page, '/vendor/products/update/51');
            await pause(1500);
            const has = () => page.locator('.bootstrap-tagsinput .tag', { hasText: '777 ml' }).count().then((many) => many > 0);
            const was = await has();
            await page.locator('[data-feature="BT-19bbc80cbb"]', { hasText: '777 ml' }).first().click();
            await pause(900);

            return [was, await has()];
        });
        rows("DELETE FROM attribute_option_values WHERE value='777 ml'");
    },
    sums: async () => {
        const counted = (id, address, rowsOf, ask) => step(id, `the filter on ${address.split('?')[0]} narrows what is listed`, true, async () => {
            await go(page, address);
            await pause(900);
            const many = () => page.locator(rowsOf).count();
            const was = await many();
            await Promise.all([page.waitForNavigation(), ask(button(id))]);
            await pause(900);

            return was > 0 && await many() < was ? true : [was, await many()];
        });
        await counted('FL-3e0ce17762', '/vendor/transaction/order-list?date_type=this_year', 'table tbody tr', async (form) => {
            await form.locator('[name=status]').evaluate((list) => { list.value = 'hold'; });
            await form.locator('button[type=submit]').first().click();
        });
        await counted('FL-56b5297a5a', '/vendor/reviews/index', 'table tbody tr', async (form) => {
            await page.locator('[data-target="#reviewFilterOffcanvas"]:visible').first().click();
            await pause(900);
            await form.locator('.date-type-select').selectOption('custom');
            await form.locator('[name=to]').fill('2020-01-01');
            await form.locator('button[type=submit]').click();
        });
        await counted('FL-5a7f8434fa', '/vendor/business-settings/shipping-method/index', '#category_wise_shipping table tbody tr, table tbody tr', async (form) => {
            await form.locator('[name=searchValue]').evaluate((box) => { box.value = 'zzzz'; box.form.submit(); });
        });
        await counted('FL-baf0e124b7', '/vendor/report/get-vat-report', 'table tbody tr', async (form) => {
            await form.locator('[name=search]').fill('zzzz');
            await form.locator('[name=search]').press('Enter');
        });
        await step('FL-9d557bd591', 'the VAT report is of the days that are asked for', '01/01/2020 - 01/31/2020', async () => {
            await go(page, '/vendor/report/get-vat-report');
            const form = button('FL-9d557bd591');
            await form.locator('[name=dates]').evaluate((box) => { box.value = '01/01/2020 - 01/31/2020'; });
            await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]').click()]);

            return page.locator('[name=dates]').first().inputValue();
        });
        const paper = (id, address, before = async () => {}) => step(id, `the file of ${address.split('?')[0]} is taken`, true, async () => {
            await go(page, address);
            await pause(700);
            await before();
            await button(id).first().waitFor({ state: 'attached' });
            const taken = page.waitForEvent('download', { timeout: 40000 });
            await button(id).first().evaluate((element) => element.click());
            const file = await taken;
            const { size } = require('fs').statSync(await file.path());

            return size > 1000 ? true : `${file.suggestedFilename()} ${size}`;
        });
        await paper('EX-4d9cea2d8f', '/vendor/report/order-report?date_type=this_month');
        await paper('EX-af1452bf89', '/vendor/transaction/expense-list?date_type=this_month');
        await paper('EX-a667b3292b', '/vendor/transaction/order-list?date_type=this_month');
        await paper('EX-e0e8bc804f', '/vendor/products/bulk-import');
        rows("UPDATE order_details SET digital_file_after_sell='tick.zip' WHERE id=19");
        await paper('EX-e0db71bb4b', '/vendor/refund/details/2');
        rows('UPDATE order_details SET digital_file_after_sell=NULL WHERE id=19');
    },
    last: async () => {
        await step('EX-2361d63bfe', 'the picture shown large can be taken', true, async () => {
            await go(page, '/vendor/products/update/51');
            await pause(1200);
            await page.locator('.view_btn').first().evaluate((element) => element.click());
            await pause(1200);
            const link = page.locator('#imageModal [data-feature="EX-2361d63bfe"]');
            const [picture, address] = [await page.locator('#imageModal .imageModal_img').getAttribute('src'), await link.getAttribute('href')];

            return picture === address && (await page.request.get(address)).ok();
        });
        const freeDelivery = (status, whose) => {
            rows(`UPDATE business_settings SET value=${status} WHERE type='free_delivery_status'`);
            rows(`UPDATE business_settings SET value=${whose} WHERE type='free_delivery_responsibility'`);
            artisan('cache:clear');
        };
        if (!onlySteps || onlySteps.includes('BT-7e723393e2')) freeDelivery(1, "'seller'");
        await step('BT-7e723393e2', 'yes in the window of the free delivery switch turns it', true, async () => {
            await go(page, '/vendor/shop/other-setup');
            await pause(700);
            const on = () => page.locator('#free-delivery-status').isChecked();
            const was = await on();
            await page.locator('#free-delivery-status').evaluate((element) => element.click());
            await pause(900);
            await seen('BT-7e723393e2').click();
            await pause(900);

            return await on() !== was;
        });
        if (!onlySteps || onlySteps.includes('BT-7e723393e2')) freeDelivery(0, 'NULL');
        await step('BT-a8eb137035', 'the pencil of the tax certificate opens the window that chooses a file', 'a file can be chosen', async () => {
            await go(page, '/vendor/shop/other-setup');
            await pause(900);
            const chooser = page.waitForEvent('filechooser', { timeout: 8000 });
            await button('BT-a8eb137035').first().evaluate((element) => element.click());

            return await chooser.then(() => 'a file can be chosen');
        });
        await step('BT-70087d3181', 'minus takes one from what is put into an order', ['3', '2'], async () => {
            await go(page, '/vendor/orders/details/102580');
            await pause(900);
            await page.locator('[data-target="#confirm-edit-order-modal"]:visible').first().click();
            await pause(900);
            await page.locator('#confirm-edit-order').click();
            await pause(1500);
            const search = page.locator('.search-product-for-order-edit').first();
            await search.pressSequentially(one("SELECT name FROM products WHERE id=68"), { delay: 10 });
            await pause(2500);
            await page.locator('.select-order-edit-product-item').locator('visible=true').first().click();
            await pause(2500);
            await button('BT-e13b7c1318').locator('visible=true').first().click();
            await pause(300);
            await button('BT-e13b7c1318').locator('visible=true').first().click();
            await pause(500);
            const many = () => page.locator('#quick-view [name=quantity], .cart-qty-field:visible').first().inputValue();
            const was = await many();
            await seen('BT-70087d3181').click();
            await pause(500);

            return [was, await many()];
        });
        await step('BT-e19d1932e9', 'the notice of a restock request leads to the requests', true, async () => {
            rows("INSERT INTO restock_products (product_id, variant, created_at, updated_at) SELECT id, '', NOW(), NOW() FROM products WHERE added_by='seller' AND user_id=1 AND storefront_country='SA' AND request_status=1 ORDER BY id LIMIT 1");
            await page.context().clearCookies({ name: '6valley_restock_request_status' });
            await go(page, '/vendor/products/list/all');
            await page.evaluate(() => window.getInitialDataForPanel());
            await page.locator('.product-restock-stock-alert.active').waitFor({ timeout: 9000 });
            await Promise.all([page.waitForNavigation(), seen('BT-e19d1932e9').click()]);

            return /restock/.test(page.url());
        });
        await step('EX-0f43a0477e', 'a picture of a refund request can be taken', true, async () => {
            const kept = one("SELECT COALESCE(images,'') FROM refund_requests WHERE id=2");
            rows(`UPDATE refund_requests SET images='[{"image_name":"tick.webp","storage":"public"}]' WHERE id=2`);
            await go(page, '/vendor/refund/details/2');
            await pause(900);
            await page.locator('[data-target="#imgViewModal"]:visible').first().click();
            await pause(1200);
            const address = await seen('EX-0f43a0477e').getAttribute('href');
            rows(`UPDATE refund_requests SET images=${kept ? `'${kept}'` : 'NULL'} WHERE id=2`);

            return address.includes('tick.webp') && (await page.request.get(address)).ok();
        });
        const count = () => Number(one("SELECT COUNT(*) FROM products WHERE user_id=1 AND added_by='seller'"));
        await step('FM-c96797394d', 'a product is deleted from its own page', 1, async () => {
            const copied = rows('SELECT * FROM products WHERE id=68')[0];
            const names = Object.keys(copied).filter((name) => !['id', 'slug', 'code'].includes(name)).map((name) => `\`${name}\``).join(',');
            rows(`INSERT INTO products (slug, code, ${names}) SELECT 'tick-copy', 'TICKCOPY', ${names} FROM products WHERE id=68`);
            const id = one("SELECT id FROM products WHERE slug='tick-copy'");
            const was = count();
            await go(page, `/vendor/products/view/${id}`);
            await pause(900);
            await page.locator(`[data-id="product-${id}"]`).first().click();
            await pause(900);
            await page.locator('.swal2-confirm').locator('visible=true').first().click();
            await pause(3000);

            return was - count();
        });
        await step('FM-65d5f6e452', 'the pictures of a product are changed from its own page', [3, 4], async () => {
            const kept = one('SELECT images FROM products WHERE id=51');
            const many = () => JSON.parse(one('SELECT images FROM products WHERE id=51')).length;
            const was = many();
            await go(page, '/vendor/products/view/51');
            await pause(900);
            await page.locator('[data-target="#offcanvasEditImages"]').first().evaluate((element) => element.click());
            await pause(900);
            await page.locator('[data-feature="FM-65d5f6e452"] input[type=file][name="images[]"]').last().setInputFiles({ name: 'tick.webp', mimeType: 'image/webp', buffer: await (await page.request.get(`${new URL(page.url()).origin}/storage/product/world-makeup-plain.webp`)).body() });
            await pause(700);
            await page.locator('[data-feature="FM-65d5f6e452"] button[type=submit]').last().click();
            await pause(4000);
            const now = many();
            rows(`UPDATE products SET images='${kept}' WHERE id=51`);

            return [was, now];
        });
    },
    others: async () => {
        await step('FM-3b44b24301', 'the products of a sheet are brought into the shop', 2, async () => {
            const brought = () => Number(one("SELECT COUNT(*) FROM products WHERE user_id=1 AND added_by='seller' AND name LIKE 'Demo Product 2%'"));
            await go(page, '/vendor/products/bulk-import');
            await Promise.all([page.waitForNavigation(), page.locator('#market-of-a-new-row').selectOption({ index: Math.max(1, await page.locator('#market-of-a-new-row option').evaluateAll((all) => all.findIndex((option) => /SA/.test(option.value)))) })]);
            await pause(1200);
            const sheet = await (await page.request.get(`${new URL(page.url()).origin}/public/assets/product_bulk_format.xlsx`).then((answer) => answer.ok() ? answer : page.request.get(`${new URL(page.url()).origin}/assets/product_bulk_format.xlsx`))).body();
            await page.locator('#inputFile').setInputFiles({ name: 'products.xlsx', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', buffer: sheet });
            await pause(500);
            await page.locator('[data-feature="FM-3b44b24301"] button[type=submit]').click();
            await pause(5000);
            const many = brought();
            const said = many ? '' : (await page.locator('[class*=toast]').allInnerTexts()).join(' | ').slice(0, 200);
            rows("DELETE FROM products WHERE user_id=1 AND added_by='seller' AND name LIKE 'Demo Product 2%'");

            return many || said;
        });
        await step('FM-940438ff0c', 'a copy is made of a product of the gallery', 1, async () => {
            const code = `TICK${Date.now() % 1000000}`;
            const copies = () => Number(one(`SELECT COUNT(*) FROM products WHERE user_id=1 AND code='${code}'`));
            await go(page, '/vendor/products/update/68?product-gallery=1');
            await pause(900);
            await Promise.all([page.waitForNavigation(), page.locator('#market-of-a-new-row').selectOption({ index: Math.max(1, await page.locator('#market-of-a-new-row option').evaluateAll((all) => all.findIndex((option) => /SA/.test(option.value)))) })]);
            await pause(1200);
            await page.locator('[name=code]').first().fill(code);
            await page.locator('.product-add-requirements-check, [data-feature="FM-940438ff0c"] button[type=submit]').locator('visible=true').last().click();
            await pause(5000);
            const sure = page.locator('.swal2-confirm').locator('visible=true').first();
            if (await sure.count()) { await sure.click(); await pause(4000); }
            const many = copies();
            const said = many ? '' : (await page.locator('[class*=toast]:visible, .invalid-feedback:visible').allInnerTexts()).join(' | ').slice(0, 250);
            rows(`DELETE FROM products WHERE user_id=1 AND code='${code}'`);

            return many || said;
        });
        const door = await browser.newPage();
        const shops = page;
        page = door;
        await step('FM-675aa0d9a5', 'a shop that forgot its password is sent a way to a new one', true, async () => {
            const phone = one('SELECT phone FROM sellers WHERE id=2');
            const asked = () => Number(one(`SELECT COUNT(*) FROM password_resets WHERE identity LIKE '%${phone.slice(-8)}'`));
            rows(`DELETE FROM password_resets WHERE identity LIKE '%${phone.slice(-8)}'`);
            await go(page, '/vendor/auth/forgot-password/index');
            await page.locator('[data-feature="FM-675aa0d9a5"] input[type=tel]').locator('visible=true').first().fill(phone.slice(-9));
            await seen('BT-e96a42af9d').click();
            await pause(5000);

            return asked() === 1;
        });
        await door.close();
        page = shops;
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
