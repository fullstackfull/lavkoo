// Somebody of the platform's own team who may see the orders and nothing else, in a shop of one country (WORLD_COUNTRY): the owner makes the role and the person in the panel, the person signs in,
// every door of their menu opens, and every address that asks for a right they do not hold is asked for: none of them may show its page. A second role holds the orders without the first page.
//
//   WORLD_COUNTRY=IQ node e3-the-platforms-staff.js [--record]
const { WAIT, ALONE, BASE, PASSWORD, launch, visitor, signIn, go, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const { picture } = require('./pictures');

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e3-the-platforms-staff', { market, role: 'employee' });
    const one = (question) => rows(question)[0];
    const browser = await launch();
    const owner = await signIn(browser, 'owner');
    owner.setDefaultTimeout(WAIT);
    await owner.addLocatorHandler(owner.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
    const KEY = `${PASSWORD}aA1!`;    // what the panel asks of the password of its own people
    const stamp = Date.now().toString().slice(-6);
    const image = { name: 'face.png', mimeType: 'image/png', buffer: picture(300, [190, 150, 120]) };

    const makeRole = async (name, rights, look) => {
        await go(owner, '/admin/custom-role/add?again#new');    // the form lies in a drawer the page opens for this address
        await owner.locator('#submit-create-role [name=name]').waitFor();
        await owner.fill('#submit-create-role [name=name]', name);
        for (const right of rights) await owner.locator(`#submit-create-role [name="modules[]"][value="${right}"]`).evaluate((box) => { if (!box.checked) box.click(); });
        if (look) await shot(owner, look);
        await Promise.all([owner.waitForNavigation({ waitUntil: 'domcontentloaded' }), owner.locator('#submit-create-role button[type=submit]').click()]);

        return one(`select id, module_access, status from admin_roles where name = '${name}'`);
    };
    const takeOn = async (name, role, look) => {
        const email = `team${role}.${stamp}@world.test`;
        const { dial, phone, digits } = S.OF[market];
        await go(owner, '/admin/employee/add');
        const form = owner.locator('form:has([name=role_id])').first();
        await form.evaluate((box, fields) => { for (const [field, value] of Object.entries(fields)) for (const at of box.querySelectorAll(`[name="${field}"]`)) { at.value = value; at.dispatchEvent(new Event('input', { bubbles: true })); window.jQuery(at).trigger('change'); } },
            { name, role_id: String(role), identify_number: `10${stamp}`, email, password: KEY, confirm_password: KEY, phone: `+${dial}${phone}${`${role}${stamp}`.padStart(digits - phone.length, '0').slice(-(digits - phone.length))}` });
        await form.locator('[name=identify_type]').first().evaluate((box) => box.click());
        await form.locator('[name=image]').setInputFiles(image);
        await form.locator('[name="identity_image[]"]').first().setInputFiles(image);
        await owner.waitForTimeout(600);
        if (look) await shot(owner, look);
        await Promise.all([owner.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => {}), form.locator('button[type=submit]').click()]);
        await owner.waitForTimeout(800);

        return { email, kept: one(`select id, admin_role_id, status from admins where email = '${email}'`), told: await owner.locator('.k-field__error, .toast-item, .invalid-feedback').allInnerTexts().catch(() => []) };
    };
    /** The door of the employees, and where it leads. */
    const comeIn = async (email) => {
        const page = await visitor(browser, {});
        page.setDefaultTimeout(WAIT);
        await page.goto(`${BASE}/login/employee`);
        await page.fill('[name=email]', email);
        await page.fill('[name=password]', KEY);
        await page.locator('[name=password]').press('Enter');
        await page.waitForURL((url) => !url.pathname.includes('login'), { waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => {});

        return page;
    };
    const routes = JSON.parse(artisan('route:list', '--json', '--path=admin').replace(/^[^[]*/, '')).filter(({ method, uri }) => method.includes('GET') && uri.startsWith('admin/') && !uri.includes('{'))
        .map(({ uri, middleware }) => ({ uri: `/${uri}`, wants: middleware.filter((one_) => /ModulePermission|^module:/.test(one_)).map((one_) => one_.split(':')[1].split(',')) })).filter(({ wants }) => wants.length);
    /** Asks every address that wants a right which is not held, and answers those that showed something. */
    const refused = async (page, held) => {
        const shut = routes.filter(({ wants }) => wants.some((any) => !any.some((right) => held.includes(right))));
        const open = [];
        for (const { uri } of shut) {
            const answer = await page.request.get(BASE + uri, { maxRedirects: 0 }).catch((fault) => ({ status: () => fault.message.slice(0, 60), headers: () => ({}) }));
            const leads = (answer.headers().location ?? '').replace(BASE, '');
            if (![403, 404].includes(answer.status()) && !(answer.status() === 302 && leads === '/admin/dashboard')) open.push(`${answer.status()} ${uri} ${leads}`);
        }

        return { asked: shut.length, open };
    };

    // The one who sees the orders.
    const role = await makeRole(`موظف الطلبات ${stamp}`, ['dashboard', 'orders'], `${market}-a-role-of-few-rights`);
    check('the owner makes a role of two rights', [['GET', '/admin/custom-role/add'], ['POST', '/admin/custom-role/add']], [['dashboard', 'orders'], '1'], [JSON.parse(role?.module_access ?? '[]').sort(), role?.status]);
    const person = await takeOn('موظف تجريبي', role.id, `${market}-somebody-is-taken-on`);
    if (!check('the owner takes somebody on for it', [['GET', '/admin/employee/add'], ['POST', '/admin/employee/add']], String(role.id), person.kept?.admin_role_id ?? null, { note: person.told.join(' | ').slice(0, 200) })) process.exit(1);
    const page = await comeIn(person.email);
    check('they come in by the door of the employees', [['POST', '/login']], '/admin/dashboard', new URL(page.url()).pathname);
    await page.waitForTimeout(1200);
    await shot(page, `${market}-the-panel-of-somebody-with-few-rights`);
    const menu = await page.locator('aside a[href], nav a[href], .k-rail a[href], .k-side a[href]').evaluateAll((links, base) => [...new Set(links.map((link) => link.href).filter((href) => href.startsWith(`${base}/admin/`)).map((href) => href.replace(base, '').split('#')[0]))], BASE);
    const shutInTheMenu = [];
    for (const href of menu.filter((href) => !/logout|export/.test(href))) {
        const answer = await page.request.get(BASE + href, { maxRedirects: 0 });
        if (answer.status() !== 200) shutInTheMenu.push(`${answer.status()} ${href}`);
    }
    check('every door their menu shows opens', [['GET', '/admin/dashboard']], [true, []], [menu.length > 1, shutInTheMenu], { note: menu.join(' ') });
    const wrong = menu.filter((href) => { const route = routes.find(({ uri }) => uri === href.split('?')[0]); return route && !route.wants.every((any) => any.some((right) => ['dashboard', 'orders'].includes(right))); });
    check('the menu names nothing they have no right to', [['GET', '/admin/dashboard']], [], wrong);
    const { asked, open } = await refused(page, ['dashboard', 'orders']);
    check('no address that wants another right shows its page', [['GET', '/admin/business-settings/web-config']], [true, []], [asked > 200, open], { note: `${asked} asked` });
    await go(page, '/admin/employee/list');
    await page.waitForTimeout(500);
    check('who types the address of the team is led to the first page and told why', [['GET', '/admin/employee/list']], '/admin/dashboard', new URL(page.url()).pathname);
    await shot(page, `${market}-an-address-without-the-right`, false);
    const sale = one("select id, order_status from orders where order_status = 'pending' and order_type = 'default_type' order by id desc limit 1");
    await page.goto(`${BASE}/admin/orders/details/${sale.id}`, { waitUntil: 'domcontentloaded' });
    check('an order opens for them', [['GET', '/admin/orders/details/{id}']], true, (await page.locator('body').innerText()).includes(String(sale.id)));

    // What changes something is refused as well, by its address, and nothing moves.
    const before = JSON.stringify([one('select count(*) n from admins'), one('select count(*) n from coupons'), one("select value from business_settings where type = 'company_name'"), one(`select status from products order by id limit 1`)]);
    const token = await page.locator('meta[name="_token"], meta[name="csrf-token"]').first().getAttribute('content');
    const tries = [];
    for (const [address, body] of [['/admin/employee/add', { name: 'x' }], ['/admin/coupon/add', { title: 'x' }], ['/admin/products/status-update', { id: one('select id from products order by id limit 1').id, status: 0 }], ['/admin/business-settings/web-config/update', { company_name: 'x' }]]) {
        const answer = await page.request.post(BASE + address, { form: { ...body, _token: token }, maxRedirects: 0 });
        tries.push([302, 403, 404, 405].includes(answer.status()) && !/login/.test(answer.headers().location ?? '') ? 'no' : `${answer.status()} ${address}`);
    }
    const after = JSON.stringify([one('select count(*) n from admins'), one('select count(*) n from coupons'), one("select value from business_settings where type = 'company_name'"), one(`select status from products order by id limit 1`)]);
    check('nothing they send to another part of the panel changes anything', [['POST', '/admin/employee/add'], ['POST', '/admin/coupon/add']], [['no', 'no', 'no', 'no'], before], [tries, after]);

    // The orders alone, without the first page every refusal leads to.
    const narrow = await makeRole(`الطلبات وحدها ${stamp}`, ['orders']);
    const other = await takeOn('موظفة تجريبية', narrow.id);
    const alone = await comeIn(other.email);
    await alone.waitForTimeout(1000);
    const landed = [new URL(alone.url()).pathname, (await alone.locator('body').innerText().catch(() => '')).trim().length > 40];
    check('a role without the first page still leads to a page', [['POST', '/login']], [true, true], [landed[0].startsWith('/admin/'), landed[1]], { note: landed.join(' ') });
    await shot(alone, `${market}-orders-alone`, false);
    const reached = await alone.goto(`${BASE}/admin/orders/list/all`, { waitUntil: 'domcontentloaded' }).then((answer) => [answer.status(), new URL(alone.url()).pathname], (fault) => [fault.message.slice(0, 80)]);
    check('and the orders open for them', [['GET', '/admin/orders/list/{status}']], [200, '/admin/orders/list/all'], reached);
    const turned = await alone.goto(`${BASE}/admin/employee/list`, { waitUntil: 'domcontentloaded' }).then((answer) => [answer.status(), (new URL(alone.url())).pathname !== '/admin/employee/list'], (fault) => [fault.message.split('\n')[0].slice(0, 80)]);
    check('and a refusal ends on a page', [['GET', '/admin/employee/list']], [200, true], turned);

    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
