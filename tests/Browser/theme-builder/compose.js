/*
 * A ready-made page is composed again in the real editor, control by control, from an empty page, and compared with the ready-made one.
 * What a ready-made theme shows is therefore never more than what a merchant can make there.
 *
 *   node tests/Browser/theme-builder/compose.js [theme] [page] [first,last]        STUDIO_FILM=folder keeps a recording
 */
const { execFileSync } = require('child_process');
const { BASE, signIn, write } = require('./lib');

const [theme = 'beauty_house', zone = 'home', only = ''] = process.argv.slice(2);
const PHP = process.env.STUDIO_PHP || 'php';
const PAUSE = Number(process.env.STUDIO_PAUSE || 0);
const shop = (...of) => JSON.parse(execFileSync(PHP, ['tests/Browser/theme-builder/shop.php', ...of.map(String)], { encoding: 'utf8', maxBuffer: 1 << 26 }).trim().split('\n').pop());

let page;
const settled = async () => {
    await page.waitForTimeout(150);
    await page.waitForFunction(() => { const root = document.querySelector('.tb-app'); return root.dataset.busy === '0' && !root.classList.contains('has-unsaved'); }, null, { timeout: 30000 });
};
const saved = async () => { await page.waitForTimeout(1000); await settled(); };
const at = (key) => page.locator(`#tb-inspector [data-key="${key}"]`).first();
const holds = (key) => at(key).evaluate((node) => (node.type === 'checkbox' ? node.checked : node.value));

async function choosePicture(key, address) {
    const box = page.locator('#tb-inspector .tb-image', { has: page.locator(`[data-key="${key}"]`) }).last();
    await box.locator('button').nth(1).click();
    await Promise.all([page.waitForResponse((answer) => /[?&]shelf=ready/.test(answer.url())), page.click('#ts-media-shelves [data-shelf="ready"]')]);
    await page.waitForTimeout(200);
    const name = address.split('/').pop();
    const picture = page.locator(`#tb-media-grid .tb-media-item:has(img[src*="${name.replace(/-\d+x\d+\.\w+$/, '')}"])`).first();
    await picture.waitFor({ timeout: 30000 });
    await picture.scrollIntoViewIfNeeded();
    await picture.click();
    await page.waitForTimeout(PAUSE);
    await page.click('#ts-media-use');
    await page.locator('#tb-media.is-open').waitFor({ state: 'detached' });
}

async function set(key, value) {
    if (process.env.STUDIO_TIMES) console.log(`  ${key}`);
    const now = await holds(key);
    if (String(now) === String(value)) return;
    const box = page.locator('#tb-inspector .tb-field', { has: page.locator(`[data-key="${key}"]`) }).first();
    const kind = await at(key).evaluate((node) => (node.closest('.tb-image') ? 'picture' : node.closest('.tb-link') ? 'link' : node.closest('.tb-rich') ? 'rich' : node.closest('.tb-picker') ? 'row' : node.type === 'checkbox' ? 'tick' : node.tagName === 'SELECT' ? 'choice' : 'words'));
    await box.evaluate((node) => node.scrollIntoView({ block: 'center' }));
    if (kind === 'picture') return choosePicture(key, value);
    if (kind === 'tick') return at(key).click({ force: true });
    if (kind === 'choice') return at(key).selectOption(String(value));
    if (kind === 'link') {
        await box.locator('.tb-link > select').first().selectOption('url');
        await box.locator('.tb-link > input[type="text"]').first().fill(String(value));
        return page.waitForFunction((name) => document.querySelector(`#tb-inspector [data-key="${name}"]`).value !== '', key, { timeout: 15000 });
    }
    if (kind === 'rich') {
        const paper = page.locator('#tb-inspector .tb-rich', { has: page.locator(`[data-key="${key}"]`) }).last().locator('.tb-rich__paper');
        await paper.click();
        await page.keyboard.press('Control+A');
        return page.keyboard.insertText(String(value).replace(/<[^>]+>/g, ''));
    }
    if (kind === 'row') {
        for (const id of String(value).split(',')) {
            await box.locator('.tb-picker input[type="search"]').click();
            const found = box.locator(`.tb-picker__results button[data-value="${id}"]`);
            await found.waitFor({ timeout: 30000 });
            await found.click();
        }
        return undefined;
    }
    await at(key).fill(String(value));
    return at(key).press('Tab');
}

const drawn = () => page.frames().find((frame) => frame.parentFrame() === page.mainFrame());

/* For whoever watches the recording: the part that was just made, and at the end the whole page on a phone and across a desktop. */
async function lookAtTheNewest() {
    await page.waitForTimeout(900);
    await drawn()?.evaluate(() => [...document.querySelectorAll('[data-tb-section]')].pop()?.scrollIntoView({ block: 'center', behavior: 'smooth' })).catch(() => null);
    await page.waitForTimeout(1900);
}

async function goDown(place, by, pause) {
    await place.evaluate(async ([step, wait]) => {
        document.documentElement.style.scrollBehavior = 'smooth';
        scrollTo(0, 0);
        for (let to = 0; to < document.documentElement.scrollHeight - innerHeight; to += step) {
            scrollTo(0, to);
            await new Promise((done) => setTimeout(done, wait));
        }
        scrollTo(0, document.documentElement.scrollHeight);
    }, [by, pause]);
    await page.waitForTimeout(1500);
}

async function lookAtThePage() {
    const address = await page.locator('iframe').first().evaluate((frame) => frame.src);
    await page.click('[data-device="mobile"]');
    await page.waitForTimeout(2500);
    await goDown(drawn(), 480, 750);
    await page.goto(address, { waitUntil: 'load', timeout: 90000 });
    await page.waitForTimeout(2500);
    await goDown(page, 520, 1000);
}

/* Everything the form shows of what is wanted; a choice can bring out more, so it is gone over until nothing new appears. */
async function fillIn(wanted) {
    const left = { ...wanted };
    const places = await page.$$eval('#tb-tabs [data-tab]', (list) => list.filter((tab) => tab.offsetParent && !tab.hidden).map((tab) => tab.dataset.tab));
    for (const place of places.length ? places : [null]) {
        if (place) { await page.click(`#tb-tabs [data-tab="${place}"]`); await page.waitForTimeout(80); }
        for (let again = true; again;) {
            again = false;
            for (const [key, value] of Object.entries(left)) {
                if (!(await at(key).count())) continue;
                await at(key).evaluate((node) => { const versions = node.closest('details'); if (versions) versions.open = true; });
                if (await at(key).evaluate((node) => Boolean(node.closest('.tb-field[hidden]')))) continue;
                await set(key, value);
                await page.waitForTimeout(PAUSE);
                delete left[key];
                again = true;
            }
        }
        await saved();
    }
    return Object.keys(left);
}

(async () => {
    const plan = shop('blank', theme, zone);
    const [first, last] = only ? only.split(',').map(Number) : [1, plan.sections.length];
    const film = process.env.STUDIO_FILM ? { recordVideo: { dir: process.env.STUDIO_FILM, size: { width: 1440, height: 900 } } } : {};
    const opened = await signIn({ viewport: { width: 1440, height: 900 }, ...film });
    page = opened.page;
    const errors = [];
    /* The preview is drawn again while the one before it is still coming in. */
    page.on('pageerror', (error) => /Transition was skipped/.test(error.message) || errors.push(error.message));
    /* A new order of the test shop asks for attention wherever the admin is. */
    await page.addLocatorHandler(page.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
    const began = Date.now();
    await page.goto(`${BASE}/admin/theme/builder?version=${plan.version}&page=${zone}`, { waitUntil: 'load', timeout: 90000 });
    await page.waitForFunction(() => window.themeBuilder && document.querySelector('.tb-app').dataset.busy === '0');
    const notOffered = [];
    for (const section of plan.sections.slice(first - 1, last)) {
        const many = await page.locator('#tb-structure .tb-item').count();
        await page.click('#tb-open-picker');
        const card = page.locator(`#tb-picker .tb-card[data-type="${section.type}"]`);
        await card.scrollIntoViewIfNeeded();
        await page.waitForTimeout(PAUSE);
        await card.click();
        await page.waitForFunction((before) => document.querySelectorAll('#tb-structure .tb-item').length > before && window.themeBuilder.section(), many, { timeout: 30000 });
        await page.waitForTimeout(400);
        await settled();
        notOffered.push(...(await fillIn(section.settings)).map((key) => `${section.type}.${key}`));
        for (const [place, wanted] of section.blocks.entries()) {
            await page.click('#tb-tabs [data-tab="content"]');
            const rows = page.locator('#tb-inspector .tb-block');
            if (place < await rows.count()) await rows.nth(place).locator('.tb-block__label').click();
            else await page.click(`#tb-inspector [data-adds="${wanted.type}"]`);
            await page.locator('#tb-inspector .tb-back').waitFor();
            await page.waitForTimeout(200);
            notOffered.push(...(await fillIn(wanted.settings)).map((key) => `${wanted.type}.${key}`));
            await page.click('#tb-inspector .tb-back');
            await page.locator('#tb-tabs').waitFor();
            await page.waitForTimeout(250);
        }
        if (process.env.STUDIO_FILM) await lookAtTheNewest();
        console.log(`${Math.round((Date.now() - began) / 1000)} s  ${section.type}`);
    }
    await settled();
    const answer = { theme, zone, version: plan.version, seconds: Math.round((Date.now() - began) / 1000), notOffered, errors, ...shop('composed', plan.version, theme, zone, first - 1) };
    write(`composed-${theme}-${zone}${only && `-${only}`}.json`, answer);
    console.log(JSON.stringify(answer, null, 1));
    if (process.env.STUDIO_FILM) await lookAtThePage();
    await opened.context.close();
    await opened.browser.close();
    process.exit(errors.length || notOffered.length || answer.differs.length || (!only && answer.sections !== answer.wanted) ? 1 : 0);
})().catch((error) => { console.error(error); process.exit(1); });
