// The shop a visitor without a choice is shown is moved from market to market in the panel, and nothing may change its owner by it: what every row belongs to is written down before and after.
//
//   WORLD_PASSWORD=... WORLD_ARTISAN=/path/to/a/script/that/runs/artisan/in/the/world node tests/Browser/validation/default-market.js [EG KW SY]
const { execFileSync } = require('child_process');
const { BASE, launch, signIn, go, send, shot } = require('./lib');

const owners = () => execFileSync(process.env.WORLD_ARTISAN, ['world:owners'], { maxBuffer: 64 * 1024 * 1024 }).toString().split('\n')
    // What the change itself writes: who asked for it, and the pages that were looked at meanwhile.
    .filter((line) => line && !/^(audit_logs|analytics_|visitor|monitoring_|cache|jobs|sessions|failed_jobs|oauth_|telemetry_)/.test(line));

// The goods of the test world carry their market at the end of their address.
const marketsOf = (text) => [...new Set([...text.matchAll(/-([a-z]{2})\d{5}\b/g)].map(([, market]) => market.toUpperCase()))].join('+') || 'no goods';

const shopWithoutAChoice = async () => {
    const [page, goods] = await Promise.all([fetch(`${BASE}/`, { redirect: 'manual' }), fetch(`${BASE}/api/v1/products/latest?limit=20&offset=1&guest_id=1`, { headers: { Accept: 'application/json' } })]);

    return `the site answers ${page.status} with goods of ${marketsOf(await page.text())}, the app without a choice gets goods of ${marketsOf(await goods.text())}`;
};

(async () => {
    const browser = await launch();
    const page = await signIn(browser, 'markets2');
    const before = owners();
    let faults = 0;
    const compare = (moment) => {
        const after = owners();
        const different = [...before.filter((line) => !after.includes(line)).map((line) => `- ${line}`), ...after.filter((line) => !before.includes(line)).map((line) => `+ ${line}`)];
        faults += different.length;
        console.log(`${moment}: ${before.length} owners of rows compared, ${different.length} changed${different.length ? `\n  ${different.slice(0, 12).join('\n  ')}` : ''}`);
    };
    console.log('before', await shopWithoutAChoice());

    for (const market of process.argv.slice(2).length ? process.argv.slice(2) : ['EG', 'KW', 'SY']) {
        await go(page, '/admin/storefronts');
        console.log(market, await send(page, `form[action$="/admin/storefronts/${market}/default"]`, { reason: `Test: ${market} is shown first` }));
        console.log(market, await shopWithoutAChoice());
        await go(page, '/admin/storefronts');
        await shot(page, `default-${market}`);
        compare(`after ${market} became the first`);
    }
    await go(page, '/admin/storefronts');
    console.log('withdrawn', await send(page, 'form[action$="/default/withdraw"]', { reason: 'Test: back to the first shop' }));
    console.log('after', await shopWithoutAChoice());
    compare('after it was withdrawn');
    await browser.close();
    process.exit(faults ? 1 : 0);
})().catch((fault) => { console.error(fault.message); process.exit(1); });
