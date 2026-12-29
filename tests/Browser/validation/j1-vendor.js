// The controls the redesign gave the panel of a shop and the seller centre, each used as a person uses it and held to the row, the file or the page that follows.
//
//   w js j1-vendor.js [--record] [--only=shell,centre,…] [--steps=BT-…]      (a world whose templates `scripts/validation/mark.php` has marked)
const { execFileSync } = require('child_process');
const fs = require('fs');
const { launch, signIn, visitor, go: open, rows, judge, artisan, BASE } = require('./lib');
const { inThePanel } = require('./panels');

const said = (name) => (process.argv.find((word) => word.startsWith(`--${name}=`)) || '').split('=')[1]?.split(',');
const only = said('only');
const onlySteps = said('steps');
const { check, faults, count } = judge('j1-vendor', { market: 'SA' });
const one = (sql) => { const row = rows(sql)[0]; return row ? String(Object.values(row)[0]) : null; };
const number = (sql) => Number(one(sql));
const SELLER = 'seller1.sa@world.test';
let page;
let browser;
let undo = [];
let isStale = false;

const go = (address) => open(page, address).catch(async (fault) => { if (!String(fault).includes('ERR_ABORTED')) throw fault; await page.waitForTimeout(1500); await open(page, address); });
const pause = (time) => page.waitForTimeout(time);
const button = (id) => page.locator(`[data-feature="${id}"]`);
const seen = (id) => button(id).locator('visible=true').first();
const isShown = (selector) => page.locator(selector).locator('visible=true').count().then((many) => many > 0);
const pathOf = (address) => { const url = new URL(address, BASE); return url.pathname + url.search; };
/** Waits until the database, or the page, says what it must; answers what it says in the end. */
const until = async (read, wanted, time = 9000) => {
    const end = Date.now() + time;
    for (;;) {
        const found = await read();
        if (JSON.stringify(found) === JSON.stringify(wanted) || Date.now() > end) return found;
        await pause(250);
    }
};
const step = async (id, scenario, expected, act) => {
    const ids = [id].flat();
    if (onlySteps && !ids.some((name) => onlySteps.includes(name))) return;
    let found;
    try { found = await act(); } catch (fault) { found = `stopped: ${`${String(fault.message).split('\n')[0]} ${String(fault.message).match(/(waiting for .*|<.* intercepts pointer events)/g)?.pop() || ''}`.slice(0, 380)}`; }
    check(scenario, ids.map((name) => ['id', name]), expected, found, { role: 'shop owner' });
};
/** A link or a button of a page leads where it says: the address it opens is the one that is expected. */
const leads = (id, from, wanted, { before = async () => {}, find = seen, what = 'leads to' } = {}) => step(id, `${id} on ${from} ${what} ${wanted}`, wanted, async () => {
    await go(from);
    await pause(700);
    await before();
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), (await find(id)).click()]);

    return decodeURIComponent(pathOf(page.url()));
});
/** A window that was shut stands open after the press. */
const opens = (id, address, window, before = async () => {}) => step(id, `${id} on ${address} opens ${window}`, [false, true], async () => {
    if (address) await go(address);
    await pause(700);
    await before();
    const was = await isShown(window);
    await seen(id).click();
    await pause(900);

    return [was, await isShown(window)];
});
const sure = async () => { await pause(600); await page.locator('.swal2-confirm').locator('visible=true').first().click(); };
/** The way to a colleague's telephone or letter box: what the link carries is what the database holds. */
const reaches = (id, address, wanted, before = async () => {}) => step(id, `${id} on ${address.split('?')[0]} writes to or calls whom it names`, wanted, async () => {
    await go(address);
    await before();
    // The address of a letter or a call is handed to the machine, and the machine of the test has nobody to hand it to.
    await page.evaluate(() => { window.handed = null; document.addEventListener('click', (event) => { const link = event.target.closest('a[href^="tel:"], a[href^="mailto:"]'); if (link) { event.preventDefault(); window.handed = link.getAttribute('href'); } }, true); });
    await seen(id).click();

    return page.evaluate(() => window.handed);
});
const wordsOf = (file) => (fs.readFileSync(file).subarray(0, 2).toString() === 'PK' ? execFileSync('unzip', ['-p', file, 'xl/*.xml'], { maxBuffer: 256 * 1024 * 1024 }).toString().replace(/&(amp|quot|#0?39|apos);/g, (word) => ({ '&amp;': '&', '&quot;': '"' }[word] || "'")) : fs.readFileSync(file).toString('latin1').startsWith('%PDF') ? execFileSync('pdftotext', ['-layout', file, '-'], { maxBuffer: 64 * 1024 * 1024 }).toString() : fs.readFileSync(file, 'utf8'));
/** A file is taken and read: it holds every word of `wanted`, and none of `never`. */
const paper = (id, address, wanted, { never = [], before = async () => {} } = {}) => step(id, `${id}: the file of ${address.split('?')[0]} holds what the database holds`, { held: wanted().length, never: 0 }, async () => {
    await go(address);
    await pause(700);
    await before();
    const taken = page.waitForEvent('download', { timeout: 40000 });
    const other = page.context().waitForEvent('page', { timeout: 40000 }).catch(() => null);
    await seen(id).click();
    const file = await Promise.race([taken, other.then((opened) => opened && opened.waitForEvent('download', { timeout: 40000 })).then((got) => got || taken)]);
    const text = wordsOf(await file.path()).replace(/\s+/g, ' ');
    const missing = wanted().filter((word) => !text.includes(String(word)));

    return { held: wanted().length - missing.length, never: never.filter((word) => text.includes(String(word))).length, ...(missing.length ? { missing: missing.slice(0, 4), file: file.suggestedFilename() } : {}) };
});

const columns = (table) => rows(`SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='${table}' AND COLUMN_NAME<>'id' AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION`).map(({ c }) => c);
const quoted = (value) => (value === null ? 'NULL' : typeof value === 'number' ? value : /^(NOW\(\)|CURDATE\(\))/.test(value) ? value : `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`);
/** One row like another, with what makes it different. It is gone again when its group is done. */
const like = (table, id, other = {}) => {
    const all = columns(table);
    rows(`INSERT INTO \`${table}\` (${all.map((name) => `\`${name}\``).join(',')}) SELECT ${all.map((name) => (name in other ? quoted(other[name]) : `\`${name}\``)).join(',')} FROM \`${table}\` WHERE id=${id}`);
    const made = one(`SELECT MAX(id) FROM \`${table}\``);
    undo.push(`DELETE FROM \`${table}\` WHERE id=${made}`);

    return made;
};
const made = (table, values) => {
    rows(`INSERT INTO \`${table}\` (${Object.keys(values).map((name) => `\`${name}\``).join(',')}) VALUES (${Object.values(values).map(quoted).join(',')})`);
    const id = one(`SELECT MAX(id) FROM \`${table}\``);
    undo.push(`DELETE FROM \`${table}\` WHERE id=${id}`);

    return id;
};
/** Changes a row for the time of a group, and remembers how it stood. */
const lend = (table, id, values) => {
    const was = rows(`SELECT ${Object.keys(values).map((name) => `\`${name}\``).join(',')} FROM \`${table}\` WHERE id=${id}`)[0];
    const set = (all) => `UPDATE \`${table}\` SET ${Object.entries(all).map(([name, value]) => `\`${name}\`=${quoted(value)}`).join(',')} WHERE id=${id}`;
    undo.push(set(was));
    rows(set(values));
};
/** A switch asks whether it is meant, and is turned in the database once it was. */
const turns = (id, address, expected, read, before = async () => {}) => step(id, `${id}: the switch on ${address.split('?')[0]} is turned after it was asked about`, expected, async () => {
    await go(address);
    await pause(800);
    await before();
    const was = read();
    await button(id).first().locator('.switcher').click();
    await pause(700);
    await page.locator('#toggle-status-modal-ok-button').locator('visible=true').first().click();

    return [was, await until(read, expected[1])];
});
/** A setting of the platform for the time of a group. */
const setting = (name, value) => {
    const id = one(`SELECT id FROM business_settings WHERE type='${name}'`);
    if (id) lend('business_settings', id, { value }); else made('business_settings', { type: name, value, created_at: 'NOW()', updated_at: 'NOW()' });
    artisan('cache:clear');
    isStale = true;
};
/** An order of the shop like one that is there, its lines with it, for one group. */
const parcel = (other = {}, from = 100095) => {
    const id = like('orders', from, { ...now, ...other });
    for (const line of rows(`SELECT id FROM order_details WHERE order_id=${from} ORDER BY id`)) like('order_details', line.id, { order_id: Number(id), delivery_status: other.order_status || 'processing', refund_request: 0, ...now });
    undo.push(...['order_status_histories', 'order_edit_histories', 'offline_payments', 'order_delivery_verifications', 'order_expected_delivery_histories'].map((table) => `DELETE FROM ${table} WHERE order_id=${id}`));

    return id;
};
const order = (id) => rows(`SELECT * FROM orders WHERE id=${id}`)[0];
const now = { created_at: 'NOW()', updated_at: 'NOW()' };
/** A file in the public store of the world. */
const laid = (name, text) => artisan('tinker', `--execute=Illuminate\\Support\\Facades\\Storage::disk("public")->put("${name}", "${text}");`);

const groups = {
    shell: async () => {
        const home = '/vendor/overview';
        for (const [key, wanted] of [['orders', '/vendor/orders'], ['inventory', '/vendor/inventory'], ['operations', '/vendor/issues']]) {
            await leads('BT-1d9faa746d', home, wanted, { find: (id) => page.locator(`[data-feature="${id}"][data-section="${key}"]`), what: `(${key}) leads to` });
        }
        await leads('BT-f364325575', '/vendor/inventory', '/vendor/inventory/movements', { find: (id) => page.locator(`[data-feature="${id}"][data-item="sc-inventory.movements"]`) });
        await leads('BT-9d8e4e1088', home, '/vendor/help');
        await leads('BT-5f727b74b6', home, '/vendor/products');
        await step(['BT-1fe5f57966', 'BT-ebd7ce4520'], 'the search opens with the keyboard in its field, finds an order by its number, and its cross puts it away', [false, true, true, false], async () => {
            await go(home);
            await pause(700);
            const was = await isShown('#k-seek');
            await seen('BT-1fe5f57966').click();
            const isOpen = await isShown('#k-seek') && await page.evaluate(() => document.activeElement.matches('[data-k-seek-asks]'));
            const order = one("SELECT MAX(id) FROM orders WHERE seller_id=1 AND seller_is='seller' AND order_type='default_type' AND storefront_country='SA'");
            await page.keyboard.type(order, { delay: 30 });
            const isFound = await until(() => page.locator('#k-seek-found a.k-hit').evaluateAll((all, wanted) => all.some((line) => line.href.includes(wanted)), order), true);
            await seen('BT-ebd7ce4520').click();
            await pause(300);

            return [was, isOpen, isFound, await isShown('#k-seek')];
        });
        await step(['BT-4e6ff33855', 'BT-2d627a1966'], 'the rows of a list stand closer, and wide again, and the next page remembers it', [true, true], async () => {
            const height = async () => { await go('/vendor/orders?view=delivered'); await pause(500); return page.locator('table.k-table tbody tr').first().evaluate((row) => row.getBoundingClientRect().height); };
            await go('/vendor/orders');
            await Promise.all([page.waitForNavigation(), seen('BT-4e6ff33855').click()]);
            const close = await height();
            await Promise.all([page.waitForNavigation(), seen('BT-2d627a1966').click()]);
            const wide = await height();

            return [close < wide, await page.locator('[data-feature="BT-2d627a1966"][aria-current="true"]').count() === 1];
        });
        for (const [id, wanted] of [['BT-9cd53134e8', '.k-account'], ['BT-bff4d25cb5', '.k-told']]) {
            await opens(id, home, wanted);
        }
        await page.setViewportSize({ width: 390, height: 844 });
        for (const [place, wanted] of [['orders', '/vendor/orders'], ['inventory', '/vendor/inventory']]) {
            await leads('BT-34182517de', home, wanted, { find: (id) => page.locator(`[data-feature="${id}"][href$="${wanted}"]`), what: `(${place}, on a phone) leads to` });
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
    },
    centre: async () => {
        const matter = (title, severity, category, many) => { for (let at = 0; at < many; at++) made('seller_insights', { seller_id: 1, type: `tick_${title}`, category, severity, status: 'open', title, body: `Tick ${at}`, entity_type: 'order', entity_id: 100006 + at, metric: 0, impact: 0, impact_score: 90 - at, affected_count: 1, fingerprint: `tick-${title}-${at}`, first_detected_at: 'NOW()', last_detected_at: 'NOW()', detection_count: 1, escalation_level: 0, ...now }); };
        rows("UPDATE seller_insights SET status=CONCAT('kept_', status) WHERE seller_id=1 AND status IN ('open','detected')");
        undo.push("UPDATE seller_insights SET status=REPLACE(status, 'kept_', '') WHERE seller_id=1 AND status LIKE 'kept_%'");
        matter('order_not_confirmed', 'critical', 'orders', 7);
        matter('low_stock', 'high', 'inventory', 6);
        const tower = '/vendor/control-tower';
        const matters = (category) => page.locator(`[data-k-of="${category}"]`).locator('visible=true').count();
        await step('BT-7e50efce46', 'a lamp of the tower leaves the matters of its part alone, and all of them when it is pressed again', [[1, 1], [0, 1], [1, 1]], async () => {
            await go(tower);
            await pause(700);
            const both = async () => [await matters('orders'), await matters('inventory')];
            const lamp = page.locator('[data-feature="BT-7e50efce46"][data-k-light="inventory"]');
            const all = await both();
            await lamp.click();
            const some = await both();
            await lamp.click();

            return [all, some, await both()];
        });
        await step('BT-f24f7b69f1', 'the rest of the matters of one kind is shown when it is asked for', [4, 7], async () => {
            await go(tower);
            await pause(700);
            const lines = () => page.locator('[data-k-of="orders"] ol > li').locator('visible=true').count();
            const was = await lines();
            await seen('BT-f24f7b69f1').click();

            return [was, await lines()];
        });
        await step('BT-3f53d33dc0', 'the tower asked anew shows what was settled meanwhile no more', [2, 1], async () => {
            await go(tower);
            await pause(500);
            const kinds = () => page.locator('[data-k-of]').count();
            const was = await kinds();
            rows("UPDATE seller_insights SET status='resolved' WHERE seller_id=1 AND type='tick_low_stock'");
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), seen('BT-3f53d33dc0').click()]);
            const is = await kinds();
            rows("UPDATE seller_insights SET status='open' WHERE seller_id=1 AND type='tick_low_stock'");

            return [was, is];
        });
        await step(['BT-e83b9c6870', 'BT-8d36095620'], 'the labels of a pile are walked through, forth and back', ['1 / 7', '2 / 7', '1 / 7'], async () => {
            await go('/vendor/issues');
            await pause(900);
            const at = () => page.locator('[data-k-walked]').innerText().then((text) => text.trim());
            const was = await at();
            await seen('BT-e83b9c6870').click();
            const next = await until(at, '2 / 7');
            await seen('BT-8d36095620').click();

            return [was, next, await until(at, '1 / 7')];
        });
        await step('BT-f673100ecb', 'the rest of a pile beside the stage is shown when it is asked for', [3, 6], async () => {
            await go('/vendor/issues');
            await pause(700);
            const slips = () => page.locator('.k-pile.is-next').first().locator('ol > li').locator('visible=true').count();
            const was = await slips();
            await seen('BT-f673100ecb').click();

            return [was, await slips()];
        });
        const mine = "seller_id=1 AND seller_is='seller'";
        const listed = () => page.locator('table.k-table tbody [data-k-row-select]').evaluateAll((all) => all.map((box) => box.value));
        await step(['BT-e42e1ea26a', 'FL-b7f9a1e226'], 'the filter of the orders opens and leaves the orders it was asked for', [false, true, true, true], async () => {
            await go('/vendor/orders');
            await pause(700);
            const was = await isShown('#k-asks');
            await seen('BT-e42e1ea26a').click();
            await pause(600);
            const isOpen = await isShown('#k-asks');
            const wanted = page.locator('#k-asks-form [value="canceled"]').first();
            const field = await wanted.getAttribute('name');
            await wanted.evaluate((box) => box.closest('label').click());
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('button[form="k-asks-form"]').click()]);
            await pause(500);
            const ids = await listed();

            return [was, isOpen, new URL(page.url()).searchParams.get(field) === 'canceled', ids.length > 0 && number(`SELECT COUNT(*) FROM orders WHERE ${mine} AND order_status='canceled' AND id IN (${ids})`) === ids.length];
        });
        await step('BT-7a6943f7d9', 'the chosen orders are let go again', [2, 0], async () => {
            await go('/vendor/orders?view=delivered');
            await pause(700);
            for (const at of [0, 1]) await page.locator('tbody [data-k-row-select]').nth(at).check({ force: true });
            const chosen = () => page.locator('tbody [data-k-row-select]:checked').count();
            const was = await chosen();
            await seen('BT-7a6943f7d9').click();
            await pause(300);

            return [was, await chosen()];
        });
        const [late, early] = [one(`SELECT MAX(id) FROM orders WHERE ${mine} AND order_status='delivered' AND storefront_country='SA'`), one(`SELECT MIN(id) FROM orders WHERE ${mine} AND order_status='canceled' AND storefront_country='SA'`)];
        await step('FL-486d33eb94', 'the sheet of the chosen orders holds them and no other', [true, true, false], async () => {
            await go('/vendor/orders?view=delivered');
            await pause(700);
            const [first, second, third] = await listed();
            for (const at of [0, 1]) await page.locator('tbody [data-k-row-select]').nth(at).check({ force: true });
            const taken = page.waitForEvent('download', { timeout: 40000 });
            await page.locator('[data-feature="FL-486d33eb94"][target="_self"] button[type=submit]').click();
            const text = wordsOf(await (await taken).path());

            return [first, second, third].map((id) => new RegExp(`>${id}<`).test(text));
        });
        await paper('EX-45a597009f', '/vendor/orders?view=delivered', () => [late], { never: [`>${early}<`] });
        const moved = rows("SELECT m.product_id, m.type, p.name FROM stock_movements m JOIN products p ON p.id=m.product_id WHERE m.seller_id=1 ORDER BY m.id DESC LIMIT 1")[0];
        const other = one(`SELECT p.name FROM stock_movements m JOIN products p ON p.id=m.product_id WHERE m.seller_id=1 AND p.name<>'${moved.name.replace(/'/g, "''")}' LIMIT 1`);
        await paper('EX-b5ad229321', `/vendor/inventory/movements?product_id=${moved.product_id}`, () => [moved.name], { never: [other] });
        await paper('EX-7c1ec3fdfd', `/vendor/orders/${late}`, () => [late]);
        await step('BT-c40d628750', 'the question mark over the days of stock says what they are counted from', [false, true], async () => {
            await go('/vendor/inventory');
            await pause(700);
            const tip = page.locator('.k-tip').locator('visible=true');
            const was = await tip.count() > 0;
            await seen('BT-c40d628750').scrollIntoViewIfNeeded();
            await seen('BT-c40d628750').hover();
            await pause(700);

            return [was, (await tip.first().innerText()).trim() === await seen('BT-c40d628750').getAttribute('data-k-tip')];
        });
        await step('BT-f041cc0d44', 'what was sold is read as a table with a row for each day, and as a drawing again', [[true, false], [false, true], true, [true, false]], async () => {
            await go('/vendor/overview?range=30d');
            await pause(900);
            const both = async () => [await isShown('.k-course__sold .k-earned__sky'), await isShown('.k-course__sold .k-earned__table')];
            const drawing = await both();
            await seen('BT-f041cc0d44').click();
            const table = await both();
            const days = await page.locator('.k-course__sold .k-earned__table tbody tr').count();
            await seen('BT-f041cc0d44').click();

            return [drawing, table, days > 6, await both()];
        });
    },
    rule: async () => {
        const rule = () => made('seller_automation_rules', { seller_id: 1, name: 'Tick rule', trigger: 'low_stock', action: 'hide_listing', trigger_settings: '{"threshold":3}', action_settings: '{}', scope: '{}', status: 'paused', max_actions_per_run: 50, cooldown_minutes: 15, run_count: 0, applied_count: 0, consecutive_failures: 0, ...now });
        const id = rule();
        const address = `/vendor/automation/${id}/edit`;
        const there = () => number(`SELECT COUNT(*) FROM seller_automation_rules WHERE id=${id}`);
        await step(['BT-8399971adf', 'BT-bb51cd2168'], 'a rule is asked about before it goes, and stays when that is wanted', [false, true, false, 1], async () => {
            await go(address);
            await pause(700);
            const asks = () => isShown('#k-rule-goes');
            const was = await asks();
            await seen('BT-8399971adf').click();
            await pause(600);
            const isAsked = await asks();
            await seen('BT-bb51cd2168').click();
            await pause(600);

            return [was, isAsked, await asks(), there()];
        });
        await step('BT-f237c47087', 'the note that a rule was kept is put away by its cross', [1, 0], async () => {
            await go(address);
            await page.locator('form [name=name]').first().fill('Tick rule again');
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('button[name=status][value=paused]').click()]);
            const notes = () => page.locator('#k-toasts .k-toast').locator('visible=true').count();
            const was = await notes();
            await seen('BT-f237c47087').click();
            await pause(200);

            return [was, await notes()];
        });
    },
    menus: async () => {
        const centre = [['MN-4b2470c4f2', 'growth', '/vendor/clearance-sale'], ['MN-59c8812da7', 'home', '/vendor/dashboard'], ['MN-7c84f4fda2', 'orders', '/vendor/orders?view=shipped'], ['MN-872b241c3c', 'orders', '/vendor/messages/index/customer'],
            ['MN-c2d3bca0a2', 'orders', '/vendor/orders?view=ready_to_ship'], ['MN-f2b81ebc3b', 'orders', '/vendor/orders?view=cancelled'], ['MN-fef788274f', 'orders', '/vendor/orders?view=delivered']];
        for (const [id, section, wanted] of centre) {
            await step(id, `the entry of the menu of the seller centre leads to ${wanted}`, [wanted, true], async () => {
                await go('/vendor/overview');
                await pause(500);
                const entry = page.locator(`.v2-nav-item[href$="${wanted}"], .v2-nav-child[href$="${wanted}"]`).locator('visible=true').first();
                if (!await entry.count()) await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator(`.v2-rail-btn[data-section="${section}"]`).click()]);
                await pause(600);
                await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), entry.click()]);

                return [pathOf(page.url()), await page.locator('h1').first().innerText().then((text) => text.trim() !== '')];
            });
        }
        const panel = [['MN-008ed0b6bd', 'orders', '/vendor/refund/index/pending', 'v-refunds'], ['MN-98abde263c', 'orders', '/vendor/refund/index/refunded', 'v-refunds'], ['MN-438191c7c7', 'settings', '/vendor/business-settings/seller-verification'], ['MN-61d9de035f', 'people', '/vendor/delivery-man/list'],
            ['MN-6abbce86e5', 'settings', '/vendor/business-settings/withdraw'], ['MN-906181aa82', 'people', '/vendor/delivery-man/withdraw/index'], ['MN-ac88a51608', 'settings', '/vendor/profile/update/1'], ['MN-d7e7556b1c', 'reports', '/vendor/analytics']];
        for (const [id, section, wanted, parent] of panel) {
            await step(id, `the entry of the menu of the shop leads to ${wanted}`, [wanted, true], async () => {
                await go('/vendor/dashboard');
                await pause(600);
                await page.locator(`.v2-rail-btn[data-section="${section}"]`).click();
                await pause(600);
                const entry = page.locator(`.v2-ctx-section[data-section="${section}"] a[href*="${wanted}"]`).locator('visible=true').first();
                if (parent && !await entry.count()) await page.locator(`[data-item="${parent}"]`).click();
                await pause(500);
                await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), entry.click()]);

                return [pathOf(page.url()).startsWith(wanted) ? wanted : pathOf(page.url()), await page.locator('h1').first().innerText().then((text) => text.trim() !== '')];
            });
        }
    },
    riders: async () => {
        const rider = like('delivery_men', 1, { seller_id: 1, f_name: 'Tick', l_name: 'Rider', phone: '550000999', full_phone: '966550000999', email: 'tick.rider@world.test', auth_token: 'tick' });
        const other = like('delivery_men', 1, { seller_id: 1, f_name: 'Second', l_name: 'Carrier', phone: '550000998', full_phone: '966550000998', email: 'second.carrier@world.test', auth_token: 'tick' });
        const purse = made('deliveryman_wallets', { delivery_man_id: rider, current_balance: 40, cash_in_hand: 90, pending_withdraw: 0, total_withdraw: 0, ...now });
        for (const [id, status] of [[100006, 'delivered'], [100128, 'out_for_delivery']]) { lend('orders', id, { delivery_man_id: rider, deliveryman_charge: 7 }); made('order_status_histories', { order_id: id, user_id: 1, user_type: 'seller', status, cause: null, ...now }); }
        const lanes = () => page.locator('.k-lane h2').allInnerTexts().then((all) => all.map((name) => name.trim()));
        const list = '/vendor/delivery-man/list';
        await reaches('BT-ca6330e229', `${list}?search=Tick`, 'mailto:tick.rider@world.test');
        await step('FL-8acf30442f', 'the riders are searched by name', ['Second Carrier'], async () => {
            await go(list);
            await button('FL-8acf30442f').locator('[name=search]').fill('Second');
            await Promise.all([page.waitForNavigation(), button('FL-8acf30442f').locator('[name=search]').press('Enter')]);

            return lanes();
        });
        await turns('FM-f6afa02e3d', `${list}?search=Second`, [1, 0], () => number(`SELECT is_active FROM delivery_men WHERE id=${other}`));
        await step(['BT-44614e3d77', 'FM-3e75531641'], 'a rider is asked about and then leaves the shop', [1, 1, 0], async () => {
            const there = () => number(`SELECT COUNT(*) FROM delivery_men WHERE id=${other}`);
            await go(`${list}?search=Second`);
            await pause(600);
            const was = there();
            await seen('BT-44614e3d77').click();
            await pause(700);
            const asked = there();
            await sure();

            return [was, asked, await until(there, 0)];
        });
        await step('BT-623064fad3', 'the sheet of a rider is changed and saved after it was asked about', 'Tack', async () => {
            await go(`/vendor/delivery-man/update/${rider}`);
            await pause(800);
            await page.locator('#update-delivery-man-form [name=f_name]').fill('Tack');
            await seen('BT-623064fad3').click();
            await sure();

            return until(() => one(`SELECT f_name FROM delivery_men WHERE id=${rider}`), 'Tack');
        });
        await step('BT-9869bb7c61', 'all the cash a rider holds is written into the field, and is with the shop once it is sent', [90, 0], async () => {
            await go(`/vendor/delivery-man/wallet/cash-collect/${rider}`);
            await pause(700);
            await seen('BT-9869bb7c61').click();
            const written = Number(await page.locator('#cash-taken').inputValue());
            await page.locator('form:has(#cash-taken) button[type=submit]').click();

            return [written, await until(() => number(`SELECT cash_in_hand FROM deliveryman_wallets WHERE delivery_man_id=${rider}`), 0)];
        });
        undo.push(`DELETE FROM delivery_man_transactions WHERE delivery_man_id=${rider}`, `DELETE FROM deliveryman_wallets WHERE id=${purse}`);
        const found = async (id, address, line) => step(id, `the orders of a rider on ${address.split('/').at(-2)} are searched by number`, [['100006', '100128'], ['100128']], async () => {
            await go(address);
            await pause(600);
            const all = () => page.locator(line).allInnerTexts().then((numbers) => numbers.map((text) => text.trim()).sort());
            const was = await all();
            await button(id).locator('[name=search]').fill('100128');
            await Promise.all([page.waitForNavigation(), button(id).locator('[name=search]').press('Enter')]);

            return [was, await all()];
        });
        await found('FL-1df11b109b', `/vendor/delivery-man/wallet/earning/${rider}`, '#set-rows li > a');
        await found('FL-f0956fe754', `/vendor/delivery-man/wallet/order-history/${rider}`, '#set-rows .k-run__no');
        await step('BT-d4a27d1658', 'the days of an order on the road are told in a window', [false, true, true], async () => {
            await go(`/vendor/delivery-man/wallet/order-history/${rider}?search=100128`);
            await pause(700);
            const was = await isShown('#exampleModalLong');
            await seen('BT-d4a27d1658').click();
            await pause(1500);

            return [was, await isShown('#exampleModalLong'), (await page.locator('#exampleModalLong').innerText()).includes('100128')];
        });
        const asks = made('withdraw_requests', { delivery_man_id: rider, seller_id: 1, amount: 5, currency_code: 'SAR', approved: 0, ...now });
        await step('BT-f0d294d376', 'the request of a rider beside the page is put away again', [true, false], async () => {
            await go('/vendor/delivery-man/withdraw/index');
            await pause(800);
            await page.locator(`[data-url$="/details/${asks}"], [data-action$="/details/${asks}"], [href$="/details/${asks}"], [onclick*="/${asks}"]`).locator('visible=true').first().click();
            await pause(1500);
            const side = () => page.locator('.withdraw-info-sidebar').evaluate((box) => { const at = box.getBoundingClientRect(); return at.width > 0 && at.right > 8 && at.left < innerWidth - 8 && getComputedStyle(box).visibility !== 'hidden'; }).catch(() => false);
            const was = await side();
            await seen('BT-f0d294d376').click();
            await pause(1200);

            return [was, await side()];
        });
        const contact = made('emergency_contacts', { user_id: 1, name: 'Tick desk', phone: '+966550000777', status: 1, ...now });
        await step('BT-fb2d4f7e2c', 'a number of the help line is asked about and then struck out', [1, 0], async () => {
            const there = () => number(`SELECT COUNT(*) FROM emergency_contacts WHERE id=${contact}`);
            await go('/vendor/delivery-man/emergency-contact/index');
            await pause(600);
            await page.locator(`[data-feature="BT-fb2d4f7e2c"][data-id="delete-contact-${contact}"]`).click();
            await pause(500);
            const asked = there();
            await sure();

            return [asked, await until(there, 0)];
        });
    },
    answers: async () => {
        setting('vendor_review_reply_status', '1');
        const [line, product] = Object.values(rows('SELECT id, product_id FROM order_details WHERE order_id=100194 ORDER BY id LIMIT 1')[0]);
        lend('order_details', line, { refund_request: 1 });
        lend('orders', 100194, { delivery_man_id: 1 });
        const [mail, phone] = Object.values(rows('SELECT email, phone FROM delivery_men WHERE id=1')[0]);
        const asked = () => { const id = like('refund_requests', 24, { status: 'pending', change_by: null, approved_count: 0, denied_count: 0, order_details_id: Number(line), product_id: Number(product), rejected_note: null, approved_note: null, ...now }); undo.push(`DELETE FROM refund_statuses WHERE refund_request_id=${id}`); return id; };
        const decided = (id) => Object.values(rows(`SELECT status, COALESCE(approved_note, rejected_note) note FROM refund_requests WHERE id=${id}`)[0]);
        const first = asked();
        const page1 = `/vendor/refund/details/${first}`;
        await leads('BT-88238e3c73', page1, '/vendor/refund/index/pending');
        await reaches('BT-86242ba379', page1, `tel:${phone}`);
        await reaches('BT-cb1016f97f', page1, `mailto:${mail}`);
        const answer = (id, opener, window, note, send) => async () => {
            await pause(700);
            const was = await isShown(window);
            await opener().click();
            await pause(800);
            await page.locator(`${window} textarea`).fill(note);
            await page.locator(`${window} [data-feature="${send}"]`).click();
            await sure();
            const wanted = [send === 'BT-28171ca8c0' ? 'approved' : 'rejected', note];

            return [was, ...await until(() => decided(id), wanted, 15000)];
        };
        await step(['BT-370ebb53d0', 'BT-53bda80895'], 'a return is refused with its reason on its own page', [false, 'rejected', 'It was worn'], async () => { await go(page1); return answer(first, () => seen('BT-370ebb53d0'), '#rejectModal', 'It was worn', 'BT-53bda80895')(); });
        const second = asked();
        await step(['BT-49b67d4c28', 'BT-28171ca8c0'], 'a return is accepted with a note on its own page', [false, 'approved', 'Send it back'], async () => { await go(`/vendor/refund/details/${second}`); return answer(second, () => seen('BT-49b67d4c28'), '#approveModal', 'Send it back', 'BT-28171ca8c0')(); });
        const third = asked();
        await step(['BT-955ea77b1e', 'BT-28171ca8c0'], 'a return is accepted from the list', [false, 'approved', 'We take it'], async () => { await go('/vendor/refund/index/pending'); return answer(third, () => page.locator(`[data-feature="BT-955ea77b1e"][data-target="#approveModal-${third}"]`), `#approveModal-${third}`, 'We take it', 'BT-28171ca8c0')(); });

        const shown = (id) => () => number(`SELECT status FROM reviews WHERE id=${id}`);
        const reply = (id) => () => one(`SELECT reply_text FROM review_replies WHERE review_id=${id}`);
        const word = like('reviews', 13, { comment: 'Tick of the book', ...now });
        const other = like('reviews', 13, { comment: 'Tick of the file', ...now });
        undo.push(`DELETE FROM review_replies WHERE review_id IN (${word},${other})`);
        const turnsOne = async (id, address, review, before) => step(id, `a review is hidden from the shop on ${address.split('?')[0]}`, [1, 0], async () => {
            await go(address);
            await pause(800);
            await before?.();
            const was = shown(review)();
            await page.locator(`[data-feature="${id}"][id="reviews-status${review}-form"] .switcher`).click();
            await pause(700);
            await page.locator('#toggle-status-modal-ok-button').locator('visible=true').first().click();

            return [was, await until(shown(review), 0)];
        });
        const file = '/vendor/products/view/9#reviews';
        await turnsOne('FM-c2f15ab0e9', '/vendor/reviews/index?searchValue=Tick', word);
        await turnsOne('FM-655dfd7230', file, other);
        await step('FM-c56719735c', 'the shop answers a review in the book of its visitors', [null, 'Thank you for the words'], async () => {
            await go('/vendor/reviews/index?searchValue=Tick');
            await pause(700);
            const was = reply(word)();
            const place = page.locator(`#review-update-for-${word}`);
            if (await place.getAttribute('open') === null) await place.locator('summary').click();
            await place.locator('textarea').fill('Thank you for the words');
            await place.locator('button[type=submit]').click();

            return [was, await until(reply(word), 'Thank you for the words')];
        });
        await step('FM-e9f6116950', 'the shop answers a review on the file of the product', [null, 'We heard you'], async () => {
            await go(file);
            await pause(800);
            const was = reply(other)();
            await page.locator(`[data-target="#review-update-for-${other}"]`).click();
            await pause(600);
            await page.locator(`#review-update-for-${other} textarea`).fill('We heard you');
            await page.locator(`#review-update-for-${other} button[type=submit]`).click();

            return [was, await until(reply(other), 'We heard you')];
        });
    },
    coupons: async () => {
        const id = like('coupons', 5, { seller_id: 1, code: 'TICK01', title: 'Tick coupon', storefront_country: 'SA', status: 1, ...now });
        const list = '/vendor/coupon/index?searchValue=TICK01';
        await step('BT-5e62a42409', 'a code nobody had is written into the field', [true, true], async () => {
            await go('/vendor/coupon/index');
            await pause(700);
            const code = () => page.locator('#code').inputValue();
            const was = await code();
            await seen('BT-5e62a42409').click();
            const is = await code();

            return [/^[A-Z0-9]{6,10}$/.test(is), is !== was];
        });
        await step('BT-99e2a06d3d', 'a coupon is read in its window', [false, true, true], async () => {
            await go(list);
            await pause(700);
            const was = await isShown('#quick-view');
            await seen('BT-99e2a06d3d').click();
            await pause(1500);

            return [was, await isShown('#quick-view'), (await page.locator('#quick-view-modal').innerText()).includes('TICK01')];
        });
        await turns('FM-2281721202', list, [1, 0], () => number(`SELECT status FROM coupons WHERE id=${id}`));
        await step(['BT-b17d355e7e', 'FM-8f97d06fbe'], 'a coupon is asked about and then thrown away', [1, 0], async () => {
            const there = () => number(`SELECT COUNT(*) FROM coupons WHERE id=${id}`);
            await go(list);
            await pause(700);
            await seen('BT-b17d355e7e').click();
            await pause(500);
            const asked = there();
            await sure();

            return [asked, await until(there, 0)];
        });
    },
    parcels: async () => {
        const late = { created_at: new Date(Date.now() - 6 * 864e5).toISOString().slice(0, 19).replace('T', ' ') };
        const stands = (id) => () => order(id).order_status;
        const at = (id) => `/vendor/orders/list/all?searchValue=${id}`;
        const ids = [parcel({ order_status: 'pending' }), parcel({ order_status: 'pending' }), parcel({ order_status: 'pending', ...late })];
        const look = async (id) => { await go(at(id)); await pause(700); await seen('BT-3e966ca51d').click(); await page.locator('#k-side .k-glance').waitFor({ timeout: 9000 }); await pause(500); };
        await step('BT-7709b0d6f2', 'the next step of an order in the list is asked about and then taken', ['pending', 'pending', 'confirmed'], async () => {
            await go(at(ids[0]));
            await pause(700);
            const was = stands(ids[0])();
            const next = page.locator(`[data-feature="BT-7709b0d6f2"][value="${ids[0]}"]`);
            await next.click();
            await pause(600);
            const asked = stands(ids[0])();
            await next.click();

            return [was, asked, await until(stands(ids[0]), 'confirmed')];
        });
        await step(['BT-3e966ca51d', 'RT-eb6c81e97f', 'SC-4d738cac69'], 'an order of the list is looked at beside it: its number, its goods and where it stands', [false, true, true, 'قيد الانتظار'], async () => {
            await go(at(ids[1]));
            await pause(700);
            const was = await isShown('#k-side .k-glance');
            const answered = page.waitForResponse((answer) => answer.url().includes(`/orders/quick-view/${ids[1]}`));
            await seen('BT-3e966ca51d').click();
            const isAnswered = (await answered).ok();
            await page.locator('#k-side .k-glance').waitFor();
            await pause(500);
            const text = await page.locator('#k-side .k-glance').innerText();
            const names = rows(`SELECT p.name, d.qty, (SELECT t.value FROM translations t WHERE t.translationable_type='App\\\\Models\\\\Product' AND t.translationable_id=p.id AND t.\`key\`='name' AND t.locale='sa' LIMIT 1) said FROM order_details d JOIN products p ON p.id=d.product_id WHERE d.order_id=${ids[1]}`);
            const state = (await page.locator('#k-side .k-stages [aria-current=step] span').innerText()).trim();

            return [was, isAnswered, (await page.locator('#k-side').innerText()).includes(ids[1]) && names.length > 0 && names.every(({ name, said, qty }) => (text.includes(name) || (said && text.includes(said))) && text.includes(`× ${qty}`)) && await page.locator('#k-side .k-glance__lines li').count() === names.length, state];
        });
        await step('SC-5d6b065284', 'the line of an order in the list says where the order stands, whatever that is', ['قيد الانتظار', 'قيد التغليف', 'خرج للتوصيل', 'تعذّر التوصيل'], async () => {
            const words = [];
            for (const status of ['pending', 'processing', 'out_for_delivery', 'failed']) {
                rows(`UPDATE orders SET order_status='${status}' WHERE id=${ids[1]}`);
                await go(at(ids[1]));
                words.push((await page.locator(`tr:has([data-k-row-select][value="${ids[1]}"]) [data-k-state] .k-state, tr[data-k-row="${ids[1]}"] [data-k-state] .k-state`).first().innerText()).trim());
            }
            rows(`UPDATE orders SET order_status='pending' WHERE id=${ids[1]}`);

            return words;
        });
        await step('BT-819efa9190', 'the next step is taken from the look beside the list', ['pending', 'confirmed'], async () => {
            await look(ids[1]);
            const was = stands(ids[1])();
            await seen('BT-819efa9190').click();
            await pause(500);
            await seen('BT-819efa9190').click();

            return [was, await until(stands(ids[1]), 'confirmed')];
        });
        await paper('EX-0cc7e8eed3', at(ids[1]), () => [ids[1]], { before: async () => { await seen('BT-3e966ca51d').click(); await page.locator('#k-side .k-glance').waitFor(); await pause(500); } });
        await step('BT-d840e7097f', 'the parcel that must leave today is taken a step on from the rail', ['pending', 'confirmed'], async () => {
            await go('/vendor/orders/list/all');
            await pause(700);
            const was = stands(ids[2])();
            const next = page.locator(`[data-feature="BT-d840e7097f"][value="${ids[2]}"]`);
            await next.click();
            await pause(600);
            await next.click();

            return [was, await until(stands(ids[2]), 'confirmed')];
        });
    },
    order: async () => {
        const long = `Tick ${'please leave it with the neighbour on the second floor. '.repeat(6)}`;
        const customer = rows('SELECT email, phone FROM users WHERE id=78')[0];
        const rider = like('delivery_men', 1, { seller_id: 1, f_name: 'Tick', l_name: 'Rider', phone: '550000997', full_phone: '966550000997', email: 'tick.rider@world.test', auth_token: 'tick' });
        const id = parcel({ order_status: 'processing', shipping_responsibility: 'sellerwise_shipping', order_note: long });
        const address = `/vendor/orders/details/${id}`;
        const beside = (sign, dir) => one(`SELECT id FROM orders WHERE seller_id=1 AND seller_is='seller' AND id${sign}100095 AND storefront_country IN ('SA','AE') ORDER BY id ${dir} LIMIT 1`);
        await leads('BT-914ed76bb0', '/vendor/orders/details/100095', `/vendor/orders/details/${beside('<', 'DESC')}`);
        await leads('BT-d2b75da9b4', '/vendor/orders/details/100095', `/vendor/orders/details/${beside('>', 'ASC')}`);
        await reaches('BT-3d56d4b755', address, `tel:${customer.phone}`);
        await reaches('BT-d502c59ee3', address, `mailto:${customer.email}`);
        await paper('EX-4d4bfd8532', address, () => [id]);
        await step('BT-9f1112e7b9', 'the whole of a long note is read in its window', [false, true], async () => {
            await go(address);
            await pause(700);
            const isWhole = async () => await isShown('#orderNoteModal') && (await page.locator('#orderNoteModal').innerText()).replace(/\s+/g, ' ').includes(long.trim());
            const was = await isWhole();
            await seen('BT-9f1112e7b9').click();
            await pause(900);

            return [was, await isWhole()];
        });
        await step(['BT-a83158d1a6', 'FM-3347892dd3'], 'the address of an order is changed in its window', ['Tick Receiver', '+966550000123', 'Invented building 9, Tick Street'], async () => {
            await go(address);
            await pause(900);
            await seen('BT-a83158d1a6').click();
            await pause(900);
            const form = page.locator('#shippingAddressUpdateModal form');
            await form.locator('[name=name]').fill('Tick Receiver');
            const phone = form.locator('input[type=tel]:visible').first();
            await phone.fill('+966550000123');
            await form.locator('[name=address]').fill('Invented building 9, Tick Street');
            for (const field of ['region_id', 'city_id']) {
                const list = form.locator(`select[name="${field}"]`);
                if (await list.count() && !await list.inputValue()) { await until(() => list.locator('option').count().then((many) => many > 1), true, 5000); await list.selectOption({ index: 1 }); await pause(900); }
            }
            const district = form.locator('[name=district]:visible');
            if (await district.count() && !await district.inputValue()) await district.fill('Tick quarter');
            await form.locator('button[type=submit]').click();
            const kept = () => { const copy = JSON.parse(order(id).shipping_address_data); return [copy.contact_person_name, copy.phone, copy.address]; };

            return until(kept, ['Tick Receiver', '+966550000123', 'Invented building 9, Tick Street']);
        });
        const courier = async (kind) => { await go(address); await pause(800); if (await page.locator('#choose_delivery_type').inputValue() !== kind) await page.locator('#choose_delivery_type').selectOption(kind, { force: true }); await pause(700); };
        await step(['BT-a9c67bc2c1', 'BT-a4756e07a0'], 'a rider is chosen from the window and carries the order', [false, true, Number(rider)], async () => {
            await courier('self_delivery');
            const was = await isShown('#k-riders');
            await seen('BT-a9c67bc2c1').click();
            await pause(800);
            const is = await isShown('#k-riders');
            await page.locator(`[data-feature="BT-a4756e07a0"][data-k-rider="${rider}"]`).click();

            return [was, is, await until(() => Number(order(id).delivery_man_id), Number(rider))];
        });
        await step('BT-e54a66c063', 'the reward of the rider of an order is changed', 11, async () => {
            await go(address);
            await pause(800);
            await page.locator('#k-incentive').fill('11');
            await seen('BT-e54a66c063').click();

            return until(() => Number(order(id).deliveryman_charge), 11);
        });
        await step(['BT-f21253463d', 'FM-ea22ae63cc'], 'the courier company and its number are written down', ['Tick Express', 'TICK-77'], async () => {
            await courier('third_party_delivery');
            if (!await isShown('#third_party_delivery_service_modal')) { await seen('BT-f21253463d').click(); await pause(800); } else { await page.locator('#third_party_delivery_service_modal [data-dismiss=modal]').last().click(); await pause(800); await seen('BT-f21253463d').click(); await pause(800); }
            const form = button('FM-ea22ae63cc');
            await form.locator('[name=delivery_service_name]').fill('Tick Express');
            await form.locator('[name=third_party_delivery_tracking_id]').fill('TICK-77');
            await form.locator('button[type=submit]').click();
            const kept = () => { const row = order(id); return [row.delivery_service_name, row.third_party_delivery_tracking_id]; };

            return until(kept, ['Tick Express', 'TICK-77']);
        });
        await step('BT-adf430612b', 'the next step of an order is taken on its page after it was asked about', ['processing', 'out_for_delivery'], async () => {
            await go(address);
            await pause(800);
            const was = order(id).order_status;
            await seen('BT-adf430612b').click();
            await sure();

            return [was, await until(() => order(id).order_status, 'out_for_delivery')];
        });
    },
    papers: async () => {
        const long = `Tick ${'the money was sent from the account of my sister on Sunday evening. '.repeat(5)}`.trim();
        const info = { method_id: 1, method_name: 'Test bank transfer', reference_number: 'TICK-1' };
        const id = parcel({ order_status: 'processing', payment_method: 'offline_payment', payment_status: 'unpaid', payment_note: long, verification_status: 1, edited_status: 1, edit_due_amount: 25 });
        made('offline_payments', { order_id: Number(id), payment_info: JSON.stringify(info), ...now });
        made('order_edit_histories', { u_id: 'tick-1', order_id: Number(id), edit_by: 'seller', edited_user_id: 1, edited_user_name: 'Tick', order_amount: 660, order_due_amount: 25, order_due_payment_status: 'unpaid', order_due_payment_method: 'offline_payment', order_due_payment_info: JSON.stringify({ ...info, payment_note: long }), order_return_amount: 0, currency_code: 'SAR', currency_rate: 1, ...now });
        made('order_delivery_verifications', { order_id: Number(id), image: JSON.stringify('world-picture.webp'), ...now });
        const line = one(`SELECT id FROM order_details WHERE order_id=${id} ORDER BY id LIMIT 1`);
        rows(`UPDATE order_details SET product_id=0, product_details=JSON_SET(product_details, '$.product_type', 'digital', '$.digital_product_type', 'ready_after_sell') WHERE id=${line}`);
        const address = `/vendor/orders/details/${id}`;
        const reads = (feature, window, before) => step(feature, `the whole of what was written about a payment is read in ${window}`, [false, true], async () => {
            await go(address);
            await pause(800);
            await before?.();
            const isWhole = async () => await isShown(window) && (await page.locator(window).innerText()).replace(/\s+/g, ' ').includes(long);
            const was = await isWhole();
            await seen(feature).click();
            await pause(900);

            return [was, await isWhole()];
        });
        await reads('BT-9c7fd4a1d0', '#paymentNoteModal');
        await step('BT-6ba58aab31', 'the other payments of an order are unfolded and folded up again', [false, true, false], async () => {
            await go(address);
            await pause(800);
            const isOpen = () => page.locator('#k-other-payments').evaluate((part) => !part.inert && part.classList.contains('expanded') && part.getBoundingClientRect().height > 40);
            const was = await isOpen();
            await seen('BT-6ba58aab31').click();
            await pause(800);
            const is = await isOpen();
            await seen('BT-6ba58aab31').click();
            await pause(800);

            return [was, is, await isOpen()];
        });
        await reads('BT-013ebbfbdc', '#paymentNoteModal-payment_note', async () => { await seen('BT-6ba58aab31').click(); await pause(700); });
        await opens('BT-54267f421c', address, '#order_verification_modal');
        await step(['BT-d4522d9384', 'FM-084e69e399'], 'the file a customer bought is laid down in its window and kept with the line', ['null', true], async () => {
            const file = () => one(`SELECT COALESCE(digital_file_after_sell,'null') FROM order_details WHERE id=${line}`);
            const was = file();
            await go(address);
            await pause(800);
            await seen('BT-d4522d9384').click();
            await pause(900);
            await page.locator(`#fileUploadModal-${line} input[type=file]`).setInputFiles({ name: 'tick.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF') });
            await pause(500);
            await page.locator(`#fileUploadModal-${line} button[type=submit]`).click();

            return [was, await until(() => file().includes('.pdf') || file(), true)];
        });
    },
    edit: async () => {
        setting('vendor_can_edit_order', '1');
        const id = parcel({ order_status: 'pending', payment_method: 'cash_on_delivery', payment_status: 'unpaid' });
        const goods = rows(`SELECT product_id, qty FROM order_details WHERE order_id=${id} ORDER BY id`);
        const added = rows("SELECT id, name FROM products WHERE id=9")[0];
        for (const product of [...goods.map((line) => line.product_id), added.id]) lend('products', product, { current_stock: 50 });
        const basket = async () => {
            await go(`/vendor/orders/details/${id}`);
            await pause(900);
            await page.locator('[data-target="#confirm-edit-order-modal"]').locator('visible=true').first().click();
            await pause(800);
            await page.locator('#confirm-edit-order').click();
            await page.locator('#offcanvasEditProducts .product-qty').first().waitFor();
            await pause(900);
        };
        const lines = () => page.locator('#edit-order-products-list .product-qty');
        const many = (at) => lines().nth(at).inputValue().then(Number);
        const plain = await (async () => { await basket(); for (let at = 0; at < goods.length; at++) if (await button('BT-4b040b6cd9').nth(at).isEnabled()) return at; return 0; })();
        await step(['BT-4b040b6cd9', 'BT-8e9e95a0e1'], 'one more and one less of a line of an order that is edited', [0, 1, 0], async () => {
            await basket();
            const was = await many(plain);
            await button('BT-4b040b6cd9').nth(plain).click();
            const more = await until(() => many(plain), was + 1);
            await pause(1500);
            await button('BT-8e9e95a0e1').nth(plain).click();

            return [0, more - was, await until(() => many(plain), was) - was];
        });
        await step('BT-76dda866ad', 'a line is taken out of an order that is edited', -1, async () => {
            await basket();
            const was = await lines().count();
            await seen('BT-76dda866ad').click();
            await pause(700);
            const asks = page.locator('.swal2-confirm').locator('visible=true').first();
            if (await asks.count()) await asks.click();

            return await until(() => lines().count(), was - 1) - was;
        });
        await step('BT-f79d7dfc99', 'a product is put into an order from its small window', 1, async () => {
            await basket();
            const was = await lines().count();
            await page.locator('.search-product-for-order-edit').first().pressSequentially(added.name, { delay: 10 });
            await pause(2500);
            await page.locator('.select-order-edit-product-item').locator('visible=true').first().click();
            await pause(2000);
            await seen('BT-f79d7dfc99').click();

            return await until(() => lines().count(), was + 1) - was;
        });
        await step('BT-83cd534785', 'an edited order is saved with what was counted', [goods.reduce((sum, line) => sum + Number(line.qty), 0), goods.reduce((sum, line) => sum + Number(line.qty), 1), 1], async () => {
            const sum = () => number(`SELECT SUM(qty) FROM order_details WHERE order_id=${id}`);
            await basket();
            const was = sum();
            await button('BT-4b040b6cd9').nth(plain).click();
            await pause(2000);
            await seen('BT-83cd534785').click();

            return [was, await until(sum, was + 1, 15000), Number(order(id).edited_status)];
        });
    },
    pos: async () => {
        const buyer = rows('SELECT u.id, u.email, u.phone FROM orders o JOIN users u ON u.id=o.customer_id WHERE o.id=100053')[0];
        const beside = (sign, dir) => one(`SELECT id FROM orders WHERE seller_id=1 AND seller_is='seller' AND id${sign}100066 ORDER BY id ${dir} LIMIT 1`);
        const id = parcel({ order_status: 'processing', shipping_responsibility: 'sellerwise_shipping' }, 100053);
        const last = parcel({}, 100066);
        const sale = `/vendor/orders/details/${id}`;
        await leads('BT-780bc8874e', '/vendor/orders/details/100066', `/vendor/orders/details/${beside('<', 'DESC')}`);
        await leads('BT-b97566a954', sale, `/vendor/orders/details/${last}`);
        await reaches('BT-1114a39aed', sale, `tel:${buyer.phone}`);
        await reaches('BT-06b7165003', sale, `mailto:${buyer.email}`);
        const line = one(`SELECT id FROM order_details WHERE order_id=${id} ORDER BY id LIMIT 1`);
        rows(`UPDATE order_details SET product_details=JSON_SET(product_details, '$.product_type', 'digital', '$.digital_product_type', 'ready_after_sell') WHERE id=${line}`);
        await opens('BT-2bd5a72685', sale, `#fileUploadModal-${line}`);
        const rider = like('delivery_men', 1, { seller_id: 1, f_name: 'Tick', l_name: 'Rider', phone: '550000996', full_phone: '966550000996', email: 'tick.till@world.test', auth_token: 'tick' });
        await step(['BT-a9c67bc2c1', 'BT-a4756e07a0'], 'a rider is chosen for a sale of the till the shop sends out itself, and carries it', [false, true, Number(rider)], async () => {
            await go(sale);
            await pause(800);
            const home = page.locator('details.k-slip__home');
            if (await home.getAttribute('open') === null) await home.locator('summary').click();
            if (await page.locator('#choose_delivery_type').inputValue() !== 'self_delivery') await page.locator('#choose_delivery_type').selectOption('self_delivery', { force: true });
            await pause(700);
            const was = await isShown('#k-riders');
            await seen('BT-a9c67bc2c1').click();
            await pause(800);
            const is = await isShown('#k-riders');
            await page.locator(`[data-feature="BT-a4756e07a0"][data-k-rider="${rider}"]`).click();

            return [was, is, await until(() => Number(order(id).delivery_man_id), Number(rider))];
        });
        await step('BT-7dd46f3dd8', 'a sale of the till is taken a step on after it was asked about', ['processing', 'out_for_delivery'], async () => {
            await go(sale);
            await pause(800);
            const was = order(id).order_status;
            await seen('BT-7dd46f3dd8').click();
            await sure();

            return [was, await until(() => order(id).order_status, 'out_for_delivery')];
        });
        const till = '/vendor/pos';
        await opens('BT-63476c87f8', till, '#short-cut-keys');
        const whom = () => page.locator('.vendor-pos-customer-info').innerText().then((text) => text.replace(/\s+/g, ' ').trim());
        const menu = async () => { await page.locator('.custom_dropdown_toggle').first().click(); await pause(500); };
        await step(['BT-479920916b', 'BT-ecc3186197'], 'a customer is chosen at the till, and nobody by name again', [true, true, true], async () => {
            await go(till);
            await pause(900);
            const nobody = await whom();
            await menu();
            const chosen = page.locator('[data-feature="BT-479920916b"]').locator('visible=true').first();
            const name = (await chosen.locator('bdi').first().innerText()).trim();
            await chosen.click();
            const isNamed = await until(async () => (await whom()).includes(name), true);
            await menu();
            await seen('BT-ecc3186197').click();
            const isNobody = await until(async () => await whom() === nobody, true);

            return [!nobody.includes(name), isNamed, isNobody];
        });
        const good = rows("SELECT id, name FROM products WHERE added_by='seller' AND user_id=1 AND storefront_country='SA' AND request_status=1 AND status=1 AND current_stock>20 AND product_type='physical' AND variation='[]' ORDER BY id LIMIT 1")[0];
        const before = number('SELECT MAX(id) FROM orders');
        lend('products', good.id, { current_stock: 40 });
        const put = async () => {
            await go(`${till}/clear-cart-ids`);
            await go(`${till}?searchValue=${encodeURIComponent(good.name)}`);
            await pause(900);
            await page.locator('.action-select-product:visible').first().click();
            await pause(1800);
            await page.locator('#quick-view .quick-view-modal-add-cart-button').click();
            await until(() => page.locator('.product-qty').count(), 1);
            await pause(700);
        };
        await step('BT-c653f98eb0', 'a new sale is begun after it was asked about: its receipt is empty, and the one before waits among the held', [[1, 0], true, [1, 0], [0, 1]], async () => {
            await put();
            const stands = async () => [await page.locator('.product-qty').count(), Number(await page.locator('.total_hold_orders').first().innerText())];
            const was = await stands();
            await seen('BT-c653f98eb0').click();
            await pause(500);
            const isAsked = await isShown('.swal2-confirm');
            const asked = await stands();
            await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm').click()]);
            await pause(700);

            return [was, isAsked, asked, await stands()];
        });
        await step('BT-80be625156', 'the receipt of a sale that is done is handed to the printer', [true, true], async () => {
            await put();
            const money = page.locator('[name="paid_amount"], .pos-paid-amount-element').locator('visible=true').first();
            if (await money.count() && !await money.isDisabled()) await money.fill('100000');
            await page.keyboard.press('Alt+KeyO');
            await pause(900);
            await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm').locator('visible=true').first().click()]);
            await page.locator('#print_invoice').waitFor();
            await pause(900);
            const sold = number('SELECT MAX(id) FROM orders');
            await page.evaluate(() => { window.printed = ''; const seenFrames = new WeakSet(); setInterval(() => document.querySelectorAll('iframe').forEach((frame) => { try { const text = frame.contentDocument.body?.innerText || ''; if (text.length > window.printed.length) window.printed = text; if (!seenFrames.has(frame)) { seenFrames.add(frame); frame.contentWindow.print = () => { window.wasPrinted = true; }; } } catch { /* gone again */ } }), 20); });
            await seen('BT-80be625156').click();
            await pause(2500);

            return [sold > before, (await page.evaluate(() => window.printed)).includes(String(sold))];
        });
        await page.setViewportSize({ width: 390, height: 844 });
        await step('BT-65f6e8b4b9', 'on a phone the receipt is pulled up from the edge and let down again', [false, true, false], async () => {
            await go(till);
            await pause(1200);
            const isUp = () => page.locator('.k-till__roll').evaluate((roll) => !roll.inert && roll.getBoundingClientRect().top < innerHeight - 120);
            const was = await isUp();
            await seen('BT-65f6e8b4b9').click();
            await pause(900);
            const is = await isUp();
            await seen('BT-65f6e8b4b9').click();
            await pause(900);

            return [was, is, await isUp()];
        });
        await page.setViewportSize({ width: 1440, height: 1000 });
    },
    goods: async () => {
        const stock = (id) => () => number(`SELECT current_stock FROM products WHERE id=${id}`);
        const kinds = (id) => JSON.parse(one(`SELECT variation FROM products WHERE id=${id}`)).map((kind) => Number(kind.qty));
        const there = (table, id) => () => number(`SELECT COUNT(*) FROM ${table} WHERE id=${id}`);
        const copy = (name, other = {}) => like('products', 9, { name, slug: `tick-${name.replace(/\W+/g, '-').toLowerCase()}`, code: `TICK${Math.random().toString(36).slice(2, 7).toUpperCase()}`, ...now, ...other });
        const goes = (ids, address, id, find, read) => step(ids, `${ids[0]}: it is asked about and then goes from ${address.split('?')[0]}`, [1, 1, 0], async () => {
            await go(address);
            await pause(800);
            const was = read();
            await find(page.locator(`[data-feature="${ids[0]}"][data-id="product-${id}"]`)).click();
            await pause(600);
            const asked = read();
            await sure();

            return [was, asked, await until(read, 0)];
        });
        const first = (found) => found.first();
        const file = '/vendor/products/view/9';
        lend('products', 9, { current_stock: 7 });
        await step('BT-092664bd3f', 'a small picture of a product is shown large', [true, true], async () => {
            const { images } = rows('SELECT images FROM products WHERE id=9')[0];
            const pictures = JSON.parse(images);
            if (pictures.length < 2) { lend('products', 9, { images: JSON.stringify([pictures[0], pictures[0]]) }); }
            await go(file);
            await pause(800);
            const shown = () => page.locator('[data-k-photograph]:not([hidden])').getAttribute('data-k-photograph');
            const was = await shown();
            const other = page.locator('[data-feature="BT-092664bd3f"][aria-pressed="false"]').first();
            const wanted = await other.getAttribute('data-k-show');
            await other.click();
            await pause(500);

            return [was !== wanted, await shown() === wanted];
        });
        await step(['BT-4d2b2ac458', 'BT-ede6e6a658', 'FM-21c5cb9120'], 'the stock of a product is counted up and down on its page and kept', ['7', '9', '8', 8], async () => {
            await go(file);
            await pause(800);
            const field = page.locator('#counted-0');
            const was = await field.inputValue();
            await seen('BT-4d2b2ac458').click();
            await seen('BT-4d2b2ac458').click();
            const up = await field.inputValue();
            await seen('BT-ede6e6a658').click();
            const down = await field.inputValue();
            await page.locator('[data-feature="FM-21c5cb9120"] [data-k-changed] button[type=submit]').click();

            return [was, up, down, await until(stock(9), 8)];
        });
        const bytes = '%PDF-1.4 tick of the file';
        laid('product/digital-product/tick.pdf', bytes);
        laid('product/preview/tick.pdf', bytes);
        const digital = copy('Tick digital book', { product_type: 'digital', digital_product_type: 'ready_product', digital_product_file_types: '["PDF"]', digital_product_extensions: '{"PDF":["A4"]}', preview_file: 'tick.pdf', preview_file_storage_type: 'public', current_stock: 999999 });
        made('digital_product_variations', { product_id: Number(digital), variant_key: 'PDF-A4', sku: 'TICK-A4', price: 12, file: 'tick.pdf', ...now });
        await step('BT-d5595ff98d', 'the file of a digital product is taken from its page', bytes, async () => {
            await go(`/vendor/products/view/${digital}`);
            await pause(800);
            const taken = page.waitForEvent('download');
            await seen('BT-d5595ff98d').click();

            return fs.readFileSync(await (await taken).path()).toString();
        });
        await step('BT-cfa3c83968', 'the sample of a digital product is taken away on its form', ['tick.pdf', null], async () => {
            const sample = () => { const name = rows(`SELECT preview_file FROM products WHERE id=${digital}`)[0].preview_file; return name === 'NULL' || name === '' ? null : name; };
            const was = sample();
            await go(`/vendor/products/update/${digital}`);
            await pause(1200);
            await seen('BT-cfa3c83968').click();
            await pause(600);
            const asks = page.locator('.swal2-confirm').locator('visible=true').first();
            if (await asks.count()) await asks.click();

            return [was, await until(sample, null)];
        });
        await step('BT-a9d0c011a8', 'a code nobody has is written into the form of a product', [true, true], async () => {
            await go('/vendor/products/add');
            await pause(1200);
            const code = () => page.locator('#generate_number').inputValue();
            const was = await code();
            await seen('BT-a9d0c011a8').click();
            await pause(300);
            const is = await code();

            return [is !== was, /^[A-Z0-9]{5,20}$/.test(is)];
        });
        await step('RT-1c04193fd7', 'the card beside the form of a product says the price the customer will meet', [200, true], async () => {
            await go('/vendor/products/update/9');
            await pause(1500);
            const answered = page.waitForResponse((answer) => answer.url().includes('/products/price-as-met') && answer.url().includes('77'));
            await page.locator('[name=unit_price]').fill('77');
            const answer = await answered;
            await pause(600);

            return [answer.status(), (await page.locator('[data-k-own-card]').innerText()).includes('77')];
        });
        const barcode = '/vendor/products/barcode/9';
        const labels = () => page.locator('#print-area .item').count();
        await step('BT-7e2e6d1ad5', 'two full sheets of labels are drawn', [4, 42], async () => {
            await go(barcode);
            await pause(600);
            const was = await labels();
            await page.locator('[data-feature="BT-7e2e6d1ad5"][data-k-many="42"]').click();

            return [was, await until(labels, 42)];
        });
        await step('BT-97fc41c0b9', 'where no script runs, the button draws as many labels as were asked for (with scripts it is not shown, and the sheets follow the number)', [4, 4, 9], async () => {
            const plain = await inThePanel(browser, SELLER, { context: { javaScriptEnabled: false } });
            const drawn = () => plain.locator('#print-area .item').count();
            await open(plain, barcode);
            const was = await drawn();
            await plain.locator('#limit').fill('9');
            const typed = await drawn();
            await Promise.all([plain.waitForNavigation({ waitUntil: 'domcontentloaded' }), plain.locator('[data-feature="BT-97fc41c0b9"]').click()]);
            const is = await drawn();
            await plain.close();

            return [was, typed, is];
        });
        await step('BT-fb44b7c21c', 'a picture of a pattern of the gallery is opened large', [false, true], async () => {
            await go('/vendor/products/product-gallery');
            await pause(900);
            await page.locator('[data-target^="#offcanvasProductGalleryDetails"]').locator('visible=true').first().click();
            await pause(900);
            const isLarge = () => isShown('#lightbox .lb-image, .lightbox .lb-image');
            const was = await isLarge();
            await seen('BT-fb44b7c21c').click();

            return [was, await until(isLarge, true)];
        });

        const sold = copy('Tick of the list');
        const list = '/vendor/products/list/all?searchValue=Tick+of+the+list';
        await step(['RT-7d70c9116b', 'SC-0bdc6968f5'], 'a product of the list is looked at beside it', [false, true, true], async () => {
            await go(list);
            await pause(700);
            const was = await isShown('#k-side .k-glance');
            const answered = page.waitForResponse((answer) => answer.url().includes(`/products/quick-view/${sold}`));
            const opener = page.locator(`tr[data-k-row="${sold}"] [data-k-side-open]`).locator('visible=true').first();
            if (await opener.count()) await opener.click(); else await page.locator(`tr[data-k-row="${sold}"] td`).nth(1).click();
            const isAnswered = (await answered).ok();
            await pause(900);

            return [was, isAnswered, (await page.locator('#k-side').innerText()).includes('Tick of the list')];
        });
        const turned = (id, address, product) => step(id, `a product is taken off sale on ${address.split('?')[0]}`, [1, 0], async () => {
            const status = () => number(`SELECT status FROM products WHERE id=${product}`);
            await go(address);
            await pause(800);
            const was = status();
            await page.locator(`[data-feature="${id}"][id="product-status${product}-form"] .switcher`).click();
            await pause(700);
            await page.locator('#toggle-status-modal-ok-button').locator('visible=true').first().click();

            return [was, await until(status, 0)];
        });
        await turned('FM-39ac41c55f', list, sold);
        await goes(['BT-f1566a7180', 'FM-eb4d3b7cbb'], list, sold, first, there('products', sold));

        const low = copy('Tick of the rack', { current_stock: 3 });
        const rack = '/vendor/products/stock-limit-list?searchValue=Tick+of+the+rack';
        await step(['BT-f8f501bf32', 'BT-11bfd2ef0f'], 'the last pieces on the rack are counted up and down and kept', ['5', '4', 4], async () => {
            await go(rack);
            await pause(800);
            const field = page.locator(`form.k-tally:has([name=product_id][value="${low}"]) [name=current_stock]`);
            await seen('BT-f8f501bf32').click();
            await seen('BT-f8f501bf32').click();
            const up = await field.inputValue();
            await seen('BT-11bfd2ef0f').click();
            const down = await field.inputValue();
            await page.locator(`form.k-tally:has([name=product_id][value="${low}"]) button[type=submit]`).click();

            return [up, down, await until(stock(low), 4)];
        });
        await goes(['BT-2a7cfe8a14', 'FM-823bd08cdb'], rack, low, first, there('products', low));

        const many = like('products', 33, { name: 'Tick of the kinds', slug: 'tick-of-the-kinds', code: 'TICKKINDS', ...now });
        const { variation } = rows(`SELECT variation FROM products WHERE id=${many}`)[0];
        const wanted = made('restock_products', { product_id: Number(many), variant: JSON.parse(variation)[0].type, ...now });
        made('restock_product_customers', { restock_product_id: Number(wanted), customer_id: 78, variant: JSON.parse(variation)[0].type, ...now });
        const asked = '/vendor/products/request-restock-list?searchValue=Tick+of+the+kinds';
        await step(['BT-e6394a6b37', 'BT-85acca6d45', 'BT-946a1fcc9f', 'FM-234fb0c869'], 'a kind customers wait for is counted in the window at the side and kept', [false, true, 2, 1, 1], async () => {
            const was = kinds(many);
            await go(asked);
            await pause(800);
            const isOpen = await isShown('#update-stock');
            await seen('BT-e6394a6b37').click();
            await page.locator('#update-stock [data-k-kinds-counted] input[type=number]').first().waitFor();
            await pause(500);
            const field = page.locator('#update-stock [data-k-kinds-counted] input[type=number]').first();
            const is = await isShown('#update-stock');
            await seen('BT-85acca6d45').click();
            await seen('BT-85acca6d45').click();
            const up = Number(await field.inputValue()) - was[0];
            await seen('BT-946a1fcc9f').click();
            const down = Number(await field.inputValue()) - was[0];
            await page.locator('#update-stock form button[type=submit]').click();

            return [isOpen, is, up, down, await until(() => kinds(many)[0] - was[0], 1)];
        });
        const again = made('restock_products', { product_id: Number(many), variant: JSON.parse(variation)[0].type, ...now });
        await goes(['BT-eda2553423', 'FM-08e835da90'], asked, again, first, there('restock_products', again));
    },
    house: async () => {
        const said = '%PDF-1.4 tick of the tax';
        laid('shop/documents/tick-tax.pdf', said);
        lend('shops', 3, { tin_certificate: 'tick-tax.pdf', tin_certificate_storage_type: 'public' });
        artisan('cache:clear');
        isStale = true;
        await step('BT-024f1325ee', 'the tax paper the shop handed in is taken from its page', ['tick-tax.pdf', said], async () => {
            await go('/vendor/shop/other-setup');
            await pause(900);
            const [taken] = await Promise.all([page.waitForEvent('download'), seen('BT-024f1325ee').click()]);

            return [taken.suggestedFilename(), fs.readFileSync(await taken.path()).toString()];
        });

        const ways = '/vendor/business-settings/shipping-method/index';
        const way = made('shipping_methods', { creator_id: 1, creator_type: 'seller', title: 'Tick van', cost: 9, duration: '2 days', status: 1, ...(columns('shipping_methods').includes('storefront_country') ? { storefront_country: 'SA' } : {}), ...now });
        const wayIs = (field) => one(`SELECT ${field} FROM shipping_methods WHERE id=${way}`);
        const ofTheWay = (id) => page.locator(`.k-ways__there li:has-text("Tick van") [data-feature="${id}"]`);
        await leads('BT-02a2f8c186', ways, `/vendor/business-settings/shipping-method/update/${way}`, { find: ofTheWay });
        await step('FM-86ab84f4a7', 'a way to deliver is no longer offered after it was asked about', ['1', '0'], async () => {
            await go(ways);
            await pause(800);
            const was = wayIs('status');
            await page.locator(`#shipping-methods${way}-form .switcher`).click();
            await pause(700);
            await page.locator('#toggle-status-modal-ok-button').locator('visible=true').first().click();

            return [was, await until(() => wayIs('status'), '0')];
        });
        await step('BT-acce70c1d9', 'a way to deliver is asked about and then deleted', [1, 1, 0], async () => {
            const there = () => number(`SELECT COUNT(*) FROM shipping_methods WHERE id=${way}`);
            await go(ways);
            await pause(800);
            const was = there();
            await ofTheWay('BT-acce70c1d9').click();
            await pause(600);
            const asked = there();
            await sure();

            return [was, asked, await until(there, 0)];
        });

        const card = made('vendor_withdraw_method_infos', { user_id: '1', withdraw_method_id: 1, method_name: 'Tick card', method_info: '{"account_name":"Tick"}', is_active: 1, is_default: 0, country: 'SA', ...now });
        const cards = '/vendor/shop/payment-information';
        const ofTheCard = (id) => page.locator(`[data-feature="${id}"]`).and(page.locator(`[data-target="#methodDeleteModal${card}"]`));
        await step('FM-d5e78244cb', 'a card of the payouts is put aside after it was asked about', ['1', '0'], async () => {
            const active = () => one(`SELECT is_active FROM vendor_withdraw_method_infos WHERE id=${card}`);
            await go(cards);
            await pause(900);
            const was = active();
            await page.locator(`#status-change-form-${card} .switcher`).click();
            await pause(800);
            await page.locator('.modal.show .k-btn--primary, .modal.show .btn--primary, .modal.show .btn-primary').locator('visible=true').first().click();

            return [was, await until(active, '0')];
        });
        await step('BT-debf7ff484', 'a card of the payouts is taken away after it was asked about', [1, 1, 0], async () => {
            const there = () => number(`SELECT COUNT(*) FROM vendor_withdraw_method_infos WHERE id=${card} AND deleted_at IS NULL`);
            await go(cards);
            await pause(900);
            const was = there();
            await ofTheCard('BT-debf7ff484').click();
            await pause(700);
            const asked = there();
            await page.locator(`#methodDeleteModal${card} button[type=submit]`).click();

            return [was, asked, await until(there, 0)];
        });

        const staff = '/vendor/business-settings/staff';
        const house = await page.context();
        await house.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: BASE });
        await step('BT-71c1cbf6d8', 'the address the staff sign in at is copied', [true, true], async () => {
            await go(staff);
            await pause(700);
            await page.evaluate(() => navigator.clipboard.writeText('before'));
            await seen('BT-71c1cbf6d8').click();
            await pause(500);
            const copied = await page.evaluate(() => navigator.clipboard.readText());

            return [copied !== 'before', copied === await page.locator('.k-crewdoor__address input').inputValue()];
        });
        await step('BT-ed4918ba0d', 'the door of the staff opens beside the page: whoever is signed in is led into the panel, a visitor is asked who comes', ['/vendor/staff-auth/login', '/vendor/dashboard', true], async () => {
            await go(staff);
            const asked = [];
            house.on('request', (request) => { if (request.isNavigationRequest()) asked.push(pathOf(request.url())); });
            const other = house.waitForEvent('page');
            await seen('BT-ed4918ba0d').click();
            const door = await other;
            await door.waitForLoadState('domcontentloaded');
            const led = pathOf(door.url());
            await door.close();
            const guest = await visitor(browser);
            await open(guest, asked[0]);
            const asks = await guest.locator('[name=email]').isVisible() && await guest.locator('[name=password]').isVisible();
            await guest.close();

            return [asked[0], led, asks];
        });
        await step('BT-a648f3e0d5', 'a paper that is missing is chosen in the form and its number is asked for', [true, true], async () => {
            await go('/vendor/business-settings/seller-verification');
            await pause(700);
            const send = seen('BT-a648f3e0d5');
            const kind = await send.getAttribute('data-k-send-paper');
            await page.locator('#doc-type').evaluate((field) => { field.selectedIndex = field.options.length - 1; });
            await send.click();
            await pause(500);

            return page.evaluate((wanted) => [document.getElementById('doc-type').value === wanted, document.activeElement.id === 'doc-number'], kind);
        });
    },
    money: async () => {
        const purse = () => rows("SELECT SUM(credit-debit) held FROM vendor_ledger_entries WHERE seller_id=1")[0].held;
        const last = () => rows('SELECT id, status, amount FROM vendor_payout_requests WHERE seller_id=1 ORDER BY id DESC LIMIT 1')[0] || {};
        const before = one('SELECT COALESCE(MAX(id),0) FROM vendor_payout_requests');
        const entries = one('SELECT COALESCE(MAX(id),0) FROM vendor_ledger_entries');
        undo.push(`DELETE FROM vendor_payout_requests WHERE id>${before}`, `DELETE FROM vendor_ledger_entries WHERE id>${entries}`);
        await step(['BT-346813acfb', 'FM-7041999b07'], 'a payout that was asked for is taken back, and the balance is what it was', ['requested', 'rejected', true, true], async () => {
            const held = purse();
            await go('/vendor/business-settings/payouts');
            await pause(700);
            const form = page.locator('.k-payout-ask');
            await form.locator('[name=amount]').fill('20');
            await form.locator('button[type=submit]').click();
            const asked = await until(() => last().status, 'requested');
            const isLess = Number(purse()) < Number(held);
            await go('/vendor/business-settings/payouts');
            await pause(700);
            await seen('BT-346813acfb').click();
            await sure();
            const is = await until(() => last().status, 'rejected');

            return [asked, is, isLess, Number(purse()) === Number(held)];
        });
    },
    purse: async () => {
        const mine = page;
        page = await inThePanel(browser, 'seller1.sy@world.test');
        page.setDefaultTimeout(9000);
        const shop = one("SELECT id FROM sellers WHERE email='seller1.sy@world.test'");
        const kept = rows(`SELECT id, pending_withdraw, total_earning FROM seller_wallets WHERE seller_id=${shop}`)[0];
        lend('seller_wallets', kept.id, { total_earning: kept.total_earning, pending_withdraw: kept.pending_withdraw });
        await opens('BT-c055570717', '/vendor/dashboard', '#balance-modal');
        const request = made('withdraw_requests', { seller_id: Number(shop), amount: 40, currency_code: 'SYP', approved: 0, ...now });
        rows(`UPDATE seller_wallets SET total_earning=total_earning-40, pending_withdraw=pending_withdraw+40 WHERE id=${kept.id}`);
        await step('BT-3fb8edbb43', 'a request for money is taken back after it was asked about, and the wallet holds it again', [1, 0, 0, 0], async () => {
            const there = () => number(`SELECT COUNT(*) FROM withdraw_requests WHERE id=${request}`);
            await go('/vendor/business-settings/withdraw/index');
            await pause(800);
            await page.locator(`[data-feature="BT-3fb8edbb43"][data-id="vendor-withdraw-delete-form-${request}"]`).click();
            await pause(600);
            const asked = there();
            await sure();
            const is = await until(there, 0);
            const wallet = rows(`SELECT pending_withdraw, total_earning FROM seller_wallets WHERE id=${kept.id}`)[0];

            return [asked, is, Number(wallet.pending_withdraw) - Number(kept.pending_withdraw), Number(wallet.total_earning) - Number(kept.total_earning)];
        });
        await page.close();
        page = mine;
    },
    promotion: async () => {
        const window = '/vendor/clearance-sale';
        const sale = made('stock_clearance_setups', { setup_by: 'vendor', user_id: 1, shop_id: 3, is_active: 1, discount_type: 'flat', discount_amount: 5, offer_active_time: 'always', show_in_shop: 1, duration_start_date: 'NOW()', duration_end_date: '2027-12-31 00:00:00' });
        artisan('cache:clear');
        isStale = true;
        await opens('BT-2496c4051b', window, '.clearanceSaleMetaSetupOffcanvas .offcanvas-content');
        await step('FM-1cf36f0e7d', 'the clearance is stopped after it was asked about', ['1', '0'], async () => {
            const active = () => one(`SELECT is_active FROM stock_clearance_setups WHERE id=${sale}`);
            await go(window);
            await pause(900);
            const was = active();
            await page.locator('#clearance-sale-status-form .switcher').click();
            await pause(700);
            await page.locator('#toggle-status-modal-ok-button').locator('visible=true').first().click();

            return [was, await until(active, '0')];
        });
        rows("INSERT INTO coupons (added_by, coupon_type, coupon_bearer, seller_id, customer_id, title, code, start_date, expire_date, min_purchase, max_discount, discount, discount_type, status, `limit`, storefront_country, created_at, updated_at) VALUES ('admin','discount_on_purchase','seller',1,0,'Tick offer','TICKOFFER',CURDATE(),DATE_ADD(CURDATE(), INTERVAL 9 DAY),1,5,10,'percentage',1,1,'SA',NOW(),NOW())");
        const agreements = one('SELECT COALESCE(MAX(id),0) FROM discount_agreements');
        undo.push("DELETE FROM coupons WHERE code='TICKOFFER'", `DELETE FROM discount_agreements WHERE id>${agreements}`);
        await step('FM-d225df03f1', 'an offer the shop agreed to is closed under its seal, and its answer can be changed there', ['accepted', 'refused', 'accepted'], async () => {
            const last = () => one(`SELECT decision FROM discount_agreements WHERE id>${agreements} ORDER BY id DESC LIMIT 1`);
            await go('/vendor/platform-offers');
            await page.locator('.k-letter', { hasText: 'TICKOFFER' }).first().locator('button[value=accepted]').click();
            const first = await until(last, 'accepted');
            const answers = async (word) => {
                await go('/vendor/platform-offers');
                await pause(500);
                const sealed = page.locator('.k-envelope', { hasText: 'TICKOFFER' }).first();
                if (!await sealed.isVisible()) await page.locator('details:has(.k-envelope) > summary').first().click();
                await sealed.locator(`[data-feature="FM-d225df03f1"] button[value=${word}]`).click();

                return until(last, word);
            };

            return [first, await answers('refused'), await answers('accepted')];
        });
    },
    day: async () => {
        made('wishlists', { customer_id: 78, product_id: 9, ...now });
        const rider = like('delivery_men', 1, { seller_id: 1, f_name: 'Tick', l_name: 'Rider', email: 'tick.day@world.test', phone: '599000117', auth_token: 'tick-day', ...now });
        parcel({ order_status: 'delivered', delivery_man_id: Number(rider), delivery_type: 'self_delivery' });
        made('reviews', { product_id: 0, customer_id: 78, delivery_man_id: Number(rider), order_id: 100006, comment: 'Tick', rating: 5, status: 1, ...now });
        artisan('cache:clear');
        isStale = true;
        const home = '/vendor/dashboard';
        const named = (selector) => page.locator(selector).first().innerText();
        for (const [id, wanted] of [['BT-379ad34a27', '/vendor/products/list/all?filter_sort_by=best-selling'], ['BT-618435ce57', '/vendor/products/list/all?filter_sort_by=most-favorite'], ['BT-b6cfbc48ce', '/vendor/delivery-man/list?sort_by=rating']]) {
            await leads(id, home, wanted);
        }
        await step('BT-8bf525954a', 'the earnings are read as a table instead of the picture, and as the picture again', [[true, false], [false, true], [true, false], true], async () => {
            await go(home);
            await pause(1500);
            const both = async () => [await isShown('.k-earned__sky'), await isShown('.k-earned__table')];
            const was = await both();
            await seen('BT-8bf525954a').click();
            await pause(400);
            const is = await both();
            const isTold = (await page.locator('.k-earned__table table tr').count()) > 2 && /\d/.test(await named('.k-earned__table'));
            await seen('BT-8bf525954a').click();
            await pause(400);

            return [was, is, await both(), isTold];
        });
        parcel({ checked: 0, order_status: 'pending' });
        await step('BT-ad6b7097ce', 'a new order is told of on any page, and the window leads to the orders', [true, true, 200], async () => {
            await go('/vendor/coupon/index');
            const isTold = await until(() => isShown('#popup-modal'), true, 40000);
            const [answer] = await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), seen('BT-ad6b7097ce').click()]);

            return [isTold, /\/vendor\/orders/.test(page.url()), answer.status()];
        });
        const says = (customer, words) => made('chattings', { user_id: customer, seller_id: 1, shop_id: 3, message: words, sent_by_customer: 1, seen_by_seller: 0, seen_by_customer: 1, notification_receiver: 'seller', status: 1, ...now });
        const others = rows("SELECT id FROM users WHERE id<>78 AND email LIKE '%@world.test' ORDER BY id LIMIT 1")[0].id;
        says(Number(others), 'Tick asks about the cream');
        says(78, 'Tick asks about the oil');
        await step('BT-d4c513edee', 'a letter of the pile is opened, and what that person wrote is read', [false, true, String(others)], async () => {
            await go('/vendor/messages/index/customer');
            await pause(900);
            const reads = async () => (await page.locator('#chatting-messages-section').innerText()).includes('Tick asks about the cream');
            const was = await reads();
            await page.locator(`[data-feature="BT-d4c513edee"][data-user-id="${others}"]`).click();

            return [was, await until(reads, true), await page.locator('#current-user-hidden-id').inputValue()];
        });
    },
    books: async () => {
        const DAY = '2026-06-01';
        const then = { created_at: `${DAY} 10:00:00`, updated_at: `${DAY} 10:00:00` };
        const sold = parcel({ order_status: 'delivered', payment_status: 'paid', coupon_code: 'SA-TEST-01', discount_amount: 17, discount_type: 'coupon_discount', coupon_discount_bearer: 'seller', ...then });
        const paid = `TICK${sold}`;
        const later = parcel({ order_status: 'delivered', payment_status: 'paid', coupon_code: 'SA-TEST-01', discount_amount: 17, discount_type: 'coupon_discount', coupon_discount_bearer: 'seller' });
        like('order_transactions', one('SELECT id FROM order_transactions WHERE order_id=100095'), { order_id: Number(later), transaction_id: `TICK${later}`, status: 'disburse', ...now });
        like('order_transactions', one('SELECT id FROM order_transactions WHERE order_id=100095'), { order_id: Number(sold), transaction_id: paid, status: 'disburse', ...then });
        const ids = () => page.locator('table.k-table .k-cell--place a').allInnerTexts();
        const amount = one(`SELECT TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM ROUND(order_amount,2))) FROM orders WHERE id=${sold}`);
        const between = async (id, address) => {
            await go(address);
            await pause(700);
            await page.locator(`[data-feature="${id}"] [data-k-period="custom_date"]`).click();
            await pause(300);
            await page.locator('#from_date').fill(DAY);
            await page.locator('#to_date').fill(DAY);
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator(`[data-feature="${id}"] .filter-btn`).click()]);
            await pause(500);
        };
        for (const [id, address] of [['FL-18e26f44eb', '/vendor/report/order-report'], ['FL-8fd2a0f492', '/vendor/transaction/expense-list']]) {
            await step(id, `${address} between two days holds the order of these days alone`, [true, [String(sold)]], async () => {
                await go(address);
                const was = (await ids()).includes(String(later));
                await between(id, address);

                return [was, await ids()];
            });
        }
        const good = like('products', 9, { name: 'Tick of the books', slug: 'tick-of-the-books', code: 'TICKBOOK', current_stock: 4, ...then });
        await step('FL-b88e8298b0', 'the report of the products between two days holds the product added in them alone', [['Tick of the books'], 1], async () => {
            await between('FL-b88e8298b0', '/vendor/report/all-product');

            return [await page.locator('.k-race__name').allInnerTexts(), number(`SELECT COUNT(*) FROM products WHERE user_id=1 AND added_by='seller' AND DATE(created_at)='${DAY}'`)];
        });
        await step('FL-12f5fb93bf', 'the shelves hold the products of the category alone, and the fullest first when that is asked for', [true, true], async () => {
            const wanted = rows("SELECT id, current_stock FROM products WHERE user_id=1 AND added_by='seller' AND request_status=1 AND product_type='physical' AND category_id=12 ORDER BY current_stock DESC").map((product) => Number(product.current_stock));
            const counts = async () => (await page.locator('.k-shelves > li b.k-num').allInnerTexts()).map((many) => Number(many.replace(/\D/g, '')));
            await go('/vendor/report/stock-product-report');
            await pause(700);
            const chooses = async (name, value) => { await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator(`[data-feature="FL-12f5fb93bf"] [name=${name}]`).evaluate((field, one_) => { field.value = one_; window.jQuery(field).trigger('change'); field.dispatchEvent(new Event('change', { bubbles: true })); }, value)]); await pause(600); };
            await chooses('category_id', '12');
            const some = await counts();
            await chooses('sort', 'DESC');

            return [some.length === wanted.length && [...some].sort((a, b) => b - a).join() === wanted.join(), (await counts()).join() === wanted.join()];
        });
        await step('FL-3464cba10d', 'the visits of two days are counted alone', ['2', '1'], async () => {
            const seenAt = (visitor) => like('analytics_events', one('SELECT MIN(id) FROM analytics_events'), { name: 'product_viewed', entity_type: 'product', entity_id: '9', vendor_id: 1, visitor_id: visitor, session_id: visitor, occurred_at: `${DAY} 10:00:00`, is_bot: 0, is_internal: 0, dedupe_key: null, ...now });
            const visitor = one('SELECT visitor_id FROM analytics_events ORDER BY id LIMIT 1');
            seenAt(visitor);
            seenAt(visitor);
            await go('/vendor/analytics');
            await page.locator('[data-feature="FL-3464cba10d"] [name=from]').fill(DAY);
            await page.locator('[data-feature="FL-3464cba10d"] [name=to]').fill(DAY);
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('[data-feature="FL-3464cba10d"] button[type=submit]').click()]);
            await pause(1500);

            return [(await page.locator('.k-gates .is-views b.k-num').first().innerText()).trim(), (await page.locator('.k-gates header b.k-num').first().innerText()).trim()];
        });
        const window = `date_type=custom_date&from=${DAY}&to=${DAY}`;
        for (const [id, address, line] of [['BT-b1b6da76c6', `/vendor/report/order-report?${window}`, `#told-${sold}`], ['BT-bdfeda8442', `/vendor/transaction/order-list?${window}`, `#settled-${sold}`]]) {
            await step(id, `all figures of an order open beneath its line on ${address.split('?')[0]} and shut again`, [false, true, true, false], async () => {
                await go(address);
                await pause(700);
                const was = await isShown(line);
                await button(id).and(page.locator(`[aria-controls="${line.slice(1)}"]`)).click();
                const is = await isShown(line);
                const isTold = (await page.locator(line).innerText()).includes('17');
                await button(id).and(page.locator(`[aria-controls="${line.slice(1)}"]`)).click();

                return [was, is, isTold, await isShown(line)];
            });
        }
        const list = `/vendor/transaction/order-list?${window}`;
        const costs = `/vendor/transaction/expense-list?${window}`;
        await paper('EX-1cab98680a', list, () => [sold, one(`SELECT u.f_name FROM users u JOIN orders o ON o.customer_id=u.id WHERE o.id=${sold}`)], { never: ['100006', later] });
        await paper('EX-3288437529', list, () => [sold]);
        await paper('EX-b678533dbb', costs, () => [sold, paid], { never: ['100006', later] });
        await paper('EX-fac4a0851b', costs, () => [sold]);
        await paper('EX-1812e70d9d', '/vendor/report/stock-product-report?category_id=8&search=Tick+of+the+books', () => ['Tick of the books'], { never: [one('SELECT name FROM products WHERE id=21')] });
        const mine = page;
        page = await signIn(browser, 'owner');
        page.setDefaultTimeout(9000);
        await step('BT-7bec6b226a', 'the orders behind the tax of a shop open from its line', [true, 200, true], async () => {
            await go('/admin/report/vendor-wise-taxes');
            await pause(700);
            const line = seen('BT-7bec6b226a');
            const wanted = await line.getAttribute('href');
            const [answer] = await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), line.click()]);
            const shop = one(`SELECT name FROM shops WHERE id=${new URL(wanted, BASE).searchParams.get('shop_id')}`);

            return [pathOf(page.url()) === pathOf(wanted), answer.status(), (await page.locator('main, #content').first().innerText()).includes(shop)];
        });
        await page.close();
        page = mine;
    },
    map: async () => {
        setting('map_api_status', '1');
        const { shipping_address_data: written } = rows('SELECT shipping_address_data FROM orders WHERE id=100095')[0];
        const sent = parcel({ shipping_address_data: JSON.stringify({ ...JSON.parse(written), latitude: '24.7136', longitude: '46.6753' }) });
        await opens('BT-1c55c2d1d0', `/vendor/orders/details/${sent}`, `#locationModal:has-text(${JSON.stringify(JSON.parse(written).address)})`);
    },
};

(async () => {
    browser = await launch();
    page = await inThePanel(browser, SELLER);
    page.setDefaultTimeout(9000);
    page.setDefaultNavigationTimeout(40000);
    page.on('dialog', (dialog) => dialog.accept());
    // What a step waited for after it was given up belongs to no step any more.
    process.on('unhandledRejection', () => {});
    for (const [name, run] of Object.entries(groups)) {
        if (only && !only.includes(name)) continue;
        try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); process.exitCode = 1; }
        undo.reverse().forEach((sql) => rows(sql));
        undo = [];
        if (isStale) artisan('cache:clear');
        isStale = false;
    }
    console.log(`${count()} checks, ${faults().length} faults`);
    await browser.close();
    process.exit(faults().length || process.exitCode ? 1 : 0);
})();
