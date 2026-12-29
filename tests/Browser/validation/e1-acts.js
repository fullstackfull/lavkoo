// What somebody does in Theme Studio besides filling in fields, and what goes wrong while they do it. Each act is looked for in the studio, in the database and, where customers would see it, on the website.
//
//   node tests/Browser/validation/e1-acts.js [name of a group ...]       groups: sections slow pictures versions people odd
//   E1_ASSETS=/a/folder serves builder.js, studio.js and studio.css from there instead, which shows whether an act finds the fault it was written for
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { BASE, PASSWORD, SHOTS, launch, signIn, visitor, go, send, said } = require('./lib');
const { Studio } = require('./studio');

const DATABASE = `lavkoo_${path.basename(process.env.WORLD_HOME || 'e1')}`;
const sql = (query) => execFileSync('mysql', ['--default-character-set=utf8mb4', DATABASE, '-N', '-B', '-e', query], { encoding: 'utf8' }).trim();
const artisan = (...words) => execFileSync(process.env.WORLD_ARTISAN, words, { encoding: 'utf8' });
const groups = process.argv.slice(2).length ? process.argv.slice(2) : ['sections', 'slow', 'pictures', 'versions', 'people', 'odd'];
const TITLE = 'Acts of the studio';
const NAME = `${TITLE} ${new Date().toISOString().slice(5, 19).replace(/\D/g, '')}`;
const results = [];
const need = (truth, words) => { if (!truth) throw new Error(words); return true; };
const MARKET = 'QA';
const home = '/qa';

(async () => {
    const browser = await launch();
    const page = await signIn(browser, 'owner', { width: 1600, height: 950 });
    page.setDefaultTimeout(40000);
    page.on('dialog', (dialog) => dialog.accept());
    if (process.env.E1_ASSETS) await page.route(/\/assets\/lavkoo\/(js|css)\/(builder|studio)\.(js|css)/, (route) => { const file = path.join(process.env.E1_ASSETS, new URL(route.request().url()).pathname.split('/').pop()); return fs.existsSync(file) ? route.fulfill({ path: file }) : route.continue(); });
    const studio = new Studio(page);
    const step = async (name, work) => {
        const answer = await work().then((words) => (words === true || words === undefined ? 'yes' : words), async (fault) => { await page.screenshot({ path: path.join(SHOTS, `act-${name.replace(/\W+/g, '-').slice(0, 50)}.png`) }).catch(() => {}); return `NO: ${fault.message.split('\n')[0].slice(0, 260)}`; });
        results.push({ name, answer });
        console.log(`${name}: ${answer}`);
    };
    const settingsOf = (id) => JSON.parse(sql(`select settings from theme_sections where id=${id}`).replace(/\\\\/g, '\\') || '{}');
    const drawn = async (words) => { await page.waitForTimeout(700); await page.frameLocator('#tb-frame').getByText(words).first().waitFor({ state: 'attached', timeout: 40000 }); return true; };

    /* A theme of its own, which no customer sees. */
    for (const id of sql(`select id from themes where name like '${TITLE}%'`).split('\n').filter(Boolean)) {
        await go(page, `/admin/theme?storefront=${MARKET}`);
        const form = page.locator(`form[action$="/admin/theme/delete"]:has([name=id][value="${id}"])`);
        if (await form.count()) await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), form.evaluate((node) => node.submit())]);
    }
    await go(page, `/admin/theme?storefront=${MARKET}`);
    await send(page, 'form[action$="/admin/theme/store"]', { name: NAME, starter: 'pure_ivory', storefront_country: MARKET });
    await studio.ready();
    const theme = sql(`select id from themes where name='${NAME}' order by id desc limit 1`);
    const draft = studio.version;
    console.log(`theme ${theme} draft ${draft}`);
    const lastVersion = (states) => sql(`select coalesce(max(id), '') from theme_versions where theme_id=${theme} and status in (${states})`);
    const open = async () => {
        // The acts of the versions publish the draft of the theme; the acts after them edit a new one.
        if (!lastVersion("'draft'")) {
            await go(page, `/admin/theme?storefront=${MARKET}`);
            await send(page, `form[action$="/version/restore"]:has([name=version_id][value="${lastVersion("'archived'")}"])`);
        }
        return studio.open({ version: lastVersion("'draft'"), zone: 'home', market: MARKET });
    };

    if (groups.includes('sections')) {
        let heading;
        await step('a section is added and its words are kept by themselves', async () => {
            heading = await studio.add('section_heading'); await studio.fill({ title: 'أول كلمات', title_en: 'First words' });
            await drawn('أول كلمات');
            return need(settingsOf(heading).title === 'أول كلمات', `the database holds ${settingsOf(heading).title}`);
        });
        await step('undo takes a change back and redo gives it again', async () => {
            // What is changed within four seconds is one step back.
            await page.waitForTimeout(4300); await studio.fill({ title: 'كلمات ثانية' });
            await page.click('#ts-undo'); await studio.saved();
            need(settingsOf(heading).title === 'أول كلمات', `after undo: ${settingsOf(heading).title}`);
            await page.click('#ts-redo'); await studio.saved();
            return need(settingsOf(heading).title === 'كلمات ثانية', `after redo: ${settingsOf(heading).title}`);
        });
        await step('a duplicate has the same words and a life of its own', async () => {
            await studio.select(heading);
            const before = await studio.rows();
            await page.click('#tb-duplicate'); await page.waitForFunction((many) => document.querySelectorAll('#tb-structure .tb-item').length > many, before.length); await studio.settled();
            const copy = (await studio.rows()).find((row) => !before.some((one) => one.id === row.id)).id;
            await studio.select(copy); await studio.fill({ title: 'كلمات النسخة' });
            need(settingsOf(copy).title === 'كلمات النسخة', 'the copy did not take its own words');
            return need(settingsOf(heading).title === 'كلمات ثانية', 'the first one changed with its copy');
        });
        await step('the order changes with the keyboard and stays', async () => {
            await studio.moveTo(heading, 0); await open();
            return need((await studio.rows())[0].id === heading, 'it is not the first after reopening');
        });
        await step('the order changes with the mouse and stays', async () => {
            const first = page.locator('#tb-structure .tb-item').nth(0); const third = page.locator('#tb-structure .tb-item').nth(2);
            await first.locator('.tb-item__grip').dragTo(third, { targetPosition: { x: 20, y: 30 } }); await page.waitForTimeout(800); await studio.settled();
            await open();
            const at = (await studio.rows()).findIndex((row) => row.id === heading);
            return need(at > 0, 'it did not move') && `now at place ${at + 1}`;
        });
        await step('a hidden section leaves the page and comes back', async () => {
            await studio.toggle(heading);
            need(sql(`select is_visible from theme_sections where id=${heading}`) === '0', 'the database says it is shown');
            await page.waitForTimeout(3000);
            need(await page.frameLocator('#tb-frame').locator(`[data-tb-section="${heading}"]`).count() === 0, 'the preview still draws it');
            await studio.toggle(heading);
            return drawn('كلمات ثانية');
        });
        await step('a section is copied to the draft of another market and to no other', async () => {
            const count = () => Object.fromEntries(sql("select ifnull(t.storefront_country,'SA'), count(*) from theme_sections s join theme_versions v on v.id=s.theme_version_id join themes t on t.id=v.theme_id where json_unquote(json_extract(s.settings, '$.title'))='كلمات ثانية' group by 1").split('\n').filter(Boolean).map((line) => line.split('\t')));
            const before = count();
            await studio.select(heading);
            await page.selectOption('#ts-market', 'BH'); await page.waitForTimeout(3000);
            const after = count();
            need(Number(after.BH || 0) === Number(before.BH || 0) + 1, `BH had ${before.BH || 0} and has ${after.BH || 0}`);
            for (const market of Object.keys(after)) if (market !== 'BH') need(after[market] === before[market], `${market} changed as well`);
            const holder = sql("select v.status from theme_sections s join theme_versions v on v.id=s.theme_version_id join themes t on t.id=v.theme_id where t.storefront_country='BH' order by s.id desc limit 1");
            return need(holder === 'draft', `it went into a version that is ${holder}`);
        });
        await step('a deleted section is gone and undo brings it back', async () => {
            await studio.select(heading); await page.click('#tb-delete'); await studio.settled();
            need(!(await studio.rows()).some((row) => row.id === heading), 'it is still in the list');
            await page.click('#ts-undo'); await page.waitForTimeout(800); await studio.settled();
            return drawn('كلمات ثانية');
        });
    }

    if (groups.includes('slow')) {
        await step('the look is not called lost while the preview is still arriving', async () => {
            await open(); await studio.show('look'); await page.click('#ts-groups [data-group="preset"]');
            await page.evaluate(() => document.getElementById('tb-frame').contentDocument.body.remove());
            await Promise.all([page.waitForResponse((answer) => answer.url().includes('/studio/look')), page.click('.ts-preset[data-preset="forest"]')]);
            await page.waitForTimeout(900);
            const words = await page.getAttribute('#tb-status', 'class');
            return need(!/is-error/.test(words), 'it says that the save failed');
        });
        await step('a list that comes late does not open over the next field', async () => {
            await open(); const id = await studio.add('product_slider'); await studio.fill({ source: 'category' });
            await page.route('**/builder/resources**', async (route) => { await new Promise((go_) => setTimeout(go_, 1200)); await route.continue(); });
            const box = page.locator('#tb-inspector .tb-field[data-field="source_id"]');
            await box.locator('input[type=search]').click(); await page.locator('#tb-inspector-title, .tb-pane--inspector .tb-pane__head').first().click(); await page.evaluate(() => document.activeElement.blur());
            await page.waitForTimeout(2600); await page.unroute('**/builder/resources**');
            const isHidden = await box.locator('.tb-picker__results').isHidden();
            // A shelf whose category was never chosen is a reason not to publish: it does not stay in the draft the later steps publish.
            await studio.select(id); await page.click('#tb-delete'); await studio.settled();
            return need(isHidden, 'the list stands open');
        });
        await step('nothing lies over the names of the pages', async () => {
            const over = [];
            for (const width of [1366, 1600, 1920]) {
                await page.setViewportSize({ width, height: 950 }); await page.waitForTimeout(400);
                if (await page.evaluate(() => { const boxes = [...document.querySelectorAll('.tb-bar__group')].map((node) => node.getBoundingClientRect()); return boxes.some((one, place) => boxes.some((two, other) => other > place && one.left < two.right - 1 && two.left < one.right - 1 && one.top < two.bottom - 1 && two.top < one.bottom - 1)) || [...document.querySelectorAll('.tb-bar__group')].some((node) => node.scrollWidth > node.clientWidth + 1); })) over.push(width);
            }
            await page.setViewportSize({ width: 1600, height: 950 });
            return need(!over.length, `the parts of the bar overlap at ${over.join(' ')}`);
        });
    }

    if (groups.includes('pictures')) {
        const files = path.join(SHOTS, 'files'); fs.mkdirSync(files, { recursive: true });
        execFileSync('convert', ['-size', '1600x900', 'gradient:#053522-#C9A77E', path.join(files, 'first.jpg')]);
        execFileSync('convert', ['-size', '1400x1000', 'gradient:#A9804E-#F7F4EA', path.join(files, 'second.png')]);
        fs.writeFileSync(path.join(files, 'script.svg'), '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><rect width="10" height="10"/></svg>');
        fs.writeFileSync(path.join(files, 'handler.svg'), '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10" onload="alert(1)"><rect width="10" height="10"/></svg>');
        fs.writeFileSync(path.join(files, 'outside.svg'), '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10"><image xlink:href="http://127.0.0.1:9/x.png" width="10" height="10"/></svg>');
        const assets = () => Number(sql('select count(*) from theme_assets'));
        let hero;
        const openLibrary = async () => { await page.locator('#tb-inspector [data-field="image"] .tb-image__actions button').nth(1).click(); await page.locator('#tb-media.is-open').waitFor(); await page.waitForTimeout(900); };
        await open();
        hero = await studio.add('split_banner');
        await page.click('#tb-tabs [data-tab="content"]');
        if (await page.locator('#tb-inspector .tb-block').count()) await page.locator('#tb-inspector .tb-block__label').first().click(); else await page.click('#tb-inspector [data-adds]');
        await page.locator('#tb-inspector [data-field="image"]').waitFor(); await page.waitForTimeout(500);
        let used;
        await step('a picture is uploaded, used and shown', async () => {
            await openLibrary(); const before = assets();
            await page.setInputFiles('#tb-file', path.join(files, 'first.jpg')); await page.waitForTimeout(5000);
            need(assets() === before + 1, `${assets() - before} pictures were kept`);
            await page.click('#ts-media-use'); await studio.saved();
            used = await studio.holds('image');
            await page.waitForTimeout(2500);
            const loaded = await page.frameLocator('#tb-frame').locator(`[data-tb-section="${hero}"] img`).first().evaluate((node) => { node.loading = 'eager'; return Promise.race([node.decode().then(() => node.naturalWidth, () => 0), new Promise((late) => setTimeout(() => late(0), 15000))]); });
            return need(loaded > 0, 'the preview does not show it') && used;
        });
        await step('a picture is cropped and the cropped one is used', async () => {
            await openLibrary(); await page.click('#ts-media-crop'); await page.waitForTimeout(800);
            await page.locator('#ts-crop-tools [data-shape]:not([hidden])').nth(1).click(); await page.waitForTimeout(400);
            const before = assets(); await page.click('#ts-crop-save'); await page.waitForTimeout(5000);
            if (await page.locator('#tb-media.is-open').count()) await page.click('#ts-media-use');
            await studio.saved();
            return need(assets() >= before, 'a picture was lost') && `${used} became ${await studio.holds('image')}, cut from picture ${sql('select cropped_from_id from theme_assets order by id desc limit 1')}`;
        });
        await step('a picture in use cannot be deleted', async () => {
            await openLibrary(); const before = assets();
            if (!await page.locator('#ts-media-remove').isVisible()) await page.locator('#tb-media-grid .tb-media-item').first().click();
            await page.click('#ts-media-remove'); await page.waitForTimeout(2500);
            const words = (await page.textContent('#ts-media-said')).trim();
            need(assets() === before, 'it was deleted');
            return `yes, told: ${words}`;
        });
        await step('one picture takes the place of another everywhere it stands', async () => {
            await page.setInputFiles('#tb-file', path.join(files, 'second.png')); await page.waitForTimeout(5000);
            const old = sql(`select settings from theme_blocks where theme_section_id=${hero} limit 1`);
            await page.click('#ts-media-exchange'); await page.waitForTimeout(4000);
            if (await page.locator('#tb-media.is-open').count()) await page.keyboard.press('Escape');
            await studio.settled();
            return need(sql(`select settings from theme_blocks where theme_section_id=${hero} limit 1`) !== old, 'the card still names the old picture');
        });
        await step('a picture nobody uses can be deleted', async () => {
            await open(); await studio.select(hero); await page.locator('#tb-inspector .tb-block__label').first().click(); await page.locator('#tb-inspector [data-field="image"]').waitFor(); await page.waitForTimeout(500);
            await openLibrary(); await page.setInputFiles('#tb-file', path.join(files, 'first.jpg')); await page.waitForTimeout(5000);
            const before = assets(); await page.click('#ts-media-remove'); await page.waitForTimeout(2500);
            return need(assets() === before - 1, `there were ${before} and there are ${assets()}: ${(await page.textContent('#ts-media-said')).trim()}`);
        });
        for (const name of ['script.svg', 'handler.svg', 'outside.svg']) await step(`a drawing with ${name.split('.')[0]} is refused or cleaned`, async () => {
            const before = assets(); await page.setInputFiles('#tb-file', path.join(files, name)); await page.waitForTimeout(2500);
            if (assets() === before) return `refused, told: ${(await page.textContent('#ts-media-said')).trim()}`;
            const kept = await (await fetch(BASE + sql('select path from theme_assets order by id desc limit 1').replace(/^(\/?public)?\/?(storage\/)?/, '/storage/'))).text();
            return need(!/script|onload|127\.0\.0\.1:9/.test(kept), 'it was taken in as it was') && 'cleaned';
        });
        await page.keyboard.press('Escape');
    }

    if (groups.includes('versions')) {
        const status = (id) => sql(`select status from theme_versions where id=${id}`);
        const live = (id) => sql(`select is_active from themes where id=${id}`);
        const worn = sql(`select id from themes where storefront_country='${MARKET}' and is_active=1`);
        const shop = await visitor(browser, { width: 390, height: 844 });
        const customersRead = async (words) => { await shop.goto(`${BASE}${home}`, { waitUntil: 'load', timeout: 90000 }); return (await shop.content()).includes(words); };
        const versionNow = async (words) => { const id = (await studio.rows()).find((row) => row.type === 'section_heading')?.id || await studio.add('section_heading'); await studio.select(id); await studio.fill({ title: words }); };
        const editDraft = async (words) => { const id = sql(`select max(id) from theme_versions where theme_id=${theme} and status='draft'`); await studio.open({ version: id, zone: 'home', market: MARKET }); await versionNow(words); return id; };
        let first; let second;
        await step('a published theme that nobody chose is not shown to customers', async () => {
            first = await editDraft('الإصدار الأول'); await studio.publish('first', { activate: false });
            need(status(first) === 'published' && live(theme) === '0', `${status(first)} ${live(theme)}`);
            return need(!await customersRead('الإصدار الأول'), 'customers read it');
        });
        await step('chosen, it is what customers see, and the next edit is a new draft', async () => {
            await go(page, `/admin/theme?storefront=${MARKET}`);
            const form = page.locator(`form[action$="/admin/theme/activate"]:has([name=id][value="${theme}"])`);
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), form.locator('button').click()]);
            need(await customersRead('الإصدار الأول'), 'customers do not read it');
            await studio.open({ zone: 'home', market: MARKET });
            second = await editDraft('الإصدار الثاني');
            need(second !== first, 'the published version itself was edited');
            return need(!await customersRead('الإصدار الثاني'), 'customers read a draft');
        });
        await step('a planned publication happens at its time and not before', async () => {
            await go(page, `/admin/theme?storefront=${MARKET}`);
            const form = `form[action$="/version/schedule"]:has([name=version_id][value="${second}"])`;
            // The plan is offered once the server cron has been seen; after a reset that takes the scheduler a few minutes.
            for (let looked = 0; looked < 30 && !await page.locator(form).count(); looked += 1) { await page.waitForTimeout(10000); await go(page, `/admin/theme?storefront=${MARKET}`); }
            need(await page.locator(form).count(), `no plan is offered; the server cron was seen last at ${sql("select value from business_settings where type='scheduler_last_run_at'")}`);
            const clock = execFileSync('date', ['+%Y-%m-%dT%H:%M', '-d', 'tomorrow'], { encoding: 'utf8', env: { ...process.env, TZ: 'Asia/Qatar' } }).trim();
            await send(page, form, { publish_at: clock });
            need(status(second) === 'draft' && sql(`select publish_at is not null from theme_versions where id=${second}`) === '1', 'it is not planned');
            artisan('theme:publish-due'); need(status(second) === 'draft', 'it went out before its time');
            sql(`update theme_versions set publish_at=date_sub(now(), interval 1 day) where id=${second}`);
            artisan('theme:publish-due'); need(status(second) === 'published', `at its time it is ${status(second)}`);
            need(status(first) === 'archived', `the first one is ${status(first)}`);
            return need(await customersRead('الإصدار الثاني'), 'customers do not read it');
        });
        await step('an earlier version comes back as a draft, and once published it is what customers see', async () => {
            await go(page, `/admin/theme?storefront=${MARKET}`);
            await send(page, `form[action$="/version/restore"]:has([name=version_id][value="${first}"])`);
            const draftAgain = sql(`select max(id) from theme_versions where theme_id=${theme} and status='draft'`);
            need(draftAgain && draftAgain !== first, 'no draft was made');
            need(await customersRead('الإصدار الثاني'), 'customers lost the version they had');
            await studio.open({ version: draftAgain, zone: 'home', market: MARKET }); await studio.publish('back again', { activate: false });
            return need(await customersRead('الإصدار الأول') && !await customersRead('الإصدار الثاني'), 'customers do not see the earlier one');
        });
        await step('a whole design is copied to another market as a draft', async () => {
            await go(page, `/admin/theme?storefront=${MARKET}`);
            const seen = sql("select max(id) from theme_versions where theme_id in (select id from themes where storefront_country='AE' and is_active=1) and status='published'");
            const from = sql(`select max(id) from theme_versions where theme_id=${theme} and status='published'`);
            await send(page, `form[action$="/copy-to-market"]:has([name=version_id][value="${from}"])`, { market: 'AE' });
            const [holder, state] = sql("select t.id, v.status from theme_versions v join themes t on t.id=v.theme_id where t.storefront_country='AE' order by v.id desc limit 1").split('\t');
            need(state === 'draft', `the copy is ${state}`);
            const shared = sql(`select count(*) from theme_sections a join theme_versions v on v.id=a.theme_version_id where v.theme_id=${holder} and a.id in (select s.id from theme_sections s where s.theme_version_id=${from})`);
            need(shared === '0', 'both markets hold the same rows');
            return need(sql("select max(id) from theme_versions where theme_id in (select id from themes where storefront_country='AE' and is_active=1) and status='published'") === seen, 'the version AE shows changed');
        });
        await step('the theme customers see cannot be deleted; a market goes back to the shared one and to its own', async () => {
            await go(page, `/admin/theme?storefront=${MARKET}`);
            need(!await page.locator(`form[action$="/admin/theme/delete"] [name=id][value="${theme}"]`).count(), 'deleting it is offered');
            await send(page, `form[action$="/return-to-shared"]:has([name=id][value="${theme}"])`);
            need(live(theme) === '0' && sql(`select count(*) from themes where storefront_country='${MARKET}' and is_active=1`) === '0', 'the market still wears its own');
            need(!await customersRead('الإصدار الأول'), 'customers still see its own');
            const shared = (await shop.$$eval('[data-tb-section]', (list) => list.map((one) => one.dataset.tbSection))).length;
            await go(page, `/admin/theme?storefront=${MARKET}`);
            await send(page, `form[action$="/admin/theme/activate"]:has([name=id][value="${worn}"])`);
            return need(live(worn) === '1', 'its own did not come back') && `the shared theme showed ${shared} sections`;
        });
        await shop.context().close();
    }

    if (groups.includes('people')) {
        const role = sql("select admin_role_id from admins where email='staff4.ae@world.test'");
        sql("update admins set admin_role_id=6 where email='staff4.ae@world.test'");
        const other = await signIn(browser, 'staff4.ae', { width: 1440, height: 900 });
        other.on('dialog', (dialog) => dialog.accept());
        const foreign = sql(`select max(v.id) from theme_versions v join themes t on t.id=v.theme_id where t.storefront_country='${MARKET}'`);
        const own = sql("select max(v.id) from theme_versions v join themes t on t.id=v.theme_id where t.storefront_country='AE' and v.status='draft'");
        await step('a designer of the Emirates opens a draft of their own market', async () => {
            const answer = await other.goto(`${BASE}/admin/theme/builder?version=${own}&page=home`, { waitUntil: 'load' });
            return need(answer.status() === 200 && await other.getAttribute('.tb-app', 'data-version') === own, `${answer.status()} ${other.url()}`);
        });
        await step('the draft of another market is not opened for them', async () => {
            const answer = await other.goto(`${BASE}/admin/theme/builder?version=${foreign}&page=home`, { waitUntil: 'load' });
            const version = await other.locator('.tb-app').count() ? await other.getAttribute('.tb-app', 'data-version') : null;
            return need(answer.status() !== 200 || version !== foreign, 'it is open') && `answered ${answer.status()}${version ? `, with their own ${version}` : ''}`;
        });
        await step('a save for another market sent by hand writes nothing', async () => {
            await other.goto(`${BASE}/admin/theme/builder?version=${own}&page=home`, { waitUntil: 'load' });
            const [section, before] = [sql(`select max(id) from theme_sections where theme_version_id=${foreign}`), sql(`select md5(group_concat(settings order by id)) from theme_sections where theme_version_id=${foreign}`)];
            const answers = await other.evaluate(async ({ id, version }) => {
                const data = document.querySelector('.tb-app').dataset; const token = document.querySelector('meta[name="_token"],meta[name="csrf-token"]').content;
                const ask = (url, body) => fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) }).then((answer) => answer.status);
                return [await ask(data.urlUpdate, { section_id: Number(id), settings: { title: 'taken over' } }), await ask('/admin/theme/studio/look', { version_id: Number(version), look: { colors: { primary: '#ff0000' } } }), await ask('/admin/theme/version/publish', { version_id: Number(version) }), await ask('/admin/theme/return-to-shared', { id: 1 })];
            }, { id: section, version: foreign });
            return need(sql(`select md5(group_concat(settings order by id)) from theme_sections where theme_version_id=${foreign}`) === before, 'it was written') && `answered ${answers.join(' ')}`;
        });
        await other.context().close();
        sql(`update admins set admin_role_id=${role} where email='staff4.ae@world.test'`);
        await step('a member of staff without the right does not reach the studio', async () => {
            const desk = await signIn(browser, 'staff2.kw', { width: 1200, height: 800 });
            const answer = await desk.goto(`${BASE}/admin/theme/builder`, { waitUntil: 'domcontentloaded' });
            const is = await desk.locator('.tb-app').count(); await desk.context().close();
            return need(!is, 'it is open') && `answered ${answer.status()} at ${new URL(answer.url()).pathname}`;
        });
        await step('a draft is not shown to a visitor who only knows its number', async () => {
            await open(); const id = await studio.add('section_heading'); await studio.fill({ title: 'سر لم ينشر' });
            const guest = await visitor(browser);
            const leaks = [];
            for (const address of [`${home}?studio_version=${studio.version}`, `${home}?theme_preview=${studio.version}`, `${home}?preview_token=wrong`, `${home}/theme-preview/${studio.version}?token=wrong`, `/theme-preview/${studio.version}`]) {
                const answer = await guest.goto(`${BASE}${address}`, { waitUntil: 'domcontentloaded' });
                if ((await guest.content()).includes('سر لم ينشر')) leaks.push(address); else if (answer.status() >= 500) leaks.push(`${address} answers ${answer.status()}`);
            }
            await guest.context().close(); await studio.select(id); await page.click('#tb-delete'); await studio.settled();
            return need(!leaks.length, leaks.join(' '));
        });
        await step('a session that ended while editing is said, and the words stay on the screen', async () => {
            const desk = await signIn(browser, 'designer', { width: 1600, height: 950 }); desk.on('dialog', (dialog) => dialog.accept());
            const mine = new Studio(desk); await mine.open({ version: studio.version, zone: 'home', market: MARKET });
            await mine.add('section_heading');
            // A page that is still loading when somebody signs out writes the session back: DEF-E1-14.
            await desk.waitForLoadState('networkidle'); await desk.waitForTimeout(5000);
            const door = await desk.context().newPage(); await door.goto(`${BASE}/admin/logout`, { waitUntil: 'load' });
            await mine.at('title').fill('قبل انتهاء الجلسة'); await mine.at('title').press('Tab'); await desk.waitForTimeout(5000);
            const words = (await desk.textContent('#tb-status')).trim(); const isMarked = await desk.locator('.tb-app.has-unsaved').count(); const holds = await mine.holds('title');
            need(isMarked && holds === 'قبل انتهاء الجلسة' && /انتهت جلستك/.test(words), `marked ${isMarked}, holds ${holds}, told ${words}`);
            await door.goto(`${BASE}/login/employee`); await door.fill('[name=email]', 'designer@world.test'); await door.fill('[name=password]', PASSWORD);
            await door.locator('[name=password]').press('Enter'); await door.waitForURL((url) => !url.pathname.includes('login'), { waitUntil: 'commit' });
            await desk.waitForFunction(() => !document.querySelector('.tb-app.has-unsaved'), null, { timeout: 60000 });
            await desk.context().close();
            return need(sql('select json_unquote(json_extract(settings,"$.title")) from theme_sections where theme_version_id=' + studio.version + ' order by id desc limit 1') === 'قبل انتهاء الجلسة', 'signed in again, and it was not sent') && `yes, told: ${words}; signed in again in another window, they were sent`;
        });
    }

    if (groups.includes('odd')) {
        await step('very long words stay inside the page on a phone, a tablet and a desktop', async () => {
            await page.context().newPage().then((one) => one.close());
            await open(); const id = await studio.add('product_slider'); const long = 'كلمةطويلةجدابلافراغات'.repeat(12);
            await studio.fill({ title: long, title_en: 'Averyveryverylongwordwithoutanyspace'.repeat(8) });
            const wide = [];
            for (const device of ['mobile', 'tablet', 'desktop']) { await page.click(`[data-device="${device}"]`); await page.waitForTimeout(1800); const over = await page.frameLocator('#tb-frame').locator('body').evaluate(() => document.documentElement.scrollWidth - innerWidth); if (over > 1) wide.push(`${device} ${over}`); }
            await studio.select(id); await page.click('#tb-delete'); await studio.settled();
            return need(!wide.length, `wider than the screen: ${wide.join(', ')}`);
        });
        await step('a section whose category has no products shows no empty frame to customers', async () => {
            const withoutProducts = () => sql('select c.id from categories c left join products p on p.category_id=c.id where p.id is null and c.position=0 limit 1');
            // Where every category has products, one without any is laid down for the length of this act.
            if (!withoutProducts()) {
                sql("insert into categories (name, slug, parent_id, position, status, icon, icon_storage_type, home_status, priority, created_at, updated_at) select 'Shelf without goods', 'shelf-without-goods', 0, 0, 1, icon, icon_storage_type, 0, 99, now(), now() from categories order by id limit 1");
                artisan('cache:clear');
            }
            const empty = withoutProducts();
            await open(); const id = await studio.add('category_showcase'); await page.click('#tb-tabs [data-tab="content"]');
            const box = page.locator('#tb-inspector .tb-field', { has: page.locator('[data-key="category_id"]') }).first();
            await box.locator('.tb-picker input[type="search"]').click(); await box.locator('.tb-picker input[type="search"]').pressSequentially(sql(`select name from categories where id=${empty}`)); await box.locator(`.tb-picker__results button[data-value="${empty}"]`).click(); await studio.saved();
            const kept = sql(`select json_unquote(json_extract(settings,"$.category_id")) from theme_sections where id=${id}`);
            const visitor = await page.context().newPage(); await visitor.goto(`${BASE}/${MARKET.toLowerCase()}?studio_version=${studio.version}`, { waitUntil: 'load' });
            const frames = await visitor.locator(`[data-tb-section="${id}"]`).count(); const height = frames ? (await visitor.locator(`[data-tb-section="${id}"]`).first().boundingBox())?.height : 0; const words = frames ? (await visitor.locator(`[data-tb-section="${id}"]`).first().innerText()).replace(/\s+/g, ' ').trim() : ''; await visitor.close();
            const told = (await page.locator(`#tb-structure .tb-item[data-id="${id}"]`).textContent()).replace(/\s+/g, ' ').trim();
            await studio.select(id); await page.click('#tb-delete'); await studio.settled();
            return need(Number(kept) > 0 && !height, `category ${kept}, a frame of ${height} px stands in the page and says: ${words}`) && `yes; the list of the studio says: ${told}`;
        });
        sql("delete from categories where slug='shelf-without-goods'");
        artisan('cache:clear');
    }

    if (studio.errors.length) console.log('ERRORS OF SCRIPTS', [...new Set(studio.errors)].join(' | '));
    const wrong = results.filter((one) => /^NO:/.test(one.answer));
    fs.writeFileSync(path.join(SHOTS, `acts-${groups.join('-')}.json`), JSON.stringify(results, null, 1));
    console.log(`${results.length - wrong.length} of ${results.length} as expected`);
    await browser.close();
    process.exit(wrong.length ? 1 : 0);
})().catch((fault) => { console.error(fault.message); process.exit(1); });
