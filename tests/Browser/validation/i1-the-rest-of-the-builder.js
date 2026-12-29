// What was left of the theme builder: the small keys of its windows, the playground of the components, the pictures of a theme, the health of the shopfront and the addresses behind them.
// Each is pressed in the state it was made for, on a draft made here, and what the page or the database says afterwards is what counts.
//
//   node tests/Browser/validation/i1-the-rest-of-the-builder.js [--record] [--only=windows,media]
const fs = require('fs');
const os = require('os');
const path = require('path');
const { BASE, launch, signIn, visitor, go, rows, judge, artisan } = require('./lib');
const { picture } = require('./pictures');
const { Studio } = require('./studio');

const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults, count } = judge('i1-the-rest-of-the-builder', { market: 'SA', role: 'employee' });
const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
const many = (question) => Number(one(question));
let page;
let studio;
let draft;
let theme;

const button = (id) => page.locator(`[data-feature="${id}"]`);
const pause = (time) => page.waitForTimeout(time);
const isOpen = (selector) => page.locator(selector).first().isVisible();
const address = (method, uri) => ['route', `${method} ${uri}`];
const step = async (about, scenario, expected, act) => {
    const features = (Array.isArray(about) ? about : [about]).map((each) => (Array.isArray(each) ? each : ['id', each]));
    try { check(scenario, features, expected, await act()); } catch (fault) { check(scenario, features, expected, `stopped: ${`${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380)}`); }
};
/** What an address of the panel answered while something was done. */
const answerTo = async (end, act) => {
    const [answer] = await Promise.all([page.waitForResponse((said) => new URL(said.url()).pathname.endsWith(end), { timeout: 20000 }), act()]);

    return answer;
};
const frameOf = async (selector) => (await page.locator(selector).elementHandle()).contentFrame();
const sectionsOf = (version, zone = 'home') => many(`SELECT COUNT(*) FROM theme_sections WHERE theme_version_id=${version} AND page='${zone}'`);
/** Leaves nothing of what was made here. */
const forget = (themes) => {
    rows(`DELETE FROM theme_blocks WHERE theme_section_id IN (SELECT s.id FROM theme_sections s JOIN theme_versions v ON v.id=s.theme_version_id WHERE v.theme_id IN (${themes}))`);
    rows(`DELETE FROM theme_sections WHERE theme_version_id IN (SELECT id FROM theme_versions WHERE theme_id IN (${themes}))`);
    for (const table of ['experience_pages', 'theme_assets', 'theme_versions']) rows(`DELETE FROM ${table} WHERE theme_id IN (${themes})`);
    rows(`DELETE FROM themes WHERE id IN (${themes})`);
};
const file = (name, content) => { const place = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'i1-')), name); fs.writeFileSync(place, content); return place; };

const openMedia = async (key) => {
    const box = page.locator('#tb-inspector .tb-image', { has: page.locator(`[data-key="${key}"]`) }).last();
    await box.locator('button').nth(1).click();
    await page.locator('#tb-media.is-open').waitFor();
    await page.waitForFunction(() => document.querySelector('#tb-media-grid').children.length || document.getElementById('ts-media-said').textContent);
    await pause(400);
};

const groups = {
    themes: async () => {
        await step(['RT-3d66684cf7', address('GET', 'admin/theme/example')], 'the example of a theme file is downloaded and is a theme somebody can read', { status: 200, sections: true, isFile: true }, async () => {
            const answer = await page.request.get(`${BASE}/admin/theme/example`);
            const theme_ = await answer.json();

            return { status: answer.status(), sections: JSON.stringify(theme_).includes('"sections"'), isFile: /attachment; filename=.*\.json/.test(answer.headers()['content-disposition'] || '') };
        });
        await step(['EX-6e98c5a21b', 'RT-cfb995b1cf'], 'the theme a storefront works on is exported from the screen of the ready made themes', { name: true, sections: true }, async () => {
            await go(page, '/admin/app-builder/templates');
            const [saved] = await Promise.all([page.waitForEvent('download'), button('EX-6e98c5a21b').first().click()]);
            const version = Number(saved.suggestedFilename().match(/-v(\d+)\.json$/)[1]);
            const kept = JSON.parse(fs.readFileSync(await saved.path(), 'utf8'));
            const list = JSON.stringify(kept).match(/"type":/g).length;

            return { name: version > 0, sections: list >= many(`SELECT COUNT(*) FROM theme_sections WHERE theme_version_id=${version}`) };
        });
        await step('SC-203367d685', 'the screen of the ready made themes offers every starter with its picture, the file to bring in and the file to take away', { starters: true, pictures: true, takes: true, gives: true }, async () => {
            await go(page, '/admin/app-builder/templates');
            await page.waitForLoadState('load');
            const cards = page.locator('form[action$="/import-preset"]');
            await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            await pause(800);

            return { starters: await cards.count() >= 7, pictures: await page.locator('.card img[loading], .card img').evaluateAll((list) => list.filter((image) => /beauty|starter|lavkoo/.test(image.src)).every((image) => !image.complete || image.naturalWidth > 0)), takes: await button('FM-5b82faadbe').first().isVisible(), gives: await button('EX-6e98c5a21b').first().isVisible() };
        });
        for (const [form, where] of [['FM-5b82faadbe', '/admin/app-builder/templates'], ['FM-caefc190b0', '/admin/theme']]) {
            await step([form, 'RT-4c3b09ba71'], `a theme file brought in on ${where} becomes a new draft, and what customers see stays`, { status: 'draft', live: true, sections: true }, async () => {
                const content = await (await page.request.get(`${BASE}/admin/theme/example`)).json();
                const live = () => JSON.stringify(rows('SELECT id FROM theme_versions WHERE status="published" ORDER BY id'));
                const [was, last] = [live(), many('SELECT MAX(id) FROM theme_versions')];
                await go(page, where);
                const box = button(form).first();
                await box.locator('input[type=file]').setInputFiles(file('theme.json', JSON.stringify(content)));
                await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), box.locator('button[type=submit]').click()]);
                const made = many('SELECT MAX(id) FROM theme_versions');

                return { status: made > last && one(`SELECT status FROM theme_versions WHERE id=${made}`), live: live() === was, sections: many(`SELECT COUNT(*) FROM theme_sections WHERE theme_version_id=${made}`) === content.sections.length };
            });
        }
        await step('FM-910fac9c5f', 'a storefront without any design starts one with one press, and it is a draft', { was: 0, made: 1, status: 'draft', isStudio: true }, async () => {
            rows("UPDATE themes SET storefront_country='Z9' WHERE storefront_country='SY'");
            artisan('cache:clear');
            try {
                await go(page, '/admin/theme?storefront=SY');
                const was = many("SELECT COUNT(*) FROM themes WHERE storefront_country='SY'");
                await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), button('FM-910fac9c5f').first().locator('button[type=submit]').click()]);

                return { was, made: many("SELECT COUNT(*) FROM themes WHERE storefront_country='SY'"), status: one("SELECT v.status FROM theme_versions v JOIN themes t ON t.id=v.theme_id WHERE t.storefront_country='SY'"), isStudio: page.url().includes('/theme/builder') };
            } finally {
                forget(one("SELECT GROUP_CONCAT(id) FROM themes WHERE storefront_country='SY'") || 0);
                rows("UPDATE themes SET storefront_country='SY' WHERE storefront_country='Z9'");
                artisan('cache:clear');
                await go(page, '/admin/theme?storefront=SA');
            }
        });
        await step('FM-46bc21261a', 'another theme with a published version is shown to customers from the list, and the one they saw is put back', { shown: 1, others: 0, back: true }, async () => {
            await go(page, '/admin/theme?storefront=SA');
            const live = one('SELECT id FROM themes WHERE is_active=1 AND storefront_country IS NULL');
            const other = one(`SELECT id FROM themes WHERE id<>${live} AND storefront_country IS NULL ORDER BY id LIMIT 1`);
            const version = one(`SELECT id FROM theme_versions WHERE theme_id=${other} ORDER BY id LIMIT 1`);
            const was = one(`SELECT status FROM theme_versions WHERE id=${version}`);
            rows(`UPDATE theme_versions SET status='published', published_at=NOW() WHERE id=${version}`);
            await go(page, '/admin/theme?storefront=SA');
            const choose = async (id) => Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator(`[data-other-theme="${id}"] [data-feature="FM-46bc21261a"] button`).click()]);
            await choose(other);
            const shown = many(`SELECT is_active FROM themes WHERE id=${other}`);
            const others = many(`SELECT is_active FROM themes WHERE id=${live}`);
            await go(page, '/admin/theme?storefront=SA');
            await choose(live);
            rows(`UPDATE theme_versions SET status='${was}', published_at=NULL WHERE id=${version}`);

            return { shown, others, back: many(`SELECT is_active FROM themes WHERE id=${live}`) === 1 };
        });
        await step('FM-98c8766af4', 'a draft is given a day from the list of the themes, and the day is taken back', { kept: true, cancelled: null }, async () => {
            // The form is offered while the clockwork of the shop has run in the last minutes.
            rows("DELETE FROM business_settings WHERE type='scheduler_last_run_at'");
            rows("INSERT INTO business_settings (type,value,created_at,updated_at) VALUES ('scheduler_last_run_at',DATE_ADD(UTC_TIMESTAMP(), INTERVAL 3 HOUR),NOW(),NOW())");
            await go(page, '/admin/theme?storefront=SA');
            const form = button('FM-98c8766af4').locator('visible=true').first();
            const version = await form.locator('[name=version_id]').inputValue();
            await form.locator('[name=publish_at]').fill('2028-01-05T10:30');
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), form.locator('button[type=submit]').click()]);
            const kept = one(`SELECT publish_at FROM theme_versions WHERE id=${version}`);
            await go(page, '/admin/theme?storefront=SA');
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('form[action$="version/schedule"]:has([name=cancel]) button[type=submit]').first().click()]);

            return { kept: String(kept).startsWith('2028-01-05'), cancelled: one(`SELECT publish_at FROM theme_versions WHERE id=${version}`) };
        });
        await step('RT-7cf198ae3b', 'the front door of the app builder opens the home page of the app', { page: 'home', channel: 'customer_app' }, async () => {
            await go(page, '/admin/app-builder');
            const { searchParams } = new URL(page.url());

            return { page: searchParams.get('page'), channel: searchParams.get('channel') };
        });
    },
    builder: async () => {
        await studio.open({ version: draft });
        await step('BT-2f104fe55c', 'the tab of the sections comes back after the pages and the look', { away: [false, false], back: [true, true] }, async () => {
            const held = async () => [await isOpen('#tb-structure'), await page.getAttribute('#ts-tab-sections', 'aria-selected') === 'true'];
            await page.click('#ts-tab-look');
            const away = await held();
            await page.click('#ts-tab-sections');

            return { away, back: await held() };
        });
        await step('BT-d025c97552', 'the window of publishing is closed by its cross', [true, false], async () => {
            await page.click('#tb-publish');
            const was = await isOpen('#tb-publish-panel');
            await button('BT-d025c97552').click();

            return [was, await isOpen('#tb-publish-panel')];
        });
        await step(['BT-ec1d99b114'], 'the window of the phone is closed by its cross', [true, true, false], async () => {
            await answerTo('/preview/link', () => page.click('#tb-onphone'));
            await page.waitForFunction(() => document.querySelector('#tb-onphone-qr svg'));
            const was = [await isOpen('#tb-onphone-panel'), (await page.inputValue('#tb-onphone-url')).startsWith(BASE)];
            await button('BT-ec1d99b114').click();

            return [...was, await isOpen('#tb-onphone-panel')];
        });
        for (const [id, mode, other] of [['BT-b948271f84', 'dark', 'light'], ['BT-7e7472ee80', 'light', 'dark']]) {
            await step(id, `the preview is dressed ${mode}`, { mode, pressed: 'true', other: 'false', hasChanged: true }, async () => {
                await page.click(`#ts-mode [data-mode="${other}"]`);
                await pause(300);
                const frame = await frameOf('#tb-frame');
                const colour = () => frame.evaluate(() => getComputedStyle(document.documentElement).backgroundColor);
                const was = await colour();
                await button(id).click();
                await pause(300);

                return { mode: await frame.evaluate(() => document.documentElement.dataset.lkMode), pressed: await button(id).getAttribute('aria-pressed'), other: await page.getAttribute(`#ts-mode [data-mode="${other}"]`, 'aria-pressed'), hasChanged: was !== await colour() };
            });
        }
        await step('BT-3d7b7149e7', 'the preview goes back from the width of a phone to the width of a desktop', { was: true, now: 'desktop', isWider: true }, async () => {
            const wide = () => page.locator('.tb-stage').evaluate((stage) => stage.getBoundingClientRect().width);
            await page.click('[data-device="mobile"]');
            await pause(500);
            const narrow = await wide();
            const was = await page.locator('.tb-stage').getAttribute('data-device') === 'mobile';
            await button('BT-3d7b7149e7').click();
            await pause(500);

            return { was, now: await page.locator('.tb-stage').getAttribute('data-device'), isWider: await wide() > narrow };
        });
        await step(['BT-65dc96aa41', 'BT-facdd20122'], 'the library shows one family of components, and all of them again', { all: true, one: true, back: true }, async () => {
            await page.click('#tb-open-picker');
            const cards = () => page.locator('#tb-picker .tb-card:visible').count();
            const all = await cards();
            const family = button('BT-65dc96aa41').nth(1);
            const name = await family.getAttribute('data-family');
            await family.click();
            const shown = await page.locator('#tb-picker .tb-card:visible').evaluateAll((list, wanted) => [list.length, list.every((card) => card.dataset.category === wanted)], name);
            await button('BT-facdd20122').click();

            return { all: all > 20, one: shown[0] > 0 && shown[0] < all && shown[1], back: await cards() === all };
        });
        await step(['BT-619161c58c', 'BT-4e6a4aaeb7', 'BT-905d125afd'], 'the three shelves of the library show what they hold', { kept: true, ready: true, components: true }, async () => {
            const only_ = async (name) => await page.locator('#tb-picker [data-shelf-of]').evaluateAll((list) => list.filter((shelf) => !shelf.hidden).map((shelf) => shelf.dataset.shelfOf).join()) === name;
            await answerTo('/studio/parts', () => button('BT-619161c58c').click());
            await pause(300);
            const kept = await only_('kept') && await page.locator('#ts-kept').innerText() !== '';
            await answerTo('/studio/parts', () => button('BT-4e6a4aaeb7').click());
            await pause(300);
            const ready = await only_('ready') && await page.locator('#ts-ready .ts-part').count() > 0;
            await button('BT-905d125afd').click();

            return { kept, ready, components: await only_('components') && await page.locator('#tb-picker .tb-card:visible').count() > 20 };
        });
        await step('BT-73221a2f58', 'the library is closed by its cross', [true, false], async () => {
            const was = await isOpen('#tb-picker .tb-dialog');
            await page.locator('#tb-picker [data-close]').click();
            await pause(200);

            return [was, await isOpen('#tb-picker .tb-dialog')];
        });
        await step(['BT-89c420319f'], 'a copied section is pasted under the one that is open', { more: 1, type: true, follows: true }, async () => {
            const [, second] = await studio.rows();
            await studio.select(second.id);
            await answerTo('/parts/take', () => page.click('#ts-copy'));
            await pause(400);
            const before = sectionsOf(draft);
            await answerTo('/parts/put', () => button('BT-89c420319f').click());
            await studio.settled();
            await pause(800);
            const now = await studio.rows();
            const at = now.findIndex((row) => row.id === second.id);

            return { more: sectionsOf(draft) - before, type: now[at + 1].type === second.type, follows: one(`SELECT type FROM theme_sections WHERE id=${now[at + 1].id}`) === second.type };
        });
        await step('BT-00e12224a1', 'the copied section is put under the page by the key beside the library', { more: 1 }, async () => {
            await studio.open({ version: draft });
            const before = sectionsOf(draft);
            await answerTo('/parts/put', () => button('BT-00e12224a1').click());
            await pause(800);

            return { more: sectionsOf(draft) - before };
        });
        await step(['RT-9b7835b5d4'], 'a section kept by the team is forgotten again', { kept: 1, forgotten: 0, card: 0 }, async () => {
            const [first] = await studio.rows();
            await studio.select(first.id);
            await page.click('#ts-keep');
            const window_ = page.locator('.ts-ask, [role=dialog]:visible, dialog[open]').last();
            await window_.locator('input').first().fill('Kept by i1');
            await answerTo('/parts/keep', () => window_.locator('.tb-icon-btn--primary').click());
            const kept = many("SELECT COUNT(*) FROM theme_saved_parts WHERE name='Kept by i1'");
            await page.click('#tb-open-picker');
            await answerTo('/studio/parts', () => page.click('#tb-picker [data-shelf="kept"]'));
            const card = page.locator('#ts-kept .ts-part', { hasText: 'Kept by i1' });
            await answerTo('/parts/forget', () => card.locator('.tb-icon-btn--danger').click());
            await pause(500);
            const shown = await card.count();
            await page.click('#tb-picker [data-shelf="components"]');
            await page.locator('#tb-picker [data-close]').click();

            return { kept, forgotten: many("SELECT COUNT(*) FROM theme_saved_parts WHERE name='Kept by i1'"), card: shown };
        });
        await step(['BT-20a2f9497e'], 'a section that is not ready is named above the page, and its name opens it', { opened: true, title: true }, async () => {
            const id = await studio.add('category_showcase');
            await studio.saved();
            await studio.open({ version: draft });
            await page.locator('.tb-note--stop summary').first().click();
            await page.locator(`[data-tb-jump="${id}"]`).click();
            await page.waitForFunction((wanted) => String(window.themeBuilder.section()) === wanted, String(id));

            return { opened: true, title: await page.locator('#tb-actions').isVisible() };
        });
    },
    cards: async () => {
        await studio.open({ version: draft });
        const holder = one(`SELECT s.id FROM theme_sections s JOIN theme_blocks b ON b.theme_section_id=s.id WHERE s.theme_version_id=${draft} AND s.page='home' AND s.type<>'container' GROUP BY s.id HAVING COUNT(*)>2 ORDER BY s.sort_order LIMIT 1`);
        const cards = () => rows(`SELECT id,type,sort_order FROM theme_blocks WHERE theme_section_id=${holder} ORDER BY sort_order,id`).map(({ id }) => id);
        await studio.select(holder);
        await step('BT-45f9608f93', 'the tab of the content comes back after the design', { away: 'design', back: 'content', cards: true }, async () => {
            const at = () => page.locator('#tb-tabs [aria-selected="true"]').getAttribute('data-tab');
            await page.click('#tb-tabs [data-tab="design"]');
            const away = await at();
            await button('BT-45f9608f93').click();

            return { away, back: await at(), cards: await page.locator('#tb-inspector .tb-block').first().isVisible() };
        });
        await step('RT-9fbade1804', 'a card is added to a section', { more: 1 }, async () => {
            const before = cards();
            await answerTo('/block/add', () => page.locator('#tb-inspector [data-adds]').first().click());
            await pause(600);
            if (await page.locator('#tb-inspector .tb-back').count()) { await page.click('#tb-inspector .tb-back'); await pause(800); }

            return { more: cards().length - before.length };
        });
        await step(['RT-2b03d2cd15', 'RT-028ef579d8'], 'a card is opened with its own fields and made twice', { fields: true, more: 1, sameWords: true }, async () => {
            const before = cards();
            const schema = await answerTo('/block-schema', () => page.locator('#tb-inspector .tb-block .tb-block__label').first().click());
            const said = await schema.json();
            await page.locator('#tb-inspector .tb-back').waitFor();
            const fields = Object.keys(said.schema || {}).length > 0 && await page.locator('#tb-inspector [data-key]').count() > 0;
            await answerTo('/block/duplicate', () => page.locator('#tb-inspector > .tb-image__actions button').first().click());
            await pause(600);
            const added = cards().find((id) => !before.includes(id));

            return { fields, more: cards().length - before.length, sameWords: many(`SELECT COUNT(*) FROM theme_blocks a JOIN theme_blocks b ON a.settings=b.settings AND a.type=b.type WHERE a.id=${before[0]} AND b.id=${added}`) === 1 };
        });
        await step('RT-6e88457df6', 'a card is moved down with the keyboard and keeps its place', { moved: true }, async () => {
            const before = cards();
            await page.locator('#tb-inspector .tb-block .tb-block__label').first().focus();
            await answerTo('/block/reorder', () => page.keyboard.press('Alt+ArrowDown'));
            await pause(500);
            const now = cards();

            return { moved: now[0] === before[1] && now[1] === before[0] };
        });
        await step('RT-c92843b311', 'a card is taken off the section', { less: 1, gone: 0 }, async () => {
            const before = cards();
            const card = page.locator('#tb-inspector .tb-block').last();
            const id = await card.getAttribute('data-id');
            await answerTo('/block/delete', () => card.locator('.tb-item__eye').last().click());
            await pause(500);

            return { less: before.length - cards().length, gone: many(`SELECT COUNT(*) FROM theme_blocks WHERE id=${id}`) };
        });
        await step(['RT-54cdb61985', 'RT-8efe0d9a56'], 'a link is chosen by the name of a department and the server writes its address', { offered: true, address: true, kept: true }, async () => {
            const id = one(`SELECT id FROM theme_sections WHERE theme_version_id=${draft} AND page='home' AND type='hero_banner' ORDER BY sort_order LIMIT 1`);
            await studio.select(id);
            await page.locator('#tb-inspector .tb-block .tb-block__label').first().click();
            await page.locator('#tb-inspector .tb-back').waitFor();
            const box = page.locator('#tb-inspector .tb-link').first();
            await box.locator('select').first().selectOption('category');
            await box.locator('.tb-picker input[type=search]').click();
            const found = box.locator('.tb-picker__results button');
            await found.first().waitFor();
            const offered = await found.count() > 0;
            const composed = await (await answerTo('/link/compose', () => found.first().click())).json();
            await studio.saved();

            return { offered, address: /category_id=\d+/.test(composed.url), kept: many(`SELECT (SELECT COUNT(*) FROM theme_sections WHERE id=${id} AND JSON_SEARCH(settings,'one','${composed.url}') IS NOT NULL)+(SELECT COUNT(*) FROM theme_blocks WHERE theme_section_id=${id} AND JSON_SEARCH(settings,'one','${composed.url}') IS NOT NULL)`) > 0 };
        });
        await step('RT-ab0c61daa0', 'goods chosen by hand are written by their names when the section is opened again', { chosen: 2, names: true }, async () => {
            await studio.open({ version: draft });
            const id = await studio.add('compare_products');
            await pause(1500);
            const field = page.locator('#tb-inspector .tb-picker', { has: page.locator('[data-key="product_ids"]') }).first();
            for (const place of [0, 1]) {
                await field.locator('input[type=search]').click();
                const found = field.locator('.tb-picker__results button').nth(place);
                await found.waitFor();
                await found.click();
                await page.locator('#tb-inspector-title').click();
                await pause(400);
            }
            await studio.saved();
            const ids = await studio.holds('product_ids');
            await studio.open({ version: draft });
            const answer = await (await answerTo('/resource-labels', () => page.click(`#tb-structure .tb-item[data-id="${id}"] .tb-item__label`))).json();
            await pause(500);
            const chips = await page.locator('#tb-inspector .tb-picker__chip').allInnerTexts();

            return { chosen: ids.split(',').length, names: answer.options.length === 2 && answer.options.every(({ label }) => chips.some((chip) => chip.includes(label.trim().slice(0, 12)))) };
        });
    },
    media: async () => {
        await studio.open({ version: draft });
        const id = one(`SELECT id FROM theme_sections WHERE theme_version_id=${draft} AND page='home' AND type LIKE 'hero%' ORDER BY sort_order LIMIT 1`);
        await studio.select(id);
        let inCard = !await page.locator('#tb-inspector .tb-image:not(.tb-film)').count();
        if (inCard) { await page.locator('#tb-inspector .tb-block .tb-block__label').first().click(); await page.locator('#tb-inspector .tb-back').waitFor(); }
        const key = await page.locator('#tb-inspector .tb-image:not(.tb-film) [data-key]').first().getAttribute('data-key');
        await page.locator('#tb-inspector .tb-guide .media-guide').first().waitFor({ state: 'attached' });
        const assets = () => many(`SELECT COUNT(*) FROM theme_assets WHERE theme_id=${theme}`);
        await step(['BT-d2dc213820', 'BT-ef6bcdc189'], 'the shelf of the demonstration pictures opens, and the shelf of the shop\'s own comes back', { ready: true, mine: true }, async () => {
            await openMedia(key);
            await answerTo('/media/library', () => button('BT-d2dc213820').click());
            await pause(500);
            const ready = await page.locator('#tb-media-grid img').evaluateAll((list) => list.length > 5 && list.every((image) => image.src.includes('/lavkoo/beauty/')));
            await answerTo('/media/library', () => button('BT-ef6bcdc189').click());
            await pause(500);

            return { ready, mine: await page.locator('#tb-media-grid .tb-media-item').count() === Math.min(assets(), 60) && await button('BT-ef6bcdc189').getAttribute('aria-pressed') === 'true' };
        });
        await step('RT-b5cdb912d4', 'a demonstration picture is copied to the pictures of the theme, to be cropped', { more: 1, chosen: true }, async () => {
            const before = assets();
            await answerTo('/media/library', () => page.click('#ts-media-shelves [data-shelf="ready"]'));
            await pause(500);
            await page.locator('#tb-media-grid .tb-media-item').first().click();
            await answerTo('/media/adopt', () => page.click('#ts-media-adopt'));
            await pause(800);

            return { more: assets() - before, chosen: await page.locator('#ts-media-crop').isVisible() };
        });
        await step('RT-aeca5ea421', 'the words of a picture are kept', { words: 'A bottle on a table i1' }, async () => {
            await page.fill('#ts-media-words', 'A bottle on a table i1');
            await answerTo('/media/describe', () => page.locator('#ts-media-words').press('Tab'));

            return { words: one(`SELECT label FROM theme_assets WHERE theme_id=${theme} ORDER BY id DESC LIMIT 1`) };
        });
        await step(['BT-e7c2644a7c'], 'cropping wears the shape the field asks for, and pressing it again after a free frame puts the frame back in that shape', { offered: true, atOnce: 'true', freed: 'false', again: 'true', isInShape: true, quiet: '' }, async () => {
            await page.click('#ts-media-crop');
            const fits = button('BT-e7c2644a7c').first();
            const offered = await fits.isVisible();
            const atOnce = await fits.getAttribute('aria-pressed');
            await page.locator('#ts-crop-tools [data-shape="1"]').click();
            const freed = await fits.getAttribute('aria-pressed');
            await fits.click();
            const [wide, high] = (await page.locator('#ts-media-facts').innerText()).split('×').map((side) => Number(side.replace(/\D/g, '')));
            const wanted = Number(await fits.getAttribute('data-shape'));

            return { offered, atOnce, freed, again: await fits.getAttribute('aria-pressed'), isInShape: Math.abs(wide / high - wanted) / wanted < 0.02, quiet: studio.errors.join(' ') };
        });
        await step('BT-98ec39c7bb', 'cancelling a crop leaves the picture as it was', { tools: false, part: false, work: true, more: 0 }, async () => {
            const before = assets();
            await button('BT-98ec39c7bb').click();
            await pause(200);

            return { tools: await isOpen('#ts-crop-tools'), part: await isOpen('#ts-crop-part'), work: await isOpen('#ts-media-work'), more: assets() - before };
        });
        await step(['BT-e7c2644a7c'], 'the shape pressed while no picture is chosen, by a script or a reading aid, breaks nothing', { quiet: '' }, async () => {
            await page.click('#ts-media-shelves [data-shelf=""]');
            await pause(500);
            studio.errors.length = 0;
            await button('BT-e7c2644a7c').first().evaluate((element) => element.click());
            await pause(200);

            return { quiet: studio.errors.join(' ') };
        });
        await step('BT-6f3cb5dd23', 'a library longer than one page shows the rest of it when more is asked for', { first: true, more: true, hidden: false }, async () => {
            const asset = one(`SELECT id FROM theme_assets WHERE theme_id=${theme} ORDER BY id DESC LIMIT 1`);
            for (let copies = 0; copies < 70; copies += 1) rows(`INSERT INTO theme_assets (theme_id,label,path,disk,mime_type,size_bytes,created_at,updated_at) SELECT theme_id,'Copy i1',path,disk,mime_type,size_bytes,NOW(),NOW() FROM theme_assets WHERE id=${asset}`);
            try {
                await answerTo('/media/library', () => page.click('#ts-media-shelves [data-shelf=""]'));
                await pause(500);
                const first = await page.locator('#tb-media-grid .tb-media-item').count();
                await answerTo('/media/library', () => button('BT-6f3cb5dd23').click());
                await pause(500);

                return { first: first === 48, more: await page.locator('#tb-media-grid .tb-media-item').count() === assets(), hidden: await button('BT-6f3cb5dd23').isVisible() && assets() <= first * 2 };
            } finally { rows(`DELETE FROM theme_assets WHERE label='Copy i1'`); }
        });
        await step('BT-d9d7a5ac12', 'the window of the pictures is closed by its cross', [true, false], async () => {
            const was = await isOpen('#tb-media .tb-dialog');
            await button('BT-d9d7a5ac12').click();
            await pause(200);

            return [was, await isOpen('#tb-media .tb-dialog')];
        });
    },
    pictures: async () => {
        const assetOf = (words) => one(`SELECT id FROM theme_assets WHERE label='${words}' ORDER BY id DESC LIMIT 1`);
        const upload = async (where, words) => {
            await go(page, where);
            const form = page.locator('form[action$="/asset/upload"]').first();
            await form.evaluate((element) => { const holder = element.closest('details'); if (holder) holder.open = true; });
            await form.locator('input[type=file]').setInputFiles({ name: `${words}.png`, mimeType: 'image/png', buffer: picture(1200) });
            await form.locator('[name=label]').fill(words);
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), form.locator('button[type=submit]').click()]);
            await go(page, where);

            return assetOf(words);
        };
        await step('BT-4e2cdd9a8c', 'a picture of the theme pressed under the logo writes its address in the field of the logo', { filled: true }, async () => {
            const words = 'Logo i1';
            await upload('/admin/theme?storefront=SA', words);
            await go(page, '/admin/theme/settings');
            const key = page.locator('.js-pick-theme-asset[data-target="branding-logo"]').first();
            const url = await key.getAttribute('data-url');
            await key.click();

            return { filled: await page.inputValue('#branding-logo') === url && url !== '' };
        });
        for (const [form, where] of [['FM-2d9d5c63f8', '/admin/app-builder/media'], ['FM-4409a1d71b', '/admin/theme?storefront=SA']]) {
            await step([form, 'RT-203f3aa99c'], `a picture is taken out of the library on ${where}`, { was: 1, now: 0 }, async () => {
                const words = `Taken out ${form}`;
                const id = await upload(where, words);
                const was = many(`SELECT COUNT(*) FROM theme_assets WHERE id=${id}`);
                const box = page.locator(`[data-feature="${form}"]:has([name=id][value="${id}"])`);
                await box.evaluate((element) => { const holder = element.closest('details'); if (holder) holder.open = true; });
                await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), box.locator('button[type=submit]').click()]);

                return { was, now: many(`SELECT COUNT(*) FROM theme_assets WHERE id=${id}`) };
            });
        }
        await step(['BT-ffefa21bf0', 'RT-d113cb1f27'], 'a picture of the app\'s carousel is taken away', { more: 1, fewer: 1 }, async () => {
            const held = () => JSON.parse(one('SELECT images FROM app_carousel_settings LIMIT 1') || '[]').length;
            const before = held();
            await go(page, '/admin/app-carousel');
            const box = page.locator('form:has(input[type=file][name="images[]"])').first();
            await box.locator('input[type=file][name="images[]"]').first().setInputFiles({ name: 'carousel.png', mimeType: 'image/png', buffer: picture(900) });
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), box.locator('button[type=submit]:not([formaction])').last().click()]);
            await go(page, '/admin/app-carousel');
            const was = held();
            await button('BT-ffefa21bf0').first().click();
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('.swal2-confirm').click()]);

            return { more: was - before, fewer: was - held() };
        });
    },
    playground: async () => {
        await go(page, `/admin/theme/builder/components?version=${draft}`);
        await page.waitForLoadState('load');
        const frame = () => frameOf('#ts-play-frame');
        await page.waitForFunction(() => document.getElementById('ts-play-frame').contentDocument?.body?.innerText);
        /** Presses a key that draws the component again, and waits until it is drawn. */
        const redraws = async (key) => {
            await (await frame()).evaluate(() => { window.isTheOldOne = true; });
            await key.click();
            await page.waitForFunction(() => { const shown = document.getElementById('ts-play-frame'); return !shown.contentWindow.isTheOldOne && shown.contentDocument.readyState === 'complete' && shown.contentDocument.body?.children.length; });

            return frame();
        };
        const words = (inner) => inner.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim());
        const state = (name) => page.locator(`[data-choice="state"] [data-value="${name}"]`);
        await step('BT-b807b3f7ad', 'a component is drawn as it is when nothing was chosen, with long words, on a tablet and on a phone', { long: true, empty: true, back: true, devices: ['tablet', 'mobile', 'desktop'] }, async () => {
            const usual = await words(await redraws(page.locator('#ts-play [data-type="hero_banner"]')));
            const long = await words(await redraws(state('long')));
            const empty = await words(await redraws(state('empty')));
            const back = await words(await redraws(state('')));
            const devices = [];
            for (const device of ['tablet', 'mobile', 'desktop']) { await page.click(`[data-choice="device"] [data-value="${device}"]`); devices.push(await page.locator('.tb-stage').getAttribute('data-device')); }

            return { long: long.length > usual.length, empty: empty !== usual, back: back === usual, devices };
        });
        for (const [id, mode] of [['BT-4384c20823', 'dark'], ['BT-b409dfd655', 'light']]) {
            await step(id, `the component is dressed ${mode}`, { mode, pressed: 'true' }, async () => {
                await button(id).click();

                return { mode: await (await frame()).evaluate(() => document.documentElement.dataset.lkMode), pressed: await button(id).getAttribute('aria-pressed') };
            });
        }
        await step(['BT-22898e91fe', 'BT-87ff16d0d6'], 'the component is drawn as the app is sent it, and as the website shows it again', { app: true, web: true }, async () => {
            const surface = (inner) => new URL(inner.url()).search.includes('customer_app');

            return { app: surface(await redraws(button('BT-22898e91fe'))), web: !surface(await redraws(button('BT-87ff16d0d6'))) };
        });
        await step('BT-0156d8ff24', 'the motion is played from its beginning', { again: true }, async () => {
            return { again: await words(await redraws(button('BT-0156d8ff24'))) !== '' };
        });
    },
    rest: async () => {
        await step('BT-c8c6b8629a', 'the catalogue of the app builder shows one family of sections, and all of them again', { one: true, all: true }, async () => {
            await go(page, '/admin/app-builder/sections');
            const cards = () => page.locator('.ab-card:visible').count();
            const all = await cards();
            await page.locator('#ab-filters [data-family]').nth(2).click();
            const some = await cards();
            await button('BT-c8c6b8629a').click();

            return { one: some > 0 && some < all, all: await cards() === all };
        });
        await step(['SC-04b9e6e108', 'FL-1aa370dcd6'], 'the health of the shopfront says what is wrong with the server, and answers for another moment and another kind of shopper', { checks: true, moment: true, sections: true }, async () => {
            if (!many('SELECT COUNT(*) FROM customer_segments WHERE status=1')) rows("INSERT INTO customer_segments (name,`key`,status,rules,created_at,updated_at) VALUES ('Regulars','regulars',1,'[]',NOW(),NOW())");
            await go(page, '/admin/app-builder/health');
            const checks = await page.locator('[data-check]').count() > 0;
            const forms = button('FL-1aa370dcd6');
            await forms.first().locator('[name=at]').fill('2027-03-01T12:00');
            await Promise.all([page.waitForURL(/at=2027-03-01/), forms.first().locator('button').click()]);
            const moment = (await page.locator('body').innerText()).includes('2027-03-01 12:00');
            const segment = page.locator('form:has([name=as_segment])');
            const key = await segment.locator('option').evaluateAll((list) => list.map((option) => option.value).filter(Boolean)[0]);
            await segment.locator('select').selectOption(key);
            await Promise.all([page.waitForURL(/as_segment=/), segment.locator('button').click()]);
            const live = many("SELECT COUNT(*) FROM theme_sections WHERE page='home' AND theme_version_id=(SELECT MAX(v.id) FROM theme_versions v JOIN themes t ON t.id=v.theme_id WHERE t.is_active=1 AND t.storefront_country IS NULL AND v.status='published')");

            return { checks, moment, sections: await page.locator('.k-shownto > li').count() === live };
        });
        await step(['RT-1ee34b0a10', 'RT-45263dd3f8'], 'a draft is looked at on the shopfront by the one who works on it, by nobody else, and the look ends when it is ended', { mine: true, others: true, ended: true }, async () => {
            const word = 'Looked at by i1';
            rows(`UPDATE theme_sections SET settings=JSON_SET(settings,'$.title','${word}') WHERE theme_version_id=${draft} AND page='home' AND JSON_EXTRACT(settings,'$.title') IS NOT NULL`);
            await go(page, `/admin/theme/builder?version=${draft}`);
            const token = await page.locator('meta[name="_token"], meta[name="csrf-token"]').first().getAttribute('content');
            const started = await page.request.post(`${BASE}/admin/theme/builder/preview/start`, { form: { _token: token, version_id: draft } });
            const shop = started.url();
            const reads = async (someone) => (await (await someone.request.get(shop)).text()).includes(word);
            const mine = await reads(page);
            const stranger = await visitor(page.context().browser());
            const others = !(await reads(stranger));
            await stranger.context().close();
            await go(page, `/admin/theme/builder?version=${draft}`);
            // The page inside the editor reads the same session while it is being drawn.
            await page.waitForLoadState('networkidle');
            await Promise.all([page.waitForURL((url) => url.pathname.endsWith('/admin/theme'), { waitUntil: 'domcontentloaded' }), page.locator('a[href$="/preview/stop"]').click()]);

            return { mine, others, ended: !(await reads(page)) && await page.locator('a[href$="/preview/stop"]').count() === 0 };
        });
    },
};

(async () => {
    const browser = await launch();
    page = await signIn(browser, 'owner');
    page.setDefaultTimeout(12000);
    page.setDefaultNavigationTimeout(60000);
    page.on('dialog', (dialog) => dialog.accept());
    studio = new Studio(page);

    await go(page, '/admin/theme?storefront=SA');
    const form = page.locator('form:has(#new-theme-name)');
    await form.locator('#new-theme-name').fill(`Workbench ${Date.now()}`);
    await form.locator('#new-theme-starter').selectOption({ index: 1 });
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), form.locator('button[type=submit]').click()]);
    theme = one('SELECT MAX(id) FROM themes');
    draft = one(`SELECT id FROM theme_versions WHERE theme_id=${theme} AND status='draft' ORDER BY id DESC LIMIT 1`);

    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); } }
    forget(theme);
    if (studio.errors.length) console.log(`the studio said: ${[...new Set(studio.errors)].join(' | ').slice(0, 600)}`);
    console.log(`${count()} checks, ${faults().length} faults`);
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
