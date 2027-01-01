// Egypt and Syria are added to the test world the way an operator adds a country: in the panel, one screen after another, each step by the person whose step it is.
// Nothing of them is written to the database from here. What the panel refuses or does not offer stops the script, and that is a fault of the panel.
//
//   WORLD_PASSWORD=... node tests/Browser/validation/add-the-two-markets.js [EG] [SY] [--from=NUMBER]   (--from goes on at a step after a fault was mended)
const { launch, signIn, go, isThere, send, shot } = require('./lib');

const MARKETS = {
    EG: {
        name: 'Egypt', arabic: 'مصر', path: 'eg', currency: { name: 'Egyptian Pound', symbol: 'E£', code: 'EGP' }, timezone: 'Africa/Cairo', dialling: 20, digits: 10, beginnings: '10 11 12 15', postal: 7, tax: { name: 'VAT', rate: 14 },
        company: 'Invented Beauty Trading Egypt', series: 'TEG', sending: [['Standard delivery', '250'], ['Express delivery', '480']],
    },
    SY: {
        name: 'Syria', arabic: 'سوريا', path: 'sy', currency: { name: 'Syrian Pound', symbol: 'SYP', code: 'SYP' }, timezone: 'Asia/Damascus', dialling: 963, digits: 9, beginnings: '9', postal: '', tax: null,
        company: 'Invented Beauty Trading Syria', series: 'TSY', sending: [['Standard delivery', '60000'], ['Express delivery', '120000']], unit: 'old',
    },
    // Only when it is asked for: a market made from nothing and taken away again (e3-new-market.js).
    JO: {
        name: 'Jordan', arabic: 'الأردن', path: 'jo', currency: { name: 'Jordanian Dinar', symbol: 'JD', code: 'JOD' }, timezone: 'Asia/Amman', dialling: 962, digits: 9, beginnings: '7', postal: 5, tax: { name: 'VAT', rate: 16 }, isExtra: true,
        company: 'Invented Beauty Trading Jordan', series: 'TJO', sending: [['Standard delivery', '3.500'], ['Express delivery', '6.750']],
    },
};
const TEXTS = ['terms', 'privacy', 'refund', 'return', 'cancellation', 'shipping'];
const today = new Date().toISOString().slice(0, 10);

const step = (country, words, answer = '') => console.log(`${country}  ${words}${answer ? `  ->  ${answer}` : ''}`);

const theCurrency = async (page, code, currency) => {
    await go(page, '/admin/system-setup/currency/view');
    if (await page.locator(`td:text-is("${currency.code}")`).count()) return;
    step(code, 'currency', await send(page, 'form[action$="/currency/store"]', { name: currency.name, symbol: currency.symbol, code: currency.code }));
    await go(page, '/admin/system-setup/currency/view');
    await shot(page, `add-${code}-00-currency`);
};

const theMarket = async (page, code, market) => {
    if (await isThere(page, `/admin/storefronts/${code}/market/identity`)) return;
    await go(page, '/admin/storefronts/markets/new');
    const fields = {
        country: code, name: market.name, path: market.path, 'names[sa]': market.arabic, currency: market.currency.code, timezone: market.timezone, default_language: 'sa', 'languages[]': 'sa', dialling_code: market.dialling, national_length: market.digits,
        mobile_beginnings: market.beginnings, postal_digits: market.postal, address_places: 'free_text', trunk_zero: true,
    };
    const answer = await send(page, 'form[action$="/admin/storefronts/markets"]', fields);
    step(code, 'new market', `${new URL(page.url()).pathname}  ${answer}`);
    if (!page.url().includes(`/${code}/market`)) throw new Error('The market was not added.');
    await go(page, `/admin/storefronts/${code}/market/language_and_places`);
    step(code, 'a second language', await send(page, 'form[action*="/market"]:has([name="languages[]"])', { 'languages[]': 'en' }));
    await shot(page, `add-${code}-01-language-and-places`);
};

const theCompanyAndTheTax = async (writer, approver, code, market) => {
    await go(writer, `/admin/storefronts/${code}/market/company_and_tax`);
    step(code, 'company', await send(writer, 'form[action$="/company"]', { legal_name: market.company, trade_name: 'LAVKOO Test', invoice_series_key: market.series, invoices_numbered_from: '2025-01-01', address: 'Invented building 1, Example Street' }));
    if (market.tax) step(code, 'tax', await send(writer, 'form[action$="/tax"]', { type: 'order_wise', 'rates[0][name]': market.tax.name, 'rates[0][rate]': market.tax.rate }));
    await shot(writer, `add-${code}-02-company-and-tax`);
    await go(approver, `/admin/storefronts/${code}/market/company_and_tax`);
    step(code, 'tax approved', await send(approver, 'form[action$="/tax/approve"]', { confirmed_by: 'Test tax office', reference: `TEST-TAX-${code}` }));
};

const theTexts = async (writer, approver, code, market) => {
    for (const type of TEXTS) {
        for (const locale of ['ar', 'en']) {
            await go(writer, `/admin/storefronts/${code}/legal-texts`);
            if (await writer.locator(`[data-required="${type}.${locale}"]`).getAttribute('data-in-force') === 'yes') continue;
            const isBegun = await writer.locator('form[action$="/edit"]').count() > 0;
            const drafted = isBegun ? 'begun before' : await send(writer, 'form[action$="/legal-texts"]', { document_type: type, locale, template: `Template of ${type}` });
            const body = locale === 'ar' ? `نص تجريبي (${type}) لسوق ${market.arabic}. كُتب لعالم اختبار وليس وثيقة قانونية.` : `Test text of ${type} for ${market.name}. It was written for a test world and is no legal document.`;
            const edited = await send(writer, 'form[action$="/edit"]', { body });
            await go(approver, `/admin/storefronts/${code}/legal-texts`);
            const approved = await send(approver, 'form[action$="/approve"]');
            const published = await send(approver, 'form[action$="/publish"]');
            step(code, `text ${type} ${locale}`, [drafted, edited, approved, published].join(' / '));
        }
    }
    await shot(approver, `add-${code}-03-legal-texts`);
    await go(approver, `/admin/storefronts/${code}/market/company_and_tax`);
    step(code, 'legal review', await send(approver, 'form[action$="/legal-review"]', { confirmed_by: 'Test law office', reference: `TEST-LAW-${code}`, confirmed_on: today }));
    await shot(approver, `add-${code}-04-approved`);
};

const theWaysToSendAndPay = async (owner, manager, code, market) => {
    for (const [title, cost] of market.sending) {
        await go(owner, `/admin/business-settings/shipping-method/index?storefront_country=${code}`);
        step(code, `way of sending ${title}`, await send(owner, 'form:has([name=duration]):has([name=cost])', { title, duration: '2 to 4 days', cost, storefront_country: code }));
    }
    const address = `/admin/storefronts/${code}/market/payment_and_shipping`;
    await go(manager, address);
    step(code, 'courier confirmed', await send(manager, 'form[action$="/confirmations/shipping"]', { confirmed_by: 'Test courier', reference: `TEST-COURIER-${code}`, confirmed_on: today, shipping_method_id: { index: 1 } }));
    for (;;) {
        await go(manager, address);
        const open = await manager.locator('form[action*="/confirmations/"]:not([action$="/withdraw"])').evaluateAll((forms) => forms.map((form) => form.getAttribute('action')));
        const next = open.find((action) => !action.endsWith('/shipping'));
        if (!next || theWaysToSendAndPay.last === next) break;
        theWaysToSendAndPay.last = next;
        step(code, `way to pay ${next.split('/').pop()}`, await send(manager, `form[action="${next}"]`, { confirmed_by: 'Test provider', reference: `TEST-PAY-${code}`, confirmed_on: today }));
    }
    await go(manager, address);
    await shot(manager, `add-${code}-05-payment-and-shipping`);
};

// The prices of this world are invented and in old pounds, so everybody in it is said to count in the old one. Nothing is known of a real provider by it.
const theUnitOfTheCurrency = async (manager, code, market) => {
    if (!market.unit) return;
    await go(manager, `/admin/storefronts/${code}/market/money`);
    const form = 'form[data-move="units"]';
    const names = await manager.locator(`${form} select`).evaluateAll((selects) => selects.map((select) => select.name));
    step(code, 'unit of the currency', await send(manager, form, Object.fromEntries(names.map((name) => [name, market.unit]))));
    await go(manager, `/admin/storefronts/${code}/market/money`);
    if (!await manager.locator('[data-units-agree="yes"]').count()) throw new Error('The units of the currency were not kept.');
    await shot(manager, `add-${code}-06-unit-of-the-currency`);
};

const theShelfAndTheWallets = async (manager, code) => {
    const address = `/admin/storefronts/${code}/market/stock_prices_and_products`;
    await go(manager, address);
    step(code, 'warehouse', await send(manager, 'form[action$="/warehouse"]'));
    await go(manager, address);
    step(code, 'wallets and points', await send(manager, 'form[action$="/balances"]'));
    await go(manager, address);
    await shot(manager, `add-${code}-07-stock-and-wallets`);
    await go(manager, `/admin/storefronts/${code}/market/review`);
    await shot(manager, `add-${code}-08-review`);
    step(code, 'the review says', (await manager.locator('main, #content, body').first().innerText()).replace(/\s+/g, ' ').slice(0, 900));
};

(async () => {
    const browser = await launch();
    const people = {};
    for (const who of ['owner', 'markets', 'legal', 'approver']) people[who] = await signIn(browser, who);

    const asked = process.argv.slice(2);
    const from = Number((asked.find((word) => word.startsWith('--from=')) || '--from=0').slice(7));
    const codes = asked.filter((word) => MARKETS[word]);
    for (const code of codes.length ? codes : Object.keys(MARKETS).filter((code) => !MARKETS[code].isExtra)) {
        const market = MARKETS[code];
        const steps = [
            () => theCurrency(people.owner, code, market.currency),
            () => theMarket(people.markets, code, market),
            () => theCompanyAndTheTax(people.legal, people.approver, code, market),
            () => theTexts(people.legal, people.approver, code, market),
            () => theWaysToSendAndPay(people.owner, people.markets, code, market),
            () => theUnitOfTheCurrency(people.markets, code, market),
            () => theShelfAndTheWallets(people.markets, code),
        ];
        for (const [number, take] of steps.entries()) if (number >= from) await take();
    }
    await browser.close();
})().catch((fault) => { console.error(fault.message); process.exit(1); });
