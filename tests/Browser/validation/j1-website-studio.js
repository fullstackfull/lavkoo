// The controls the redesign gave the website, the theme builder and the parts the panels share, each used as a person uses it and held to the row, the file or the page that follows.
//
//   w js j1-website-studio.js [--record] [--only=stage,till,…] [--steps=BT-…]      (a world whose templates `scripts/validation/mark.php` has marked and that `scripts/validation/occasions.php` has furnished)
const fs = require('fs');
const os = require('os');
const path = require('path');
const { BASE, PASSWORD, launch, signIn, visitor, go: open, rows, artisan, judge } = require('./lib');
const { inThePanel, seller, signInToTheApp } = require('./panels');
const { picture } = require('./pictures');
const { Studio } = require('./studio');
const S = require('./shopper');

const said = (name) => (process.argv.find((word) => word.startsWith(`--${name}=`)) || '').split('=')[1]?.split(',');
const only = said('only');
const onlySteps = said('steps');
const { check, faults, count } = judge('j1-website-studio', { market: 'SA' });
const one = (sql) => { const row = rows(sql)[0]; const value = row ? Object.values(row)[0] : null; return value === null ? null : String(value); };
const number = (sql) => Number(one(sql));
const quoted = (value) => (value === null ? 'NULL' : `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`);
const HER = 1;
let page;
let browser;
let role = 'employee';
let device = 'desktop 1440';
let undo = [];

const go = async (address) => { await open(page, address).catch(async (fault) => { if (!String(fault).includes('ERR_ABORTED')) throw fault; await page.waitForTimeout(1500); await open(page, address); }); await page.waitForFunction(() => document.readyState === 'complete', null, { timeout: 30000 }).catch(() => {}); };
const pause = (time) => page.waitForTimeout(time);
const button = (id) => page.locator(`[data-feature="${id}"]`);
const seen = (id) => button(id).locator('visible=true').first();
const isShown = (selector) => page.locator(selector).locator('visible=true').count().then((many) => many > 0);
const until = async (read, wanted, time = 9000) => {
    for (const end = Date.now() + time; ;) {
        const found = await read();
        if (JSON.stringify(found) === JSON.stringify(wanted) || Date.now() > end) return found;
        await pause(250);
    }
};
const step = async (id, scenario, expected, act, facts = {}) => {
    const ids = [id].flat();
    if (onlySteps && !ids.some((name) => onlySteps.includes(name))) return;
    let found;
    try { found = await act(); } catch (fault) { found = `stopped: ${`${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380)}`; }
    check(scenario, ids.map((name) => ['id', name]), expected, found, { role, device, ...facts });
};
const follow = (act) => Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }), act()]);
const setting = (type, value) => {
    const [was] = rows(`SELECT value FROM business_settings WHERE type='${type}'`);
    rows(was ? `UPDATE business_settings SET value=${quoted(value)} WHERE type='${type}'` : `INSERT INTO business_settings (type,value,created_at,updated_at) VALUES ('${type}',${quoted(value)},NOW(),NOW())`);
    undo.push(() => { rows(was ? `UPDATE business_settings SET value=${quoted(was.value)} WHERE type='${type}'` : `DELETE FROM business_settings WHERE type='${type}'`); artisan('cache:clear'); });
    artisan('cache:clear');
};
const file = (name, content) => { const place = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'j1-')), name); fs.writeFileSync(place, content); return place; };
const copied = async (press) => { await page.evaluate(() => navigator.clipboard.writeText('')); await press(); await pause(500); return page.evaluate(() => navigator.clipboard.readText()); };
const inTheOffice = async () => { page = await signIn(browser, 'owner'); role = 'employee'; page.setDefaultTimeout(12000); await page.context().grantPermissions(['clipboard-read', 'clipboard-write']); page.on('dialog', (box) => box.accept()); };

/** The website: signed in as the first customer of the market, or as anybody, on a desk or on a phone. */
const inTheShop = async ({ her = false, phone = false } = {}) => {
    await page?.context().close().catch(() => {});
    page = await visitor(browser, phone ? { width: 390, height: 844 } : {});
    page.setDefaultTimeout(12000);
    page.setDefaultNavigationTimeout(60000);
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
    [role, device] = [her ? 'customer' : 'visitor', phone ? 'phone 390' : 'desktop 1440'];
    if (her) await S.signInOnTheSite(page, 'SA');
};
const emptyTheBasket = () => rows(`DELETE FROM carts WHERE customer_id=${HER} AND is_guest=0`);
/** Presses a network and reads which address it would open: whether it is the network, and whether it carries the page. */
const passedOn = async (key, network, slug) => {
    await page.evaluate(() => { window.asked = ''; window.open = (address) => { window.asked = String(address); return null; }; });
    await key.first().click();
    await page.waitForFunction(() => window.asked, null, { timeout: 5000 });
    const asked = await page.evaluate(() => window.asked);

    return [asked.includes(`//${network}`) || asked.includes(`.${network}`), decodeURIComponent(asked).includes(slug)];
};

const sectionsOf = (version, where = '') => number(`SELECT COUNT(*) FROM theme_sections WHERE theme_version_id=${version} ${where}`);
/** Leaves nothing of the themes that were made here. */
const forget = (themes) => {
    rows(`DELETE FROM theme_blocks WHERE theme_section_id IN (SELECT s.id FROM theme_sections s JOIN theme_versions v ON v.id=s.theme_version_id WHERE v.theme_id IN (${themes}))`);
    rows(`DELETE FROM theme_sections WHERE theme_version_id IN (SELECT id FROM theme_versions WHERE theme_id IN (${themes}))`);
    for (const table of ['experience_pages', 'theme_assets', 'theme_versions']) rows(`DELETE FROM ${table} WHERE theme_id IN (${themes})`);
    rows(`DELETE FROM themes WHERE id IN (${themes})`);
};
const newestTheme = () => number('SELECT MAX(id) FROM themes');
const newestDraft = (theme) => number(`SELECT MAX(id) FROM theme_versions WHERE status='draft' AND theme_id=${theme}`);
const stateOf = (version) => one(`SELECT status FROM theme_versions WHERE id=${version}`);

const groups = {
    /** A theme is made, published, worn, copied, brought back and carried to another market, all of it on a theme made here. */
    stage: async () => {
        await inTheOffice();
        const [worn, last] = [number('SELECT id FROM themes WHERE is_active=1 AND storefront_country IS NULL'), newestTheme()];
        undo.push(() => { rows(`UPDATE themes SET is_active=(id=${worn}) WHERE storefront_country IS NULL`); const made = one(`SELECT GROUP_CONCAT(id) FROM themes WHERE id>${last}`); if (made) forget(made); artisan('cache:clear'); });
        const studio = new Studio(page);
        const name = `Atelier ${Date.now()}`;
        await step('FM-c69c295525', 'a new theme is made by its name in the workshop, as a draft of the market on the screen', { made: 1, active: '0', status: 'draft' }, async () => {
            await go('/admin/theme?storefront=SA');
            const form = button('FM-c69c295525');
            await form.locator('[name=name]').fill(name);
            await follow(() => form.locator('button[type=submit]').click());
            const theme = newestTheme();

            return { made: number(`SELECT COUNT(*) FROM themes WHERE name='${name}' AND id=${theme}`), active: one(`SELECT is_active FROM themes WHERE id=${theme}`), status: one(`SELECT status FROM theme_versions WHERE theme_id=${theme}`) };
        });
        const lab = newestTheme();
        if (lab === last) return;
        const first = newestDraft(lab);
        await studio.open({ version: first });
        await studio.add('rich_text');
        await studio.saved();
        await step('BT-9ad948b203', 'the tab of the look puts its groups in the place of the sections', { was: [true, false], now: [false, true], says: 'true' }, async () => {
            const held = async () => [await isShown('#tb-structure'), await isShown('#ts-groups')];
            const was = await held();
            await seen('BT-9ad948b203').click();
            const now = await held();
            const says = await button('BT-9ad948b203').getAttribute('aria-selected');
            await page.click('#ts-tab-sections');

            return { was, now, says };
        });
        await step('BT-20a2f9497e', 'the note of what is not ready leads to the section it names', true, async () => {
            await studio.open({ version: first });
            await page.locator('.tb-note--stop summary').click();
            const jump = seen('BT-20a2f9497e');
            const wanted = await jump.getAttribute('data-tb-jump');
            await jump.click();

            return until(() => page.evaluate((id) => String(window.themeBuilder.section()) === id, wanted), true);
        });
        await step('BT-13b03d605d', 'a banner that this home page would lose gets a section of its own by the key of the note', { more: 1, kind: 'store_banner', holds: true, gone: 0 }, async () => {
            await studio.open({ version: first });
            const was = sectionsOf(first);
            await page.locator('#tb-gap-note summary').click();
            const key = seen('BT-13b03d605d');
            const banner = await key.getAttribute('data-banner-type');
            await key.click();
            const more = await until(() => sectionsOf(first) - was, 1);
            const [row] = rows(`SELECT type, settings FROM theme_sections WHERE theme_version_id=${first} ORDER BY id DESC LIMIT 1`);
            await until(async () => JSON.parse(one(`SELECT settings FROM theme_sections WHERE theme_version_id=${first} ORDER BY id DESC LIMIT 1`)).banner_type, banner);
            const holds = JSON.parse(one(`SELECT settings FROM theme_sections WHERE theme_version_id=${first} ORDER BY id DESC LIMIT 1`)).banner_type === banner;
            await studio.open({ version: first });

            return { more, kind: row.type, holds, gone: await page.locator(`[data-banner-type="${banner}"]`).count() };
        });
        await step('BT-3652711f71', 'the builder is seen through the eyes of the app, and the preview is the one of the app', { was: 'web', now: 'customer_app', preview: true }, async () => {
            const channel = () => page.getAttribute('.tb-app', 'data-channel');
            const was = await channel();
            await follow(() => seen('BT-3652711f71').click());
            await studio.ready();

            return { was, now: await channel(), preview: page.url().includes('customer_app') && await button('BT-3652711f71').evaluate((link) => link.classList.contains('is-active')) };
        });
        // Whatever is not ready is taken out, so that the version may go out.
        rows(`DELETE FROM theme_sections WHERE theme_version_id=${first} AND type NOT IN ('store_banner')`);
        artisan('cache:clear');
        await step('FM-88d5151978', 'the note of the builder publishes the version, and the theme customers see stays the one it was', { status: 'published', worn: String(worn) }, async () => {
            await studio.open({ version: first });
            await page.locator('.tb-golive summary').click();
            await follow(() => button('FM-88d5151978').locator('button[type=submit]').click());

            return { status: stateOf(first), worn: one('SELECT GROUP_CONCAT(id) FROM themes WHERE is_active=1 AND storefront_country IS NULL') };
        });
        await step('FM-e0aa2ed7db', 'the note of the builder shows a published theme to the customers', { worn: String(lab), before: false, home: ['store_banner'], ofIt: true }, async () => {
            // Whoever works in the studio is shown the version they looked at last, so a customer is asked. The banner of a campaign that is running stands on every home page and belongs to no theme.
            const shown = async () => { const home = await visitor(browser); await home.goto(`${BASE}/`, { waitUntil: 'domcontentloaded' }); const all = await home.locator('.tbs[data-tb-section]:not([data-tb-section=""])').evaluateAll((parts) => parts.map((part) => [part.dataset.tbSection, part.className.match(/tbs-([a-z_]+)/)[1]])); await home.context().close(); return all; };
            const isOfIt = (sections) => sections.length > 0 && sections.every(([id]) => number(`SELECT COUNT(*) FROM theme_sections WHERE id=${Number(id)} AND theme_version_id=(SELECT id FROM theme_versions WHERE theme_id=${lab} AND status='published')`) === 1);
            const before = isOfIt(await shown());
            await studio.open({ version: first });
            await page.locator('.tb-golive summary').click();
            await follow(() => button('FM-e0aa2ed7db').locator('button[type=submit]').click());
            const now = await shown();

            return { worn: one('SELECT GROUP_CONCAT(id) FROM themes WHERE is_active=1 AND storefront_country IS NULL'), before, home: now.map(([, type]) => type), ofIt: isOfIt(now) };
        });
        await step('FM-130b2abebf', 'the version customers see is copied into a draft that holds the same sections', { more: 1, status: 'draft', same: true, live: 'published' }, async () => {
            const was = number(`SELECT COUNT(*) FROM theme_versions WHERE theme_id=${lab}`);
            await go('/admin/theme?storefront=SA');
            await follow(() => button('FM-130b2abebf').locator('button[type=submit]').first().click());
            const draft = newestDraft(lab);

            return { more: number(`SELECT COUNT(*) FROM theme_versions WHERE theme_id=${lab}`) - was, status: stateOf(draft), same: sectionsOf(draft) === sectionsOf(first) && draft > first, live: stateOf(first) };
        });
        await step('BT-acb97471ae', 'the two frames show the draft that waits, and what customers see again', { draft: true, live: true, pressed: ['false', 'true'] }, async () => {
            await go('/admin/theme?storefront=SA');
            const keys = button('BT-acb97471ae');
            const frame = () => page.locator('[data-k-shopframe=web] iframe').getAttribute('src');
            const wanted = [await keys.nth(0).getAttribute('data-k-shop-web'), await keys.nth(1).getAttribute('data-k-shop-web')];
            await keys.nth(1).click();
            const draft = await until(frame, wanted[1]) === wanted[1] && wanted[0] !== wanted[1] && (await page.request.get(wanted[1])).ok();
            const pressed = await keys.evaluateAll((all) => all.map((key) => key.getAttribute('aria-pressed')));
            await keys.nth(0).click();

            return { draft, live: await until(frame, wanted[0]) === wanted[0], pressed };
        });
        await step('BT-f296805cba', 'the draft in the frame is opened in a window of its own', [true, true], async () => {
            await button('BT-acb97471ae').nth(1).click();
            const wanted = await button('BT-acb97471ae').nth(1).getAttribute('data-k-shop-web');
            const [other] = await Promise.all([page.context().waitForEvent('page'), page.locator('[data-k-shop-open]').click()]);
            await other.waitForLoadState('domcontentloaded');
            const found = [other.url() === new URL(wanted).href, await other.locator('.lk-top').count() > 0];
            await other.close();

            return found;
        });
        await step('EX-189b2831f3', 'the file of the theme holds the sections of the version customers see', { status: true, sections: true }, async () => {
            const [saved] = await Promise.all([page.waitForEvent('download'), seen('EX-189b2831f3').click()]);
            const kept = JSON.parse(fs.readFileSync(await saved.path(), 'utf8'));

            return { status: /\.json$/.test(saved.suggestedFilename()), sections: kept.sections.length === sectionsOf(first) && kept.sections.every((section) => section.type === 'store_banner') };
        });
        await step('FM-7ee1147e56', 'the draft goes to the customers with the note of what changed, and the version before it is kept', { status: 'published', note: 'A new season', before: 'archived' }, async () => {
            const draft = newestDraft(lab);
            await go('/admin/theme?storefront=SA');
            const form = button('FM-7ee1147e56');
            await form.locator('[name=change_note]').fill('A new season');
            await follow(() => form.locator('button[type=submit]').click());

            return { status: stateOf(draft), note: one(`SELECT change_note FROM theme_versions WHERE id=${draft}`), before: stateOf(first) };
        });
        await step('FM-5139d1339f', 'the version that was put away is brought back into a new draft, and what customers see stays', { status: 'draft', isNew: true, same: true, live: 1 }, async () => {
            const was = number('SELECT MAX(id) FROM theme_versions');
            await go('/admin/theme?storefront=SA');
            await follow(() => button('FM-5139d1339f').first().locator('button[type=submit]').click());
            const draft = newestDraft(lab);

            return { status: stateOf(draft), isNew: draft > was, same: sectionsOf(draft) === sectionsOf(first), live: number(`SELECT COUNT(*) FROM theme_versions WHERE theme_id=${lab} AND status='published'`) };
        });
        await step('FM-98c8766af4', 'the draft is given a day and an hour, and the day is taken back', { kept: true, cancelled: null }, async () => {
            const draft = newestDraft(lab);
            // The form is offered while the clockwork of the shop has run in the last minutes.
            setting('scheduler_last_run_at', one('SELECT DATE_ADD(UTC_TIMESTAMP(), INTERVAL 3 HOUR)'));
            await go('/admin/theme?storefront=SA');
            await seen('FM-98c8766af4').locator('[name=publish_at]').fill('2028-01-05T10:30');
            await follow(() => seen('FM-98c8766af4').locator('button[type=submit]').click());
            const kept = one(`SELECT publish_at FROM theme_versions WHERE id=${draft}`);
            await go('/admin/theme?storefront=SA');
            await follow(() => page.locator('form[action$="version/schedule"]:has([name=cancel]) button[type=submit]').click());

            return { kept: String(kept).startsWith('2028-01-05'), cancelled: one(`SELECT publish_at FROM theme_versions WHERE id=${draft}`) };
        });
        await step('FM-709bd8ae7e', 'the theme becomes a draft of another market, and what that market shows stays', { market: 'KW', status: 'draft', same: true, worn: true }, async () => {
            const shown = () => one("SELECT GROUP_CONCAT(v.id) FROM theme_versions v JOIN themes t ON t.id=v.theme_id WHERE t.storefront_country='KW' AND v.status='published'");
            const [was, before] = [shown(), number('SELECT MAX(id) FROM theme_versions')];
            await go('/admin/theme?storefront=SA');
            const form = button('FM-709bd8ae7e');
            await form.locator('[name=market]').selectOption('KW');
            await follow(() => form.locator('button[type=submit]').click());
            const [made] = rows(`SELECT v.id, v.status, t.storefront_country AS market, t.id AS theme FROM theme_versions v JOIN themes t ON t.id=v.theme_id WHERE v.id>${before} ORDER BY v.id DESC LIMIT 1`);
            const live = number(`SELECT id FROM theme_versions WHERE theme_id=${lab} AND status='published'`);
            const found = { market: made?.market, status: made?.status, same: sectionsOf(made?.id || 0) === sectionsOf(live), worn: shown() === was };
            if (made && Number(made.theme) <= last) undo.push(() => { rows(`DELETE FROM theme_sections WHERE theme_version_id=${made.id}`); rows(`DELETE FROM theme_versions WHERE id=${made.id}`); });

            return found;
        });
        await step('FM-2db4be6a11', 'a picture is laid on the shelf of the theme under its name', { more: 1, label: 'J1 rose', mime: true }, async () => {
            const kept = () => number(`SELECT COUNT(*) FROM theme_assets WHERE theme_id=${lab}`);
            const was = kept();
            await go('/admin/theme?storefront=SA');
            const form = button('FM-2db4be6a11').first();
            await form.locator('[name=asset]').setInputFiles({ name: 'rose.png', mimeType: 'image/png', buffer: picture(900) });
            await form.locator('[name=label]').fill('J1 rose');
            await follow(() => form.locator('button[type=submit]').click());
            const [row] = rows(`SELECT label, mime_type AS mime FROM theme_assets WHERE theme_id=${lab} ORDER BY id DESC LIMIT 1`);

            return { more: kept() - was, label: row?.label, mime: /^image\//.test(row?.mime) };
        });
        for (const [id, address] of [['BT-74e7dab391', '/admin/theme?storefront=SA'], ['BT-ab328da29e', '/admin/app-builder/media?storefront=SA']]) {
            await step(id, `the address of a picture is copied on ${address.split('?')[0]}, and the picture stands there`, [true, true], async () => {
                await go(address);
                const words = await copied(() => seen(id).click());
                const answer = words.startsWith('http') || words.startsWith('/') ? await page.request.get(new URL(words, BASE).href) : null;

                return [words !== '', Boolean(answer?.ok()) && /^image\//.test(answer.headers()['content-type'])];
            });
        }
        await step('FM-4409a1d71b', 'a picture is taken off the shelf of the theme', { fewer: 1, file: 404 }, async () => {
            await go('/admin/theme?storefront=SA');
            const [row] = rows(`SELECT id FROM theme_assets WHERE theme_id=${lab} ORDER BY id DESC LIMIT 1`);
            const address = await button('BT-74e7dab391').first().getAttribute('data-k-copy');
            const form = button('FM-4409a1d71b').filter({ has: page.locator(`[name=id][value="${row.id}"]`) });
            await follow(() => form.locator('button[type=submit]').click());

            return { fewer: 1 - number(`SELECT COUNT(*) FROM theme_assets WHERE id=${row.id}`), file: (await page.request.get(new URL(address, BASE).href)).status() };
        });
        await step('BT-96a4e26707', 'the empty phone opens the window of a new page, and the page is made', { was: false, open: true, made: 1 }, async () => {
            await go('/admin/app-builder/pages?storefront=SA');
            const was = await isShown('#ab-new-page');
            await seen('BT-96a4e26707').click();
            await pause(700);
            const isOpen = await isShown('#ab-new-page');
            const slug = `j1-${Date.now()}`;
            await page.fill('#ab-title', 'J1 page');
            await page.fill('#ab-slug', slug);
            await follow(() => page.locator('#ab-new-page button[type=submit]').click());
            const made = number(`SELECT COUNT(*) FROM experience_pages WHERE slug='${slug}'`);
            rows(`DELETE FROM experience_pages WHERE slug='${slug}'`);

            return { was, open: isOpen, made };
        });
    },
    /** The carousel of the app: its pictures, its lines and their order. */
    carousel: async () => {
        await inTheOffice();
        const [was] = rows('SELECT * FROM app_carousel_settings ORDER BY id LIMIT 1');
        undo.push(() => rows(was ? `UPDATE app_carousel_settings SET images=${quoted(was.images)}, texts=${quoted(was.texts)} WHERE id=${was.id}` : 'DELETE FROM app_carousel_settings'));
        const kept = (what) => JSON.parse(one(`SELECT ${what} FROM app_carousel_settings ORDER BY id LIMIT 1`) || '[]');
        const send = () => follow(() => page.locator('form[data-k-turning] .btn-primary[type=submit]').click());
        const lines = () => page.locator('#carousel-texts [name="texts[]"]');
        await step('BT-8c1a383b11', 'the key gives one more line, and what is written in it is kept', { more: 1, kept: ['One', 'Two', 'Three'] }, async () => {
            await go('/admin/app-carousel');
            await lines().first().fill('One');
            const before = await lines().count();
            await seen('BT-8c1a383b11').click();
            const more = await lines().count() - before;
            await lines().nth(1).fill('Two');
            await seen('BT-8c1a383b11').click();
            await lines().nth(2).fill('Three');
            await page.locator('#carousel-images').setInputFiles(['a', 'b', 'c'].map((name, at) => ({ name: `${name}.png`, mimeType: 'image/png', buffer: picture(700 + at * 40) })));
            await send();

            return { more, kept: kept('texts') };
        });
        for (const [id, about, at, wanted] of [['BT-57e223a001', 'a line goes up one place', 2, ['One', 'Three', 'Two']], ['BT-e33d32be61', 'a line goes down one place', 0, ['Three', 'One', 'Two']], ['BT-9f63ac7fd4', 'a line is taken away', 1, ['Three', 'Two']]]) {
            await step(id, `${about}, and the app is told so`, wanted, async () => {
                await go('/admin/app-carousel');
                await button(id).locator('visible=true').nth(at).click();
                await send();

                return kept('texts');
            });
        }
        const here = () => page.evaluate(() => [...document.querySelectorAll('[data-k-dots] > *')].findIndex((dot) => dot.classList.contains('is-here')));
        await step(['BT-d7294c9a1b', 'BT-73513eb3f2'], 'the pictures turn to the next one and back', [0, 1, 0], async () => {
            await go('/admin/app-carousel');
            await pause(800);
            const first = await here();
            await button('BT-d7294c9a1b').click();
            const next = await until(here, 1);
            await button('BT-73513eb3f2').click();

            return [first, next, await until(here, 0)];
        });
        await step('BT-a4d7445c60', 'a small picture brings itself into the window of the phone', 2, async () => {
            await button('BT-a4d7445c60').nth(2).click();

            return until(here, 2);
        });
        await step('BT-ffefa21bf0', 'a picture is taken out of the carousel after it was asked', { asked: true, fewer: 1, gone: true }, async () => {
            await go('/admin/app-carousel');
            const before = kept('images');
            const key = button('BT-ffefa21bf0').nth(1);
            const image = await key.getAttribute('value');
            await key.click();
            await pause(600);
            const sure = page.locator('.swal2-confirm, [data-k-sure], dialog[open] button').locator('visible=true').first();
            const asked = await sure.count() > 0;
            await follow(() => sure.click());

            return { asked, fewer: before.length - kept('images').length, gone: !kept('images').includes(image) };
        });
    },
    /** The counter of both panels: the good that is scanned, one more and one less, what is let go of the bill, and the good that is put back. */
    till: async () => {
        // The window that tells of a new order would stand before the till.
        rows('UPDATE orders SET checked=1 WHERE checked=0');
        for (const [panel, address] of [['admin', '/admin/pos'], ['vendor', '/vendor/pos']]) {
            if (panel === 'admin') await inTheOffice(); else { await page.context().close(); page = await inThePanel(browser, 'seller1.sa@world.test'); page.setDefaultTimeout(12000); role = 'shop owner'; }
            const [goods] = rows(`SELECT id, code, name FROM products WHERE ${panel === 'admin' ? "added_by='admin'" : "added_by='seller' AND user_id=1"} AND storefront_country='SA' AND status=1 AND request_status=1 AND product_type='physical' AND variation='[]' AND current_stock>20 AND unit_price>30 ORDER BY id LIMIT 1`);
            const [ticket] = rows(`SELECT * FROM coupons WHERE coupon_type='discount_on_purchase' AND storefront_country='SA' LIMIT 1`);
            const code = `J1TILL${panel.toUpperCase()}`;
            rows(`DELETE FROM coupons WHERE code='${code}'`);
            const fields = { ...ticket, code, title: code, coupon_bearer: panel === 'admin' ? 'inhouse' : 'seller', seller_id: panel === 'admin' ? null : 1, customer_id: 0, discount: 7, discount_type: 'amount', min_purchase: 10, max_discount: 0, status: 1, limit: 50, start_date: '2026-01-01', expire_date: '2028-01-01' };
            delete fields.id;
            rows(`INSERT INTO coupons (${Object.keys(fields).map((name) => `\`${name}\``).join(',')}) VALUES (${Object.values(fields).map(quoted).join(',')})`);
            undo.push(() => rows(`DELETE FROM coupons WHERE code='${code}'`));
            const figure = (words) => Number(String(words).replace(/[^\d.]/g, ''));
            const total = async () => figure(await page.locator('.k-bill__total dd').innerText());
            const many = () => page.locator('.k-bill .product-qty').first().inputValue({ timeout: 2000 }).then(Number, () => 0);
            const put = async () => { await page.locator('#quick-view.show .quick-view-modal-add-cart-button:not([disabled])').click(); await until(many, 1); await pause(700); await page.locator('#quick-view.show [data-bs-dismiss]').first().click({ timeout: 2500 }).catch(() => {}); await pause(600); };
            const find = async () => {
                await page.fill('#search', '');
                await page.locator('#search').pressSequentially(String(goods.code), { delay: 40 });
                await page.locator(`#pos-search-box .action-select-search-product[data-id="${goods.id}"], #quick-view.show`).first().waitFor();
                if (await isShown('#quick-view.show')) return 'opened by its code';
                await page.locator(`#pos-search-box .action-select-search-product[data-id="${goods.id}"]`).click();
                await page.locator('#quick-view.show .quick-view-modal-add-cart-button').waitFor();

                return 'pressed';
            };
            await go(`${address}/clear-cart-ids`);
            await go(address);
            await step('BT-b0d096c38b', `${panel}: a good that was found by the search is pressed and lies in the hand`, [true, String(goods.id)], async () => {
                await page.fill('#search', '');
                await page.locator('#search').pressSequentially(goods.name.slice(0, 14), { delay: 40 });
                const row = page.locator(`#pos-search-box .action-select-search-product`).first();
                await row.waitFor();
                const chosen = await row.getAttribute('data-id');
                await row.click();
                await page.locator('#quick-view.show [name=id]').waitFor({ state: 'attached' });
                const held = await page.locator('#quick-view.show [name=id]').inputValue();
                await page.locator('#quick-view.show [data-bs-dismiss]').first().click();
                await pause(600);
                await find();

                return [held === chosen, await page.locator('#quick-view.show [name=id]').inputValue()];
            });
            await put();
            await step(['BT-23f38b9829', 'BT-2d7a1583a9'], `${panel}: a good that lies on the receipt already is counted up and down in the hand, and the receipt follows`, [1, 2, 1], async () => {
                const first = await many();
                const counted = async (way, wanted) => {
                    await find();
                    const field = page.locator('#quick-view.show .in-cart-quantity-field');
                    await page.locator(`#quick-view.show .in-cart-quantity-${way}`).click();
                    await until(() => field.inputValue(), String(wanted));
                    await pause(500);
                    await page.locator('#quick-view.show .quick-view-modal-add-cart-button:not([disabled])').click();
                    const now = await until(many, wanted);
                    await pause(700);
                    await page.locator('#quick-view.show [data-bs-dismiss]').first().click({ timeout: 2500 }).catch(() => {});
                    await pause(600);

                    return now;
                };

                return [first, await counted('plus', 2), await counted('minus', 1)];
            });
            await step('BT-625cf100cc', `${panel}: the lines of the bill fold away and come back`, [true, false, true], async () => {
                const open = () => isShown('#collapsecCartList .k-bill__line');
                const was = await open();
                await seen('BT-625cf100cc').click();
                const folded = await until(open, false);
                await pause(500);
                await seen('BT-625cf100cc').click();

                return [was, folded, await until(open, true)];
            });
            await step('BT-a82bbd08ea', `${panel}: five are let go of the bill, and the tax of 15 % on them`, 5.75, async () => {
                const before = await total();
                await page.click('#extra_discount');
                await page.locator('#add-discount.show').waitFor();
                await page.fill('#dis_amount', '5');
                await page.locator('#add-discount .action-extra-discount').click();
                const read = async () => Math.round((before - await total()) * 100) / 100;

                return until(read, 5.75);
            });
            await step(panel === 'admin' ? 'BT-1b42dbd96a' : 'BT-eff07448d4', `${panel}: what was let go is taken back`, [-5.75, false], async () => {
                await pause(700);
                const before = await total();
                const key = panel === 'admin' ? '#pos-extra-discount-remove-admin' : '#pos-extra-discount-remove-vendor';
                await page.click(key);
                const read = async () => Math.round((before - await total()) * 100) / 100;

                return [await until(read, -5.75), await isShown(key)];
            });
            await step('BT-fc1a68355f', `${panel}: the code of a coupon takes seven off the bill, and the tax of 15 % on them`, 8.05, async () => {
                await pause(700);
                const before = await total();
                await page.click('#coupon_discount');
                await page.locator('#add-coupon-discount.show').waitFor();
                await page.fill('#coupon_code', code);
                await page.locator('#add-coupon-discount .action-coupon-discount').click();
                const read = async () => Math.round((before - await total()) * 100) / 100;

                return until(read, 8.05);
            });
            await step('BT-c98448cd3c', `${panel}: a good is put back on the shelf and the receipt is empty`, [1, 0, true], async () => {
                await pause(900);
                const lines = () => page.locator('.k-bill .k-bill__line').count();
                const was = await lines();
                await seen('BT-c98448cd3c').click();
                await pause(500);
                const sure = page.locator('.swal2-confirm').locator('visible=true').first();
                if (await sure.count()) await sure.click();

                return [was, await until(lines, 0), await isShown('.k-bill__none')];
            });
            await go(`${address}/clear-cart-ids`);
        }
    },
    /** The parts the panels share: the drop of a picture, the gallery, the letters, the lamp and what the server wrote. */
    parts: async () => {
        await inTheOffice();
        await step('BT-0b25e736e1', 'a picture that was laid down on a new page of the shop is taken away again before it is kept', [true, 0], async () => {
            await go('/admin/pages-and-media/add');
            const drop = page.locator('.k-drop', { has: page.locator('#page-banner') });
            const input = drop.locator('input[type=file]');
            await input.setInputFiles({ name: 'rose.png', mimeType: 'image/png', buffer: picture(400) });
            const shown = () => drop.locator('.upload-file-img').getAttribute('src').then((src) => /^(blob|data):/.test(src || ''));
            const was = await until(shown, true);
            await drop.hover();
            await seen('BT-0b25e736e1').click();
            await pause(500);

            return [was && !await shown(), await input.evaluate((field) => field.files.length)];
        });
        await step('BT-b1f46ea538', 'the help beside a field says what it knows', true, async () => {
            await go('/admin/brand/add-new');
            const key = seen('BT-b1f46ea538');
            const words = await key.getAttribute('data-k-tip');
            await key.focus();
            await key.hover();
            const read = () => page.evaluate((said) => [...document.querySelectorAll('[role=tooltip], .k-tip, [popover]')].some((box) => box.innerText.trim() === said.trim() && box.getClientRects().length > 0), words);

            return until(read, true);
        });
        const sent = (table, sql) => { rows(sql); const id = number(`SELECT MAX(id) FROM ${table}`); undo.push(() => rows(`DELETE FROM ${table} WHERE id=${id}`)); return id; };
        const papers = (...names) => JSON.stringify(names.map((name) => ({ file_name: name, storage: 'public' })));
        const ticket = sent('support_tickets', `INSERT INTO support_tickets (customer_id,subject,type,priority,description,status,created_at,updated_at) VALUES (${HER},'J1 pictures','Website problem','low','J1','open',NOW(),NOW())`);
        sent('support_ticket_convs', `INSERT INTO support_ticket_convs (support_ticket_id,customer_message,attachment,position,created_at,updated_at) VALUES (${ticket},'J1 sends pictures','${papers('world-picture.webp', 'world-picture.webp')}',0,NOW(),NOW())`);
        const letters = [`/admin/support-ticket/single-ticket/${ticket}`];
        await step(['BT-2295c0e3f5', 'BT-bdba2ffd4e'], 'the pictures of a letter are turned to the next one and back', ['1', '2', '1'], async () => {
            await go(letters[0]);
            await page.locator('.k-spoke__pictures [data-k-src]').first().click();
            await page.locator('.k-gallery.show').waitFor();
            const at = () => page.locator('.k-gallery.show [data-k-gallery-at]').innerText();
            const first = await at();
            await pause(600);
            await page.locator('.k-gallery.show [data-k-gallery-turn="1"]').click();
            const next = await until(at, '2');
            await pause(600);
            await page.locator('.k-gallery.show [data-k-gallery-turn="-1"]').click();

            return [first, next, await until(at, '1')];
        });
        await step('BT-ce02092e38', 'all the pictures of a letter come in one file', [true, 2], async () => {
            await go(letters[0]);
            const [saved] = await Promise.all([page.waitForEvent('download'), page.locator('[data-k-keep-all]').first().click()]);
            const held = fs.readFileSync(await saved.path());

            return [held.subarray(0, 2).toString() === 'PK', held.toString('latin1').split('PK\x01\x02').length - 1];
        });
        await step('EX-23d9534064', 'the paper of a letter is downloaded and is the paper that was sent', [true, true], async () => {
            sent('chattings', `INSERT INTO chattings (user_id,admin_id,message,attachment,sent_by_customer,seen_by_customer,seen_by_seller,seen_by_admin,status,created_at,updated_at) VALUES (${HER},0,'J1 sends a paper','${papers('world-notes.pdf')}',1,1,1,0,1,NOW(),NOW())`);
            await go('/admin/messages/index/customer');
            const link = page.locator('.k-spoke__paper').first();
            const [saved] = await Promise.all([page.waitForEvent('download'), link.click()]);
            const held = fs.readFileSync(await saved.path());

            return [held.subarray(0, 4).toString() === '%PDF', held.equals(fs.readFileSync(path.join(path.dirname(process.env.WORLD_ARTISAN), 'storage/app/public/chatting/world-notes.pdf')))];
        });
        await step('BT-952f80c60a', 'an emoji is chosen and stands in the answer', true, async () => {
            await go('/admin/messages/index/customer');
            const key = page.locator('.k-answer__tool#trigger').first();
            await key.click();
            const smile = page.locator('.picmo__emojiButton, .picmo-picker button[data-emoji], [class*=emojiButton]').locator('visible=true').first();
            await smile.waitFor();
            await smile.click();

            return until(async () => /\p{Extended_Pictographic}/u.test(await page.locator('.k-answer [name=message], form [name=message]').first().inputValue()), true);
        });
        await step('BT-b81c100623', 'the lamp of the first page leads to what waits', [true, true], async () => {
            await go('/admin/dashboard');
            const lamp = page.locator('a.k-lamp').first();
            const wanted = await lamp.getAttribute('href');
            const waits = Number(await lamp.locator('[data-k-count]').getAttribute('data-k-count'));
            await follow(() => lamp.click());

            return [page.url() === new URL(wanted, BASE).href, waits > 0];
        });
        await step('BT-c613cd529a', 'what the server wrote is taken along whole', [true, true], async () => {
            await go('/admin/monitoring/logs');
            const folded = page.locator('.k-mr-says').first();
            await folded.locator('summary').click();
            const words = await copied(() => folded.locator('[data-k-take]').click());

            return [words.length > 0, words.trim() === (await folded.locator('.k-mr-raw').textContent()).trim()];
        });
    },
    /** The help that writes: the key of a field sends its words to the provider of artificial intelligence, for whom the outside of the test world answers, and what comes back stands in the field. */
    help: async () => {
        await inTheOffice();
        const last = number('SELECT COALESCE(MAX(id),0) FROM ai_settings');
        undo.push(() => { rows(`DELETE FROM ai_settings WHERE id>${last}`); artisan('cache:clear'); });
        const about = 'the key beside a name';
        const standIn = { mock: true, provider: 'OpenAI' };
        await step('BT-8b08c04db7', `without a provider there is no ${about.slice(4)}`, 0, async () => { artisan('cache:clear'); await go('/admin/products/add'); return button('BT-8b08c04db7').count(); }, standIn);
        rows("INSERT INTO ai_settings (ai_name,api_key,generate_limit,image_upload_limit,customer_generate_limit,customer_image_upload_limit,status,created_at,updated_at) VALUES ('OpenAI','a-key-of-the-test-world',50,50,50,50,1,NOW(),NOW())");
        artisan('cache:clear');
        for (const [who, address, field] of [['the office, a product', '/admin/products/add', 'name'], ['the office, an article', '/admin/blog/add', 'title'], ['a shop, a product', '/vendor/products/add', 'name']]) {
            await step('BT-8b08c04db7', `${who}: ${about} has it written, and is ready to be asked again`, ['Rose cream, written by the outside', true, false], async () => {
                if (address.startsWith('/vendor')) { await page.context().close(); page = await inThePanel(browser, 'seller1.sa@world.test'); page.setDefaultTimeout(12000); role = 'shop owner'; }
                await go(address);
                const place = page.locator(`#en_${field}`);
                if (!await place.isVisible()) await page.locator('[id="en-link"], [data-lang="en"][role=tab], [href="#en-form"]').locator('visible=true').first().click();
                await place.fill('Rose cream');
                const key = page.locator('#title-en-action-btn');
                await key.click();
                const written = await until(() => place.inputValue(), 'Rose cream, written by the outside');

                return [written, await until(() => key.isEnabled(), true), await key.locator('.ai-text-animation').isVisible()];
            }, standIn);
        }
    },
    /** What stands above and below every page of the shop: the ways in, the market, the bag and the menu of a phone. */
    head: async () => {
        await inTheShop({ her: true });
        await step('BT-9dd97c6493', 'the face of the customer opens the ways into the account', [false, true, true], async () => {
            await go('/products');
            const ways = page.locator('.lk-drop[aria-labelledby="profileDropdownButton"]');
            const was = await ways.isVisible();
            await seen('BT-9dd97c6493').click();
            await ways.waitFor();
            const link = ways.locator('a[href*="logout"], a[href*="my-account"], a[href*="user-"]').first();

            return [was, await ways.isVisible(), await link.isVisible()];
        });
        await step('BT-ca4f203e03', 'the heart above the page leads to what was kept, and the product that was kept stands there', ['/wishlists', true], async () => {
            const [goods] = rows("SELECT id, slug FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND current_stock>5 ORDER BY id DESC LIMIT 1");
            rows(`DELETE FROM wishlists WHERE customer_id=${HER} AND product_id=${goods.id}`);
            rows(`INSERT INTO wishlists (customer_id,product_id,created_at,updated_at) VALUES (${HER},${goods.id},NOW(),NOW())`);
            undo.push(() => rows(`DELETE FROM wishlists WHERE customer_id=${HER} AND product_id=${goods.id}`));
            await go('/products');
            await follow(() => seen('BT-ca4f203e03').click());

            return [new URL(page.url()).pathname, await isShown(`a[href*="${goods.slug}"]`)];
        });
        await step(['BT-e278aa93fc', 'BT-531eafeb25'], 'the window of the market opens above the page and is shut by its own key', [false, true, false], async () => {
            await go('/products');
            const isOpen = () => page.locator('#lk-place').evaluate((box) => box.open);
            const was = await isOpen();
            await seen('BT-e278aa93fc').click();
            const opened = await until(isOpen, true);
            await pause(500);
            await page.locator('#lk-place .lk-window__shut').click();

            return [was, opened, await until(isOpen, false)];
        });
        await step('BT-479d57c315', 'the shop speaks English once English is chosen, and Arabic again', [['ar', 'rtl'], ['en', 'ltr'], ['ar', 'rtl']], async () => {
            const speaks = () => page.evaluate(() => [document.documentElement.lang.slice(0, 2), document.documentElement.dir]);
            await go('/products');
            const found = [await speaks()];
            for (const code of ['en', 'ar']) {
                await seen('BT-e278aa93fc').click();
                await pause(500);
                const key = page.locator(`#lk-place .change-language[data-language-code="${code === 'ar' ? 'sa' : code}"], #lk-place .change-language[data-language-code="${code}"]`).first();
                await follow(() => key.click());
                await page.waitForLoadState('load');
                found.push(await speaks());
            }

            return found;
        });
        await step('BT-10ecf69a93', 'the prices are written in the money that is chosen', [true, true], async () => {
            setting('currency_model', 'multi_currency');
            const [was] = rows("SELECT exchange_rate AS rate FROM currencies WHERE code='USD'");
            rows("UPDATE currencies SET exchange_rate=0.5 WHERE code='USD'");
            undo.push(() => { rows(`UPDATE currencies SET exchange_rate=${was.rate} WHERE code='USD'`); artisan('cache:clear'); });
            artisan('cache:clear');
            // The rates are read when a visit begins.
            await inTheShop();
            const price = () => page.locator('.product-details-chosen-price-amount').first().innerText();
            const [goods] = rows("SELECT slug FROM products WHERE storefront_country='SA' AND status=1 AND current_stock>5 AND variation='[]' ORDER BY id LIMIT 1");
            await go(`/product/${goods.slug}`);
            await pause(1200);
            const before = await price();
            await seen('BT-e278aa93fc').click();
            await pause(500);
            await follow(() => page.locator('#lk-place .get-currency-change-function[data-code="USD"]').click());
            await go(`/product/${goods.slug}`);
            await pause(1200);
            const now = await price();
            await inTheShop({ her: true });

            return [/USD|\$/.test(now) && !/USD|\$/.test(before), Math.abs(S.amounts(now)[0] - S.amounts(before)[0] / 2) < 0.02];
        });
        await step('BT-35c14dd0fc', 'the sign of a network under the page leads to the page of the shop there', 'https://network.test/lavkoo', async () => {
            rows("INSERT INTO social_medias (name,link,icon,active_status,status,created_at,updated_at) VALUES ('instagram','https://network.test/lavkoo','fa fa-instagram',1,1,NOW(),NOW())");
            const id = number('SELECT MAX(id) FROM social_medias');
            undo.push(() => { rows(`DELETE FROM social_medias WHERE id=${id}`); artisan('cache:clear'); });
            artisan('cache:clear');
            await go('/products');
            const asked = page.context().waitForEvent('request', { predicate: (request) => request.url().includes('network.test'), timeout: 12000 });
            await page.locator('footer a[href="https://network.test/lavkoo"]').click();

            return (await asked).url();
        });
        const [goods] = rows("SELECT id, slug FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND added_by='admin' AND current_stock>8 AND minimum_order_qty=1 AND variation='[]' AND product_type='physical' ORDER BY id LIMIT 1");
        emptyTheBasket();
        await S.intoTheBasket(page, 'SA', goods.slug);
        const lies = () => number(`SELECT COALESCE(SUM(quantity),0) FROM carts WHERE customer_id=${HER} AND is_guest=0 AND product_id=${goods.id}`);
        const isBagOpen = () => page.locator('.k-cart-drawer').evaluate((bag) => { const box = bag.getBoundingClientRect(); return getComputedStyle(bag).visibility !== 'hidden' && box.left < innerWidth && box.right > 0; });
        const theBag = async () => { await go('/products'); if (!await isBagOpen()) await page.locator('.action-open-cart-drawer').locator('visible=true').first().click(); await until(isBagOpen, true); await pause(600); };
        await step(['BT-9095640a8a', 'BT-bdd787fdbe'], 'one more and one less in the bag beside the page, and the basket holds as many', [1, 2, 1], async () => {
            const was = lies();
            await theBag();
            await page.locator('.k-cart-drawer .quantity__plus').first().click();
            const more = await until(lies, 2);
            await pause(1200);
            if (!await isBagOpen()) await theBag();
            await page.locator('.k-cart-drawer .quantity__minus').first().click();

            return [was, more, await until(lies, 1)];
        });
        await step('BT-1ce165799c', 'the bag beside the page is shut by its key', [true, false], async () => {
            await theBag();
            const was = await isBagOpen();
            await page.locator('#cart_dropdown_close').click();

            return [was, await until(isBagOpen, false)];
        });
        emptyTheBasket();

        await inTheShop({ phone: true });
        const menu = () => page.locator('#navbarCollapse').evaluate((one) => one.classList.contains('show'));
        const openTheMenu = async () => { await page.locator('.lk-top__tools [data-target="#navbarCollapse"]').locator('visible=true').click(); await until(menu, true); await pause(600); };
        await step('BT-124a8cc70b', 'the lens of a phone opens the field of the search, and what is written there is found', [false, true, true], async () => {
            const [worn] = rows("SELECT v.id FROM theme_versions v JOIN themes t ON t.id=v.theme_id WHERE t.is_active=1 AND v.status='published' AND t.storefront_country IS NULL LIMIT 1");
            rows(`UPDATE theme_versions SET settings=JSON_SET(settings,'$.experience.components',JSON_OBJECT('search','round')) WHERE id=${worn.id}`);
            artisan('cache:clear');
            undo.push(() => { rows(`UPDATE theme_versions SET settings=JSON_REMOVE(settings,'$.experience.components') WHERE id=${worn.id}`); artisan('cache:clear'); });
            await go('/products');
            const field = page.locator('.search_form input[name=name], .search_form .search-bar-input').first();
            const inReach = () => field.evaluate((one) => { const box = one.getBoundingClientRect(); const top = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2); return box.width > 0 && box.top >= 0 && (top === one || one.closest('form').contains(top)); });
            const was = await inReach();
            await seen('BT-124a8cc70b').click();
            const opened = await until(inReach, true);
            await pause(500);
            await field.fill('Aloe');
            await S.after(page, (url) => url.searchParams.get('name') === 'Aloe' || url.search.includes('Aloe'), () => field.press('Enter'));

            return [was, opened, await page.locator('#ajax-products-view .product-with-bg').count() > 0];
        });
        await step('BT-9395d0ec40', 'the menu of a phone is shut by the key at its head', [true, false], async () => {
            await go('/products');
            await openTheMenu();
            const was = await menu();
            await seen('BT-9395d0ec40').click();

            return [was, await until(menu, false)];
        });
        await step('BT-7166b6d54c', 'the menu of a phone leads to the window of the market', [false, true], async () => {
            await go('/products');
            await openTheMenu();
            const isOpen = () => page.locator('#lk-place').evaluate((box) => box.open);
            const was = await isOpen();
            await seen('BT-7166b6d54c').click();

            return [was, await until(isOpen, true)];
        });
        await step('BT-b7f14c5614', 'the shop is put into the dark from the menu of a phone, stays there on the next page, and comes back into the light', ['light', 'dark', 'dark', 'light'], async () => {
            const mode = () => page.evaluate(() => document.documentElement.dataset.lkMode || 'light');
            await go('/products');
            const was = await mode();
            await openTheMenu();
            await seen('BT-b7f14c5614').click();
            const now = await until(mode, 'dark');
            await go('/categories');
            const kept = await mode();
            await openTheMenu();
            await seen('BT-b7f14c5614').click();

            return [was, now, kept, await until(mode, 'light')];
        });
    },
    /** What narrows a list and what puts it in order. */
    lists: async () => {
        await inTheShop();
        const total = () => page.locator('.view-page-item-count').first().innerText().then((words) => Number(words.replace(/\D/g, '')));
        const told = (url) => [...new URL(url || page.url()).searchParams.entries()].map(([name, value]) => `${name}=${value}`);
        const settled = async (act) => { const was = page.url(); await act(); await page.waitForFunction((before) => location.href !== before, was, { timeout: 12000 }); await page.waitForLoadState('networkidle').catch(() => {}); await pause(900); };
        const many = (where) => number(`SELECT COUNT(*) FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND (added_by='admin' OR user_id IN (SELECT id FROM sellers WHERE status='approved')) AND ${where}`);
        await step('BT-091ec29f2a', 'the rest of the brands comes into sight and goes again', [true, true, true], async () => {
            await go('/products');
            const list = page.locator('[data-lk-names]', { has: page.locator('[data-lk-more-of]') }).first();
            const shown = () => list.locator('li').locator('visible=true').count();
            const [was, all] = [await shown(), await list.locator('li').count()];
            await list.locator('[data-lk-more-of]').click();
            const now = await until(shown, all);
            await list.locator('[data-lk-more-of]').click();

            return [was < all, now === all, await until(shown, was) === was];
        });
        let brands;
        await step('BT-98c1a94568', 'a brand is ticked, and the list holds as many as the brand has', [true, true], async () => {
            await go('/products');
            const names = page.locator('[data-lk-many="brand_ids"] a[data-value]');
            brands = [await names.nth(0).getAttribute('data-value'), await names.nth(1).getAttribute('data-value')];
            await settled(() => names.nth(0).click());

            return [told().some((word) => word.startsWith('brand_ids') && word.endsWith(`=${brands[0]}`)), await total() === many(`brand_id=${brands[0]}`)];
        });
        await step('BT-95ebcf5241', 'one of two chosen filters is taken off, and the other stays', [2, 1, true], async () => {
            await go(`/products?brand_ids[]=${brands[0]}&brand_ids[]=${brands[1]}`);
            const chips = page.locator('.lk-chosen a.lk-chip');
            const was = await chips.count();
            await settled(() => chips.first().click());

            return [was, await until(() => chips.count(), 1), await total() === many(`brand_id=${brands[1]}`) || await total() === many(`brand_id=${brands[0]}`)];
        });
        await step('BT-5d0e83d211', 'all chosen filters are taken off at once', [true, 0, true], async () => {
            await go('/products');
            const all = await total();
            await go(`/products?brand_ids[]=${brands[0]}&brand_ids[]=${brands[1]}`);
            const fewer = await total() < all;
            await settled(() => page.locator('.lk-chosen__all').click());

            return [fewer, await page.locator('.lk-chosen a.lk-chip').count(), await total() === all];
        });
        await step(['BT-dbf6269847', 'BT-d4e31deda5'], 'a department unfolds what stands under it, and its name leads to its goods', [false, true, true], async () => {
            await go('/products');
            const row = page.locator('#shop-categories > li').filter({ has: page.locator('[data-lk-unfold]') }).filter({ hasNot: page.locator('.is-open') }).first();
            const under = row.locator('ul').first();
            const was = await under.isVisible();
            await row.locator('[data-lk-unfold]').first().click();
            await under.waitFor();
            const child = under.locator('a[data-lk-keeps]').first();
            const name = (await child.innerText()).trim();
            const id = one(`SELECT id FROM categories WHERE slug=${quoted(decodeURIComponent(new URL(await child.getAttribute('href'), BASE).pathname.split('/').pop()))}`);
            await S.after(page, (url) => !url.pathname.endsWith('/products'), () => child.click());
            await S.ready(page);

            return [was, true, name !== '' && await total() === many(`(category_ids LIKE '%"id":"${id}"%' OR category_ids LIKE '%"id":${id},%')`)];
        });
        await step('BT-49ef540abd', 'the rest of the departments comes into sight', [8, true], async () => {
            const [like] = rows('SELECT * FROM categories WHERE position=0 AND parent_id=0 ORDER BY id LIMIT 1');
            const last = number('SELECT MAX(id) FROM categories');
            for (let more = 1; more <= 3; more++) {
                const fields = { ...like, name: `J1 department ${more}`, slug: `j1-department-${more}` };
                delete fields.id;
                rows(`INSERT INTO categories (${Object.keys(fields).map((name) => `\`${name}\``).join(',')}) VALUES (${Object.values(fields).map(quoted).join(',')})`);
            }
            undo.push(() => { rows(`DELETE FROM categories WHERE id>${last}`); artisan('cache:clear'); });
            artisan('cache:clear');
            await go('/products');
            const shown = () => page.locator('#shop-categories > li').locator('visible=true').count();
            const all = await page.locator('#shop-categories > li').count();
            const was = await shown();
            await seen('BT-49ef540abd').click();

            return [was, all > 8 && await until(shown, all) === all];
        });
        await step('BT-616b9eb750', 'the shops are narrowed in their window', [true, true], async () => {
            await go('/vendors');
            await seen('BT-616b9eb750').click();
            const window_ = page.locator('dialog[open]');
            await window_.waitFor();
            const brand = window_.locator('a[href*="brand_id="]').first();
            const chosen = new URL(await brand.getAttribute('href')).searchParams.get('brand_id');
            await settled(() => brand.click());

            return [told().some((word) => word === `brand_id=${chosen}`), await page.locator('.lk-front').count() === number(`SELECT COUNT(DISTINCT IF(added_by='admin',0,user_id)) FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND (added_by='admin' OR user_id IN (SELECT id FROM sellers WHERE status='approved')) AND brand_id=${chosen}`)];
        });
        for (const [about, address, field, orders] of [['/vendors', '/vendors', 'shop_name', true], ['/brands', '/brands', 'search', true], ['/categories', '/categories', 'search', false]]) {
            await step('FL-a172438684', `${about}: a word of the head of the page leaves the names that carry it`, [true, true], async () => {
                await go(address);
                const door = { '/vendors': '.lk-front', '/brands': '.lk-wall__plate', '/categories': '.lk-bay' }[address];
                const was = await page.locator(door).count();
                const word = { '/vendors': () => one("SELECT SUBSTRING_INDEX(name,' ',1) FROM shops WHERE slug LIKE '%-sa' LIMIT 1"), '/brands': () => (one("SELECT b.name FROM brands b WHERE b.status=1 ORDER BY id LIMIT 1")), '/categories': () => '' }[address]() || (await page.locator('.lk-bay h2').first().innerText()).trim();
                const inArabic = about === '/brands' && one(`SELECT t.value FROM translations t JOIN brands b ON b.id=t.translationable_id WHERE t.translationable_type='App\\\\Models\\\\Brand' AND t.\`key\`='name' AND t.locale='sa' AND b.name=${quoted(word)} LIMIT 1`);
                const form = page.locator('form.lk-list-top__tools').first();
                await form.locator(`[name=${field}]`).fill(word);
                await S.after(page, (url) => url.searchParams.has(field), () => form.locator('button[type=submit]').click());
                const left = await page.locator(door).allInnerTexts();

                return [left.length > 0 && left.length < was, left.every((words) => [word, inArabic].some((name) => name && words.includes(name)))];
            });
        }
        const [shop] = rows("SELECT s.slug, s.seller_id AS seller FROM shops s WHERE s.slug LIKE '%-sa' AND s.seller_id>0 ORDER BY s.id LIMIT 1");
        for (const [id, address, about, where] of [
            ['FL-3b5aff16bc', '/products', 'all goods', '1=1'],
            ['FL-3929cc649f', `/vendor-shop/${shop.slug}`, 'the goods of a shop', `added_by='seller' AND user_id=${shop.seller}`],
            ['FL-ec60ef04e0', '/flash-deals/1', 'the goods of an offer that ends', 'id IN (SELECT product_id FROM flash_deal_products WHERE flash_deal_id=1)'],
        ]) {
            await step(id, `${about}: a word is looked for among them, and they stand in the order of their price`, [true, true, true], async () => {
                const response = await page.goto(BASE + address, { waitUntil: 'domcontentloaded' });
                if (!response.ok()) return `answered ${response.status()}`;
                await S.ready(page);
                const word = one(`SELECT SUBSTRING_INDEX(name,' ',1) FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND ${where} ORDER BY id LIMIT 1`);
                const was = await total();
                await page.locator('form.product-list-filter [name=product_name]').fill(word);
                await settled(() => page.locator('form.product-list-filter [name=product_name]').press('Enter'));
                const [now, names] = [await total(), await page.locator('#ajax-products-view .product-with-bg').allInnerTexts()];
                const order = page.locator('form.product-list-filter select[name=sort_by]').first();
                await settled(() => order.selectOption('low-high'));
                const prices = await page.locator('#ajax-products-view .product-with-bg').evaluateAll((all) => all.map((card) => Number([...card.innerText.matchAll(/\d[\d,]*\.\d{2,3}/g)].map(([figure]) => figure.replaceAll(',', '')).pop())));
                const least = await page.locator('#ajax-products-view .product-with-bg').evaluateAll((all) => all.map((card) => Math.min(...[...card.innerText.matchAll(/\d[\d,]*\.\d{2,3}/g)].map(([figure]) => Number(figure.replaceAll(',', ''))))));

                return [now > 0 && now <= was, names.length > 0, [prices, least].some((list) => list.every((price, at) => at === 0 || price >= list[at - 1])) || JSON.stringify([prices, least])];
            });
        }

        await inTheShop({ phone: true });
        await step(['BT-7af4f5e720', 'BT-f5b1d95b04'], 'the sheet that narrows a list comes up on a phone and goes by its key', [false, true, false], async () => {
            await go('/products');
            const isOpen = () => page.locator('#lk-filter').evaluate((sheet) => sheet.open && sheet.getBoundingClientRect().height > 100);
            const was = await isOpen();
            await seen('BT-7af4f5e720').click();
            const now = await until(isOpen, true);
            await pause(600);
            await seen('BT-f5b1d95b04').click();

            return [was, now, await until(isOpen, false)];
        });
    },
    /** The page of a product: its pictures, its form, what is kept, asked and said about it. */
    product: async () => {
        await inTheShop({ her: true });
        const goodsWhere = (where) => rows(`SELECT id, slug, name, user_id, current_stock FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND product_type='physical' AND ${where} ORDER BY id LIMIT 1`)[0];
        const ours = goodsWhere("added_by='admin' AND current_stock>8 AND minimum_order_qty=1 AND variation='[]' AND images LIKE '%},{%'");
        const theirs = goodsWhere("added_by='seller' AND current_stock>8 AND minimum_order_qty=1 AND variation='[]'");
        const none = goodsWhere("current_stock=0 AND variation='[]'");
        const visit = async (goods) => { await go(`/product/${goods.slug}`); await S.ready(page); await pause(900); };
        const lies = (goods) => number(`SELECT COALESCE(SUM(quantity),0) FROM carts WHERE customer_id=${HER} AND is_guest=0 AND product_id=${goods.id}`);
        await step('BT-c6bec9c5b4', 'a small picture brings its own into the large frame', ['2', true], async () => {
            await visit(ours);
            const key = page.locator('[data-lk-photo="1"]').locator('visible=true').first();
            const wanted = (await key.locator('img').getAttribute('src')).split('/').pop();
            await key.click();
            const now = await until(() => page.locator('[data-lk-photo-now]').first().innerText(), '2');
            await pause(700);
            const inTheFrame = await page.evaluate((name) => [...document.querySelectorAll('.lk-show img')].some((photo) => { const box = photo.getBoundingClientRect(); const frame = photo.closest('.lk-show, .swiper').getBoundingClientRect(); return photo.src.endsWith(name) && box.width > 200 && Math.abs(box.left - frame.left) < frame.width / 2 && box.right <= innerWidth + 1; }), wanted);

            return [now, inTheFrame];
        });
        await step('BT-d5db9867cd', 'the heart keeps the product, and lets it go', ['false', 1, 'true', 0, 'false'], async () => {
            rows(`DELETE FROM wishlists WHERE customer_id=${HER} AND product_id=${ours.id}`);
            await visit(ours);
            const heart = button('BT-d5db9867cd').locator('visible=true').first();
            const kept = () => number(`SELECT COUNT(*) FROM wishlists WHERE customer_id=${HER} AND product_id=${ours.id}`);
            const says = () => heart.getAttribute('aria-pressed');
            const was = await says();
            await heart.click();
            const now = [await until(kept, 1), await until(says, 'true')];
            await pause(1200);
            await heart.click();

            return [was, ...now, await until(kept, 0), await until(says, 'false')];
        });
        await step('FL-4924420274', 'two of a product are asked for in its form, and two lie in the basket', 2, async () => {
            emptyTheBasket();
            await S.intoTheBasket(page, 'SA', ours.slug, { quantity: 2 });

            return until(() => lies(ours), 2);
        });
        await step('BT-bd10a0c835', 'what is bought at once lies in the basket, and the page of the address opens', ['/checkout-details', 1], async () => {
            emptyTheBasket();
            await visit(theirs);
            await seen('BT-bd10a0c835').click();
            const way = page.locator('#buyNowModal.show button[type=submit], #buyNowModal.show .lk-btn.is-main').first();
            await until(async () => page.url().includes('/checkout-details') || await way.isVisible(), true);
            await pause(600);
            if (await way.isVisible()) await S.after(page, (url) => url.pathname.endsWith('/checkout-details'), () => way.click());
            await S.ready(page);


            return [new URL(page.url()).pathname, lies(theirs)];
        });
        emptyTheBasket();
        const waits = () => number(`SELECT COUNT(*) FROM restock_product_customers c JOIN restock_products r ON r.id=c.restock_product_id WHERE c.customer_id=${HER} AND r.product_id=${none.id}`);
        const forgetTheWait = () => { rows(`DELETE c FROM restock_product_customers c JOIN restock_products r ON r.id=c.restock_product_id WHERE c.customer_id=${HER} AND r.product_id=${none.id}`); rows(`DELETE FROM restock_products WHERE product_id=${none.id} AND id NOT IN (SELECT restock_product_id FROM restock_product_customers)`); };
        await step('BT-903af0225c', 'whoever finds a product sold out is written down to be told when it is back', [0, 1, true], async () => {
            forgetTheWait();
            await visit(none);
            const was = waits();
            const key = button('BT-903af0225c').locator('visible=true').first();
            await key.click();

            return [was, await until(waits, 1), await until(() => key.isDisabled(), true)];
        });
        forgetTheWait();
        const asked = (words) => rows(`SELECT id, seller_id, admin_id FROM chattings WHERE user_id=${HER} AND message=${quoted(words)}`)[0];
        await step('BT-a9c7dadc67', 'the shop is asked from the page of its product', [true, 'success'], async () => {
            const words = `J1 asks ${Date.now()}`;
            await visit(theirs);
            await seen('BT-a9c7dadc67').click();
            await page.locator('#chatting_modal.show').waitFor();
            await page.fill('#seller-chat-message', words);
            await page.locator('#chatting_modal button[type=submit]').click();
            const row = await until(() => String(asked(words)?.seller_id), String(theirs.user_id));
            const said_ = await page.locator('.toast, #toast-container').first().innerText({ timeout: 4000 }).then((text) => (text.trim() ? 'success' : 'nothing'), () => 'nothing');
            if (asked(words)) rows(`DELETE FROM chattings WHERE id=${asked(words).id}`);

            return [row === String(theirs.user_id), said_];
        });
        await step('BT-e8c1815b38', 'the name of the house under a product leads to the shop of the house', [true, true], async () => {
            await visit(ours);
            const link = button('BT-e8c1815b38').locator('visible=true').first();
            const wanted = await link.getAttribute('href');
            await link.click();
            await until(() => page.url(), new URL(wanted, BASE).href);
            await S.ready(page);

            return [page.url() === new URL(wanted, BASE).href, await page.locator('.product-with-bg').count() > 0];
        });
        const voices = Array.from({ length: 9 }, (_, at) => `(${ours.id},${HER},NULL,1,${3 + at % 3},'J1 voice ${at}','${JSON.stringify([{ file_name: 'world-picture.webp', storage: 'public' }])}',NOW(),NOW())`).join(',');
        rows(`INSERT INTO reviews (product_id,customer_id,delivery_man_id,status,rating,comment,attachment,created_at,updated_at) VALUES ${voices}`);
        undo.push(() => { rows("DELETE FROM reviews WHERE comment LIKE 'J1 voice %'"); artisan('cache:clear'); });
        artisan('cache:clear');
        const theVoices = async () => { await visit(ours); await page.locator('a[href="#reviews"]').first().click(); await page.locator('#reviews .lk-voice, #reviews article').first().waitFor(); };
        await step('BT-c3497e72ac', 'the rest of what people said is brought', [true, 9], async () => {
            await theVoices();
            const said_ = () => page.locator('#reviews article').count();
            const was = await said_();
            for (let more = 0; more < 4 && await isShown('.view_more_button'); more++) { const now = await said_(); await page.locator('.view_more_button').click(); await page.waitForFunction((before) => document.querySelectorAll('#reviews article').length > before, now, { timeout: 8000 }); await pause(400); }

            return [was < 9, await page.locator('#reviews article').filter({ hasText: 'J1 voice' }).count()];
        });
        await step('BT-d90d466e3c', 'the picture of a review is looked at large', [true, true], async () => {
            await theVoices();
            const key = page.locator('#reviews .show-instant-image').first();
            const wanted = await key.getAttribute('data-link');
            await key.click();
            await page.locator('#show-modal-view.show').waitFor();

            return [await page.locator('#attachment-view').getAttribute('src') === wanted, await isShown('#attachment-view')];
        });
        await step('TB-722b0b6fec', 'the tab of the description comes back after that of the reviews', [false, true], async () => {
            await theVoices();
            await pause(400);
            const was = await page.locator('#overview').isVisible();
            await page.locator('a[href="#overview"]').locator('visible=true').first().click();

            return [was, await until(() => page.locator('#overview').isVisible(), true)];
        });
        for (const [id, network] of [['BT-4c142f6d73', 'api.whatsapp.com'], ['BT-3f123b1d2f', 'facebook.com'], ['BT-f9b44a54f5', 'twitter.com'], ['BT-f9b44a54f5', 'linkedin.com']]) {
            await step(id, `the product is passed on through ${network}`, [true, true], async () => {
                await visit(ours);
                await page.locator('[data-lk-open$="lk-share"]').locator('visible=true').first().click();
                await pause(500);

                return passedOn(page.locator(`dialog[open] [data-feature="${id}"][data-social-media-name^="${network}"]`), network, ours.slug);
            });
        }
    },
    /** The parts of the home page that are pressed: stories, a picture with its products, a shop on its rail, the button of a card, a banner without a theme. */
    cards: async () => {
        const goods = rows("SELECT id, slug FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND current_stock>8 AND minimum_order_qty=1 AND variation='[]' AND product_type='physical' ORDER BY id LIMIT 3");
        const [kinds] = rows("SELECT id, slug FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND current_stock>8 AND variation NOT IN ('[]','') AND product_type='physical' ORDER BY id LIMIT 1");
        const [none] = rows("SELECT id, slug FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND current_stock=0 AND variation='[]' AND product_type='physical' ORDER BY id LIMIT 1");
        const [shop] = rows("SELECT s.id FROM shops s JOIN products p ON p.added_by='seller' AND p.user_id=s.seller_id AND p.storefront_country='SA' AND p.status=1 WHERE s.slug LIKE '%-sa' GROUP BY s.id HAVING COUNT(*)>7 ORDER BY s.id LIMIT 1");
        const live = number("SELECT v.id FROM theme_versions v JOIN themes t ON t.id=v.theme_id WHERE t.is_active=1 AND t.storefront_country IS NULL AND v.status='published' ORDER BY v.id DESC LIMIT 1");
        const dressed = one(`SELECT settings FROM theme_versions WHERE id=${live}`);
        const image = `/storage/app/public/chatting/world-picture.webp`;
        const parts = [
            ['stories', {}, [['story', { image, title: 'One' }], ['story', { image, title: 'Two' }]]],
            ['shop_the_look', { image, show_points: true }, goods.slice(0, 2).map((one_, at) => ['look_point', { product_id: one_.id, point: `${30 + at * 30},40` }])],
            ['vendor_showcase', { shop_id: shop.id, style: 'rail', limit: 20 }, []],
            ['product_slider', { source: 'manual', product_ids: [goods[2].id, kinds.id, none.id], arrangement: 'grid', add_to_cart: true, title: 'J1 cards' }, []],
        ];
        undo.push(() => { rows("DELETE FROM theme_blocks WHERE theme_section_id IN (SELECT id FROM theme_sections WHERE uuid LIKE 'j1-%')"); rows("DELETE FROM theme_sections WHERE uuid LIKE 'j1-%'"); rows(`UPDATE theme_versions SET settings=${quoted(dressed)} WHERE id=${live}`); artisan('cache:clear'); });
        const [wide, told] = [JSON.parse(dressed || '{}'), Buffer.from(JSON.stringify(parts)).toString('base64')];
        wide.experience = { ...wide.experience, components: { ...wide.experience?.components, sold_out: 'tell_me' } };
        rows(`UPDATE theme_versions SET settings=${quoted(JSON.stringify(wide))} WHERE id=${live}`);
        artisan('tinker', `--execute=$r=app(App\\Services\\Theme\\SectionRegistry::class);foreach(json_decode(base64_decode('${told}'),true) as $at=>[$type,$set,$blocks]){$id=DB::table('theme_sections')->insertGetId(['theme_version_id'=>${live},'uuid'=>'j1-'.Str::uuid(),'page'=>'home','type'=>$type,'sort_order'=>900+$at,'is_visible'=>1,'settings'=>json_encode($r->normalizeSettings($type,$set)),'created_at'=>now(),'updated_at'=>now()]);foreach($blocks as $n=>[$kind,$of]){DB::table('theme_blocks')->insert(['theme_section_id'=>$id,'type'=>$kind,'sort_order'=>$n,'is_visible'=>1,'settings'=>json_encode($r->normalizeBlockSettings($kind,$of)),'created_at'=>now(),'updated_at'=>now()]);}}`);
        artisan('cache:clear');
        await inTheShop({ her: true });
        const home = async (part) => { await go('/'); await S.ready(page); await page.locator(part).last().evaluate((one_) => one_.scrollIntoView({ block: 'center' })); await pause(900); };
        const viewer = () => page.locator('.ml-story-viewer').last();
        await step('BT-126e9c49b7', 'a story opens over the page, and it is the one that was pressed', [false, true, 'Two'], async () => {
            await home('.ml-stories');
            const was = await viewer().evaluate((box) => box.open);
            await page.locator('.ml-stories').last().locator('[data-ml-story="1"]').click();
            await until(() => viewer().evaluate((box) => box.open), true);

            return [was, await viewer().evaluate((box) => box.open), (await viewer().locator('.ml-story-slide:not([hidden]) b').innerText()).trim()];
        });
        await step('BT-1a4b6f17ca', 'the time of a story stands still while it is held, and goes on afterwards', [true, true], async () => {
            await page.emulateMedia({ reducedMotion: 'no-preference' });
            await home('.ml-stories');
            await page.locator('.ml-stories').last().locator('[data-ml-story="0"]').click();
            const place = () => viewer().evaluate((box) => (box.open ? [...box.querySelectorAll('.ml-story-slide')].findIndex((slide) => !slide.hidden) : -1));
            await until(place, 0);
            const hold = viewer().locator('.ml-story-viewer__hold');
            await hold.click();
            await pause(8000);
            const still = await place();
            await hold.click();

            return [still === 0, await until(async () => await place() !== 0, true, 15000)];
        });
        await step('BT-144e2057d9', 'a light on the picture shows the product that stands there', [false, true, true], async () => {
            await home('.lk-look__point');
            const lamp = page.locator('.lk-look__point').first();
            const plate = page.locator(`[id="${await lamp.getAttribute('data-lk-lamp')}"]`);
            const was = await plate.isVisible();
            await lamp.click();

            return [was, await until(() => plate.isVisible(), true), (await plate.locator('a').getAttribute('href')).includes(goods[0].slug)];
        });
        await step(['BT-147ab1f5f9', 'BT-af56d62dfe'], 'the goods of a shop go on along their rail and come back', [true, true], async () => {
            await home('.tbs-vendor_showcase');
            const rail = page.locator('.tbs-vendor_showcase').last();
            const place = () => rail.evaluate((section) => Math.round(Math.abs(document.getElementById(section.querySelector('[data-ml-rail]').dataset.mlRail).scrollLeft)));
            const was = await place();
            await rail.locator('[data-ml-rail][data-dir="1"]').click();
            await pause(1200);
            const ahead = await place();
            await rail.locator('[data-ml-rail][data-dir="-1"]').click();
            await pause(1200);

            return [ahead > was, await place() < ahead];
        });
        const card = (id) => page.locator(`.tbs-product_slider .ml-cart-btn[data-product-id="${id}"], .tbs-product_slider [data-restock-of="${id}"]`).last();
        const reach = async (key) => { await key.evaluate((one_) => one_.scrollIntoView({ block: 'center' })); await key.hover({ force: true }).catch(() => {}); await pause(500); };
        await step('BT-387eff5839', 'the button of a card puts the product into the basket', 1, async () => {
            emptyTheBasket();
            await home('.tbs-product_slider');
            await reach(card(goods[2].id));
            await card(goods[2].id).click();

            return until(() => number(`SELECT COALESCE(SUM(quantity),0) FROM carts WHERE customer_id=${HER} AND is_guest=0 AND product_id=${goods[2].id}`), 1);
        });
        emptyTheBasket();
        await step('BT-75c430a9c0', 'the button of a card whose product comes in kinds opens it in a window', [true, String(kinds.id)], async () => {
            await home('.tbs-product_slider');
            await reach(card(kinds.id));
            await card(kinds.id).click();
            await page.locator('#quick-view.show form [name=id]').first().waitFor({ state: 'attached' });

            return [await isShown('#quick-view.show'), await page.locator('#quick-view.show form [name=id]').first().inputValue()];
        });
        const waits = () => number(`SELECT COUNT(*) FROM restock_product_customers c JOIN restock_products r ON r.id=c.restock_product_id WHERE c.customer_id=${HER} AND r.product_id=${none.id}`);
        const forgetTheWait = () => { rows(`DELETE c FROM restock_product_customers c JOIN restock_products r ON r.id=c.restock_product_id WHERE c.customer_id=${HER} AND r.product_id=${none.id}`); rows(`DELETE FROM restock_products WHERE product_id=${none.id} AND id NOT IN (SELECT restock_product_id FROM restock_product_customers)`); };
        await step('BT-44b9822516', 'the button of a card that is sold out writes the customer down to be told', [0, 1], async () => {
            forgetTheWait();
            await home('.tbs-product_slider');
            const was = waits();
            await reach(card(none.id));
            await card(none.id).click();

            return [was, await until(waits, 1)];
        });
        forgetTheWait();
        await step('BT-3f4bfb11f3', 'a banner of a home page without a theme leads to where it was sent', '/brands', async () => {
            const published = rows("SELECT id FROM theme_versions WHERE status='published'").map((version) => version.id).join(',');
            const put = () => { rows(`UPDATE theme_versions SET status='published' WHERE id IN (${published})`); artisan('cache:clear'); };
            rows(`UPDATE theme_versions SET status='archived' WHERE id IN (${published})`);
            rows("INSERT INTO banners (photo,url,banner_type,theme,published,resource_type,title,created_at,updated_at) SELECT photo,'/brands',banner_type,theme,1,'custom','J1 banner',NOW(),NOW() FROM banners WHERE banner_type IN ('Footer Banner','Main Section Banner') ORDER BY id LIMIT 1");
            const made = number("SELECT COALESCE(MAX(id),0) FROM banners WHERE title='J1 banner'");
            const kind = one(`SELECT banner_type FROM banners WHERE id=${made}`);
            const hidden = rows(`SELECT id FROM banners WHERE banner_type=${quoted(kind)} AND published=1 AND id<>${made}`).map((row) => row.id).join(',') || '0';
            rows(`UPDATE banners SET published=0 WHERE id IN (${hidden})`);
            artisan('cache:clear');
            try {
                await go('/');
                const banner = button('BT-3f4bfb11f3').and(page.locator(`[data-analytics-id="${made}"]`)).first();
                await banner.scrollIntoViewIfNeeded();
                await follow(() => banner.click());

                return new URL(page.url()).pathname;
            } finally { rows("DELETE FROM banners WHERE title='J1 banner'"); rows(`UPDATE banners SET published=1 WHERE id IN (${hidden})`); put(); }
        });
    },
    /** The basket and the way to the payment. */
    basket: async () => {
        await inTheShop({ her: true });
        const [goods] = rows("SELECT id, slug, unit_price FROM products WHERE storefront_country='SA' AND status=1 AND request_status=1 AND added_by='admin' AND current_stock>8 AND minimum_order_qty=1 AND variation='[]' AND product_type='physical' AND unit_price BETWEEN 30 AND 200 ORDER BY id LIMIT 1");
        const lies = () => number(`SELECT COALESCE(SUM(quantity),0) FROM carts WHERE customer_id=${HER} AND is_guest=0`);
        emptyTheBasket();
        await S.intoTheBasket(page, 'SA', goods.slug);
        await step(['BT-ca5b31c880', 'BT-55d360ad45'], 'one more and one less on the page of the basket', [1, 2, 1], async () => {
            const was = lies();
            await go('/shop-cart');
            await page.locator('.qty_plus.action-update-cart-quantity-list').locator('visible=true').first().click();
            const more = await until(lies, 2);
            await page.waitForFunction(() => !document.querySelector('[data-lk-sums].is-counting'));
            await pause(1500);
            await page.locator('.qty_minus.action-update-cart-quantity-list').locator('visible=true').first().click();

            return [was, more, await until(lies, 1)];
        });
        await step('BT-50bba72b80', 'a coupon of 7 that was taken makes the sum less by 7 and the tax of 15 % on it, and given back leaves the sum before it', [8.05, true, true], async () => {
            const [like] = rows("SELECT * FROM coupons WHERE coupon_type='discount_on_purchase' AND storefront_country='SA' LIMIT 1");
            const fields = { ...like, code: 'J1BACK', title: 'J1BACK', coupon_bearer: 'inhouse', seller_id: null, customer_id: 0, discount: 7, discount_type: 'amount', min_purchase: 10, max_discount: 0, status: 1, limit: 100, start_date: '2026-01-01', expire_date: '2030-01-01' };
            delete fields.id;
            rows("DELETE FROM coupons WHERE code='J1BACK'");
            rows(`INSERT INTO coupons (${Object.keys(fields).map((name) => `\`${name}\``).join(',')}) VALUES (${Object.values(fields).map(quoted).join(',')})`);
            undo.push(() => rows("DELETE FROM coupons WHERE code='J1BACK'"));
            const sum = async () => S.amounts(await page.locator('.lk-sums [data-lk-sum="total"]').first().innerText())[0];
            await go('/shop-cart');
            const ways = page.locator('.setShippingIdFunctionCartDetails').locator('visible=true').first();
            if (await ways.count()) { await ways.click(); await pause(2500); }
            await S.toTheAddress(page, 'SA');
            await pause(700);
            const before = await sum();
            await page.locator('#coupon-code-ajax [name=code]').fill('J1BACK');
            await Promise.all([page.waitForResponse((answer) => answer.url().includes('/coupon/apply')), page.locator('#apply-coupon-code').click()]);
            await page.locator('.lk-sums__coupon.is-taken').waitFor();
            await pause(1200);
            const less = await sum();
            await page.locator('[data-lk-uncoupon]').locator('visible=true').first().click();
            await page.locator('#coupon-code-ajax [name=code]').waitFor();
            await pause(1200);

            return [Math.round((before - less) * 100) / 100, Math.abs(await sum() - before) < 0.02, !await isShown('.lk-sums__coupon.is-taken')];
        });
        const pays = async () => { await S.toTheAddress(page, 'SA'); await S.toThePayment(page); };
        await step('BT-9b1152db46', 'what a transfer needs is copied from the page of the payment', [true, true], async () => {
            await pays();
            await page.locator('#pay_offline').check({ force: true });
            await page.locator('.lk-by-hand__copy').first().waitFor();
            await pause(500);
            const key = page.locator('.lk-by-hand__copy').first();
            const wanted = await key.getAttribute('data-value');

            return [wanted.length > 0, await copied(() => key.click()) === wanted];
        });
        await step('FM-39d24f53b7', 'an order is paid from the wallet, and the wallet holds less by its amount', [1, 'pay_by_wallet', 'paid', true], async () => {
            const kept = one(`SELECT wallet_balance FROM users WHERE id=${HER}`);
            const last = S.lastOrder();
            rows(`UPDATE users SET wallet_balance=1000 WHERE id=${HER}`);
            await pays();
            await S.payOnTheSite.wallet(page);
            const orders = S.ordersAfter('SA', last);
            const found = [orders.length, orders[0]?.payment_method, orders[0]?.payment_status, Math.abs(1000 - Number(orders[0]?.order_amount) - S.walletOf('SA', HER)) < 0.02];
            rows(`UPDATE users SET wallet_balance=${kept} WHERE id=${HER}`);

            return found;
        });
        await step('EX-e18e1c82d1', 'the page after an order gives its invoice', [200, '%PDF', true], async () => {
            const last = one(`SELECT id FROM orders WHERE customer_id=${HER} AND is_guest=0 ORDER BY id DESC LIMIT 1`);
            await go(`/order-placed-success?orderIds=${encodeURIComponent(`[${last}]`)}`);
            const link = page.locator('.lk-placed__orders a[href*="generate-invoice"]').first();
            const address = await link.getAttribute('href');
            const [answer] = await Promise.all([page.context().waitForEvent('response', { predicate: (response) => response.url().includes('generate-invoice') }), link.click()]);
            const paper = await page.request.get(new URL(address, BASE).href);

            return [answer.status(), (await paper.body()).subarray(0, 4).toString(), address.endsWith(`/${last}`)];
        });
        emptyTheBasket();

        await inTheShop();
        await step('BT-7d4a503e1e', 'a guest who opens an account with the order sees the password, and hides it again', ['password', 'text', 'true', 'password'], async () => {
            await S.intoTheBasket(page, 'SA', goods.slug);
            await S.toTheAddress(page, 'SA');
            await S.tick(page.locator('#is_check_create_account'));
            const field = page.locator('#customer_password');
            await field.fill('Seen-by-me-1');
            const type = () => field.getAttribute('type');
            const was = await type();
            const key = page.locator('[data-lk-see="customer_password"]');
            await key.click();
            const [now, says] = [await type(), await key.getAttribute('aria-pressed')];
            await key.click();

            return [was, now, says, await type()];
        });
    },
    /** The rooms of the account of a customer. */
    account: async () => {
        await inTheShop({ her: true });
        await step(['RT-e766c9c2fc', 'SC-287c75f09a'], 'the hall of the account names the customer and the order that is on its way, and leads to it', [200, true, true], async () => {
            const [her] = rows(`SELECT f_name FROM users WHERE id=${HER}`);
            const answer = await page.goto(`${BASE}/my-account`, { waitUntil: 'domcontentloaded' });
            await S.ready(page);
            const words = await page.locator('.lk-hall').innerText();
            const road = page.locator('.lk-hall__road');
            const order = (await road.innerText()).match(/#(\d+)/)?.[1];
            await follow(() => road.click());

            return [answer.status(), words.includes(her.f_name), number(`SELECT COUNT(*) FROM orders WHERE id=${order} AND customer_id=${HER} AND order_status IN ('pending','confirmed','processing','out_for_delivery')`) === 1 && (await page.locator('main, body').first().innerText()).includes(order)];
        });
        await step('FL-3772517477', 'the movements of the wallet are narrowed to what went out', [true, true, 0], async () => {
            rows(`INSERT INTO wallet_transactions (user_id,transaction_id,credit,debit,admin_bonus,balance,transaction_type,reference,storefront_country,currency_code,created_at,updated_at) VALUES (${HER},UUID(),11,0,0,0,'add_fund','J1','SA','SAR',NOW(),NOW()),(${HER},UUID(),0,12,0,0,'order_place','J1','SA','SAR',NOW(),NOW())`);
            undo.push(() => rows("DELETE FROM wallet_transactions WHERE reference='J1'"));
            await go('/wallet');
            const cameIn = () => page.locator('.lk-ledger__rows li.is-in').count();
            const was = await cameIn();
            await page.locator('#transactionFilterBtn').click();
            await page.locator('#ledger-filter [name=filter_by][value=debit]').evaluate((field) => field.closest('label').click());
            await S.after(page, (url) => url.searchParams.get('filter_by') === 'debit', () => page.locator('button[form="ledger-filter-form"]').click());
            await S.ready(page);

            return [was > 0, (await page.locator('.lk-ledger__rows').first().innerText()).includes('12.00'), await cameIn()];
        });
        const mark = `J1 ${Date.now()}`;
        await step('FM-12711a0e56', 'a customer writes to the desk with a picture', { type: 'Website problem', priority: 'High', words: true, pictures: 1 }, async () => {
            await go('/account-tickets');
            await page.locator('[data-lk-open="open-ticket"]').locator('visible=true').first().click();
            await page.fill('#ticket-subject', mark);
            await page.fill('#ticket-description', 'The page of J1');
            await page.locator('#open-ticket-form [name=ticket_priority][value=High]').evaluate((field) => field.closest('label').click());
            await page.locator('#attachmentfiles').setInputFiles({ name: 'seen.png', mimeType: 'image/png', buffer: picture(300) });
            await pause(500);
            await follow(() => page.locator('button[form="open-ticket-form"]').click());
            const [row] = rows(`SELECT id, type, priority, description, attachment FROM support_tickets WHERE subject=${quoted(mark)}`);
            if (row) undo.push(() => rows(`DELETE FROM support_tickets WHERE id=${row.id}`));

            return { type: row?.type, priority: row?.priority, words: row?.description === 'The page of J1', pictures: JSON.parse(row?.attachment || '[]').length };
        });
        await step('FM-f6067c13f6', 'a customer keeps a new address', { person: mark, city: 'Riyadh', kind: 'office', billing: '0' }, async () => {
            await go('/account-address');
            await page.locator('[data-lk-open="address-new"]').locator('visible=true').first().click();
            const form = page.locator('#address-new-form');
            await form.locator('[name=address_type][value=office]').evaluate((field) => field.closest('label').click());
            await form.locator('[name=name]').fill(mark);
            await form.locator('[type=tel]').locator('visible=true').first().fill('550001122');
            await form.locator('[name=city]').fill('Riyadh');
            if (await form.locator('input[name=zip]').isVisible()) await form.locator('input[name=zip]').fill('12345');
            await form.locator('textarea[name=address]').fill('Invented building 7');
            await follow(() => page.locator('button[form="address-new-form"]').click());
            const [row] = rows(`SELECT id, contact_person_name AS person, city, address_type AS kind, is_billing AS billing FROM shipping_addresses WHERE customer_id=${HER} AND contact_person_name=${quoted(mark)}`);
            if (row) undo.push(() => rows(`DELETE FROM shipping_addresses WHERE id=${row.id}`));

            return { person: row?.person, city: row?.city, kind: row?.kind, billing: String(row?.billing) };
        });
        await step('FM-ef076dea19', 'money is put into the wallet through the page of payments, for which the stand-in of the test world answers', [true, 25], async () => {
            const was = S.walletOf('SA', HER);
            const last = one('SELECT COUNT(*) FROM payment_requests');
            await go('/wallet');
            await page.locator('[data-lk-open="addFundToWallet"]').locator('visible=true').first().click();
            await page.fill('#add-fund-amount-input', '25');
            const way = page.locator('#add-fund-form [name=payment_method]').first();
            if (!await way.isChecked()) await S.tick(way);
            await page.locator('#add_fund_to_wallet_form_btn').click();
            const more = await until(() => Math.round((S.walletOf('SA', HER) - was) * 100) / 100, 25, 30000);
            undo.push(() => rows(`UPDATE users SET wallet_balance=${was} WHERE id=${HER}`));

            return [number('SELECT COUNT(*) FROM payment_requests') > Number(last), more];
        });
        const sent = (table, sql) => { rows(sql); const id = number(`SELECT MAX(id) FROM ${table}`); undo.push(() => rows(`DELETE FROM ${table} WHERE id=${id}`)); return id; };
        const papers = (...names) => JSON.stringify(names.map((name) => ({ file_name: name, storage: 'public' })));
        await step('EX-bf074b97ac', 'the paper the shop sent is downloaded from the letter and is the one that was sent', true, async () => {
            sent('chattings', `INSERT INTO chattings (user_id,seller_id,shop_id,message,attachment,sent_by_seller,seen_by_customer,seen_by_seller,seen_by_admin,status,created_at,updated_at) VALUES (${HER},1,(SELECT id FROM shops WHERE seller_id=1 LIMIT 1),'J1 a paper','${papers('world-notes.pdf')}',1,0,1,1,1,NOW(),NOW())`);
            await go('/chat/vendor?id=1');
            const link = page.locator('a.lk-paper').last();
            const [saved] = await Promise.all([page.waitForEvent('download'), link.click()]);

            return fs.readFileSync(await saved.path()).equals(fs.readFileSync(path.join(path.dirname(process.env.WORLD_ARTISAN), 'storage/app/public/chatting/world-notes.pdf')));
        });
        await step('BT-7763de83cd', 'an answer is sent to the shop by the lit button', [1, true], async () => {
            await go('/chat/vendor?id=1');
            const field = page.locator('.lk-writes textarea, .lk-writes [name=message]').first();
            await field.fill(mark);
            await page.locator('#msgSendBtn').click();
            const kept = () => number(`SELECT COUNT(*) FROM chattings WHERE user_id=${HER} AND message=${quoted(mark)} AND sent_by_customer=1`);
            const now = await until(kept, 1);
            undo.push(() => rows(`DELETE FROM chattings WHERE message=${quoted(mark)}`));

            return [now, await until(async () => (await page.locator('main, body').first().innerText()).includes(mark), true)];
        });
        const [bought] = rows(`SELECT o.id AS order_id, o.seller_id AS seller, d.id AS line, d.product_id AS product FROM orders o JOIN order_details d ON d.order_id=o.id JOIN products p ON p.id=d.product_id WHERE o.customer_id=${HER} AND o.is_guest=0 AND o.order_status='delivered' AND o.order_type='default_type' AND o.seller_is='seller' ORDER BY o.id LIMIT 1`);
        const review = sent('reviews', `INSERT INTO reviews (product_id,customer_id,order_id,status,rating,comment,attachment,created_at,updated_at) VALUES (${bought.product},${HER},${bought.order_id},1,4,'J1 review','${papers('world-picture.webp', 'world-notes.webp')}',NOW(),NOW())`);
        await step('BT-0ecb855ba0', 'a picture is taken out of what was written', [2, 1], async () => {
            const kept = () => JSON.parse(one(`SELECT attachment FROM reviews WHERE id=${review}`) || '[]').length;
            const was = kept();
            await go(`/account-order-details-reviews?id=${bought.order_id}`);
            await page.locator(`[data-target="#submitReviewModal${bought.line}"]`).locator('visible=true').first().click();
            await page.locator(`#submitReviewModal${bought.line}.show`).waitFor();
            await pause(500);
            await page.locator(`#submitReviewModal${bought.line} .remove-img-row-by-key`).last().click();

            return [was, await until(kept, 1)];
        });
        await step('BT-8afaf184e9', 'the shop of an order is asked from its page', String(bought.seller), async () => {
            const words = `${mark} order`;
            await go(`/account-order-details-vendor-info?id=${bought.order_id}`);
            await seen('BT-8afaf184e9').click();
            await page.locator('#chatting_modal.show').waitFor();
            await page.fill('#seller-chat-message', words);
            await page.locator('#chatting_modal button[type=submit]').click();
            const whose = () => one(`SELECT seller_id FROM chattings WHERE user_id=${HER} AND message=${quoted(words)}`);
            const found = await until(whose, String(bought.seller));
            rows(`DELETE FROM chattings WHERE message=${quoted(words)}`);

            return found;
        });
        await step(['SC-00dab14ce4', 'BT-65483fdfec'], 'how far a return came stands on its own page with what was written, and its picture is looked at large', [true, true], async () => {
            const [line] = rows(`SELECT d.id, d.order_id, d.product_id, d.price FROM orders o JOIN order_details d ON d.order_id=o.id WHERE o.customer_id=${HER} AND o.is_guest=0 AND o.order_status='delivered' AND d.id NOT IN (SELECT order_details_id FROM refund_requests) ORDER BY o.id LIMIT 1`);
            const back = { line: line.id, reason: `${mark} came broken` };
            sent('refund_requests', `INSERT INTO refund_requests (order_details_id,customer_id,status,amount,product_id,order_id,refund_reason,images,currency_code,storefront_country,created_at,updated_at) VALUES (${line.id},${HER},'pending',${line.price},${line.product_id},${line.order_id},${quoted(back.reason)},'[{"image_name":"world-picture.webp","storage":"public"}]','SAR','SA',NOW(),NOW())`);
            await go(`/refund-details/${back.line}`);
            const words = await page.locator('.lk-return').first().innerText();
            await page.locator('.lk-return__shown a').first().click();

            return [words.includes(back.reason), await until(() => isShown('#lightbox img.lb-image, .lightbox img'), true)];
        });
        await step('FM-5b06e1a0c0', 'the courier of an order is rated', { rating: 5, words: mark, whose: '1' }, async () => {
            const order = one(`SELECT id FROM orders WHERE customer_id=${HER} AND delivery_man_id=1 AND order_status='delivered' ORDER BY id DESC LIMIT 1`);
            rows(`DELETE FROM reviews WHERE customer_id=${HER} AND order_id=${order} AND delivery_man_id=1`);
            for (const address of [`/account-order-details-delivery-man-info?id=${order}`, `/account-order-details-reviews?id=${order}`, `/account-order-details?id=${order}`]) { await go(address); if (await button('FM-5b06e1a0c0').count()) break; }
            const opener = page.locator('[data-target*="eliver"][data-toggle=modal], [data-target*="ourier"][data-toggle=modal], [data-target*="eviewModal"][data-toggle=modal]').locator('visible=true').first();
            const form = button('FM-5b06e1a0c0').first();
            if (!await form.isVisible()) { await opener.click(); await form.waitFor(); await pause(500); }
            await form.locator('input[type=radio][value="5"]').evaluate((star) => (star.closest('label') || document.querySelector(`label[for="${star.id}"]`) || star).click());
            await form.locator('[name=comment]').fill(mark);
            await follow(() => form.locator('button[type=submit]').click());
            const [row] = rows(`SELECT id, rating, comment, delivery_man_id AS man FROM reviews WHERE customer_id=${HER} AND order_id=${order} AND delivery_man_id IS NOT NULL ORDER BY id DESC LIMIT 1`);
            if (row) undo.push(() => rows(`DELETE FROM reviews WHERE id=${row.id}`));

            return { rating: Number(row?.rating), words: row?.comment, whose: String(row?.man) };
        });
        await step('FL-5ac368e116', 'an order is asked for by its number and its telephone, and another telephone finds none', [true, false], async () => {
            await inTheShop();
            const [order] = rows("SELECT id, JSON_UNQUOTE(JSON_EXTRACT(shipping_address_data,'$.phone')) AS phone FROM orders WHERE storefront_country='SA' AND order_type='default_type' AND JSON_EXTRACT(shipping_address_data,'$.phone') IS NOT NULL ORDER BY id DESC LIMIT 1");
            const ask = async (telephone) => {
                await go('/track-order');
                await page.fill('#ask-order-id', String(order.id));
                await page.fill('#ask-phone', telephone);
                await follow(() => page.locator('.lk-lookup__send').click());
                await S.ready(page);

                return new URL(page.url()).pathname.endsWith('/result') && (await page.locator('.lk-orders-page').first().innerText()).includes(String(order.id));
            };

            return [await ask(order.phone), await ask('+966500000009')];
        });
    },
    /** The journal of the shop, and the page that is not there. */
    journal: async () => {
        setting('blog_feature_active_status', '1');
        await inTheShop();
        const [post] = rows('SELECT id, title, slug FROM blogs WHERE is_published=1 AND status=1 ORDER BY id LIMIT 1');
        await step('FL-af7aa7f820', 'a word is looked for in the articles', [true, true], async () => {
            await go('/blog');
            const titles = () => page.locator('a[href*="/blog/"]').evaluateAll((all) => [...new Set(all.map((link) => link.getAttribute('href').split('?')[0].split('/').pop()))]);
            const was = await titles();
            const field = page.locator('form.lk-journal__search [name=search]').first();
            await field.fill(post.title);
            await S.after(page, (url) => url.searchParams.has('search'), () => field.press('Enter'));
            const left = await page.locator('.lk-journal__found').innerText();

            return [was.length > 1, left.length > 0 && (await titles()).includes(post.slug)];
        });
        const read = async () => { await go(`/blog/${post.slug}`); await S.ready(page); };
        await step('BT-94ab5cfa10', 'the address of an article is copied', true, async () => {
            await read();

            return (await copied(() => page.locator('.lk-article__share [data-lk-copy]').click())).endsWith(`/blog/${post.slug}`);
        });
        for (const at of [0, 1, 2, 3]) {
            await read();
            if (await page.locator('.lk-article__share .share-on-social-media').count() <= at) break;
            const key = page.locator('.lk-article__share .share-on-social-media').nth(at);
            const network = (await key.getAttribute('data-social-media-name')).split('/')[0];
            await step('BT-312643e694', `an article is passed on through ${network}`, [true, true], () => passedOn(key, network, post.slug));
        }
        await step(['SC-8147c02ad0', 'FL-85c4eb0c20'], 'an address where nothing lives says so, and its field finds a product', [404, true, true], async () => {
            const answer = await page.goto(`${BASE}/nothing-lives-here`, { waitUntil: 'domcontentloaded' });
            const says = await isShown('.lk-lone');
            await page.locator('.lk-lone__search [name=name]').fill('Aloe');
            await S.after(page, (url) => url.pathname.endsWith('/products'), () => page.locator('.lk-lone__search button').click());
            await S.ready(page);

            return [answer.status(), says, await page.locator('#ajax-products-view .product-with-bg').count() > 0];
        });
    },
    /** The ways into an account: the eye in a password, the road of a new shop, the code of a telephone, the last step and the question whose account it is. */
    doors: async () => {
        await inTheShop();
        for (const [address, field] of [['/customer/auth/login', 'input[name=password]'], ['/customer/auth/sign-up', 'input[name=password]'], ['/vendor/auth/registration/index', '#password']]) {
            await step('BT-95a471ffe8', `${address}: the eye shows what is written in the password and hides it`, ['password', 'text', 'true', 'password'], async () => {
                await go(address);
                const place = page.locator(field).locator('visible=true').first();
                await place.fill('Seen-by-me-1');
                const key = place.locator('xpath=following::button[contains(@class,"lk-door__eye")][1]');
                const type = () => page.locator(field).evaluateAll((all) => all.find((one_) => one_.value === 'Seen-by-me-1').type);
                const was = await type();
                await key.click();
                const [now, says] = [await type(), await key.getAttribute('aria-pressed')];
                await key.click();

                return [was, now, says, await type()];
            });
        }
        await step('BT-07f73e89ff', 'the second step of a new shop is refused until the first is whole, and the first is gone back to', [0, 1, 0], async () => {
            await go('/vendor/auth/registration/index');
            const at = () => page.evaluate(() => [...document.querySelectorAll('[data-lk-step]')].findIndex((step_) => !step_.hidden));
            await page.locator('.lk-join__way [data-step="1"]').click();
            const refused = await at();
            await page.fill('#email', `j1-${Date.now()}@world.test`);
            await page.fill('#vendor-phone', '551234567');
            await page.fill('#password', 'Seen-by-me-1');
            await page.fill('#confirm_password', 'Seen-by-me-1');
            await page.locator('.lk-join__way [data-step="1"]').click();
            const on = await until(at, 1);
            await page.locator('.lk-join__way [data-step="0"]').click();

            return [refused, on, await until(at, 0)];
        });
        const ways = one("SELECT value FROM login_setups WHERE `key`='login_options'");
        undo.push(() => { rows(`UPDATE login_setups SET value=${quoted(ways)} WHERE \`key\`='login_options'`); artisan('cache:clear'); });
        rows("UPDATE login_setups SET value='{\"manual_login\":0,\"otp_login\":1,\"social_login\":0}' WHERE `key`='login_options'");
        artisan('cache:clear');
        const telephone = `5${String(Date.now()).slice(-8)}`;
        undo.push(() => rows(`DELETE FROM users WHERE phone LIKE '%${telephone}'`));
        await step('FM-d5dd7dde7f', 'the code that was sent opens the way, and a wrong one does not', [true, true], async () => {
            await go('/customer/auth/login');
            const form = page.locator('#customer-otp-login-form');
            await form.locator('.phone-input-with-country-picker').locator('visible=true').fill(telephone);
            await follow(() => form.locator('button[type=submit]').first().click());
            const code = one(`SELECT token FROM phone_or_email_verifications WHERE phone_or_email LIKE '%${telephone}' ORDER BY id DESC LIMIT 1`);
            const write = async (digits) => {
                for (const [place, digit] of [...digits].entries()) { await page.locator('.otp-field').nth(place).click(); await page.locator('.otp-field').nth(place).fill(digit); }
                await pause(400);
                await page.locator('.submitOTpVerifyForm').click({ timeout: 5000 }).catch(() => {});
                await pause(3500);
            };
            await write(code === '111111' ? '222222' : '1'.repeat(code.length));
            const stays = page.url().includes('verify');
            if (!await page.locator('.otp-field').count()) return `gone to ${page.url()}`;
            await write(code);

            return [stays, !page.url().includes('verify-account')];
        });
        await step('FM-d18c3d9d80', 'the last step of a new account keeps the name, and the customer is in', ['J1 Newcomer', true], async () => {
            const form = page.locator('#sign-up-form');
            if (!await form.count()) return `on ${page.url()}`;
            await form.locator('[name=name]').fill('J1 Newcomer');
            await follow(() => page.click('#customerInfoUpdateBtn'));
            const [row] = rows(`SELECT CONCAT_WS(' ',f_name,NULLIF(l_name,'')) AS name FROM users WHERE phone LIKE '%${telephone}'`);
            await go('/my-account');

            return [row?.name, page.url().includes('my-account')];
        });
        await step('BT-f81fb335b8', 'whoever comes from a network with an address the shop knows says it is them, and is in their account', [true, 'google', true], async () => {
            await inTheShop();
            const [her] = rows("SELECT id, email, login_medium, social_id, is_email_verified, temporary_token FROM users WHERE email='customer2.sa@world.test'");
            undo.push(() => rows(`UPDATE users SET login_medium=${quoted(her.login_medium)}, social_id=${quoted(her.social_id)}, is_email_verified=${her.is_email_verified}, temporary_token=${quoted(her.temporary_token)} WHERE id=${her.id}`));
            await go('/customer/auth/login');
            // What a network answers is put into the visit of this browser: no account of a network is open to the test world.
            const name = artisan('tinker', '--execute=echo config("session.cookie");').trim().split('\n').pop().trim();
            const cookie = decodeURIComponent((await page.context().cookies()).find((one_) => one_.name === name).value);
            const told = Buffer.from(JSON.stringify({ email: her.email, name: 'J1', f_name: 'J1', l_name: '', login_medium: 'google', social_id: '77' })).toString('base64');
            artisan('tinker', `--execute=$parts=explode('|',Crypt::decrypt('${cookie}',false));$visit=app('session')->driver();$visit->setId(end($parts));$visit->start();$visit->put('social_login_new_customer',json_decode(base64_decode('${told}'),true));$visit->save();`);
            await go(`/customer/auth/login/social/confirmation?identity=${encodeURIComponent(Buffer.from(her.email).toString('base64'))}`);
            await page.locator('#social-media-user-modal.show').waitFor();
            await pause(500);
            await follow(() => page.locator('#social-media-user-modal .get-view-by-onclick').click());
            await go('/my-account');

            return [page.url().includes('my-account'), one(`SELECT login_medium FROM users WHERE id=${her.id}`), (await page.locator('body').innerText()).includes(one(`SELECT f_name FROM users WHERE id=${her.id}`))];
        });
    },
    /** The figures the two apps draw, asked with a signed-in token. */
    figures: async () => {
        role = 'shop owner';
        device = 'the app by its API';
        await step('RT-1950807859', 'the app of a shop is told the orders of the year of that shop and of no other, and what was paid', [200, true, true, 401], async () => {
            const { token } = await signInToTheApp('seller1.sa@world.test');
            const { status, said: told } = await seller({ token }, 'GET', '/seller-center/figures?period=this_year');
            const hers = (what) => number(`SELECT COUNT(*) FROM orders WHERE seller_is='seller' AND seller_id=1 AND YEAR(created_at)=YEAR(NOW()) ${what}`);

            return [status, told.orders.value === hers(''), told.orders.paid === hers("AND payment_status='paid'"), (await seller({}, 'GET', '/seller-center/figures')).status];
        });
        role = 'platform admin';
        await step('RT-50031e9b52', 'the platform on the phone is told the orders of one market, their series and their money', [200, 'SA', true, true, 'SAR', 401], async () => {
            const { phone, grant, enrol, operator } = require('./phone');
            rows('INSERT IGNORE INTO platform_admin_audit_tail (id) VALUES (1)');
            grant(HER, '--confirm-owner');
            const { token } = await operator('owner@world.test', enrol(HER));
            const { status, data } = await phone(token, 'GET', '/figures?market=SA&period=this_month');
            const [market] = data.markets;
            const orders = number(`SELECT COUNT(*) FROM orders WHERE storefront_country='SA' AND created_at >= '${data.window.from}'`);

            return [status, market.market, market.orders.value === orders || `${market.orders.value} against ${orders}`, market.orders.series.reduce((all, one_) => all + one_, 0) === market.orders.value, market.sales[0].currency, (await phone(null, 'GET', '/figures')).status];
        });
    },
};

(async () => {
    browser = await launch();
    for (const [name, run] of Object.entries(groups)) {
        if (only && !only.includes(name)) continue;
        undo = [];
        device = 'desktop 1440';
        try { await run(); } catch (fault) { process.exitCode = 1; console.log(`FAULT ${name} stopped: ${fault.stack.split('\n').slice(0, 3).join(' ')}`); }
        for (const back of undo.reverse()) { try { await back(); } catch (fault) { process.exitCode = 1; console.log(`FAULT ${name} could not be put back: ${fault.message.slice(0, 200)}`); } }
        await page?.context().close().catch(() => {});
    }
    await browser.close();
    console.log(`${count()} checks, ${faults().length} faults`);
    process.exit(faults().length || process.exitCode ? 1 : 0);
})();
