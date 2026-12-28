/*
 * The studio read by axe, in both languages, and walked through without a mouse.
 *
 *   AXE=/path/to/axe-core/axe.min.js node tests/Browser/theme-builder/a11y.js
 */
const { BASE, OUT, schema, signIn, write } = require('./lib');

const AXE = process.env.AXE || require.resolve('axe-core/axe.min.js');
const plan = schema();
const results = { screens: {}, keyboard: {} };

(async () => {
    const { browser, page } = await signIn({ session: 'session-a11y', viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    const examine = async (name) => {
        if (!(await page.evaluate(() => Boolean(window.axe)))) await page.addScriptTag({ path: AXE });
        // A colour on its way to another is neither of the two.
        await page.waitForFunction(() => !document.getAnimations().some((one) => one instanceof CSSTransition), null, { timeout: 5000 }).catch(() => {});
        // The preview is the shop, which has examinations of its own.
        const { violations } = await page.evaluate(() => window.axe.run({ exclude: [['iframe'], ['.phpdebugbar']] }, { iframes: false, runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] }));
        const ofTheShell = ({ target }) => /(#|\.)v2-/.test(target.join(' '));
        violations.forEach((one) => { results.shell = [...new Set([...(results.shell || []), ...one.nodes.filter(ofTheShell).map(({ target }) => `${one.id}: ${target.join(' ')}`)])]; one.nodes = one.nodes.filter((node) => !ofTheShell(node)); });
        results.screens[name] = violations.filter(({ nodes }) => nodes.length).map(({ id, impact, nodes }) => ({ id, impact, many: nodes.length, where: nodes.slice(0, 4).map((node) => `${node.target.join(' ')}: ${(node.any[0] || node.all[0] || node.none[0] || {}).message || ''}`.slice(0, 220)) }));
        console.log(name, results.screens[name].length ? JSON.stringify(results.screens[name]) : 'clean');
        write('a11y.json', results);
    };
    const step = async (name, work) => {
        try { await work(); results.keyboard[name] = 'yes'; } catch (error) { results.keyboard[name] = `no: ${error.message.split('\n')[0].slice(0, 200)}`; await page.screenshot({ path: `${OUT}/fail-keyboard-${name}.png` }); }
        console.log(name, results.keyboard[name]);
        write('a11y.json', results);
    };
    const need = (truth, words) => { if (!truth) throw new Error(words); };
    const editor = async () => { await page.goto(`${BASE}/admin/theme/builder?version=${plan.version}&page=home`, { waitUntil: 'domcontentloaded' }); await page.waitForFunction(() => window.themeBuilder); await page.waitForTimeout(1200); };
    const at = () => page.evaluate(() => { const one = document.activeElement; const box = one.getBoundingClientRect(); const look = getComputedStyle(one); return { id: one.id, name: `${one.tagName.toLowerCase()}#${one.id}.${[...one.classList].join('.')}`, seen: box.width > 0 && box.height > 0, ring: (look.outlineStyle !== 'none' && parseFloat(look.outlineWidth) > 0) || look.boxShadow !== 'none', text: (one.getAttribute('aria-label') || one.innerText || '').slice(0, 30) }; });
    const inside = (where) => page.evaluate((selector) => Boolean(document.activeElement.closest(selector)), where);

    for (const language of ['sa', 'en']) {
        // Two answers of the panel at the same moment write one session, and the later one may put the language back: it is asked for until it is worn.
        for (let times = 0; times < 4; times++) {
            await page.goto(`${BASE}/admin/theme`, { waitUntil: 'load' });
            const change = await page.evaluate(async (code) => { const token = document.querySelector('meta[name="csrf-token"], meta[name="_token"]')?.content; const answer = await fetch(`${location.origin}/change-language`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ language_code: code }) }); return answer.status; }, language);
            if (change >= 400) console.log('language answered', change);
            await page.goto(`${BASE}/admin/theme`, { waitUntil: 'networkidle' });
            if ((await page.evaluate(() => document.documentElement.lang)) === (language === 'sa' ? 'ar' : language)) break;
        }
        const name = await page.evaluate(() => document.documentElement.lang + ' ' + document.documentElement.dir);
        await examine(`themes (${name})`);
        await editor();
        await examine(`editor, sections (${name})`);
        await page.click('#ts-tab-look'); await page.waitForTimeout(400);
        await examine(`editor, the look (${name})`);
        await page.click('#ts-tab-pages'); await page.waitForTimeout(400);
        await examine(`editor, pages (${name})`);
        await page.click('#ts-tab-sections');
        await page.locator('#tb-structure .tb-item__label').first().click(); await page.waitForTimeout(1200);
        for (const tab of await page.$$eval('#tb-tabs [data-tab]', (list) => list.map((one) => one.dataset.tab))) { await page.click(`#tb-tabs [data-tab="${tab}"]`); await page.waitForTimeout(250); await examine(`editor, a section, ${tab} (${name})`); }
        await page.click('#tb-open-picker'); await page.waitForTimeout(500);
        await examine(`library of components (${name})`);
        await page.keyboard.press('Escape');
        await page.click('#tb-publish'); await page.waitForTimeout(400);
        await examine(`publishing (${name})`);
        await page.goto(`${BASE}/admin/theme/builder/components?version=${plan.version}`, { waitUntil: 'load' });
        await examine(`playground (${name})`);
    }

    await editor();
    let many;
    const count = () => page.locator('#tb-structure .tb-item').count();
    await step('a component is found and added by the keyboard, and Escape gives the focus back', async () => {
        many = await count();
        await page.locator('#tb-open-picker').focus();
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.activeElement.closest('#tb-picker'));
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => document.activeElement.id === 'tb-open-picker', null, { timeout: 5000 });
        await page.keyboard.press('Enter');
        await page.locator('#ts-library-search').focus();
        await page.keyboard.type(await page.locator('#tb-picker .tb-card[data-type="divider"] .tb-card__label, #tb-picker .tb-card[data-type="divider"] b, #tb-picker .tb-card[data-type="divider"] strong').first().innerText());
        await page.waitForTimeout(400);
        for (let times = 0; times < 60 && !(await page.evaluate(() => document.activeElement.matches('.tb-card[data-type="divider"]'))); times++) await page.keyboard.press('Tab');
        need(await inside('.tb-card[data-type="divider"]'), 'the card cannot be reached');
        await page.keyboard.press('Enter');
        await page.waitForFunction((before) => document.querySelectorAll('#tb-structure .tb-item').length > before, many);
    });
    await step('the focus stays inside the library while it is open', async () => {
        await page.waitForTimeout(1500);
        await page.locator('#tb-open-picker').focus();
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.activeElement.closest('#tb-picker'));
        await page.keyboard.press('Shift+Tab');
        need(await inside('#tb-picker'), `it went to ${(await at()).name}`);
        await page.keyboard.press('Escape');
    });
    await step('a section is opened, moved and its setting changed by the keyboard', async () => {
        const last = page.locator('#tb-structure .tb-item .tb-item__label').last();
        await last.focus();
        await page.keyboard.press('Enter');
        // A line has no content to fill in: its settings are one arrow further.
        await page.waitForFunction(() => document.querySelector('#tb-structure .tb-item:last-child, #tb-structure .tb-item:last-of-type').getAttribute('aria-current') === 'true' && window.themeBuilder.section());
        await page.waitForTimeout(800);
        await page.locator('#tb-tabs [data-tab="content"]').focus();
        await page.keyboard.press((await page.evaluate(() => document.documentElement.dir)) === 'rtl' ? 'ArrowLeft' : 'ArrowRight');
        const number = page.locator('#tb-inspector [data-field="height"] input[type="number"], #tb-inspector [data-field="thickness"] input[type="number"], #tb-inspector input[type="number"]').first();
        await number.focus();
        const was = await number.inputValue();
        await page.keyboard.press('ArrowUp');
        need((await number.inputValue()) !== was, 'the number stays as it was');
        await page.waitForTimeout(1500);
        const order = () => page.$$eval('#tb-structure .tb-item', (list) => list.map((one) => one.dataset.id).join());
        const before = await order();
        await last.focus();
        await page.keyboard.press('Alt+ArrowUp');
        await page.waitForFunction((was) => [...document.querySelectorAll('#tb-structure .tb-item')].map((one) => one.dataset.id).join() !== was, before);
    });
    // With a section on the page and open beside it, so that the list and the settings are walked through as well.
    await step('every stop of the Tab key can be seen and has a name', async () => {
        await page.evaluate(() => { document.activeElement?.blur(); });
        await page.locator('#ts-tab-sections').focus();
        const wrong = []; const stops = new Set();
        for (let times = 0; times < 140; times++) {
            await page.keyboard.press('Tab');
            const now = await at();
            if (now.name.startsWith('iframe') || now.name.startsWith('body')) break;
            stops.add(now.name + now.text);
            if (!now.seen || !now.ring) wrong.push(`${now.name}${now.seen ? ' without a ring' : ' out of sight'}`);
        }
        need(stops.size > 8, `only ${stops.size} stops: ${[...stops].join(' · ')}`);
        need(!wrong.length, [...new Set(wrong)].slice(0, 5).join(', '));
    });
    await step('the tabs of a section are walked with the arrows', async () => {
        const tab = page.locator('#tb-tabs [data-tab]');
        await tab.first().focus();
        const before = await page.evaluate(() => document.activeElement.dataset.tab);
        await page.keyboard.press((await page.evaluate(() => document.documentElement.dir)) === 'rtl' ? 'ArrowLeft' : 'ArrowRight');
        need((await page.evaluate(() => document.activeElement.dataset.tab)) !== before, 'the arrow does nothing');
    });
    await step('undo by the keyboard takes the component away again', async () => {
        await page.locator('#tb-open-picker').focus();
        for (let times = 0; times < 8 && (await count()) > many; times++) { await page.keyboard.press('Control+z'); await page.waitForTimeout(2500); }
        need((await count()) === many, `${await count()} for ${many}`);
    });
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
