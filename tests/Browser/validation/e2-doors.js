// The doors of the shop: a forgotten password on the website and in the app, by message and by e-mail, and the sign-in by code, which the owner switches on for the time of the test.
// Every code is read from what the outside of the world received.
//
//   w js e2-doors.js [KW EG ...] [--record]
const { BASE, PASSWORD, launch, visitor, signIn: atThePanel, shot, rows, judge } = require('./lib');
const S = require('./shopper');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const OUTSIDE = process.env.WORLD_OUTSIDE;
const pause = (time) => new Promise((done) => { setTimeout(done, time); });

/** The newest message of a kind to somebody that came after a moment. */
const received = async (kind, to, since) => {
    for (let look = 0; look < 40; look++) {
        const all = await (await fetch(`${OUTSIDE}/received?kind=${kind}&limit=30`)).json();
        const mine = all.find((one) => new Date(`${one.at || 0}Z`) >= since && JSON.stringify(one.to || one.body).includes(to)) || (kind === 'mail' && all.find((one) => one.to === to));
        if (mine) return mine;
        await pause(500);
    }

    return null;
};
const codeIn = (message) => message?.body?.Body?.match(/\d{6}/)?.[0];
const typeCode = async (site, code) => {
    for (const [at, digit] of [...code].entries()) await site.locator('.otp-field:visible').nth(at).pressSequentially(digit);
};

const setTheDoors = async (owner, doors) => {
    await owner.goto(`${BASE}/admin/system-setup/login-settings/customer-login-setup`, { waitUntil: 'domcontentloaded' });

    return S.askPanel(owner, `${BASE}/admin/system-setup/login-settings/customer-login-setup`, doors);
};

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e2-doors', { market, device: 'desktop 1440 and the app by its API' });
    const small = market.toLowerCase();
    const [onTheSite, inTheApp, byMail, byCode] = rows(`select id, email, phone from users where email like 'customer%.${small}@world.test' and is_active = 1 and phone is not null order by id limit 20, 4`);
    const signs = async (email, password) => (await S.ask(market, 'POST', '/auth/login', { email_or_phone: email, password, type: 'email', guest_id: '1' })).status;
    const fresh = `Another-${market}-2026`;

    // The website, by a message to the phone.
    const site = await visitor(browser);
    let since = new Date(Date.now() - 1000);
    await S.open(site, `${S.shopOf(market)}/customer/auth/recover-password`);
    await S.ready(site);
    await site.locator('input[name="identity"]:visible').fill(onTheSite.phone);
    await S.after(site, (url) => !url.pathname.includes('recover-password'), () => site.locator('form[action*="forgot-password"] button[type=submit]').click());
    let code = codeIn(await received('sms', onTheSite.phone, since));
    if (check('the website: the code of a forgotten password comes by message', [['POST', '/customer/auth/forgot-password']], true, Boolean(code), { evidence: await shot(site, `e2-doors-${market}-code`) })) {
        await S.ready(site);
        await typeCode(site, code);
        await S.after(site, /reset-password/, () => site.locator('.otp-form button[type=submit]').click());
        await site.fill('input[name=password]', fresh);
        await site.fill('input[name=confirm_password]', fresh);
        await S.after(site, (url) => !url.pathname.includes('reset-password'), () => site.locator('.lk-recover__form button[type=submit]').click());
        check('the website: the new password opens and the old one does not', [['POST', '/customer/auth/reset-password']], [200, true], [await signs(onTheSite.email, fresh), (await signs(onTheSite.email, PASSWORD)) >= 400]);
        check('the website: it is still the same shop', [['GET', '/customer/auth/reset-password']], true, site.url().startsWith(S.shopOf(market)), { actual: site.url() });
    }

    // The app, by a message to the phone.
    since = new Date(Date.now() - 1000);
    const sent = await S.ask(market, 'POST', '/auth/forgot-password', { email_or_phone: inTheApp.phone, type: 'phone' });
    code = codeIn(await received('sms', inTheApp.phone, since));
    if (check('the app: the code of a forgotten password comes by message', [['POST', '/api/v1/auth/forgot-password']], [200, true], [sent.status, Boolean(code)])) {
        const wrong = await S.ask(market, 'PUT', '/auth/reset-password', { identity: inTheApp.phone, otp: code === '111111' ? '222222' : '111111', password: fresh, confirm_password: fresh });
        const verified = await S.ask(market, 'POST', '/auth/verify-token', { email_or_phone: inTheApp.phone, reset_token: code });
        const right = await S.ask(market, 'PUT', '/auth/reset-password', { identity: inTheApp.phone, otp: verified.said.proof || code, password: fresh, confirm_password: fresh });
        const again = await S.ask(market, 'PUT', '/auth/reset-password', { identity: inTheApp.phone, otp: code, password: PASSWORD, confirm_password: PASSWORD });
        check('the app: a wrong code changes nothing, the right one opens once', [['PUT', '/api/v1/auth/reset-password']], [true, 200, 200, true, 200], [wrong.status >= 400, verified.status, right.status, again.status >= 400, await signs(inTheApp.email, fresh)], { note: JSON.stringify([wrong.said, verified.said, right.said, again.said]).slice(0, 400) });
    }

    // The app, by e-mail: the letter leads to a page of the shop.
    since = new Date(Date.now() - 1000);
    await S.ask(market, 'POST', '/auth/forgot-password', { email_or_phone: byMail.email, type: 'email' });
    const letter = await received('mail', byMail.email, since);
    const link = letter?.body.match(/href="([^"]*reset-password[^"]*)"/)?.[1]?.replaceAll('&amp;', '&');
    if (check('the app: the letter of a forgotten password leads to the shop of the customer', [['POST', '/api/v1/auth/forgot-password']], true, Boolean(link?.startsWith(`${S.shopOf(market)}/customer/auth/reset-password`)), { actual: String(link).replace(/token=.*/, 'token=…'), note: letter?.subject })) {
        await S.open(site, link);
        await S.ready(site);
        await site.fill('input[name=password]', fresh);
        await site.fill('input[name=confirm_password]', fresh);
        await S.after(site, (url) => !url.pathname.includes('reset-password'), () => site.locator('.lk-recover__form button[type=submit]').click());
        check('the website: the password from the letter opens', [['POST', '/customer/auth/reset-password']], 200, await signs(byMail.email, fresh));
    }

    // The sign-in by code: an account that is there, and a new one.
    await S.open(site, `${S.shopOf(market)}/customer/auth/login`);
    await S.ready(site);
    const door = site.locator('.customer-centralize-login-form:visible').first();
    const byCodeButton = site.locator('.otp-login-btn:visible').first();
    if (check('the website: the sign-in by code is offered when it is switched on', [['GET', '/customer/auth/login']], true, await byCodeButton.count() > 0, { evidence: await shot(site, `e2-doors-${market}-login`) })) {
        since = new Date(Date.now() - 1000);
        await byCodeButton.click();
        await door.locator('.phone-input-with-country-picker:visible').fill(byCode.phone.slice(-S.OF[market].digits));
        await S.after(site, (url) => !/auth\/login$/.test(url.pathname), () => door.locator('button[type=submit]:visible').click());
        code = codeIn(await received('sms', byCode.phone, since));
        if (check('the website: the code of the sign-in comes to the number of the account', [['POST', '/customer/auth/login']], true, Boolean(code), { evidence: await shot(site, `e2-doors-${market}-signin-code`) })) {
            await S.ready(site);
            await typeCode(site, code);
            await S.after(site, (url) => !/verify-account/.test(url.pathname), () => site.locator('.submitOTpVerifyForm').click());
            await S.open(site, `${S.shopOf(market)}/user-account`);
            check('the website: the code opens the account', [['POST', '/customer/auth/login/verify-account/submit']], true, (await site.content()).includes(byCode.email), { actual: site.url() });
        }
    }
    const number = `${byCode.phone.slice(0, -S.OF[market].digits)}${S.phoneOf(market, 77000 + (Date.now() % 900))}`;
    since = new Date(Date.now() - 1000);
    const asked = await S.ask(market, 'POST', '/auth/check-phone', { phone: number });
    code = codeIn(await received('sms', number, since));
    if (check('the app: the code of a new number comes', [['POST', '/api/v1/auth/check-phone']], [200, true], [asked.status, Boolean(code)], { note: JSON.stringify(asked.said).slice(0, 200) })) {
        const proved = await S.ask(market, 'POST', '/auth/verify-otp', { phone: number, token: code });
        const made = await S.ask(market, 'POST', '/auth/registration-with-otp', { name: 'Invented Newcomer', phone: number, temporary_token: proved.said.temporary_token });
        const self = made.said.token ? await S.ask(market, 'GET', '/customer/info', null, made.said.token) : {};
        check('the app: a new account opens by code and signs in', [['POST', '/api/v1/auth/registration-with-otp']], [200, number], [made.status, self.said?.phone], { note: JSON.stringify([proved.said.status, made.said.errors]).slice(0, 200) });
    }
    await site.context().close();

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const owner = await atThePanel(browser, 'owner');
    const results = [];
    try {
        await setTheDoors(owner, { manual_login: 1, otp_login: 1 });
        for (const market of MARKETS.length ? MARKETS : Object.keys(S.OF)) {
            results.push(await theMarket(browser, market).catch((fault) => { console.log(market, fault.stack.slice(0, 900)); return { market, checks: 0, faults: 'stopped' }; }));
        }
    } finally {
        await setTheDoors(owner, { manual_login: 1 });
        await browser.close();
    }
    console.table(results);
    process.exit(results.some(({ faults }) => faults) ? 1 : 0);
})();
