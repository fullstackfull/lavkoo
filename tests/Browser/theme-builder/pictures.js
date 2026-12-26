/*
 * The small picture of each component in the library of the studio, taken of its own sample.
 *
 *   node tests/Browser/theme-builder/pictures.js [component,component]     then: php tests/Browser/theme-builder/pictures.php
 */
const path = require('path');
const fs = require('fs');
const { BASE, OUT, schema, signIn } = require('./lib');

(async () => {
    const plan = schema();
    const only = (process.argv[2] || '').split(',').filter(Boolean);
    const { browser, context, page } = await signIn({ viewport: { width: 1200, height: 900 }, reducedMotion: 'reduce' });
    await page.goto(`${BASE}/admin/theme/builder/components?version=${plan.version}`, { waitUntil: 'domcontentloaded' });
    fs.mkdirSync(path.join(OUT, 'pictures'), { recursive: true });
    for (const { type } of plan.sections) {
        if (only.length && !only.includes(type)) continue;
        const shop = await context.newPage();
        const settings = { shipping_cutoff: { cutoff: '23:59' } }[type] || {};
        await shop.goto(`${BASE}/?studio_version=${plan.version}&component=${type}&trials=${encodeURIComponent(JSON.stringify([{ settings }]))}`, { waitUntil: 'load', timeout: 90000 }).catch(() => {});
        await shop.addStyleTag({ content: 'header,.navbar,.lk-header,[class*="float"],[class*="whats"],#scroll-top,.btn-scroll-top{visibility:hidden!important}*{transition:none!important}.ml-reveal{opacity:1!important;transform:none!important}' });
        const box = await shop.locator('[data-tb-section="-1"]').first().boundingBox().catch(() => null);
        if (box && box.height > 8) {
            // A tall component is shown from its top, a low one in the middle of the picture.
            const width = box.height > 675 ? 1200 : Math.min(1200, Math.max(880, box.height * 16 / 9));
            const height = width * 9 / 16;
            const top = Math.max(0, box.height >= height ? box.y : box.y - (height - box.height) / 2);
            await shop.screenshot({ path: path.join(OUT, 'pictures', `${type}.png`), clip: { x: (1200 - width) / 2, y: top, width, height }, fullPage: true });
        } else console.log(type, 'draws nothing here');
        await shop.close();
    }
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
