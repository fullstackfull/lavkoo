// What the scripts of this folder share: a person of the test world signed in to the panel, a form filled in the way that person would fill it, and what the panel answered.
// The world is the one of scripts/staging-world. Its address and the one password of its accounts come from the environment, and nothing here works against another server.
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');

const BASE = process.env.WORLD_URL || 'http://127.0.0.1:8420';
const PASSWORD = process.env.WORLD_PASSWORD;
const SHOTS = process.env.WORLD_SHOTS || path.join(process.cwd(), 'shots');

if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) throw new Error('Only a server on 127.0.0.1 is touched.');
if (!PASSWORD) throw new Error('WORLD_PASSWORD is the password of the accounts of the test world.');
fs.mkdirSync(SHOTS, { recursive: true });

// The browser finds no other machine than this one.
const launch = () => chromium.launch({ args: ['--no-proxy-server', '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1'] });

const visitor = async (browser, options = {}) => {
    const context = await browser.newContext({ viewport: { width: options.width || 1440, height: options.height || 1000 }, reducedMotion: 'reduce', ...options.context });
    await context.route((url) => !url.href.startsWith(BASE) && /^https?:/.test(url.protocol), (route) => route.abort());
    // The glass of the panel is drawn by the processor here, over and over. It is put back for a picture.
    await context.addInitScript(() => document.addEventListener('DOMContentLoaded', () => {
        const plain = document.createElement('style');
        plain.id = 'plain-while-testing';
        plain.textContent = '*,*::before,*::after{backdrop-filter:none!important;-webkit-backdrop-filter:none!important;filter:none!important;box-shadow:none!important;animation:none!important;transition:none!important}';
        document.head.append(plain);
    }));
    const page = await context.newPage();
    page.setDefaultTimeout(180000);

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

/** Fills the fields of one form and sends it with its own button. A password field is the panel asking who is there. */
const send = async (page, form, fields = {}, button = 'button[type=submit]') => {
    const box = page.locator(form).first();
    if (!await box.count()) throw new Error(`${page.who} is not offered the form ${form} on ${page.url()}`);

    for (const [name, value] of Object.entries(fields)) {
        const field = box.locator(`[name="${name}"]:not([type=hidden])`).first();
        const kind = await field.evaluate((element) => element.type);
        if (kind === 'select-one') await field.selectOption(value);
        else if (kind === 'checkbox') await box.locator(`[name="${name}"][value="${value === true ? 1 : value}"]`).check({ force: true });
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
    await page.screenshot({ path: path.join(SHOTS, `${name}.png`), fullPage: isFull });
};

module.exports = { BASE, PASSWORD, SHOTS, launch, visitor, signIn, go, isThere, send, said, shot };
