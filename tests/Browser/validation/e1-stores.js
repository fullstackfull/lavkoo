// Eight shops are built in Theme Studio, each by the controls somebody of the head office has: a design is started from a ready-made one, its home page, header and pages are changed, and it is published.
//
//   node tests/Browser/validation/e1-stores.js [SA AE ...]        E1_KEEP=1 leaves the drafts unpublished
const { launch, signIn, go, send, said, shot, BASE } = require('./lib');
const { Studio } = require('./studio');

const inDays = (days) => new Date(Date.now() + days * 864e5).toISOString().slice(0, 16);
/* What a shop has of its own. The words promise nothing: no price, no claim, no brand. */
const SHOPS = {
    SA: { name: 'التصميم المشترك', starter: 'beauty_house', slide: { title: 'كل ما تحبه في مكان واحد', title_en: 'Everything you love in one place' }, bar: ['أهلًا بك في لافكو', 'Welcome to LAVKOO'],
        add: [['ticker', 2, { style: 'light' }, [['message', { text: 'توصيل إلى باب بيتك', text_en: 'Delivered to your door' }], ['message', { text: 'اختر هديتك', text_en: 'Choose your gift' }]]]] },
    AE: { name: 'متجر الإمارات', starter: 'signature_glass', slide: { title: 'ضوء يليق بك', title_en: 'Light that suits you', image: 'fragrance' }, bar: ['أهلًا بك في متجر الإمارات', 'Welcome to the Emirates shop'], menu: true,
        add: [['countdown', 1, { title: 'عروض نهاية الأسبوع', title_en: 'Weekend offers', ends_on: inDays(6), link: '/offers', button_text: 'اكتشف العروض', button_text_en: 'See the offers', style: 'card' }]] },
    KW: { name: 'متجر الكويت', starter: 'soft_beauty', slide: { title: 'أناقة هادئة كل يوم', title_en: 'Quiet elegance, every day', image: 'makeup' }, bar: ['أهلًا بك في متجر الكويت', 'Welcome to the Kuwait shop'], page: ['ليالي الشتاء', 'winter-nights'],
        add: [['campaign_takeover', 1, { eyebrow: 'موسم الشتاء', eyebrow_en: 'Winter season', title: 'دفء العطر', title_en: 'The warmth of scent', image: 'season', link: '/p/winter-nights', button_text: 'ادخل الموسم', button_text_en: 'Enter the season', style: 'panel', screen_share: 70 }]] },
    BH: { name: 'متجر البحرين', starter: 'forest', slide: { title: 'سكون الغابة', title_en: 'The calm of the forest' }, bar: ['أهلًا بك في متجر البحرين', 'Welcome to the Bahrain shop'],
        add: [['product_slider', 1, { title: 'مختارات هذا الأسبوع', title_en: 'Picked this week', source: 'new_arrival', style: 'grid', limit: 8 }]] },
    OM: { name: 'متجر عُمان', starter: 'celebration', slide: { title: 'هدية تصل في وقتها', title_en: 'A gift that arrives in time', image: 'gifts' }, bar: ['أهلًا بك في متجر عُمان', 'Welcome to the Oman shop'], preset: 'signature_glass',
        add: [['offer_calendar', 2, { title: 'مواعيد العروض', title_en: 'When the offers run' }, [['calendar_offer', { title: 'أيام العناية', title_en: 'Care days', starts_on: inDays(-1), ends_on: inDays(5), link: '/offers' }], ['calendar_offer', { title: 'أيام العطور', title_en: 'Fragrance days', starts_on: inDays(6), ends_on: inDays(12), link: '/offers' }]]]] },
    EG: { name: 'متجر مصر', starter: 'pure_ivory', slide: { title: 'جمالك على طبيعته', title_en: 'Your beauty, as it is', image: 'skincare' }, bar: ['أهلًا بك في متجر مصر', 'Welcome to the Egypt shop'],
        add: [['stats_bar', 3, { title: 'المتجر بالأرقام', title_en: 'The shop in numbers' }, [['stat', { source: 'products', label: 'منتج', label_en: 'products' }], ['stat', { source: 'brands', label: 'علامة', label_en: 'brands' }], ['stat', { source: 'categories', label: 'قسم', label_en: 'categories' }]]], ['trending_searches', 1, { title: 'ما يبحث عنه الناس', title_en: 'What people look for' }]] },
    SY: { name: 'متجر سوريا', starter: 'classic', slide: null, bar: ['أهلًا بك في متجر سوريا', 'Welcome to the Syria shop'], page: ['دليل الهدايا', 'gift-ideas'],
        add: [['hero_banner', 0, { hero_style: 'split' }, [['slide', { title: 'لك من الياسمين', title_en: 'From jasmine, for you', image: 'personal', image_alt: 'عبوات عناية بالجسم', link: '/products', button_text: 'تسوق الآن', button_text_en: 'Shop now' }]]]] },
};
const wanted = process.argv.slice(2).length ? process.argv.slice(2) : Object.keys(SHOPS);

const build = async (page, market) => {
    const shop = SHOPS[market];
    const studio = new Studio(page);
    const began = Date.now();
    const done = (what) => console.log(`${market} ${Math.round((Date.now() - began) / 1000)} s  ${what}`);
    await go(page, `/admin/theme?storefront=${market}`);
    // A draft of the same name that was given up earlier makes way.
    const older = await page.$$eval('form[action$="/admin/theme/delete"]', (forms, name) => forms.findIndex((form) => {
        let box = form;
        while (box.parentElement && box.parentElement.querySelectorAll('form[action$="/admin/theme/delete"]').length === 1) box = box.parentElement;
        return box.textContent.includes(name);
    }), shop.name);
    if (older >= 0) {
        await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('form[action$="/admin/theme/delete"]').nth(older).evaluate((form) => form.submit())]);
        done(`earlier draft: ${await said(page)}`);
        await go(page, `/admin/theme?storefront=${market}`);
    }
    const form = 'form[action$="/admin/theme/store"]';
    const fields = { name: shop.name, starter: shop.starter };
    if (await page.locator(`${form} select[name=storefront_country]`).count()) fields.storefront_country = market;
    // The form stands in a window of its own, which its button opens.
    if (!await page.locator(`${form} [name=name]`).isVisible()) await page.locator('[data-bs-target="#createThemeModal"], [data-bs-toggle="modal"][data-bs-target*="heme"]').first().click();
    await page.waitForTimeout(400);
    await send(page, form, fields);
    await studio.ready();
    done(`draft ${studio.version} of ${shop.starter}: ${await said(page)}`);

    if (shop.preset) { await studio.look(shop.preset); done(`look ${shop.preset}`); }
    if (shop.slide) {
        const hero = (await studio.rows()).find((row) => row.type === 'hero_banner');
        await studio.select(hero.id); await studio.card(0, 'slide', shop.slide); done('first slide');
    }
    for (const [type, place, settings, cards = []] of shop.add) {
        const id = await studio.add(type);
        await studio.fill(settings);
        for (const [order, [kind, held]] of cards.entries()) await studio.card(order, kind, held);
        await studio.moveTo(id, place); done(`${type} at ${place}`);
    }
    if (shop.page) {
        await studio.addPage(...shop.page); await studio.ready();
        if (studio.zone !== shop.page[1]) await studio.open({ version: studio.version, zone: shop.page[1] });
        await studio.add('section_heading'); await studio.fill({ title: shop.page[0], title_en: shop.page[1].replace('-', ' ') });
        await studio.add('product_slider'); await studio.fill({ title: 'من المتجر', title_en: 'From the shop', style: 'grid', source: 'category', source_id: 0 });
        done(`page /p/${shop.page[1]}`);
    }
    await studio.open({ version: studio.version, zone: 'header' });
    const bar = (await studio.rows()).find((row) => row.type === 'announcement_bar')?.id || await studio.add('announcement_bar');
    await studio.select(bar); await studio.fill({ text: shop.bar[0], text_en: shop.bar[1] }); done('header');
    if (shop.menu) {
        await studio.add('main_menu');
        await studio.card(0, 'menu_link', { text: 'هدايا', text_en: 'Gifts', link: '/p/gifts', tone: 'accent' }); done('menu');
    }
    await studio.open({ version: studio.version, zone: 'home' });
    await shot(page, `studio-${market}`, false);
    if (!process.env.E1_KEEP) {
        await studio.publish(`${shop.name}: first edition`);
        done(`published: ${await said(page)} ${(await page.textContent('#ts-notices').catch(() => '')).replace(/\s+/g, ' ').trim().slice(0, 200)}`);
    }
    if (studio.errors.length) done(`ERRORS ${studio.errors.join(' | ')}`);
};

(async () => {
    const browser = await launch();
    const page = await signIn(browser, 'owner', { width: 1600, height: 950 });
    page.setDefaultTimeout(45000);
    page.on('dialog', (dialog) => dialog.accept());
    let faults = 0;
    for (const market of wanted) await build(page, market).catch(async (fault) => { faults++; console.log(market, 'STOPPED', fault.message.slice(0, 500), page.url()); await page.screenshot({ path: `${require('./lib').SHOTS}/stopped-${market}.png` }); });
    await browser.close();
    process.exit(faults ? 1 : 0);
})().catch((fault) => { console.error(fault.message); process.exit(1); });
