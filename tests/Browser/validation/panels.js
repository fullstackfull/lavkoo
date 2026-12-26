// The seller as the seller app is, over HTTP with the seller's token, and the seller and the staff in the browser.
const { BASE, PASSWORD, visitor, rows } = require('./lib');

/** One request of the seller app. `market` is the header the app sends for the market the seller works in. */
const seller = async ({ token = '', market = null, language = 'en', headers = {} } = {}, method, address, body) => {
    const isForm = body instanceof FormData;
    const answer = await fetch(`${BASE}/api/v3/seller${address}`, {
        method, redirect: 'manual', body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}`, lang: language, 'X-localization': language, 'Accept-Language': language, ...(isForm ? {} : { 'Content-Type': 'application/json' }), ...(market ? { 'X-Storefront': market } : {}), ...headers },
    });
    const text = await answer.text();
    let said = text;
    try { said = JSON.parse(text); } catch { said = text.slice(0, 300); }

    return { status: answer.status, said, type: answer.headers.get('content-type') || '' };
};

/** Signs a seller or one of the shop's staff in as the app does. The door takes a few people a minute from one address. */
const signInToTheApp = async (email, password = PASSWORD) => {
    for (;;) {
        const answer = await fetch(`${BASE}/api/v3/seller/auth/login`, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ email, password }) });
        if (answer.status === 429) {
            await new Promise((done) => setTimeout(done, 1000 * (Number(answer.headers.get('retry-after')) || 20) + 500));
            continue;
        }

        return { status: answer.status, ...(await answer.json()) };
    }
};

const inThePanel = async (browser, email, { door = '/vendor/auth/login', home = '/vendor/dashboard', ...options } = {}) => {
    const page = await visitor(browser, options);
    page.who = email;
    for (;;) {
        const answer = await page.goto(BASE + door, { waitUntil: 'domcontentloaded' });
        if (answer.status() !== 429) break;
        await page.waitForTimeout(1000 * (Number(answer.headers()['retry-after']) || 20) + 500);
    }
    await page.fill('[name=email]', email);
    await page.fill('[name=password]', PASSWORD);
    await page.locator('[name=password]').press('Enter');
    await page.waitForURL((url) => !url.pathname.includes('login'), { waitUntil: 'commit' });
    await page.goto(BASE + home, { waitUntil: 'domcontentloaded' });

    return page;
};

const sellerRow = (email) => rows(`select id, f_name, status from sellers where email = '${email}'`)[0];
const wait = (ms) => new Promise((done) => setTimeout(done, ms));

module.exports = { seller, signInToTheApp, inThePanel, sellerRow, wait };
