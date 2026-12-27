// The seven ready-made themes as shops: each is added from the list, published and shown to the customers of a market, and then read page by page on the website and beside it as the app is sent it.
// Afterwards the theme each market had is shown again and the seven are taken away.
//
//   node tests/Browser/validation/i1-the-ready-made-shops.js [SA AE ...] [--record]
const { launch, visitor, signIn, go, rows, judge } = require('./lib');
const S = require('./shopper');
const { Studio } = require('./studio');

const SHOPS = {
    SA: ['beauty_house', 'RQ-23b3e53432'], AE: ['signature_glass', 'RQ-c572d6d54c'], KW: ['soft_beauty', 'RQ-c561ec6d63'], QA: ['pure_ivory', 'RQ-692c904a12'],
    BH: ['forest', 'RQ-47e70d36f1'], OM: ['celebration', 'RQ-ad7bcc868c'], EG: ['classic', 'RQ-daa182bf9a'],
};
const asked = process.argv.slice(2).filter((said) => SHOPS[said]);
const one = (question) => Object.values(rows(question)[0] ?? {})[0] ?? null;
const forget = (theme) => {
    const versions = `(SELECT id FROM theme_versions WHERE theme_id=${theme})`;
    rows(`DELETE FROM theme_blocks WHERE theme_section_id IN (SELECT id FROM theme_sections WHERE theme_version_id IN ${versions})`);
    rows(`DELETE FROM theme_sections WHERE theme_version_id IN ${versions}`);
    for (const table of ['experience_pages', 'theme_assets', 'theme_versions']) rows(`DELETE FROM ${table} WHERE theme_id=${theme}`);
    rows(`DELETE FROM themes WHERE id=${theme}`);
};

// What the plan of the home page asks for, and what a shopper must find there. `on` are the kinds of section, `has` what each of them holds.
const PARTS = [
    ['RQ-70e3de3c70', 'the main campaign', 'hero_banner', 1, { pictures: 1, links: 1, words: true }],
    ['RQ-6d048d52f0', 'quick ways to the departments', 'category_grid', 1, { links: 4, words: true }],
    ['RQ-909619664b', 'featured brands', 'brand_slider', 1, { links: 3 }],
    ['RQ-c718b651c3', 'two promotional banners', 'promotional_banner', 2, { links: 1, words: true }],
    ['RQ-e793384d4e', 'best sellers, new arrivals and the picks of the shop, on shelves and behind tabs', 'product_slider,product_tabs', 2, { links: 4, words: true }],
    ['RQ-6f18b8ec3a', 'skin care, make-up, hair care and fragrances, a story each', 'editorial_collection', 4, { pictures: 1, links: 1, words: true }],
    ['RQ-cbb3177870', 'premium beauty', 'split_banner', 1, { pictures: 1, links: 1, words: true }],
    ['RQ-3aaea7fb4a', 'editorial beauty content and a routine in steps', 'content_columns,routine', 2, { words: true }],
    ['RQ-6993080aeb', 'the season and the flash deal that runs', 'campaign_takeover,flash_deal', 2, { links: 1, words: true }],
    ['RQ-08ba796083', 'gift collections', 'banner_mosaic', 1, { pictures: 3, links: 3 }],
    ['RQ-5dadcb3670', 'reviews that customers of the shop wrote', 'testimonials', 1, { words: true }],
    ['RQ-4a1329b638', 'trust and service', 'usp_strip', 1, { words: true }],
];
const OWN_PAGES = ['skin-care', 'make-up', 'hair-care', 'perfumes', 'body-care', 'well-being', 'brands-a-z', 'brand-of-the-month', 'collections', 'season', 'gifts', 'offers', 'skin-care-guide', 'perfume-guide', 'brush-guide', 'our-story', 'help'];

const GOODS = "SELECT p.slug, c.slug AS department, b.slug AS brand FROM products p JOIN categories c ON c.id=p.category_id JOIN brands b ON b.id=p.brand_id WHERE p.storefront_country='SA' AND p.status=1 AND p.current_stock>5 AND p.product_type='physical' AND p.variation IN ('[]','') ORDER BY p.id DESC LIMIT 1";

const drawn = (page) => page.evaluate(() => {
    document.querySelectorAll('.ml-reveal, [data-lk-reveal]').forEach((box) => box.classList.add('is-visible', 'is-in'));

    return [...document.querySelectorAll('section.tbs')].map((box) => ({
        type: [...box.classList].map((name) => name.match(/^tbs-([a-z_]+)$/)?.[1]).find((name) => name && !/^(align|head)/.test(name)),
        height: Math.round(box.getBoundingClientRect().height),
        pictures: [...box.querySelectorAll('img')].length + [...box.querySelectorAll('*')].filter((inner) => /url\(/.test(getComputedStyle(inner).backgroundImage)).length,
        links: [...box.querySelectorAll('a[href]')].map((link) => link.getAttribute('href')).filter((to) => to && to !== '#'),
        words: box.innerText.trim().length,
    }));
});

/** The sections the app is sent for the same page, the page itself left out. */
const sentToTheApp = async (page, market, slug) => {
    const answer = await page.request.get(`${process.env.WORLD_URL}/api/v1/theme/home?page=${slug}`, { headers: { 'X-Storefront': market, 'X-UI-Engine': '3', Accept: 'application/json' } });

    return { status: answer.status(), sections: answer.ok() ? (await answer.json()).sections.filter(({ type }) => type !== 'page_core').map(({ type }) => ({ type })) : [] };
};

(async () => {
    const browser = await launch();
    const office = await signIn(browser, 'owner');
    office.setDefaultTimeout(30000);
    office.on('dialog', (dialog) => dialog.accept());
    let faulty = 0;

    for (const market of asked.length ? asked : Object.keys(SHOPS)) {
        const [starter, requirement] = SHOPS[market];
        const { check, faults, count } = judge('i1-the-ready-made-shops', { market, role: 'customer' });
        const before = one(`SELECT id FROM themes WHERE is_active=1 AND storefront_country ${market === 'SA' ? 'IS NULL' : `='${market}'`}`);
        const home = S.shopOf(market);
        let theme = null;
        try {
            await go(office, `/admin/theme?storefront=${market}`);
            const form = office.locator('form:has(#new-theme-name)');
            await form.locator('#new-theme-name').fill(`Ready ${starter} ${Date.now()}`);
            await form.locator('#new-theme-starter').selectOption(starter);
            await Promise.all([office.waitForNavigation({ waitUntil: 'domcontentloaded' }), form.locator('button[type=submit]').click()]);
            theme = one('SELECT MAX(id) FROM themes');
            const stood = one(`SELECT is_active FROM themes WHERE id=${before}`);
            const studio = new Studio(office);
            await studio.ready();
            await studio.publish(`Ready made: ${starter}`);
            await go(office, `/admin/theme?storefront=${market}`);
            const choose = office.locator(`[data-other-theme="${theme}"] form[action$="/admin/theme/activate"] button`);
            if (await choose.count()) await Promise.all([office.waitForNavigation({ waitUntil: 'domcontentloaded' }), choose.click()]);

            const page = await visitor(browser);
            await S.open(page, `${home}/`);
            await S.ready(page).catch(() => {});
            await page.waitForTimeout(600);
            const [seen, sent] = [await drawn(page), await sentToTheApp(page, market, 'home')];
            const main = seen;
            const sample = `${starter}: added as a draft beside the theme customers see, published, and then it is the home page of the shop, drawn section after section as the app is sent it`;
            check(sample, [['id', requirement]], { stood: '1', shown: '1', order: sent.sections.map(({ type }) => type), empty: [] }, {
                stood, shown: one(`SELECT is_active FROM themes WHERE id=${theme}`), order: main.map(({ type }) => type), empty: main.filter(({ height, type }) => height < 8 && type !== 'divider').map(({ type }) => type),
            });

            if (starter === 'beauty_house') {
                check('every part of the home page of the beauty shop stands on it', [], [], ['hero_banner', 'category_grid', 'brand_slider', 'usp_strip', 'newsletter'].filter((type) => !main.some((section) => section.type === type)));
                for (const [id, what, on, least, has] of PARTS) {
                    const those = main.filter(({ type }) => on.split(',').includes(type));
                    const right = those.filter(({ pictures, links, words }) => pictures >= (has.pictures ?? 0) && links.length >= (has.links ?? 0) && (!has.words || words > 5));
                    check(`the home page shows ${what}`, [['id', id]], { enough: true, kinds: on.split(',') }, { enough: right.length >= least, kinds: on.split(',').filter((type) => right.some((section) => section.type === type)) });
                }

                const care = await page.evaluate(() => ['العناية الشخصية', 'العافية'].map((name) => [...document.querySelectorAll('.tbs-promotional_banner a[href]')].find((card) => card.innerText.includes(name))?.href ?? null));
                const reached = [];
                for (const address of care) reached.push(address ? (await page.request.get(address)).status() : 0);
                check('personal care and wellness have a banner each that opens their own page, or the whole shop where the shop has no such department', [['id', 'RQ-a9ce7e830b']], { opened: [200, 200], right: true }, { opened: reached, right: care.every((address) => /\/(p\/(body-care|well-being)|products)/.test(address ?? '')) });

                const top = await page.evaluate(() => ({
                    bar: Boolean(document.querySelector('.tb-announcement')?.innerText.trim()), shape: document.body.dataset.lkHeader, search: document.body.dataset.lkSearch, departments: document.body.dataset.lkDepartments,
                    field: [...document.querySelectorAll('header input[name=name], header input[type=search], header input[type=text]')].some((field) => field.checkVisibility()),
                }));
                const menu = await page.evaluate(() => [...document.querySelectorAll('header a[href*="/category/"], header a[href*="category_id="]')].length);
                check('the announcement bar, the header, the field to search in and the menu of the departments are there', [['id', 'RQ-975eae0c69']], { bar: true, field: true, dressed: true, departments: true }, { bar: top.bar, field: top.field, dressed: Boolean(top.shape && top.search && top.departments), departments: menu >= 6 });

                const letter = `i1-${Date.now()}@world.test`;
                const box = page.locator('.tbs-newsletter form').first();
                await box.locator('input[type=email], input[name=subscription_email]').first().fill(letter);
                await box.locator('button[type=submit], button').first().click();
                await page.waitForTimeout(2500);
                const foot = await page.locator('footer').first().evaluate((footer) => ({ links: footer.querySelectorAll('a[href]').length > 5, words: footer.innerText.trim().length > 40 }));
                check('the newsletter takes an address and the footer of the look stands under the page', [['id', 'RQ-adc950bfad']], { kept: '1', links: true, words: true }, { kept: one(`SELECT COUNT(*) FROM subscriptions WHERE email='${letter}'`), ...foot });
                rows(`DELETE FROM subscriptions WHERE email='${letter}'`);

                const [goods] = rows(GOODS);
                // Somebody who has looked at something has a history, which the pages show back to them.
                await S.open(page, `${home}/product/${goods.slug}`);
                await S.ready(page).catch(() => {});

                // What has nothing to show is left out by the app itself when it asks for its goods; the website has left it out already.
                const nothingToShow = Object.entries({
                    trending_searches: 'SELECT COUNT(*) FROM recent_searches', featured_deal: "SELECT COUNT(*) FROM flash_deals WHERE deal_type='feature_deal' AND status=1 AND start_date<=NOW() AND end_date>=CURDATE()",
                }).filter(([, question]) => one(question) === '0').map(([type]) => type);
                const compare = async (slug, address) => {
                    const answer = await S.open(page, address.startsWith('http') ? address : `${home}${address}`);
                    await S.ready(page).catch(() => {});
                    await page.waitForTimeout(300);
                    const [there, app] = [await drawn(page), await sentToTheApp(page, market, slug)];
                    app.sections = app.sections.filter(({ type }) => !nothingToShow.includes(type));
                    const order = (all) => all.map(({ type }) => type).join(',');

                    return { status: answer.status(), app: app.status, sections: there.length, same: order(there) === order(app.sections) ? true : `website ${order(there)} | app ${order(app.sections)}` };
                };
                const alike = (sections) => ({ wrong: [], sections });
                const read = async (pages) => {
                    const found = {};
                    for (const [slug, address] of pages) found[slug] = await compare(slug, address);

                    return { found, wrong: Object.entries(found).filter(([, { status, app, same }]) => status !== 200 || app !== 200 || same !== true).map(([slug, facts]) => `${slug} ${JSON.stringify(facts)}`), sections: Object.values(found).every(({ sections }) => sections > 0) };
                };
                const plain = ({ wrong, sections }) => ({ wrong, sections });

                const own = await read(OWN_PAGES.map((slug) => [slug, `/p/${slug}`]));
                check('its seventeen pages open, and each holds the same sections in the same order as the app is sent', [['id', 'RQ-2cbfce81e6'], ['id', 'RQ-8b710d9fde']], alike(true), plain(own));

                const vendor = one("SELECT s.slug FROM shops s JOIN sellers v ON v.id=s.seller_id WHERE s.author_type='vendor' AND v.status='approved' AND EXISTS (SELECT 1 FROM products p WHERE p.user_id=v.id AND p.added_by='seller' AND p.storefront_country='SA' AND p.status=1) LIMIT 1");
                const lists = await read([['shop-products', '/products'], ['shop-category', `/category/${goods.department}`], ['shop-categories', '/categories'], ['shop-brands', '/brands'], ['shop-brand', `/brand/${goods.brand}`], ['shop-offers', '/discounted-products'], ['shop-search', '/products?data_from=search&name=a']]);
                check('the lists of the products, of a department and of a brand stand among the sections of the theme, and the app is sent the same ones', [['id', 'RQ-3ac9a3170a']], alike(true), plain(lists));
                const sellers = await read([['shop-vendors', '/vendors'], ['shop-vendor', `/vendor-shop/${vendor}`]]);
                check('the list of the sellers and the page of one seller stand among the sections of the theme, and the app is sent the same ones', [['id', 'RQ-e763580f6c']], alike(true), plain(sellers));

                const mine = ['Third by i1', 'First by i1', 'Second by i1'];
                rows(`INSERT INTO help_topics (type,question,answer,ranking,status,created_at,updated_at) VALUES ('default','${mine[0]}','Answer',903,1,NOW(),NOW()),('default','${mine[1]}','Answer',901,1,NOW(),NOW()),('default','${mine[2]}','Answer',902,1,NOW(),NOW())`);
                await S.open(page, `${home}/helpTopic`);
                const text = await page.locator('body').innerText();
                const onTheSite = mine.filter((line) => text.includes(line)).sort((one, other) => text.indexOf(one) - text.indexOf(other));
                const answered = await (await page.request.get(`${process.env.WORLD_URL}/api/v1/faq`, { headers: { 'X-Storefront': market, Accept: 'application/json' } })).json();
                const inTheApp = answered.map(({ question }) => question).filter((line) => mine.includes(line));
                rows("DELETE FROM help_topics WHERE question LIKE '% by i1'");
                check('the questions of customers are asked in one order on the website and in the app', [['id', 'RQ-36b99fe62a']], { site: ['First by i1', 'Second by i1', 'Third by i1'], app: ['First by i1', 'Second by i1', 'Third by i1'] }, { site: onTheSite, app: inTheApp });

                const [buyer] = rows("SELECT u.email, o.id AS bought FROM users u JOIN orders o ON o.customer_id=u.id AND o.is_guest=0 AND o.storefront_country='SA' WHERE u.email LIKE 'customer%.sa@world.test' AND u.is_active=1 ORDER BY o.id DESC LIMIT 1");
                await S.signInOnTheSite(page, market, { email: buyer.email });
                const account = await read([['shop-account', '/user-account'], ['shop-orders', '/account-oder'], ['shop-wallet', '/wallet'], ['shop-loyalty', '/loyalty'], ['shop-wishlist', '/wishlists']]);
                check('the account, the orders, the wallet, the points and the wish list hold the same sections in the same order as the app is sent', [['id', 'RQ-111fbc9e3e']], { wrong: [], arranged: ['shop-account', 'shop-orders', 'shop-loyalty', 'shop-wishlist'] }, { wrong: account.wrong, arranged: Object.keys(account.found).filter((slug) => account.found[slug].sections > 0) });

                rows(`DELETE FROM carts WHERE is_guest=0 AND customer_id=(SELECT id FROM users WHERE email='${buyer.email}')`);
                await S.intoTheBasket(page, market, goods.slug);
                const buying = await read([['shop-product', `/product/${goods.slug}`], ['shop-cart', '/shop-cart']]);
                await S.toTheAddress(page, market);
                const paying = { site: (await drawn(page)).map(({ type }) => type).join(','), app: (await sentToTheApp(page, market, 'shop-checkout')).sections.map(({ type }) => type).join(',') };
                check('the page of a product, the basket and the page before paying hold the same sections in the same order as the app is sent', [['id', 'RQ-06ba4930ac'], ['id', 'RQ-b67122c790']], { wrong: [], sections: true, paying: 'usp_strip|usp_strip' }, { ...plain(buying), paying: `${paying.site}|${paying.app}` });
            }
            await page.context().close();
        } catch (fault) {
            faulty++;
            console.log(`STOPPED ${market}: ${fault.message.split('\n')[0]} ${office.url()}`);
        } finally {
            rows(`UPDATE themes SET is_active=(id=${before}) WHERE id IN (${before}${theme ? `,${theme}` : ''})`);
            if (theme) forget(theme);
            require('./lib').artisan('cache:clear');
        }
        faulty += faults().length;
        console.log(`${market}: ${count()} checks, ${faults().length} faults`);
    }
    await browser.close();
    process.exit(faulty ? 1 : 0);
})();
