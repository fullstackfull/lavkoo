// The addresses of the seller app that no walk of the app asks: every write is read back from the database, every list is put beside the rows it is made of. The shop is granted
// every market while the walk lasts, since what binds the whole shop is refused to a shop of some markets; what it was granted before is put back at the end.
//
//   w js a7-the-rest-of-the-apps.js [--only=claims,keys] [--record]
const { BASE, rows, judge } = require('./lib');
const { seller, signInToTheApp } = require('./panels');
const { picture } = require('./pictures');

const API = '/api/v3/seller';
const V2 = '/api/v2/seller';
const CENTER = '/seller-center';
const ONLY = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults, count } = judge('a7-the-rest-of-the-apps', { market: 'SA', device: 'the seller app by its API' });

const one = (question) => rows(question)[0];
const ids = (list) => (list ?? []).map(({ id }) => Number(id)).sort((a, b) => a - b);
const of = (table, where) => rows(`select id from ${table} where ${where} order by id`).map(({ id }) => Number(id));
const form = (fields, file = 'image', name = 'picture.png', type = 'image/png') => {
    const body = new FormData();
    Object.entries(fields).forEach(([key, value]) => body.append(key, value));
    if (file) body.append(file, new Blob([picture()], { type }), name);

    return body;
};
const stamp = Date.now().toString().slice(-7);

(async () => {
    const email = 'seller1.sa@world.test';
    const shop = one(`select id from sellers where email = '${email}'`).id;
    const { token } = await signInToTheApp(email);
    const app = (method, address, body) => seller({ token, market: 'SA' }, method, address, body);
    const old = async (method, address, body) => {
        const isForm = body instanceof FormData;
        const answer = await fetch(`${BASE}${V2}${address}`, { method, body: isForm ? body : body && JSON.stringify(body), headers: { Accept: 'application/json', Authorization: `Bearer ${token}`, ...(isForm ? {} : { 'Content-Type': 'application/json' }) } });
        const text = await answer.text();
        try { return { status: answer.status, said: JSON.parse(text) }; } catch { return { status: answer.status, said: text.slice(0, 300) }; }
    };
    const at = (method, address) => [method, `${API}${address}`];
    const mine = `user_id = ${shop} and added_by = 'seller'`;
    const product = one(`select id, current_stock from products where ${mine} and storefront_country = 'SA' and current_stock between 21 and 900 and variation = '[]' order by id limit 1`);

    const parts = {
        lists: async () => {
            for (const address of ['/brands', '/categories', '/pos/get-categories']) {
                const table = address === '/brands' ? ['brands', 'status = 1'] : ['categories', 'parent_id = 0'];
                check(`${address}: exactly the rows of the shop's shelves`, [at('GET', address)], of(...table), ids((await app('GET', address)).said));
            }
            for (const [door, answer] of [[at('GET', '/seller-delivery-man'), await app('GET', '/seller-delivery-man')], [['GET', `${V2}/seller-delivery-man`], await old('GET', '/seller-delivery-man')]]) {
                check(`${door[1]}: the riders of the shop`, [door], of('delivery_men', `seller_id = ${shop} and is_active = 1`), ids(answer.said));
            }
            const months = (column) => rows(`select month(created_at) m, sum(${column}) s from order_transactions where seller_id = ${shop} and seller_is = 'seller' and status = 'disburse' and year(created_at) = year(now()) group by 1`);
            for (const [address, column] of [['/monthly-earning', 'seller_amount'], ['/monthly-commission-given', 'admin_commission']]) {
                const wanted = Array.from({ length: 12 }, (_, at) => Number(months(column).find(({ m }) => Number(m) === at + 1)?.s ?? 0));
                for (const [door, answer] of [[at('GET', address), await app('GET', address)], [['GET', `${V2}${address}`], await old('GET', address)]]) {
                    check(`${door[1]}: each month is the sum of the shop's entries`, [door], wanted, String(answer.said).split(',').slice(0, 12).map(Number));
                }
            }
            const popular = await app('GET', '/products/most-popular-product?limit=50&offset=1');
            check('/products/most-popular-product: only products of the shop, each with a review', [at('GET', '/products/most-popular-product')], true, popular.said.products.length > 0 && popular.said.products.every(({ id }) => Number(one(`select count(*) c from products where id = ${id} and ${mine}`).c) === 1 && Number(one(`select count(*) c from reviews where product_id = ${id}`).c) > 0));
            check('/product/generate-limit-check: what is left to the shop', [at('GET', '/product/generate-limit-check')], [200, true], await app('GET', '/product/generate-limit-check').then(({ status, said }) => [status, said.success]));
            const tower = (await app('GET', `${CENTER}/control-tower`)).said;
            check('the control tower counts the open insights', [at('GET', `${CENTER}/control-tower`)], Number(one(`select count(*) c from seller_insights where seller_id = ${shop} and status in ('detected','open','acknowledged','in_progress','waiting') and (expires_at is null or expires_at > now())`).c), tower.counts.total);
        },
        riders: async () => {
            const fields = { f_name: 'Rider', l_name: stamp, email: `rider${stamp}@world.test`, phone: `55${stamp}`, country_code: '+966', password: `Rider#${stamp}a`, confirm_password: `Rider#${stamp}a`, identity_number: stamp, identity_type: 'passport', address: 'Invented street' };
            const rider = () => one(`select * from delivery_men where email = '${fields.email}'`);
            const added = await app('POST', '/delivery-man/store', form(fields));
            check('a rider of the shop is added', [at('POST', '/delivery-man/store')], [200, String(shop), fields.phone], [added.status, rider()?.seller_id, rider()?.phone]);
            const changed = await app('PUT', `/delivery-man/update/${rider().id}`, { f_name: 'Renamed', l_name: stamp, email: fields.email, phone: fields.phone, country_code: '+966', identity_number: stamp, identity_type: 'passport', address: 'Another street' });
            check('the rider is renamed and keeps the password', [at('PUT', `/delivery-man/update/${rider().id}`)], [200, 'Renamed', 'Another street'], [changed.status, rider().f_name, rider().address]);
            await app('POST', '/delivery-man/status-update', { id: rider().id, status: 0 });
            check('the rider is stopped', [at('POST', '/delivery-man/status-update')], '0', rider().is_active);
            rows(`insert into chattings (seller_id, delivery_man_id, message, sent_by_delivery_man, seen_by_seller, created_at, updated_at) values (${shop}, ${rider().id}, 'On my way', 1, 0, now(), now())`);
            await app('POST', '/messages/seen/delivery-man', { id: rider().id });
            check('the message of the rider is seen', [at('POST', '/messages/seen/delivery-man')], '1', one(`select seen_by_seller from chattings where delivery_man_id = ${rider().id}`).seen_by_seller);
            await app('GET', `/delivery-man/delete/${rider().id}`);
            check('the rider is removed', [at('GET', '/delivery-man/delete/1')], 0, of('delivery_men', `email = '${fields.email}'`).length);

            const contact = () => one(`select * from emergency_contacts where user_id = ${shop} order by id desc limit 1`);
            await app('POST', '/delivery-man/emergency-contact/store', { name: `Desk ${stamp}`, phone: `50${stamp}`, country_code: '+966' });
            check('a contact for emergencies is added', [at('POST', '/delivery-man/emergency-contact/store')], `Desk ${stamp}`, contact()?.name);
            const { id } = contact();
            await app('PUT', '/delivery-man/emergency-contact/update', { id, name: `Night ${stamp}`, phone: `51${stamp}`, country_code: '+966' });
            check('the contact is changed', [at('PUT', '/delivery-man/emergency-contact/update')], [`Night ${stamp}`, `51${stamp}`], [contact().name, contact().phone]);
            await app('PUT', '/delivery-man/emergency-contact/status-update', { id, status: 0 });
            check('the contact is switched off', [at('PUT', '/delivery-man/emergency-contact/status-update')], '0', contact().status);
            await app('DELETE', '/delivery-man/emergency-contact/delete', { id });
            check('the contact is removed', [at('DELETE', '/delivery-man/emergency-contact/delete')], [], of('emergency_contacts', `id = ${id}`));
        },
        shop: async () => {
            const closed = () => one(`select temporary_close from shops where seller_id = ${shop}`).temporary_close;
            await app('PUT', '/temporary-close', { status: 1 });
            const first = closed();
            await app('PUT', '/temporary-close', { status: 0 });
            check('the shop is closed for a while and opened again', [at('PUT', '/temporary-close')], ['1', '0'], [first, closed()]);
            await app('POST', '/update-setup-guide-app', { key: 'order_setup', value: 1 });
            check('a step of the setup guide is ticked, the others stay', [at('POST', '/update-setup-guide-app')], [1, 1], ((guide) => [guide.order_setup, guide.add_new_product])(JSON.parse(one(`select setup_guide_app from shops where seller_id = ${shop}`).setup_guide_app)));

            const setup = () => one(`select * from stock_clearance_setups where user_id = ${shop} and setup_by = 'vendor'`);
            await app('POST', '/clearance-sale/config-data-update', { discount_type: 'flat', discount_amount: 7, clearance_sale_duration: '01/01/2027 12:00:00 AM - 02/01/2027 11:59:59 PM', offer_active_time: 'always' });
            check('the clearance of the shop is set', [at('POST', '/clearance-sale/config-data-update')], ['flat', 7, '2027-01-01'], [setup()?.discount_type, Number(setup()?.discount_amount), setup()?.duration_start_date?.slice(0, 10)]);
            await app('POST', '/clearance-sale/config-status-update', { status: 1 });
            check('the clearance is switched on', [at('POST', '/clearance-sale/config-status-update')], '1', setup().is_active);
            const said = (await app('GET', '/clearance-sale/config-data')).said;
            check('the app reads the clearance it saved', [at('GET', '/clearance-sale/config-data')], [Number(setup().id), 'flat', 7], [said.id, said.discount_type, Number(said.discount_amount)]);
            await app('POST', '/clearance-sale/config-status-update', { status: 0 });

            await app('PUT', `${CENTER}/finance/pricing-policy`, { min_margin_percent: 12.5, min_price: 3, enforce: true });
            const policy = one(`select * from seller_pricing_policies where seller_id = ${shop}`);
            check('the floor of the prices is saved', [at('PUT', `${CENTER}/finance/pricing-policy`)], [12.5, 3, '1'], [Number(policy?.min_margin_percent), Number(policy?.min_price), policy?.enforce]);
            await app('PUT', `${CENTER}/finance/pricing-policy`, { enforce: false });

            const until = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
            await app('PUT', '/platform-offers/standing-agreement', { shop_percent_up_to: 40, discount_percent_up_to: 20, until });
            const agreed = (await app('GET', '/platform-offers')).said.agreed_beforehand;
            const ended = await app('DELETE', '/platform-offers/standing-agreement');
            check('what was agreed beforehand is ended', [at('DELETE', '/platform-offers/standing-agreement')], [40, 200, null], [Number(agreed?.shop_percent_up_to), ended.status, ended.said.agreed_beforehand ?? null]);
        },
        claims: async () => {
            const claim = async () => (await app('POST', `${CENTER}/brand-claims`, { brand_id: brand, claim_type: 'authorized_reseller', statement: `We sell it ${stamp}` }));
            const brand = one(`select id from brands where id not in (select brand_id from brand_claims where seller_id = ${shop}) order by id limit 1`).id;
            const made = await claim();
            const row = () => one(`select * from brand_claims where seller_id = ${shop} and brand_id = ${brand} order by id desc limit 1`);
            check('a claim over a brand is written as a draft', [at('POST', `${CENTER}/brand-claims`)], [201, 'draft', `We sell it ${stamp}`], [made.status, row()?.status, row()?.statement]);
            const { id } = row();
            const papers = () => rows(`select * from brand_claim_documents where brand_claim_id = ${id} order by id`);
            const paper = () => app('POST', `${CENTER}/brand-claims/${id}/documents`, form({ document_type: 'invoice', reference: stamp }, 'file'));
            await paper();
            await paper();
            check('two papers are joined to the claim', [at('POST', `${CENTER}/brand-claims/1/documents`)], [2, 'invoice'], [papers().length, papers()[0]?.document_type]);
            const read = await app('GET', `${CENTER}/brand-claims/${id}/documents/${papers()[0].id}`);
            check('the shop reads its paper back', [at('GET', `${CENTER}/brand-claims/1/documents/1`)], [200, true], [read.status, /image|octet/.test(read.type)]);
            await app('DELETE', `${CENTER}/brand-claims/${id}/documents/${papers()[0].id}`);
            check('one paper is taken away, the other stays', [at('DELETE', `${CENTER}/brand-claims/1/documents/1`)], 1, papers().length);
            await app('POST', `${CENTER}/brand-claims/${id}/submit`);
            check('the claim is sent for review', [at('POST', `${CENTER}/brand-claims/1/submit`)], 'submitted', row().status);
            await app('POST', `${CENTER}/brand-claims/${id}/withdraw`);
            check('the claim is taken back', [at('POST', `${CENTER}/brand-claims/1/withdraw`)], true, row().status !== 'submitted');
            rows(`delete from brand_claim_documents where brand_claim_id = ${id}`);
            rows(`delete from brand_claims where id = ${id}`);
        },
        keys: async () => {
            const made = await app('POST', `${CENTER}/integrations/keys`, { name: `Till ${stamp}`, scopes: ['products.manage'] });
            const withTheKey = () => seller({ token: made.said.key, market: 'SA' }, 'GET', '/products/list?limit=1&offset=1');
            const key = () => one(`select * from seller_api_keys where id = ${made.said.id}`);
            check('a key is issued and is kept unreadable', [at('POST', `${CENTER}/integrations/keys`)], [201, true, false], [made.status, /^sk_seller_/.test(made.said.key), JSON.stringify(key()).includes(made.said.key)]);
            const before = (await withTheKey()).status;
            await app('DELETE', `${CENTER}/integrations/keys/${made.said.id}`);
            check('the key opens the door until it is revoked', [at('DELETE', `${CENTER}/integrations/keys/1`)], [200, 401], [before, (await withTheKey()).status]);

            const hook = (address) => ({ name: `Hook ${stamp}`, url: address, events: ['order.placed'] });
            const refused = await app('POST', `${CENTER}/integrations/webhooks`, hook('https://127.0.0.1/x'));
            const added = await app('POST', `${CENTER}/integrations/webhooks`, hook('https://example.com/a'));
            check('a webhook goes to a public address only', [at('POST', `${CENTER}/integrations/webhooks`)], [true, 201], [refused.status >= 400, added.status]);
            const id = added.said.webhook?.id;
            const row = () => one(`select * from seller_webhooks where id = ${id}`);
            await app('PUT', `${CENTER}/integrations/webhooks/${id}`, { ...hook('https://example.com/b'), events: ['product.stock_low'] });
            check('the webhook is pointed elsewhere', [at('PUT', `${CENTER}/integrations/webhooks/1`)], ['https://example.com/b', '["product.stock_low"]'], [row().url, row().events]);
            await app('PUT', `${CENTER}/integrations/webhooks/${id}/status`, { status: 'paused' });
            const paused = row().status;
            await app('PUT', `${CENTER}/integrations/webhooks/${id}/status`, { status: 'active' });
            check('the webhook is paused and woken', [at('PUT', `${CENTER}/integrations/webhooks/1/status`)], ['paused', 'active'], [paused, row().status]);
            const tried = await app('POST', `${CENTER}/integrations/webhooks/${id}/test`, { event: 'order.placed' });
            check('a trial is written among the deliveries', [at('POST', `${CENTER}/integrations/webhooks/1/test`)], [true, 1], [tried.status < 300, Number(one(`select count(*) c from seller_webhook_deliveries where webhook_id = ${id}`).c)]);
            const list = async (address, key) => ids((await app('GET', address)).said[key]);
            check('the deliveries the shop reads are its own', [at('GET', `${CENTER}/integrations/deliveries`)], of('seller_webhook_deliveries', `seller_id = ${shop}`), await list(`${CENTER}/integrations/deliveries?limit=100`, 'deliveries'));
            check('the webhooks the shop reads are its own', [at('GET', `${CENTER}/integrations/webhooks`)], of('seller_webhooks', `seller_id = ${shop}`), await list(`${CENTER}/integrations/webhooks`, 'webhooks'));
            const events = (await app('GET', `${CENTER}/integrations/events`)).said.events;
            check('every event that is offered can be subscribed to', [at('GET', `${CENTER}/integrations/events`)], events, await app('PUT', `${CENTER}/integrations/webhooks/${id}`, { ...hook('https://example.com/b'), events }).then(() => JSON.parse(row().events)));
            await app('DELETE', `${CENTER}/integrations/webhooks/${id}`);
            check('the webhook is removed', [at('DELETE', `${CENTER}/integrations/webhooks/1`)], 0, of('seller_webhooks', `id = ${id}`).length);
        },
        rules: async () => {
            const price = () => one(`select discount, discount_type from products where id = ${product.id}`);
            const start = price();
            const rule = { name: `Clear ${stamp}`, trigger: 'low_stock', trigger_settings: { threshold: 1000 }, action: 'set_discount', action_settings: { discount_type: 'percent', discount_value: 4, min_price_after_discount: 1 }, scope: { product_ids: [Number(product.id)] }, status: 'paused', max_actions_per_run: 5, cooldown_minutes: 60 };
            const { said } = await app('POST', `${CENTER}/automation/rules`, rule);
            const { id } = said.rule;
            check('one rule is read back as it was written', [at('GET', `${CENTER}/automation/rules/1`)], [rule.name, 'low_stock', 'paused'], await app('GET', `${CENTER}/automation/rules/${id}`).then(({ said: { rule: read } }) => [read.name, read.trigger, read.status]));
            await app('PUT', `${CENTER}/automation/rules/${id}`, { ...rule, name: `Shelf ${stamp}`, action_settings: { ...rule.action_settings, discount_value: 6 } });
            check('the rule is rewritten', [at('PUT', `${CENTER}/automation/rules/1`)], [`Shelf ${stamp}`, 6], ((row) => [row.name, Number(JSON.parse(row.action_settings).discount_value)])(one(`select * from seller_automation_rules where id = ${id}`)));
            await app('PUT', `${CENTER}/automation/rules/${id}/status`, { status: 'active' });
            check('the rule is switched on', [at('PUT', `${CENTER}/automation/rules/1/status`)], 'active', one(`select status from seller_automation_rules where id = ${id}`).status);
            await app('POST', `${CENTER}/automation/rules/${id}/run`);
            check('the rule run by hand lowers the price of the product it names', [at('POST', `${CENTER}/automation/rules/1/run`)], [6, 'percent'], [Number(price().discount), price().discount_type]);
            const { actions } = (await app('GET', `${CENTER}/automation/activity`)).said;
            check('what the rule did is told', [at('GET', `${CENTER}/automation/activity`)], of('seller_automation_actions', `seller_id = ${shop}`), ids(actions));
            await app('POST', `${CENTER}/automation/activity/${Math.max(...ids(actions))}/revert`);
            check('what the rule did is undone', [at('POST', `${CENTER}/automation/activity/1/revert`)], start, price());
            await app('DELETE', `${CENTER}/automation/rules/${id}`);
            check('the rule is removed', [at('DELETE', `${CENTER}/automation/rules/1`)], [], of('seller_automation_rules', `id = ${id}`));
        },
        insights: async () => {
            const [task] = rows(`select id from seller_insights where seller_id = ${shop} and type in ('ORDER_STUCK','ORDER_SLA') limit 1`);
            await app('PUT', `${CENTER}/control-tower/issues/${task.id}/status`, { status: 'in_progress' });
            check('the shop says it is working on an issue', [at('PUT', `${CENTER}/control-tower/issues/1/status`)], 'in_progress', one(`select status from seller_insights where id = ${task.id}`).status);
            const open = (await app('GET', `${CENTER}/action-center?limit=50`)).said.insights;
            const [may, mayNot] = [open.find(({ dismissible }) => dismissible), open.find(({ dismissible }) => !dismissible)];
            const refused = mayNot && await app('POST', `${CENTER}/action-center/${mayNot.id}/dismiss`);
            const done = may && await app('POST', `${CENTER}/action-center/${may.id}/dismiss`);
            check('a hint is put aside, a duty is not', [at('POST', `${CENTER}/action-center/1/dismiss`)], [404, 200, true], [refused?.status, done?.status, Boolean(may && one(`select dismissed_at from seller_insights where id = ${may.id}`).dismissed_at)]);
        },
        returns: async () => {
            const back = (status) => {
                rows(`insert into return_shipments (reference, seller_id, product_id, qty, reason, status, restock, source_country, created_at, updated_at) values ('A7-${stamp}-${status}', ${shop}, ${product.id}, 2, 'changed mind', 'authorized', 1, 'SA', now(), now())`);

                return one(`select id from return_shipments where reference = 'A7-${stamp}-${status}'`).id;
            };
            const row = (id) => one(`select * from return_shipments where id = ${id}`);
            const stock = () => Number(one(`select current_stock from products where id = ${product.id}`).current_stock);
            const [kept, refused] = [back('a'), back('b')];
            await app('POST', `${CENTER}/returns/${kept}/in-transit`, { carrier: 'Invented carrier', tracking_number: stamp });
            check('goods on their way back', [at('POST', `${CENTER}/returns/1/in-transit`)], ['in_transit', stamp], [row(kept).status, row(kept).tracking_number]);
            const before = stock();
            await app('POST', `${CENTER}/returns/${kept}/receive`, { restock: true });
            const after = stock();
            await app('POST', `${CENTER}/returns/${kept}/receive`, { restock: true });
            check('goods received go back on the shelf once', [at('POST', `${CENTER}/returns/1/receive`)], [2, 2], [after - before, stock() - before]);
            await app('POST', `${CENTER}/returns/${refused}/reject`, { reason: 'Opened box' });
            check('a return is refused with its reason, the shelf stays', [at('POST', `${CENTER}/returns/1/reject`)], ['rejected', 2], [row(refused).status, stock() - before]);
        },
        stock: async () => {
            const row = (id) => one(`select current_stock from products where id = ${id}`).current_stock;
            const job = await app('POST', `${CENTER}/bulk-jobs/stock`, { product_ids: [Number(product.id)], mode: 'set', value: 77 });
            const jobId = job.said.job?.id ?? job.said.id ?? one('select max(id) id from seller_bulk_jobs').id;
            for (let wait = 0; wait < 20 && row(product.id) !== '77'; wait++) await new Promise((done) => setTimeout(done, 1500));
            check('the stock of many products is set at once', [at('POST', `${CENTER}/bulk-jobs/stock`)], [202, '77'], [job.status, row(product.id)]);
            const read = await app('GET', `${CENTER}/bulk-jobs/${jobId}/failures`);
            check('the job tells what it could not do: nothing', [at('GET', `${CENTER}/bulk-jobs/1/failures`)], [200, Number(one(`select failed from seller_bulk_jobs where id = ${jobId}`)?.failed ?? 0)], [read.status, (read.said.failures ?? []).length]);
            await app('POST', '/products/restock-request-stock-update', { product_id: product.id, current_stock: 81 });
            check('the shelf is filled from the list of who waits', [at('POST', '/products/restock-request-stock-update')], '81', row(product.id));

            const several = one(`select id, images from products where ${mine} and storefront_country = 'SA' and json_length(images) > 2 and (colors is null or colors = '[]') order by id desc limit 1`);
            const pictures = () => JSON.parse(one(`select images from products where id = ${several.id}`).images).map(({ image_name: name }) => name);
            const [gone, ...left] = pictures();
            await app('GET', `/products/delete-image?id=${several.id}&name=${gone}`);
            check('one picture of a product is taken away', [at('GET', '/products/delete-image')], left, pictures());
            rows(`update products set images = '${several.images}' where id = ${several.id}`);
            rows(`update products set preview_file = 'a7-${stamp}.pdf' where id = ${several.id}`);
            await app('GET', `/products/delete-preview-file?product_id=${several.id}`);
            check('the sample file of a product is taken away', [at('GET', '/products/delete-preview-file')], null, one(`select preview_file from products where id = ${several.id}`).preview_file || null);
        },
        order: async () => {
            const [order] = rows(`select id from orders where seller_id = ${shop} and seller_is = 'seller' and order_status = 'processing' limit 1`);
            const row = () => one(`select deliveryman_charge, expected_delivery_date from orders where id = ${order.id}`);
            await app('PUT', '/orders/delivery-charge-date-update', { order_id: order.id, deliveryman_charge: 6.5, expected_delivery_date: '2027-01-09' });
            check('the pay of the rider and the day of delivery', [at('PUT', '/orders/delivery-charge-date-update')], [6.5, '2027-01-09'], [Number(row().deliveryman_charge), row().expected_delivery_date.slice(0, 10)]);
            await old('PUT', '/orders/delivery-charge-date-update', { order_id: order.id, deliveryman_charge: 7.5, expected_delivery_date: '2027-01-10' });
            check('the same by the older address', [['PUT', `${V2}/orders/delivery-charge-date-update`]], [7.5, '2027-01-10'], [Number(row().deliveryman_charge), row().expected_delivery_date.slice(0, 10)]);
        },
        shipping: async () => {
            const kind = async (type) => { await app('GET', `/shipping/selected-shipping-method?shipping_type=${type}`); return (await app('GET', '/shipping/get-shipping-method')).said.type; };
            const start = one(`select shipping_type from shipping_types where seller_id = ${shop}`)?.shipping_type ?? 'order_wise';
            const [first, second] = [await kind('product_wise'), await kind('order_wise')];
            check('the way the shop charges for delivery is chosen and read back', [at('GET', '/shipping/selected-shipping-method'), at('GET', '/shipping/get-shipping-method')], ['product_wise', 'order_wise'], [first, second]);
            const byTheOlder = async (type) => { await old('GET', `/shipping/selected-shipping-method?shipping_type=${type}`); return (await old('GET', '/shipping/get-shipping-method')).said.type; };
            check('the same by the older address', [['GET', `${V2}/shipping/selected-shipping-method`], ['GET', `${V2}/shipping/get-shipping-method`]], ['product_wise', 'order_wise'], [await byTheOlder('product_wise'), await byTheOlder('order_wise')]);
            await kind(start);
        },
        older: async () => {
            const door = (method, address) => [method, `${V2}${address}`];
            check('v2 brands', [door('GET', '/brands')], of('brands', 'status = 1'), ids((await old('GET', '/brands')).said));
            check('v2 stock that runs out', [door('GET', '/products/stock-out-list')], true, await old('GET', '/products/stock-out-list?limit=100&offset=1').then(({ said }) => said.products.length === said.total_size && said.products.every(({ id }) => Number(one(`select count(*) c from products where id = ${id} and ${mine}`).c) === 1)));
            check('v2 refunds', [door('GET', '/refund/list')], Number(one(`select count(distinct r.id) c from refund_requests r join orders o on o.id = r.order_id where o.seller_id = ${shop} and o.seller_is = 'seller'`).c), (await old('GET', '/refund/list')).said.length ?? 'no list');
            check('v2 the shop', [door('GET', '/shop-info')], [shop, one(`select name from shops where seller_id = ${shop}`).name], await old('GET', '/shop-info').then(({ said }) => [String(said.seller_id), said.name]));
            check('v2 reviews', [door('GET', '/shop-product-reviews')], Number(one(`select count(*) c from reviews where delivery_man_id is null and product_id in (select id from products where ${mine})`).c), await old('GET', '/shop-product-reviews').then(({ said }) => (said.reviews ?? said).length));
            check('v2 entries', [door('GET', '/transactions')], Number(one(`select count(*) c from withdraw_requests where seller_id = ${shop}`).c), await old('GET', '/transactions').then(({ said }) => said.length));
            const costs = (await old('GET', '/shipping/all-category-cost')).said.all_category_shipping_cost;
            check('v2 the delivery cost of every category', [door('GET', '/shipping/all-category-cost')], of('category_shipping_costs', `seller_id = ${shop}`), ids(costs));
            await old('POST', '/shipping-method/add', { title: `Quick ${stamp}`, duration: '1 day', cost: 11 });
            const [method] = rows(`select * from shipping_methods where title = 'Quick ${stamp}'`);
            check('v2 a way to deliver is added and listed', [door('POST', '/shipping-method/add'), door('GET', '/shipping-method/list')], [shop, 11, true], [method?.creator_id, Number(method?.cost), ids((await old('GET', '/shipping-method/list')).said).includes(Number(method?.id))]);
            rows(`delete from shipping_methods where title = 'Quick ${stamp}'`);
            const sent = await old('POST', '/products/upload-images', form({ type: 'product' }));
            const seen = await fetch(`${BASE}/storage/product/${sent.said.image_name}`);
            check('v2 a picture is kept and served', [door('POST', '/products/upload-images')], [200, 200, true], [sent.status, seen.status, /^image\//.test(seen.headers.get('content-type'))]);

            const [order] = rows(`select id, payment_status from orders where seller_id = ${shop} and seller_is = 'seller' and order_status = 'confirmed' and payment_status = 'unpaid' limit 1`);
            const row = () => one(`select * from orders where id = ${order.id}`);
            await old('POST', '/orders/assign-third-party-delivery', { order_id: order.id, delivery_service_name: 'Invented carrier', third_party_delivery_tracking_id: stamp });
            check('v2 an order is handed to a carrier', [door('POST', '/orders/assign-third-party-delivery')], ['Invented carrier', stamp], [row().delivery_service_name, row().third_party_delivery_tracking_id]);
            await old('POST', '/orders/update-payment-status', { order_id: order.id, payment_status: 'paid' });
            check('v2 an order is marked paid', [door('POST', '/orders/update-payment-status')], 'paid', row().payment_status);
            rows(`update orders set payment_status = 'unpaid' where id = ${order.id}`);

            const [me, front] = [one(`select * from sellers where id = ${shop}`), one(`select * from shops where seller_id = ${shop}`)];
            await old('PUT', '/seller-update', { f_name: 'Renamed', l_name: me.l_name, phone: me.phone, bank_name: me.bank_name, branch: me.branch, account_no: me.account_no, holder_name: me.holder_name });
            check('v2 the seller changes the name and keeps the rest', [door('PUT', '/seller-update')], ['Renamed', me.phone, me.password], ((now) => [now.f_name, now.phone, now.password])(one(`select * from sellers where id = ${shop}`)));
            rows(`update sellers set f_name = '${me.f_name}' where id = ${shop}`);
            await old('PUT', '/shop-update', { name: front.name, address: 'Another invented street', contact: front.contact });
            check('v2 the shop changes its address', [door('PUT', '/shop-update')], ['Another invented street', front.image], ((now) => [now.address, now.image])(one(`select * from shops where seller_id = ${shop}`)));
            rows(`update shops set address = '${front.address}' where seller_id = ${shop}`);
        },
        security: async () => {
            const access = await app('GET', `${CENTER}/security/access`);
            const staff = rows(`select id from seller_staff where seller_id = ${shop}`).length;
            check('who can reach the shop', [at('GET', `${CENTER}/security/access`)], [200, true], [access.status, JSON.stringify(access.said).split('"staff_id"').length - 1 === staff || (access.said.holders ?? []).length >= staff]);
            check('the rights that can be handed out are the ones a role is made of', [at('GET', `${CENTER}/security/permissions`)], true, await app('GET', `${CENTER}/security/permissions`).then(({ said }) => Object.values(said.groups ?? {}).length > 3 && JSON.stringify(said).includes('products.manage')));
            check('the roles of the shop', [at('GET', `${CENTER}/security/roles`)], of('seller_roles', `seller_id = ${shop}`), ids((await app('GET', `${CENTER}/security/roles`)).said.roles));
        },
    };

    rows(`create table if not exists a7_scopes as select * from seller_market_scopes where seller_id = ${shop}`);
    rows(`delete from seller_market_scopes where seller_id = ${shop}`);
    try {
        for (const [name, part] of Object.entries(parts)) {
            if (ONLY && !ONLY.includes(name)) continue;
            try { await part(); } catch (error) { check(`${name}: the walk goes to its end`, [['GET', '/']], 'done', `${error.message}`.slice(0, 300)); }
        }
    } finally {
        rows('insert into seller_market_scopes select * from a7_scopes');
        rows('drop table a7_scopes');
    }
    console.log(`${count()} checks, ${faults().length} faults`);
    process.exit(faults().length ? 1 : 0);
})();
