// Theme Studio in a shop of one country (WORLD_COUNTRY), there and back: the owner opens the design the shop wears, changes the words of a section and adds another, and publishes; the site
// and the app show it, and neither did before. Then the version before is brought back and published, and both show what they showed at the start.
//
//   WORLD_COUNTRY=KW node e6-b-studio-there-and-back.js [--record]
const { WAIT, ALONE, BASE, launch, visitor, signIn, go, send, shot, rows, judge } = require('./lib');
const { Studio } = require('./studio');
const S = require('./shopper');

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e6-b-studio-there-and-back', { market });
    const one = (question) => rows(question)[0];
    const browser = await launch();
    const owner = await signIn(browser, 'owner', { width: 1600, height: 950 });
    owner.setDefaultTimeout(WAIT);
    owner.on('dialog', (dialog) => dialog.accept());
    const studio = new Studio(owner);
    // A shop whose designs are all drafts wears the newest of them first.
    if (!one('select id from themes where is_active = 1')) {
        await studio.open({ version: one("select max(id) as id from theme_versions where status = 'draft'").id, zone: 'home' });
        await studio.publish('أول نشر');
    }
    const worn = one('select id, name from themes where is_active = 1');
    const status = (id) => one(`select status from theme_versions where id = ${id}`)?.status;
    const latest = (state) => one(`select max(id) as id from theme_versions where theme_id = ${worn.id} and status = '${state}'`).id;
    const first = latest('published');
    const section = one(`select uuid, type, json_unquote(json_extract(settings, '$.title')) as title from theme_sections where theme_version_id = ${first} and page = 'home' and is_visible = 1 and type like 'product%' and coalesce(json_unquote(json_extract(settings, '$.title')), '') not in ('', 'null') order by sort_order limit 1`);
    const stamp = Date.now().toString().slice(-4);
    const changed = `اختيارات الشتاء ${stamp}`;
    const added = `أهلًا بكم في متجرنا ${stamp}`;

    const page = await visitor(browser);
    page.setDefaultTimeout(WAIT);
    const broken = [];
    for (const each of [owner, page]) each.on('response', (answer) => answer.status() >= 500 && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));

    // What a customer reads on the first page of the site, and what the app is given for its own.
    // The app names what it can draw (its capability_registry.dart); a section newer than that is left out for it.
    const app = async (path) => (await fetch(`${BASE}/api/v1/theme/${path}`, { headers: { Accept: 'application/json', lang: S.TONGUE, 'X-UI-Engine': '3', 'X-UI-Schema': '1', 'X-UI-Components': `${section.type},section_heading` } })).json();
    const reads = async (words, picture) => {
        await page.goto(`${S.shopOf(market)}/?seen=${Date.now()}`, { waitUntil: 'load' });
        await S.ready(page);
        const found = {};
        const home = JSON.stringify(await app('home'));
        for (const each of words) found[each] = [await page.getByRole('heading', { name: each, exact: true }).count() > 0, home.includes(JSON.stringify(each).slice(1, -1))];
        const seen = page.getByRole('heading', { name: words[words.length - 1], exact: true }).first();
        if (picture && await seen.count()) {
            await seen.evaluate((node) => window.scrollTo(0, node.getBoundingClientRect().top + window.scrollY - 220));
            await page.waitForTimeout(1500);
            await shot(page, `${market}-${picture}`, false);
        }

        return words.map((each) => found[each]);
    };
    const about = (address, method = 'POST') => [[method, address]];

    check('at the start the site and the app say the words of the section', about('/api/v1/theme/home', 'GET'), [[true, true]], await reads([section.title], 'site-before-the-studio'));
    const versionAtFirst = await app('version');

    // ---- edit, add and save
    await studio.open({ zone: 'home' });
    const draft = studio.version;
    check('the studio opens a draft and leaves what is published alone', about('/admin/theme/builder', 'GET'), ['draft', 'published', false], [status(draft), status(first), String(draft) === String(first)]);
    // By its place and not by its words: the draft the studio opened after an earlier publication is kept, with the words of that time.
    const mine = one(`select id from theme_sections where theme_version_id = ${draft} and page = 'home' and type = '${section.type}' and is_visible = 1 order by sort_order limit 1`);
    await studio.select(mine.id);
    await studio.fill({ title: changed });
    const heading = await studio.add('section_heading');
    const inTheWay = () => owner.evaluate(() => document.querySelectorAll('#ts-notices .tb-note--stop').length);
    const whenEmpty = await inTheWay();
    await studio.fill({ title: added });
    await owner.waitForTimeout(3500); await studio.settled();
    check('an empty section stands in the way of publishing until its words are written, and no longer', about('/admin/theme/builder/section/update'), [1, 0], [whenEmpty, await inTheWay()]);
    const place = (await studio.rows()).findIndex((row) => String(row.id) === String(mine.id));
    await studio.moveTo(heading, place);
    const kept = (id) => one(`select json_unquote(json_extract(settings, '$.title')) as title from theme_sections where id = ${id}`).title;
    check('what was changed and what was added are saved by themselves', about('/admin/theme/builder/section/update'), [changed, added], [kept(mine.id), kept(heading)]);
    await owner.frameLocator('#tb-frame').getByText(added).first().scrollIntoViewIfNeeded();
    await owner.waitForTimeout(1200);
    await shot(owner, `${market}-studio-the-draft`, false);
    await studio.open({ version: draft, zone: 'home' });
    check('opened again, the draft has both, one above the other', about('/admin/theme/builder', 'GET'), [place, place + 1], ((list) => [heading, mine.id].map((id) => list.findIndex((row) => String(row.id) === String(id))))(await studio.rows()));
    check('nobody outside reads a draft', about('/api/v1/theme/home', 'GET'), [[false, false], [false, false], [true, true]], await reads([changed, added, section.title]));

    // ---- publish
    await studio.publish(`كلمات الشتاء ${stamp}`);
    check('published: the draft is what is worn and the one before is kept', about('/admin/theme/version/publish'), ['published', 'archived'], [status(draft), status(first)]);
    check('the site and the app show the new words', about('/admin/theme/version/publish'), [[false, false], [true, true], [true, true]], await reads([section.title, changed, added], 'site-after-publishing'));
    const versionThen = await app('version');
    check('the app is told that something has changed', about('/api/v1/theme/version', 'GET'), true, JSON.stringify(versionThen) !== JSON.stringify(versionAtFirst), { note: JSON.stringify([versionAtFirst, versionThen]) });

    // ---- and back to the version before
    await go(owner, '/admin/theme');
    await shot(owner, `${market}-versions-of-the-design`, false);
    await send(owner, `form[action$="/version/restore"]:has([name=version_id][value="${first}"])`);
    const again = latest('draft');
    check('the version before comes back as a draft, and customers keep what they have', about('/admin/theme/version/restore'), [true, 'published'], [Number(again) > Number(draft), status(draft)]);
    await studio.open({ version: again, zone: 'home' });
    await studio.publish('عودة إلى النسخة السابقة');
    check('the site and the app show what they showed at the start', about('/admin/theme/version/publish'), [[false, false], [false, false], [true, true]], await reads([changed, added, section.title], 'site-after-going-back'));
    const like = (id) => rows(`select type, sort_order, is_visible, md5(settings) as settings from theme_sections where theme_version_id = ${id} order by page, sort_order, type`);
    check('and the design is the one of the start, section by section', about('/admin/theme/version/restore'), like(first), like(latest('published')));

    check('the studio and the site: nothing on the pages fails', about('/admin/theme/builder', 'GET'), [], [...studio.errors, ...new Set(broken)]);
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
