/*
 * What a merchant's day does to an editor: values outside the bounds, a bad address, a second window, no network, leaving in the middle, files that are no pictures and very large ones.
 *
 *   node tests/Browser/theme-builder/edges.js
 *
 * Works in a theme of its own. Run it after `journey.js publish`, which looks whether any other theme changed.
 */
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { BASE, OUT, signIn, write } = require('./lib');

const PHP = process.env.STUDIO_PHP || 'php';
const { version } = JSON.parse(execFileSync(PHP, ['tests/Browser/theme-builder/shop.php', 'prepare'], { encoding: 'utf8' }).trim().split('\n').pop());
const EDITOR = `${BASE}/admin/theme/builder?version=${version}&page=home`;

(async () => {
    const { browser, context, page } = await signIn({ viewport: { width: 1600, height: 950 } });
    const steps = {};
    const step = async (name, work) => {
        try { const answer = await work(); steps[name] = answer === true ? 'yes' : answer; } catch (error) { steps[name] = `no: ${error.message.split('\n')[0].slice(0, 220)}`; await page.screenshot({ path: path.join(OUT, `fail-edge-${name}.png`) }).catch(() => {}); }
        console.log(`${name}: ${steps[name]}`);
    };
    const need = (truth, words) => { if (!truth) throw new Error(words); return true; };
    const settled = async (one = page) => {
        await one.waitForTimeout(1100);
        await one.waitForFunction(() => { const root = document.querySelector('.tb-app'); return root.dataset.busy === '0' && !root.classList.contains('has-unsaved'); }, null, { timeout: 30000 });
    };
    const opened = async (one = page) => {
        await one.goto(EDITOR, { waitUntil: 'load', timeout: 90000 });
        await one.waitForFunction(() => window.themeBuilder && document.querySelector('.tb-app').dataset.busy === '0');
        await one.locator('#tb-structure .tb-item').first().locator('.tb-item__label').click();
        // Empty space has nothing to write: its height is with the design.
        await one.click('#tb-tabs [data-tab=design]');
        await one.locator('#tb-inspector [data-key=height]').waitFor();
    };
    const height = (one = page) => one.locator('#tb-inspector [data-key=height]');
    const type = async (value, one = page) => { await height(one).fill(String(value)); };
    const bounds = () => height().evaluate((node) => [node.min, node.max].map(Number));
    const reads = async (value) => { await opened(); const now = await height().inputValue(); return need(now === String(value), `${now} for ${value}`); };

    await opened();
    const [low, high] = await bounds();
    await step('a number above and below its bounds is brought inside', async () => {
        await type(high * 9); await height().press('Tab'); await settled(); await reads(high);
        // A minus is not even taken in where nothing is below zero.
        await type(low - 50); need(Number(await height().inputValue()) >= low, 'a number below the lowest one stands in the field');
        return true;
    });
    await step('a change made while a request is under way is not lost', async () => {
        await page.route('**/admin/theme/**', async (route) => { if (route.request().method() === 'POST') await new Promise((go) => setTimeout(go, 1200)); await route.continue(); });
        await type(31); await page.waitForTimeout(1000); await type(32);
        await page.waitForTimeout(3500); await page.unroute('**/admin/theme/**'); await settled();
        return reads(32);
    });
    await step('without a network the change waits and is sent when it is back', async () => {
        await context.setOffline(true);
        await type(41); await page.waitForTimeout(1500);
        const said = (await page.textContent('#tb-status')).trim();
        need(await page.locator('.tb-app.has-unsaved').count(), 'nothing says that it is not saved');
        await context.setOffline(false); await settled();
        await reads(41);
        return `yes, meanwhile: ${said}`;
    });
    const failing = (route) => (route.request().method() === 'POST' ? route.fulfill({ status: 500, contentType: 'application/json', body: '{}' }) : route.continue());
    const isKept = async (value) => {
        await page.waitForTimeout(1500);
        need(await page.locator('.tb-app.has-unsaved').count(), 'nothing says that it is not saved');
        return need(await height().inputValue() === String(value), 'the change is gone from the field');
    };
    await step('a server that fails is said, and the change is kept', async () => {
        await page.route('**/admin/theme/**', failing);
        try { await type(43); await isKept(43); } finally { await page.unroute('**/admin/theme/**', failing); }
        await type(44); await settled();
        return reads(44);
    });
    await step('it is kept as well when the section was still being read', async () => {
        await opened();
        const slowly = async (route) => { if (route.request().method() === 'GET') { await new Promise((go) => setTimeout(go, 1200)); await route.continue(); } else await failing(route); };
        await page.route('**/admin/theme/**', slowly);
        try {
            await page.locator('#tb-structure .tb-item').first().locator('.tb-item__label').click();
            await type(46); await page.waitForTimeout(2500); await isKept(46);
        } finally { await page.unroute('**/admin/theme/**', slowly); }
        await type(47); await settled();
        return reads(47);
    });
    await step('leaving at once keeps the last change', async () => { await type(52); return reads(52); });
    await step('closing the tab at once keeps the last change', async () => {
        const other = await context.newPage();
        await opened(other); await type(57, other); await other.close(); await page.waitForTimeout(1500);
        return reads(57);
    });
    for (const [name, theirs, button, kept] of [['the other window keeps its change', 61, -1, null], ['mine is written once I say so', 62, 0, '66']]) {
        await step(`two windows on one draft: ${name}`, async () => {
            await opened();
            const other = await context.newPage();
            await opened(other); await type(theirs, other); await settled(other); await other.close();
            await type(66);
            const dialog = page.locator('.ts-ask');
            await dialog.waitFor({ timeout: 10000 });
            const labels = await dialog.locator('button').allTextContents();
            const seen = await context.newPage(); await opened(seen); const meanwhile = await height(seen).inputValue(); await seen.close();
            need(meanwhile === String(theirs), `written before anybody answered: ${meanwhile}`);
            await dialog.locator('button').nth(button).click(); await page.waitForTimeout(2500);
            await reads(await page.locator('.ts-ask').count() ? 'an answer' : kept || String(theirs));
            return `yes, asked with: ${labels.join(' / ')}`;
        });
    }
    await step('an address that is no link is refused', async () => {
        await page.click('#tb-open-picker');
        await page.click('.tb-card[data-type="banner_strip"]'); await settled();
        const link = page.locator('#tb-inspector [data-field=link], #tb-inspector [data-field=button_link]').first();
        await page.click('#tb-tabs [data-tab=content]');
        await link.waitFor();
        const field = await link.getAttribute('data-field');
        const refused = [];
        for (const bad of ['javascript:alert(1)', 'data:text/html,<script>1</script>', '//elsewhere.example/x"><script>']) {
            await link.locator('.tb-link > select').first().selectOption('url');
            await link.locator('.tb-link > input[type="text"]').first().fill(bad); await page.waitForTimeout(900);
            await settled();
            const id = await page.evaluate(() => window.themeBuilder.section());
            await page.reload({ waitUntil: 'load' }); await page.waitForFunction(() => window.themeBuilder);
            await page.locator(`#tb-structure .tb-item[data-id="${id}"] .tb-item__label`).click(); await link.waitFor();
            const now = await page.locator(`#tb-inspector [data-key="${field}"]`).inputValue();
            need(!/javascript|data:|<|elsewhere/i.test(now), `${bad} was kept as ${now}`);
            const shown = await page.frameLocator('#tb-frame').locator(`[data-tb-section="${id}"]`).first().innerHTML().catch(() => '');
            need(!/javascript:|<script>1|elsewhere/.test(shown), `${bad} reached the page`);
            refused.push(bad.slice(0, 12));
        }
        return true;
    });
    const files = path.join(OUT, 'files');
    fs.mkdirSync(files, { recursive: true });
    fs.writeFileSync(path.join(files, 'page.php'), '<?php echo 1;');
    fs.writeFileSync(path.join(files, 'picture.jpg'), '<?php echo 1;');
    fs.writeFileSync(path.join(files, 'drawing.svg'), '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>');
    execFileSync(PHP, ['-r', `$i = imagecreatetruecolor(5000, 3300); for ($n = 0; $n < 400; $n++) imagefilledellipse($i, rand(0, 5000), rand(0, 3300), 700, 700, rand(0, 0xffffff)); imagejpeg($i, '${path.join(files, 'large.jpg')}', 88);`]);
    const picture = page.locator('#tb-inspector [data-field=image]').first();
    await step('a file that is no picture is refused', async () => {
        await picture.locator('.tb-image__actions button').nth(1).click(); await page.locator('.tb-media-item').first().waitFor().catch(() => {});
        const before = await page.locator('.tb-media-item').count();
        for (const name of ['page.php', 'picture.jpg', 'drawing.svg']) {
            await page.setInputFiles('#tb-file', path.join(files, name)); await page.waitForTimeout(2500);
            need(await page.locator('.tb-media-item').count() === before, `${name} was taken in`);
        }
        return `yes, told: ${(await page.textContent('#ts-media-said')).trim()}`;
    });
    await step('a very large picture is taken in and the page stays as wide as it was', async () => {
        await page.setInputFiles('#tb-file', path.join(files, 'large.jpg')); await page.waitForTimeout(9000);
        await page.click('#ts-media-use'); await settled(); await page.waitForTimeout(2500);
        const section = await page.evaluate(() => window.themeBuilder.section());
        const drawn = page.frameLocator('#tb-frame').locator(`[data-tb-section="${section}"] img`).first();
        await drawn.waitFor({ timeout: 30000 });
        const { set, over } = await drawn.evaluate((node) => ({ set: node.getAttribute('srcset') || '', over: document.documentElement.scrollWidth - innerWidth }));
        need(over <= 1, `the page is ${over}px wider than the screen`);
        need(set.split(',').length > 1, 'no smaller copies are offered to the browser');
        return `yes, in ${set.split(',').length} sizes`;
    });
    await step('a picture that cannot be fetched leaves the page standing', async () => {
        const shop = await context.newPage();
        await shop.route(/\.(webp|jpe?g|png)(\?|$)/, (route) => route.abort());
        await shop.goto(await page.getAttribute('#tb-frame', 'src'), { waitUntil: 'load' });
        const facts = await shop.evaluate(() => ({ sections: [...document.querySelectorAll('[data-tb-section]')].filter((one) => one.offsetHeight > 0).length, over: document.documentElement.scrollWidth - innerWidth }));
        await shop.close();
        return need(facts.sections >= 2 && facts.over <= 1, JSON.stringify(facts));
    });
    write('edges.json', steps);
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
