// The small things of the shop's pages, one by one: what a search finds, what a filter leaves, where an arrow moves a row, what a closed panel was, what a pressed button changed.
//
//   w js e5-shop.js [KW] [--record] [--only=lists,moves]
const { BASE, PASSWORD, launch, visitor, rows, judge } = require('./lib');
const S = require('./shopper');

const market = process.argv.slice(2).find((word) => /^[A-Z]{2}$/.test(word)) || 'KW';
const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults } = judge('e5-shop', { market, device: 'desktop 1440' });
const shop = S.shopOf(market);
const id = (...ids) => ids.map((one) => ['id', one]);
const open = async (page, address) => { await S.open(page, address.startsWith('http') ? address : shop + address); await S.ready(page); };
const textOf = (page, selector) => page.locator(selector).allInnerTexts().then((all) => all.map((one) => one.trim()).filter(Boolean));
const tap = (locator) => locator.first().evaluate((one) => one.click(), null, { timeout: 8000 });
/** Presses it once the page lets it be pressed: while a price is on its way the buttons of a product stand still. */
const ready = async (locator) => { for (let turn = 0; turn < 40 && await locator.first().isDisabled(); turn++) await new Promise((go) => setTimeout(go, 200)); await tap(locator); };
/** Waits until the page the act leads to stands, also where its address is the one of before. */
const sent = async (page, act) => {
    const answered = page.waitForEvent('load', { timeout: 20000 });
    await act();
    await answered;
    await S.ready(page);
};
const number = (query) => Number(Object.values(rows(query)[0])[0]);

const groups = {
    async lists(browser) {
        const page = await visitor(browser);
        const [shopName] = rows(`select name from shops where slug like '%-${market.toLowerCase()}' limit 1`).map((one) => one.name);
        for (const [about, address, field, word, cards, left] of [
            ['FL-05150a7c68', '/brands', 'search', 'Cedar', '.brand_div, a.text-center.text-dark, .__brand-item, main a[href*="/brand/"], .container a[href*="/brand/"]', null],
            ['FL-65dcbfd851', '/categories', 'search', 'العطور', '.brand_div', 'العطور'],
            ['FL-2fda634765', '/vendors', 'shop_name', null, '.lk-shops__one', null],
        ]) {
            await open(page, address);
            const named = async () => [...new Set((await textOf(page, cards)).map((one) => one.split('\n')[0].trim()))];
            const before = await named();
            const asked = word || shopName;
            const input = page.locator(`form[method="GET" i] input[name="${field}"]:visible`).first();
            await input.fill(asked);
            await S.after(page, (url) => url.searchParams.has(field), () => input.press('Enter'));
            const kept = await named();
            check(`${address}: the search leaves what carries the word`, id(about), [true, asked],
                [kept.length > 0 && kept.length < before.length && (!left || kept.join() === left), new URL(page.url()).searchParams.get(field)],
                { note: `${before.length} → ${kept.length}: ${kept.slice(0, 4).join(' / ')}` });
        }
        await open(page, '/');
        const search = page.locator('.search_form input[name="name"], .search_form .search-bar-input').first();
        await search.fill('Aloe');
        await S.after(page, (url) => url.pathname.includes('/products'), () => search.press('Enter'));
        const found = await textOf(page, '.single-product-details');
        check('the search of the header opens the goods that carry the word', id('FL-31060d7f47'), [true, true], [found.length > 0, found.filter((one) => /aloe|الصبار/i.test(one)).length > 0], { note: found.slice(0, 3).join(' / ') });
        await page.context().close();
    },
    async moves(browser) {
        const page = await visitor(browser);
        await open(page, S.shopOf('SA') + '/');
        const rail = page.locator('.tbs-product_slider').first();
        await rail.evaluate((one) => one.scrollIntoView({ block: 'center' }));
        const place = () => rail.evaluate((section) => { const row = document.getElementById(section.querySelector('[data-ml-rail]').dataset.mlRail); return Math.round(Math.abs(row.scrollLeft)); });
        const start = await place();
        await rail.locator('[data-ml-rail][data-dir="1"]').evaluate((button) => button.click());
        await page.waitForTimeout(900);
        const ahead = await place();
        await rail.locator('[data-ml-rail][data-dir="-1"]').evaluate((button) => button.click());
        await page.waitForTimeout(900);
        const back = await place();
        check('the arrows of a row of products move it on and back', id('BT-88db16df5e', 'BT-19896bd962'), [true, true], [ahead > start, back < ahead], { note: `${start} → ${ahead} → ${back}` });

        const hero = page.locator('.tbs-hero_banner').first();
        await hero.evaluate((one) => one.scrollIntoView({ block: 'center' }));
        const slide = () => hero.evaluate((section) => [...section.querySelectorAll('.ml-hero__slide, [class*="hero__slide"]')].findIndex((one) => one.classList.contains('is-active')));
        const pause = page.locator('[data-lk-pause]').first();
        await pause.evaluate((button) => button.click());
        const held = await pause.evaluate((button) => button.closest('.tbs').classList.contains('is-held'));
        await hero.dispatchEvent('mouseenter');
        const first = await slide();
        await hero.locator('[data-ml-slide="next"]').evaluate((button) => button.click());
        const second = await slide();
        await hero.locator('[data-ml-slide="prev"]').evaluate((button) => button.click());
        const third = await slide();
        check('the arrows of the opening banner show the next picture and the one before', id('BT-a0fa386294', 'BT-d91790e2b5'), [true, true], [second !== first, third === first], { note: `${first} → ${second} → ${third}` });
        await page.mouse.move(5, 5);
        const quiet = await slide();
        await page.waitForTimeout(7500);
        const still = await slide();
        await pause.evaluate((button) => button.click());
        const freed = await pause.evaluate((button) => !button.closest('.tbs').classList.contains('is-held'));
        check('the pause holds the pictures and lets them go on', id('BT-ab2f6be4df'), [true, true, true], [held, still === quiet, freed]);

        const tabs = page.locator('.tbs-product_tabs').first();
        await tabs.evaluate((one) => one.scrollIntoView({ block: 'center' }));
        const shown = () => tabs.evaluate((section) => [...section.querySelectorAll('[data-ml-tab-panel]')].filter((one) => one.classList.contains('is-active')).map((one) => one.dataset.mlTabPanel).join());
        const one = await shown();
        await tap(tabs.locator('[data-ml-tab]').nth(1));
        const two = await shown();
        check('a tab of the products shows its own goods', id('BT-c8b5aced1f'), true, one !== two && two.length > 0, { note: `${one} → ${two}` });

        await page.evaluate(() => window.scrollTo(0, 3000));
        await page.waitForTimeout(500);
        await tap(page.locator('.btn-scroll-top'));
        await page.waitForTimeout(1500);
        check('back to the top goes to the top', id('BT-3eb42c1097'), true, await page.evaluate(() => window.scrollY < 50));

        const motion = page.locator('[data-lk-toggle="motion"]');
        const stateOf = () => page.evaluate(() => `${document.documentElement.dataset.motion || document.documentElement.dataset.lkMotion || document.body.dataset.motion || ''}|${document.querySelector('[data-lk-toggle="motion"]').getAttribute('aria-pressed')}`);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await page.reload({ waitUntil: 'load' });
        await S.ready(page);
        const lively = await stateOf();
        await tap(motion);
        const calm = await stateOf();
        await page.reload({ waitUntil: 'load' });
        await S.ready(page);
        const kept = await stateOf();
        check('less movement is switched on, and remembered', id('BT-cabe66d209'), [true, true], [lively !== calm, kept === calm], { note: `${lively} → ${calm} → ${kept}` });
        await page.context().close();
    },
    async product(browser) {
        const page = await visitor(browser);
        const [goods] = rows(`select p.id, p.slug, p.current_stock from products p where p.status = 1 and p.storefront_country = '${market}' and p.current_stock > 5 and p.variation not in ('[]', '') and p.minimum_order_qty = 1 order by p.id limit 1`);
        await open(page, `/product/${goods.slug}`);
        const main = page.locator('form.addToCartDynamicForm, form.add-to-cart-details-form').first();
        const quantity = () => main.locator('input[name="quantity"]').first().inputValue().then(Number);
        await ready(main.locator('[data-type="plus"]'));
        await page.waitForTimeout(700);
        const two = await quantity();
        await ready(main.locator('[data-type="minus"]'));
        await page.waitForTimeout(700);
        check('one fewer of the product is asked for', id('BT-87752dc720'), [2, 1], [two, await quantity()]);
        const price = () => page.locator('.discounted_unit_price, .discounted-unit-price, .product-details-chosen-price-amount, #chosen_price').allInnerTexts().then((all) => all.join('|'));
        const size = main.locator('input[type=radio]:not([name=color])');
        if (await size.count() > 1) {
            const before = await price();
            await size.nth(1).evaluate((one) => { one.checked = true; one.dispatchEvent(new Event('change', { bubbles: true })); one.click(); });
            await page.waitForTimeout(1500);
            const after = await price();
            const prices = JSON.parse(rows(`select variation from products where id = ${goods.id}`)[0].variation).map((one) => one.price);
            check('another size shows its own price', id('FL-3639dd2251'), new Set(prices).size > 1, before !== after, { note: `${before} → ${after}; ${prices.join(', ')}` });
        }
        const copied = [];
        await page.context().route(/facebook|twitter|linkedin|whatsapp|x\.com/, (route) => { copied.push(route.request().url()); route.fulfill({ body: 'x' }); });
        for (const [about, name] of [['BT-0062948604', 'facebook'], ['BT-461017365a', 'whatsapp']]) {
            const count = copied.length;
            const popup = page.context().waitForEvent('page', { timeout: 5000 }).catch(() => null);
            await tap(page.locator(`.share-on-social-media[data-social-media-name*="${name}"]`));
            await (await popup)?.waitForLoadState().catch(() => {});
            check(`the product is told on ${name}`, id(about), true, copied.slice(count).some((one) => decodeURIComponent(one).includes(goods.slug)), { note: copied.slice(count, count + 1).join() });
        }
        await page.context().close();
    },
    async quick(browser) {
        const page = await visitor(browser);
        await S.signInOnTheSite(page, market);
        await open(page, '/products');
        const [goods] = rows(`select id, slug from products where status = 1 and storefront_country = '${market}' and current_stock > 5 order by id limit 1`);
        const view = page.locator('#quick-view-modal');
        const show = async (product) => {
            await page.evaluate((one) => jQuery('.action-product-quick-view').first().data('product-id', one).data('productId', one).attr('data-product-id', one).trigger('click'), product);
            await view.locator('form').first().waitFor({ state: 'attached', timeout: 10000 });
            await page.waitForTimeout(600);
        };
        await show(goods.id);
        const form = view.locator('form').first();
        const quantity = () => form.locator('input[name="quantity"]').first().inputValue().then(Number);
        await ready(form.locator('[data-type="plus"]'));
        await page.waitForTimeout(700);
        const two = await quantity();
        await ready(form.locator('[data-type="minus"]'));
        await page.waitForTimeout(700);
        check('one fewer is asked for in the quick view', id('BT-86692d6d30'), [2, 1], [two, await quantity()]);
        const wishes = () => number(`select count(*) from wishlists where customer_id = 161 and product_id = ${goods.id}`);
        const had = wishes();
        await tap(view.locator('.product-action-add-wishlist'));
        await page.waitForTimeout(1500);
        check('the heart of the quick view keeps the product or lets it go', id('BT-2605380700'), had ? 0 : 1, wishes());
        rows(`delete from wishlists where customer_id = 161 and product_id = ${goods.id}`);
        const basket = () => number(`select coalesce(sum(quantity), 0) from carts where customer_id = 161 and is_guest = 0 and product_id = ${goods.id}`);
        rows('delete from carts where customer_id = 161 and is_guest = 0');
        await tap(view.locator('.product-buy-now-button'));
        const dialog = page.locator('#buyNowModal-body');
        await dialog.locator('form').first().waitFor({ state: 'attached', timeout: 10000 });
        const ways = await dialog.locator('input[type="radio"]').count();
        if (ways) await tap(dialog.locator('input[type="radio"]'));
        await S.after(page, (url) => /cart|checkout|address/.test(url.pathname), () => dialog.locator('form [type="submit"], form button').last().evaluate((one) => one.click()));
        check('buy now in the quick view asks for the delivery, puts it in the basket and goes to paying', id('BT-5fa76fdc45', 'FM-ab38046979'), [true, 1, true], [ways > 0, basket(), /cart|checkout|address/.test(page.url())], { note: page.url() });
        rows('delete from carts where customer_id = 161 and is_guest = 0');
        await open(page, '/products');
        await show(goods.id);
        await tap(view.locator('.product-add-to-cart-button'));
        await page.waitForTimeout(2000);
        const once = basket();
        await open(page, '/products');
        await show(goods.id);
        await ready(form.locator('[data-type="plus"]'));
        await page.waitForTimeout(900);
        await tap(view.locator('.product-add-to-cart-button'));
        await page.waitForTimeout(2000);
        check('the quick view changes how many are in the basket', id('BT-821632f1c7'), [1, 2], [once, basket()]);
        rows('delete from carts where customer_id = 161 and is_guest = 0');
        const [none] = rows(`select id from products where status = 1 and storefront_country = '${market}' and current_stock = 0 and product_type = 'physical' limit 1`);
        rows(`delete from restock_product_customers where customer_id = 161`);
        await show(none.id);
        await tap(view.locator('.product-restock-request-button'));
        await page.waitForTimeout(1500);
        const asked = () => number('select count(*) from restock_product_customers where customer_id = 161');
        const one = asked();
        check('a sold-out product is asked for in the quick view', id('BT-b16e445163'), 1, one);
        await open(page, '/user-restock-requests');
        const remove = page.locator('a[data-by-post][href*="restock"]').first();
        await sent(page, () => tap(remove)).catch(() => {});
        await page.waitForTimeout(1500);
        check('a product asked for is let go of again', id('BT-a4dbec7a84'), [1, 0], [one, asked()]);
        await page.context().close();
    },
    async account(browser) {
        const page = await visitor(browser);
        page.on('dialog', (dialog) => dialog.accept());
        await S.signInOnTheSite(page, market);
        const customer = number(`select id from users where email = 'customer1.${market.toLowerCase()}@world.test'`);
        rows(`insert into support_tickets (customer_id, subject, type, priority, description, status, storefront_country, created_at, updated_at) values (${customer}, 'A small question', 'Website problem', 'low', 'Where is my parcel?', 'open', '${market}', now(), now()), (${customer}, 'To be closed', 'Website problem', 'low', 'Closed by me', 'open', '${market}', now(), now())`);
        const [last, first] = rows(`select id from support_tickets where customer_id = ${customer} order by id desc limit 2`).map((one) => one.id);
        await open(page, `/support-ticket/${first}`);
        await page.locator('textarea[name="comment"]').fill('One more word about it');
        await sent(page, () => tap(page.locator('form:has(textarea[name="comment"]) [type="submit"]')));
        check('an answer is written under a ticket', id('FM-fb4366fff4'), 'One more word about it', rows(`select customer_message from support_ticket_convs where support_ticket_id = ${first} order by id desc limit 1`)[0]?.customer_message);
        await open(page, `/support-ticket/${last}`);
        await sent(page, () => tap(page.locator('a[data-by-post][href*="close"]')));
        await page.waitForTimeout(800);
        check('a ticket is closed by who opened it', id('BT-003900356f', 'BT-1b785b4581'), 'close', rows(`select status from support_tickets where id = ${last}`)[0].status);
        await open(page, '/account-tickets');
        await tap(page.locator(`[data-action*="/${last}"], .delete-ticket[data-id="${last}"], [data-link*="delete/${last}"], .action-delete-ticket, [data-target="#delete-ticket-modal"], [data-toggle="modal"][data-url*="delete"]`));
        await page.waitForTimeout(800);
        const link = await page.locator('#delete-ticket-link').getAttribute('href');
        const gone = Number(link.match(/(\d+)\/?$/)?.[1]);
        await sent(page, () => tap(page.locator('#delete-ticket-link')));
        await page.waitForTimeout(800);
        check('a ticket is taken away', id('BT-2a41a932b9', 'BT-966d909d2d'), 0, number(`select count(*) from support_tickets where id = ${gone}`), { note: link });

        await open(page, '/wallet');
        const lines = () => page.locator('[class*="transaction"] , table tbody tr, .transaction-item').count();
        rows(`update users set loyalty_point = 500 where id = ${customer}`);
        const [own] = rows(`select wallet_balance, loyalty_point from users where id = ${customer}`);
        await open(page, '/loyalty');
        await page.locator('form[action*="loyalty-exchange"] input[name="point"]').first().evaluate((one) => { one.value = '200'; });
        await sent(page, () => page.locator('form[action*="loyalty-exchange"]').first().evaluate((form) => form.requestSubmit()));
        const [now] = rows(`select wallet_balance, loyalty_point from users where id = ${customer}`);
        check('points are changed into money', id('FM-03cf5ff961'), [300, true], [Number(now.loyalty_point), Number(now.wallet_balance) > Number(own.wallet_balance)], { note: `${own.wallet_balance} → ${now.wallet_balance}` });
        for (const [address, filter, close] of [['/wallet', 'FL-b8700aad46', 'BT-d694aafb1b'], ['/loyalty', 'FL-3230f4f554', 'BT-ef7c69cc64']]) {
            await open(page, address);
            const box = page.locator('form:has(#filterCloseBtn)').first();
            const words = async () => (await page.locator('body').innerText()).length;
            const all = await words();
            const names = await box.locator('input, select').evaluateAll((every) => every.map((one) => `${one.name}=${one.value}`));
            await box.evaluate((form) => { const date = (days) => new Date(Date.now() - days * 864e5).toISOString().slice(0, 10); const from = form.querySelector('[name*="start"], [name*="from"]'); const to = form.querySelector('[name*="end"], [name*="to"]'); const range = form.querySelector('[name*="range"], [name="date"]'); const pick = form.querySelector('select'); if (pick) pick.value = 'custom_date'; if (from) { from.value = date(4000); to.value = date(3990); } if (range && !from) range.value = '01/01/2015 - 01/10/2015'; });
            await sent(page, () => box.evaluate((form) => form.submit()));
            const few = await words();
            check(`${address}: another time shows its own lines`, id(filter), true, few < all, { note: `${all} → ${few}: ${names.join(' ')} ${page.url().slice(-120)}` });
            await open(page, address);
            const menu = page.locator('.dropdown:has(#filterCloseBtn), .btn-group:has(#filterCloseBtn), div:has(> .dropdown-menu #filterCloseBtn)').last();
            await tap(menu.locator('[data-toggle="dropdown"]'));
            await page.waitForTimeout(400);
            const opened = await page.locator('#filterCloseBtn').isVisible();
            await tap(page.locator('#filterCloseBtn'));
            await page.waitForTimeout(500);
            check(`${address}: the box of the filter closes`, id(close), [true, false], [opened, await page.locator('#filterCloseBtn').isVisible()]);
        }
        await page.context().close();
    },
    async words(browser) {
        const page = await visitor(browser);
        rows("delete from help_topics where question like 'How long%' or question like 'May I%'");
        rows("insert into help_topics (type, status, question, answer, ranking, created_at, updated_at) values ('default', 1, 'How long does it take?', 'Three days.', 1, now(), now()), ('default', 1, 'May I give it back?', 'Within fourteen days.', 2, now(), now())");
        await page.context().clearCookies();
        await open(page, '/helpTopic');
        const answer = page.locator('.collapse:has-text("Within fourteen days")').first();
        const shut = await answer.isVisible();
        await tap(page.locator(`[data-target="#${await answer.getAttribute('id')}"], [href="#${await answer.getAttribute('id')}"]`));
        await page.waitForTimeout(700);
        check('a question opens its answer', id('BT-7c398e6e0c', 'BT-afe4b5eac3'), [false, true], [shut, await answer.isVisible()]);
        await open(page, '/');
        const mail = `news.${Date.now()}@world.test`;
        await page.locator('.lk-foot__letter form input[name="subscription_email"]').first().evaluate((one, value) => { one.value = value; }, mail);
        await sent(page, () => page.locator('.lk-foot__letter form').first().evaluate((form) => form.requestSubmit()));
        await page.waitForTimeout(700);
        check('the newsletter takes an address', id('FM-ef71975dca', 'FM-0188287e6d'), 1, number(`select count(*) from subscriptions where email = '${mail}'`));
        await open(page, '/contacts');
        const about = `Question ${Date.now()}`;
        const contact = page.locator('form:has(#contact-form-btn), #contact-form, form[action*="contact"]').first();
        for (const [name, value] of [['name', 'A Visitor'], ['email', 'visitor@world.test'], ['mobile_number', '90001234'], ['subject', about], ['message', 'Do you open on Friday?']]) await contact.locator(`[name="${name}"]`).evaluate((one, text) => { one.value = text; one.dispatchEvent(new Event('input', { bubbles: true })); }, value);
        await sent(page, () => tap(page.locator('#contact-form-btn'))).catch(() => {});
        await page.waitForTimeout(800);
        check('a message is sent from the contact page', id('BT-06d13d2591'), 1, number(`select count(*) from contacts where subject = '${about}'`), { note: (await page.locator('.toast').allInnerTexts()).join() });
        const [order] = rows('select o.id, a.phone from orders o join shipping_addresses a on a.id = o.shipping_address where o.customer_id = 161 and o.order_status = \'delivered\' limit 1');
        const phone = order?.phone || '+96590001001';
        await open(page, '/track-order');
        await page.locator('form [name="order_id"]').first().fill(String(order?.id || 100348));
        await page.locator('form:has([name="order_id"]) input[type="tel"]:visible').first().fill(phone);
        await sent(page, () => page.locator('form:has([name="order_id"])').first().evaluate((form) => form.requestSubmit()));
        check('an order is followed by its number and its phone', id('FL-582d387207'), true, (await page.locator('body').innerText()).includes(String(order?.id || 100348)), { note: page.url().replace(/phone[^&]*/, 'phone…') });
        await page.context().close();
    },
    async phone(browser) {
        const page = await visitor(browser, { width: 390, height: 844 });
        await open(page, '/');
        const menu = page.locator('#navbarCollapse');
        await page.locator('.navbar-toggler[data-target="#navbarCollapse"]:visible').first().click();
        await page.waitForTimeout(700);
        const opened = await menu.evaluate((one) => one.classList.contains('show'));
        const drop = menu.locator('[data-toggle="dropdown"]:visible').filter({ hasText: /الأقسام|التصنيفات|categories/i }).first();
        const hasDrop = await drop.count() > 0;
        if (hasDrop) {
            await drop.click();
            await page.waitForTimeout(500);
            check('the departments open inside the menu of a phone', id('BT-f7ba2759d1'), true, await menu.locator('.dropdown-menu.show, .show > .dropdown-menu').count() > 0, { device: 'phone 390' });
        } else console.log('no dropdown of departments in the menu:', (await textOf(page, '#navbarCollapse [data-toggle="dropdown"]')).join(' / '));
        await menu.locator('.navbar-toggler:visible').click();
        await page.waitForTimeout(700);
        check('the menu of a phone opens and closes', id('BT-91f59bcdcc'), [true, false], [opened, await menu.evaluate((one) => one.classList.contains('show'))], { device: 'phone 390' });

        await open(page, '/products');
        const inARow = () => page.evaluate(() => document.body.dataset.lkRowNarrow || '');
        if (await page.locator('[data-lk-row="narrow"]').count() === 0) return void await page.context().close();
        await page.locator('[data-lk-row="narrow"][value="1"]:visible').click();
        const single = [await inARow(), await page.evaluate(() => { const cards = [...document.querySelectorAll('#ajax-products > *')].slice(0, 2).map((one) => one.getBoundingClientRect().top); return cards[1] > cards[0]; })];
        await page.locator('[data-lk-row="narrow"][value="2"]:visible').click();
        const double = [await inARow(), await page.evaluate(() => { const cards = [...document.querySelectorAll('#ajax-products > *')].slice(0, 2).map((one) => Math.round(one.getBoundingClientRect().top)); return cards[1] === cards[0]; })];
        check('a phone shows one product in a row or two', id('BT-5d771dd06a'), ['1', true, '2', true], [...single, ...double], { device: 'phone 390' });

        const choice = page.locator('form[action$="/storefront"]').first();
        const country = await choice.locator('[name=storefront]').inputValue();
        await sent(page, () => choice.evaluate((form) => form.submit()));
        check('another market is chosen in the header', id('FM-9216635884'), true, country.toUpperCase() === 'SA' ? !/^\/[a-z]{2}(\/|$)/.test(new URL(page.url()).pathname) : new URL(page.url()).pathname.startsWith(`/${country.toLowerCase()}`), { note: `${country}: ${page.url()}`, device: 'phone 390' });
        await page.context().close();
    },
};

(async () => {
    const browser = await launch();
    for (const [name, act] of Object.entries(groups)) {
        if (only && !only.includes(name)) continue;
        await act(browser).catch((fault) => console.log(`FAULT ${name} stopped: ${fault.message.slice(0, 500)}`));
    }
    await browser.close();
    process.exitCode = faults().length ? 1 : 0;
})();
