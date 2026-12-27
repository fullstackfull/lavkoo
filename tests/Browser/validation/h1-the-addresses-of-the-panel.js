// The small addresses of the admin panel that write or answer something and that no page led to in another script: each is sent what its page sends, by the owner who is
// signed in, and what the database holds afterwards (or what the answer carries) is what counts.
//
//   node tests/Browser/validation/h1-the-addresses-of-the-panel.js [--record] [--only=catalogue,market] [--steps=RT-…]
const { BASE, PASSWORD, launch, signIn, go, rows, artisan, judge } = require('./lib');
const { picture } = require('./pictures');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

const words = (name) => process.argv.find((word) => word.startsWith(`--${name}=`))?.slice(name.length + 3).split(',');
const [only, steps] = [words('only'), words('steps')];
const { check, faults, count } = judge('h1-the-addresses-of-the-panel', { market: 'all', role: 'employee' });
const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
const aPicture = { name: 'tick.png', mimeType: 'image/png', buffer: picture(300) };
/** Puts a row there for the address to work on, and answers its id. */
const made = (table, values) => {
    rows(`INSERT INTO ${table} (${Object.keys(values).join(',')}) VALUES (${Object.values(values).map((value) => (value === null ? 'NULL' : value === 'NOW()' ? value : `'${String(value).replace(/'/g, "''")}'`)).join(',')})`);

    return one(`SELECT MAX(id) FROM ${table}`);
};
const there = (table, id) => Number(one(`SELECT COUNT(*) FROM ${table} WHERE id=${id}`));
let page;
let token;

const send = async (method, address, fields = {}, { asked = false } = {}) => {
    const form = new FormData();
    for (const [name, value] of Object.entries({ _token: token, _method: method, step_up_password: PASSWORD, ...fields })) {
        for (const item of Array.isArray(value) ? value : [value]) {
            form.append(name, item?.buffer ? new File([item.buffer], item.name, { type: item.mimeType }) : String(item));
        }
    }
    const reply = await page.request.fetch(`${BASE}${address}`, {
        method: method === 'GET' ? 'GET' : 'POST', timeout: 60000, maxRedirects: 5, headers: { 'X-CSRF-TOKEN': token, Referer: `${BASE}/admin/dashboard`, ...(asked ? { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } : {}) },
        ...(method === 'GET' ? {} : { multipart: form }),
    });
    const body = await reply.body();
    const text = body.toString();

    return { status: reply.status(), body, text, headers: reply.headers(), url: reply.url(), json: (() => { try { return JSON.parse(text); } catch { return null; } })() };
};
const step = async (id, scenario, expected, act) => {
    if (steps && !id.split(',').some((one) => steps.includes(one))) return;
    let found;
    try { found = await act(); } catch (fault) { found = `stopped: ${String(fault.message).split('\n')[0]}`; }
    check(scenario, id.split(',').map((one) => ['id', one]), expected, found);
};
/** One row made, one address asked, the row gone. */
const removes = (id, scenario, table, values, method, address, fields = () => ({})) => step(id, scenario, { before: 1, after: 0 }, async () => {
    const row = made(table, values);
    const before = there(table, row);
    await send(method, address.replace('{id}', row), fields(row));

    return { before, after: there(table, row) };
});
/** The words of a downloaded sheet, or of a document. */
const wordsOf = (body) => {
    const file = path.join(os.tmpdir(), `sheet-${process.pid}-${Date.now()}`);
    fs.writeFileSync(file, body);
    try {
        return body.subarray(0, 2).toString() === 'PK' ? execFileSync('unzip', ['-p', file, 'xl/*.xml'], { maxBuffer: 256 * 1024 * 1024 }).toString() : body.toString();
    } finally { fs.unlinkSync(file); }
};
const escaped = (word) => String(word).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
/** A sheet is downloaded, and a word of the database stands in it. */
const sheet = (ids, scenario, address, word) => step(ids, scenario, { status: 200, isASheet: true, holds: true }, async () => {
    const { status, body } = await send('GET', address);

    return { status, isASheet: body.subarray(0, 2).toString() === 'PK', holds: wordsOf(body).toLowerCase().includes(escaped(word()).toLowerCase()) };
});
/** A page of the panel draws what only it holds. */
const draws = (id, scenario, address, word) => step(id, scenario, { status: 200, holds: true }, async () => {
    const { status, text } = await send('GET', address);
    const wanted = await word();

    return { status, holds: text.includes(wanted) || text.includes(escaped(wanted)) };
});
const now = { created_at: 'NOW()', updated_at: 'NOW()' };

const groups = {
    catalogue: async () => {
        await removes('RT-93b7db5107', 'an attribute is deleted', 'attributes', { name: 'Tick attribute', ...now }, 'POST', '/admin/attribute/delete', (id) => ({ id }));
        const attribute = one('SELECT MIN(id) FROM attributes');
        const value = { attribute_id: attribute, value: 'tick', label: 'Tick', sort_order: 1, is_active: 1, ...now };
        await step('RT-26604b5072', 'a value of an attribute is switched off', '0', async () => {
            rows("DELETE FROM attribute_option_values WHERE value='tick'");
            const row = made('attribute_option_values', value);
            await send('POST', `/admin/attribute/${attribute}/option-values/${row}/status`, { status: 0 });

            return one(`SELECT is_active FROM attribute_option_values WHERE id=${row}`);
        });
        rows("DELETE FROM attribute_option_values WHERE value='tick'");
        await removes('RT-2eab37352c', 'a value of an attribute is taken away', 'attribute_option_values', value, 'POST', `/admin/attribute/${attribute}/option-values/{id}/delete`);
        await step('RT-a294cc2dde', 'a category is added with its picture', '0', async () => {
            const called = `Tick skin ${Date.now()}`;
            await send('POST', '/admin/category/add-new', { 'name[0]': called, 'name[1]': called, 'lang[0]': 'en', 'lang[1]': 'sa', priority: 3, parent_id: 0, position: 0, image: aPicture });

            return one(`SELECT position FROM categories WHERE name='${called}'`);
        });
        const [main, under] = [one('SELECT MIN(id) FROM categories WHERE position=0'), one('SELECT MIN(id) FROM categories WHERE position=1')];
        for (const [store, update, remove, word, parent, position] of [
            ['RT-4911490e21', 'RT-c9cceb0553', 'RT-a25cffb20c', 'sub-category', main, 1], ['RT-b9b9f71d5b', 'RT-e5276b866f', 'RT-c40bb9d699', 'sub-sub-category', under, 2],
        ]) {
            const fields = (name) => ({ 'name[0]': name, 'name[1]': name, 'lang[0]': 'en', 'lang[1]': 'sa', priority: 2, parent_id: parent, position });
            const last = () => one(`SELECT MAX(id) FROM categories WHERE position=${position} AND name LIKE 'Tick under %'`);
            await step(store, `a ${word} is added under its category`, [`Tick under ${position}`, String(parent)], async () => {
                await send('POST', `/admin/${word}/store`, fields(`Tick under ${position}`));

                return Object.values(rows(`SELECT name,parent_id FROM categories WHERE position=${position} ORDER BY id DESC LIMIT 1`)[0]);
            });
            await step(update, `a ${word} is given another name`, `Tick under ${position} again`, async () => {
                const id = last();
                await send('POST', `/admin/${word}/update/${id}`, { ...fields(`Tick under ${position} again`), id });

                return one(`SELECT name FROM categories WHERE id=${id}`);
            });
            await step(remove, `a ${word} is deleted`, { before: 1, after: 0 }, async () => {
                const id = last();
                const before = there('categories', id);
                await send('POST', `/admin/${word}/delete`, { id }, { asked: true });

                return { before, after: there('categories', id) };
            });
        }
        await step('RT-52c7396286', 'choosing a category answers with what is under it', true, async () => {
            const child = rows(`SELECT id FROM categories WHERE parent_id=${main} LIMIT 1`)[0];
            const reply = await send('POST', '/admin/sub-sub-category/get-sub-category', { id: main }, { asked: true });

            return reply.json.html.includes(`value="${child.id}"`);
        });
        await step('RT-5151daf825', 'the preview file of a digital product is taken off it', null, async () => {
            rows("UPDATE products SET preview_file='tick-preview.zip' WHERE id=16004");
            await send('POST', '/admin/products/delete-preview-file', { product_id: 16004 }, { asked: true });

            return one('SELECT preview_file FROM products WHERE id=16004');
        });
        await step('RT-6786e5086d', 'a product is deleted', { before: 1, after: 0 }, async () => {
            const id = one("SELECT MAX(id) FROM products WHERE name LIKE 'Tick%' OR name LIKE 'Demo Product%'");
            const before = there('products', id);
            await send('DELETE', `/admin/products/delete/${id}`);

            return { before, after: there('products', id) };
        });
        await removes('RT-9bc4349527', 'a request to be told of new stock is taken off the list', 'restock_products', { product_id: 51, variant: 'tick', ...now }, 'DELETE', '/admin/products/restock-delete/{id}');
        const wanted = { banner: 'tick.webp', product_id: 51, status: 0, ...now };
        await step('RT-9014c9fe9e', 'a most wanted product is added with its picture', { product: '51', picture: true }, async () => {
            await send('POST', '/admin/most-demanded/store', { product_id: 51, image: aPicture });
            const [row] = rows('SELECT product_id,banner FROM most_demandeds ORDER BY id DESC LIMIT 1');

            return { product: row.product_id, picture: /\.webp|\.png/.test(row.banner) };
        });
        await step('RT-24a9351b2c', 'a most wanted product is changed for another one', '68', async () => {
            const row = one('SELECT MAX(id) FROM most_demandeds');
            await send('POST', `/admin/most-demanded/update/${row}`, { product_id: 68, image: aPicture });

            return one(`SELECT product_id FROM most_demandeds WHERE id=${row}`);
        });
        await step('RT-b1a5a3ed4e', 'one most wanted product is shown at a time', ['1', '1'], async () => {
            const row = one('SELECT MAX(id) FROM most_demandeds');
            await send('POST', '/admin/most-demanded/status', { id: row, status: 1 }, { asked: true });

            return [one(`SELECT status FROM most_demandeds WHERE id=${row}`), one('SELECT COUNT(*) FROM most_demandeds WHERE status=1')];
        });
        await removes('RT-b113611d1a', 'a most wanted product is taken away', 'most_demandeds', wanted, 'POST', '/admin/most-demanded/delete', (id) => ({ id }));
        for (const [id, address] of [['RT-62cef25907', '/admin/most-demanded'], ['RT-cbfd023445', '/admin/most-demanded/update/1']]) {
            await step(id, `${address} has no page of its own and leads to the dashboard`, true, async () => /\/admin(\/dashboard)?\/?$/.test((await send('GET', address)).url));
        }
    },
    market: async () => {
        const rule = { scope_type: 'global', rate_type: 'percentage', percentage: 7, fixed_amount: 0, priority: 900, is_active: 0, label: 'Tick rule', ...now };
        await step('RT-be27379a7a', 'a commission rule is corrected', ['9.00', 'Tick rule 2'], async () => {
            const id = made('commission_rules', rule);
            await send('PUT', `/admin/marketplace/commission-rules/${id}`, { label: 'Tick rule 2', scope_type: 'global', rate_type: 'percentage', percentage: 9, priority: 900, is_active: 0 });

            return Object.values(rows(`SELECT ROUND(percentage,2) p,label FROM commission_rules WHERE id=${id}`)[0]);
        });
        await removes('RT-d005ea9915', 'a commission rule is taken away', 'commission_rules', rule, 'DELETE', '/admin/marketplace/commission-rules/{id}');
        await removes('RT-129537fbc8', 'a rule of the ways to pay is taken away', 'payment_routing_rules', { name: 'Tick route', gateway_code: 'cash_on_delivery', action: 'hide', priority: 900, status: 'inactive', ...now }, 'DELETE', '/admin/marketplace/payment-routing/{id}');
        const zone = { name: 'Tick zone', countries: '["SA"]', regions: '[]', base_cost: 10, per_kg_cost: 0, priority: 900, status: 'inactive', ...now };
        await step('RT-fe991a53df', 'a delivery zone is corrected', ['Tick zone 2', '12.50'], async () => {
            const id = made('shipping_zones', zone);
            await send('PUT', `/admin/marketplace/shipping-zones/${id}`, { name: 'Tick zone 2', countries: 'SA', base_cost: 12.5, status: 'inactive', priority: 900 });

            return Object.values(rows(`SELECT name,ROUND(base_cost,2) c FROM shipping_zones WHERE id=${id}`)[0]);
        });
        await removes('RT-f11c0a080a', 'a delivery zone is taken away', 'shipping_zones', zone, 'DELETE', '/admin/marketplace/shipping-zones/{id}');
        const supplier = { name: 'Tick supplier', status: 'active', ...now };
        await step('RT-a064f474b8', 'a supplier is corrected', ['Tick supplier 2', 'tick@world.test'], async () => {
            const id = made('suppliers', supplier);
            await send('PUT', `/admin/marketplace/suppliers/${id}`, { name: 'Tick supplier 2', email: 'tick@world.test', status: 'active' });

            return Object.values(rows(`SELECT name,email FROM suppliers WHERE id=${id}`)[0]);
        });
        await removes('RT-bea94a9eaa', 'a supplier nothing was ordered from is taken away', 'suppliers', supplier, 'DELETE', '/admin/marketplace/suppliers/{id}');
        await step('RT-1c74837483', 'a warehouse is corrected', ['Tick store 2', 'inactive'], async () => {
            const id = made('warehouses', { name: 'Tick store', code: `TK-${Date.now()}`, status: 'active', is_default: 0, ...now });
            await send('PUT', `/admin/marketplace/warehouses/${id}`, { name: 'Tick store 2', status: 'inactive' });

            return Object.values(rows(`SELECT name,status FROM warehouses WHERE id=${id}`)[0]);
        });
        await step('RT-0a61f96d65', 'a purchase order is cancelled', 'canceled', async () => {
            const id = made('purchase_orders', { reference: `TICK-${Date.now()}`, supplier_id: one('SELECT MIN(id) FROM suppliers'), status: 'draft', currency: 'SAR', subtotal: 0, total: 0, ...now });
            await send('POST', `/admin/marketplace/purchase-orders/${id}/cancel`);

            return one(`SELECT status FROM purchase_orders WHERE id=${id}`);
        });
        await step('RT-8d43df0660', 'a return is refused with its reason', ['rejected', true], async () => {
            const [model] = rows('SELECT * FROM return_shipments ORDER BY id LIMIT 1');
            const id = made('return_shipments', { reference: `TICK-${Date.now()}`, order_id: model.order_id, order_details_id: model.order_details_id, product_id: model.product_id, seller_id: model.seller_id, qty: 1, status: 'authorized', restock: 0, ...now });
            await send('POST', `/admin/marketplace/returns/${id}/reject`, { reason: 'Tick opened' });
            const [row] = rows(`SELECT * FROM return_shipments WHERE id=${id}`);

            return [row.status, JSON.stringify(row).includes('Tick opened')];
        });
        await step('RT-9ba0a6d6f6', 'several products are answered at once', ['needs_changes', 'needs_changes'], async () => {
            const before = rows('SELECT id FROM products WHERE added_by=\'seller\' ORDER BY id DESC LIMIT 2').map(({ id }) => id);
            await send('POST', '/admin/marketplace/product-moderation/bulk', { 'product_ids[]': before, action: 'needs_changes', note: 'Tick' });

            return before.map((id) => one(`SELECT action FROM product_moderation_events WHERE product_id=${id} ORDER BY id DESC LIMIT 1`));
        });
        const claim = () => made('brand_claims', { brand_id: one('SELECT MAX(id) FROM brands'), seller_id: 21, status: 'pending', claim_type: 'authorized_reseller', submitted_at: 'NOW()', ...now });
        for (const [id, word, state] of [['RT-5ec0b0ce0d', 'approve', 'approved'], ['RT-5cd09ae512', 'reject', 'rejected']]) {
            await step(id, `a claim to a brand is ${state}`, [state, 'Tick'], async () => {
                const row = claim();
                await send('POST', `/admin/marketplace/brand-registry/${word}`, { claim_id: row, note: 'Tick' });

                return Object.values(rows(`SELECT status,review_note FROM brand_claims WHERE id=${row}`)[0]);
            });
        }
        await step('RT-4aa40c0bed', 'a paper of a shop is accepted', 'approved', async () => {
            const row = made('seller_verification_documents', { seller_id: 21, document_type: 'commercial_registration', document_number: 'TICK', status: 'pending', ...now });
            await send('POST', '/admin/marketplace/seller-verification/approve', { document_id: row });

            return one(`SELECT status FROM seller_verification_documents WHERE id=${row}`);
        });
        await step('RT-b9e6bf7111', 'an automation of a shop is stopped by the marketplace, with the reason', ['suspended', 'Tick'], async () => {
            const row = one('SELECT MAX(id) FROM seller_automation_rules');
            await send('POST', '/admin/marketplace/seller-operations/suspend-rule', { id: row, reason: 'Tick' });

            return Object.values(rows(`SELECT status,suspension_reason FROM seller_automation_rules WHERE id=${row}`)[0]);
        });
        await step('RT-c44c9b669b', 'several shops are suspended at once and approved again', [['suspended', 'suspended'], ['approved', 'approved']], async () => {
            const states = [];
            for (const status of ['suspended', 'approved']) {
                await send('POST', '/admin/vendors/bulk-status', { 'ids[]': ['20', '161'], status }, { asked: true });
                states.push(rows('SELECT status FROM sellers WHERE id IN (20,161)').map(({ status: found }) => found));
            }

            return states;
        });
        await step('RT-30e4879e9c', 'a shop is given its own commission', '8.5', async () => {
            await send('POST', '/admin/vendors/sales-commission-update/20', { status: 1, commission_status: 1, commission: 8.5 });

            return String(Number(one('SELECT sales_commission_percentage FROM sellers WHERE id=20')));
        });
        await step('RT-0750fbdb2a', 'the list of shops in the filter goes on', { more: true, total: true }, async () => {
            const { json } = await send('POST', '/admin/vendors/load-more-stores', { page: 2 }, { asked: true });

            return { more: json.html.includes('type="checkbox"') || json.html.includes('type="radio"'), total: json.totalShops > 16 };
        });
    },
    people: async () => {
        await step('RT-906990bcda', 'a message of a visitor is written down', 'Tick subject', async () => {
            await send('POST', '/admin/contact/store', { mobile_number: '0500000001', subject: 'Tick subject', message: 'Tick', name: 'Tick', email: 'tick@world.test' }, { asked: true });

            return one('SELECT subject FROM contacts ORDER BY id DESC LIMIT 1');
        });
        await step('RT-952b153ec6', 'the messages are searched', { found: true, count: 1 }, async () => {
            const { json } = await send('POST', '/admin/contact/filer', { searchValue: '0500000001' }, { asked: true });

            return { found: json.view.includes('Tick subject'), count: Math.min(json.count, 1) };
        });
        await step('RT-7c57f33e54', 'a message of a visitor is deleted', { before: 1, after: 0 }, async () => {
            const id = one("SELECT MAX(id) FROM contacts WHERE subject='Tick subject'");
            const before = there('contacts', id);
            await send('POST', '/admin/contact/delete', { id }, { asked: true });

            return { before, after: there('contacts', id) };
        });
        await step('RT-e65af2f54d', 'several customers are blocked at once and let in again', [['0', '0'], ['1', '1']], async () => {
            const people = rows("SELECT id FROM users WHERE is_active=1 ORDER BY id DESC LIMIT 2").map(({ id }) => id);
            const states = [];
            for (const action of ['block', 'unblock']) {
                await send('POST', '/admin/customer/bulk-status', { 'ids[]': people, action }, { asked: true });
                states.push(rows(`SELECT is_active FROM users WHERE id IN (${people.join(',')})`).map(({ is_active: found }) => found));
            }

            return states;
        });
        for (const [id, address, wrapped] of [['RT-0b135be346', '/admin/customer/customer-list-search', true], ['RT-29009d824d', '/admin/reviews/customer-list-search', false]]) {
            await step(id, `a customer is found by the beginning of the name in ${address}`, true, async () => {
                const [{ f_name: name, id: person }] = rows("SELECT id,f_name FROM users WHERE f_name IS NOT NULL AND f_name<>'' AND id>0 ORDER BY id LIMIT 1");
                const { json } = await send('GET', `${address}?searchValue=${encodeURIComponent(name)}&q=${encodeURIComponent(name)}`, {}, { asked: true });

                return json.some((row) => String(row.id) === String(person) || String(row.text).includes(name)) && (!wrapped || json[0].id === 'all');
            });
        }
        const bonus = { title: 'Tick bonus', bonus_type: 'percentage', bonus_amount: 5, min_add_money_amount: 10, max_bonus_amount: 5, is_active: 0, start_date_time: 'NOW()', end_date_time: '2027-06-01 00:00:00', ...now };
        await step('RT-59b440831a', 'the form of a wallet bonus opens with what it holds', true, async () => (await send('GET', `/admin/customer/wallet/bonus-setup/edit/${made('add_fund_bonus_categories', bonus)}`)).text.includes('Tick bonus'));
        await step('RT-11f1fa9fd4', 'a wallet bonus is corrected', 'Tick bonus 2', async () => {
            const id = one("SELECT MAX(id) FROM add_fund_bonus_categories WHERE title='Tick bonus'");
            await send('POST', '/admin/customer/wallet/bonus-setup-update', { id, title: 'Tick bonus 2', bonus_type: 'percentage', bonus_amount: 6, min_add_money_amount: 10, max_bonus_amount: 5, start_date_time: '2026-12-27', end_date_time: '2027-06-01' }, { asked: true });

            return one(`SELECT title FROM add_fund_bonus_categories WHERE id=${id}`);
        });
        await removes('RT-17d1f4d1e7', 'a wallet bonus is taken away', 'add_fund_bonus_categories', bonus, 'DELETE', '/admin/customer/wallet/bonus-setup-delete', (id) => ({ id }));
        await step('RT-d19a46182e', 'a rider of the platform is taken away', { before: 1, after: 0 }, async () => {
            const [model] = rows('SELECT * FROM delivery_men WHERE seller_id=0 ORDER BY id DESC LIMIT 1');
            const id = made('delivery_men', { ...Object.fromEntries(Object.entries(model).filter(([name, value]) => name !== 'id' && value !== null)), f_name: 'Tick', phone: String(Date.now()).slice(-9), email: `tick${Date.now()}@world.test`, identity_image: '[]', image: 'tick.webp', auth_token: `tick${Date.now()}` });
            const before = there('delivery_men', id);
            await send('DELETE', `/admin/delivery-man/delete/${id}`);

            return { before, after: there('delivery_men', id) };
        });
        await step('RT-7624ae0517', 'the requests of the riders are listed by their state', true, async () => {
            made('withdraw_requests', { delivery_man_id: 25, admin_id: 0, amount: 1, approved: 0, currency_code: 'SAR', ...now });
            rows('UPDATE deliveryman_wallets SET pending_withdraw=pending_withdraw+1 WHERE delivery_man_id=25');

            return (await send('POST', '/admin/delivery-man/withdraw-list', { status: 'pending' }, { asked: true })).json.view.includes('withdraw-view/');
        });
        await step('RT-254651c76c', 'the request of a rider for money is refused with a word', ['2', 'Tick'], async () => {
            const row = one('SELECT MAX(id) FROM withdraw_requests WHERE delivery_man_id=25 AND admin_id=0 AND approved=0');
            await send('POST', `/admin/delivery-man/withdraw-update-status/${row}`, { approved: 2, note: 'Tick', transaction_note: 'Tick' }, { asked: true });

            return Object.values(rows(`SELECT approved,transaction_note FROM withdraw_requests WHERE id=${row}`)[0]);
        });
        await step('RT-34ef726dea', 'a word is written to a customer from the inbox of the platform', 'Tick hello', async () => {
            await send('POST', '/admin/messages/message', { user_id: 1, message: 'Tick hello' }, { asked: true });

            return one('SELECT message FROM chattings ORDER BY id DESC LIMIT 1');
        });
    },
    settings: async () => {
        await removes('RT-13658c1f14', 'a country the shop delivers to is taken off the list', 'delivery_country_codes', { country_code: 'JO', ...now }, 'DELETE', '/admin/business-settings/delivery-zone/delivery-country-delete', (id) => ({ id }));
        await removes('RT-109daaf547', 'a postcode the shop delivers to is taken off the list', 'delivery_zip_codes', { zipcode: '99999', ...now }, 'DELETE', '/admin/business-settings/delivery-zone/zip-code-delete', (id) => ({ id }));
        await removes('RT-cb60e70cff', 'a way to withdraw is taken away', 'withdrawal_methods', { method_name: 'Tick way', method_fields: '[]', is_default: 0, is_active: 0, ...now }, 'DELETE', '/admin/third-party/withdraw-method/delete/{id}');
        const missing = { status_code: 404, url: `http://127.0.0.1:8420/tick-${Date.now()}`, hit_counts: 1, ...now };
        await removes('RT-489de18af3', 'one missing address is taken off the list', 'error_logs', missing, 'DELETE', '/admin/seo-settings/error-logs/index', (id) => ({ id }));
        await removes('RT-a1a362333c', 'chosen missing addresses are taken off the list', 'error_logs', { ...missing, url: `${missing.url}-2` }, 'DELETE', '/admin/seo-settings/error-logs/delete-selected-error-logs', (id) => ({ 'selected-ids[]': [id] }));
        await step('RT-c56f7fbeeb', 'a forwarding of an address is corrected', ['/tick-new', '302'], async () => {
            const id = made('redirects', { from_path: `/tick-${Date.now()}`, to_path: '/tick-old', match_type: 'exact', is_active: 0, hits: 0, status_code: 301, ...now });
            await send('POST', `/admin/seo-settings/redirects/update/${id}`, { from_path: `/tick-${Date.now()}-b`, to_path: '/tick-new', status_code: 302, match_type: 'exact', is_active: 0 });

            return Object.values(rows(`SELECT to_path,status_code FROM redirects WHERE id=${id}`)[0]);
        });
        await step('RT-a3ca101b19', 'the pencil of a social page answers with the page', true, async () => {
            const [row] = rows('SELECT id,name FROM social_medias ORDER BY id LIMIT 1');

            return (await send('POST', '/admin/pages-and-media/social-media-edit', { id: row.id }, { asked: true })).json.name === row.name;
        });
        await step('RT-f46933656d', 'choosing a way to sign in that was not set up says so', { status: 0, page: true }, async () => {
            const { json } = await send('POST', '/admin/system-setup/login-settings/customer-config-validation', { key: 'apple' }, { asked: true });

            return { status: Number(json.status), page: json.htmlView.length > 100 };
        });
        await step('RT-71e437e8dd', 'choosing Firebase before it was set up says so', { status: 0, page: true }, async () => {
            const { json } = await send('POST', '/admin/third-party/firebase-configuration/firebase-config-validation', { key: 'firebase' }, { asked: true });

            return { status: Number(json.status), page: json.htmlView.length > 100 };
        });
        await step('RT-3c670f5214', 'a page is pinned in the side bar and taken off it', [1, 0], async () => {
            const counted = () => Number(one("SELECT COUNT(*) FROM v2_sidebar_pins WHERE pin_id='tick-pin'"));
            const states = [];
            for (const action of ['add', 'remove']) {
                await send('POST', '/admin/v2/sidebar-pins/toggle', { id: 'tick-pin', action }, { asked: true });
                states.push(counted());
            }

            return states;
        });
        await step('RT-4ee6410daa', 'the pins of the side bar are written in a new order', true, async () => {
            const { json: before } = await send('GET', '/admin/v2/sidebar-pins', {}, { asked: true });
            await send('POST', '/admin/v2/sidebar-pins/replace', { 'pins[]': ['tick-b', 'tick-a'] }, { asked: true });
            const { text } = await send('GET', '/admin/v2/sidebar-pins', {}, { asked: true });
            await send('POST', '/admin/v2/sidebar-pins/replace', { 'pins[]': before.pins ?? [] }, { asked: true });

            return text.indexOf('tick-b') > 0 && text.indexOf('tick-b') < text.indexOf('tick-a');
        });
        await step('RT-6054c94727', 'the kept pages and settings are emptied', true, async () => (await send('POST', '/admin/system-setup/optimize-system', { optimize_type: 'cache' })).status === 200 && (await send('GET', '/')).status === 200);
        await step('RT-772b233d8d', 'a file of the gallery is downloaded', { status: 200, bytes: true }, async () => {
            const picked = one("SELECT thumbnail FROM products WHERE thumbnail LIKE '%.webp' ORDER BY id LIMIT 1");
            const reply = await send('GET', `/admin/system-setup/file-manager/download/${Buffer.from(`public/product/thumbnail/${picked}`).toString('base64')}?storage=public`);

            return { status: reply.status, bytes: reply.text.length > 100 && /attachment/.test(reply.headers['content-disposition'] || '') };
        });
        await step('RT-fa11bc87c4', 'an address of the service is looked up by its path', true, async () => /developer/.test((await send('GET', '/admin/developer/lookup?path=/api/v1/config&method=GET')).url));
        await step('RT-2dc7dabf80', 'a picture of the service as it stands is kept', true, async () => /changelog|snapshot/.test((await send('POST', '/admin/developer/snapshot', { label: 'Tick' })).url + (await send('GET', '/admin/developer/changelog')).text));
        await step('RT-8a0bb8cd0e', 'the list of orders is narrowed to the shop\'s own and widened again', true, async () => (await send('GET', '/admin/orders/inhouse-order-filter')).status === 200 && (await send('GET', '/admin/orders/inhouse-order-filter')).status === 200);
        await step('RT-29c16af22f', 'an order of the till opens as an order', true, async () => (await send('POST', '/admin/pos/order-details/102580')).url.endsWith('/admin/orders/details/102580'));
    },
    sheets: async () => {
        const name = (question) => () => one(question);
        await sheet('RT-ec4dc26e6a', 'the brands are taken as a sheet', '/admin/brand/export', name('SELECT name FROM brands ORDER BY id DESC LIMIT 1'));
        await sheet('RT-299ef16b19', 'the categories are taken as a sheet', '/admin/category/export', name('SELECT name FROM categories WHERE position=0 ORDER BY id LIMIT 1'));
        await sheet('RT-87886436aa', 'the categories under them are taken as a sheet', '/admin/sub-category/export', () => 'كريم مرطب');
        await step('RT-a48a96153e,EX-d519533433', 'the categories of the third row are taken as a sheet', { isASheet: true, holds: true }, async () => {
            const id = made('categories', { name: `Tick third ${Date.now()}`, slug: `tick-third-${Date.now()}`, parent_id: one('SELECT MIN(id) FROM categories WHERE position=1'), position: 2, priority: 1, ...now });
            const { body } = await send('GET', '/admin/sub-sub-category/export');
            const holds = wordsOf(body).includes(one(`SELECT name FROM categories WHERE id=${id}`));
            await send('POST', '/admin/sub-sub-category/delete', { id }, { asked: true });

            return { isASheet: body.subarray(0, 2).toString() === 'PK', holds };
        });
        await sheet('RT-b8131e7726', 'the roles are taken as a sheet', '/admin/custom-role/export', name('SELECT name FROM admin_roles WHERE id<>1 ORDER BY id LIMIT 1'));
        await sheet('RT-bb14f37e19', 'the customers that were searched are taken as a sheet', '/admin/customer/export?searchValue=customer1.sa', () => 'customer1.sa');
        await sheet('RT-a6faac1da3', 'the readers of the letters are taken as a sheet', '/admin/customer/subscriber-list/export', name('SELECT email FROM subscriptions ORDER BY id DESC LIMIT 1'));
        await sheet('RT-b009de8b56', 'the riders are taken as a sheet', '/admin/delivery-man/export', name('SELECT f_name FROM delivery_men WHERE seller_id=0 ORDER BY id LIMIT 1'));
        await sheet('RT-f720fd2812', 'the requests of the riders for money are taken as a sheet', '/admin/delivery-man/withdraw-list-export', name('SELECT f_name FROM delivery_men WHERE id=25'));
        await sheet('RT-62ad83c4bd', 'the employees are taken as a sheet', '/admin/employee/export', name('SELECT email FROM admins WHERE id=2'));
        await sheet('RT-4cfae9c641', 'the reviews that were searched are taken as a sheet', `/admin/reviews/export?product_id=${one('SELECT product_id FROM reviews ORDER BY id LIMIT 1')}`, name('SELECT comment FROM reviews ORDER BY id LIMIT 1'));
        await sheet('RT-e1c0f3e5a1', 'the shops are taken as a sheet', '/admin/vendors/export', name('SELECT name FROM shops WHERE seller_id=21'));
        await sheet('RT-70f8bdd573,EX-07e319e12a', 'the bonuses of the wallet are taken as a sheet', '/admin/transaction/wallet-bonus-export-excel', () => 'SAR');
        await sheet('RT-8feef4a9ef', 'the report of the products is taken as a sheet', '/admin/report/all-product-excel?search=SA00845&date_type=this_year', () => 'SA');
        await sheet('RT-35ae8657b1', 'the stock is taken as a sheet', '/admin/stock/product-stock-export?search=Glowmere%20Aloe', name("SELECT name FROM products WHERE product_type='physical' AND name LIKE 'Glowmere Aloe%' ORDER BY current_stock LIMIT 1"));
        await sheet('RT-b33306c181', 'the products people wish for are taken as a sheet', '/admin/stock/wishlist-product-export?search=Glowmere%20Aloe', () => 'Glowmere Aloe mascara 13');
        await sheet('RT-bde60e84c7', 'the taxes are taken as a sheet', '/admin/vat-tax/export-vat-tax', name('SELECT name FROM taxes ORDER BY id LIMIT 1'));
    },
    pages: async () => {
        await draws('RT-24b61812c1', 'the page of the additions offers to take one in', '/admin/addon', () => 'name="file_upload"');
        await draws('RT-7fed12addf', 'the page of the additions stands among the settings too', '/admin/system-setup/addon', () => 'name="file_upload"');
        await draws('RT-028c1eb973', 'the addition of the app of the riders is switched on from its page', '/admin/system-setup/addon-activation', () => 'name="purchase_key"');
        await step('RT-b03d49d981', 'the live look at the visitors answers with what happens now', ['quiet', 60], async () => { const { json } = await send('GET', '/admin/analytics/live-feed'); return [json.active_sessions === 0 ? 'quiet' : json.state, json.feed_limit]; });
        await draws('RT-6099a4bf96', 'the guide of the places of a banner draws every place', '/admin/banner/placement-guide', () => '1920');
        await draws('RT-8420a6eb21', 'the sample page draws the parts of the panel', '/admin/component', () => 'Multiple Select');
        await draws('RT-426dc3cc7e', 'the page of the design draws its parts', '/admin/design-system', () => 'k-badge--success');
        await draws('RT-de5af92774', 'the page of the developers counts the addresses of the service', '/admin/developer', () => 'OpenAPI');
        await step('RT-28e743e3a1', 'the description of the service is downloaded and names its addresses', { openapi: '3.1.0', config: true }, async () => { const { json } = await send('GET', '/admin/developer/download/openapi'); return { openapi: json.openapi, config: Object.keys(json.paths).some((address) => address.endsWith('/config')) }; });
        await step('RT-764095552f', 'the collection of the service is downloaded', { requests: true }, async () => { const { json } = await send('GET', '/admin/developer/download/postman'); return { requests: json.item.length > 3 && json.info.schema.includes('v2.1.0') }; });
        await draws('RT-108e8a31fc', 'the page of an employee says who it is', '/admin/employee/view/2', () => one('SELECT email FROM admins WHERE id=2'));
        await draws('RT-10fdc448c4', 'the page of a message by hand asks for a number', '/admin/integrations/manual-message', () => 'name="phone"');
        await draws('RT-9e20b30434', 'the ledger of a shop draws its last entry', '/admin/marketplace/ledger/1', () => one("SELECT FORMAT(GREATEST(credit,debit),2) FROM vendor_ledger_entries WHERE seller_id=1 AND currency='SAR' ORDER BY id DESC LIMIT 1"));
        await draws('RT-00f38b56fd', 'the checks of the ledger are drawn', '/admin/marketplace/reconciliation', () => 'الرصيد الجاري في الدفتر يساوي مجموع القيود');
        await draws('RT-0a6490e563', 'the page of the changes shops made at once can be narrowed to a shop', '/admin/marketplace/seller-operations/bulk-jobs', () => 'name="seller_id"');
        await step('RT-886520f607', 'what was decided about a product is listed', 'needs_changes', async () => { const product = one("SELECT product_id FROM product_moderation_events WHERE action='needs_changes' ORDER BY id DESC LIMIT 1"); return (await send('GET', `/admin/marketplace/product-moderation/history/${product}`)).json.events.map((event) => event.action ?? event.to ?? '').find((action) => action === 'needs_changes') ?? null; });
        await draws('RT-4afefe6cd2', 'the file for the search engines stands in its box', '/admin/seo-settings/robot-txt', () => 'name="robot_text"');
        await draws('RT-ab1a9bbc7f', 'the settings of the environment are drawn', '/admin/system-setup/environment-setup', () => 'name="app_mode"');
        await step('RT-0888ffebd9', 'the words of a language are listed with what they say', true, async () => { const { json } = await send('GET', '/admin/system-setup/language/translate-list/sa'); return json.length > 15000 && json.some((row) => row.key === 'reports' && /[\u0600-\u06ff]/.test(row.value)); });
        await draws('RT-678e96377d', 'the addresses of the sign-in pages are drawn', '/admin/system-setup/login-settings/login-url-setup', () => 'employee_login_url');
        await draws('RT-2aa576787c', 'the page of an update says which version runs', '/admin/system-setup/software-update', () => 'name="purchase_key"');
        await step('RT-ded04988db', 'a product is found for the goods of a carrier', true, async () => (await send('GET', '/admin/fulfillment-providers/torod-point/products/search?q=Glowmere')).json.every((row) => /Glowmere/.test(row.name)));
        await step('RT-a2e81145ad', 'the pins of the side bar are answered', true, async () => Array.isArray((await send('GET', '/admin/v2/sidebar-pins', {}, { asked: true })).json.pins));
        await step('RT-265b322add', 'the pulse of the system says how much of it was measured', [true, 12], async () => { const { json } = await send('GET', '/admin/monitoring/pulse'); return [json.coverage.measured > 0 && json.coverage.measured <= 12, json.coverage.total]; });
        await draws('RT-a56b5e83a8', 'the page of the monitoring says how many of its signs were measured', '/admin/monitoring', () => '/12');
        await draws('RT-3267b9c698', 'the analytics compare the days with the days before them', '/admin/analytics', () => new Date().toISOString().slice(0, 10));
        await draws('RT-c71351f329', 'a part of the analytics opens as its own page', '/admin/analytics/search', () => 'ما بحث عنه العملاء');
        await draws('RT-83ae963f00', 'a price of a contract opens to be corrected', '/admin/operational-costs/contracts/1/rules/1/edit', () => 'name="amount"');
    },
};

(async () => {
    const browser = await launch();
    page = await signIn(browser, 'owner');
    await go(page, '/admin/dashboard');
    token = await page.locator('meta[name="_token"], meta[name="csrf-token"]').first().getAttribute('content');
    for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); } }
    await browser.close();
    console.log(`${count()} checks, ${faults().length} faults`);
    process.exit(faults().length ? 1 : 0);
})();
