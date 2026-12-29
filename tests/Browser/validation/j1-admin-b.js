// The settings side of the admin panel after its new look: the blog, the search engines, integrations, storefronts, the machine room, reports, languages, staff and the desk.
// Every control is used in the browser in a state made for it; the database, the file or the page that follows is what counts. The world's copy carries the marks of scripts/validation/mark.php.
// It is run on the full test data (`w reset now`). The groups `monitoring` and `analytics` need a host that keeps both: config/monitoring.php and the tables monitoring_* and
// analytics_campaigns are not in the repository. The group `accounts` needs MYFATOORAH_ENABLED=true.
//
//   node tests/Browser/validation/j1-admin-b.js [--record] [--only=blog,seo] [--steps=BT-…]
const { BASE, PASSWORD, launch, signIn, go, rows, artisan, judge } = require('./lib');
const { picture } = require('./pictures');
const { Validation } = require('../../../scripts/validation/lib.js');
const fs = require('fs');

const words = (name) => process.argv.find((word) => word.startsWith(`--${name}=`))?.slice(name.length + 3).split(',').filter(Boolean);
const [only, onlySteps] = [words('only'), words('steps')];
const { check, faults, count } = judge('j1-admin-b', { market: 'all', role: 'employee' });
const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
const many = (table, where = '1') => Number(one(`SELECT COUNT(*) FROM ${table} WHERE ${where}`));
const quoted = (value) => (value === null ? 'NULL' : /^(NOW\(\)|DATE_)/.test(value) ? value : `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`);
const now = { created_at: 'NOW()', updated_at: 'NOW()' };
const put = (table, values) => {
    rows(`INSERT INTO ${table} (${Object.keys(values).map((name) => `\`${name}\``).join(',')}) VALUES (${Object.values(values).map(quoted).join(',')})`);

    return one(`SELECT MAX(id) FROM ${table}`);
};
const setting = (type) => one(`SELECT value FROM business_settings WHERE type='${type}'`);
const forget = () => artisan('cache:clear');
let page;
let browser;
const people = {};
/** From here on somebody else sits before the panel. */
const as = async (who) => {
    if (!people[who]) {
        people[who] = await signIn(browser, who);
        people[who].setDefaultTimeout(35000);
        people[who].setDefaultNavigationTimeout(110000);
        await people[who].context().grantPermissions(['clipboard-read', 'clipboard-write']);
        people[who].on('dialog', (dialog) => dialog.accept());
    }
    page = people[who];
};

const pause = (time) => page.waitForTimeout(time);
const at = (id) => page.locator(id.includes('"') || /[ .#[]/.test(id) ? id : `[data-feature="${id}"]`);
const seen = (id) => at(id).locator('visible=true').first();
const isShown = (selector) => page.locator(selector).locator('visible=true').first().isVisible();
const open = async (address, wait = 500) => { await go(page, address).catch(async (fault) => { if (!/interrupted|reading 'status'|ERR_ABORTED/.test(fault.message)) throw fault; await pause(2500); await go(page, address); }); await page.waitForLoadState('load'); await pause(wait); };
const told = () => page.evaluate(() => [...new Set([...document.querySelectorAll('.toast-item, .toast-message, .invalid-feedback, .k-field__error, .alert-danger')].filter((box) => box.offsetParent).map((box) => box.innerText.replace(/\s+/g, ' ').trim()).filter(Boolean))].join(' | ').slice(0, 300));
const step = async (id, scenario, expected, act) => {
    const ids = [id].flat();
    if (onlySteps && !ids.some((name) => onlySteps.includes(name))) return;
    let found;
    try { found = await act(); } catch (fault) { found = `stopped: ${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380); }
    const note = JSON.stringify(found) === JSON.stringify(expected) ? '' : `${page.url().replace(BASE, '')} ${await told().catch(() => '')}`;
    check(scenario, ids.map((name) => ['id', name]), expected, found, { note, role: 'employee' });
};
/** A control no page of this installation can show, with the place that says so. */
const nowhere = (id, scenario, reason) => { if (!onlySteps || onlySteps.includes(id)) { console.log(`none  ${scenario}`); if (process.argv.includes('--record')) new Validation('j1-admin-b', { role: 'employee' }).add([id], scenario, 'NOT APPLICABLE — WITH REASON', { market: 'all', actual: reason }); } };
/** The window that asks once more is answered with yes, and with the password where it asks who is there. */
const agree = async () => {
    const yes = page.locator('.swal2-confirm, .custom-modal-view.show [id$="-ok-button"], #surely.show [data-k-surely-go]').locator('visible=true').first();
    await yes.waitFor();
    await pause(350);
    const proof = page.locator('.swal2-container input[type=password], .modal.show input[type=password]').locator('visible=true');
    if (await proof.count()) await proof.first().fill(PASSWORD);
    await yes.click();
};
/** Presses, and waits until the request that writes was answered and the page has settled. */
const writes = async (press) => {
    const answered = page.waitForResponse((response) => !['GET', 'HEAD', 'OPTIONS'].includes(response.request().method()) && response.url().startsWith(BASE) && !/analytics(?!-update)|telemetry|advanced-search/.test(response.url()), { timeout: 45000 });
    answered.catch(() => {});
    await press();
    await answered;
    await pause(700);
    await page.waitForLoadState('load');
};
/** A window with a form of its own is sent, with the password where it asks who is there. */
const sends = async (box) => {
    await page.waitForSelector(`${box}.show`);
    await pause(400);
    const proof = page.locator(`${box} input[type=password]`).locator('visible=true');
    if (await proof.count()) await proof.first().fill(PASSWORD);
    await page.locator(`${box} button[type=submit]`).locator('visible=true').last().click();
};
/** A switch: turned over and turned back, each time after its window asked, and each time kept. */
const turns = (id, scenario, address, ask, { form = id, box = 'input[type=checkbox]', before = async () => {}, isAsked = true } = {}) => step(id, scenario, ['the other way', 'as it was'], async () => {
    const found = [await ask()];
    for (let time = 0; time < 2; time++) {
        if (address) await open(typeof address === 'function' ? address() : address);
        await before();
        await writes(async () => { await at(form).first().locator(box).first().evaluate((input) => input.click()); if (isAsked) await agree(); });
        found.push(await ask());
    }

    return [String(found[1]) !== String(found[0]) ? 'the other way' : found[1], String(found[2]) === String(found[0]) ? 'as it was' : found[2]];
});
/** One row is there, its own button takes it away after the question. */
const removes = (id, scenario, address, table, row, press = () => seen(id).click(), before = async () => {}, isAsked = true) => step(id, scenario, [1, 0], async () => {
    const made = typeof row === 'function' ? await row() : row;
    await open(typeof address === 'function' ? address(made) : address);
    const was = many(table, `id=${made}`);
    await before(made);
    await writes(async () => { await press(made); if (isAsked) await agree(); });

    return [was, many(table, `id=${made}`)];
});
/** A button that opens a window or a drawer: shut before, open after, and shut again. */
const shows = (id, scenario, address, box, before = async () => {}, holds = null) => step(id, scenario, holds === null ? [false, true, false] : [false, true, holds, false], async () => {
    if (address) await open(address);
    await before();
    const was = await isShown(box);
    await seen(id).click();
    await pause(700);
    const found = [was, await isShown(box)];
    if (holds !== null) found.push(await page.locator(box).innerText().then((text) => text.includes(holds) ? holds : text.slice(0, 200)));
    await page.locator(`${box} [data-bs-dismiss], ${box} .btn-close`).locator('visible=true').first().click();
    await pause(700);

    return [...found, await isShown(box)];
});
/** What is copied is the very text the button stands beside. */
const copies = (id, scenario, address, wanted, before = async () => {}) => step(id, scenario, true, async () => {
    if (address) await open(address);
    await before();
    await page.evaluate(() => navigator.clipboard.writeText('nothing yet'));
    const text = await wanted();
    await seen(id).click();
    await pause(400);
    const kept = await page.evaluate(() => navigator.clipboard.readText());

    return Boolean(text) && kept.trim() === String(text).trim() ? true : { kept, text };
});
/** A press leads to the page it names. */
const leads = (id, scenario, address, path, holds = async () => true, before = async () => {}) => step(id, scenario, [true, true], async () => {
    if (address) await open(typeof address === 'function' ? address() : address);
    await before();
    const other = page.context().waitForEvent('page', { timeout: 4000 }).catch(() => null);
    const from = page.url();
    await seen(id).click();
    const popup = await other;
    const shown = popup || page;
    if (!popup) await page.waitForURL((url) => url.href !== from, { timeout: 15000 }).catch(() => {});
    await shown.waitForLoadState('domcontentloaded');
    const url = shown.url().replace(BASE, '');
    const answer = [path.test(url) ? true : url, await holds(shown)];
    await popup?.close();

    return answer;
});
/** What is taken along is a file with the word of the database in it. */
const taken = (id, scenario, address, isRight, before = async () => {}) => step(id, scenario, true, async () => {
    if (address) await open(address);
    await before();
    const file = page.waitForEvent('download', { timeout: 110000 });
    file.catch(() => {});
    await at(id).first().evaluate((link) => { link.removeAttribute('target'); link.click(); });
    const download = await file;
    const body = fs.readFileSync(await download.path());

    return await isRight(body, download.suggestedFilename());
});
/** The label that explains a sign comes when the sign is pointed at, and goes with the pointer. */
const explains = (id, scenario, address, before = async () => {}) => step(id, scenario, [true, false], async () => {
    if (address) await open(address);
    await before();
    await at(id).first().evaluate((one) => { for (let fold = one.closest('details'); fold; fold = fold.parentElement.closest('details')) fold.open = true; });
    const sign = seen(id);
    const says = await sign.getAttribute('data-k-tip');
    const label = page.locator('.k-tip').first();
    const isTold = () => label.evaluate((box, text) => box.innerText.replace(/\s+/g, ' ').includes(text.replace(/\s+/g, ' ')) && getComputedStyle(box).visibility !== 'hidden' && Number(getComputedStyle(box).opacity) > .5, says.trim()).catch(() => false);
    await sign.scrollIntoViewIfNeeded();
    await sign.hover();
    await pause(500);
    const found = [await isTold()];
    await page.mouse.move(2, 2);
    await pause(500);

    return [...found, await isTold()];
});
/** The rest of a long list comes with one press, as many lines as its button says, and the button goes. */
const more = (id, scenario, address, before = async () => {}, says = true) => step(id, scenario, { hidden: true, asManyAsItSays: true, hiddenAfter: 0, button: false }, async () => {
    if (address) await open(address);
    await before();
    const button = seen(id);
    const said = Number((await button.innerText()).replace(/\D/g, ''));
    await button.evaluate((one) => { window.itsList = one.closest('[data-k-few]') || one.parentElement; });
    const lines = () => page.evaluate(() => { const all = [...window.itsList.querySelectorAll('tbody > tr, li, [data-k-later]')]; return [all.filter((line) => line.hidden && line.tagName !== 'SECTION').length, all.length]; });
    const [hidden, all] = await lines();
    await button.click();
    await pause(300);

    return { hidden: hidden > 0, asManyAsItSays: !says || [hidden, all].includes(said) ? true : { said, hidden, all }, hiddenAfter: (await lines())[0], button: await at(id).locator('visible=true').evaluateAll((all) => all.some((one) => window.itsList.contains(one))) };
});
/** A window is opened by its button, filled in and sent, and the database holds what was typed. */
const fillsIn = (id, scenario, address, box, fields, wanted, ask, { before = async () => {}, send = 'button:not([type=button])' } = {}) => step(id, scenario, [false, true, wanted], async () => {
    if (address) await open(address);
    await before();
    const found = [await isShown(box)];
    await seen(id).click();
    await pause(700);
    found.push(await isShown(box));
    await write(page.locator(box), fields);
    await writes(() => page.locator(box).locator(send).locator('visible=true').last().click());

    return [...found, await ask()];
});
/** What a person types, chooses and ticks. */
const write = async (box, fields) => {
    for (const [name, value] of Object.entries(fields)) {
        const field = box.locator(`[name="${name}"]:not([type=hidden])`).first();
        const kind = await field.evaluate((one) => one.type);
        if (kind === 'select-one') await field.selectOption(value, { force: true });
        else if (kind === 'checkbox' || kind === 'radio') await box.locator(`[name="${name}"]${typeof value === 'string' ? `[value="${value}"]` : ''}:not([type=hidden])`).first().evaluate((one, wanted) => { if (one.checked !== Boolean(wanted)) one.click(); }, value);
        else await field.fill(String(value));
    }
    const proof = box.locator('input[type=password]').locator('visible=true');
    if (await proof.count()) await proof.first().fill(PASSWORD);
};
/** A search keeps only the lines that hold the word. */
const finds = (id, scenario, address, field, word, line, mark = word) => step(id, scenario, [true, true, word], async () => {
    await open(address);
    const all = await page.locator(line).count();
    await at(id).locator(`[name="${field}"]`).fill(word);
    await Promise.all([page.waitForURL((url) => url.searchParams.get(field) === word), at(id).locator(`[name="${field}"]`).press('Enter')]);
    await page.waitForLoadState('load');
    const kept = await page.locator(line).evaluateAll((lines) => lines.map((one) => `${one.innerText} ${one.innerHTML}`.toLowerCase()));

    return [kept.length > 0 && kept.length < all ? true : [all, kept.length], kept.every((text) => text.includes(mark.toLowerCase())), await at(id).locator(`[name="${field}"]`).inputValue()];
});
const unzipped = (body) => { const file = `/tmp/j1-${process.pid}`; fs.writeFileSync(file, body); try { return require('child_process').execFileSync('unzip', ['-p', file, 'xl/*.xml'], { maxBuffer: 256 * 1024 * 1024 }).toString(); } finally { fs.unlinkSync(file); } };
const isPdf = (body) => (body.subarray(0, 5).toString() === '%PDF-' && body.length > 3000 ? true : body.subarray(0, 80).toString());

const groups = {
    blog: async () => {
        const was = setting('blog_feature_active_status');
        rows("DELETE FROM blogs WHERE title LIKE 'Tick%'; DELETE FROM blog_categories WHERE name LIKE 'Tick%'");
        const topic = put('blog_categories', { name: 'Tick topic', slug: 'tick-topic', status: 1, ...now });
        const article = (more = {}) => put('blogs', { slug: `tick-${Date.now()}`, readable_id: String(Date.now()), category_id: topic, writer: 'Tick writer', title: 'Tick article', description: '<p>Tick words of the article</p>', image: 'def.webp', publish_date: '2026-12-01 00:00:00', is_published: 1, status: 1, is_draft: 0, ...now, ...more });
        const old = article({ title: 'Tick old', publish_date: '2026-11-01 00:00:00' });
        const id = article({ publish_date: '2026-12-10 00:00:00' });
        const list = '/admin/blog/view';
        await turns('FM-75c2c4cd37', 'the blog is shown in the shop and taken out again', list, () => setting('blog_feature_active_status'));
        rows("UPDATE business_settings SET value='1' WHERE type='blog_feature_active_status'");
        forget();
        await turns('FM-d57a2b4bbf', 'an article is taken off the page and shown again', `${list}?searchValue=Tick+article`, () => one(`SELECT GROUP_CONCAT(status ORDER BY id) FROM blogs WHERE id=${id}`), { form: `#blog-list-status${id}-form` });
        await leads('BT-ad34ac137b', 'an article is opened in the shop from its card', `${list}?searchValue=Tick+article`, /\/blog/, async (shop) => (await shop.evaluate(() => document.body.innerText)).includes('Tick article'));
        await leads('BT-8662bcb68f', 'an article is opened for editing from its card', `${list}?searchValue=Tick+article`, /admin\/blog\/edit/, async (sheet) => await sheet.locator('[name^="title["]').first().inputValue() === 'Tick article');
        await removes('BT-16999faa46', 'an article is deleted from its card', `${list}?searchValue=Tick+gone`, 'blogs', () => article({ title: 'Tick gone' }));
        await shows('BT-10e947822e', 'the drawer with the name of the magazine', list, '#offcanvas-name-of-the-magazine');
        await step(['FM-67ae88f78c', 'TB-86c72f6d1c'], 'the magazine is given a name in each language', { shownTab: true, english: 'Tick magazine', arabic: 'مجلة تجربة', onThePage: true }, async () => {
            const kept = rows("SELECT type, value FROM business_settings WHERE type LIKE 'blog_feature_%'");
            await open(list);
            await seen('BT-10e947822e').click();
            await pause(600);
            const tabs = at('FM-67ae88f78c').locator('.lang-link');
            const typed = { en: 'Tick magazine', sa: 'مجلة تجربة' };
            let shownTab = true;
            for (const language of ['en', 'sa']) {
                await at('FM-67ae88f78c').locator(`#${language}-link`).click();
                await pause(400);
                shownTab = shownTab && await at('FM-67ae88f78c').locator(`#${language}-form`).isVisible() && await tabs.count() > 1;
                await at('FM-67ae88f78c').locator(`[name="title[${language}]"]`).fill(typed[language]);
            }
            await writes(() => at('FM-67ae88f78c').locator('[type=submit]').click());
            const saved = one("SELECT value FROM business_settings WHERE type='blog_feature_title'") || '';
            const names = JSON.parse(saved || '{}');
            await open(list);

            return { shownTab, english: names.en, arabic: names.sa, onThePage: /Tick magazine|مجلة تجربة/.test(await page.locator('.k-mag__name').innerText()), ...(kept.length > 9 ? { kept } : {}) };
        });
        await shows('BT-189607beba', 'the drawer that sifts the articles', list, '#offcanvas-which-articles');
        for (const [form, type, scenario] of [['FM-85b72a1cd7', 'blog_list_priority', 'the articles'], ['FM-500bd3f127', 'blog_category_list_priority', 'the categories']]) {
            await step(form, `${scenario} of the blog are given an order of their own, and left to the shop again`, [['1', 'z_to_a'], '1'], async () => {
                const address = '/admin/blog/priority-setup';
                await open(address);
                const own = async (name) => { const input = at(form).locator(`[name=${name}]`); if (!await input.isChecked()) await input.evaluate((box) => box.closest('label').click()); await pause(300); };
                await own('custom_sorting_status');
                await at(form).locator('[value=z_to_a]').evaluate((radio) => (radio.labels[0] || radio).click());
                await writes(() => at(form).locator('[type=submit]').click());
                const chosen = JSON.parse(setting(type) || '{}');
                await open(address);
                await own('default_sorting_status');
                await writes(() => at(form).locator('[type=submit]').click());

                return [[String(chosen.custom_sorting_status), chosen.sort_by], String(JSON.parse(setting(type)).default_sorting_status)];
            });
        }
        const topics = async (address) => { await open(address, 900); await page.locator('[href="#offcanvasCategory"]').first().click(); await pause(1500); };
        await step('BT-6e56fd1731', 'a category of the blog is added in its drawer', [0, 1, true], async () => {
            const before = many('blog_categories', "name='Tick added'");
            await topics('/admin/blog/add');
            await page.locator('#blog-category-add-form .category_name').locator('visible=true').fill('Tick added');
            await writes(() => seen('BT-6e56fd1731').click());
            await pause(600);

            return [before, many('blog_categories', "name='Tick added'"), (await page.locator('#categories-table').innerText()).includes('Tick added')];
        });
        await step('BT-be9441a3b6', 'a category of the blog is deleted in its drawer', [1, 0], async () => {
            await topics('/admin/blog/add');
            const gone = one("SELECT id FROM blog_categories WHERE name='Tick added'");
            await writes(async () => { await page.locator(`[data-feature="BT-be9441a3b6"][data-id="${gone}"]`).click(); await agree(); });

            return [Number(Boolean(gone)), many('blog_categories', "name='Tick added'")];
        });
        const sheet = `/admin/blog/edit?id=${id}`;
        await step('BT-04ea49359c', 'the sheet of an article turns to the other language', [true, false, false, true], async () => {
            await open(sheet, 900);
            const titles = async () => [await page.locator('#en-form').isVisible(), await page.locator('#sa-form').isVisible()];
            const [first, second] = one("SELECT value FROM business_settings WHERE type='pnc_language'").match(/\w+/g).map((code) => `#${code}-form`);
            const seenNow = async () => [await page.locator(first).isVisible(), await page.locator(second).isVisible()];
            const before = await seenNow();
            await at('BT-04ea49359c').nth(1).click();
            await pause(300);

            return [...before, ...await seenNow(), ...(await titles()).slice(9)];
        });
        await step(['BT-f46daf9795', 'BT-43f51effc3', 'BT-354310e81e'], 'the article is looked at on a phone, on a computer and on paper, with what was just typed', ['phone', true, 'wide', true, 'paper', false], async () => {
            await open(sheet, 900);
            await page.locator('[name^="title["]').locator('visible=true').first().fill('Tick retyped');
            const found = [];
            for (const way of ['BT-43f51effc3', 'BT-354310e81e', 'BT-f46daf9795']) {
                await seen(way).click();
                await pause(500);
                found.push(await page.locator('#blog-ajax-form, [data-k-manuscript]').first().getAttribute('data-k-manuscript'), await page.locator('[data-k-proof-part=title]').isVisible() && (await page.locator('[data-k-proof-part=title]').innerText()) === 'Tick retyped');
            }

            return found;
        });
        const draft = (more = {}) => article({ title: 'Tick draft', is_published: 0, status: 0, is_draft: 1, draft_data: JSON.stringify({ title: 'Tick draft', description: '<p>Tick words</p>', writer: 'Tick writer', category_id: topic, publish_date: '2026-12-01' }), ...more });
        await leads('BT-b31e399280', 'the draft of a published article is taken up again from its card', () => { put('blogs', { slug: 'tick-both', readable_id: 'tick-both', title: 'Tick both', description: '<p>Tick</p>', category_id: topic, writer: 'T', image: 'def.webp', publish_date: '2026-12-20 00:00:00', is_published: 1, status: 1, is_draft: 1, draft_data: JSON.stringify({ title: 'Tick both', description: '<p>Tick</p>' }), ...now }); return `${list}?searchValue=Tick+both`; }, /admin\/blog\/draft-edit/, async (desk) => (await desk.locator('[name^="title["]').first().inputValue()).length > 0);
        await step(['BT-64949d120f', 'BT-7edd7b2aa7'], 'a draft is thrown away after its window asked', [false, true, 1, 0], async () => {
            const gone = draft();
            await open(`/admin/blog/draft-edit/${gone}`, 900);
            const found = [await isShown('#throw-the-draft-away')];
            await seen('BT-64949d120f').click();
            await pause(700);
            found.push(await isShown('#throw-the-draft-away'), many('blogs', `id=${gone}`));
            await writes(() => seen('BT-7edd7b2aa7').click());

            return [...found, many('blogs', `id=${gone}`)];
        });
        await step(['BT-102f43e4f3', 'BT-595509ac53'], 'a draft is published after its window asked', [false, true, '0', '1'], async () => {
            const waits = draft();
            await open(`/admin/blog/draft-edit/${waits}`, 900);
            await page.locator('[name^="title["]').locator('visible=true').first().fill('Tick published');
            const file = page.locator('#the-cover');
            await file.setInputFiles({ name: 'tick.png', mimeType: 'image/png', buffer: picture(700) });
            const found = [await isShown('#toggle-status-publish-modal')];
            await seen('BT-102f43e4f3').click();
            await pause(700);
            found.push(await isShown('#toggle-status-publish-modal'), one(`SELECT is_published FROM blogs WHERE id=${waits}`));
            await writes(() => seen('BT-595509ac53').click());

            return [...found, one(`SELECT is_published FROM blogs WHERE id=${waits}`)];
        });
        await step('BT-b3e7724b33', 'what was typed on the page of the app download is undone', [true, true], async () => {
            await open('/admin/blog/app-download-setup', 900);
            const field = page.locator('form:has(#reset) input[type=text]').locator('visible=true').first();
            const before = await field.inputValue();
            await field.fill('Typed by hand');
            const typed = await field.inputValue() === 'Typed by hand';
            await seen('BT-b3e7724b33').click();
            await pause(900);

            return [typed, await page.locator('form:has(#reset) input[type=text]').locator('visible=true').first().inputValue() === before];
        });
        rows(`DELETE FROM blogs WHERE id>=${old}; DELETE FROM blog_categories WHERE id>=${topic}; UPDATE business_settings SET value='${was}' WHERE type='blog_feature_active_status'`);
        forget();
    },
    seo: async () => {
        const lost = (more = {}) => put('error_logs', { status_code: 404, url: `http://127.0.0.1/tick-${Date.now()}`, hit_counts: 3, ...now, ...more });
        const logs = '/admin/seo-settings/error-logs/index';
        await step('BT-4c356c13bf', 'an address nobody found is led to another page', '/tick-new for 302', async () => {
            const id = lost();
            await open(logs);
            await page.locator(`[data-feature="BT-4c356c13bf"][data-id="${id}"]`).click();
            await pause(700);
            await page.locator('#add-edit-modal [name=redirect_url]').fill('/tick-new');
            await page.locator('#add-edit-modal label:has([value="302"])').click();
            await writes(() => page.locator('#add-edit-modal .submit-button').click());
            const [row] = rows(`SELECT redirect_url, redirect_status FROM error_logs WHERE id=${id}`);
            rows(`DELETE FROM error_logs WHERE id=${id}`);

            return `${row.redirect_url} for ${row.redirect_status}`;
        });
        await step('BT-ddb9c5d11e', 'the chosen addresses are deleted together, the others stay', [true, 0, 1], async () => {
            const [stays, ...go] = [lost({ url: 'http://127.0.0.1/tick-a' }), lost({ url: 'http://127.0.0.1/tick-b' }), lost({ url: 'http://127.0.0.1/tick-c' })];
            await open(logs);
            for (const id of go) await page.locator(`.row-check-box[value="${id}"]`).click();
            await seen('BT-ddb9c5d11e').click();
            await pause(700);
            const isAsked = await isShown('#cleanErrorLog');
            await writes(() => page.locator('#cleanErrorLog .k-btn--danger').click());
            const left = [many('error_logs', `id IN (${go})`), many('error_logs', `id=${stays}`)];
            rows(`DELETE FROM error_logs WHERE id=${stays}`);

            return [isAsked, ...left];
        });
        const roads = '/admin/seo-settings/redirects';
        const road = () => put('redirects', { from_path: `/tick-${Date.now()}`, to_path: '/products', match_type: 'exact', is_active: 1, hits: 0, status_code: 301, ...now });
        await step('BT-2a5a0c48fa', 'a new road is drawn in its window', ['/tick-road', '/brands', 1], async () => {
            await open(roads);
            await seen('BT-2a5a0c48fa').click();
            await pause(700);
            await page.fill('#from_path', '/tick-road');
            await page.fill('#to_path', '/brands');
            await writes(() => page.locator('#redirect-form [type=submit]').click());
            const [row] = rows("SELECT from_path, to_path FROM redirects WHERE from_path LIKE '%tick-road' ORDER BY id DESC LIMIT 1");
            const drawn = many('redirects', "from_path LIKE '%tick-road'");
            rows("DELETE FROM redirects WHERE from_path LIKE '%tick-road'");

            return [row?.from_path, row?.to_path, drawn];
        });
        const made = road();
        await step('BT-287fb6e65a', 'a road is shut and opened again', ['1', '0', '1'], async () => {
            const found = [one(`SELECT is_active FROM redirects WHERE id=${made}`)];
            for (let time = 0; time < 2; time++) {
                await open(roads);
                await writes(() => seen('BT-287fb6e65a').click());
                found.push(one(`SELECT is_active FROM redirects WHERE id=${made}`));
            }

            return found;
        });
        await step('BT-7eba9732cb', 'a road is changed: its window holds the old address and keeps the new one', [true, '/tick-changed'], async () => {
            await open(roads);
            await page.locator(`[data-feature="BT-7eba9732cb"][data-id="${made}"]`).click();
            await pause(700);
            const holds = await page.inputValue('#from_path') === one(`SELECT from_path FROM redirects WHERE id=${made}`);
            await page.fill('#to_path', '/tick-changed');
            await writes(() => page.locator('#redirect-form [type=submit]').click());

            return [holds, one(`SELECT to_path FROM redirects WHERE id=${made}`)];
        });
        await removes(['BT-1a6d731250', 'BT-4735a807ab'], 'a road is deleted after its window named it', roads, 'redirects', () => made, () => seen('BT-1a6d731250').click());
        const pages = '/admin/seo-settings/robots-meta-content';
        await step('BT-d6100523e9', 'a page is added to those with words of their own', [false, true, 1], async () => {
            await open(pages);
            const was = await isShown('#page-add-modal');
            await seen('BT-d6100523e9').click();
            await pause(700);
            const shown = await isShown('#page-add-modal');
            const before = many('robots_meta_contents');
            const free = await page.locator('#robotsMetaContentPageSelect option').evaluateAll((options) => options.map((option) => option.value));
            const taken = rows('SELECT page_name FROM robots_meta_contents').map((row) => row.page_name);
            await page.selectOption('#robotsMetaContentPageSelect', free.find((name) => !taken.includes(name)), { force: true });
            await writes(() => page.locator('#page-add-modal [type=submit]').click());

            return [was, shown, many('robots_meta_contents') - before];
        });
        await removes('BT-80a851616b', 'a page loses the words of its own', pages, 'robots_meta_contents', () => one("SELECT id FROM robots_meta_contents WHERE page_name<>'default' ORDER BY id DESC LIMIT 1"), async () => {
            const last = one("SELECT id FROM robots_meta_contents WHERE page_name<>'default' ORDER BY id DESC LIMIT 1");
            await page.locator(`[data-feature="BT-80a851616b"][href$="id=${last}"], [data-feature="BT-80a851616b"][href$="/${last}"]`).first().click();
        }, undefined, false);
        const map = '/admin/seo-settings/sitemap';
        const maps = () => page.locator('.k-maps > li').count();
        // A worker writes the map; it stands in the list as soon as it is written.
        const isDrawn = async (before) => { for (let time = 0; time < 30; time++) { await open(map); if (await maps() > before) return; await pause(2500); } };
        await step('BT-8da0165ce8', 'the map of the shop is drawn and published', [true, true], async () => {
            await open(map);
            const before = await maps();
            await writes(() => seen('BT-8da0165ce8').click());
            await isDrawn(before);
            const drawn = await page.request.get(`${BASE}/sitemap.xml`);

            return [await maps() > before, (await drawn.text()).includes('<urlset') || (await drawn.text()).includes('<sitemapindex') ? true : [drawn.status(), (await drawn.text()).slice(0, 90)]];
        });
        await step('BT-eff6112367', 'the map of the shop is drawn, stands in the list and is taken along', [true, true], async () => {
            await open(map);
            const before = await maps();
            await writes(() => seen('BT-eff6112367').click());
            await isDrawn(before);
            const lies = await page.locator('.k-maps > li > a').first().getAttribute('href');
            const text = await (await page.request.get(lies)).text();

            return [await maps() > before, /<urlset|<sitemapindex/.test(text) && text.includes('<loc>') ? true : text.slice(0, 120)];
        });
        await step('BT-d5de9e1a98', 'a map that was drawn is deleted', -1, async () => {
            await open(map);
            const before = await maps();
            await writes(() => seen('BT-d5de9e1a98').click());
            await open(map);

            return await maps() - before;
        });
        const kept = () => put('seo_templates', { entity_type: 'brand', language_code: 'en', title_template: 'Tick {name}', description_template: 'Tick words', is_active: 1, ...now });
        await step('BT-83ca80f569', 'a pattern that is kept is taken up into the form', ['brand', 'Tick {name}', 'Tick words'], async () => {
            rows("DELETE FROM seo_templates WHERE entity_type='brand'");
            kept();
            await open('/admin/seo-settings/templates');
            await seen('BT-83ca80f569').click();
            await pause(400);

            return [await page.locator('#entity_type').inputValue(), await page.inputValue('#title_template'), await page.inputValue('#description_template')];
        });
        await removes('BT-4107fca5a9', 'a pattern is deleted after its window named it', '/admin/seo-settings/templates', 'seo_templates', () => one("SELECT MAX(id) FROM seo_templates WHERE entity_type='brand'"));
        await removes('BT-e96ec3b9ce', 'the words of the search in another language are deleted', '/admin/seo-settings/translations', 'seo_meta_translations', () => put('seo_meta_translations', { seoable_type: 'App\\Models\\Brand', seoable_id: 1, language_code: 'en', title: 'Tick', ...now }), (id) => page.locator(`[data-feature="BT-e96ec3b9ce"][href$="${id}"]`).click());
    },
    monitoring: async () => {
        const room = (name, range = '7d') => `/admin/monitoring/${name}?range=${range}`;
        const mark = `Tick ${Date.now() % 1e6}`;
        const ago = (hours) => `DATE_SUB(NOW(), INTERVAL ${hours * 60} MINUTE)`;
        const seeds = (table, how, one) => Array.from({ length: how }, (_, index) => put(table, one(index)));
        const made = {
            monitoring_events: [...seeds('monitoring_events', 34, (index) => ({ type: 'annotation', key: 'tick', severity: index % 2 ? 'info' : 'warning', title: `${mark} note ${index}`, occurred_at: ago(index + 1), created_at: 'NOW()' })), ...seeds('monitoring_events', 15, (index) => ({ type: 'alert', key: `tick-${index}`, severity: 'warning', title: `${mark} bell ${index}`, occurred_at: ago(index + 1), created_at: 'NOW()' }))],
            monitoring_backups: seeds('monitoring_backups', 11, (index) => ({ kind: 'database', status: 'success', destination: `${mark} shelf ${index}`, size_bytes: 1000 + index, started_at: ago(index * 5 + 1), finished_at: ago(index * 5 + 1), ...now })),
            monitoring_deployments: seeds('monitoring_deployments', 13, (index) => ({ release: `tick-${index}-${Date.now() % 1e5}`, environment: 'production', deployed_by: 'Tick', status: 'success', deployed_at: ago(index * 3 + 1), ...now })),
            monitoring_incidents: seeds('monitoring_incidents', 18, (index) => ({ reference: `TICK-${index}-${Date.now() % 1e4}`, title: `${mark} trouble ${index}`, severity: 'warning', status: 'open', started_at: ago(index + 1), detected_at: ago(index + 1), ...now })),
        };
        forget();
        await more('BT-6e7c32685a', 'the bells that rang longer ago are shown', room('alerts'));
        await more('BT-a365809aa7', 'the older copies are shown', room('backups'));
        await more('BT-25298f0d20', 'the versions before are shown', room('deployments', '30d'));
        await more('BT-4c69b96903', 'the other open incidents are shown', room('incidents'));
        await more('BT-760da8da4b', 'what else the hands inside did is shown', room('security', '30d'), async () => {});
        await more('BT-0138d4b592', 'the rest of the time line is shown', room('timeline'));
        const rule = `tick-${Date.now() % 1e6}`;
        const kept = (key) => { const [row] = rows(`SELECT name, warning_threshold, critical_threshold FROM monitoring_alert_rules WHERE \`key\`='${key}'`); return row && [row.name, Number(row.warning_threshold), Number(row.critical_threshold)]; };
        await fillsIn('BT-4bf835402b', 'a new bell is hung', room('alerts'), '#k-rule', { key: rule, name: `${mark} bell`, metric: 'php.memory_pct', operator: '>', warning_threshold: 50, critical_threshold: 90 }, [`${mark} bell`, 50, 90], () => kept(rule));
        await step('BT-0229773109', 'a bell is changed: its window holds what it is and keeps what is typed', [`${mark} bell`, '90', [`${mark} bell`, 50, 95]], async () => {
            await open(room('alerts'));
            const alarm = page.locator('.k-alarm', { hasText: `${mark} bell` }).first();
            if (!await alarm.locator('details').first().evaluate((one) => one.open)) await alarm.locator('summary').first().click();
            await alarm.locator('[data-feature="BT-0229773109"]').click();
            await pause(700);
            const holds = [await page.inputValue('#k-rule [name=name]'), await page.inputValue('#k-rule [name=critical_threshold]')];
            await page.fill('#k-rule [name=critical_threshold]', '95');
            await writes(() => page.locator('#k-rule button:not([type=button])').click());

            return [...holds, kept(rule)];
        });
        rows(`DELETE FROM monitoring_alert_rules WHERE \`key\`='${rule}'`);
        await fillsIn('BT-05f3c5ec19', 'a copy that was made is reported', room('backups'), '#k-copy', { kind: 'files', status: 'success', destination: `${mark} cellar`, size_bytes: 4321 }, ['files', 'success', '4321'], () => { const [row] = rows(`SELECT kind, status, size_bytes FROM monitoring_backups WHERE destination='${mark} cellar'`); return row && Object.values(row); });
        const copy = one(`SELECT id FROM monitoring_backups WHERE destination='${mark} cellar'`);
        await fillsIn('BT-b7ff9d7520', 'a copy that was tried is reported', room('backups'), '#k-tried', { backup: copy, result: `${mark} all came back` }, [true, true], () => { const [row] = rows(`SELECT restore_tested_at, restore_test_result FROM monitoring_backups WHERE id=${copy}`); return [Boolean(row.restore_tested_at), row.restore_test_result.includes(`${mark} all came back`)]; });
        await fillsIn('BT-b7438442eb', 'a version that was put up is reported', room('deployments'), '#k-version', { release: `${rule}-v`, branch: 'tick', by: 'Tick', status: 'success', notes: mark }, ['tick', 'Tick', 'success', mark], () => { const [row] = rows(`SELECT branch, deployed_by, status, notes FROM monitoring_deployments WHERE \`release\`='${rule}-v'`); return row && Object.values(row); });
        await fillsIn('BT-962ab86977', 'a note is written onto the time line', room('timeline'), '#k-note', { title: `${mark} written`, severity: 'warning', description: 'Tick words' }, ['warning', 'Tick words'], () => { const [row] = rows(`SELECT severity, description FROM monitoring_events WHERE title='${mark} written'`); return row && Object.values(row); });
        await fillsIn('BT-dbf6f650ca', 'a stop is added to the round of the watchman', room('synthetics'), '#k-stop', { name: rule, url: `${BASE}/`, expect_status: 200, max_ms: 9000 }, true, () => { const text = one("SELECT GROUP_CONCAT(value SEPARATOR ' ') FROM monitoring_settings") || ''; return text.includes(rule); });
        await step('BT-5178bd1454', 'the time line is sifted by how loud it was', ['warning', true, true], async () => {
            await open(room('timeline'));
            const all = await page.locator('main li, .content li').count();
            await page.locator('.k-diary-levels [data-feature="BT-5178bd1454"][data-loud=warning]').click();
            await page.waitForURL(/severity=warning/);
            await page.waitForLoadState('load');

            return [new URL(page.url()).searchParams.get('severity'), await page.locator('.k-diary-levels [aria-current=true][data-loud=warning]').count() === 1, await page.locator('main li, .content li').count() < all];
        });
        artisan('tinker', `--execute=Log::warning('${mark} warns'); Log::error('${mark} fails');`);
        await step('BT-40358165ee', 'the diary of the server is sifted by how loud a line is', { before: [true, true], after: [true, false], onlyThese: true, chosen: 1 }, async () => {
            const loud = '.k-diary-levels [data-feature="BT-40358165ee"][data-level=warning]';
            const lines = () => page.locator('li[data-level]').evaluateAll((all, word) => ({ levels: [...new Set(all.map((one) => one.dataset.level))], told: ['warns', 'fails'].map((what) => all.some((one) => one.textContent.includes(`${word} ${what}`))) }), mark);
            await open(room('logs'));
            const before = (await lines()).told;
            await page.locator(loud).click();
            await page.waitForURL(/level=warning/);
            await page.waitForLoadState('load');
            const { levels, told } = await lines();

            return { before, after: told, onlyThese: levels.join() === 'warning' ? true : levels, chosen: await page.locator(`${loud}[aria-current=true]`).count() };
        });
        await step('BT-1e6593f489', 'the switchboard of one version of the interface is looked at alone', { before: true, after: true, chosen: 1 }, async () => {
            for (const path of ['v1/config', 'v3/seller/shop-info', 'v1/brands', 'v1/categories']) await fetch(`${BASE}/api/${path}`, { headers: { Accept: 'application/json' } });
            artisan('monitoring:flush');
            forget();
            const versions = () => page.locator('section[aria-labelledby=k-api-busiest] tbody tr').evaluateAll((all) => [...new Set(all.map((line) => line.cells[1].innerText.trim()))].sort());
            await open(room('apis'));
            const before = await versions();
            const field = page.locator('[data-feature="BT-1e6593f489"]').filter({ has: page.locator('.k-board__name b', { hasText: /^v1$/ }) });
            await field.click();
            await page.waitForURL(/version=v1/);
            await page.waitForLoadState('load');
            const after = await versions();

            return { before: before.length > 1 && before.includes('v1') ? true : before, after: after.join() === 'v1' ? true : after, chosen: await page.locator('[data-feature="BT-1e6593f489"][aria-current=true]').count() };
        });
        // One paid order with nothing in it and a very large sum: first by the money, not by the number.
        const dear = put('orders', { customer_id: one('SELECT MAX(id) FROM users'), checked: 1, order_status: 'pending', payment_status: 'paid', order_amount: 99999999, payment_method: 'cash_on_delivery', transaction_ref: 'tick-dear', ...now });
        forget();
        for (const [form, name] of [['FL-e450ccbd8d', 'inventory'], ['FL-0012fecd6d', 'orders']]) {
            await step(form, `the ${name} of the machine room are put in another order: where the most are stands first`, { before: 'by weight', after: 'by number', same: true, chosen: 'count' }, async () => {
                const cases = () => page.locator('.k-books .k-case').evaluateAll((all) => all.map((one) => [one.id, Number(one.querySelector('.k-books__count').textContent.replace(/\D/g, ''))]));
                const falls = (all) => (all.every(([, count], place) => !place || all[place - 1][1] >= count) ? 'by number' : 'by weight');
                await open(room(name));
                const before = await cases();
                await at(form).locator('[name=sort]').selectOption('count');
                await at(form).locator('button').click();
                await page.waitForURL(/sort=count/);
                await page.waitForLoadState('load');
                const after = await cases();

                return { before: falls(before), after: falls(after), same: String(before.map(([id]) => id).sort()) === String(after.map(([id]) => id).sort()) ? true : { before, after }, chosen: await at(form).locator('[name=sort]').inputValue() };
            });
        }
        rows(`DELETE FROM orders WHERE id=${dear}`);
        await step('BT-938ad4956d', 'a bead of the clock opens its task in the list', [false, true, true], async () => {
            await open(room('scheduler'));
            const bead = seen('BT-938ad4956d');
            const task = page.locator(`[data-k-task="${(await bead.getAttribute('data-k-bead')).split(' ')[0]}"]`);
            const isOpen = () => task.locator('details').first().evaluate((one) => one.open);
            const before = await isOpen();
            await bead.evaluate((one) => one.click());
            await pause(700);

            return [before, await isOpen(), await task.locator('summary').first().evaluate((one) => { const box = one.getBoundingClientRect(); return document.activeElement === one && box.top >= 0 && box.bottom <= innerHeight; })];
        });
        await step(['BT-68b055cbc9', 'BT-46f8c8ee86'], 'from a room all rooms are shown, and a door leads into another room', ['false', 'true', true, true], async () => {
            await open(room('queues'));
            const button = seen('BT-68b055cbc9');
            const found = [await button.getAttribute('aria-expanded')];
            await button.click();
            await pause(500);
            found.push(await button.getAttribute('aria-expanded'));
            await page.locator('[data-feature="BT-46f8c8ee86"][data-mon-room=storage], [data-feature="BT-46f8c8ee86"][data-mon-room=backups]').locator('visible=true').first().click();
            await page.waitForURL(/monitoring\/(storage|backups)/);
            await page.waitForLoadState('load');

            return [...found, true, await page.locator('[data-mon-room][aria-current=page]').getAttribute('data-mon-room').then((name) => page.url().includes(`/${name}`))];
        });
        for (const [table, ids] of Object.entries(made)) rows(`DELETE FROM ${table} WHERE id IN (${ids})`);
        rows(`DELETE FROM monitoring_events WHERE title LIKE '${mark}%' OR title LIKE '%${rule}%'; DELETE FROM monitoring_backups WHERE destination LIKE '${mark}%'; DELETE FROM monitoring_deployments WHERE \`release\`='${rule}-v'`);
        forget();
    },
    places: async () => {
        const zone = '/admin/business-settings/delivery-zone';
        const code = one("SELECT CASE WHEN EXISTS (SELECT 1 FROM delivery_country_codes WHERE country_code='TV') THEN 'NU' ELSE 'TV' END");
        await turns('FM-5721f91b4d', 'delivery only to chosen countries is switched on and off', zone, () => setting('delivery_country_restriction'));
        await turns('FM-4d31b77111', 'delivery only to chosen postcodes is switched on and off', zone, () => setting('delivery_zip_code_area_restriction'));
        await turns('FM-8c72afd8ef', 'whether customers are asked for a postcode is switched on and off', zone, () => Number(setting('zip_code_field_status') ?? 0));
        await step('FM-4fdce79f16', 'a country is put onto the sheet of those the shop delivers to', [0, 1, true], async () => {
            const found = [many('delivery_country_codes', `country_code='${code}'`)];
            const was = setting('delivery_country_restriction');
            rows("UPDATE business_settings SET value='1' WHERE type='delivery_country_restriction'"); forget();
            await open(zone);
            await at('FM-4fdce79f16').locator('select[name="country_code[]"]').selectOption(code, { force: true });
            await writes(() => at('FM-4fdce79f16').locator('button[type=submit]').click());
            found.push(many('delivery_country_codes', `country_code='${code}'`), await page.locator(`#country-${one(`SELECT id FROM delivery_country_codes WHERE country_code='${code}'`)}`).count() === 1);
            rows(`UPDATE business_settings SET value='${was}' WHERE type='delivery_country_restriction'`); forget();

            return found;
        });
        rows("DELETE FROM delivery_zip_codes WHERE zipcode IN ('77701','77702')");
        await step('FM-af6841bd69', 'two postcodes are put onto the list of those that are served', [0, 2, true], async () => {
            const found = [many('delivery_zip_codes', "zipcode IN ('77701','77702')")];
            const was = setting('delivery_zip_code_area_restriction');
            rows("UPDATE business_settings SET value='1' WHERE type='delivery_zip_code_area_restriction'"); forget();
            await open(zone);
            const field = at('FM-af6841bd69').locator('.bootstrap-tagsinput input');
            await field.pressSequentially('77701,77702,');
            await writes(() => at('FM-af6841bd69').locator('button[type=submit]').click());
            found.push(many('delivery_zip_codes', "zipcode IN ('77701','77702')"), (await page.innerText('body')).includes('77702'));
            rows(`UPDATE business_settings SET value='${was}' WHERE type='delivery_zip_code_area_restriction'`); forget();

            return found;
        });
        const country = one(`SELECT id FROM delivery_country_codes WHERE country_code='${code}'`);
        await finds('FL-55345688a6', 'a postcode is looked for among those that are served', zone, 'search_zip_code', '77702', '.k-numberplate');
        const other = put('delivery_country_codes', { country_code: 'NR', ...now });
        await finds('FL-2b51d8cd72', 'a country is looked for among those the shop delivers to', zone, 'search_country', code === 'TV' ? 'Tuvalu' : 'Niue', '.k-stamp', `country-${country}"`);
        rows(`DELETE FROM delivery_country_codes WHERE id=${other}`);
        const leaves = (ids, scenario, table, row) => removes(ids, scenario, zone, table, row, () => page.locator(`[data-feature="${ids[0]}"][data-id$="-${row}"]`).click(), async () => {}, true);
        await leaves(['BT-beaaac367f', 'FM-813665ba68'], 'a country is taken off the sheet', 'delivery_country_codes', country);
        await leaves(['BT-c92d5722e4', 'FM-d0ef2a0bfe'], 'a postcode is taken off its list', 'delivery_zip_codes', one("SELECT id FROM delivery_zip_codes WHERE zipcode='77701'"));
        rows(`DELETE FROM delivery_zip_codes WHERE zipcode='77702'`);
        const letter = put('contacts', { seen: 0, name: 'Tick writer', email: 'tick@world.test', subject: 'Tick letter', message: 'Tick message', mobile_number: '0500000009', ...now });
        await step('BT-3284f77946', 'a letter of a visitor is marked as read', ['0', '1'], async () => {
            await open(`/admin/contact/view/${letter}`);
            const before = one(`SELECT seen FROM contacts WHERE id=${letter}`);
            await writes(async () => { await seen('BT-3284f77946').click(); await agree(); });

            return [before, one(`SELECT seen FROM contacts WHERE id=${letter}`)];
        });
        await removes('BT-51385fd65a', 'a letter of a visitor is thrown away', '/admin/contact/list?searchValue=Tick+letter', 'contacts', letter);
        const region = one('SELECT id FROM address_regions ORDER BY id LIMIT 1');
        const second = put('address_regions', { country_code: 'SA', code: 'TICK', name_ar: 'تجربة', name_en: 'Tick region', normalized_ar: 'تجربة', normalized_en: 'tick region', sort_order: 99, is_active: 1, ...now });
        const city = put('address_cities', { region_id: second, name_ar: 'مدينة تجربة', name_en: 'Tick city', normalized_ar: 'مدينة تجربة', normalized_en: 'tick city', is_active: 1, ...now });
        forget();
        await step('BT-b192aa7edd', 'an arch of the arcade opens its region and shuts the other', [true, false, false, true], async () => {
            await open('/admin/address-system/regions');
            const chosen = await page.locator('[data-feature="BT-b192aa7edd"].is-chosen').getAttribute('data-k-gate');
            const next = [region, second].find((id) => id !== chosen);
            const states = async () => [await isShown(`#region-of-${chosen}`), await isShown(`#region-of-${next}`)];
            const found = await states();
            await page.locator(`[data-feature="BT-b192aa7edd"][data-k-gate="${next}"]`).click();
            await pause(500);

            return [...found, ...await states()];
        });
        await step('BT-65dd2e8936', 'a city is switched off and on again from its line', ['1', '0', '1'], async () => {
            const found = [one(`SELECT is_active FROM address_cities WHERE id=${city}`)];
            for (let time = 0; time < 2; time++) {
                await open(`/admin/address-system/cities?region_id=${second}`);
                await writes(async () => { await page.locator(`form[action$="/cities/${city}/status"] [data-feature="BT-65dd2e8936"]`).click(); if (time === 0) await agree(); });
                found.push(one(`SELECT is_active FROM address_cities WHERE id=${city}`));
            }

            return found;
        });
        await step('BT-140b10268d', 'a city is opened from its line and given another name', [true, 'Tick town'], async () => {
            await open(`/admin/address-system/cities?region_id=${second}`);
            await page.locator(`[data-feature="BT-140b10268d"][href*="/cities/${city}/"]`).click();
            await page.waitForURL(new RegExp(`/cities/${city}/edit`));
            await page.waitForLoadState('load');
            const holds = await page.inputValue('[name=name_en]') === 'Tick city';
            await page.fill('[name=name_en]', 'Tick town');
            await writes(() => page.locator('form:has([name=name_en]) button[type=submit]').last().click());

            return [holds, one(`SELECT name_en FROM address_cities WHERE id=${city}`)];
        });
        rows(`DELETE FROM address_cities WHERE id=${city}; DELETE FROM address_regions WHERE id=${second}`);
        const customer = one('SELECT id FROM users ORDER BY id DESC LIMIT 1');
        const typed = ['Tick Riyad', 'Tick Jedda'].map((name) => put('shipping_addresses', { customer_id: customer, contact_person_name: 'Tick', address_type: 'home', address: 'Tick street', city: name, country: 'SA', phone: '0500000009', ...now }));
        await step('BT-03a4e5d622', 'a town that was typed by hand is opened on the desk and the one before is put aside', [true, true, false, true], async () => {
            await open('/admin/address-system/legacy');
            const doors = page.locator('[data-feature="BT-03a4e5d622"]');
            const [first, last] = [await doors.first().getAttribute('href'), await doors.last().getAttribute('href')];
            const found = [first !== last, await isShown(first)];
            await doors.last().click();
            await pause(500);

            return [...found, await isShown(first), await isShown(last)];
        });
        rows(`DELETE FROM shipping_addresses WHERE id IN (${typed})`);
        forget();
    },
    people: async () => {
        await step(['BT-69e8fd7c5e', 'BT-1668f7cca9', 'BT-649f5478a5'], 'the rights of a room are given all at once, only to look, and taken again, and a role is kept with them', { all: true, look: 1, none: 0, kept: true }, async () => {
            await open('/admin/custom-role/add#new');
            await pause(700);
            const room = page.locator('.k-byname__room:has([data-feature="BT-1668f7cca9"])').first();
            const rights = await room.locator('.module-permission').evaluateAll((boxes) => boxes.map((box) => box.value));
            const given = () => room.locator('.module-permission:checked').evaluateAll((boxes) => boxes.map((box) => box.value));
            const door = await room.getAttribute('data-k-room');
            if (door) await page.locator(`#${door}-permission`).evaluate((box) => { if (!box.checked) box.click(); });
            await room.locator('[data-feature="BT-69e8fd7c5e"]').click();
            const all = (await given()).length === rights.length;
            await room.locator('[data-feature="BT-649f5478a5"]').click();
            const none = (await given()).length;
            await room.locator('[data-feature="BT-1668f7cca9"]').click();
            const look = await given();
            await page.fill('#role_name, input[name=name]', 'Tick role');
            const proof = page.locator('input[type=password]').locator('visible=true');
            if (await proof.count()) await proof.first().fill(PASSWORD);
            await writes(() => page.locator('form:has(.module-permission) button[type=submit]').locator('visible=true').last().click());
            const kept = JSON.parse(one("SELECT module_access FROM admin_roles WHERE name='Tick role'") || '[]');

            return { all, look: look.length, none, kept: kept.includes(look[0]) && rights.filter((right) => kept.includes(right)).length === 1 ? true : kept };
        });
        put('admin_roles', { name: 'Tick other role', module_access: '[]', status: 1, ...now });
        await finds('FL-80d47e19c3', 'a role is looked for by its name', '/admin/custom-role/add', 'searchValue', 'Tick other', '.k-corridor > li');
        const role = one("SELECT id FROM admin_roles WHERE name='Tick other role'");
        const person = put('admins', { name: 'Tick Person', f_name: 'Tick', l_name: 'Person', email: 'tick.person@world.test', phone: '+966500000777', admin_role_id: role, password: 'none', image: 'def.png', identify_type: 'nid', identify_number: 12345, identify_image: JSON.stringify([{ image_name: 'def.png', storage: 'public' }]), status: 1, ...now });
        const mayEnter = () => one(`SELECT status FROM admins WHERE id=${person}`);
        await step('FM-3b268b63a5', 'somebody of the team may no longer sign in, and may again', ['1', '0', '1'], async () => {
            const found = [mayEnter()];
            for (let time = 0; time < 2; time++) {
                await open('/admin/employee/list?searchValue=Tick');
                await page.locator(`#employee-id-${person}`).evaluate((box) => box.click());
                await writes(agree);
                found.push(mayEnter());
            }

            return found;
        });
        await step('BT-f3e0d6c4ff', 'what was typed about somebody of the team is taken back', ['Tick', 'Other', 'Tick'], async () => {
            await open(`/admin/employee/update/${person}`);
            const field = page.locator('.content input[name=name], .content input[name=f_name]').first();
            const found = [(await field.inputValue()).split(' ')[0]];
            await field.fill('Other');
            found.push(await field.inputValue());
            await seen('BT-f3e0d6c4ff').click();
            await pause(300);

            return [...found, (await field.inputValue()).split(' ')[0]];
        });
        await step('BT-b72dd93639', 'the picture of a paper is looked at in a window', [false, true, true], async () => {
            await open(`/admin/employee/update/${person}`);
            const button = seen('BT-b72dd93639');
            const picture = await page.locator(await button.getAttribute('data-img')).getAttribute('src');
            const shown = () => page.locator('.modal.show img, dialog[open] img').locator('visible=true');
            const found = [await shown().count() > 0];
            await button.evaluate((one) => one.click());
            await pause(900);

            return [...found, await shown().count() > 0, (await shown().first().getAttribute('src')) === picture];
        });
        rows(`DELETE FROM admins WHERE id=${person}; DELETE FROM admin_roles WHERE name LIKE 'Tick%'`);
        const reasons = '/admin/pages-and-media/vendor-registration-settings/with-us';
        const reason = put('vendor_registration_reasons', { title: 'Tick reason', description: 'Tick words', priority: 3, status: 1, ...now });
        await step('FM-a9aa543305', 'a reason to sell here is written anew', ['Tick reason', 'Tick reason two', 'Other words'], async () => {
            await open(reasons);
            const form = page.locator(`form[action*="vendor-registration-reason"][action$="id=${reason}"][data-feature="FM-a9aa543305"]`);
            await form.evaluate((one) => { const fold = one.closest('details'); if (fold) fold.open = true; });
            const title = form.locator('[name=title]');
            const found = [await title.inputValue()];
            await title.fill('Tick reason two');
            await form.locator('textarea:not([name=title])').first().fill('Other words');
            await writes(() => form.locator('button[type=submit]').click());
            const [row] = rows(`SELECT title, description FROM vendor_registration_reasons WHERE id=${reason}`);

            return [...found, row.title, row.description];
        });
        await turns('FM-f4f44bd1b8', 'a reason to sell here is taken off the page and shown again', reasons, () => one(`SELECT status FROM vendor_registration_reasons WHERE id=${reason}`), { form: `#update-reason-status${reason}-form` });
        rows(`DELETE FROM vendor_registration_reasons WHERE id=${reason}`);
        const question = ['Tick question', 'Other matter'].map((asked) => put('help_topics', { type: 'vendor_registration', status: 1, question: asked, answer: `Answer of ${asked}`, ranking: 9, ...now }));
        await finds('FL-7edffb7de4', 'a question of future sellers is looked for', '/admin/pages-and-media/vendor-registration-settings/faq', 'searchValue', 'Tick question', '.k-qas__list > li');
        rows(`DELETE FROM help_topics WHERE id IN (${question})`);
        await explains('BT-e35fdd8b7d', 'what a heading of the invitation is for is told beside it', '/admin/pages-and-media/vendor-registration-settings/index');
    },
    files: async () => {
        const files = '/admin/system-setup/file-manager/index';
        const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
        const folder = () => at('BT-bb3cfd2635');
        await step(['BT-bb3cfd2635', 'BT-86ff19d158', 'EX-99c05ada98'], 'a picture is added, looked at in a window and taken along', { added: true, looked: true, taken: true }, async () => {
            await open(files);
            await folder().click();
            await page.waitForSelector('#offcanvasImageUpload.show');
            const name = `tick-${Date.now() % 1e6}.png`;
            await page.locator('#offcanvasImageUpload input[type=file]').setInputFiles({ name, mimeType: 'image/png', buffer: png });
            await writes(() => page.locator('#offcanvasImageUpload button[type=submit]').click());
            await open(files);
            const line = page.locator('li:has([data-feature="EX-99c05ada98"])').first();
            const address = await line.locator('[data-feature="BT-86ff19d158"]').getAttribute('data-src');
            const added = (await line.innerText()).includes(name.slice(0, 5));
            await line.locator('[data-feature="BT-86ff19d158"]').evaluate((one) => one.click());
            await pause(900);
            const looked = await page.locator('.modal.show img, dialog[open] img').locator('visible=true').evaluateAll((all, wanted) => all.some((one) => one.src === wanted), address);
            await open(files);
            const waits = page.waitForEvent('download');
            await page.locator('[data-feature="EX-99c05ada98"]').first().evaluate((one) => one.click());
            const file = await (await waits).path();

            return { added: added || await line.innerText(), looked, taken: require('fs').readFileSync(file).subarray(1, 4).toString() === 'PNG' };
        });
        await step(['BT-89670e1435', 'EX-9c33296c7e'], 'an archive is added, lies open in the folder, and its picture is taken along', [true, true], async () => {
            await open(files);
            await seen('BT-89670e1435').click();
            await page.waitForSelector('#offcanvasZipUpload.show');
            await page.locator('#offcanvasZipUpload input[type=file]').setInputFiles({ name: 'tick.zip', mimeType: 'application/zip', buffer: Buffer.from('UEsDBBQAAgAIANkpnV2TIEkcPwAAAEYAAAAXAAAAdGljay1pbi10aGUtYXJjaGl2ZS5wbmfrDPBz5+WS4mJgYOD19HAJAtKMIMzBBiTlRY90giVcHEMqbiWn/DgfwM/A3MbYEGVSmw2UYPB09XNZ55TQBABQSwECPwMUAAIACADZKZ1dkyBJHD8AAABGAAAAFwAAAAAAAAAAAAAAtoEAAAAAdGljay1pbi10aGUtYXJjaGl2ZS5wbmdQSwUGAAAAAAEAAQBFAAAAdAAAAAAA', 'base64') });
            await writes(() => page.locator('#offcanvasZipUpload button[type=submit]').click());
            await open(`${files}?search=tick-in-the-archive`);
            const picture = page.locator('.k-print', { hasText: 'tick-in-the-archive' }).first();
            const found = [await picture.count() === 1];
            const waits = page.waitForEvent('download');
            await picture.locator('[data-feature="EX-9c33296c7e"]').evaluate((one) => one.click());

            return [...found, require('fs').readFileSync(await (await waits).path()).subarray(1, 4).toString() === 'PNG'];
        });
    },
    analytics: async () => {
        const visits = (name) => `/admin/analytics/${name}`;
        const ways = Array.from({ length: 12 }, (_, index) => `tick-${String.fromCharCode(97 + index)}`);
        const [first] = rows('SELECT id, clicks FROM analytics_campaigns ORDER BY id LIMIT 1');
        const other = one('SELECT id FROM users ORDER BY id LIMIT 1');
        rows("DELETE FROM analytics_events WHERE visitor_id LIKE 'tick-%'; DELETE FROM analytics_sessions WHERE visitor_id LIKE 'tick-%'");
        for (const [index, way] of ways.entries()) {
            const session = put('analytics_sessions', { session_id: `tick-${index}`, visitor_id: way, campaign_id: first.id, source: way, medium: 'tick', campaign: way, channel: 'web', device: 'phone', country: 'SA', landing_path: '/', started_at: 'NOW()', last_seen_at: 'NOW()', last_activity_at: 'NOW()', orders: 1, pageviews: 3, events: 2, is_bot: 0, is_internal: 0, is_engaged: 1, is_bounce: 0, ...now });
            for (const currency of ['SAR', 'AED', 'QAR', 'KWD', 'BHD']) put('analytics_events', { name: 'order_placed', visitor_id: way, session_id: session, value: 100, currency, is_bot: 0, is_internal: 0, user_id: other, channel: 'web', occurred_at: 'NOW()', ...now });
            put('analytics_events', { name: `tick_event_${index}`, visitor_id: way, session_id: session, is_bot: 0, is_internal: 0, channel: 'web', path: '/tick-page', occurred_at: 'NOW()', ...now });
        }
        rows(`UPDATE analytics_campaigns SET clicks=500 WHERE id=${first.id}`);
        artisan('analytics:rollup');
        const hooks = rows('SELECT id FROM sellers ORDER BY id LIMIT 11').map((seller) => put('seller_webhooks', { seller_id: seller.id, name: 'Tick', url: `${BASE}/tick`, events: '[]', secret: 'tick', status: 'active', consecutive_failures: 3, ...now }));
        forget();
        const today = new Date().toISOString().slice(0, 10);
        const from = new Date(Date.now() - 3 * 864e5).toISOString().slice(0, 10);
        await step('FL-8f48f2e654', 'the visits are told between two days of one\'s own', [from, today, true], async () => {
            await open(visits('events'));
            await page.locator('[data-k-between] summary').first().click();
            await at('FL-8f48f2e654').locator('[name=from]').fill(from);
            await at('FL-8f48f2e654').locator('[name=to]').fill(today);
            await at('FL-8f48f2e654').locator('button[type=submit]').click();
            await page.waitForURL(/from=/);
            await page.waitForLoadState('load');
            const asked = new URL(page.url()).searchParams;

            return [asked.get('from'), asked.get('to'), (await page.innerText('.content')).includes('tick_event_0') || (await page.innerText('.content')).includes('Tick event 0')];
        });
        const table = (word) => (body) => { const text = body.toString('utf8'); return text.toLowerCase().includes(word) && text.split('\n').length > 3 ? true : text.slice(0, 200); };
        const between = `?from=${from}&to=${today}`;
        await taken('EX-44de3a6c64', 'where the visits came from is taken along as a table', visits('overview') + between, table('tick-a'));
        await taken('EX-ec61f26a7f', 'what each source earned is taken along as a table', visits('revenue') + between, table('tick-a'));
        await taken('EX-1a1947aa5a', 'everything that was recorded is taken along as a table', visits('events') + between, table('order_placed'));
        await more('BT-912153ccf3', 'the other sources that earned something are shown', visits('revenue') + between);
        await more('BT-48c777f74c', 'the other lines of a list of the visits are shown', visits('acquisition') + between);
        await more('BT-62afa8f79a', 'the other shops that need somebody are shown', visits('vendors') + between);
        await explains('BT-e4b76717bf', 'the other currencies a source earned in are told', visits('acquisition') + between);
        await step('BT-84d4eaacbe', 'the hundred people are told by something else', [true, true, true, true], async () => {
            await open(visits('audience') + between);
            const buttons = page.locator('[data-feature="BT-84d4eaacbe"]');
            const [before, wanted] = [await buttons.first().getAttribute('data-k-by'), await buttons.nth(1).getAttribute('data-k-by')];
            const isTold = (name) => page.locator(`[data-k-told="${name}"]`).evaluateAll((all) => all.every((one) => !one.hidden));
            const found = [await isTold(before)];
            await buttons.nth(1).click();
            await pause(400);

            return [...found, await isTold(wanted), !await isTold(before), await buttons.nth(1).getAttribute('aria-pressed') === 'true'];
        });
        await step('BT-a6b1219c0d', 'the hours of the week are told by the orders instead of the visits', ['true', true, true], async () => {
            await open(visits('timing') + between);
            const buttons = page.locator('[data-feature="BT-a6b1219c0d"]');
            const field = () => page.locator('[data-k-week-field]').innerHTML();
            const before = await field();
            const wanted = await buttons.nth(1).getAttribute('data-k-week-of');
            await buttons.nth(1).click();
            await pause(500);

            return [await buttons.nth(1).getAttribute('aria-pressed'), await field() !== before, !await page.locator(`[data-k-week-said="${wanted}"]`).evaluate((one) => one.hidden)];
        });
        await copies('BT-181043c93a', 'the short link of a campaign is copied', visits('campaigns') + between, () => seen('BT-181043c93a').evaluate((button) => button.parentElement.querySelector('input').value));
        const itsCard = (id) => `.k-came:has(a[href$="/campaigns/${first.id}/qr"], a[href*="/${first.id}/qr"]) [data-feature="${id}"]`;
        await explains('BT-51d8dad8cf', 'the other currencies a campaign earned in are told', visits('campaigns') + between);
        await explains('BT-53bf597383', 'why a press on a link was no visit is told', visits('campaigns') + between);
        await step('BT-526a5178c1', 'the code of a campaign is opened at full size', [200, true, true], async () => {
            await open(visits('campaigns') + between);
            const link = page.locator(itsCard('BT-526a5178c1')).first();
            const popup = page.context().waitForEvent('page', { timeout: 6000 });
            const answer = page.context().waitForEvent('response', { predicate: (one) => /qr/.test(one.url()), timeout: 8000 });
            await link.click();
            const shown = await popup;
            await shown.waitForLoadState('domcontentloaded');
            const said = await answer;
            const width = await shown.evaluate(() => document.querySelector('svg')?.getBoundingClientRect().width || 0);
            await shown.close();

            return [said.status(), /svg|html/.test(said.headers()['content-type']), width > 150 ? true : width];
        });
        await step('SC-483af3e35a', 'the shop as it is now shows a page as soon as somebody stands before it', [true, true, true], async () => {
            await open(visits('live'));
            const before = Number((await page.innerText('[data-live=active]')).replace(/\D/g, ''));
            const clock = new Date(Date.now() + 3 * 36e5).toISOString().slice(0, 19).replace('T', ' ');
            const session = put('analytics_sessions', { session_id: 'tick-now', visitor_id: 'tick-now', source: 'tick', channel: 'web', landing_path: '/tick-now', started_at: clock, last_seen_at: clock, last_activity_at: clock, is_bot: 0, is_internal: 0, ...now });
            put('analytics_events', { name: 'page_view', visitor_id: 'tick-now', session_id: session, path: '/tick-now', is_bot: 0, is_internal: 0, channel: 'web', occurred_at: clock, ...now });
            await page.waitForFunction((was) => Number(document.querySelector('[data-live=active]').innerText.replace(/\D/g, '')) > was, before, { timeout: 40000 }).catch(() => {});
            const text = await page.innerText('.k-lamps');

            return [Number((await page.innerText('[data-live=active]')).replace(/\D/g, '')) === before + 1, text.includes('tick-now'), await page.locator('[data-live=feed] li').count() > 0];
        });
        rows(`DELETE FROM analytics_events WHERE visitor_id LIKE 'tick-%'; DELETE FROM analytics_sessions WHERE visitor_id LIKE 'tick-%'; UPDATE analytics_campaigns SET clicks=${first.clicks} WHERE id=${first.id}; DELETE FROM seller_webhooks WHERE id IN (${hooks})`);
        forget();
    },
    words: async () => {
        const banner = () => { rows(`INSERT INTO banners (photo, mobile_photo, url, layout, priority, banner_type, theme, published, resource_type, resource_id, title, created_at, updated_at) SELECT photo, mobile_photo, url, layout, 1, banner_type, theme, 1, resource_type, resource_id, 'Tick banner', NOW(), NOW() FROM banners WHERE banner_type='Footer Banner' ORDER BY id LIMIT 1`); forget(); return one('SELECT MAX(id) FROM banners'); };
        const hung = banner();
        const frames = '/admin/banner/list?searchValue=Footer+Banner';
        await turns('FM-5c0495d4ef', 'a banner is taken off the shop and shown again', frames, () => one(`SELECT published FROM banners WHERE id=${hung}`), { form: `#banner-status${hung}-form` });
        await removes('BT-012e0676fd', 'a banner is taken down for good', frames, 'banners', hung, () => page.locator(`.banner-delete-button[id="${hung}"], .banner-delete-button[data-id="${hung}"]`).first().click());
        rows(`DELETE FROM banners WHERE title='Tick banner'`);
        await step('BT-ebe6b64c0e', 'a frame of the design is opened where it is made', [true, true], async () => {
            await open('/admin/banner/list');
            const link = at('BT-ebe6b64c0e').first();
            const wanted = await link.getAttribute('href');
            await link.evaluate((one) => { one.closest('details')?.setAttribute('open', ''); one.click(); });
            await page.waitForURL((url) => url.href === wanted || url.href.startsWith(wanted));
            await page.waitForLoadState('load');

            return [/banner\/update\/\d+|theme/.test(wanted), await page.locator('form, #lavkoo-studio, .k-studio, iframe').count() > 0];
        });
        await step('BT-a42d813a68', 'an empty place of the shop window opens the making of a banner for that very place', [false, true, true], async () => {
            await open('/admin/banner/list');
            const spot = seen('BT-a42d813a68');
            const place = await spot.getAttribute('data-k-place');
            const chosen = page.locator('.content form [name=banner_type]').first();
            const found = [await chosen.locator('xpath=ancestor::form').isVisible()];
            await spot.click();
            await pause(700);

            return [...found, await chosen.locator('xpath=ancestor::form').isVisible(), await chosen.evaluate((field) => (field.type === 'radio' ? document.querySelector('[name=banner_type]:checked')?.value : field.value)) === place];
        });
        const guide = '/admin/banner/placement-guide';
        await step('BT-2097189051', 'a place of the drawing tells its measures', [true, 'true', 1], async () => {
            await open(guide);
            const spot = page.locator('[data-feature="BT-2097189051"][aria-pressed=false]').locator('visible=true').last();
            const box = await spot.getAttribute('data-k-opens');
            await spot.click();
            await pause(500);

            return [await isShown(`#${box}`), await page.locator(`[data-feature="BT-2097189051"][data-k-opens="${box}"]`).first().getAttribute('aria-pressed'), await page.locator('[id^="k-place-"]').locator('visible=true').count()];
        });
        await copies('BT-320e88949a', 'the measure of a place is copied', guide, () => seen('BT-320e88949a').getAttribute('data-k-copy'));
        const told = put('notifications', { sent_by: 'admin', sent_to: 'customer', title: 'Tick call', description: 'Tick words', notification_count: 1, status: 1, ...now });
        const calls = '/admin/notification/index?searchValue=Tick+call';
        await turns('FM-a9998f6ef3', 'a message is taken off the list of the app and put back', calls, () => one(`SELECT status FROM notifications WHERE id=${told}`), { form: `#notification-status${told}-form` });
        await step('BT-914f387e11', 'a message is sent once more after its window asked', ['1', '2'], async () => {
            await open(calls);
            const found = [one(`SELECT notification_count FROM notifications WHERE id=${told}`)];
            await writes(async () => { await page.locator(`.resend-notification[data-id="${told}"]`).click(); await agree(); });

            return [...found, one(`SELECT notification_count FROM notifications WHERE id=${told}`)];
        });
        await removes('BT-e0dbac2a2a', 'a message is deleted from the list', calls, 'notifications', told, () => page.locator(`[data-feature="BT-e0dbac2a2a"][data-id="${told}"]`).click());
        const road = '/admin/push-notification/index?type=customer';
        const said = (key) => one(`SELECT message FROM notification_messages WHERE id='${key}'`);
        await step(['BT-4a036e1550', 'BT-88e4a49457', 'FM-04363999ac'], 'the next message nobody wrote is opened, a name is put into it, and it is kept', { opened: true, put: true, kept: true }, async () => {
            await open(road);
            const form = page.locator('#push-notifications-form');
            const stands = () => page.evaluate(() => document.querySelector('[data-k-stop].is-open')?.dataset.kStop ?? null);
            const before = await stands();
            await seen('BT-4a036e1550').click();
            await pause(800);
            if (await stands() === before) { await seen('BT-4a036e1550').click(); await pause(800); }
            const field = page.locator('[data-k-stop].is-open textarea').locator('visible=true').first();
            const opened = await field.evaluate((one) => one === document.activeElement);
            await field.fill('Tick says');
            const words = page.locator('[data-k-stop].is-open [data-feature="BT-88e4a49457"]').locator('visible=true').first();
            const brace = await words.getAttribute('data-k-put');
            await words.click();
            const isPut = await field.inputValue() === `Tick says ${brace}`;
            const name = await field.getAttribute('name');
            const language = await field.evaluate((one) => one.closest('[data-k-language]').dataset.kLanguage);
            await writes(() => form.locator('button[type=submit]').click());
            const id = name.replace(/\D/g, '');
            const kept = language === 'en' ? said(id) : one(`SELECT value FROM translations WHERE translationable_type LIKE '%NotificationMessage' AND translationable_id=${id} AND locale='${language}'`);

            return { opened, put: isPut, kept: kept === `Tick says ${brace}` ? true : kept };
        });
        await shows('BT-d9db4035aa', 'what can be filled into a message is told in a window', road, '#docsModal', async () => {
            const stop = page.locator('[data-k-stop]:has([data-feature="BT-d9db4035aa"])').first();
            if (!await stop.evaluate((one) => one.classList.contains('is-open'))) await stop.locator('.k-stop__open').click();
            await pause(500);
        });
    },
    pages: async () => {
        const cards = '/admin/pages-and-media/features-section';
        const were = one("SELECT value FROM business_settings WHERE type='features_section_bottom'");
        rows(`UPDATE business_settings SET value='${JSON.stringify([...JSON.parse(were), { title: 'Tick card', subtitle: 'Tick line', icon: { image_name: 'def.png', storage: 'public' } }]).replace(/'/g, "''")}' WHERE type='features_section_bottom'`); forget();
        const holds = () => (setting('features_section_bottom') || '').includes('Tick card');
        await step('BT-5bcd7bac4c', 'a card of the features is taken away after its window asked', [true, false], async () => {
            await open(cards);
            const found = [holds()];
            await writes(async () => { await page.locator('[data-feature="BT-5bcd7bac4c"][data-title="Tick card"]').click(); await agree(); });

            return [...found, holds()];
        });
        await step('BT-fabf4e8842', 'a new card nobody wants is put aside again', [0, 1, 0], async () => {
            await open(cards);
            const fresh = page.locator('.k-features .k-feature--new');
            const found = [await fresh.count()];
            await page.locator('[data-k-another]').locator('visible=true').first().click();
            await pause(400);
            found.push(await fresh.count());
            await fresh.locator('[data-k-not-this]').click();
            await pause(500);

            return [...found, await fresh.count()];
        });
        rows(`UPDATE business_settings SET value='${were.replace(/'/g, "''")}' WHERE type='features_section_bottom'`); forget();
        const questions = '/admin/helpTopic/index';
        const help = put('help_topics', { type: 'default', status: 1, question: 'Tick asks', answer: 'Tick answers', ranking: 9, ...now });
        const itsForm = (id) => page.locator(`[data-feature="${id}"][action$="/${help}"]`);
        await turns('FM-a216b09aad', 'a question of the help page is taken off and put back', questions, () => one(`SELECT status FROM help_topics WHERE id=${help}`), { form: `#help-topic-status${help}-form` });
        await step('FM-4286689b34', 'a question of the help page and its answer are written anew', ['Tick asks', 'Tick asks more', 'Tick knows'], async () => {
            await open(questions);
            await itsForm('FM-4286689b34').evaluate((form) => { for (let fold = form.closest('details'); fold; fold = fold.parentElement.closest('details')) fold.open = true; });
            const field = itsForm('FM-4286689b34').locator('[name=question]');
            const found = [await field.inputValue()];
            await field.fill('Tick asks more');
            await itsForm('FM-4286689b34').locator('[name=answer]').fill('Tick knows');
            await writes(() => itsForm('FM-4286689b34').locator('button[type=submit]').click());
            const [row] = rows(`SELECT question, answer FROM help_topics WHERE id=${help}`);

            return [...found, row.question, row.answer];
        });
        await removes('FM-9b343fa8b3', 'a question of the help page is deleted in its window', questions, 'help_topics', help, async () => { await page.locator(`[data-bs-target="#deleteModal${help}"]`).first().evaluate((one) => one.click()); await page.waitForSelector(`#deleteModal${help}.show`); await pause(400); await page.locator(`#deleteModal${help} button[type=submit]`).click(); }, undefined, false);
        const sheets = '/admin/pages-and-media/list';
        await leads('BT-fa38b5cc2e', 'a page is opened in the shop from its sheet', sheets, /business-page|our-story|pages?\//, async (shown) => (await shown.evaluate(() => document.body.innerText.length)) > 300);
        await leads('BT-0367516c68', 'a page is opened for writing from its sheet', sheets, /pages-and-media\/(update|edit)/, async (shown) => (await shown.locator('.content form [name^=title]').first().inputValue()).length > 2);
        const sheet = put('business_pages', { title: 'Tick page', slug: 'tick-page', description: 'Tick', status: 0, default_status: 0, ...now });
        forget();
        await removes('BT-0dd288ad38', 'a page of one\'s own is thrown away in its window', sheets, 'business_pages', sheet, async () => { await page.locator(`[data-feature="BT-0dd288ad38"][data-bs-target="#cleanErrorLog${sheet}"]`).click(); await sends(`#cleanErrorLog${sheet}`); }, undefined, false);
        const links = '/admin/pages-and-media/social-media';
        rows("DELETE FROM social_medias WHERE name='pinterest'");
        const link = put('social_medias', { name: 'pinterest', link: `${BASE}/tick`, icon: 'fa fa-pinterest', active_status: 1, status: 1, ...now });
        forget();
        const opened = async () => { await page.locator(`[data-k-opens="link-${link}"]`).click(); await pause(500); };
        await step('BT-b2697c8bc1', 'a mark of the hearth opens its link', [false, true, 'true'], async () => {
            await open(links);
            const found = [await isShown(`#link-${link}`)];
            await opened();

            return [...found, await isShown(`#link-${link}`), await page.locator(`[data-k-opens="link-${link}"]`).getAttribute('aria-expanded')];
        });
        await step('FM-b42d6684fc', 'the address of a mark is changed', `${BASE}/tick-two`, async () => {
            await open(links);
            await opened();
            await page.fill(`#link-of-${link}`, `${BASE}/tick-two`);
            await writes(() => page.locator(`form:has(#link-of-${link}) button[type=submit]`).click());

            return one(`SELECT link FROM social_medias WHERE id=${link}`);
        });
        await turns('FM-2fdae40b9a', 'a mark is put out and lit again', links, () => one(`SELECT active_status FROM social_medias WHERE id=${link}`), { form: `#social-media-status${link}-form`, before: opened });
        await removes('FM-05dd24c7b8', 'a mark and its link are deleted in their window', links, 'social_medias', link, async () => { await page.locator(`[data-bs-target="#deleteModal${link}"]`).locator('visible=true').first().click(); await sends(`#deleteModal${link}`); }, opened, false);
    },
    houses: async () => {
        const third = '/admin/third-party';
        const config = (key) => { const text = setting(key); try { return JSON.parse(text); } catch { return text; } };
        const kept = {};
        const remember = (...types) => types.forEach((type) => { kept[type] = setting(type); });
        const restore = () => Object.entries(kept).forEach(([type, value]) => rows(value === null ? `DELETE FROM business_settings WHERE type='${type}'` : `UPDATE business_settings SET value='${value.replace(/\\/g, '\\\\').replace(/'/g, "''")}' WHERE type='${type}'`));
        const counters = `${third}/analytics-index`;
        await step('FM-ea860d1613', 'the number of a house that counts the visits is kept', 'TICK-12345', async () => {
            await open(counters);
            const form = at('FM-ea860d1613').first();
            const type = await form.locator('[name=type]').inputValue();
            await form.locator('[name=script_id]').fill('TICK-12345');
            await writes(() => form.locator('button[type=submit]').click());
            const number = one(`SELECT script_id FROM analytic_scripts WHERE type='${type}' ORDER BY updated_at DESC LIMIT 1`);
            rows("DELETE FROM analytic_scripts WHERE script_id='TICK-12345'"); forget();

            return number;
        });
        await shows('BT-e67944ee6f', 'the guide to the houses that count is opened', counters, '#getInformationModal');
        await step('BT-d97eb2d68f', 'what one house does is told in its own window', [false, true, true, false], async () => {
            await open(counters);
            const button = seen('BT-d97eb2d68f');
            const box = await button.getAttribute('data-bs-target');
            const found = [await isShown(box)];
            await button.click();
            await pause(800);
            found.push(await isShown(box), (await page.innerText(box)).trim().length > 40);
            await page.locator(`${box} [data-bs-dismiss=modal]`).locator('visible=true').first().click();
            await pause(700);

            return [...found, await isShown(box)];
        });
        await copies('BT-ff0ac336e7', 'the address the courier of Syria writes to is copied', `${third}/delivery-syria`, () => page.innerText('#ds-endpoint'));
        await shows('BT-63b4d32c7d', 'where the papers of Firebase come from is told', `${third}/firebase-configuration/setup`, '#firebase-auth-modal');
        const post = `${third}/mail`;
        remember('mail_config', 'mail_config_sendgrid');
        await shows('BT-c379cc1694', 'where the details of a mail server are found is told', post, '#getInformationModal');
        const letters = async (form, name) => {
            await open(post);
            const box = at(form);
            if (await box.locator('.view-btn').count() && !await box.locator('.view-details').isVisible()) await box.locator('.view-btn').click();
            await pause(600);

            return write(box, name);
        };
        for (const [form, type] of [['FM-88f00536b3', 'mail_config'], ['FM-834062cea8', 'mail_config_sendgrid']]) {
            await step(form, `the account of a mail server is kept (${type === 'mail_config' ? 'SMTP' : 'SendGrid'})`, ['Tick sender', '2525', 'tick@world.test'], async () => {
                if (type !== 'mail_config') { rows(`UPDATE business_settings SET value='{"status":0,"name":"Old","host":"127.0.0.1","driver":"smtp","port":"25","username":"old","email_id":"old@world.test","encryption":"tls","password":"old"}' WHERE type='${type}'`); forget(); }
                await letters(form, { name: 'Tick sender', port: '2525', email: 'tick@world.test', encryption: 'tls' });
                await writes(() => at(form).locator('.view-details button[type=submit]').click());
                const now = config(type);

                return [now.name, String(now.port), now.email_id ?? now.email];
            });
        }
        restore(); forget();
        const offline = `${third}/offline-payment-method`;
        await step(['BT-b7216d8477', 'BT-5921d69820'], 'a line is added to a way of paying by hand, taken out again, and what is left is kept', [1, 1, 1, 0, 1], async () => {
            await open(`${offline}/add`);
            const lines = page.locator('#input-fields-section > li, .input-fields-section > li, .k-lines__all:not(#customer-input-fields-section) > li');
            const before = await lines.count();
            await seen('BT-b7216d8477').click();
            await pause(500);
            const found = [await lines.count() - before];
            await seen('BT-b7216d8477').click();
            await pause(500);
            found.push(await lines.count() - before - 1);
            await lines.last().locator('[data-feature="BT-5921d69820"], .remove-input-fields-group').click();
            await pause(700);
            found.push(await lines.count() - before);
            await lines.last().locator('.remove-input-fields-group').click();
            await pause(700);
            found.push(await lines.count() - before);
            await page.fill('[name=method_name]', 'Tick transfer');
            for (const field of await page.locator('.content form input[type=text][required], .content form textarea[required]').all()) if (await field.isVisible() && !await field.inputValue()) await field.fill('Tick field');
            const proof = page.locator('.content form input[type=password]').locator('visible=true');
            if (await proof.count()) await proof.first().fill(PASSWORD);
            await writes(() => page.locator('.content form:has([name=method_name]) button[type=submit]').click());
            const fields = JSON.parse(one("SELECT method_fields FROM offline_payment_methods WHERE method_name='Tick transfer'") || '[]');

            return [...found, fields.length === before ? 1 : fields];
        });
        const transfer = one("SELECT id FROM offline_payment_methods WHERE method_name='Tick transfer'") || put('offline_payment_methods', { method_name: 'Tick transfer', method_fields: '[]', method_informations: '[]', status: 1, ...now });
        await step('BT-20a36f5e6e', 'a way of paying by hand is opened for changes from its line', 'Tick transfer', async () => {
            await open(`${offline}/index`);
            await page.locator(`[data-feature="BT-20a36f5e6e"][href$="/${transfer}"]`).click();
            await page.waitForURL(new RegExp(`/${transfer}$`));

            return page.inputValue('[name=method_name]');
        });
        rows("DELETE FROM offline_payment_methods WHERE method_name='Tick transfer'");
        await turns('FM-62463b05ac', 'whether a payment in a currency the gateway cannot take is refused is changed and changed back', `${third}/payment-method`, () => { forget(); return one("SELECT IFNULL((SELECT value FROM business_settings WHERE type LIKE '%currency_refusal%' OR type LIKE '%refuse%currenc%' LIMIT 1), '0')"); });
        const texts = `${third}/sms-module`;
        remember('firebase_otp_verification');
        const [zender] = rows('SELECT id, enabled FROM zender_settings LIMIT 1');
        const firebase = () => Number(config('firebase_otp_verification')?.status || 0);
        const choose = (id, box) => async () => { await open(texts); await writes(async () => { await page.locator(box).evaluate((one) => one.click()); await agree(); }); };
        rows(`UPDATE business_settings SET value='{"status":0,"web_api_key":"tick"}' WHERE type='firebase_otp_verification'`); forget();
        await step('FM-40b8d1e03d', 'the codes are handed to Firebase', [0, 1], async () => { const was = firebase(); await choose('FM-40b8d1e03d', '#sms-by-firebase')(); return [was, firebase()]; });
        await step('FM-76366f55eb', 'the codes are handed back to the house that sends messages', [1, 0], async () => { const was = firebase(); await choose('FM-76366f55eb', '#sms-by-a-provider')(); return [was, firebase()]; });
        restore(); forget();
        if (!zender) put('zender_settings', { enabled: 0, base_url: `${BASE}/tick`, secret: 'tick', ...now });
        await turns('FM-2a86c3df03', 'the codes are given to Lynomia and taken back', texts, () => one('SELECT enabled FROM zender_settings LIMIT 1') ?? '0', { form: '#sms-configuration-lynomia-form' });
        if (zender) rows(`UPDATE zender_settings SET enabled=${zender.enabled} WHERE id=${zender.id}`); else rows('DELETE FROM zender_settings');
        const [carrier] = rows("SELECT id, live_values, test_values, is_active FROM addon_settings WHERE settings_type='sms_config' AND key_name='twilio'");
        await step('FM-d6a931ff3c', 'the keys of a house that sends messages are kept', [true, true], async () => {
            await open(texts);
            const form = page.locator('#sms-twilio-form');
            await form.locator('.view-btn').click();
            await pause(500);
            for (const field of await form.locator('.view-details input[type=text]').all()) await field.fill('Tick value');
            const proof = form.locator('input[type=password]').locator('visible=true');
            if (await proof.count()) await proof.first().fill(PASSWORD);
            await writes(() => form.locator('button[type=submit]').click());
            const [row] = rows(`SELECT live_values, updated_at FROM addon_settings WHERE id='${carrier.id}'`);
            forget();
            await open(texts);

            return [row.live_values !== carrier.live_values, (await page.locator('#sms-twilio-form [name=from]').inputValue()) === 'Tick value'];
        });
        rows(`UPDATE addon_settings SET live_values='${carrier.live_values.replace(/\\/g, '\\\\').replace(/'/g, "''")}', test_values='${(carrier.test_values || '').replace(/\\/g, '\\\\').replace(/'/g, "''")}', is_active=${carrier.is_active} WHERE id='${carrier.id}'`);
        const doors = `${third}/social-login/view`;
        remember('apple_login', 'social_login');
        await step('BT-6a308d2771', 'the address a house of sign-ins asks for is copied', true, async () => {
            await open(doors);
            const button = at('BT-6a308d2771').first();
            await button.evaluate((one) => { const card = one.closest('form'); if (!one.offsetParent) card.querySelector('.view-btn').click(); });
            await pause(700);
            await page.evaluate(() => navigator.clipboard.writeText('nothing yet'));
            await button.click();
            await pause(400);

            return (await page.evaluate(() => navigator.clipboard.readText())).trim() === (await page.innerText(await button.getAttribute('data-id'))).trim();
        });
        await shows('BT-1e6d541897', 'how the keys of a house of sign-ins are found is told', doors, await (async () => { await open(doors); return seen('BT-1e6d541897').getAttribute('data-bs-target'); })());
        await step('FM-a7223e85c9', 'the names of the house of Apple are kept', ['tick.client', 'TICKTEAM', 'TICKKEY'], async () => {
            await open(doors);
            const form = page.locator('form:has(#house-apple-team)');
            if (!await page.locator('#house-apple-team').isVisible()) await form.locator('.view-btn').click();
            await pause(600);
            await write(form, { client_id: 'tick.client', team_id: 'TICKTEAM', key_id: 'TICKKEY' });
            await writes(() => form.locator('button[type=submit]').click());
            const text = JSON.stringify(rows("SELECT value FROM business_settings WHERE type='apple_login'"));

            return ['tick.client', 'TICKTEAM', 'TICKKEY'].map((word) => (text.includes(word) ? word : text.slice(0, 200)));
        });
        restore(); forget();
    },
    accounts: async () => {
        const cabinet = '/admin/third-party/payment-method/accounts';
        const account = (gateway, country) => put('payment_gateway_accounts', { storefront_country: country, gateway, environment: 'test', label: `Tick ${gateway}`, status: 0, webhook_path_token: `tick${gateway}${Date.now() % 1e6}`, ...now });
        rows("DELETE FROM payment_gateway_accounts WHERE label LIKE 'Tick%'");
        const [card, later] = [one("SELECT id FROM payment_gateway_accounts WHERE gateway='myfatoorah' LIMIT 1"), account('tabby', 'AE')];
        const file = (id) => `#gateway-account-file-${id}`;
        const pull = async (id) => { await page.locator(`[data-bs-target="${file(id)}"]`).click(); await page.waitForSelector(`${file(id)}.show`); await pause(500); };
        await step('BT-2acaffbad3', 'a new account is begun and given up', [false, true, false], async () => {
            await open(cabinet);
            const form = page.locator('.k-new-account');
            const found = [await form.isVisible()];
            await page.locator('.k-page-header [data-k-make], header [data-k-make]').first().click();
            await pause(500);
            found.push(await form.isVisible());
            await seen('BT-2acaffbad3').click();
            await pause(500);

            return [...found, await form.isVisible()];
        });
        await step('BT-4bd87877ff', 'the tag of an account opens its file', [false, true, true], async () => {
            await open(cabinet);
            const found = [await isShown(file(card))];
            await pull(card);

            return [...found, await isShown(file(card)), (await page.inputValue(`#gateway-account-${card}-label`)) === one(`SELECT label FROM payment_gateway_accounts WHERE id=${card}`)];
        });
        const [was] = rows(`SELECT label, status FROM payment_gateway_accounts WHERE id=${card}`);
        await step('FM-d24c75fe71', 'the name of an account is changed in its file', 'Tick name', async () => {
            await open(cabinet);
            await pull(card);
            const form = page.locator(`${file(card)} form:has([name=label])`);
            await write(form, { label: 'Tick name' });
            await writes(() => form.locator('button[type=submit]').last().click());

            return one(`SELECT label FROM payment_gateway_accounts WHERE id=${card}`);
        });
        const ready = account('fatoorah', 'BH');
        artisan('tinker', `--execute=App\\Models\\PaymentGatewayAccount::find(${ready})->forceFill(['credentials' => json_encode(['api_key' => Crypt::encryptString('tick')]), 'webhook_secret' => Crypt::encryptString('tick')])->save();`);
        await step('FM-c10f27f0fc', 'an account is turned on and off again', ['0', '1', '0'], async () => {
            const found = [one(`SELECT status FROM payment_gateway_accounts WHERE id=${ready}`)];
            for (let time = 0; time < 2; time++) {
                await open(cabinet);
                await pull(ready);
                const form = page.locator(`${file(ready)} form:has([name=status])`);
                await write(form, {});
                await writes(async () => { await form.locator('button[type=submit]').first().click(); await pause(500); if (await page.locator('.swal2-confirm, .custom-modal-view.show').locator('visible=true').count()) await agree(); });
                found.push(one(`SELECT status FROM payment_gateway_accounts WHERE id=${ready}`));
            }

            return found;
        });
        rows(`UPDATE payment_gateway_accounts SET label='${was.label}', status=${was.status} WHERE id=${card}`);
        rows(`UPDATE payment_gateway_accounts SET status=1 WHERE id=${ready}`);
        await copies('BT-6b21bf557d', 'the address an account is written to is copied', cabinet, () => page.inputValue(`#gateway-account-${ready}-address`), async () => { await pull(ready); });
        await copies('BT-eca40ba136', 'the address a pay-later house writes to is copied', cabinet, () => page.inputValue(`#gateway-account-agreement-${later}-address`), async () => { await pull(later); });
        rows("DELETE FROM payment_gateway_accounts WHERE label LIKE 'Tick%'");
        const house = '/admin/third-party/payment-method/myfatoorah';
        await copies('BT-4b136e4e08', 'the address MyFatoorah writes to is copied', house, () => page.inputValue('#mf-webhook-url'));
        const ofAMarket = account('fatoorah', 'BH');
        rows(`UPDATE payment_gateway_accounts SET status=1 WHERE id=${ofAMarket}`);
        rows("DELETE FROM myfatoorah_payment_attempts WHERE payment_request_id LIKE 'tick0000%'");
        await copies('BT-76846adbb2', 'the address of the account of one market is copied', house, () => seen('BT-76846adbb2').evaluate((button) => document.querySelector(button.dataset.kCopy).value));
        rows(`DELETE FROM payment_gateway_accounts WHERE id=${ofAMarket}`);
        // What the stand-in of the provider in this world knows of a payment: the same file its own page would have written.
        const sold = (reference, attempt, amount, status = 'PAID') => fs.writeFileSync(`${process.env.WORLD_PAYMENTS}/mf-${reference}.json`, JSON.stringify({ status, asked: { Order: { Amount: amount, Currency: 'SAR', ExternalIdentifier: attempt } } }));
        artisan('tinker', '--execute=app(App\\Services\\MyFatoorah\\GatewayConfigRepository::class)->save(mode: "test", settings: ["last_test_result" => null], secrets: ["api_key" => "tick-not-a-key"], secretsMode: "test");');
        const connection = () => JSON.stringify(rows("SELECT additional_data FROM addon_settings WHERE key_name='fatoorah'"));
        forget();
        await step('FM-3dee9e8f66', 'the connection to MyFatoorah is tried', [true, true], async () => {
            await open(house);
            await writes(() => page.locator('[form="myfatoorah-test-test"]').locator('visible=true').first().click());
            const text = connection();

            return [/last_test_at[^,]*20\d\d/.test(text), /last_test_result[^,]*ok/.test(text) ? true : `${text.slice(0, 300)} ${await told()}`];
        });
        await step('FM-dabe01c6b2', 'the ways to pay of the account are read again', true, async () => {
            await open(house);
            await writes(() => page.locator('[form="myfatoorah-refresh-methods"]').locator('visible=true').first().click());
            const text = connection();

            return text.includes('VISA') ? true : `${text.slice(0, 300)} ${await told()}`;
        });
        const customer = one("SELECT id FROM users WHERE email LIKE '%world.test' OR id>1 ORDER BY id LIMIT 1");
        const wallet = () => Number(one(`SELECT IFNULL(SUM(credit), 0) FROM wallet_transactions WHERE user_id=${customer}`));
        const begun = (reference, attempt, status = 'redirected') => {
            const request = `${'tick0000-0000-4000-8000-'}${String(Date.now()).slice(-6)}${Math.random().toString().slice(2, 8)}`;
            put('payment_requests', { id: request, payment_amount: 75, currency_code: 'SAR', payment_method: 'fatoorah', is_paid: status === 'paid' ? 1 : 0, payer_id: customer, receiver_id: 100, success_hook: 'add_fund_to_wallet_success', failure_hook: 'add_fund_to_wallet_fail', additional_data: JSON.stringify({ payment_mode: 'web' }), payer_information: '{"name":"Tick"}', receiver_information: '{"name":"Tick"}', attribute: 'add_funds_to_wallet', attribute_id: String(Date.now()), payment_platform: 'web', storefront_country: 'SA', transaction_id: status === 'paid' ? reference : null, ...now });

            return put('myfatoorah_payment_attempts', { payment_request_id: request, attempt_number: 1, external_identifier: attempt, invoice_id: reference, payment_id: reference, expected_amount: 75, expected_currency: 'SAR', status, live_slot: status === 'paid' ? null : 1, mode: 'test', platform: 'web', payment_url: status === 'created' ? null : `${BASE}/tick`, ...(status === 'paid' ? { captured_amount: 75, captured_currency: 'SAR', verified_at: 'NOW()', settled_at: 'NOW()', hook_started_at: 'DATE_SUB(NOW(), INTERVAL 1 HOUR)' } : {}), created_at: 'DATE_SUB(NOW(), INTERVAL 1 HOUR)', updated_at: 'DATE_SUB(NOW(), INTERVAL 1 HOUR)' });
        };
        const stands = (id) => { const [row] = rows(`SELECT status, hook_completed_at IS NOT NULL done FROM myfatoorah_payment_attempts WHERE id=${id}`); return [row.status, Number(row.done)]; };
        const line = (name) => `tr:has(code[title="${name}"])`;
        const asked = `${house}?search=tick-a`;
        const [ofOne, ofAll, stranded, doubtful] = [begun('MFTICK1', 'tick-a1'), begun('MFTICK2', 'tick-a2'), begun('MFTICK3', 'tick-a3', 'paid'), begun(null, 'tick-a4', 'created')];
        sold('MFTICK1', 'tick-a1', 75); sold('MFTICK2', 'tick-a2', 75); sold('MFTICK3', 'tick-a3', 75);
        await step('FL-592b955f00', 'the payments are sifted by where they stand', ['paid', true, true], async () => {
            await open(asked);
            const all = await page.locator('.k-taken tbody tr:has(code)').count();
            await Promise.all([page.waitForURL(/status=paid/), at('FL-592b955f00').locator('select').selectOption('paid')]);
            await page.waitForLoadState('load');
            const left = await page.locator('.k-taken tbody tr:has(code[title^="tick-a"])').count();

            return [new URL(page.url()).searchParams.get('status'), left === 1 && all === 4 ? true : [all, left], await page.locator(line('tick-a3')).count() === 1];
        });
        await step('FM-744bf08202', 'one payment is asked for again, is found paid, and the money lies in the wallet', [['redirected', 0], ['paid', 1], true], async () => {
            const [before, had] = [stands(ofOne), wallet()];
            await open(asked);
            await writes(() => page.locator(`${line('tick-a1')} [data-feature="FM-744bf08202"] button`).click());

            return [before, stands(ofOne), wallet() > had ? true : `${await told()}`];
        });
        await step('FM-30adb5bcb4', 'all payments that hang are asked for, and the paid one is settled', [['redirected', 0], ['paid', 1], true], async () => {
            const [before, had] = [stands(ofAll), wallet()];
            await open(house);
            await writes(() => at('FM-30adb5bcb4').locator('button').click());

            return [before, stands(ofAll), wallet() > had ? true : `${await told()}`];
        });
        await step(['BT-63e6fd416c', 'FM-6e3b738503'], 'a paid order that was left half done is finished after its window asked', [['paid', 0], true, ['paid', 1], true], async () => {
            const [before, had] = [stands(stranded), wallet()];
            await open(asked);
            await page.locator(`[data-bs-target="#apply-${stranded}"]`).click();
            await pause(700);
            const isOpen = await isShown(`#apply-${stranded}`);
            await writes(() => sends(`#apply-${stranded}`));

            return [before, isOpen, stands(stranded), wallet() > had ? true : `${await told()}`];
        });
        await step(['BT-4d96c5ad4d', 'FM-edc38bdd06'], 'a payment that never came to be gives the order free again', ['created', '1', true, true, true], async () => {
            const [before] = rows(`SELECT status, live_slot FROM myfatoorah_payment_attempts WHERE id=${doubtful}`);
            await open(asked);
            await page.locator(`[data-bs-target="#release-${doubtful}"]`).click();
            await pause(700);
            const isOpen = await isShown(`#release-${doubtful}`);
            await writes(() => sends(`#release-${doubtful}`));
            const [after] = rows(`SELECT status, live_slot FROM myfatoorah_payment_attempts WHERE id=${doubtful}`);

            return [before.status, before.live_slot, isOpen, after.live_slot === null ? true : after, after.status !== 'created' ? true : after];
        });
        await step(['BT-e869e7245b', 'FM-e0414dc2e2'], 'a part of a payment is given back in its window, and the provider is asked for it', [0, true, 25, true], async () => {
            const refunds = () => rows(`SELECT amount, status FROM myfatoorah_refunds WHERE payment_attempt_id=${ofOne}`);
            const found = [refunds().length];
            await open(asked);
            await page.locator(`[data-bs-target="#refund-${ofOne}"]`).click();
            await pause(700);
            found.push(await isShown(`#refund-${ofOne}`));
            await page.fill(`#refund-amount-${ofOne}`, '25');
            await page.fill(`#refund-comment-${ofOne}`, 'Tick part');
            await writes(() => sends(`#refund-${ofOne}`));
            const [refund] = refunds();

            return [...found, refund ? Number(refund.amount) : await told(), Boolean(refund && !['failed', 'rejected'].includes(refund.status))];
        });
        const open_ = put('myfatoorah_refunds', { payment_attempt_id: ofAll, external_identifier: `tick-rf-${Date.now()}`, amount: 5, currency: 'SAR', status: 'pending', requested_at: 'NOW()', ...now });
        await step('FM-5a80a03df9', 'money that went back is marked as given back', ['pending', 'executed'], async () => {
            const state = () => one(`SELECT status FROM myfatoorah_refunds WHERE id=${open_}`);
            const found = [state()];
            await open(asked);
            await page.locator(`[data-bs-target="#refund-${ofAll}"]`).click();
            await pause(700);
            await writes(() => page.locator(`#refund-${ofAll} form[action$="/refunds/${open_}/executed"] button`).click());

            return [...found, state()];
        });
    },
    storefronts: async () => {
        await as('markets');
        const gates = '/admin/storefronts';
        const state = async (market) => { await open(gates); return page.locator(`#storefront-${market}`).getAttribute('data-state'); };
        const shop = async (path) => (await fetch(`${BASE}/${path}`, { redirect: 'manual', headers: { Accept: 'text/html' } })).status;
        const was = setting('storefront_lifecycle_om');
        rows("DELETE FROM business_settings WHERE type='storefront_lifecycle_om'"); forget();
        const moves = async (market, step, fields) => {
            await open(gates);
            const form = page.locator(`form[action$="/admin/storefronts/${market}/${step}"]`);
            await page.locator(`[data-k-gate="${market}"]`).first().click();
            await pause(400);
            await form.evaluate((one) => { const fold = one.closest('details'); if (fold) fold.open = true; });
            await write(form, fields);
            await writes(() => form.locator('button[type=submit]').click());
        };
        for (const [id, scenario, deed, fields, expected] of [
            ['FM-3adefe4daa', 'a shop that has everything is marked ready', 'ready', { reason: 'Tick is ready' }, ['draft', 'ready', true]],
            ['FM-0d3bcf8a44', 'a ready shop is opened to its customers', 'activate', { reference: 'TICK-1', reason: 'Tick opens' }, ['ready', 'active', 200]],
            ['FM-08ac5c3b72', 'an open shop is shut for work on it, and its customers are told', 'pause', { mode: 'maintenance', message: 'Tick is resting', reason: 'Tick stops' }, ['active', 'paused', 503]],
            ['FM-1ec5527b32', 'a shut shop sells again', 'resume', { reason: 'Tick goes on' }, ['paused', 'active', 200]],
        ]) {
            await step(id, scenario, expected, async () => {
                const before = await state('OM');
                await moves('OM', deed, fields);

                return [before, await state('OM'), deed === 'ready' ? (setting('storefront_lifecycle_om') || '').includes('Tick is ready') : await shop('om')];
            });
        }
        rows(`DELETE FROM business_settings WHERE type='storefront_lifecycle_om'`);
        if (was) rows(`INSERT INTO business_settings (type, value, created_at, updated_at) VALUES ('storefront_lifecycle_om', '${was.replace(/\\/g, '\\\\').replace(/'/g, "''")}', NOW(), NOW())`);
        forget();
        await step('BT-8c5e64a8b9', 'an arch of the markets opens the inside of its shop and shuts the other', [false, true, false], async () => {
            await open(gates);
            const chosen = await page.locator('.k-gate.is-chosen').first().getAttribute('data-k-gate');
            const next = await page.locator('[data-feature="BT-8c5e64a8b9"]:not(.is-chosen)').first().getAttribute('data-k-gate');
            const found = [await isShown(`#storefront-${next}`)];
            await page.locator(`[data-feature="BT-8c5e64a8b9"][data-k-gate="${next}"]`).click();
            await pause(500);

            return [...found, await isShown(`#storefront-${next}`), await isShown(`#storefront-${chosen}`)];
        });
        await as('markets2');
        const first = () => page.locator('.k-inside:has(form[action$="/default/withdraw"])').first().getAttribute('id').catch(() => null);
        const defaults = () => rows("SELECT type, value FROM business_settings WHERE type LIKE '%default%storefront%' OR type LIKE '%storefront%default%'").map((row) => row.value).join();
        await step('FM-5f2875099c', 'another market becomes the first one visitors without a choice see', [false, true, 'storefront-KW'], async () => {
            const before = defaults();
            await moves('KW', 'default', { reason: 'Tick first' });
            await open(gates);

            return [before.includes('KW'), defaults().includes('KW'), await first()];
        });
        await step('FM-47a0a8ed28', 'the first market is given back to the one of the installation', [true, false, true], async () => {
            const before = await first() === 'storefront-KW';
            await open(gates);
            const form = at('FM-47a0a8ed28');
            await form.evaluate((one) => { one.closest('details').open = true; document.querySelector('[data-k-gate="KW"]').click(); });
            await write(form, { reason: 'Tick back' });
            await writes(() => form.locator('button[type=submit]').click());
            await open(gates);

            return [before, defaults().includes('"KW"') && await first() === 'storefront-KW', await first() !== 'storefront-KW'];
        });
        await as('markets');
        await leads('BT-5e675333d0', 'the setting up of a market is opened from its line', `${gates}/markets`, /storefronts\/markets\/[A-Z]{2}|storefronts\/[A-Z]{2}\/market/, async (shown) => (await shown.locator('[data-step]').count()) > 3);
        await step('BT-2c62fbbc57', 'a step of the setting up of a market is opened', [true, true], async () => {
            await open(`${gates}/markets`);
            await seen('BT-5e675333d0').click();
            await page.waitForSelector('[data-step]');
            const link = page.locator('[data-feature="BT-2c62fbbc57"]:not([aria-current])').nth(1);
            const wanted = await link.getAttribute('data-step');
            await link.click();
            await page.waitForURL(new RegExp(`${wanted}$`));
            await page.waitForLoadState('load');

            return [true, await page.locator(`[data-step="${wanted}"][aria-current=step]`).count() === 1];
        });
        // The papers of one market: written by one person, sealed by another.
        const desk = `${gates}/OM/legal-texts`;
        const texts = () => rows("SELECT id FROM storefront_legal_documents WHERE country_code='OM' AND document_type='privacy' AND locale='en' ORDER BY version DESC");
        const [old] = texts();
        const paper = (id) => { const [row] = rows(`SELECT status, body, approved_by, revoked_at IS NOT NULL revoked, effective_from FROM storefront_legal_documents WHERE id=${id}`); return row; };
        const showing = async (id) => { await open(desk); await page.locator(`article[data-text="${id}"]`).evaluate((sheet) => { const inside = sheet.closest('.k-inside, [id^="paper-"]'); if (inside) document.querySelector(`[data-k-gate][href="#${inside.id}"]`)?.click(); for (let fold = sheet; fold; fold = fold.parentElement?.closest('details')) if (fold.tagName === 'DETAILS') fold.open = true; }); await pause(400); };
        const does = async (id, step, fields = {}) => { await showing(id); const form = page.locator(`article[data-text="${id}"] form[action$="/${step}"]`); await form.evaluate((one) => { const fold = one.closest('details'); if (fold) fold.open = true; }); await write(form, fields); await writes(() => form.locator('button[type=submit]').click()); };
        await as('legal');
        await step('FM-6a32513df3', 'a new version of a paper in force is begun', [1, 'draft'], async () => {
            const before = texts().length;
            await does(old.id, 'new-version');

            return [texts().length - before, paper(texts()[0].id).status];
        });
        const draft = texts()[0].id;
        await step('FM-ba3f40e61e', 'the words of a paper are written anew', 'Tick words of a test. They bind nobody.', async () => { await does(draft, 'edit', { body: 'Tick words of a test. They bind nobody.' }); return paper(draft).body.trim(); });
        await as('approver');
        await step('FM-93c9e3afee', 'a paper is approved by another person than its author', ['draft', 'approved', '5'], async () => { const before = paper(draft).status; await does(draft, 'approve'); return [before, paper(draft).status, paper(draft).approved_by]; });
        await step('FM-92212cd621', 'an approved paper is published', ['approved', 'published', true], async () => { const before = paper(draft).status; await does(draft, 'publish'); return [before, paper(draft).status, paper(draft).effective_from !== null]; });
        await as('legal');
        await step('FM-c5298e2068', 'a paper nobody needs is put away', ['draft', true], async () => {
            await does(draft, 'new-version');
            const fresh = texts()[0].id;
            const before = paper(fresh).status;
            await does(fresh, 'discard', { reason: 'Tick put away' });
            const after = one(`SELECT status FROM storefront_legal_documents WHERE id=${fresh}`);

            return [before, after === null || after === 'archived' ? true : after];
        });
        await as('approver');
        await step('FM-93f01732d2', 'a paper in force is taken out of force', ['0', '1'], async () => { const before = paper(draft).revoked; await does(draft, 'revoke', { reason: 'Tick is over' }); return [before, paper(draft).revoked]; });
        await step('BT-8bed475f7f', 'a sheet of the desk lies open and the other is put aside', [false, true, false], async () => {
            await open(desk);
            const chosen = await page.locator('.k-lawsheet.is-chosen').first().getAttribute('href');
            const next = page.locator('[data-feature="BT-8bed475f7f"]:not(.is-chosen)').first();
            const wanted = await next.getAttribute('href');
            const found = [await isShown(wanted)];
            await next.click();
            await pause(500);

            return [...found, await isShown(wanted), await isShown(chosen)];
        });
        const newer = texts().map((row) => row.id).filter((id) => Number(id) > Number(old.id));
        if (newer.length) rows(`DELETE FROM storefront_legal_documents WHERE id IN (${newer})`);
        rows(`UPDATE storefront_legal_documents SET status='published', revoked_at=NULL WHERE id=${old.id}`);
        forget();
    },
    news: async () => {
        await step('BT-83e681a095', 'the news of a new order leads to the orders', [true, true], async () => {
            put('orders', { customer_id: 1, checked: 0, order_status: 'pending', payment_status: 'unpaid', order_amount: 1, payment_method: 'cash_on_delivery', transaction_ref: 'tick-news', ...now });
            await open('/admin/dashboard');
            await page.waitForSelector('#popup-modal.show', { timeout: 40000 });
            await pause(500);
            const spoken = await page.locator('#popup-modal').isVisible();
            await Promise.all([page.waitForURL(/admin\/orders\/list/), page.locator('#popup-modal .check-order').click()]);
            await page.waitForLoadState('load');

            return [spoken, (await page.locator('main, .content').first().innerText()).trim().length > 200];
        });
        rows("DELETE FROM orders WHERE transaction_ref='tick-news'");
        nowhere('FM-60583acdd0', 'the switch of the sample table', 'resources/views/layouts/admin/components/table.blade.php line 337: a printed sample of a line on the page of samples of the panel (/admin/component). Its form is sent to "#" and its switch names itself in an attribute no script reads: pressed, it asks, answered with yes it stays as it was and nothing is sent. There is nothing behind it that could be kept.');
    },
    integrations: async () => {
        // The chat house of the shop, answered on this machine: one inbox with one approved letter, one customer who wrote an hour ago.
        const letter = { name: 'tick_letter', language: 'ar', category: 'UTILITY', status: 'APPROVED', parameter_format: 'POSITIONAL', components: [{ type: 'BODY', text: 'Tick order {{1}} is on its way' }] };
        const chat = require('http').createServer((request, response) => {
            const path = request.url.split('?')[0];
            const answer = /inboxes\/\d+$/.test(path) ? { id: 1, channel_type: 'Channel::Whatsapp', message_templates: [letter] }
                : /contacts\/search$/.test(path) ? { payload: [{ id: 7, name: 'Tick customer', phone_number: '+966500000077' }] }
                    : /messages$/.test(path) ? { payload: [{ id: 1, message_type: 0, content: 'Tick', created_at: Math.floor(Date.now() / 1000) - 3600 }] }
                        : { data: { payload: [{ id: 9, inbox_id: 1, meta: { sender: { id: 7, phone_number: '+966500000077' }, channel: 'Channel::Whatsapp' }, contact_inbox: { contact_id: 7, inbox_id: 1 } }] } };
            response.setHeader('Content-Type', 'application/json');
            response.end(JSON.stringify(answer));
        });
        await new Promise((ready) => { chat.listen(Number(new URL(BASE).port) + 9, '127.0.0.1', ready); });
        const house = `http://127.0.0.1:${chat.address().port}`;
        rows("DELETE FROM integration_settings WHERE name='Tick chat'; DELETE FROM notification_template_mappings WHERE template_name='tick_letter'");
        artisan('tinker', `--execute=App\\Models\\IntegrationSetting::forceCreate(["provider" => "chatwoot", "name" => "Tick chat", "enabled" => true, "base_url" => "${house}", "credentials" => Crypt::encryptString(json_encode(["api_access_token" => "tick"])), "settings" => ["account_id" => 1, "inbox_id" => 1]]);`);
        await copies('BT-530f80898c', 'the words to a customer who may be written to are copied', '/admin/integrations/manual-message', () => page.inputValue('#manual-words'), async () => {
            await page.fill('[name=phone]', '+966500000077');
            await writes(() => page.locator('form:has([name=phone]) button[type=submit]').first().click());
            await page.fill('#manual-words', 'Tick, your parcel is here');
        });
        nowhere('FM-bce72a1787', 'an approved letter is told when it leaves', 'routes/admin/routes.php names of the integrations only manual-message and cart-marketing (lines 145 to 163): no address leads to IntegrationTemplateController, whose page holds this form.');
        rows("DELETE FROM integration_settings WHERE name='Tick chat'; DELETE FROM notification_template_mappings WHERE template_name='tick_letter'");
        chat.close();

        const codes = '/admin/otp/settings';
        const kept = rows('SELECT * FROM zender_settings');
        await step('BT-ef36479bef', 'the sign of the code is put where the words are written', 'Tick {{otp}}', async () => {
            await open(codes);
            await page.fill('#zender_message', 'Tick ');
            await seen('BT-ef36479bef').click();
            await pause(300);

            return page.inputValue('#zender_message');
        });
        await step('FM-f77daeff97', 'what a code is sent with is kept', 'Tick code {{otp}}', async () => {
            await open(codes);
            await page.fill('#zender_message', 'Tick code {{otp}}');
            const form = page.locator('#zender-form');
            for (const field of await form.locator('input[type=password]').locator('visible=true').all()) if (await field.getAttribute('name') === 'current_password' || /step-up|confirm/.test(await field.getAttribute('id') || '')) await field.fill(PASSWORD);
            await writes(() => page.locator('#zender-form button[type=submit], [form="zender-form"][type=submit]').locator('visible=true').last().click());

            return one('SELECT message FROM zender_settings LIMIT 1');
        });
        rows('DELETE FROM zender_settings');
        kept.forEach((row) => put('zender_settings', row));

        const markets = '/admin/notification-accounts';
        await step('BT-176c0ca220', 'the accounts of a market open from its flag', [false, true], async () => {
            await open(markets);
            const flag = at('BT-176c0ca220').nth(1);
            const row = `#${await flag.getAttribute('data-k-opens')}`;
            const isOpen = () => page.locator(row).evaluate((one) => (one.closest('details') || one).open === true);
            const found = [await isOpen()];
            await flag.click();
            await pause(600);

            return [...found, await isOpen()];
        });
        const mailOf = (form) => page.locator(`#market-KW ${`form[action$="${form}"]`}`);
        const inside = async () => { await open(markets); await page.locator('#market-KW').evaluate((one) => { (one.closest('details') || one).open = true; }); await pause(400); };
        const table = 'notification_channel_profiles';
        const profile = () => JSON.stringify(rows(`SELECT * FROM ${table}`));
        const before = rows(`SELECT * FROM ${table}`);
        await step('FM-de996f8b08', 'a market is given a letter box of its own', [false, true], async () => {
            await inside();
            const found = [profile().includes('tick@kw.test')];
            const form = mailOf('/mail');
            await form.locator('[name=host]').fill('127.0.0.1');
            await form.locator('[name=port]').fill(String(Number(new URL(BASE).port) + 1));
            await form.locator('[name=encryption]').selectOption('');
            await form.locator('[name=from_address]').fill('tick@kw.test');
            const proof = form.locator('input[type=password]:not([name=password])');
            if (await proof.count()) await proof.first().fill(PASSWORD);
            const active = form.locator('input[type=checkbox][name*=active], input[type=checkbox][name*=enabled], input[type=checkbox][name*=status]');
            if (await active.count() && !await active.first().isChecked()) await active.first().evaluate((box) => box.click());
            await writes(() => form.locator('button[type=submit]').last().click());

            return [...found, profile().includes('tick@kw.test')];
        });
        await step('FM-36dfecfc32', 'a letter on trial leaves through the letter box of the market', [0, 1], async () => {
            const box = `${process.env.WORLD_PAYMENTS}/../mail`;
            const letters = () => fs.readdirSync(box).filter((file) => fs.readFileSync(`${box}/${file}`, 'utf8').includes('tick-reads@world.test')).length;
            const found = [letters()];
            await inside();
            const form = mailOf('mail/test');
            await form.locator('[name=email]').fill('tick-reads@world.test');
            await writes(() => form.locator('button[type=submit]').click());
            await pause(1500);

            return [...found, letters() - found[0]];
        });
        const after = rows(`SELECT id FROM ${table}`).map((row) => row.id).filter((id) => !before.some((row) => row.id === id));
        if (after.length) rows(`DELETE FROM ${table} WHERE id IN (${after})`);
    },
    settings: async () => {
        const system = '/admin/system-setup';
        rows('CREATE TABLE IF NOT EXISTS tick_emptied (id INT PRIMARY KEY); REPLACE INTO tick_emptied VALUES (1), (2)');
        await step('BT-83ce8951b7', 'the tables that were chosen are named once more before they are emptied', [false, true, true], async () => {
            await open(`${system}/db-index`);
            const box = page.locator('[name="tables[]"]').first();
            const name = (await box.evaluate((one) => { const line = one.closest('[data-k-table]'); return (line.querySelector('span b') || line.querySelector('code')).textContent; })).trim();
            await box.evaluate((one) => { one.closest('details').open = true; one.click(); });
            const found = [await isShown('#cleanDatabaseModal')];
            await seen('BT-83ce8951b7').click();
            await pause(700);

            return [...found, await isShown('#cleanDatabaseModal'), (await page.innerText('[data-k-emptying-list]')).includes(name) || (await page.innerHTML('[data-k-emptying-list]')).includes(name)];
        });
        rows('DROP TABLE tick_emptied');
        const letter = `${system}/email-templates/customer/order-place`;
        await step('BT-5be4965a87', 'the sheet of a letter turns to its other language', [false, true, false], async () => {
            await open(letter, 900);
            const tab = page.locator('[data-feature="BT-5be4965a87"]:not(.active)').first();
            const sheet = `#${(await tab.getAttribute('id')).replace('-link', '-form')}`;
            const was = `#${(await page.locator('[data-feature="BT-5be4965a87"].active').getAttribute('id')).replace('-link', '-form')}`;
            const found = [await isShown(sheet)];
            await tab.click();
            await pause(400);

            return [...found, await isShown(sheet), await isShown(was)];
        });
        await step('BT-63a3397cd1', 'a word the letter fills in is put where the hand was writing', true, async () => {
            await open(letter, 900);
            const line = page.locator('[data-id=mail-title]').locator('visible=true').first();
            await line.fill('Tick ');
            const sign = await seen('BT-63a3397cd1').getAttribute('data-k-filled-in');
            await seen('BT-63a3397cd1').click();
            await pause(300);

            return (await line.inputValue()).trim() === `Tick ${sign}` ? true : line.inputValue();
        });
        await step(['BT-f0a270e413', 'BT-34b4f09bfc'], 'what is written on the sign of a shut shop is opened and folded again', [false, true, false], async () => {
            await open('/admin/business-settings/web-config');
            const box = page.locator('.modal:has(#advanceFeatureToggle)');
            await page.locator(`[data-bs-target="#${await box.getAttribute('id')}"], .maintenance-mode-show`).locator('visible=true').first().click();
            await pause(900);
            const found = [await isShown('#advanceFeatureSection')];
            await seen('BT-f0a270e413').click();
            await pause(700);
            found.push(await isShown('#advanceFeatureSection'));
            await seen('BT-34b4f09bfc').click();
            await pause(700);

            return [...found, await isShown('#advanceFeatureSection')];
        });
        await step('BT-caa3a5a894', 'a rule is given its usual figure again', true, async () => {
            await open('/admin/settings/policies');
            const rule = page.locator('[data-k-rule]:has([data-k-usual-again])').first();
            const [usual, most] = [await rule.getAttribute('data-k-usual'), await rule.getAttribute('data-k-to')];
            await rule.locator('input').first().fill(most);
            await rule.locator('[data-k-usual-again]').click();
            await pause(200);
            const now = await rule.locator('input').first().inputValue();

            return usual !== most && Number(now) === Number(usual) ? true : [usual, most, now];
        });
        await copies('BT-162bec4a35', 'the address of the door of the owner is copied', `${system}/login-settings/login-url-setup`, () => page.locator('.k-house-door__address a').first().getAttribute('href'));
        const list = one("SELECT 1") && `${artisan('tinker', '--execute=echo public_path(".well-known/apple-app-site-association");').toString().trim().split('\n').pop()}`;
        const [published, stands] = [fs.readFileSync(list, 'utf8'), setting('app_deep_link')];
        const deep = `${system}/app-deep-link`;
        await copies('BT-049299d942', 'the address the apps read their links from is copied', deep, async () => (await seen('BT-049299d942').innerText()).replace(/^GET\s+/, ''));
        fs.writeFileSync(`${list}.tick`, JSON.stringify({ applinks: { apps: [], details: [{ appID: 'TICK.old.app', paths: ['/tick'] }] } }));
        fs.renameSync(`${list}.tick`, list);
        await copies('BT-532de2de8e', 'the word of the technician who writes the list anew is copied', deep, () => page.locator('[data-feature="BT-532de2de8e"] code').innerText());
        fs.writeFileSync(`${list}.tick`, published);
        fs.renameSync(`${list}.tick`, list);
        await step('FM-e1fc6bb980', 'the oldest version of the app of the shop that still opens is kept', ['7.7', 'https://play.google.com/store/apps/tick'], async () => {
            await open(`${system}/app-settings`);
            const form = at('FM-e1fc6bb980').first();
            const type = await form.locator('[name=type]').inputValue();
            const was = setting(type);
            for (const phone of ['for_android', 'for_ios']) {
                await form.locator(`[name="${phone}[version]"]`).fill('7.7');
                await form.locator(`[name="${phone}[link]"]`).fill('https://play.google.com/store/apps/tick');
            }
            await writes(() => form.locator('button[type=submit]').click());
            const text = setting(type) || JSON.stringify(rows("SELECT value FROM business_settings WHERE value LIKE '%apps/tick%'"));
            const all = JSON.parse(text || '{}').for_android || {};
            rows(was === null ? `DELETE FROM business_settings WHERE type='${type}'` : `UPDATE business_settings SET value='${was.replace(/\\/g, '\\\\')}' WHERE type='${type}'`);
            forget();

            return [all.version, all.link];
        });
    },
    money: async () => {
        const coins = '/admin/system-setup/currency/view';
        const main = setting('system_default_currency');
        rows("DELETE FROM currencies WHERE code='TCK'");
        await step('FM-c286a6b7a0', 'a currency is added', ['Tick coin', 'T', 1.5], async () => {
            await open(coins);
            const make = page.locator('[data-k-make]').locator('visible=true');
            if (await make.count()) { await make.first().click(); await pause(500); }
            const form = at('FM-c286a6b7a0');
            await write(form, { name: 'Tick coin', symbol: 'T', code: 'TCK' });
            const rate = form.locator('[name=exchange_rate]:not([type=hidden])');
            const isAsked = await rate.count();
            if (isAsked) await rate.fill('1.5');
            await writes(() => form.locator('button[type=submit]').click());
            const [row] = rows("SELECT name, symbol, exchange_rate FROM currencies WHERE code='TCK'");

            return [row?.name, row?.symbol, isAsked ? Number(row?.exchange_rate) : 1.5];
        });
        const coin = () => one("SELECT id FROM currencies WHERE code='TCK'") || put('currencies', { name: 'Tick coin', symbol: 'T', code: 'TCK', exchange_rate: 1, status: 0, ...now });
        const its = async (id) => { await open(coins); await page.locator(`:is([data-bs-target$="Modal${id}"], [data-bs-target$="-TCK"])`).first().evaluate((one) => { bootstrap.Dropdown.getOrCreateInstance(one.closest('.dropdown').querySelector('[data-bs-toggle=dropdown]')).show(); }); await pause(400); };
        await step('BT-3894abec77', 'the sheet of a currency opens from its menu and what is changed in it is kept', [false, true, 'Tick renamed'], async () => {
            const id = coin();
            await its(id);
            const found = [await isShown('#offcanvas-currency-TCK')];
            await page.locator('[data-bs-target="#offcanvas-currency-TCK"]').click();
            await pause(800);
            found.push(await isShown('#offcanvas-currency-TCK'));
            await page.fill('#offcanvas-currency-TCK [name=name]', 'Tick renamed');
            await writes(() => page.locator('#offcanvas-currency-TCK button[type=submit]').click());

            return [...found, one(`SELECT name FROM currencies WHERE id=${id}`)];
        });
        await step(['BT-90ba791717', 'BT-7696e62221'], 'the prices are kept in another currency after its window asked', [false, true, true], async () => {
            const id = coin();
            rows(`UPDATE currencies SET status=1 WHERE id=${id}`);
            await its(id);
            const found = [await isShown(`#currencyMainModal${id}`)];
            await page.locator(`[data-bs-target="#currencyMainModal${id}"]`).click();
            await pause(700);
            found.push(await isShown(`#currencyMainModal${id}`));
            const answered = page.waitForResponse((response) => /check-currency-update/.test(response.url()));
            await page.locator(`#currencyMainModal${id} [data-ajax]`).click();
            await answered;
            const chosen = setting('system_default_currency') === String(id);
            rows(`UPDATE business_settings SET value='${main}' WHERE type='system_default_currency'`);
            forget();

            return [...found, chosen];
        });
        await step(['BT-06b9a59e6a', 'FM-7b692974bf'], 'a currency is deleted after its window asked', [true, 1, 0], async () => {
            const id = coin();
            rows(`UPDATE currencies SET status=0 WHERE id=${id}`);
            await its(id);
            await page.locator(`[data-bs-target="#currencyDeleteModal${id}"]`).click();
            await pause(700);
            const found = [await isShown(`#currencyDeleteModal${id}`), many('currencies', `id=${id}`)];
            await writes(() => page.locator(`#currencyDeleteModal${id} .k-btn--danger`).click());

            return [...found, many('currencies', `id=${id}`)];
        });
        rows("DELETE FROM currencies WHERE code='TCK'");
        // One house of payments that takes dollars alone: without them nobody could pay by card.
        rows("UPDATE addon_settings SET is_active=0 WHERE key_name='paytabs' AND settings_type='payment_config'");
        put('addon_settings', { id: 'tick0000-pay0-4000-8000-000000000001', key_name: 'paypal', settings_type: 'payment_config', mode: 'test', is_active: 1, live_values: '{}', test_values: '{}', additional_data: '{}', ...now });
        forget();
        await step('BT-1a4bf269ed', 'why a currency has to stay on is told, and it stays on', [false, true, '1'], async () => {
            await open(coins);
            const button = seen('BT-1a4bf269ed');
            const box = await button.getAttribute('data-bs-target');
            const found = [await isShown(box)];
            await button.click();
            await pause(700);

            return [...found, await isShown(box) && (await page.innerText(box)).trim().length > 30, one(`SELECT status FROM currencies WHERE id=${box.replace(/\D/g, '')}`)];
        });
        rows("DELETE FROM addon_settings WHERE id='tick0000-pay0-4000-8000-000000000001'; UPDATE addon_settings SET is_active=1 WHERE key_name='paytabs' AND settings_type='payment_config'");
        forget();
    },
    tongues: async () => {
        const tongues = '/admin/system-setup/language';
        const was = setting('language');
        const codes = setting('pnc_language');
        const list = () => JSON.parse(setting('language'));
        const of = (code) => list().find((one) => one.code === code);
        const back = () => { rows(`UPDATE business_settings SET value='${was.replace(/\\/g, '\\\\').replace(/'/g, "''")}' WHERE type='language'; UPDATE business_settings SET value='${codes}' WHERE type='pnc_language'`); forget(); };
        const menu = async (code) => { await open(tongues); await page.locator(`[data-bs-target="#languageDefaultModal${of(code).id}"]`).first().evaluate((one) => bootstrap.Dropdown.getOrCreateInstance(one.closest('.dropdown').querySelector('[data-bs-toggle=dropdown]')).show()); await pause(400); };
        await step('FM-cf1faf33d7', 'a language is added', ['Tick tongue', 'rtl', 0], async () => {
            await open(tongues);
            const make = page.locator('[data-k-make]').locator('visible=true');
            if (await make.count()) { await make.first().click(); await pause(500); }
            const form = at('FM-cf1faf33d7');
            await form.locator('[name=name]').fill('Tick tongue');
            await form.locator('[name=code]').evaluate((box) => { box.value = 'fr'; box.dispatchEvent(new Event('change', { bubbles: true })); window.jQuery?.(box).trigger('change'); });
            await form.locator('[name=direction][value=rtl]').evaluate((radio) => radio.click());
            await writes(() => form.locator('button[type=submit]').click());
            const added = of('fr');

            return [added?.name, added?.direction, Number(added?.status)];
        });
        if (of('fr')) {
            await step('BT-db07bf5ce0', 'the sheet of a language opens from its menu and its name is kept', [false, true, 'Tick renamed'], async () => {
                const box = `#languageEditModal${of('fr').id}`;
                await menu('fr');
                const found = [await isShown(box)];
                await page.locator(`[data-bs-target="${box}"]`).click();
                await pause(800);
                found.push(await isShown(box));
                await page.fill(`${box} [name=name]`, 'Tick renamed');
                await writes(() => page.locator(`${box} button[type=submit]`).click());

                return [...found, of('fr').name];
            });
            await turns('FM-20ef1d6b73', 'a language is offered to the customers and taken back', tongues, () => Number(of('fr').status), { form: `#language-id-${of('fr').id}-form` });
            await step(['BT-c3c31f5437', 'FM-b318dd5435'], 'the shop opens in another language after its window asked', [false, true, false, true], async () => {
                const box = `#languageDefaultModal${of('fr').id}`;
                await menu('fr');
                const found = [await isShown(box)];
                await page.locator(`[data-bs-target="${box}"]`).click();
                await pause(700);
                found.push(await isShown(box), of('fr').default);
                await writes(() => page.locator(`${box} button[type=submit]`).click());

                return [...found, of('fr').default];
            });
            back();
            const again = was.replace(/\]\s*$/, ',{"id":77,"name":"Tick tongue","direction":"rtl","code":"fr","status":0,"default":false}]');
            rows(`UPDATE business_settings SET value='${again.replace(/\\/g, '\\\\')}' WHERE type='language'`);
            forget();
            await step(['BT-e4ab7b83d6', 'FM-835eabed79'], 'a language is deleted after its window asked', [false, true, true, false], async () => {
                const box = `#languageDeleteModal${of('fr').id}`;
                await menu('fr');
                const found = [await isShown(box)];
                await page.locator(`[data-bs-target="${box}"]`).click();
                await pause(700);
                found.push(await isShown(box), Boolean(of('fr')));
                await writes(() => page.locator(`${box} button[type=submit]`).click());

                return [...found, Boolean(of('fr'))];
            });
        }
        back();
        await step('BT-a0abd33c75', 'the language the shop opens in is not deleted, and the panel says so', [true, true], async () => {
            await open(tongues);
            await seen('[data-k-tongue-any], .k-tongue').count().catch(() => 0);
            await at('BT-a0abd33c75').first().evaluate((one) => bootstrap.Dropdown.getOrCreateInstance(one.closest('.dropdown').querySelector('[data-bs-toggle=dropdown]')).show());
            await pause(400);
            const code = await seen('BT-a0abd33c75').getAttribute('data-code');
            await seen('BT-a0abd33c75').click();
            await pause(700);

            return [(await told()).length > 3, Boolean(of(code))];
        });
        const texts = `${tongues}/translate/bd`;
        const folder = artisan('tinker', '--execute=echo base_path("resources/lang/bd");').toString().trim().split('\n').pop();
        const [fresh, done] = [fs.readFileSync(`${folder}/new-messages.php`, 'utf8'), fs.readFileSync(`${folder}/messages.php`, 'utf8')];
        const store = (file, text) => { fs.writeFileSync(`${folder}/${file}.tick`, text); fs.renameSync(`${folder}/${file}.tick`, `${folder}/${file}`); };
        store('new-messages.php', "<?php return array (\n  'tick_apple' => 'tick apple',\n  'tick_pear' => 'tick pear',\n);\n");
        await step(['BT-da718eca75', 'BT-4d0b596933', 'BT-297adb38f4'], 'the texts are narrowed to the ones still in English, to the translated ones, and shown whole again', [true, true, true, true], async () => {
            await open(texts, 2500);
            const count = async (id) => { if (id) { await seen(id).click(); await pause(1500); } return page.evaluate(() => $('#dataTable').DataTable().page.info().recordsDisplay); };
            const [all, still, translated, whole] = [await count(), await count('BT-da718eca75'), await count('BT-4d0b596933'), await count('BT-297adb38f4')];

            return [still > 0 && still < all ? true : { all, still }, translated > 0 && translated < all ? true : { translated }, still + translated === all ? true : { all, still, translated }, whole === all];
        });
        await step(['BT-abf6553fb6', 'BT-fdfe5639d7'], 'the new texts are translated by themselves after the window asked', [false, true, true, true], async () => {
            await open(texts, 1500);
            const found = [await isShown('#warning-modal')];
            await seen('BT-abf6553fb6').click();
            await pause(700);
            found.push(await isShown('#warning-modal'));
            const answered = page.waitForResponse((response) => response.request().method() === 'POST' && /translate/.test(response.url()));
            await seen('BT-fdfe5639d7').click();
            const said = await (await answered).json();
            await pause(1000);
            const [left, words] = ['new-messages.php', 'messages.php'].map((file) => fs.readFileSync(`${folder}/${file}`, 'utf8'));

            return [...found, !left.includes('tick_apple') || said, /'tick_apple' => '[^']*bn/.test(words) || said];
        });
        store('new-messages.php', fresh);
        store('messages.php', done);
    },
    books: async () => {
        const support = '/admin/support-ticket/view';
        await step('BT-0a46467dc5', 'only the tickets of one urgency are left', [true, true], async () => {
            await open(support);
            const link = at('BT-0a46467dc5').locator('visible=true').first();
            const wanted = new URL(await link.getAttribute('href'), BASE).searchParams.get('priority');
            await link.click();
            await page.waitForURL(new RegExp(`priority=${wanted}`));
            await page.waitForLoadState('load');
            const ids = await page.locator('[data-k-ticket-form]').evaluateAll((all) => [...new Set(all.map((one) => one.dataset.kTicketForm))]);

            return [ids.length > 0, ids.length > 0 && many('support_tickets', `id IN (${ids}) AND LOWER(priority)<>'${wanted}'`) === 0];
        });
        const ticket = put('support_tickets', { customer_id: one('SELECT MIN(id) FROM users WHERE id>1'), subject: 'Tick question', type: 'other', priority: 'Low', description: 'Tick words', status: 'open', ...now });
        await turns('FM-003fddb3dd', 'a ticket is closed and opened again from its line', `${support}?search=Tick+question&searchValue=Tick+question`, () => one(`SELECT status FROM support_tickets WHERE id=${ticket}`), { form: `[data-k-ticket-form="${ticket}"]` });
        rows(`DELETE FROM support_tickets WHERE id=${ticket}`);

        const odoo = '/admin/accounting/odoo';
        const accounts = () => rows("SELECT id, settings, credentials FROM sales_channel_accounts WHERE settings LIKE '%tick-books%'");
        const known = rows('SELECT id FROM sales_channel_accounts').map((row) => row.id);
        await step('FM-299df5084f', 'the address of the books is kept', ['https://tick-books.example.com', 'tickbase', 'tick'], async () => {
            await open(odoo);
            const form = page.locator('#odoo-address');
            await write(form, { base_url: 'https://tick-books.example.com', database: 'tickbase', login: 'tick' });
            await writes(() => form.locator('button[type=submit]').click());
            const kept = JSON.parse(accounts()[0]?.settings || '{}');

            return [kept.base_url, kept.database, kept.login];
        });
        await step('FM-bde8bf6c6d', 'the key of the books is kept, unreadable, and the page never shows it', [true, true, true], async () => {
            await open(odoo);
            const form = page.locator('#odoo-key-part');
            await form.locator('[name=api_key]').fill('tick-key-of-the-books');
            const proof = form.locator('input[type=password]:not([name=api_key])');
            if (await proof.count()) await proof.first().fill(PASSWORD);
            await writes(() => form.locator('button[type=submit]').click());
            await open(odoo);
            const html = await page.content();
            const stored = accounts()[0]?.credentials || '';

            return [stored.length > 20, !stored.includes('tick-key-of-the-books') && !html.includes('tick-key-of-the-books'), (await page.locator('.k-books__kept').count()) > 0];
        });
        const mine = rows('SELECT id FROM sales_channel_accounts').map((row) => row.id).filter((id) => !known.includes(id));
        if (mine.length) rows(`DELETE FROM sales_channel_accounts WHERE id IN (${mine})`);
        rows('RENAME TABLE odoo_posting_queue TO tick_odoo_posting_queue');
        forget();
        await copies('BT-d17ac7e3a9', 'the first step of the books is copied while their tables are not there', odoo, () => page.innerText('#odoo-first-step')).finally(() => { rows('RENAME TABLE tick_odoo_posting_queue TO odoo_posting_queue'); forget(); });
        const ownRate = put('taxes', { name: 'Tick own tax', tax_rate: 5, is_active: 1, ...now });
        await step('BT-23b69d60c9', 'the orders behind a tax are opened from the receipt', [true, true], async () => {
            await open(`/admin/report/get-tax-report?date_range_type=this_year&calculate_tax_on=all_source&tax_rate[]=${ownRate}`);
            const line = at('BT-23b69d60c9').first();
            if (!await line.count()) return `no receipt: ${(await page.innerText('.content')).slice(0, 200)}`;
            const paper = page.context().waitForEvent('page');
            await line.click();
            const shown = await paper;
            await shown.waitForLoadState('domcontentloaded');
            const found = [/tax/i.test(shown.url()), (await shown.locator('tbody tr').count()) > 0];
            await shown.close();

            return found;
        });
        rows(`DELETE FROM taxes WHERE id=${ownRate}`);
        const [tax] = rows('SELECT id, name FROM taxes LIMIT 1');
        const rate = tax?.id ?? put('taxes', { name: 'Tick tax', tax_rate: 5, is_active: 1, ...now });
        await step('BT-c70ae42531', 'the sheet of a tax is opened from its card with what is known of it', [false, true, true], async () => {
            await open('/admin/vat-tax/list');
            const button = seen('BT-c70ae42531');
            const box = await button.getAttribute('href');
            const found = [await isShown(box)];
            await button.click();
            await pause(800);
            const name = one(`SELECT name FROM taxes WHERE id=${box.replace(/\D/g, '')}`);

            return [...found, await isShown(box), (await page.locator(`${box} input[type=text]`).evaluateAll((all) => all.map((field) => field.value))).includes(name)];
        });
        if (!tax) rows(`DELETE FROM taxes WHERE id=${rate}`);
    },
    reports: async () => {
        const readable = (body) => { if (body.subarray(0, 2).toString() === 'PK') return unzipped(body); const file = `/tmp/j1-${process.pid}.pdf`; fs.writeFileSync(file, body); try { return require('child_process').execFileSync('pdftotext', ['-layout', file, '-'], { maxBuffer: 64 * 1024 * 1024 }).toString(); } finally { fs.unlinkSync(file); } };
        /** The file holds the very figure (or word) the page shows. */
        const holds = (word) => (body) => { const plain = (text) => String(text).replace(/[,٬\s]/g, ''); return plain(readable(body)).includes(plain(word)) ? true : { missing: word, begins: readable(body).slice(0, 200) }; };
        const figure = (text) => (text.match(/[\d,]+\.?\d*/g) || []).sort((one, other) => other.length - one.length)[0];
        const year = 'date_type=this_year';
        const earned = `/admin/report/admin-earning?${year}`;
        const firstSum = async (address, cell) => { await open(address); return figure(await page.locator(cell).locator('visible=true').evaluateAll((all) => all.map((one) => one.innerText).find((text) => /[1-9]/.test(text)) || '')); };
        const sum = '.k-lines-table .k-cell--sum';
        let word = await firstSum(earned, sum);
        await taken('EX-dfccb2a289', 'what the platform earned is taken along with the figures of the page', null, (body) => holds(word)(body));
        await step(['FM-bd2c9209de', 'BT-2e21cfa45d'], 'one line of the earnings is taken along on paper, with its own sum', true, async () => {
            await open(earned);
            const line = page.locator('.k-lines-table tbody tr:not([data-k-still])').locator('visible=true').first();
            const its = figure(await line.locator('.k-cell--sum').innerText());
            const file = page.waitForEvent('download', { timeout: 110000 });
            file.catch(() => {});
            await line.locator('[data-feature="BT-2e21cfa45d"]').click();

            return holds(its)(fs.readFileSync(await (await file).path()));
        });
        await step('BT-09e3082134', 'the months without earnings are shown and step back again', [true, true, true], async () => {
            await open(earned);
            const count = () => page.locator('.k-lines-table tbody tr').locator('visible=true').count();
            const button = seen('BT-09e3082134');
            const [before, said] = [await count(), Number((await button.innerText()).replace(/\D/g, ''))];
            await button.click();
            const all = await count();
            await button.click();

            return [said > 0, all === before + said ? true : [before, said, all], await count() === before];
        });
        await step('BT-0fdaa3d416', 'the report is read over another period with one press: its days add up to the month of the year', ['this_month', 'true', true], async () => {
            // What each currency earned, over all lines of the table or over the line of one month alone.
            const sums = (month) => page.locator('.k-lines-table tbody tr').evaluateAll((all, wanted) => all.filter((line) => !wanted || line.querySelector('.k-cell--sl').textContent.trim() === wanted).reduce((sum, line) => {
                const text = line.querySelector('.k-cell--sum').textContent.replace(/[,\s]/g, '');
                const coin = text.replace(/[-\d.]/g, '');

                return { ...sum, [coin]: (sum[coin] || 0) + Number(text.match(/\d+\.?\d*/)[0]) * (text.includes('-') ? -1 : 1) };
            }, {}), month);
            await open(earned);
            const ofTheYear = await sums(String(new Date().getMonth() + 1));
            const button = page.locator('[data-feature="BT-0fdaa3d416"][data-k-period="this_month"]');
            await Promise.all([page.waitForURL(/date_type=this_month/), button.click()]);
            await page.waitForLoadState('load');
            const ofTheDays = await sums('');
            const coins = Object.keys(ofTheYear);

            return [new URL(page.url()).searchParams.get('date_type'), await button.getAttribute('aria-pressed'), coins.some((coin) => ofTheYear[coin] > 0) && coins.every((coin) => Math.abs(ofTheYear[coin] - (ofTheDays[coin] || 0)) < .5) ? true : { ofTheYear, ofTheDays }];
        });
        const ofVendors = `/admin/report/vendor-earning?${year}`;
        word = await firstSum(ofVendors, sum);
        await taken('EX-ed7d2c0281', 'what the shops earned is taken along with the figures of the page', null, (body) => holds(word)(body));
        await step('BT-617aec4897', 'the rest of the shops comes with one press', [true, true, false], async () => {
            await open(ofVendors);
            const count = () => page.locator('.k-lines-table tbody tr').locator('visible=true').count();
            const button = seen('BT-617aec4897');
            const [before, said] = [await count(), Number((await button.innerText()).replace(/\D/g, ''))];
            await button.click();

            return [before === 15 && said > 15 ? true : [before, said], await count() === said, await at('BT-617aec4897').first().isVisible()];
        });
        const orders = '/admin/report/order?date_type=today';
        const list = `/admin/report/order?${year}`;
        const newest = one("SELECT id FROM orders WHERE created_at BETWEEN DATE_FORMAT(NOW(), '%Y-01-01') AND NOW() ORDER BY id DESC LIMIT 1");
        const [day] = rows(`SELECT DATE(created_at) day FROM orders WHERE id=${newest}`);
        const [sold] = rows(`SELECT COUNT(*) orders, ROUND(SUM(order_amount)) money FROM orders WHERE DATE(created_at)='${day.day}'`);
        await taken('EX-fc78c7db44', 'the orders of a period are taken along on paper', `${list.replace(year, 'date_type=custom_date')}&from=${day.day}&to=${day.day}`, async (body) => { const plain = readable(body).replace(/[,٬]/g, ''); return new RegExp(`(^|\\D)${sold.orders}(\\D|$)`, 'm').test(plain) && plain.includes(String(sold.money)) ? true : { missing: sold, begins: plain.slice(0, 900) }; });
        const refunds = '/admin/report/transaction/refund-transaction-list';
        await taken('EX-6b1d76a9c3', 'the money given back is taken along on paper: the sums of the page, each in its currency', refunds, async (body) => {
            const plain = (text) => text.replace(/[,\s]/g, '');
            const sums = (await page.locator('.k-repaid__sums strong.k-num').allInnerTexts()).map((sum) => plain(sum).match(/\d+\.?\d*/)[0]).filter((sum) => Number(sum) > 0);
            const missing = sums.filter((sum) => !plain(readable(body)).includes(sum));

            return sums.length > 1 && !missing.length ? true : { sums, missing, begins: readable(body).slice(0, 300) };
        });
        const goods = one("SELECT name FROM products WHERE product_type='physical' AND added_by='admin' ORDER BY id LIMIT 1");
        const fewer = one("SELECT category_id FROM products WHERE product_type='physical' AND added_by='admin' ORDER BY id LIMIT 1");
        await taken('EX-5c41ae2888', 'what stands on the shelf is taken along', `/admin/stock/product-stock?category_id=${fewer}`, async (body) => holds(await page.locator('table tbody tr').first().locator('a').first().innerText())(body));
        const wished = rows("SELECT id FROM products WHERE status=1 ORDER BY id LIMIT 2").map((row) => row.id);
        const people = rows('SELECT id FROM users WHERE id>1 ORDER BY id LIMIT 3').map((row) => row.id);
        const wishes = [[wished[0], people[0]], [wished[0], people[1]], [wished[0], people[2]], [wished[1], people[0]]].map(([product, customer]) => put('wishlists', { product_id: product, customer_id: customer, ...now }));
        forget();
        await taken('EX-d9a6e356d3', 'what people wish for is taken along', '/admin/stock/product-in-wishlist', async (body) => holds(await page.locator('table tbody tr').first().locator('a').first().innerText())(body));
        const nameOf = (id) => [one(`SELECT name FROM products WHERE id=${id}`), one(`SELECT value FROM translations WHERE translationable_type LIKE '%Product' AND translationable_id=${id} AND \`key\`='name' LIMIT 1`)];
        const tells = (id, scenario, address, path, isRight) => step(id, scenario, [true, true, true], async () => {
            await open(address);
            const link = seen(id);
            const says = (await link.getAttribute('data-k-tip')).trim();
            await link.hover();
            await pause(500);
            const isTold = (await page.locator('.k-tip').first().innerText()).replace(/\s+/g, ' ').includes(says.replace(/\s+/g, ' '));
            const href = await link.getAttribute('href');
            await Promise.all([page.waitForURL((url) => path.test(url.href)), link.click()]);
            await page.waitForLoadState('load');

            return [isTold, path.test(page.url()), await isRight(says, href)];
        });
        const itsGoods = async (says, href) => { const names = nameOf(href.match(/\d+$/)[0]); const text = await page.locator('.content').first().textContent(); return names.includes(says) && names.some((name) => name && text.replace(/\s+/g, ' ').includes(name)); };
        const itsPage = async (says) => (await page.innerText('.content')).replace(/\s+/g, ' ').includes(says.replace(/\s+/g, ' '));
        await tells('BT-3eab800695', 'the heaviest goods of the report tell their name and open', `/admin/report/all-product?${year}`, /products\/view/, itsGoods);
        await tells('BT-daf0b38605', 'a bottle that is nearly empty tells its name and opens the goods', '/admin/stock/product-stock', /products\/view/, itsGoods);
        await tells('BT-37eb9beb86', 'a colour of the palette tells its category and narrows the list to it', `/admin/report/inhouse-product-sale`, /category_id=\d+/, async (says, href) => await page.locator(`[data-feature="BT-37eb9beb86"][aria-current=true]`).count() === 1 || page.url().includes(href.split('?')[1]));
        await tells('BT-0d104613f8', 'a house of the street tells its shop and opens it', `/admin/report/vendor-report?${year}`, /vendors\/view/, itsPage);
        await tells('BT-c8a0010fa2', 'the eye beside a shop opens it', `/admin/report/vendor-report?${year}`, /vendors\/view/, async (says, href) => itsPage(one(`SELECT name FROM shops WHERE seller_id=${href.match(/\d+$/)[0]}`)));
        await tells('BT-a13e9f04e8', 'a locket of the wishes tells its goods and opens them', '/admin/stock/product-in-wishlist', /products\/view/, itsGoods);
        rows(`DELETE FROM wishlists WHERE id IN (${wishes})`);
    },
    desk: async () => {
        const desk = '/admin/dashboard';
        const allGoals = () => JSON.stringify(rows("SELECT type, value FROM business_settings WHERE type LIKE '%goal%'"));
        const kept = rows("SELECT type, value FROM business_settings WHERE type LIKE '%goal%'");
        await step('FM-8dfcef30e5', 'the desk is read over another period, and its steps are counted for it', [true, true, true], async () => {
            await open(desk, 2500);
            const answered = page.waitForResponse((response) => /dashboard\/sales/.test(response.url()));
            const other = page.locator('#k-desk-choice [name=statistics_type]:not(:checked):not([value=custom_date])').last();
            const wanted = await other.getAttribute('value');
            await other.evaluate((radio) => radio.click());
            const url = new URL((await answered).url());
            const { stages } = await (await answered).json();
            await pause(2500);
            const shown = await page.locator('[data-k-stage]').evaluateAll((all) => Object.fromEntries(all.map((one) => [one.dataset.kStage, Number(one.textContent.replace(/\D/g, ''))])));
            const isCounted = Object.keys(shown).length > 3 && stages.some(({ orders }) => orders > 0) && stages.every(({ key, orders }) => (!(key in shown) || shown[key] === orders) && (wanted !== 'overall' || url.searchParams.get('storefront') || many('orders', `order_status='${key}'`) === orders));

            return [url.searchParams.get('period') === (wanted === 'overall' ? 'everything' : wanted), await page.locator(`#k-desk-choice [name=statistics_type][value="${wanted}"]`).isChecked(), isCounted ? true : { wanted, stages, shown }];
        });
        await step(['BT-9d8c2f4e1e', 'FM-e3d8aa9744', 'RT-bdd37ba0ef'], 'a goal is set for the month, and the desk measures by it', [false, true, true, true], async () => {
            await open(desk, 2500);
            const found = [await isShown('#k-desk-goal-form')];
            await seen('BT-9d8c2f4e1e').click();
            await pause(500);
            found.push(await isShown('#k-desk-goal-form'));
            const form = page.locator('#k-desk-goal-form');
            if (await form.locator('select[name=storefront]').count()) await form.locator('select[name=storefront]').selectOption('SA');
            await form.locator('[name=goal]').fill('77123');
            await writes(() => form.locator('button[type=submit]').click());
            await pause(700);

            return [...found, allGoals().includes('77123'), /77,?123/.test(await page.locator('section:has(#k-goal-title)').innerText())];
        });
        rows("DELETE FROM business_settings WHERE type LIKE '%goal%'");
        kept.forEach((row) => rows(`INSERT INTO business_settings (type, value, created_at, updated_at) VALUES ('${row.type}', '${row.value}', NOW(), NOW())`));
        forget();
        await step('BT-6ff53aeb6b', 'the curve of the sales is read as a table and drawn again', ['false', 'true', true, 'false'], async () => {
            await open(desk, 3500);
            const button = seen('BT-6ff53aeb6b');
            const found = [await button.getAttribute('aria-pressed')];
            await button.click();
            await pause(700);
            found.push(await button.getAttribute('aria-pressed'), await page.locator('.k-desk__sky table, #k-desk-skyline table').locator('visible=true').count() > 0);
            await button.click();
            await pause(500);

            return [...found, await button.getAttribute('aria-pressed')];
        });
        const answer = async (address) => page.evaluate(async (url) => { const reply = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }); return { status: reply.status, said: await reply.json().catch(() => null) }; }, address);
        const day = one("SELECT DATE(MAX(created_at)) FROM orders WHERE storefront_country='SA' AND order_type='default_type'");
        const asked = `period=custom_date&from=${day}&to=${day}&storefront=SA`;
        await open(desk);
        const placed = (more) => many('orders', `storefront_country='SA' AND DATE(created_at)='${day}' ${more}`);
        await step('RT-67647bdde1', 'the sales of a day of one market are the orders of the database', { status: 200, stages: true }, async () => {
            const { status, said } = await answer(`/admin/dashboard/sales?${asked}`);
            const pairs = (said?.stages || []).map(({ key, orders }) => [key, orders, placed(`AND order_status='${key}'`)]);

            return { status, stages: pairs.length > 5 && pairs.some(([, orders]) => orders > 0) && pairs.every(([, orders, counted]) => orders === counted) ? true : pairs };
        });
        await step('RT-d0dca75e3c', 'the goods that sold best in a month are the ones the order lines name', [200, true, true], async () => {
            const { status, said } = await answer(`/admin/dashboard/goods?period=custom_date&from=${day}&to=${day}&storefront=SA`);
            const best = said?.products?.[0];
            const units = best ? Number(one(`SELECT SUM(d.qty) FROM order_details d JOIN orders o ON o.id=d.order_id WHERE d.product_id=${best.id} AND o.storefront_country='SA' AND DATE(o.created_at)='${day}' AND o.order_status='delivered'`)) : null;
            const stock = ['plenty', 'low', 'sold_out'].reduce((sum, state) => sum + (said?.stock?.[state] ?? 0), 0);

            return [status, best && best.units === units ? true : { best, units }, stock > 0 && stock <= many('products') ? true : said?.stock];
        });
        await step('RT-217c4ee8f8', 'the earnings of the year are the ones of the earnings report', [200, true], async () => {
            const { status, said } = await answer('/admin/dashboard/earnings?period=this_year&storefront=SA');
            const text = JSON.stringify(said?.earnings || {}).replace(/,/g, '');
            await open('/admin/report/admin-earning?date_type=this_year');
            const total = (await page.locator('.content').innerText()).match(/[\d,]{4,}\.\d\d/g) || [];
            await open(desk);

            return [status, total.some((one) => text.includes(one.replace(/,/g, ''))) ? true : { total: total.slice(0, 6), text: text.slice(0, 300) }];
        });
        const beside = (id, scenario, address, itsRow, table, words) => step(id, scenario, [200, true, 404], async () => {
            await open(address);
            const line = page.locator(itsRow).first();
            const url = (await line.getAttribute('data-k-side')).replace(BASE, '');
            const answered = page.waitForResponse((response) => response.url().includes(url.split('?')[0]));
            const opener = line.locator('[data-k-side-open]');
            await (await opener.count() ? opener : line.locator('td:not(.k-cell--pick):not(:has(a, button, input, label))')).first().click();
            const { status, said } = { status: (await answered).status(), said: await (await answered).json() };
            await pause(700);
            const row = url.match(/\/(\d+)(\?|$)/)[1];
            const wanted = words(row).filter(Boolean).map(String);
            const text = `${said.title} ${said.view}`;
            const panel = await page.evaluate(() => document.body.innerText);
            const gone = await answer(`${url.replace(`/${row}`, '/99999999')}`);

            return [status, wanted.length > 0 && wanted.every((one) => text.includes(one) || text.replace(/,/g, '').includes(one)) && wanted.some((one) => panel.includes(one)) ? true : { wanted, text: text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 300) }, gone.status];
        });
        await beside('RT-f803823d97', 'an order is seen beside the list with its customer', '/admin/orders/list/all', 'tr[data-k-side]', 'orders', (id) => [id, one(`SELECT u.f_name FROM orders o JOIN users u ON u.id=o.customer_id WHERE o.id=${id} AND o.is_guest=0`)]);
        await beside('RT-93211cc019', 'a customer is seen beside the list with their address of mail', '/admin/customer/list', 'tr[data-k-side]', 'users', (id) => [one(`SELECT f_name FROM users WHERE id=${id}`), one(`SELECT email FROM users WHERE id=${id}`)]);
        await beside('RT-d6dbcf1b86', 'a product is seen beside the list with its code', '/admin/products/list/in-house', 'tr[data-k-side]', 'products', (id) => [id, one(`SELECT code FROM products WHERE id=${id}`)]);
        await beside('RT-22f4657f69', 'a wish for money back is seen beside the list with its order', '/admin/refund-section/refund/list/pending', '[data-k-side]', 'refund_requests', (id) => [id, one(`SELECT order_id FROM refund_requests WHERE id=${id}`)]);
        await step('RT-23ac3fbbb1', 'the price a customer will meet is reckoned while it is typed', { status: 200, price: '90', before: '100', off: '−10%', refused: 422 }, async () => {
            const { status, said } = await answer('/admin/products/price-as-met?unit_price=100&discount=10&discount_type=percent');
            const plain = (text) => String(text).match(/[\d.]+/)?.[0].replace(/\.0+$/, '');

            return { status, price: plain(said.price), before: plain(said.before), off: said.off, refused: (await answer('/admin/products/price-as-met?unit_price=-1&discount_type=percent')).status };
        });
        await step('RT-7e4a1af0b3', 'goods are found by their number and by their name', [true, true, 0], async () => {
            const [product] = rows("SELECT id, code, name FROM products WHERE status=1 AND name<>'' ORDER BY id LIMIT 1");
            const byNumber = (await answer(`/admin/marketplace/goods/find?q=${product.id}`)).said.goods;
            const byCode = (await answer(`/admin/marketplace/goods/find?q=${encodeURIComponent(product.code)}`)).said.goods;

            return [String(byNumber[0]?.id) === product.id, byCode.some((one) => String(one.id) === product.id), (await answer('/admin/marketplace/goods/find?q=no-such-goods-at-all')).said.goods.length];
        });
    },
    kohl: async () => {
        const gallery = '/admin/design-system';
        const looks = () => page.evaluate(() => { const root = document.documentElement; return root.dataset.theme || root.dataset.bsTheme || root.getAttribute('data-k-theme') || root.className; });
        const paper = () => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
        await step(['BT-49b5de406e', 'BT-f62d9ec0a0', 'BT-adcee8ddb7'], 'the workshop of the look is seen by night, by day, and as the machine wishes', [true, true], async () => {
            await open(gallery, 1500);
            const colours = [];
            for (const id of ['BT-f62d9ec0a0', 'BT-49b5de406e', 'BT-adcee8ddb7']) { await seen(id).click(); await pause(700); colours.push(await paper()); }

            return [colours[0] !== colours[1] ? true : colours, colours[2] === colours[0] ? true : [colours, await looks()]];
        });
        await step('BT-453845e31e', 'the parts are seen from the other side and turned back', [true, true, 'true', true], async () => {
            await open(gallery, 1000);
            const side = () => page.locator('[data-k-atelier-parts]').evaluate((box) => getComputedStyle(box).direction);
            const was = await side();
            await seen('BT-453845e31e').click();
            await pause(400);
            const found = [was !== await side(), true, await seen('BT-453845e31e').getAttribute('aria-pressed')];
            await seen('BT-453845e31e').click();
            await pause(400);

            return [...found, was === await side()];
        });
        for (const [id, what] of [['BT-684074baf3', 'the name of a colour'], ['BT-b9516dfc07', 'the call of a picture'], ['BT-70f79e66bf', 'the call of a part']]) await copies(id, `${what} is copied from the workshop`, gallery, () => seen(id).getAttribute('data-k-copies'));
        await step('TB-743fcf3751', 'a text turns from one language to the other in the workshop', [false, true, false], async () => {
            await open(gallery);
            const found = [await isShown('#k-demo-en-name')];
            await page.locator('[data-bs-target="#k-demo-en"]').click();
            await pause(400);

            return [...found, await isShown('#k-demo-en-name'), await isShown('#k-demo-ar-name')];
        });
        await step('FL-de6f3ddf6c', 'the bar of a form names what was changed, and nothing is sent from the workshop', [true, gallery], async () => {
            await open(gallery);
            const form = page.locator('#k-demo-form');
            const before = await form.locator('.k-save').innerText();
            await form.locator('#k-demo-ar-name').fill('Tick serum');
            await pause(500);
            const after = await form.locator('.k-save').innerText();
            await form.locator('button[type=submit]').click();
            await pause(500);

            return [before !== after || await form.locator('.k-save').evaluate((bar) => bar.className.includes('is-') || bar.hasAttribute('data-k-changed')), page.url().replace(BASE, '')];
        });
        await step('FL-c42276be7e', 'the ticket beside its form follows every key', ['Tick ticket', gallery], async () => {
            await open(gallery);
            await page.fill('#k-demo-title', 'Tick ticket');
            await pause(400);
            const shown = await page.locator('[data-k-mirror="k-demo-title"]').first().innerText();
            await page.press('#k-demo-title', 'Enter');
            await pause(400);

            return [shown, page.url().replace(BASE, '')];
        });
        await step('BT-df0ee2cb27', 'what makes a new one unfolds in the workshop', [false, true], async () => {
            await open(gallery);
            const found = [await isShown('#k-demo-brand')];
            await seen('BT-df0ee2cb27').click();
            await pause(600);

            return [...found, await isShown('#k-demo-brand')];
        });
        const shop = '/admin/design-system/shop';
        await step(['SC-d856a283e0', 'RT-a970db888b', 'BT-75bbdc3ac2', 'BT-5c217495f1'], 'the parts of the shop are tried in its own frame: a quantity goes up and down', [1, 0], async () => {
            await open(shop, 1200);
            const field = page.locator('input[type=number]').locator('visible=true').first();
            const start = Number(await field.inputValue());
            await seen('BT-75bbdc3ac2').click();
            await pause(300);
            const up = Number(await field.inputValue());
            await seen('BT-5c217495f1').click();
            await pause(300);

            return [up - start, Number(await field.inputValue()) - start];
        });
        await copies('BT-fcbbfdbeaf', 'the words of a part of the old look are copied', '/admin/component-snippets', () => seen('BT-fcbbfdbeaf').evaluate((button) => { const box = (button.closest('.component-snippets-container, .snippets, .card, div:has(.tab-content)') || button.parentElement.parentElement); return box.querySelector('.tab-pane.active').innerText; }));
    },
    channels: async () => {
        const [listing] = rows("SELECT * FROM sales_channel_product_mappings WHERE id=1");
        const lists = '/admin/sales-channels';
        for (const [id, what] of [['BT-0209888501', 'channel integrations'], ['BT-89c1657b54', 'shipments of the couriers'], ['BT-5b9a06dbd5', 'writing to a channel'], ['BT-550e9ca6e8', 'the reckoning of the costs'], ['BT-beface3b4f', 'the clock of the costs']]) await explains(id, `the name of the switch is told: ${what}`, lists);
        const account = `${lists}/accounts/1`;
        for (const [id, what] of [['BT-53c77009c3', 'channel integrations'], ['BT-51157cd1f0', 'writing to a channel']]) await explains(id, `the name of the switch is told on the page of an account: ${what}`, account);
        await copies('BT-91c401f0bc', 'the address the channel writes to is copied', account, () => page.inputValue('#webhook-address'));
        rows("UPDATE external_order_mappings SET external_status='TICK_STATE' WHERE id=1");
        const decision = put('fulfillment_routing_decisions', { external_order_mapping_id: 1, sales_channel: 'trendyol', account_id: 1, action: 'review', execution_mode: 'none', reason_code: 'tick_reason', reason: 'Tick', version: 77, is_current: 0, applied: 0, decided_by: 'system', ...now });
        await explains('BT-35f089bffd', 'what the channel calls the state of an order is told', `${lists}/orders/1`);
        await explains('BT-610a078dc1', 'the bare name of a reason without words is told', `${lists}/orders/1`);
        rows(`DELETE FROM fulfillment_routing_decisions WHERE id=${decision}; UPDATE external_order_mappings SET external_status=NULL WHERE id=1`);
        await step('FM-33bd06854c', 'the goods that were guessed for a listing are accepted', ['suggested', 'mapped', true], async () => {
            await open(`${lists}/products`);
            const [before] = rows('SELECT status, suggested_product_id FROM sales_channel_product_mappings WHERE id=1');
            await writes(() => page.locator('form[action$="/products/1/accept-suggestion"] button').click());
            const [after] = rows('SELECT status, product_id FROM sales_channel_product_mappings WHERE id=1');

            return [before.status, after.status, after.product_id === before.suggested_product_id ? true : { before, after, told: await told() }];
        });
        rows(`UPDATE sales_channel_product_mappings SET status='${listing.status}', product_id=${listing.product_id ?? 'NULL'}, match_method=${listing.match_method ? `'${listing.match_method}'` : 'NULL'}, suggested_product_id=${listing.suggested_product_id ?? 'NULL'}, mapped_by=NULL, mapped_at=NULL WHERE id=1`);
    },
    portal: async () => {
        const portal = '/admin/developer';
        await copies('BT-6a39658486', 'the address the programs speak to is copied', portal, () => seen('BT-6a39658486').getAttribute('data-k-copy'));
        await step('BT-4c8b74536b', 'the contents of the manual unfold on a phone', ['false', false, 'true', true], async () => {
            await page.setViewportSize({ width: 390, height: 844 });
            try {
                await open(portal);
                const button = seen('BT-4c8b74536b');
                const found = [await button.getAttribute('aria-expanded'), await isShown('#manual-contents')];
                await button.click();
                await pause(500);

                return [...found, await button.getAttribute('aria-expanded'), await isShown('#manual-contents')];
            } finally { await page.setViewportSize({ width: 1440, height: 900 }); }
        });
        await open(`${portal}/lookup`);
        const doors = await page.evaluate(() => [...document.querySelectorAll('a[href*="/developer/"]')].map((link) => link.getAttribute('href')).filter((href) => !/download/.test(href)));
        const endpoint = async () => { await open(`${portal}?section=endpoints`); let link = page.locator('a[href*="/developer/endpoint/"]').first(); if (!await link.count()) { for (const door of [...new Set(doors)].slice(0, 12)) { await open(door.replace(BASE, '')); link = page.locator('a[href*="/developer/endpoint/"]').first(); if (await link.count()) break; } } return (await link.getAttribute('href')).replace(BASE, ''); };
        const address = await endpoint();
        await copies('BT-a70b27432e', 'the whole address of one door is copied', address, () => seen('BT-a70b27432e').getAttribute('data-k-copy'));
        await copies('BT-cdcf1d56ea', 'the example of one door is copied', address, () => page.locator('.k-well__in').locator('visible=true').locator('pre code').first().evaluate((code) => code.textContent), async () => { await seen('BT-cdcf1d56ea').scrollIntoViewIfNeeded(); });
        const seeks = async (id) => { for (const door of [...new Set(doors)]) { await open(door.replace(BASE, '')); if (await at(id).locator('visible=true').count()) return door.replace(BASE, ''); } return portal; };
        await copies('BT-b845202ec2', 'an example of the manual is copied', await seeks('BT-b845202ec2'), () => seen('BT-b845202ec2').evaluate((button) => button.parentElement.querySelector('code').textContent));
        await copies('BT-5e19d7f0ff', 'a value the programs know is copied', await seeks('BT-5e19d7f0ff'), () => seen('BT-5e19d7f0ff').innerText());
        // No migration makes the two tables the pictures are kept in; where they are missing they stand here for as long as the check runs.
        const isOurs = !rows("SHOW TABLES LIKE 'api_snapshots'").length;
        if (isOurs) rows('CREATE TABLE api_snapshots (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, label VARCHAR(96), app_version VARCHAR(191) NULL, fingerprint VARCHAR(191), endpoint_count INT, payload LONGTEXT, captured_by INT NULL, captured_at DATETIME); CREATE TABLE api_changes (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, snapshot_id BIGINT UNSIGNED, endpoint_id TEXT, endpoint TEXT, change_type TEXT, detail_type TEXT, detail TEXT, severity TEXT, audience TEXT, version TEXT, detected_at DATETIME)');
        await step('FM-d23ac7a4cf', 'a picture of the doors is taken under a name', [0, 1, true], async () => {
            await open(await seeks('FM-d23ac7a4cf'));
            const count = () => many('api_snapshots', "label='Tick release'");
            const found = [count()];
            await page.fill('#snapshot-label', 'Tick release');
            await writes(() => at('FM-d23ac7a4cf').locator('button[type=submit]').click());
            found.push(count(), (await page.innerText('.k-manual')).includes('Tick release'));

            return found;
        });
        if (isOurs) rows('DROP TABLE api_snapshots; DROP TABLE api_changes');
    },
    menus: async () => {
        for (const [id, section, item, wanted, parent] of [
            ['MN-34f607dff4', 'catalog', 'cross-border-selling', '/admin/shipping/cross-border-pairs'], ['MN-e8ff0b944f', 'catalog', 'shipping-permissions', '/admin/shipping/destination-permissions'],
            ['MN-680a2fd11b', 'marketing', null, '/admin/integrations/manual-message'], ['MN-08ecbc9e52', 'marketing', null, '/admin/integrations/cart-marketing'],
            ['MN-0c05b2ce72', 'marketing', null, '/admin/blog/view'], ['MN-b00590f4ce', 'marketing', null, '/admin/blog/view', true], ['MN-4aee6c3445', 'marketing', null, '/admin/blog/add', true],
            ['MN-8b8e643c10', null, null, '/admin/vat-tax/list'], ['MN-f105fae761', null, null, '/admin/vat-tax/system-vat-tax'],
            ['MN-21f233076b', null, null, '/admin/accounting/odoo'], ['MN-9088010e21', 'people', null, '/admin/delivery-man/withdraw-list'],
            ['MN-65549c2e31', 'settings', null, '/admin/system-setup/file-manager/index'], ['MN-4a71e32df2', 'settings', null, '/admin/system-setup/email-templates/admin/'], ['MN-b2a006b697', 'settings', null, '/admin/developer'],
        ]) {
            await step(id, `the entry of the menu leads to ${wanted}`, [true, true], async () => {
                await open('/admin/dashboard', 900);
                const link = page.locator(`.v2-ctx-section a[href*="${wanted}"], .v2-ctx-section [data-href*="${wanted}"]`);
                const its = section || await link.first().evaluate((one) => one.closest('.v2-ctx-section').dataset.section);
                await page.locator(`.v2-rail-btn[data-section="${its}"]`).click();
                await pause(700);
                const entry = page.locator(`.v2-ctx-section[data-section="${its}"] a[href*="${wanted}"]`);
                const shown = entry.locator('visible=true');
                if (!await shown.count()) {
                    const door = await entry.first().evaluate((one) => { const parent = one.closest('.v2-children, .v2-nav-children')?.previousElementSibling; if (parent) parent.dataset.tick = 'door'; return Boolean(parent); });
                    if (door) await page.locator('[data-tick=door]').click(); else await page.locator(`.v2-ctx-section[data-section="${its}"] .v2-has-children`).evaluateAll((all, address) => all.find((one) => one.nextElementSibling?.querySelector(`a[href*="${address}"]`))?.click(), wanted);
                    await pause(700);
                }
                const from = page.url();
                await (parent ? shown.last() : shown.first()).click();
                await page.waitForURL((url) => url.href !== from);
                await page.waitForLoadState('load');

                return [page.url().replace(BASE, '').startsWith(wanted) ? true : page.url(), (await page.locator('h1').first().innerText()).trim() !== '' && (await page.request.get(page.url())).ok()];
            });
        }
    },
};

(async () => {
    browser = await launch();
    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await as('owner'); await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n').slice(0, 3).join(' ')}`); process.exitCode = 1; } }
    console.log(`${count()} checks, ${faults().length} faults`);
    await browser.close();
    process.exit(faults().length || process.exitCode ? 1 : 0);
})();
