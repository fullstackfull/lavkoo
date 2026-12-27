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
const number = (query) => Number(Object.values(rows(query)[0])[0]);

const groups = {
    async lists(browser) {
        const page = await visitor(browser);
        const [shopName] = rows("select name from shops where slug like '%-kw' or name <> '' order by id desc limit 1").map((one) => one.name);
        for (const [about, address, field, word, cards, left] of [
            ['FL-05150a7c68', '/brands', 'search', 'Cedar', '.brand_div, a.text-center.text-dark, .__brand-item, main a[href*="/brand/"], .container a[href*="/brand/"]', null],
            ['FL-65dcbfd851', '/categories', 'search', 'العطور', '.brand_div', 'العطور'],
            ['FL-2fda634765', '/vendors', 'shop_name', null, '.seller-card, .shop-card, #ajax-shops a[href*="shopView"], .container a[href*="/shopView/"], .container a[href*="/shop/"]', null],
        ]) {
            await open(page, address);
            const named = async () => [...new Set((await textOf(page, cards)).map((one) => one.split('\n')[0].trim()))];
            const before = await named();
            const asked = word || before[0] || shopName;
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
        const found = await textOf(page, '#ajax-products h3, #ajax-products .single-product-details a, #ajax-products .product-single-hover a');
        check('the search of the header opens the goods that carry the word', id('FL-31060d7f47'), [true, true], [found.length > 0, found.filter((one) => /aloe/i.test(one)).length > 0], { note: found.slice(0, 3).join(' / ') });
        await page.context().close();
    },
    async moves(browser) {
        const page = await visitor(browser);
        await open(page, S.shopOf('SA') + '/');
        const rail = page.locator('.tbs-product_slider').first();
        await rail.scrollIntoViewIfNeeded();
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
        await hero.scrollIntoViewIfNeeded();
        const slide = () => hero.evaluate((section) => [...section.querySelectorAll('.ml-hero__slide, [class*="hero__slide"]')].findIndex((one) => one.classList.contains('is-active')));
        const pause = page.locator('[data-lk-pause]').first();
        await pause.scrollIntoViewIfNeeded();
        await pause.evaluate((button) => button.click());
        const held = await pause.evaluate((button) => button.closest('.tbs').classList.contains('is-held'));
        await hero.hover();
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
        await tabs.scrollIntoViewIfNeeded();
        const shown = () => tabs.evaluate((section) => [...section.querySelectorAll('[data-ml-tab-panel]')].filter((one) => one.classList.contains('is-active')).map((one) => one.dataset.mlTabPanel).join());
        const one = await shown();
        await tabs.locator('[data-ml-tab]').nth(1).click();
        const two = await shown();
        check('a tab of the products shows its own goods', id('BT-c8b5aced1f'), true, one !== two && two.length > 0, { note: `${one} → ${two}` });

        await page.evaluate(() => window.scrollTo(0, 3000));
        await page.waitForTimeout(500);
        await page.locator('.btn-scroll-top').click({ force: true });
        await page.waitForTimeout(1500);
        check('back to the top goes to the top', id('BT-3eb42c1097'), true, await page.evaluate(() => window.scrollY < 50));

        const motion = page.locator('[data-lk-toggle="motion"]');
        await motion.scrollIntoViewIfNeeded();
        const stateOf = () => page.evaluate(() => `${document.documentElement.dataset.motion || document.documentElement.dataset.lkMotion || document.body.dataset.motion || ''}|${document.querySelector('[data-lk-toggle="motion"]').getAttribute('aria-pressed')}`);
        const lively = await stateOf();
        await motion.click();
        const calm = await stateOf();
        await page.reload({ waitUntil: 'load' });
        await S.ready(page);
        const kept = await stateOf();
        check('less movement is switched on, and remembered', id('BT-cabe66d209'), [true, true], [lively !== calm, kept === calm], { note: `${lively} → ${calm} → ${kept}` });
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
        await page.locator('[data-lk-row="narrow"][value="1"]:visible').click();
        const single = [await inARow(), await page.evaluate(() => { const cards = [...document.querySelectorAll('#ajax-products > *')].slice(0, 2).map((one) => one.getBoundingClientRect().top); return cards[1] > cards[0]; })];
        await page.locator('[data-lk-row="narrow"][value="2"]:visible').click();
        const double = [await inARow(), await page.evaluate(() => { const cards = [...document.querySelectorAll('#ajax-products > *')].slice(0, 2).map((one) => Math.round(one.getBoundingClientRect().top)); return cards[1] === cards[0]; })];
        check('a phone shows one product in a row or two', id('BT-5d771dd06a'), ['1', true, '2', true], [...single, ...double], { device: 'phone 390' });

        const choice = page.locator('form[action$="/storefront"]').first();
        const country = await choice.locator('[name=storefront]').inputValue();
        await S.after(page, () => true, () => choice.evaluate((form) => form.submit()));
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
