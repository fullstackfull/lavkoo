// Every market is taken through the states a storefront can be in, in the panel, and after every step a visitor opens its shop and a customer tries to buy there over HTTP.
// What is expected is written beside each step, and one answer that is not the expected one makes the script fail at the end.
//
//   WORLD_PASSWORD=... node tests/Browser/validation/states-of-the-markets.js [SA AE KW QA BH OM EG SY] [--only-open]
//
// It begins with markets that are still drafts, and what is bought stays in the books: go back to a snapshot after it. --only-open opens the markets and buys nothing.
const fs = require('fs');
const path = require('path');
const { BASE, SHOTS, launch, signIn, go, send, shot } = require('./lib');
const shopper = require('./shopper');

const STARTED_IN = 'SA';
const PATHS = { SA: '/', AE: '/ae', KW: '/kw', QA: '/qa', BH: '/bh', OM: '/om', EG: '/eg', SY: '/sy' };
// The tax of a market that was added is written in the panel; the ones the platform shipped with take theirs from a command.
const TAX = { EG: ['VAT', 14], SY: ['Test levy', 0] };

const rows = [];

const shopOf = async (market) => {
    const answer = await fetch(BASE + PATHS[market], { redirect: 'manual', headers: { Accept: 'text/html' } });

    return `${answer.status}${answer.headers.get('location') ? ` to ${answer.headers.get('location').replace(BASE, '')}` : ''}`;
};

const look = async (market, step, expected, panel = '') => {
    const token = await shopper.signIn(market);
    const sale = await shopper.buy(market, token);
    const row = { market, step, panel, shop: await shopOf(market), sale: sale.orders.length ? 'sold' : 'refused', said: `${sale.step}: ${sale.answer}` };
    row.isAsExpected = row.sale === expected.sale && row.shop.startsWith(expected.shop);
    rows.push(row);
    console.log(`${row.isAsExpected ? 'ok   ' : 'FAULT'} ${market} ${step.padEnd(22)} shop ${row.shop.padEnd(16)} ${row.sale.padEnd(8)} ${row.said}${panel ? `   panel: ${panel}` : ''}`);
};

const move = async (page, market, step, fields) => {
    await go(page, '/admin/storefronts');
    const answer = await send(page, `form[action$="/admin/storefronts/${market}/${step}"]`, { reason: `Test of the states (${step})`, ...fields });
    await go(page, '/admin/storefronts');
    const state = await page.locator(`#storefront-${market}`).getAttribute('data-state');

    return `${answer} [${state}]`;
};

const stopsOf = async (page, market, isDefault) => {
    const stops = [['browse_only', { sale: 'refused', shop: '200' }], ['maintenance', { sale: 'refused', shop: '503' }], ['redirect', { sale: 'refused', shop: '30' }]];
    for (const [mode, expected] of isDefault ? stops.slice(0, 1) : stops) {
        await look(market, `paused, ${mode}`, expected, await move(page, market, 'pause', { mode, message: 'A test of the shop. / تجربة للمتجر.' }));
        if (market === 'KW' || market === 'EG') await shot(page, `state-${market}-${mode}`);
    }
    await look(market, 'active again', { sale: 'sold', shop: '200' }, await move(page, market, 'resume'));
};

/** A market that is active loses one thing it needs: its tax is changed, so the approval no longer holds. Then the change is approved. */
const withoutAnApprovedTax = async (writer, approver, market) => {
    const address = `/admin/storefronts/${market}/market/company_and_tax`;
    await go(writer, address);
    const written = await send(writer, 'form[action$="/tax"]', { type: 'order_wise', 'rates[0][name]': TAX[market][0], 'rates[0][rate]': TAX[market][1] + 1 });
    await look(market, 'active, tax unapproved', { sale: 'refused', shop: '200' }, written);
    await go(writer, address);
    await send(writer, 'form[action$="/tax"]', { type: 'order_wise', 'rates[0][name]': TAX[market][0], 'rates[0][rate]': TAX[market][1] });
    await go(approver, address);
    const approved = await send(approver, 'form[action$="/tax/approve"]', { confirmed_by: 'Test tax office', reference: `TEST-TAX-${market}-2` });
    await look(market, 'active, tax approved', { sale: 'sold', shop: '200' }, approved);
};

/** One of its legal texts is taken out of force, and a new one is written, approved and published. */
const withoutALegalText = async (writer, approver, market) => {
    const address = `/admin/storefronts/${market}/legal-texts`;
    await go(approver, address);
    await look(market, 'active, a text revoked', { sale: 'refused', shop: '200' }, await send(approver, 'form[action$="/revoke"]', { reason: 'Test of the states' }));
    const missing = (await approver.locator('[data-required][data-in-force="no"]').first().getAttribute('data-required')).split('.');
    await go(writer, address);
    await send(writer, 'form[action$="/legal-texts"]', { document_type: missing[0], locale: missing[1], template: 'Template' });
    await send(writer, 'form[action$="/edit"]', { body: missing[1] === 'ar' ? 'نص تجريبي جديد لعالم اختبار، وليس وثيقة قانونية.' : 'A new test text of a test world. It is no legal document.' });
    await go(approver, address);
    await send(approver, 'form[action$="/approve"]');
    await look(market, 'active, a new text', { sale: 'sold', shop: '200' }, await send(approver, 'form[action$="/publish"]'));
};

(async () => {
    const browser = await launch();
    const [markets, legal, approver] = [await signIn(browser, 'markets'), await signIn(browser, 'legal'), await signIn(browser, 'approver')];

    const asked = process.argv.slice(2).filter((word) => PATHS[word]);
    for (const market of asked.length ? asked : Object.keys(PATHS)) {
        try {
            if (process.argv.includes('--only-open')) {
                if (market !== STARTED_IN) console.log(market, await move(markets, market, 'ready'), await move(markets, market, 'activate', { reference: `TEST-OPEN-${market}` }));
                continue;
            }
            if (market !== STARTED_IN) {
                await look(market, 'draft', { sale: 'refused', shop: '' });
                await look(market, 'ready', { sale: 'refused', shop: '' }, await move(markets, market, 'ready'));
                await look(market, 'active', { sale: 'sold', shop: '200' }, await move(markets, market, 'activate', { reference: `TEST-OPEN-${market}` }));
                if (TAX[market]) await withoutAnApprovedTax(legal, approver, market);
                await withoutALegalText(legal, approver, market);
            } else {
                await look(market, 'active', { sale: 'sold', shop: '200' });
            }
            await stopsOf(markets, market, market === STARTED_IN);
        } catch (fault) {
            rows.push({ market, step: 'stopped', isAsExpected: false, said: fault.message });
            console.log(`FAULT ${market} stopped: ${fault.message}`);
        }
    }
    await go(markets, '/admin/storefronts');
    await shot(markets, 'state-all');
    fs.writeFileSync(path.join(SHOTS, `states-${Date.now()}.json`), JSON.stringify(rows, null, 1));
    await browser.close();
    const faults = rows.filter((row) => !row.isAsExpected).length;
    console.log(`${rows.length} steps, ${faults} not as expected`);
    process.exit(faults ? 1 : 0);
})().catch((fault) => { console.error(fault.message); process.exit(1); });
