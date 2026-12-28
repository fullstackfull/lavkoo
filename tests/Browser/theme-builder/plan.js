/*
 * A change that is planned: a draft gets a day from the screen of the themes, the day is taken back, a day that has passed is refused, and when the hour strikes
 * the version is published while the shop goes on showing its own theme. In the theme of the acceptance run, in the market STUDIO_MARKET names.
 *
 *   node tests/Browser/theme-builder/plan.js
 */
const { execFileSync } = require('child_process');
const { BASE, read, signIn, write } = require('./lib');

const shop = (...of) => JSON.parse(execFileSync(process.env.STUDIO_PHP || 'php', ['tests/Browser/theme-builder/shop.php', ...of.map(String)], { encoding: 'utf8' }).trim().split('\n').pop());
const market = process.env.STUDIO_MARKET || 'SA';
const { theme } = read('world.json');

(async () => {
    const { browser, page } = await signIn({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    page.on('dialog', (dialog) => dialog.accept());
    await page.addLocatorHandler(page.locator('#popup-modal.show'), (box) => box.locator('button, a').first().click());
    const steps = {};
    const step = async (name, work) => { try { steps[name] = await work(); } catch (error) { steps[name] = `no: ${error.message.split('\n')[0].slice(0, 240)}`; } console.log(`${name}: ${JSON.stringify(steps[name])}`); };
    const { version } = shop('draft', theme);
    const themes = () => page.goto(`${BASE}/admin/theme?storefront=${market}`, { waitUntil: 'load', timeout: 90000 });
    const said = () => page.evaluate(() => [...document.querySelectorAll('.toast, .toast-item, [class*="toast"]')].map((one) => one.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean)[0] || '');
    // The screen offers the day only while the clock of the server runs, which a test shop may not have; what the form sends is sent then without it.
    let how = 'by the form of the screen';
    const plan = async (fields) => {
        await themes();
        const form = page.locator(`form[action$="version/schedule"]:has(input[name=version_id][value="${version}"])${'cancel' in fields ? ':has([name=cancel])' : ':has([name=publish_at])'}`).first();
        const going = page.waitForNavigation({ waitUntil: 'load', timeout: 60000 });
        if (await form.count()) await form.evaluate((node, values) => { Object.entries(values).forEach(([name, value]) => { node.querySelector(`[name="${name}"]`).value = value; }); node.submit(); }, fields);
        else { how = 'as the form sends it: the clock of this server does not run'; await page.evaluate(([address, values]) => { const form = document.createElement('form'); form.method = 'post'; form.action = address; Object.entries({ _token: document.querySelector('meta[name=_token], meta[name=csrf-token]').content, ...values }).forEach(([name, value]) => form.append(Object.assign(document.createElement('input'), { type: 'hidden', name, value }))); document.body.append(form); form.submit(); }, [`${BASE}/admin/theme/version/schedule`, { version_id: version, ...fields }]); }
        await going;
        return { at: shop('planned', theme).at, said: await said() };
    };
    const day = (days) => new Date(Date.now() + days * 864e5).toISOString().slice(0, 16);

    await step('a draft gets a day', () => plan({ publish_at: day(20) }));
    await step('the screen says which day', async () => page.evaluate((id) => { const chain = [...document.querySelectorAll('.k-chain, .k-chain *')].find((one) => one.textContent.includes(`#${id}`)); return (document.querySelector('.k-going__when') || chain)?.textContent.replace(/\s+/g, ' ').trim().slice(0, 160) || 'nothing'; }, version));
    await step('the day is taken back', () => plan({ cancel: '1' }));
    await step('a day that has passed is refused', () => plan({ publish_at: day(-2) }));
    await step('it is given a day again', () => plan({ publish_at: day(1) }));
    await step('the hour strikes', async () => shop('due', theme));
    write('plan.json', { how, ...steps });
    console.log(how);
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
