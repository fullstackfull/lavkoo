// The parts no screen of a running shop shows at every moment, each on its own with the scripts the panels and the shop load: a drawer is closed,
// a selection is forgotten, the search of the panel asks for what is typed, and the shop turns dark and is dark on the next visit.
//
//   PLAYWRIGHT=$(npm root -g)/playwright node i1-the-parts-that-open-and-close.js        (no server is asked for anything)
const { execFileSync } = require('child_process');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');

const root = path.join(__dirname, '../../..');
const drawn = execFileSync('php', [path.join(__dirname, 'draw-the-parts.php')], { encoding: 'utf8' });
const address = 'http://127.0.0.1/parts';
const wrong = [];
const check = (what, expected, actual) => {
    const right = JSON.stringify(expected) === JSON.stringify(actual);
    console.log(`${right ? 'ok   ' : 'WRONG'} ${what}: ${JSON.stringify(actual)}`);
    if (!right) wrong.push(what);
};

(async () => {
    const browser = await chromium.launch({ args: ['--no-proxy-server', '--host-resolver-rules=MAP * ~NOTFOUND'] });
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const searched = [];
    await context.route('**/*', (route) => {
        const asked = new URL(route.request().url());
        if (asked.href === address) return route.fulfill({ contentType: 'text/html', body: drawn });
        if (/^\/public\/assets\/[\w/.-]+\.js$/.test(asked.pathname) && !asked.pathname.includes('..')) return route.fulfill({ path: path.join(root, asked.pathname) });
        if (asked.pathname !== '/admin/v2/advanced-search') return route.abort();
        const word = asked.searchParams.get('keyword') || '';
        searched.push(`${route.request().method()} ${word}`);
        const found = (word ? ['first', 'second'] : ['of-late']).map((name) => `<div class="search-item-wrapper"><a class="search-list-item" href="#${name}">${name} ${word}</a></div>`).join('');
        return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ htmlView: `<div class="search-list">${found}</div>` }) });
    });
    const page = await context.newPage();
    const faults = [];
    page.on('pageerror', (fault) => faults.push(fault.message));
    const open = async () => {
        await page.goto(address);
        for (const sheet of ['kohl/css/console.css', 'lavkoo-panels/css/panels.css']) await page.addStyleTag({ path: path.join(root, 'public/assets', sheet) });
        for (const script of ['kohl/js/kohl.js', 'lavkoo-panels/js/panels.js', 'lavkoo-panels/js/motion.js', 'lavkoo-panels/js/areas/centre.js', 'lavkoo/js/signature.js']) await page.addScriptTag({ path: path.join(root, 'public/assets', script) });
    };
    const shown = (selector) => page.locator(selector).isVisible();
    await open();

    await page.click('#open-edit');
    const edit = () => page.locator('#edit').evaluate((one) => one.classList.contains('is-open'));
    const before = await edit();
    await page.waitForTimeout(500);
    await page.click('#edit [data-k-drawer-close]');
    check('the drawer of the panel opens and its button closes it', [true, false], [before, await edit()]);
    await page.waitForTimeout(500);

    const chosen = async () => [await shown('[data-k-bulk]'), await page.locator('[data-k-bulk-count]').innerText().catch(() => ''), await page.locator('[data-k-chosen]').inputValue()];
    await page.locator('[data-k-row-select]').nth(0).check();
    await page.locator('[data-k-row-select]').nth(1).check();
    await page.waitForTimeout(400);
    const two = await chosen();
    await page.locator('[data-k-row-select]').nth(1).uncheck();
    await page.locator('[data-k-row-select]').nth(0).click();
    await page.locator('[data-k-row-select]').nth(0).check();
    await page.locator('[data-k-row-select]').nth(2).click({ modifiers: ['Shift'] });
    await page.waitForTimeout(400);
    const range = await chosen();
    await page.click('[data-k-choose-none]');
    await page.waitForTimeout(400);
    const none = await chosen();
    check('rows are chosen one by one or as a range with Shift, and are forgotten together', [[true, '2', '101,102'], [true, '3', '101,102,103'], [false, '']], [two, range, [none[0], none[2]]]);

    const mode = () => page.evaluate(() => [document.documentElement.dataset.lkMode || 'light', document.querySelector('[data-lk-toggle="mode"]').getAttribute('aria-pressed'), localStorage.getItem('lk-mode')]);
    const light = await mode();
    await page.locator('[data-lk-toggle="mode"]').evaluate((one) => one.click());
    await page.waitForTimeout(900);
    const dark = await mode();
    await page.locator('[data-lk-toggle="mode"]').evaluate((one) => one.click());
    await page.waitForTimeout(900);
    check('the shop turns dark, remembers it, and turns light again', [['light', 'false'], ['dark', 'true', 'dark'], ['light', 'false', 'light']], [light.slice(0, 2), dark, await mode()]);

    await page.click('#v2-header-search');
    await page.waitForSelector('#advanceSearchModal.show');
    const ofLate = (await page.locator('#searchResults').innerText()).trim();
    await page.waitForTimeout(400);
    await page.locator('#advance-search-input-global').pressSequentially('orders', { delay: 20 });
    await page.waitForFunction(() => document.querySelector('#searchResults').innerText.includes('orders'));
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    check('the search of the panel opens with what was looked for of late, asks once for what is typed, and Enter opens the one that is marked and sends no form', ['of-late', ['GET ', 'GET orders'], `${address}#second`], [ofLate, searched, page.url()]);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(500);
    check('Escape closes the search', false, await shown('#advanceSearchModal'));

    check('no script failed', [], faults);
    await browser.close();
    process.exit(wrong.length ? 1 : 0);
})();
