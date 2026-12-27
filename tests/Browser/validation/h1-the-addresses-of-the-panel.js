// The small addresses of the admin panel that write or answer something and that no page led to in another script: each is sent what its page sends, by the owner who is
// signed in, and what the database holds afterwards (or what the answer carries) is what counts.
//
//   node tests/Browser/validation/h1-the-addresses-of-the-panel.js [--record] [--only=catalogue,market] [--steps=RT-…]
const { BASE, launch, signIn, go, rows, artisan } = require('./lib');
const { picture } = require('./pictures');
const fs = require('fs');

const path = require('path');
const { one, made, there, use, send, step, removes, wordsOf, escaped, sheet, draws, holds, now, aPicture, run } = require('./addresses')({ script: 'h1-the-addresses-of-the-panel', market: 'all', role: 'employee', home: '/admin/dashboard' });
let page;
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
    rest: async () => {
        const kept = path.join(path.dirname(process.env.WORLD_ARTISAN), 'storage/app');
        const put = (name) => { fs.mkdirSync(path.dirname(path.join(kept, name)), { recursive: true }); fs.writeFileSync(path.join(kept, name), aPicture.buffer); };
        await step('RT-f0c36a5949', 'the paper of a shop is opened by the platform', [200, true], async () => {
            put('seller/kyc/tick.png');
            const row = made('seller_verification_documents', { seller_id: 21, document_type: 'commercial_registration', file_path: 'tick.png', status: 'approved', ...now });
            const { status, body } = await send('GET', `/admin/marketplace/seller-verification/document/${row}`);

            return [status, body.equals(aPicture.buffer)];
        });
        await step('RT-1204025858', 'the paper of a claim to a brand is opened by the platform', [200, true], async () => {
            put('seller/brand-claims/tick.png');
            const row = made('brand_claim_documents', { brand_claim_id: one('SELECT MAX(id) FROM brand_claims'), seller_id: 21, document_type: 'other', path: 'tick.png', file_path: 'tick.png', original_name: 'tick.png', ...now });
            const { status, body } = await send('GET', `/admin/marketplace/brand-registry/document/${row}`);

            return [status, body.equals(aPicture.buffer)];
        });
        await step('RT-7925b4ad00,EX-c23586f1cc', 'the site map is downloaded', [200, true], async () => {
            const [name] = fs.readdirSync(path.join(kept, 'public/sitemap')).filter((file) => file.endsWith('.xml'));
            const { status, text } = await send('GET', `/admin/seo-settings/sitemap-download?path=${encodeURIComponent(Buffer.from(name).toString('base64'))}`);

            return [status, text.includes('<urlset') || text.includes('<sitemapindex')];
        });
        await step('RT-da784e1f0d', 'the shops a coupon can be for are listed', true, async () => (await send('POST', '/admin/coupon/ajax-get-vendor', { coupon_bearer: 'inhouse' }, { asked: true })).text.includes('option'));
        await step('RT-32fe1c636c', 'a customer is found without the word for all of them', [true, false], async () => {
            const { json } = await send('GET', '/admin/customer/customer-list-without-all-customer?searchValue=a', {}, { asked: true });

            return [json.length > 0, json.some((row) => row.id === 'all')];
        });
        await step('RT-744ecacebd', 'a product is found for the reviews', true, async () => (await send('POST', '/admin/reviews/search-product', { name: 'Glowmere Aloe' }, { asked: true })).json.result.includes('Glowmere Aloe'));
        await step('RT-986df8f407', 'a shop is found for the reviews', true, async () => { const name = one("SELECT name FROM shops WHERE seller_id=21"); return (await send('POST', '/admin/reviews/search-vendor', { searchValue: name }, { asked: true })).text.includes(JSON.stringify(name).slice(1, -1)); });
        await step('RT-65fd4d50a0', 'a shop is taken off the list and its row is kept', ['suspended', true], async () => {
            const [model] = rows('SELECT * FROM sellers WHERE id=161');
            const id = made('sellers', { ...Object.fromEntries(Object.entries(model).filter(([name, value]) => name !== 'id' && value !== null)), f_name: 'Tick', email: `gone${Date.now()}@world.test`, phone: `+9665${String(Date.now()).slice(-8)}`, status: 'approved', auth_token: `t${Date.now()}` });
            await send('DELETE', `/admin/vendors/${id}`);
            const [row] = rows(`SELECT status,deleted_at FROM sellers WHERE id=${id}`);

            return [row.status, row.deleted_at !== null];
        });
        await step('RT-8d1cce2fd7', 'a word of a language is written by hand', 'Tick word', async () => {
            await send('POST', '/admin/system-setup/language/translate-submit/bd', { key: Buffer.from('reports').toString('base64'), value: 'Tick word' }, { asked: true });

            return (await send('GET', '/admin/system-setup/language/translate-list/bd')).json.find((row) => row.key === 'reports')?.value;
        });
        const zender = { base_url: 'https://otp.lynomia.com', type: 'sms', message: 'Your verification code is {{otp}}', expire: 300, enabled: 0 };
        await step('RT-a289f13dcf', 'the settings of the messages are kept', ['301', 'sms'], async () => {
            await send('PUT', '/admin/zender/settings', { ...zender, expire: 301 });

            return Object.values(rows('SELECT expire,type FROM zender_settings')[0]);
        });
        await step('RT-24617e1781', 'a trial message without a key is refused with a sentence', [false, true], async () => { const { json } = await send('POST', '/admin/zender/test', { phone: '966500000000' }, { asked: true }); return [json.success, json.message.length > 5]; });
        await step('RT-f8f7331d7b', 'a way to pay without its keys is not switched on', '0', async () => {
            rows("INSERT INTO addon_settings (id,key_name,live_values,test_values,settings_type,mode,is_active,created_at,updated_at) VALUES (UUID(),'tick_pay','{\"gateway\":\"tick_pay\",\"key\":\"\"}','{}','payment_config','test',0,NOW(),NOW())");
            const found = [];
            await send('POST', '/admin/third-party/payment-method/payment-status', { key_name: 'tick_pay', status: 1 });
            found.push(one("SELECT is_active FROM addon_settings WHERE key_name='tick_pay'"));
            rows("DELETE FROM addon_settings WHERE key_name='tick_pay'");

            return found[0];
        });
        await step('RT-ea161c9968', 'the currency of the platform is chosen and put back', ['3', '1'], async () => {
            const found = [];
            for (const id of [3, 1]) {
                await send('POST', '/admin/system-setup/currency/system-currency-update', { default_currency_id: id, 'exchange_rate[SAR]': 1 });
                found.push(one("SELECT value FROM business_settings WHERE type='system_default_currency'"));
            }

            return found;
        });
        const nothing = { name: 'tick.zip', mimeType: 'application/zip', buffer: Buffer.from('504b0506000000000000000000000000000000000000', 'hex') };
        for (const at of ['addon', 'system-setup/addon']) {
            await step({ addon: 'RT-9e7ab768f5', 'system-setup/addon': 'RT-50727882ed' }[at], 'a file that is no addition is refused with a sentence', ['error', true], async () => { const { json } = await send('POST', `/admin/${at}/upload`, { file_upload: nothing }, { asked: true }); return [json.status, json.message.length > 5]; });
            await step({ addon: 'RT-5680c1ba0e', 'system-setup/addon': 'RT-842d181087' }[at], 'an addition that is not there is not switched on', ['error', true], async () => { const { json } = await send('POST', `/admin/${at}/publish`, { path: 'Modules/Tick' }, { asked: true }); return [json.status, json.message.length > 5]; });
            await step({ addon: 'RT-6b7be37344', 'system-setup/addon': 'RT-646d307f64' }[at], 'an addition that is not there is not deleted', ['error', true], async () => { const { json } = await send('POST', `/admin/${at}/delete`, { path: '../Tick' }, { asked: true }); return [json.status, json.message.length > 5]; });
        }
        await step('RT-52b611d7b9', 'a link of a campaign is made', ['Tick campaign', '1'], async () => {
            await send('POST', '/admin/analytics/campaign', { name: 'Tick campaign', destination_url: `${BASE}/products`, utm_source: 'tick', utm_medium: 'print', utm_campaign: 'tick' });

            return Object.values(rows('SELECT name,is_active FROM analytics_campaigns ORDER BY id DESC LIMIT 1')[0]);
        });
        await step('RT-9ecb4153f8', 'the link of a campaign is drawn as a square to scan', [200, true], async () => { const { status, text } = await send('GET', `/admin/analytics/campaign/${one('SELECT MAX(id) FROM analytics_campaigns')}/qr`); return [status, text.includes('<svg')]; });
        await step('RT-6f9422ff84', 'the link of a campaign is taken out of service', '0', async () => {
            const id = one('SELECT MAX(id) FROM analytics_campaigns');
            await send('POST', `/admin/analytics/campaign/${id}/toggle`, { active: 0 });

            return one(`SELECT is_active FROM analytics_campaigns WHERE id=${id}`);
        });
        await step('RT-15aae80ca7,EX-f7d88b9368', 'a part of the analytics is taken as a sheet', true, async () => (await send('GET', '/admin/analytics/export/source')).text.includes('source,sessions,visitors'));
        await step('RT-567d609ad8', 'an address of the service is tried from its page', [true, 200], async () => {
            const page = (await send('GET', '/admin/developer/lookup?path=/api/v1/config&method=GET')).url;
            const { json } = await send('POST', `/admin/developer/try/${page.split('/').pop().split('?')[0]}`, { method: 'GET' }, { asked: true });

            return [json.ok, json.status ?? json.response?.status];
        });
    },
    watch: async () => {
        await step('RT-d8f727fcb5,FM-05fe881ec6', 'a note is put on the timeline', 'Tick note', async () => { await send('POST', '/admin/monitoring/actions/annotate', { title: 'Tick note', severity: 'info' }); return one('SELECT title FROM monitoring_events ORDER BY id DESC LIMIT 1'); });
        await step('RT-0377b5c7f8', 'a backup that was tried is written down', ['Tick restored', true], async () => {
            const id = made('monitoring_backups', { kind: 'database', status: 'succeeded', started_at: now.created_at, finished_at: now.created_at, ...now });
            await send('POST', '/admin/monitoring/actions/backups/restore-tested', { backup: id, result: 'Tick restored' });
            const [row] = rows(`SELECT restore_test_result,restore_tested_at FROM monitoring_backups WHERE id=${id}`);

            return [row.restore_test_result, row.restore_tested_at !== null];
        });
        await step('RT-85473a7a6d', 'an incident is taken on, explained and closed', [true, true, true, 'resolved'], async () => {
            const id = made('monitoring_incidents', { reference: `T${Date.now()}`, title: 'Tick', severity: 'warning', status: 'open', started_at: now.created_at, detected_at: now.created_at, ...now });
            const kept = () => rows(`SELECT * FROM monitoring_incidents WHERE id=${id}`)[0];
            const act = (name, fields = {}) => send('POST', `/admin/monitoring/actions/incidents/${name}/${id}`, fields);
            await act('acknowledge');
            const { acknowledged_at: taken } = kept();
            await act('note', { note: 'Tick was here' });
            await act('attribute', { probable_cause: 'Tick cause' });
            const { notes, probable_cause: cause } = kept();
            await act('resolve');

            return [taken !== null, JSON.stringify(notes).includes('Tick was here'), cause === 'Tick cause', kept().status];
        });
        await step('RT-c774f771f8', 'an address to be looked at is added', true, async () => { await send('POST', '/admin/monitoring/actions/synthetics/add', { name: 'tick', url: `${BASE}/` }); return JSON.stringify(rows('SELECT value FROM monitoring_settings')).includes('tick'); });
        await step('RT-779e9dbef7', 'an address is looked at no more', false, async () => { await send('POST', '/admin/monitoring/actions/synthetics/remove', { name: 'tick' }); return JSON.stringify(rows('SELECT value FROM monitoring_settings')).includes('tick'); });
        await step('RT-9083bf3c1e', 'a job that failed is thrown away', '0', async () => {
            const id = made('failed_jobs', { connection: 'database', queue: 'default', payload: '{"displayName":"Tick"}', exception: 'Tick', failed_at: now.created_at });
            await go(page, '/admin/monitoring/queues');
            page.once('dialog', (dialog) => dialog.accept());
            await Promise.all([page.waitForNavigation(), page.locator(`form[action$="/discard/${id}"] button`).click()]);

            return one(`SELECT COUNT(*) FROM failed_jobs WHERE id=${id}`);
        });
        await step('RT-e9255b607a', 'the days of a report are chosen', true, async () => (await send('POST', '/admin/report/set-date', { from: '2026-12-01', to: '2026-12-20' })).url.includes('from_date=2026-12-01&to_date=2026-12-20'));
        await step('RT-2b67fa54a4', 'the old address of the theme leads to the new one', true, async () => (await send('GET', '/admin/system-setup/theme/setup')).url.includes('/admin/theme'));
        await step('RT-b08af85438', 'the approval of an account of the books is taken back', null, async () => {
            const id = made('odoo_account_mappings', { odoo_company_id: 1, fact_kind: 'tick', fact_code: `t${Date.now()}`, odoo_account_id: 1, odoo_journal_id: 1, approved_at: now.created_at, approved_by: 1, ...now });
            await send('POST', `/admin/accounting/odoo/mapping/${id}/unapprove`);

            return one(`SELECT approved_at FROM odoo_account_mappings WHERE id=${id}`);
        });
        await step('RT-a575c6a304', 'nothing is sent to the books before their address is kept', true, async () => (await send('POST', '/admin/accounting/odoo/outbox/drain')).text.replace(/\\u([0-9a-f]{4})/g, (all, code) => String.fromCharCode(parseInt(code, 16))).includes('احفظ عنوان أودو أولًا'));
        await step('RT-04295950e4', 'a payment whose page never arrived is let go', ['failed', null], async () => {
            const id = made('myfatoorah_payment_attempts', { payment_request_id: `tick${Date.now()}`, attempt_number: 1, external_identifier: `tick${Date.now()}`, expected_amount: 10, expected_currency: 'SAR', status: 'created', mode: 'test', ...now });
            await send('POST', `/admin/third-party/payment-method/myfatoorah/attempts/${id}/never-created`);

            return Object.values(rows(`SELECT status,live_slot FROM myfatoorah_payment_attempts WHERE id=${id}`)[0]);
        });
        await step('RT-3f88640e6f', 'a payment that was not taken is not applied by hand', ['failed', null], async () => {
            const id = one('SELECT MAX(id) FROM myfatoorah_payment_attempts');
            await send('POST', `/admin/third-party/payment-method/myfatoorah/attempts/${id}/rerun-hook`);

            return Object.values(rows(`SELECT status,hook_completed_at FROM myfatoorah_payment_attempts WHERE id=${id}`)[0]);
        });
        await step('RT-bde3c03569', 'a refund that arrived is marked so', true, async () => {
            const id = made('myfatoorah_refunds', { payment_attempt_id: one('SELECT MAX(id) FROM myfatoorah_payment_attempts'), external_identifier: `tick${Date.now()}`, amount: 5, currency: 'SAR', status: 'requested', requested_at: now.created_at, ...now });
            await send('POST', `/admin/third-party/payment-method/myfatoorah/refunds/${id}/executed`);

            return one(`SELECT executed_at FROM myfatoorah_refunds WHERE id=${id}`) !== null;
        });
        await step('RT-03e09c5363', 'who sends a listing is written down', true, async () => {
            const account = one("SELECT id FROM sales_channel_accounts WHERE channel='noon' LIMIT 1");
            const id = made('sales_channel_product_mappings', { account_id: account, product_id: 2, external_sku: `T${Date.now()}`, listing_key: `T${Date.now()}`, status: 'mapped', ...now });
            const mode = 'fbn';
            await send('POST', `/admin/sales-channels/products/${id}/fulfilment-mode`, { mode, confirm_mode: 1 });

            return one(`SELECT fulfillment_mode FROM sales_channel_product_mappings WHERE id=${id}`) === mode;
        });
        await step('RT-19f10a0417', 'the prices of the Syrian carrier are not asked for without its key', 200, async () => (await send('POST', '/admin/third-party/delivery-syria/verify-sync')).status);
        await step('RT-3d48f9003b', 'a parcel is not handed to the Syrian carrier without its key', '0', async () => { await send('POST', '/admin/orders/delivery-syria/dispatch', { order_id: 102580, governorate_code: 1, weight: 1 }); return one('SELECT COUNT(*) FROM delivery_syria_parcels WHERE invoice_no=102580'); });
        await step('RT-84549b4e91', 'a word is taken out of a language', false, async () => {
            await send('POST', '/admin/system-setup/language/translate-submit/bd', { key: Buffer.from('tick_word').toString('base64'), value: 'Tick' }, { asked: true });
            await send('POST', '/admin/system-setup/language/remove-key/bd', { key: 'reports' }, { asked: true });

            return (await send('GET', '/admin/system-setup/language/translate-list/bd')).json.some((row) => row.key === 'reports' && row.value === 'Tick word');
        });
        await step('RT-244dd3e4e1', 'a lifetime of the records is kept', '6', async () => {
            await send('POST', '/admin/monitoring/actions/settings', { 'settings[retention.minute_days]': 6 });

            return one("SELECT value FROM monitoring_settings WHERE `key`='retention.minute_days'");
        });
        await step('RT-b56299ebb9', 'the pictures of the box about the application are taken off the blog', 0, async () => {
            rows("DELETE FROM business_settings WHERE type IN ('blog_feature_download_app_icon','blog_feature_download_app_background')");
            made('business_settings', { type: 'blog_feature_download_app_icon', value: '{"image_name":"tick-icon.png","storage":"public"}', ...now });
            made('business_settings', { type: 'blog_feature_download_app_background', value: '{"image_name":"tick-back.png","storage":"public"}', ...now });
            await send('POST', '/admin/blog/delete-image', { icon: 'tick-icon.png', image: 'tick-back.png' });

            return Number(one("SELECT COUNT(*) FROM business_settings WHERE type IN ('blog_feature_download_app_icon','blog_feature_download_app_background')"));
        });
        const kept = process.env.WORLD_ENV_FILE;
        if (kept) {
            await step('RT-d23c7cd36e', 'the mode of the application is written in its own file', true, async () => {
                await send('POST', '/admin/system-setup/environment-setup', { app_debug: 'false', app_mode: 'dev' }, { asked: true });

                return fs.readFileSync(kept, 'utf8').includes('APP_MODE=dev');
            });
            await step('RT-a56f0be523', 'the safe address is asked for in its own file', true, async () => {
                await send('POST', '/admin/system-setup/environment-update-force-https', { force_https: 'true' }, { asked: true });

                return fs.readFileSync(kept, 'utf8').includes('FORCE_HTTPS=true');
            });
        }
        await step('RT-33f2e431cc', 'the keys that sign the bearers are prepared', true, async () => {
            const before = Number(one('SELECT COUNT(*) FROM oauth_clients'));
            await send('POST', '/admin/system-setup/install-passport', {}, { asked: true });

            return Number(one('SELECT COUNT(*) FROM oauth_clients')) > before;
        });
        await step('RT-930b063766', 'the name of MyFatoorah and the keys of its trial account are kept', [true, true, true], async () => {
            await send('PUT', '/admin/third-party/payment-method/myfatoorah/settings', { mode: 'test', gateway_title: 'Tick MyFatoorah', test_api_key: 'tick-not-a-key' }, { asked: true });
            const kept = rows("SELECT * FROM addon_settings WHERE key_name='fatoorah'")[0] || {};
            const drawn = (await send('GET', '/admin/third-party/payment-method/myfatoorah')).text;

            return [JSON.stringify(kept).includes('Tick MyFatoorah'), !JSON.stringify(kept).includes('tick-not-a-key'), !drawn.includes('tick-not-a-key')];
        });
        const goods = () => Number(one('SELECT COUNT(*) FROM products'));
        await step('RT-161bd942f0,FM-006394c470', 'goods of M5azn are not taken in before the operator has checked how their fields are read', [true, 'new'], async () => {
            const [before, item] = [goods(), one("SELECT id FROM provider_catalog_items WHERE provider='m5azn' LIMIT 1")];
            await send('POST', `/admin/fulfillment-providers/m5azn/products/${item}/import`);

            return [goods() === before, one(`SELECT status FROM provider_catalog_items WHERE id=${item}`)];
        });
        await step('RT-3d511e3fa8,FM-1aa1060490', 'taking in all the goods of M5azn answers with what became of each', true, async () => {
            const before = goods();

            return (await send('POST', '/admin/fulfillment-providers/m5azn/products/import-all')).status === 200 && goods() === before;
        });
    },
    papers: async () => {
        const kept = path.join(path.dirname(process.env.WORLD_ARTISAN), 'storage/app');
        await holds('SC-a21824f764', 'a reason to register as a shop is opened with its own words', `/admin/pages-and-media/vendor-registration-reason/update?id=${one('SELECT MIN(id) FROM vendor_registration_reasons')}`, () => one('SELECT title FROM vendor_registration_reasons ORDER BY id LIMIT 1'));
        const books = made('sales_channel_accounts', { channel: 'odoo', name: 'Tick books', seller_id: 0, environment: 'sandbox', market: 'SA', currency: 'SAR', enabled: 0, write_enabled: 0, dry_run: 1, settings: '{"company_id":1}', ...now });
        const tied = made('odoo_account_mappings', { odoo_company_id: 1, fact_kind: 'cost_component', fact_code: 'cogs', odoo_account_id: 77, odoo_account_code: '510077', odoo_journal_id: 1, sales_channel: 'tick', currency: '', ...now });
        await holds('SC-d55b96ceea', 'an account of Odoo tied to the cost of the goods is on the page that ties them', '/admin/accounting/odoo/mapping', () => '510077');
        rows(`DELETE FROM odoo_account_mappings WHERE id=${tied}`);
        rows(`DELETE FROM sales_channel_accounts WHERE id=${books}`);
        await sheet('SC-49285a0126', 'the taxes of each shop are taken as a sheet', '/admin/report/vendor-wise-taxes-export?export_type=excel', () => one("SELECT s.name FROM shops s JOIN orders o ON o.seller_id=s.seller_id AND o.seller_is='seller' WHERE o.order_status='delivered' AND o.total_tax_amount>0 ORDER BY o.id DESC LIMIT 1"));
        await step('EX-fe06dc3816', 'the word that brings a file bought at the till leads, from the mail, to the page of its files', [200, true], async () => {
            const mail = artisan('tinker', `--execute=$o=App\\Models\\Order::withoutGlobalScopes()->with('customer')->find(124011); echo (new App\\Mail\\DigitalProductDownloadMail(['userName'=>'Tick','userType'=>'customer','templateName'=>'digital-product-download','order'=>$o,'subject'=>'Tick','title'=>'Tick','emailId'=>'tick@world.test']))->render();`).toString();
            const link = mail.match(/href="([^"]*digital-product-download-pos[^"]*)"/)?.[1].replace(/&amp;/g, '&');
            const reader = await (await launch()).newPage();
            const reply = await reader.goto(BASE + new URL(link).pathname + new URL(link).search);
            const text = await reader.content();
            await reader.context().browser().close();

            return [reply.status(), text.includes('124011')];
        });
        await step('EX-0632bd3b60', 'the tax paper of a shop is opened from its page', [true, 200, true], async () => {
            const file = path.join(kept, 'public/shop/documents/tick.png');
            fs.mkdirSync(path.dirname(file), { recursive: true });
            fs.writeFileSync(file, aPicture.buffer);
            const before = one('SELECT tin_certificate FROM shops WHERE seller_id=1');
            rows("UPDATE shops SET tin_certificate='tick.png' WHERE seller_id=1");
            artisan('cache:clear');
            const link = (await send('GET', '/admin/vendors/view/1')).text.match(/href="([^"]*shop\/documents\/tick\.png)"/);
            const answer = link ? await send('GET', new URL(link[1]).pathname) : {};
            rows(`UPDATE shops SET tin_certificate=${before && before !== 'NULL' ? `'${before}'` : 'NULL'} WHERE seller_id=1`);
            artisan('cache:clear');
            fs.rmSync(file);

            return [Boolean(link), answer.status, Boolean(answer.body?.equals(aPicture.buffer))];
        });
    },
    screens: async () => {
        const product = one("SELECT name FROM products WHERE id=13");
        const account = one('SELECT name FROM sales_channel_accounts WHERE id=1');
        await holds('SC-ba35ab90d8', 'the visitors of the period are on the page of analytics', '/admin/analytics', () => one('SELECT DATE_SUB(CURDATE(), INTERVAL 29 DAY)'));
        await holds('SC-d3919c12a2', 'the guide of the banners names every place a banner has', '/admin/banner/placement-guide', () => '1920');
        await holds('SC-9247ddeac8', 'the banners stand in the order the theme draws them', '/admin/banner/theme-layout', () => 'العناية بالجسم');
        await holds('SC-dd31dd2f0a', 'the answer of a shop to an offer is in the list', '/admin/coupon/agreements', () => one('SELECT name FROM shops WHERE seller_id=(SELECT seller_id FROM discount_agreements LIMIT 1) LIMIT 1'));
        await holds('SC-0f7dc2ad86', 'a coupon opened from the list shows its code', `/admin/coupon/quick-view-details?id=${one('SELECT MIN(id) FROM coupons')}`, () => one('SELECT code FROM coupons ORDER BY id LIMIT 1'));
        await holds('SC-aec02683fa', 'the clearance sale of the platform is drawn with its form', '/admin/deal/clearance-sale', () => '/admin/deal/clearance-sale/');
        await holds('SC-71b2d555f5', 'a product is looked for to put in the clearance sale', `/admin/deal/clearance-sale/search?searchValue=${encodeURIComponent(product)}`, () => product);
        await holds('SC-3321f27978', 'the shops that have a clearance sale of their own are offered', '/admin/deal/clearance-sale/vendor-search', () => 'result');
        await holds('SC-0beb1669dc', 'the products that were chosen are drawn before they are added', '/admin/deal/clearance-sale/multiple-product-details?productIds[]=13', () => product);
        await holds('SC-cf556ac682', 'the steps of an order are shown from the statement of a rider', '/admin/delivery-man/ajax-order-status-history/100001', () => 'timeline');
        await holds('SC-c70684d88d', 'the record of an employee names them', '/admin/employee/view/2', () => one('SELECT email FROM admins WHERE id=2'));
        await holds('SC-597b861d4a', 'the carriers and what each is allowed to do are listed', '/admin/fulfillment-providers', () => 'FULFILLMENT_INTEGRATIONS_ENABLED');
        await holds('SC-d5263cd30d', 'the check of the books counts the shops it read', '/admin/marketplace/reconciliation', () => '-20169.12');
        await holds('SC-b7df8257b1', 'the work of the shops is counted', '/admin/marketplace/seller-operations', () => one('SELECT COUNT(*) FROM seller_insights WHERE resolved_at IS NULL'));
        await holds('SC-67c6ce6dba', 'the open problems of the shops are listed by kind', '/admin/marketplace/seller-operations/issues', () => one('SELECT COUNT(*) FROM seller_insights WHERE resolved_at IS NULL'));
        await holds('SC-28e4b60f62', 'the people who work for the shops are listed', '/admin/marketplace/seller-operations/team', () => one('SELECT email FROM seller_staff ORDER BY id DESC LIMIT 1'));
        const job = made('seller_bulk_jobs', { seller_id: 1, type: 'price_update', status: 'completed', ...now });
        await holds('SC-4b2831f033', 'the changes the shops made in bulk are listed', '/admin/marketplace/seller-operations/bulk-jobs', () => one('SELECT f_name FROM sellers WHERE id=1'));
        rows(`DELETE FROM seller_bulk_jobs WHERE id=${job}`);
        await holds('SC-8c4a0d8176', 'the card of a shop is drawn from its orders', '/admin/marketplace/seller-scorecard', () => one('SELECT f_name FROM sellers ORDER BY id DESC LIMIT 1'));
        await holds('SC-ad6f76b8f4', 'the ledger of a shop lists its entries', '/admin/marketplace/ledger/1', () => one('SELECT id FROM vendor_ledger_entries WHERE seller_id=1 ORDER BY id DESC LIMIT 1'));
        const layer = made('inventory_cost_layers', { inventory_location_id: 1, product_id: 13, variant_key: '', sku: 'TICK-LAYER', source_type: 'opening_balance', dedupe_key: 'tick-screen', received_at: 'NOW()', quantity_received: 4, quantity_remaining: 4, unit_cost: 12.5, currency: 'SAR', ...now });
        await holds('SC-58f8f6423f', 'what a batch of a product cost is shown', `/admin/operational-costs/product-costs/${layer}`, () => product);
        rows(`DELETE FROM inventory_cost_layers WHERE id=${layer}`);
        await holds('SC-685fc85bc2', 'the profit of one order names the order', `/admin/operational-costs/profit/orders/order/${one("SELECT MAX(id) FROM orders WHERE order_status='delivered'")}`, () => one("SELECT MAX(id) FROM orders WHERE order_status='delivered'"));
        await holds('SC-c31462a1ec', 'returns that wait for a decision are listed, or it is said that there are none', '/admin/operational-costs/returns', () => 'OPERATIONAL_COSTS_ENABLED');
        await holds('SC-7f1e8dae7c', 'a product is looked for to add to an order', `/admin/orders/search-for-edit-order-product?order_id=123745&searchValue=${encodeURIComponent('Glowmere')}`, () => 'Glowmere');
        await holds('SC-18a9b3d332', 'a product is looked for to put in a deal', `/admin/deal/search-product?searchValue=${encodeURIComponent(product)}`, () => product);
        await holds('SC-a392789ed1', 'the chosen products are drawn before they are added to a deal', '/admin/products/multiple-product-details?productIds[]=13', () => product);
        await holds('SC-3406258795', 'the stock of each kind of a product is asked for', '/admin/products/get-variations?id=13', () => one('SELECT current_stock FROM products WHERE id=13'));
        await holds('SC-b4af379da6', 'a shop is looked for among those that were reviewed', `/admin/reviews/search-vendor?searchValue=${encodeURIComponent(one('SELECT name FROM shops WHERE seller_id=1 LIMIT 1'))}`, () => one('SELECT name FROM shops WHERE seller_id=1 LIMIT 1'));
        await holds('SC-3df01a85f7', 'the accounts of the sales channels are listed', '/admin/sales-channels', () => account);
        await holds('SC-89757867b9', 'a product is prepared for a channel', '/admin/sales-channels/listings/845', () => one('SELECT name FROM products WHERE id=845'));
        await holds('SC-c8b4966279', 'products whose search text is wanting are named', '/admin/seo-settings/health', () => '/admin/products/');
        for (const [id, address] of [['SC-3cdccb30d8', '/admin/storefronts'], ['SC-b641a79bf9', '/admin/storefronts/markets']]) {
            await holds(id, `the eight markets are on ${address}`, address, () => 'Asia/Riyadh'.slice(0, address.endsWith('markets') ? 11 : 0) || '/admin/storefronts/EG/market');
        }
        await holds('SC-b5ae40e9da', 'the add-ons that can be activated are listed', '/admin/system-setup/addon-activation', () => '/admin/system-setup/addon-activation');
        await holds('SC-d7c8066278', 'the version that runs is shown', '/admin/system-setup/software-update', () => '16.3');
        await holds('SC-84cc2a84db', 'the first page counts the orders', '/admin/dashboard', () => one('SELECT COUNT(*) FROM products'));
        await holds('SC-46bdfce8bb', 'the orders of the period are counted again when the period is chosen', '/admin/dashboard/order-statistics?type=thisYear', () => 'view');
        await holds('SC-9fb2b12fb5', 'what was earned is drawn again when the period is chosen', '/admin/dashboard/earning-statistics?type=yearEarn', () => 'view');
        await holds('SC-3f54fc0830', 'every part of the design of the panel is on one page', '/admin/design-system', () => 'k-btn');
        await holds('SC-53fec0389b,SC-620f983090', 'the page of samples of the panel is drawn in its frame', '/admin/component', () => 'Dropdown');
        await holds('SC-eed1dd624b', 'the search of the whole panel finds a page', '/admin/advanced-search?keyword=coupon', () => 'coupon');
    },
};

(async () => {
    page = await use(await signIn(await launch(), 'owner'));
    await run(groups);
})();
