// Makes a shop that sells in one country ready for the journeys: the owner switches on in the panel, by its own forms, what a customer walks through and an installation ships without -
// the purse, the points, the invitation, and the code a courier asks for at the door. What stood before is kept beside the pictures, and --back puts it back the same way.
//
//   WORLD_COUNTRY=IQ node a-shop-of-one-country.js [--back] [--record]
const fs = require('fs');
const path = require('path');
const { ALONE, SHOTS, launch, signIn, press, go, shot, said, send, rows, judge } = require('./lib');

const KEPT = path.join(SHOTS, '.settings-before.json');
const PAGES = {
    '/admin/business-settings/customer-settings': {
        form: '#update-settings', picture: 'settings-of-the-customers',
        // A point is worth one of the money of the shop, and an order brings a hundredth of its value in points.
        on: { customer_wallet: true, customer_loyalty_point: true, loyalty_point_exchange_rate: '1', minimum_transfer_point: '1', loyalty_point_for_each_order: true, item_purchase_point: '1' },
        kept: { wallet_status: '1', loyalty_point_status: '1', loyalty_point_exchange_rate: '1', loyalty_point_minimum_point: '1', loyalty_point_for_each_order: '1', loyalty_point_item_purchase_point: '1' },
    },
    '/admin/business-settings/order-settings/index': {
        form: 'form[action$="/order-settings/update-order-settings"]', picture: 'settings-of-the-orders',
        on: { order_verification: true }, kept: { order_verification: '1' },
    },
};

/** Fills the form the way a hand does: a switch is pressed only where it stands the other way. */
const write = async (page, form, fields) => {
    let changed = 0;
    for (const [name, value] of Object.entries(fields)) {
        const field = page.locator(`${form} [name="${name}"]:not([type=hidden])`).first();
        if (typeof value === 'boolean') {
            if (await field.isChecked() === value) continue;
            await press(page, field);
        } else {
            if (await field.inputValue() === value) continue;
            await field.fill(value);
        }
        changed++;
    }

    return changed;
};

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const { check, faults } = judge('a-shop-of-one-country', { market: ALONE });
    const browser = await launch();
    const owner = await signIn(browser, 'owner');
    const isBack = process.argv.includes('--back');
    const before = isBack ? JSON.parse(fs.readFileSync(KEPT, 'utf8')) : {};
    const stored = (names) => {
        const inDatabase = Object.fromEntries(rows(`select type, value from business_settings where type in (${names.map((name) => `'${name}'`).join()})`).map(({ type, value }) => [type, value]));

        return Object.fromEntries(names.map((name) => [name, inDatabase[name]]));
    };

    for (const [address, { form, picture, on, kept }] of Object.entries(PAGES)) {
        await go(owner, address);
        await owner.waitForFunction(() => window.jQuery && document.readyState === 'complete');
        if (!isBack) {
            before[address] = await owner.evaluate(([where, names]) => Object.fromEntries(names.map((name) => { const field = document.querySelector(`${where} [name="${name}"]:not([type=hidden])`); return [name, field.type === 'checkbox' ? field.checked : field.value]; })), [form, Object.keys(on)]);
            if (!fs.existsSync(KEPT) || !JSON.parse(fs.readFileSync(KEPT, 'utf8'))[address]) fs.writeFileSync(KEPT, JSON.stringify({ ...(fs.existsSync(KEPT) ? JSON.parse(fs.readFileSync(KEPT, 'utf8')) : {}), [address]: before[address] }));
        }
        // What a switch opens can only be filled while it is on, so what is switched off is switched off last.
        const wanted = isBack ? Object.fromEntries(Object.entries(before[address]).sort(([, one], [, other]) => (one === false) - (other === false))) : on;
        const changed = await write(owner, form, wanted);
        await shot(owner, `${picture}${isBack ? '-back' : ''}`);
        // A form that stands as it is kept offers nothing to save.
        if (changed) await Promise.all([owner.waitForNavigation({ waitUntil: 'domcontentloaded' }), owner.locator(`${form} button[type=submit]`).first().click()]);
        await owner.waitForTimeout(500);
        const words = await said(owner);
        if (!isBack) check(`the owner: ${picture.replaceAll('-', ' ')} are kept as they were pressed`, [['POST', address === '/admin/business-settings/customer-settings' ? address : '/admin/business-settings/order-settings/update-order-settings']], kept, stored(Object.keys(kept)), { note: words });
        else console.log(`      ${address} is as it was: ${JSON.stringify(stored(Object.keys(kept)))} (${words})`);
    }
    // The first dump of an installation knows the platform's own shop without a name, and it is the first thing its owner writes.
    const [ours] = rows("select id, name from shops where author_type = 'admin' order by id limit 1");
    if (!isBack && !ours.name) {
        const [{ value: company }] = rows("select value from business_settings where type = 'company_name'");
        await go(owner, '/admin/business-settings/inhouse-shop?action=edit');
        await owner.waitForFunction(() => window.jQuery && document.readyState === 'complete');
        const words = await send(owner, 'form[action$="/business-settings/inhouse-shop"]', { name: company, address: require('./shopper').PEOPLE.shop ?? 'شارع المثال، مبنى 1' });
        check('the owner: the platform has given its own shop a name', [['POST', '/admin/business-settings/inhouse-shop']], company, rows(`select id, name from shops where id = ${ours.id}`)[0].name, { note: words });
    }
    if (isBack) fs.unlinkSync(KEPT);
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
