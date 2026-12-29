// The shortcuts the help of the till lists, pressed on a keyboard in both panels: each has to do what its line says.
//
//   node tests/Browser/validation/f2-the-keys-of-the-till.js [--record] [--only=admin,vendor]
const { launch, signIn, go, rows, judge } = require('./lib');
const { inThePanel } = require('./panels');

const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults, count } = judge('f2-the-keys-of-the-till', { market: 'SA', role: 'employee' });

(async () => {
    const browser = await launch();
    for (const [panel, person, address] of [['admin', 'owner', '/admin/pos'], ['vendor', 'seller1.sa@world.test', '/vendor/pos']]) {
        if (only && !only.includes(panel)) continue;
        const page = panel === 'admin' ? await signIn(browser, person) : await inThePanel(browser, person);
        page.setDefaultTimeout(9000);
        const pause = (time) => page.waitForTimeout(time);
        const isShown = (selector) => page.locator(selector).locator('visible=true').count().then((many) => many > 0);
        const lines = () => page.locator('.product-qty').count();
        const key = async (letter) => { await page.keyboard.press(`Alt+Key${letter}`); await pause(1200); };
        const step = async (scenario, expected, act) => check(`${panel}: ${scenario}`, [['GET', address]], expected, await act().catch((fault) => `stopped: ${String(fault.message).split('\n')[0].slice(0, 200)}`));
        const put = async () => {
            for (let at = 0; at < 12; at++) {
                await page.locator('.action-select-product').nth(at).click();
                await page.waitForSelector('#quick-view.show .quick-view-modal-add-cart-button');
                await pause(500);
                const canBeSold = await page.locator('#quick-view.show .cart-qty-field-plus').isVisible();
                if (canBeSold) { await page.locator('#quick-view .quick-view-modal-add-cart-button').click(); await pause(1500); }
                if (await isShown('#quick-view')) await page.locator('#quick-view.show .btn-close, #quick-view.show .close, #quick-view.show [data-dismiss], #quick-view.show [data-bs-dismiss]').first().click();
                await pause(500);
                if (canBeSold) return;
            }
        };

        const [{ name }] = rows(`SELECT name FROM products WHERE ${panel === 'admin' ? "added_by='admin'" : "added_by='seller' AND user_id=1"} AND storefront_country='SA' AND status=1 AND request_status=1 AND product_type='physical' AND current_stock>20 ORDER BY id LIMIT 1`);
        const shelf = `${address}?searchValue=${encodeURIComponent(name)}`;
        await go(page, shelf);
        await pause(900);
        await step('Alt K opens the help', true, async () => { await key('K'); return isShown('#short-cut-keys.show'); });
        await page.locator('#short-cut-keys.show [data-bs-dismiss], #short-cut-keys.show [data-dismiss]').first().click();
        await pause(500);
        await step('Alt Q goes to the search box', 'search', async () => { await key('Q'); return page.evaluate(() => document.activeElement.id); });
        await step('Alt A opens the new customer and Alt N sends what stands there', [true, true], async () => {
            await key('A');
            const open = await isShown('[id=submit_new_customer]');
            // Listened for before the key is pressed: a busy page may hear the key first.
            await page.evaluate(() => [...document.querySelectorAll('[id=submit_new_customer]')].filter((one) => one.offsetParent).forEach((one) => one.addEventListener('click', (event) => { event.preventDefault(); window.newCustomerWasSent = true; })));
            await key('N');

            return [open, await page.waitForFunction(() => window.newCustomerWasSent === true, null, { timeout: 3000 }).then(() => true, () => false)];
        });
        await go(page, `${address}/clear-cart-ids`);
        await go(page, shelf);
        await pause(700);
        await put();
        await step('Alt D opens the coupon', true, async () => { await key('D'); return isShown('#add-coupon-discount.show'); });
        await page.locator('#coupon_close').click();
        await pause(500);
        await step('Alt E opens the discount of the till', true, async () => { await key('E'); return isShown('#add-discount.show'); });
        await page.locator('#add-discount.show [data-bs-dismiss], #add-discount.show [data-dismiss]').first().click();
        await pause(500);
        await step('Alt O asks whether the order is placed and Alt Z leaves it', [true, false], async () => {
            await key('O');
            const asked = await isShown('.swal2-confirm');
            await key('Z');

            return [asked, await isShown('.swal2-confirm')];
        });
        await step('Alt R asks whether a new order is begun', true, async () => { await key('R'); const asked = await isShown('.swal2-confirm'); await key('Z'); return asked; });
        for (const letter of ['X', 'C']) {
            await step(`Alt ${letter} asks whether the basket is emptied`, true, async () => { await key(letter); return isShown('#clearCartModal.show'); });
            await page.locator('#clearCartModal.show [data-bs-dismiss], #clearCartModal.show [data-dismiss]').first().click().catch(() => {});
            await pause(500);
        }
        await step('Alt O and Alt S place the order, and Alt B puts its receipt away', [true, true, false], async () => {
            const asksForMoney = page.locator('[name="paid_amount"], .pos-paid-amount-element').locator('visible=true').first();
            if (await asksForMoney.count() && !await asksForMoney.isDisabled()) await asksForMoney.fill('100000').catch(() => {});
            await key('O');
            const asked = await isShown('.swal2-confirm');
            await Promise.all([page.waitForNavigation().catch(() => {}), page.keyboard.press('Alt+KeyS')]);
            const receipt = await page.locator('#print_invoice').waitFor({ state: 'visible', timeout: 9000 }).then(() => true, () => false);
            await key('B');

            return [asked, receipt, await isShown('#print_invoice')];
        });
        await page.context().close();
    }
    await browser.close();
    console.log(`${count()} checks, ${faults().length} faults`);
    process.exit(faults().length ? 1 : 0);
})();
