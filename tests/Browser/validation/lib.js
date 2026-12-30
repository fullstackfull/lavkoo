// What the scripts of this folder share: a person of the test world signed in to the panel, a form filled in the way that person would fill it, and what the panel answered.
// The world is the one of scripts/staging-world. Its address and the one password of its accounts come from the environment, and nothing here works against another server.
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');

const BASE = process.env.WORLD_URL || 'http://127.0.0.1:8420';
const PASSWORD = process.env.WORLD_PASSWORD;
const SHOTS = process.env.WORLD_SHOTS || path.join(process.cwd(), 'shots');
// A shop that sells in one country alone is told by the two letters of that country. It is its only market: no address, no request and no page of it names one.
const ALONE = process.env.WORLD_COUNTRY || null;
// Two for pictures a person looks at.
/** How long a page may take, in milliseconds. A loaded computer needs more (WORLD_WAIT). */
const WAIT = Number(process.env.WORLD_WAIT) || 180000;
const SCALE = Number(process.env.WORLD_SCALE || 1);

if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) throw new Error('Only a server on 127.0.0.1 is touched.');
if (!PASSWORD) throw new Error('WORLD_PASSWORD is the password of the accounts of the test world.');
fs.mkdirSync(SHOTS, { recursive: true });

// The browser finds no other machine than this one.
// Where `scripts/validation/mark.php` has marked the templates, every button pressed and every form sent since the last check is remembered.
const pressed = new Set();
const launch = async () => {
    const browser = await chromium.launch({ args: ['--no-proxy-server', '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1'] });
    const newContext = browser.newContext.bind(browser);
    browser.newContext = async (options) => {
        const context = await newContext(options);
        await context.exposeBinding('controlWasUsed', (_, id) => { pressed.add(id); });
        await context.addInitScript(() => {
            const say = (element) => element?.dataset?.feature && window.controlWasUsed(element.dataset.feature);
            document.addEventListener('click', (event) => say(event.target.closest?.('[data-feature]:not(form)')), true);
            document.addEventListener('submit', (event) => say(event.target), true);
            const submit = HTMLFormElement.prototype.submit;
            HTMLFormElement.prototype.submit = function () { say(this); return submit.call(this); };
        });

        return context;
    };

    return browser;
};

const visitor = async (browser, options = {}) => {
    const context = await browser.newContext({ viewport: { width: options.width || 1440, height: options.height || 1000 }, deviceScaleFactor: SCALE, reducedMotion: 'reduce', ...options.context });
    await context.route((url) => !url.href.startsWith(BASE) && /^https?:/.test(url.protocol), (route) => route.abort());
    // The glass of the panel is drawn by the processor here, over and over. It is put back for a picture.
    await context.addInitScript(() => document.addEventListener('DOMContentLoaded', () => {
        const plain = document.createElement('style');
        plain.id = 'plain-while-testing';
        plain.textContent = '*,*::before,*::after{backdrop-filter:none!important;-webkit-backdrop-filter:none!important;filter:none!important;box-shadow:none!important;animation:none!important;transition:none!important}';
        document.head.append(plain);
    }));
    const page = await context.newPage();
    page.setDefaultTimeout(WAIT);

    return page;
};

/** Signs one of the head office in, by the first part of the address. The session is kept beside the pictures and used again: the panel takes a few sign-ins a minute from one address. */
const signIn = async (browser, who, options = {}) => {
    const kept = path.join(SHOTS, `.session-${who}.json`);
    const page = await visitor(browser, { ...options, context: { ...options.context, ...(fs.existsSync(kept) ? { storageState: kept } : {}) } });
    page.who = who;

    // The panel answers a stranger as if it were not there.
    if ((await page.goto(`${BASE}/admin/dashboard`, { waitUntil: 'domcontentloaded' })).status() !== 200) {
        for (;;) {
            const door = await page.goto(`${BASE}/login/${who === 'owner' ? 'admin' : 'employee'}`);
            if (door.status() !== 429) break;
            await page.waitForTimeout(1000 * (Number(door.headers()['retry-after']) || 20) + 500);
        }
        await page.fill('[name=email]', `${who}@world.test`);
        await page.fill('[name=password]', PASSWORD);
        await page.locator('[name=password]').press('Enter');
        await page.waitForURL((url) => !url.pathname.includes('login'), { waitUntil: 'commit' });
        if ((await page.goto(`${BASE}/admin/dashboard`, { waitUntil: 'domcontentloaded' })).status() !== 200) throw new Error(`${who} could not sign in: ${await said(page)}`);
        await page.context().storageState({ path: kept });
    }

    return page;
};

/** Signs a shop of the test world in to its own panel, by the first part of the address. The session is kept as that of the head office is. */
const signInShop = async (browser, who, options = {}) => {
    const kept = path.join(SHOTS, `.session-${who}.json`);
    const page = await visitor(browser, { ...options, context: { ...options.context, ...(fs.existsSync(kept) ? { storageState: kept } : {}) } });
    page.who = who;
    await page.goto(`${BASE}/vendor/dashboard`, { waitUntil: 'domcontentloaded' });
    if (!new URL(page.url()).pathname.endsWith('/vendor/dashboard')) {
        await page.goto(`${BASE}/vendor/auth/login`, { waitUntil: 'domcontentloaded' });
        await page.fill('[name=email]', `${who}@world.test`);
        await page.fill('[name=password]', PASSWORD);
        await Promise.all([page.waitForURL((url) => !url.pathname.includes('login'), { waitUntil: 'domcontentloaded' }), page.locator('[name=password]').press('Enter')]);
        await page.context().storageState({ path: kept });
    }

    return page;
};

const go = async (page, address) => {
    const answer = await page.goto(BASE + address, { waitUntil: 'domcontentloaded' });
    if (answer.status() !== 200) throw new Error(`${page.who} asked for ${address} and got ${answer.status()}`);
};

const isThere = async (page, address) => (await page.goto(BASE + address, { waitUntil: 'domcontentloaded' })).status() === 200;

/** What the panel says after a form: the notices that pop up, and the errors under the fields. */
const said = (page) => page.evaluate(() => {
    const words = (selector) => [...document.querySelectorAll(selector)].map((box) => box.innerText.replace(/\s+/g, ' ').trim()).filter(Boolean);
    const loud = words('.toast-container .toast-item, .toast-container > *, #toast-container .toast, .toast-message');

    return [...new Set([...loud, ...words('.invalid-feedback, .k-field__error, [data-errors], .alert-danger')])].join(' | ').slice(0, 400);
});

/** A form may stand behind the door of its market, or folded under the line that names it. Whoever fills it opens those first. */
const unfold = async (page, box) => {
    const room = await box.evaluate((form) => { for (let part = form.closest('[id]:not(form)'); part; part = part.parentElement?.closest('[id]')) if (document.querySelector(`[data-k-gate][href="#${CSS.escape(part.id)}"]`)) return part.id; });
    if (room && !await page.locator(`[id="${room}"]`).isVisible()) await page.locator(`[data-k-gate][href="#${room}"]`).click();
    const folded = box.locator('xpath=ancestor::details[not(@open)]/summary');
    for (let left = await folded.count(); left; left--) await folded.first().click();
};

/** Presses a switch or a choice of the panel on what is drawn of it, and answers the question some of them ask with the button that says yes. */
const press = async (page, field) => {
    const stood = await field.isChecked();
    const around = field.locator('xpath=ancestor::label[1]');
    await (await around.count() ? around : page.locator(`label[for="${await field.getAttribute('id')}"]`)).first().click();
    if (await field.evaluate((element) => element.classList.contains('custom-modal-plugin'))) {
        const yes = page.locator('.modal.show button[id$="-ok-button"]');
        await yes.click();
        await yes.waitFor({ state: 'detached' });
    }
    if (await field.isChecked() === stood) throw new Error(`${await field.getAttribute('name')} was pressed and stands as before`);
};

/** Fills the fields of one form and sends it with its own button. A password field is the panel asking who is there. */
const send = async (page, form, fields = {}, button = 'button[type=submit]') => {
    const box = page.locator(form).first();
    if (!await box.count()) throw new Error(`${page.who} is not offered the form ${form} on ${page.url()}`);
    // A list keeps the form for a new one folded away behind its button.
    if (!await box.isVisible() && await page.locator('[data-k-make]').count()) await page.locator('[data-k-make]').first().click();
    await unfold(page, box);

    for (const [name, value] of Object.entries(fields)) {
        // The picker of a country takes the name off the field of a number and gives it to a hidden one.
        const field = box.locator(name === 'phone' ? '[name="phone"]:not([type=hidden]), .phone-input-with-country-picker, input[type=tel]' : `[name="${name}"]:not([type=hidden])`).first();
        const kind = await field.evaluate((element) => element.type);
        if (kind === 'select-one') await field.selectOption(value);
        else if (kind === 'checkbox') {
            // The bar at the foot of a long form lies over whatever only just came into sight.
            const tick = box.locator(`[name="${name}"][value="${value === true ? 1 : value}"]`);
            await tick.evaluate((element) => element.scrollIntoView({ block: 'center', behavior: 'instant' }));
            await tick.check({ force: true });
        }
        else await field.fill(String(value));
    }
    const proof = box.locator('input[type=password]');
    if (await proof.count()) await proof.first().fill(PASSWORD);
    const reason = box.locator('textarea[name="approval_reason"]');
    if (await reason.count() && !await reason.inputValue()) await reason.fill('A step of the test world');

    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), box.locator(button).first().click()]);

    await page.waitForFunction(() => window.jQuery || document.readyState === 'complete').catch(() => {});
    await page.waitForTimeout(400);

    return said(page);
};

const shot = async (page, name, isFull = true) => {
    await page.waitForLoadState('load');
    await page.evaluate(() => document.getElementById('plain-while-testing')?.remove());
    await page.addStyleTag({ content: '.toast-container,#toast-container{display:none!important}' }).catch(() => {});
    // A picture for a person shows a whole page from its top, in a window as tall as the page: what stands fixed behind it then reaches its foot, and the head of the page is where it belongs.
    const window_ = page.viewportSize();
    if (isFull && SCALE > 1) {
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.setViewportSize({ ...window_, height: Math.min(8000, await page.evaluate(() => document.documentElement.scrollHeight)) });
        await page.waitForTimeout(500);
    }
    // A loaded computer sometimes gives the browser no room for a picture: it is asked for again a few times, and then the walk stops as before.
    const take = () => page.screenshot({ path: path.join(SHOTS, `${name}.png`), fullPage: isFull });
    for (let again = 4; ; again--) {
        try { await take(); break; } catch (fault) { if (!again) throw fault; await page.waitForTimeout(6000); }
    }
    if (isFull && SCALE > 1) await page.setViewportSize(window_);
};

/** What the database of the world says, one object for each row. The name of the database stands in the settings of the world, beside its artisan. */
const rows = (question) => {
    const settings = fs.readFileSync(path.join(path.dirname(process.env.WORLD_ARTISAN), 'world.env'), 'utf8');
    const [names, ...lines] = execFileSync('mysql', ['--default-character-set=utf8mb4', '--batch', settings.match(/^DB_DATABASE=(.+)$/m)[1], '-e', question], { maxBuffer: 256 * 1024 * 1024 }).toString().split('\n').filter(Boolean).map((line) => line.split('\t'));

    return names ? lines.map((line) => Object.fromEntries(names.map((name, at) => [name, line[at] === 'NULL' ? null : line[at].replace(/\\n/g, '\n').replace(/\\t/g, '\t').replace(/\\\\/g, '\\')]))) : [];
};

/** Runs a command of the world: the reconciliation, the clock of the shop. A command that says that something differs still answers what it said. */
const artisan = (...words) => {
    try { return execFileSync(process.env.WORLD_ARTISAN, words, { maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'pipe'] }).toString(); } catch (fault) { return `${fault.stdout}${fault.stderr}`; }
};

/**
 * Keeps what was expected beside what was found, says it, and writes it down with --record (docs/final-validation/RESULTS.md). `about` names the features: ['GET', address] or ['route', 'GET shop-cart'].
 */
const judge = (area, always) => {
    const { Validation } = require('../../../scripts/validation/lib.js');
    const controls = process.argv.includes('--record') ? new Validation('controls-on-journeys', { browser: 'chromium', device: 'desktop 1440', ...always }) : null;
    const written = process.argv.includes('--record') ? new Validation(area, { browser: 'chromium', device: 'desktop 1440', ...always }) : null;
    const known = new Validation(area, always);
    const all = [];
    const find = (about) => about.map(([kind, key]) => (kind === 'id' ? key : ['GET', 'POST', 'DELETE', 'PUT'].includes(kind) ? known.address(kind, key) : known.feature(kind, key))).filter(Boolean);
    const check = (scenario, about, expected, actual, facts = {}) => {
        const [wanted, found] = [expected, actual].map((said) => (typeof said === 'string' ? said : JSON.stringify(said)));
        const isRight = wanted === found;
        all.push({ scenario, isRight, wanted, found });
        console.log(`${isRight ? 'ok   ' : 'FAULT'} ${always.market || facts.market} ${scenario}${isRight ? `: ${found.slice(0, 160)}` : `\n        expected ${wanted.slice(0, 600)}\n        found    ${found.slice(0, 600)}${facts.note ? `\n        ${facts.note}` : ''}`}`);
        const used = [...pressed].filter((id) => known.byId.has(id) && !known.byId.get(id).untestable);
        pressed.clear();
        if (isRight && used.length) {
            controls?.passed(used, `used on the way to: ${scenario}`, { role: 'customer', ...facts, actual: found.slice(0, 400), evidence: `tests/Browser/validation/${path.basename(process.argv[1])}` });
        }
        const features = find(about);
        if (!features.length) console.log(`      no feature is known by ${JSON.stringify(about)}`);
        else written?.[isRight ? 'passed' : 'failed'](features, scenario, { role: 'customer', expected: wanted.slice(0, 400), actual: found.slice(0, 400), ...facts, evidence: facts.evidence || `tests/Browser/validation/${path.basename(process.argv[1])}` });

        return isRight;
    };

    return { check, faults: () => all.filter(({ isRight }) => !isRight), count: () => all.length };
};

module.exports = { WAIT, ALONE, BASE, PASSWORD, SHOTS, launch, visitor, signIn, signInShop, press, go, isThere, send, said, shot, rows, artisan, judge };
