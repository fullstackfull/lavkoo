// What the checks of the shopper could not reach, and why, written beside what they did.
//
//   node tests/Browser/validation/e2-not-reached.js      (writes docs/final-validation/results/e2-not-reached.jsonl anew)
const fs = require('fs');
const path = require('path');
const { Validation } = require('../../../scripts/validation/lib.js');

const EVERY = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'EG', 'SY'];
fs.rmSync(path.resolve(__dirname, '../../../docs/final-validation/results/e2-not-reached.jsonl'), { force: true });
const found = new Validation('e2-not-reached', { role: 'customer', browser: 'chromium', device: 'desktop 1440' });
const address = (list) => list.map(([method, url]) => found.address(method, url)).filter(Boolean);
const payment = address([['POST', '/customer/web-payment-request'], ['GET', '/checkout-payment']]);

for (const market of EVERY) {
    if (['KW', 'BH', 'OM', 'EG', 'SY'].includes(market)) {
        found.add(payment, 'Paying by card', 'BLOCKED — EXTERNAL DEPENDENCY', { market, reason: 'No payment provider is agreed for the money of this market, so the shop offers none and the stand-in answers for none. That the card is not offered here was checked.' });
    } else {
        found.add(payment, 'Paying by card at the real provider', 'BLOCKED — EXTERNAL DEPENDENCY', { market, reason: 'The world has a stand-in for the provider. The real one needs its test account.' });
    }
    if (market !== 'SA') {
        found.add(address([['GET', '/loyalty']]), 'Points for an order and their exchange', 'NOT APPLICABLE — WITH REASON', { market, reason: 'The world has a points programme in SA only. That this market gives and shows none of the points of SA was checked.' });
    }
    for (const browser of ['firefox', 'webkit']) {
        found.add(address([['GET', '/'], ['GET', '/shop-cart'], ['POST', '/checkout-complete']]), `The main purchase in ${browser}`, 'NOT TESTED', { market, browser, reason: 'The browser is not installed on the machine of the tests.' });
    }
}
