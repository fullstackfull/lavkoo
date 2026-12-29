// The doors nobody passes in the middle of another journey: each panel's own sign-in and sign-out, a profile and its password, the address of the sign-in, the shop closed for maintenance,
// a password a seller forgot, and an account that has to prove its number or its e-mail before it opens. What the owner changes for it is put back.
//
//   w js e4-doors.js [KW] [--record] [--only=panels,maintenance]
const { BASE, PASSWORD, launch, visitor, signIn, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');

const market = process.argv.slice(2).find((word) => /^[A-Z]{2}$/.test(word)) || 'KW';
const only = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const OUTSIDE = process.env.WORLD_OUTSIDE;
const { check, faults } = judge('e4-doors', { market, device: 'desktop 1440' });
const pause = (time) => new Promise((done) => { setTimeout(done, time); });

const cameAt = ({ at, file }) => {
    const [, year, month, day, hour, minute, second] = String(file || '').match(/(\d{4})(\d\d)(\d\d)-(\d\d)(\d\d)(\d\d)-/) || [];

    return new Date(at ? `${at}Z` : year ? `${year}-${month}-${day}T${hour}:${minute}:${second}Z` : 0);
};
const received = async (kind, to, since) => {
    for (let look = 0; look < 40; look++) {
        const mine = (await (await fetch(`${OUTSIDE}/received?kind=${kind}&limit=30`)).json()).find((one) => cameAt(one) >= since && JSON.stringify(one.to || one.body).includes(to));
        if (mine) return mine;
        await pause(500);
    }

    return null;
};
const codeIn = (message) => (message?.body?.Body || String(message?.body || '').replace(/<style[\s\S]*?<\/style>|<[^>]+>|#\w{6}/g, ' ')).match(/\b\d{4,6}\b/)?.[0];
const open = (page, address) => page.goto(BASE + address, { waitUntil: 'load' });
const after = async (page, act, isThere = () => true) => {
    const from = page.url();
    await act();
    await page.waitForURL((url) => url.href !== from && isThere(url), { waitUntil: 'load', timeout: 30000 }).catch(() => {});
    await page.waitForTimeout(700);
};
const typeCode = async (page, code) => {
    for (const [at, digit] of [...code].entries()) await page.locator('.otp-field:visible').nth(at).pressSequentially(digit);
};
/** Asks for another code. The code is outside before the page has come back, and what is typed into the page that leaves is lost. */
const askAgain = async (page) => {
    await Promise.all([page.waitForNavigation({ timeout: 30000 }), page.locator('.resend-otp-button:visible').click()]);
    await S.ready(page);
};
const pathOf = (page) => new URL(page.url()).pathname;
const agree = async (page) => {
    const yes = page.locator('.swal2-confirm:visible');
    if (await yes.waitFor({ timeout: 3000 }).then(() => true, () => false)) await yes.first().click();
};

/** Tries a wrong word and then the right one at the door of a panel. */
const throughTheDoor = async (browser, name, { door, email, button, about }, password = PASSWORD) => {
    const page = await visitor(browser);
    const tries = async (word) => {
        await open(page, door);
        await page.fill('[name=email]:visible', email);
        await page.fill('[name=password]:visible', word);
        await after(page, () => page.locator(button).first().click(), (url) => !/login/.test(url.pathname));

        return pathOf(page);
    };
    const refused = await tries('Not-the-password-1');
    check(`${name}: a wrong password stays outside and the right one opens the panel`, [about], [true, false], [/login/.test(refused), /login/.test(await tries(password))], { role: name });

    return page;
};

const OWNER = { door: '/login/admin', email: 'owner@world.test', button: '#admin-login-btn', about: ['POST', '/login'] };
const SELLER = { door: '/vendor/auth/login', email: `seller1.${market.toLowerCase()}@world.test`, button: '#vendorLoginBtn', about: ['POST', '/vendor/auth/login'] };
const isKept = (table, email) => rows(`select * from ${table} where email = '${email}'`)[0];
const restore = (table, { id, ...columns }, names) => rows(`update ${table} set ${names.map((name) => `${name} = '${columns[name]}'`).join(', ')} where id = ${id}`);

// What a group changed goes back even when the group stops half way.
const putBack = [];
const settle = () => artisan('cache:clear');

const groups = {
    async panels(browser) {
        for (const [name, door, home, leave] of [['the owner', OWNER, '/admin/dashboard', '/admin/logout'], ['a seller', SELLER, '/vendor/dashboard', '/vendor/auth/logout']]) {
            const page = await throughTheDoor(browser, name, door);
            await open(page, home);
            await page.evaluate(() => { const box = document.querySelector('[data-target="#sign-out-modal"], [data-bs-target="#sign-out-modal"]'); box.parentElement.closest('[hidden], .dropdown-menu')?.classList.add('show'); box.click(); });
            await page.waitForTimeout(700);
            const isAsked = await page.locator('#sign-out-modal').first().isVisible();
            await after(page, () => page.locator('#sign-out-modal a[href*=logout]:visible').first().click());
            const answer = await page.goto(`${BASE}${home}`);
            check(`${name}: signing out is asked for once more and closes the panel`, [['GET', leave]], [true, false], [isAsked, answer.status() === 200 && pathOf(page) === home], { role: name });
            await page.context().close();
        }
        const { email } = rows("select email from seller_staff where status = 'active' order by id limit 1")[0];
        await (await throughTheDoor(browser, 'the staff of a shop', { door: '/vendor/staff-auth/login', email, button: 'form [type=submit]', about: ['POST', '/vendor/staff-auth/login'] })).context().close();
    },

    async profiles(browser) {
        for (const [who, table, door, column, own, saveName, savePassword] of [
            ['the owner', 'admins', OWNER, 'name', '/admin/profile/update/', '[data-id="admin-profile-form"]', null],
            ['a seller', 'sellers', SELLER, 'l_name', '/vendor/profile/update/', '[data-form-id="update-profile-form"]', '[data-form-id="update-password-form"]'],
        ]) {
            const before = isKept(table, door.email);
            putBack.push(() => restore(table, before, ['password', column]));
            const page = await throughTheDoor(browser, who, door);
            await open(page, own + before.id);
            const proof = async () => { const field = page.locator('[name=step_up_password]:visible, [name=current_password]:visible'); if (await field.count()) await field.first().fill(PASSWORD); };
            await page.fill(`[name=${column}]:visible`, 'Tried');
            if (!before.phone) await page.locator('.phone-input-with-country-picker:visible, input[type=tel]:visible, [name=phone]:visible').first().fill('90001234');
            await proof();
            await after(page, async () => { await page.locator(saveName).first().click(); await agree(page); });
            check(`${who}: the name is changed on the own profile`, [['POST', own + before.id]], 'Tried', isKept(table, door.email)[column], { role: who, note: await require('./lib').said(page) });
            const fresh = 'Another-word-2026';
            await open(page, `${own}${before.id}?tab=password`);
            const form = page.locator('form:has([name=confirm_password])').last();
            await form.locator('[name=password]').fill(fresh);
            await form.locator('[name=confirm_password]').fill(fresh);
            await proof();
            await after(page, async () => { await (savePassword ? page.locator(savePassword).last() : form.locator('[type=submit], .btn-primary').last()).click(); await agree(page); });
            const again = await throughTheDoor(browser, `${who}, whose password is a new one`, door, fresh);
            const old = await visitor(browser);
            await open(old, door.door);
            await old.fill('[name=email]:visible', door.email);
            await old.fill('[name=password]:visible', PASSWORD);
            await after(old, () => old.locator(door.button).first().click(), (url) => !/login/.test(url.pathname));
            check(`${who}: the old password no longer opens`, [['POST', own + before.id]], true, /login/.test(pathOf(old)), { role: who });
            for (const one of [page, again, old]) await one.context().close();
        }
    },

    async address(browser) {
        const owner = await signIn(browser, 'owner');
        const save = async (word) => {
            await open(owner, '/admin/system-setup/login-settings/login-url-setup');
            const form = owner.locator('form:has([name=url]):has([value=employee_login_url]), form:has([name=url]):has([value=employee])').first();
            await form.locator('[name=url]').fill(word);
            const secret = form.locator('input[type=password]');
            if (await secret.count()) await secret.first().fill(PASSWORD);
            await after(owner, async () => { await form.locator('[type=submit]').click(); await agree(owner); });
        };
        const ask = async (word) => (await fetch(`${BASE}/login/${word}`, { redirect: 'manual' })).status;
        await save('the-side-door');
        check('the address of the sign-in: the new one answers and the old one does not', [['POST', '/admin/system-setup/login-settings/login-url-setup']], [200, 404], [await ask('the-side-door'), await ask('employee')], { role: 'owner' });
        await save('employee');
        check('the address of the sign-in: the first one is back', [['POST', '/admin/system-setup/login-settings/login-url-setup']], 200, await ask('employee'), { role: 'owner' });
        await owner.context().close();
    },

    async forgotten(browser) {
        const before = isKept('sellers', SELLER.email);
        putBack.push(() => restore('sellers', before, ['password']));
        const page = await visitor(browser);
        const since = new Date(Date.now() - 1000);
        await open(page, '/vendor/auth/forgot-password/index');
        const byPhone = await page.locator('[name=identity][type=tel]:visible, #forgotVendorPassword:visible').count() > 0;
        await page.locator('[name=identity]:visible, #forgotVendorPassword:visible, input[type=tel]:visible').first().fill(byPhone ? before.phone : SELLER.email);
        await after(page, () => page.locator('#vendor-forgot-password-btn').click());
        const message = await received(byPhone ? 'sms' : 'mail', byPhone ? before.phone.slice(-S.OF[market].digits) : SELLER.email, since);
        const link = String(message?.body || '').match(/href="([^"]*reset-password[^"]*)"/)?.[1]?.replaceAll('&amp;', '&');
        check('a seller who forgot the password: the way back comes', [['POST', '/vendor/auth/forgot-password/index']], true, Boolean(message), { role: 'seller', note: `${pathOf(page)} ${await require('./lib').said(page)}` });
        if (!message) return;
        if (byPhone) {
            const code = codeIn(message);
            for (const [at, digit] of [...code].entries()) await page.locator('[name="token[]"]:visible').nth(at).fill(digit);
            await after(page, () => page.locator('form [type=submit]').last().click());
        } else await page.goto(link);
        await page.fill('[name=password]', 'Another-word-2026');
        await page.fill('[name=confirm_password]', 'Another-word-2026');
        await after(page, () => page.locator('form:has([name=confirm_password]) [type=submit]').click());
        await (await throughTheDoor(browser, 'a seller who chose a new password', { ...SELLER, about: ['POST', '/vendor/auth/forgot-password/reset-password'] }, 'Another-word-2026')).context().close();
        await page.context().close();
    },

    async maintenance(browser) {
        const owner = await signIn(browser, 'owner');
        const save = async (isClosed) => {
            await owner.setViewportSize({ width: 1440, height: 1600 });
            await open(owner, '/admin/business-settings/web-config');
            await owner.evaluate(() => window.bootstrap.Modal.getOrCreateInstance(document.querySelector('#maintenance-mode-modal')).show());
            await owner.waitForTimeout(500);
            for (const [name, isOn] of [['maintenance_mode', isClosed], ['user_website', true]]) {
                const box = owner.locator(`#maintenance-mode-form [name=${name}]`).last();
                if (await box.isChecked() !== isOn) await box.evaluate((input) => input.click());
            }
            await owner.locator('#maintenance-mode-form [name=maintenance_duration][value=until_change]').evaluate((input) => input.click());
            await owner.locator('#maintenance-mode-form [name=step_up_password]').fill(PASSWORD);
            await after(owner, async () => { await owner.locator('#maintenance-mode-form [type=submit]').click(); await agree(owner); });
        };
        await save(true);
        const shopper = await visitor(browser);
        await open(shopper, '/products');
        check('the shop closed for maintenance: a shopper sees that it is closed and the owner still works', [['POST', '/admin/business-settings/maintenance-mode']], [true, 200],
            [pathOf(shopper).includes('maintenance'), (await owner.goto(`${BASE}/admin/dashboard`)).status()], { role: 'owner', note: pathOf(shopper) });
        await save(false);
        await open(shopper, '/products');
        check('the shop opened again: a shopper sees the goods', [['POST', '/admin/business-settings/maintenance-mode']], '/products', pathOf(shopper), { role: 'owner' });
        await owner.context().close();
        await shopper.context().close();
    },

    async accounts(browser) {
        const setups = rows('select * from login_setups');
        putBack.push(() => { for (const { key, value } of setups) says(key, value); settle(); });
        const says = (key, value) => rows(`update login_setups set value = '${value}' where \`key\` = '${key}'`);
        const shop = S.shopOf(market);
        for (const [way, key] of [['phone', 'phone_verification'], ['mail', 'email_verification']]) {
            says('phone_verification', way === 'phone' ? 1 : 0);
            says('email_verification', way === 'mail' ? 1 : 0);
            settle();
            const page = await visitor(browser);
            const number = S.phoneOf(market, 81000 + (Date.now() % 9000));
            const email = `new${Date.now()}@world.test`;
            await page.goto(`${shop}/customer/auth/sign-up`, { waitUntil: 'load' });
            await S.ready(page);
            const fields = { f_name: 'Invented', l_name: 'Newcomer', email, password: PASSWORD, con_password: PASSWORD };
            for (const [name, value] of Object.entries(fields)) await page.locator(`#customer-register-form [name=${name}]`).fill(value);
            await page.locator('#customer-register-form .phone-input-with-country-picker').fill(number);
            await S.tick(page.locator('#inputChecked'));
            const to = way === 'phone' ? number : email;
            let since = new Date(Date.now() - 1000);
            await after(page, () => page.locator('#sign-up').click());
            let message = await received(way === 'phone' ? 'sms' : 'mail', to, since);
            const [made] = rows(`select id, is_active, is_phone_verified, is_email_verified from users where email = '${email}'`);
            check(`a new account that proves its ${way}: it is made, asks for the code, and is not signed in`, [['POST', '/customer/auth/sign-up']], [true, true, true], [Boolean(made), Boolean(codeIn(message)), /check|verif/.test(pathOf(page))], { note: `${page.url()} ${await require('./lib').said(page)}` });
            await S.ready(page);
            await page.waitForFunction(() => { const button = document.querySelector('.resend-otp-button'); return button && !button.disabled; }, null, { timeout: 70000 }).catch(() => {});
            since = new Date(Date.now() - 1000);
            await askAgain(page);
            message = await received(way === 'phone' ? 'sms' : 'mail', to, since);
            check(`a new account that proves its ${way}: a second code comes when it is asked for`, [['POST', '/customer/auth/resend-otp']], true, Boolean(codeIn(message)));
            await typeCode(page, codeIn(message) || '000000');
            await after(page, () => page.locator('.otp-form button[type=submit]').click());
            const [proved] = rows(`select is_phone_verified p, is_email_verified e from users where email = '${email}'`);
            check(`a new account that proves its ${way}: the code proves it`, [['POST', '/customer/auth/verify']], '1', way === 'phone' ? proved?.p : proved?.e, { note: page.url() });
            await page.context().close();
        }
        says('phone_verification', 0);
        says('email_verification', 0);
        says('login_options', '{"manual_login":1,"otp_login":1,"social_login":0}');
        settle();

        const page = await visitor(browser);
        const number = S.phoneOf(market, 91000 + (Date.now() % 9000));
        await page.goto(`${shop}/customer/auth/login`, { waitUntil: 'load' });
        await S.ready(page);
        const door = page.locator('.customer-centralize-login-form:visible').first();
        await page.locator('.otp-login-btn:visible').first().click();
        await door.locator('.phone-input-with-country-picker:visible').fill(number);
        const since = new Date(Date.now() - 1000);
        await after(page, () => door.locator('button[type=submit]:visible').click());
        const code = codeIn(await received('sms', number, since));
        await S.ready(page);
        await typeCode(page, code || '000000');
        await after(page, () => page.locator('.submitOTpVerifyForm').click());
        const isAsked = await page.locator('#customerInfoUpdateBtn').count() > 0;
        if (isAsked) {
            await page.fill('#user-name', 'Invented Bycode');
            await page.fill('#user-email', `bycode${number}@world.test`);
            await after(page, () => page.locator('#customerInfoUpdateBtn').click());
        }
        check('a new number that signs in by code: it gives its name and has an account', [['POST', '/customer/auth/login/update-info']], [true, '1'], [isAsked, rows(`select count(*) n from users where email = 'bycode${number}@world.test'`)[0].n], { note: `${page.url()} ${await require('./lib').said(page)}` });

        for (const { key, value } of setups) says(key, value);
        settle();
        const forgetful = await visitor(browser);
        const [{ phone }] = rows(`select phone from users where email = 'customer3.${market.toLowerCase()}@world.test'`);
        await forgetful.goto(`${shop}/customer/auth/recover-password`, { waitUntil: 'load' });
        await S.ready(forgetful);
        await forgetful.locator('input[name=identity]:visible').fill(phone);
        await after(forgetful, () => forgetful.locator('form[action*="forgot-password"] button[type=submit]').click());
        await S.ready(forgetful);
        await forgetful.waitForFunction(() => { const button = document.querySelector('.resend-otp-button'); return button && !button.disabled; }, null, { timeout: 70000 }).catch(() => {});
        const later = new Date(Date.now() - 1000);
        await askAgain(forgetful);
        const second = codeIn(await received('sms', phone, later));
        check('a forgotten password: a second code comes when it is asked for', [['POST', '/customer/auth/resend-otp-reset-password']], true, Boolean(second));
        await typeCode(forgetful, second || '000000');
        await after(forgetful, () => forgetful.locator('.otp-form button[type=submit]').click());
        check('a forgotten password: the second code opens the page of the new one', [['POST', '/customer/auth/otp-verification']], true, /reset-password/.test(forgetful.url()), { note: forgetful.url() });
        await forgetful.context().close();
        await page.context().close();
    },
};

(async () => {
    const browser = await launch();
    for (const [name, act] of Object.entries(groups)) {
        if (only && !only.includes(name)) continue;
        await act(browser).catch((fault) => console.log(`FAULT ${name} stopped: ${fault.message.slice(0, 400)}`));
        putBack.splice(0).forEach((undo) => undo());
    }
    await browser.close();
    process.exitCode = faults().length ? 1 : 0;
})();
