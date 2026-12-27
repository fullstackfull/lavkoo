// The parts a shop may have and the test shops did not: a film, tabs, folded words, a blog, a set, signs, a pair, shades on a card, the departments of a phone.
//
//   w js e6-parts.js SA [--record] [--only=film,blog]      (the theme of the market must hold the parts)
const { launch, visitor, rows, judge } = require('./lib');
const S = require('./shopper');

const market = process.argv.slice(2).find((word) => /^[A-Z]{2}$/.test(word)) || 'SA';
const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults } = judge('e6-parts', { market, device: 'desktop 1440' });
const shop = S.shopOf(market);
const id = (...ids) => ids.map((one) => ['id', one]);
const open = async (page, address) => { await S.open(page, address.startsWith('http') ? address : shop + address); await S.ready(page); };
const tap = (locator) => locator.first().evaluate((one) => one.click(), null, { timeout: 8000 });
const number = (query) => Number(Object.values(rows(query)[0])[0]);
const phone = { device: 'phone 390' };

/** What a press on a share button opens, without opening it. */
const shared = async (page, button) => {
    await page.evaluate(() => { window.__opened = null; window.open = (address) => { window.__opened = address; return null; }; });
    await tap(button);
    return decodeURIComponent(await page.evaluate(() => window.__opened) || '');
};

const groups = {
    async words(browser) {
        const page = await visitor(browser);
        await open(page, '/');
        const text = page.locator('.tbs-rich_text:has([data-lk-fold])').first();
        await text.scrollIntoViewIfNeeded();
        const tall = () => text.locator('[data-lk-fold]').evaluate((one) => one.getBoundingClientRect().height);
        const more = text.locator('.lk-text__fold button');
        const short = await tall();
        const first = (await more.innerText()).trim();
        await tap(more);
        await page.waitForTimeout(700);
        check('a folded text opens to its end and the button then offers less', id('BT-c81c216d75'), [true, true], [await tall() > short + 20, (await more.innerText()).trim() !== first], { note: `${short} → ${await tall()}` });
        const tabs = page.locator('.tbs-content_tabs').first();
        const shown = () => tabs.locator('[role="tabpanel"]:visible').allInnerTexts().then((all) => all.map((one) => one.trim()));
        const before = await shown();
        await tap(tabs.locator('[role="tab"]').nth(1));
        await page.waitForTimeout(300);
        check('a tab shows its own words and hides the others', id('BT-e268222015'), [['نص الأول'], ['نص الثاني'], 'true'], [before, await shown(), await tabs.locator('[role="tab"]').nth(1).getAttribute('aria-selected')]);
        await page.context().close();
    },
    async film(browser) {
        const page = await visitor(browser);
        await open(page, '/');
        const film = page.locator('.tbs-video_banner').first();
        await film.scrollIntoViewIfNeeded();
        const still = await film.locator('video').evaluate((one) => one.paused);
        await film.locator('.lk-film__play').click();
        await page.waitForTimeout(1500);
        const plays = await film.locator('video').evaluate((one) => !one.paused && one.currentTime > 0);
        await film.locator('.lk-film__play').click();
        await page.waitForTimeout(300);
        check('the film starts and stops at its button', id('BT-75dca839bd'), [true, true, true], [still, plays, await film.locator('video').evaluate((one) => one.paused)]);
        await page.context().close();
    },
    async cards(browser) {
        const page = await visitor(browser);
        await open(page, '/');
        for (const [about, part, wanted] of [['BT-2e4acfd8f5', '.tbs-price_tiles a.ml-price-tile', /max_price=50|50/], ['BT-944c48dd51', '.tbs-blog_posts a[data-delay], .tbs-blog_posts a.ml-reveal', /blog\/e6-/]]) {
            await open(page, '/');
            const card = page.locator(part).first();
            const address = await card.getAttribute('href');
            await S.after(page, (url) => url.href !== `${shop}/`, () => tap(card));
            check(`${part.split(' ')[0]}: a card leads where it says`, id(about), [true, true], [wanted.test(address), page.url().split('?')[0] === new URL(address, page.url()).href.split('?')[0]], { note: page.url() });
        }
        await open(page, '/');
        const card = page.locator('.product-cart-option-container:has([data-lk-shade]), .ml-card:has([data-lk-shade]), article:has([data-lk-shade])').first();
        const picture = () => card.locator('img').first().getAttribute('src');
        const [one, two] = [card.locator('[data-lk-shade]').nth(0), card.locator('[data-lk-shade]').nth(1)];
        const before = await picture();
        await tap(two);
        const chosen = [await one.getAttribute('aria-pressed'), await two.getAttribute('aria-pressed')];
        await tap(one);
        check('a shade is chosen on the card, one at a time', id('BT-762fc77ab4'), [['false', 'true'], ['true', 'false']], [chosen, [await one.getAttribute('aria-pressed'), await two.getAttribute('aria-pressed')]], { note: before });
        const signs = page.locator('[data-lk-signs]').first();
        await tap(signs);
        const sheet = page.locator('#lk-signs-sheet');
        const words = await sheet.locator('article:visible').allInnerTexts();
        const opened = await sheet.evaluate((dialog) => dialog.open);
        await tap(sheet.locator('.lk-signs-sheet__close'));
        check('a sign says what it means and its sheet closes', id('FM-99c7b20a5a'), [true, true, false], [opened, words.join().includes('اختاره فريق المتجر'), await sheet.evaluate((dialog) => dialog.open)]);
        await page.context().close();
    },
    async together(browser) {
        const page = await visitor(browser);
        await S.signInOnTheSite(page, market);
        const basket = () => rows('select product_id, quantity from carts where customer_id = 1 and is_guest = 0 order by product_id').map((one) => Number(one.product_id));
        rows('delete from carts where customer_id = 1 and is_guest = 0');
        await open(page, '/');
        const set = page.locator('.tbs-bundle').first();
        const meant = (await set.locator('.ml-bundle__form input[name="id"]').evaluateAll((all) => all.map((one) => Number(one.value)))).sort((a, b) => a - b);
        await tap(set.locator('[data-ml-bundle]'));
        await page.waitForTimeout(6000);
        check('the set puts every one of its products in the basket', id('FL-dde777f5af'), meant, basket());
        rows('delete from carts where customer_id = 1 and is_guest = 0');
        const slug = rows(`select slug from products where id = ${meant[0]}`)[0].slug;
        await open(page, `/product/${slug}`);
        const pair = page.locator('[data-lk-pair]').first();
        const both = (await pair.locator('[data-lk-pair-item]').evaluateAll((all) => all.map((one) => Number(one.dataset.id)))).sort((a, b) => a - b);
        await tap(pair.locator('[data-lk-pair-add]'));
        await page.waitForTimeout(6000);
        check('what is bought together goes into the basket together', id('BT-e84d551229'), [true, both], [both.length > 1, basket()]);
        rows('delete from carts where customer_id = 1 and is_guest = 0');
        await page.context().close();
    },
    async blog(browser) {
        const page = await visitor(browser);
        const titles = () => page.locator('a[href*="/blog/e6-"]').evaluateAll((all) => [...new Set(all.map((one) => one.getAttribute('href').split('/').pop().split('?')[0]))].sort());
        const app = '/app';
        for (const [about, address, form] of [['FL-13322c4bec', `${app}/blog?locale=sa`, '#search-form'], ['FL-4922a47e80', `${app}/popular-blog?locale=sa`, '#popular-search-form']]) {
            await open(page, address);
            const all = await titles();
            await page.locator(`${form} [name="search"]`).evaluate((one) => { one.value = 'المكياج مقال 2'; });
            const answered = page.waitForEvent('load', { timeout: 20000 });
            await page.locator(form).evaluate((one) => one.submit());
            await answered;
            const list = await page.locator('body').innerText();
            check(`${address}: the search of the articles leaves what was asked for`, id(about), [true, true, false], [all.length > 1, list.includes('المكياج مقال 2'), list.includes('العناية مقال 3')], { note: `${all.join(' ')} ${page.url().replace(/\?.*/, '')}` });
        }
        await open(page, '/blog/e6-care-1');
        for (const [about, network] of [['BT-cc77e9c886', 'facebook.com'], ['BT-fccc616099', 'twitter.com'], ['BT-ef367a37cc', 'linkedin.com'], ['BT-ef367a37cc', 'api.whatsapp.com']]) {
            const address = await shared(page, page.locator(`.share-on-social-media[data-social-media-name^="${network}"]`));
            check(`an article is shared on ${network}`, id(about), [true, true], [address.startsWith(`https://${network}`), address.includes('/blog/e6-care-1')], { note: address.slice(0, 120) });
        }
        await page.context().close();
    },
    async quick(browser) {
        const page = await visitor(browser);
        await open(page, '/products');
        const [goods] = rows(`select id, slug from products where status = 1 and storefront_country = '${market}' and current_stock > 5 order by id limit 1`);
        await page.evaluate((one) => jQuery('.action-product-quick-view').first().data('product-id', one).data('productId', one).attr('data-product-id', one).trigger('click'), goods.id);
        const view = page.locator('#quick-view-modal');
        await view.locator('form').first().waitFor({ state: 'attached', timeout: 10000 });
        await page.waitForTimeout(600);
        const all = await view.locator('.share-on-social-media').evaluateAll((every) => every.map((one) => one.dataset.socialMediaName));
        for (const [about, network] of [['BT-e1541b0338', 'facebook.com'], ['BT-e389d418c6', 'twitter.com'], ['BT-e389d418c6', 'linkedin.com'], ['BT-7ab5f65c4d', 'api.whatsapp.com']]) {
            const address = await shared(page, view.locator(`.share-on-social-media[data-social-media-name^="${network}"]`));
            check(`a product is shared from the quick view on ${network}`, id(about), [true, true], [address.startsWith(`https://${network}`), address.includes(goods.slug)], { note: all.join(' ').slice(0, 160) });
        }
        await page.context().close();
    },
    async phone(browser) {
        const page = await visitor(browser, { width: 390, height: 844 });
        await open(page, '/');
        await page.locator('.navbar-toggler[data-target="#navbarCollapse"]:visible').first().click();
        await page.waitForTimeout(700);
        const side = page.locator('.lk-phone-departments').first();
        const held = () => side.locator('[role="tabpanel"]:visible').first().getAttribute('id');
        const first = await held();
        const tab = side.locator('[role="tab"]').nth(1);
        await tab.click();
        await page.waitForTimeout(400);
        check('a department of the phone menu shows what it holds', id('BT-d00c4edd9d'), [true, await tab.getAttribute('aria-controls')], [await side.isVisible(), await held()], { note: first, ...phone });
        await open(page, '/products');
        const cards = () => page.evaluate(() => [...document.querySelectorAll('#ajax-products-view .product-cart-option-container, #ajax-products-view .product-single-hover')].slice(0, 2).map((one) => Math.round(one.getBoundingClientRect().top)));
        await page.locator('[data-lk-row="narrow"][value="1"]:visible').click();
        const single = await cards();
        await page.locator('[data-lk-row="narrow"][value="2"]:visible').click();
        const double = await cards();
        check('a phone shows one product in a row or two', id('BT-5d771dd06a'), [true, true], [single[1] > single[0], double[1] === double[0]], { note: `${single} / ${double}`, ...phone });
        const choice = page.locator('form[action$="/storefront"]:has(input[name="storefront"]:not([value="SA"]))').first();
        const other = await choice.locator('[name=storefront]').inputValue();
        const answered = page.waitForEvent('load', { timeout: 20000 });
        await choice.evaluate((form) => form.submit());
        await answered;
        check('another market is chosen in the header', id('FM-9216635884'), true, new URL(page.url()).pathname.startsWith(`/${other.toLowerCase()}`), { note: `${other}: ${page.url()}`, ...phone });
        await page.context().close();
    },
};

(async () => {
    const browser = await launch();
    for (const [name, act] of Object.entries(groups)) {
        if (only && !only.includes(name)) continue;
        await act(browser).catch((fault) => console.log(`FAULT ${name} stopped: ${fault.message.slice(0, 400)}`));
    }
    await browser.close();
    process.exitCode = faults().length ? 1 : 0;
})();
