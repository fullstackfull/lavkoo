#!/usr/bin/env node
/**
 * Presses the entries of the panels' menus as a person does and looks at where each one leads.
 *
 *   node scripts/validation/menus.js <admin|vendor> --base=http://127.0.0.1:8420 --email=… --password=… --items=<json> --out=<file> [--part=1/2]
 *
 * `--items` is a list of { id, label: […], url, source }: the entries of the inventory with the address the router gives them. An entry is looked
 * for on the panel's home, and an entry of a menu inside a page on the page it leads to and on those beside it. The link that leads there is
 * pressed; written down are its words, whether it could be seen, what was reached, the title of what was reached, and whether the menu marks it.
 */
const fs = require('fs');
const { chromium } = require('playwright');

const role = process.argv[2];
const options = Object.fromEntries(process.argv.slice(3).map((argument) => argument.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const base = options.base.replace(/\/$/, '');
if (!/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) {
    process.exit(2);
}
const [part, parts] = (options.part || '1/1').split('/').map(Number);
const entries = JSON.parse(fs.readFileSync(options.items, 'utf8')).filter((entry) => entry.url && (role === 'vendor') === (entry.surface === 'vendor')).filter((_, at) => at % parts === part - 1);
const pathOf = (address) => { const url = new URL(address, base); url.searchParams.sort(); return url.pathname.replace(/\/$/, '') + url.search; };

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    await context.route((url) => !url.href.startsWith(base) && !/^(data|blob):/.test(url.href), (route) => route.abort());
    const page = await context.newPage();
    const enter = async () => {
        await page.goto(base + (role === 'admin' ? '/login/admin' : '/vendor/auth/login'));
        await page.locator('[name=email]:visible').first().fill(options.email);
        await page.locator('[name=password]:visible').first().fill(options.password);
        await page.locator('[name=password]:visible').first().press('Enter');
        await page.waitForURL((url) => !/login/.test(url.pathname), { timeout: 60000 });
    };
    await enter();
    const home = page.url();
    let errors = [];
    page.on('pageerror', (error) => /Failed to fetch|NetworkError|AbortError/.test(error.message) || errors.push(error.message.slice(0, 200)));
    const linkTo = (target) => page.evaluate(({ target, base }) => {
        document.querySelectorAll('[data-the-entry]').forEach((one) => one.removeAttribute('data-the-entry'));
        const same = (address) => { try { const url = new URL(address, base); url.searchParams.sort(); return url.pathname.replace(/\/$/, '') + url.search === target; } catch { return false; } };
        const links = [...document.querySelectorAll('a[href]')].filter((link) => same(link.href) && !link.closest('table, .breadcrumb'));
        const inTheMenu = links.find((link) => link.closest('aside, nav, [class*=side], [class*=menu], [class*=rail], [class*=tab]')) || links[0];
        if (!inTheMenu) {
            return null;
        }
        inTheMenu.setAttribute('data-the-entry', '');
        const isShown = () => inTheMenu.getClientRects().length > 0 && getComputedStyle(inTheMenu).visibility !== 'hidden';
        const wasShown = isShown();
        for (let at = inTheMenu.parentElement; at && !isShown(); at = at.parentElement) {
            at.hidden = false;
            at.classList.remove('d-none');
            at.classList.add('show', 'active', 'open');
            if (getComputedStyle(at).display === 'none') { at.style.display = 'block'; }
        }
        return { words: inTheMenu.innerText.replace(/\s+/g, ' ').trim().slice(0, 80), wasShown };
    }, { target, base });
    for (const entry of entries) {
        const target = pathOf(entry.url);
        const fact = { id: entry.id, label: entry.label, target };
        errors = [];
        try {
            await page.goto(home, { waitUntil: 'load', timeout: 60000 });
            let link = await linkTo(target);
            fact.from = 'the home of the panel';
            if (!link) {
                await page.goto(base + target, { waitUntil: 'load', timeout: 60000 });
                link = await linkTo(target);
                fact.from = 'the menu of its own page';
            }
            if (!link) {
                fact.absent = true;
            } else {
                Object.assign(fact, link);
                const [answer] = await Promise.all([page.waitForResponse((response) => response.request().isNavigationRequest() && response.frame() === page.mainFrame(), { timeout: 60000 }), page.evaluate(() => document.querySelector('[data-the-entry]').click())]);
                await page.waitForLoadState('load', { timeout: 60000 });
                fact.status = answer.status();
                fact.reached = pathOf(page.url());
                fact.showed = answer.headers()['x-showed'];
                Object.assign(fact, await page.evaluate(({ target, base }) => {
                    const heading = [...document.querySelectorAll('main h1, main h2, .content h1, .content h2, h1, h2')].find((one) => one.getClientRects().length > 0);
                    const own = [...document.querySelectorAll('a[href]')].filter((link) => { const url = new URL(link.href, base); url.searchParams.sort(); return url.pathname.replace(/\/$/, '') + url.search === target; });
                    return { heading: heading?.innerText.replace(/\s+/g, ' ').trim().slice(0, 80), title: document.title.slice(0, 80), marked: own.some((link) => /(^|\s)(active|is-active|current|show)(\s|$)/.test(`${link.className} ${link.parentElement?.className} ${link.closest('li')?.className || ''}`) || link.getAttribute('aria-current')), length: document.body.innerText.length };
                }, { target, base }));
            }
        } catch (error) {
            fact.stopped = error.message.split('\n')[0].slice(0, 200);
        }
        fact.errors = errors.slice(0, 2);
        fs.appendFileSync(options.out, JSON.stringify(fact) + '\n');
        if (/login/.test(page.url())) {
            await enter();
        }
    }
    await browser.close();
})();
