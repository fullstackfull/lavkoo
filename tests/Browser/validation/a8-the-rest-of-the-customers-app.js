// The addresses of the customer app and of the rider app that no walk of the apps asks: a list is put beside the rows it is made of, a write is read back from the database.
//
//   w js a8-the-rest-of-the-customers-app.js [--only=lists,compare] [--record]
const { BASE, PASSWORD, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const { picture } = require('./pictures');

const ONLY = process.argv.find((word) => word.startsWith('--only='))?.slice(7).split(',');
const { check, faults, count } = judge('a8-the-rest-of-the-customers-app', { market: 'SA', device: 'the customer app and the rider app by their API' });

const one = (question) => rows(question)[0];
const of = (question) => rows(question).map(({ id }) => Number(id));
const ids = (list) => (Array.isArray(list) ? list : []).map(({ id }) => Number(id)).sort((a, b) => a - b);
const at = (method, address) => [method, `/api/v1${address}`];
const EMAIL = 'customer1.sa@world.test';
const SHOWN = "p.status = 1 and p.request_status = 1 and p.storefront_country = 'SA'";

(async () => {
    const me = Number(one(`select id from users where email = '${EMAIL}'`).id);
    let token = await S.signIn('SA');
    const app = (method, address, body) => S.ask('SA', method, address, body, token);
    const shop = one("select seller_id, slug from shops where slug like '%-sa' and seller_id > 0 limit 1");
    const ofTheMarket = (list) => {
        const found = ids(list);

        return found.length > 0 && Number(one(`select count(*) c from products p where p.id in (${found.join()}) and ${SHOWN}`).c) === new Set(found).size;
    };

    const parts = {
        lists: async () => {
            for (const [address, list] of [
                ['/products/just-for-you?limit=10&offset=1', (said) => said.products ?? said], ['/products/most-searching?limit=10&offset=1', (said) => said.products],
                ['/products/discounted-product?limit=10&offset=1', (said) => said.products], ['/products/home-categories', (said) => said.flatMap(({ products }) => products)],
                ['/products/shop-again-product', (said) => said.products ?? said],
            ]) {
                check(`${address}: only what the market sells now`, [at('GET', address.split('?')[0])], true, ofTheMarket(list((await app('GET', address)).said)));
            }
            const again = await app('GET', '/products/shop-again-product');
            check('/products/shop-again-product: only what the customer bought', [at('GET', '/products/shop-again-product')], true, ids(again.said.products ?? again.said).every((id) => Number(one(`select count(*) c from order_details d join orders o on o.id = d.order_id where o.customer_id = ${me} and d.product_id = ${id}`).c) > 0));
            const lower = await app('GET', '/products/discounted-product?limit=10&offset=1');
            check('/products/discounted-product: each of them is lowered', [at('GET', '/products/discounted-product')], true, lower.said.products.every(({ discount, clearance_sale: sale }) => Number(discount) > 0 || Boolean(sale)));

            const product = one(`select p.id from products p where ${SHOWN} order by p.id limit 1`).id;
            rows(`insert into most_demandeds (banner, product_id, status, created_at, updated_at) values ('demand.webp', ${product}, 1, now(), now())`);
            artisan('cache:clear');
            check('/products/most-demanded-product: the product the office chose', [at('GET', '/products/most-demanded-product')], Number(product), Number((await app('GET', '/products/most-demanded-product')).said.product_id));
            rows("delete from most_demandeds where banner = 'demand.webp'");

            check('/products/shipping-methods: the ways of sending that are on', [at('GET', '/products/shipping-methods')], of('select id from shipping_methods where status = 1 order by id'), ids((await app('GET', '/products/shipping-methods')).said));
            const way = one('select id, title, cost from shipping_methods where status = 1 order by id limit 1');
            check('/shipping-method/detail: that way of sending', [at('GET', '/shipping-method/detail/{id}')], [Number(way.id), way.title], await app('GET', `/shipping-method/detail/${way.id}`).then(({ said }) => [Number(said.id), said.title]));
            const kind = one('select shipping_type from shipping_types where seller_id = 1').shipping_type;
            check('/shipping-method/check-shipping-type: how the shop sends', [at('GET', '/shipping-method/check-shipping-type')], kind, (await app('GET', '/shipping-method/check-shipping-type?seller_is=seller&seller_id=1')).said.shipping_type);

            const need = (await app('GET', '/categories/find-what-you-need')).said;
            const groups = need.find_what_you_need ?? need;
            check('/categories/find-what-you-need: main categories alone', [at('GET', '/categories/find-what-you-need')], true, groups.length > 0 && ids(groups).every((id) => Number(one(`select parent_id from categories where id = ${id}`).parent_id) === 0));
            for (const [kind, table] of [['categories', 'categories'], ['brands', 'brands']]) {
                const row = one(`select id, name, slug from ${table} order by id limit 1`);
                const place = kind === 'brands' ? 'brand' : 'category';
                check(`/${kind}/page-header: the one that was asked`, [at('GET', `/${kind}/page-header/{${place}_id}`)], [Number(row.id), row.slug], await app('GET', `/${kind}/page-header/${row.id}`).then(({ said }) => [Number(said[place].id), said[place].slug]));
                check(`/${kind}/page-header: one that is not there`, [at('GET', `/${kind}/page-header/{${place}_id}`)], 404, (await app('GET', `/${kind}/page-header/999999`)).status);
            }
            const category = one('select id from categories where parent_id = 0 order by id limit 1').id;
            rows(`insert into banners (photo, url, mobile_photo, banner_type, theme, published, resource_type, resource_id, title, created_at, updated_at) values ('x.webp', '#', 'x.webp', 'Category Section Banner', (select theme from (select theme from banners limit 1) t), 1, 'category', ${category}, 'a8', now(), now())`);
            artisan('cache:clear');
            const banners = (await app('GET', '/banners/category-sections')).said;
            check('/banners/category-sections: the banner of a category stands with its category', [at('GET', '/banners/category-sections')], [Number(category)], banners.map(({ category: { id } }) => Number(id)));
            rows("delete from banners where title = 'a8'");
        },
        shops: async () => {
            const theirs = (list) => ids(list).length > 0 && ids(list).every((id) => Number(one(`select count(*) c from products where id = ${id} and user_id = ${shop.seller_id} and added_by = 'seller'`).c) === 1);
            for (const what of ['products', 'seller-best-selling-products', 'seller-recommended-products', 'seller-featured-product']) {
                const { said } = await app('GET', `/seller/${shop.slug}/${what}?limit=10&offset=1`);
                check(`/seller/{slug}/${what}: only the products of that shop`, [at('GET', `/seller/{slug}/${what}`)], true, theirs(said.products ?? said));
                check(`/seller/{slug}/${what}: a shop that is not there has nothing`, [at('GET', `/seller/{slug}/${what}`)], [], await app('GET', `/seller/nobodys-shop/${what}?limit=10&offset=1`).then(({ status, said: nothing }) => (status === 404 ? [] : ids(nothing.products ?? nothing))));
            }
            const more = (await app('GET', '/seller/more')).said;
            check('/seller/more: shops that are approved', [at('GET', '/seller/more')], true, more.length > 0 && more.every(({ seller_id: id }) => one(`select status from sellers where id = ${id}`).status === 'approved'));
        },
        compare: async () => {
            const [first, second] = of(`select p.id from products p where ${SHOWN} order by p.id limit 2`);
            const kept = () => rows(`select product_id from product_compares where user_id = ${me} order by id`).map(({ product_id: id }) => Number(id));
            await app('DELETE', '/customer/compare/clear-all');
            check('/compare/clear-all: nothing is left', [at('DELETE', '/customer/compare/clear-all')], [], kept());
            await app('POST', '/customer/compare/product-store', { product_id: first });
            const row = one(`select id from product_compares where user_id = ${me}`).id;
            await app('GET', `/customer/compare/product-replace?compare_id=${row}&product_id=${second}`);
            check('/compare/product-replace: the other stands in its place', [at('GET', '/customer/compare/product-replace')], [second], kept());
            const list = (await app('GET', '/customer/compare/list')).said;
            check('/compare/list: what is kept', [at('GET', '/customer/compare/list')], [second], list.compare_lists.map(({ product_id: id }) => Number(id)));
            await app('DELETE', '/customer/compare/clear-all');
        },
        reviews: async () => {
            const line = one(`select d.order_id, d.product_id from order_details d join orders o on o.id = d.order_id where o.customer_id = ${me} and o.order_status = 'delivered' order by d.id desc limit 1`);
            await app('POST', '/products/reviews/submit', { product_id: line.product_id, order_id: line.order_id, comment: 'Good', rating: 4 });
            const mine = `customer_id = ${me} and product_id = ${line.product_id} and order_id = ${line.order_id} and delivery_man_id is null`;
            const review = one(`select id from reviews where ${mine}`).id;
            const words = new FormData();
            Object.entries({ _method: 'PUT', id: review, product_id: line.product_id, order_id: line.order_id, comment: 'Better on the second day', rating: 5 }).forEach(([key, value]) => words.append(key, value));
            words.append('fileUpload[]', new Blob([picture()], { type: 'image/png' }), 'used.png');
            const sent = await fetch(`${BASE}/api/v1/products/review/update`, { method: 'POST', body: words, headers: { 'X-Storefront': 'SA', Accept: 'application/json', Authorization: `Bearer ${token}` } });
            check('/products/review/update: what the app sends is taken', [at('PUT', '/products/review/update')], 200, sent.status === 200 ? 200 : await sent.text());
            const now = () => one(`select comment, rating, attachment from reviews where id = ${review}`);
            const pictures = JSON.parse(now().attachment);
            check('/products/review/update: the words, the stars and the picture', [at('PUT', '/products/review/update')], ['Better on the second day', 5, 1], [now().comment, Number(now().rating), pictures.length]);
            rows(`update reviews set status = 1 where id = ${review}`);
            check('/products/review/{product}/{order}: the customer reads it back', [at('GET', '/products/review/{product_id}/{order_id}')], Number(review), Number((await app('GET', `/products/review/${line.product_id}/${line.order_id}`)).said.id));
            const other = one(`select id, comment from reviews where customer_id <> ${me} and delivery_man_id is null limit 1`);
            const refused = await app('PUT', '/products/review/update', { id: other.id, product_id: line.product_id, order_id: line.order_id, comment: 'not mine', rating: 1 });
            check('/products/review/update: a review of another customer stays', [at('PUT', '/products/review/update')], [403, other.comment], [refused.status, one(`select comment from reviews where id = ${other.id}`).comment]);
            await app('DELETE', '/products/review/delete-image', { id: review, name: pictures[0].file_name });
            check('/products/review/delete-image: the picture is gone and the words stay', [at('DELETE', '/products/review/delete-image')], [0, 'Better on the second day'], [JSON.parse(now().attachment).length, now().comment]);
        },
        inbox: async () => {
            const seller = Number(shop.seller_id);
            rows(`insert into chattings (user_id, seller_id, message, attachment, sent_by_customer, sent_by_seller, seen_by_customer, seen_by_seller, status, created_at, updated_at) values (${me}, ${seller}, 'It left today', '[]', 0, 1, 0, 1, 1, now(), now())`);
            const name = one(`select name from shops where seller_id = ${seller} limit 1`).name.split(' ')[0];
            const found = (await app('GET', `/customer/chat/search/seller?search=${encodeURIComponent(name)}`)).said;
            check('/customer/chat/search: the shop by a word of its name', [at('GET', '/customer/chat/search/{type}')], [seller], found.map(({ seller_id: id }) => Number(id)).filter((id) => id === seller));
            check('/customer/chat/search: a name nobody has', [at('GET', '/customer/chat/search/{type}')], 0, (await app('GET', '/customer/chat/search/seller?search=zzzzqq')).said.length);
            await app('POST', '/customer/chat/seen-message/seller', { id: seller });
            check('/customer/chat/seen-message: nothing of the shop is unread', [at('POST', '/customer/chat/seen-message/{type}')], 0, Number(one(`select count(*) c from chattings where user_id = ${me} and seller_id = ${seller} and seen_by_customer = 0`).c));
            const note = one("select id from notifications where sent_to = 'customer' and status = 1 order by id limit 1").id;
            rows(`delete from notification_seens where user_id = ${me} and notification_id = ${note}`);
            await app('GET', `/notifications/seen?id=${note}`);
            check('/notifications/seen: the message is kept as read once', [at('GET', '/notifications/seen')], 1, Number(one(`select count(*) c from notification_seens where user_id = ${me} and notification_id = ${note}`).c));
            const subject = `About a parcel ${Date.now()}`;
            await app('POST', '/contact-us', { name: 'Test', email: EMAIL, mobile_number: '+966500000001', subject, message: 'Where is it?' });
            check('/contact-us: the message is in the office', [at('POST', '/contact-us')], 1, Number(one(`select count(*) c from contacts where subject = '${subject}' and message = 'Where is it?'`).c));
            check('/contact-us: a message without words is refused', [at('POST', '/contact-us')], 403, (await app('POST', '/contact-us', { name: 'Test', email: EMAIL, mobile_number: '1', subject })).status);
        },
        restock: async () => {
            const empty = one("select id from products where storefront_country = 'SA' and current_stock = 0 and variation = '[]' limit 1").id;
            rows(`insert into restock_products (product_id, variant, created_at, updated_at) values (${empty}, '', now(), now())`);
            const asked = one(`select max(id) id from restock_products where product_id = ${empty}`).id;
            rows(`insert into restock_product_customers (restock_product_id, customer_id, variant, created_at, updated_at) values (${asked}, ${me}, '', now(), now())`);
            const list = (await app('GET', '/customer/restock-requests/list?limit=50&offset=1')).said;
            check('/restock-requests/list: what the customer waits for', [at('GET', '/customer/restock-requests/list')], true, list.data.some(({ product_id: id }) => Number(id) === Number(empty)));
            await app('POST', '/customer/restock-requests/delete', { id: asked });
            check('/restock-requests/delete: the customer waits no longer, and a request nobody waits for goes', [at('POST', '/customer/restock-requests/delete')], [0, 0], ['restock_product_customers where restock_product_id', 'restock_products where id'].map((where) => Number(one(`select count(*) c from ${where} = ${asked}`).c)));
        },
        money: async () => {
            const bonuses = (await app('GET', '/customer/wallet/bonus-list')).said.bonus_list;
            check('/wallet/bonus-list: the bonuses of today', [at('GET', '/customer/wallet/bonus-list')], of('select id from add_fund_bonus_categories where is_active = 1 and date(start_date_time) <= curdate() and date(end_date_time) >= curdate() order by id'), ids(bonuses));
            const offline = (await app('GET', '/customer/order/offline-payment-method-list')).said.offline_methods;
            check('/order/offline-payment-method-list: the ways that are on', [at('GET', '/customer/order/offline-payment-method-list')], of('select id from offline_payment_methods where status = 1 order by id'), ids(offline));
            check('/vat-tax/get-taxVat-list: the taxes that are on', [at('GET', '/vat-tax/get-taxVat-list')], of('select id from taxes where is_active = 1 order by id'), ids((await app('GET', '/vat-tax/get-taxVat-list?limit=100')).said));
            const taxOfAHundred = Number(one("select coalesce(sum(t.tax_rate), 0) r from system_tax_setups s join taxes t on json_contains(s.tax_ids, json_quote(cast(t.id as char))) where s.tax_payer = 'vendor' and s.is_active = 1 and s.country_code is null").r);
            const taxed = await app('POST', '/vat-tax/get-calculated-tax', { totalProductAmount: 100, productIds: '[]', categoryIds: '[]', quantity: '[1]' });
            check('/vat-tax/get-calculated-tax: the tax of the platform on a hundred', [at('POST', '/vat-tax/get-calculated-tax')], [200, taxOfAHundred], [taxed.status, Number(taxed.said.totalTaxamount ?? taxed.said.totalTaxAmount ?? 0)]);
            check('/vat-tax/get-calculated-tax: nothing sent is refused', [at('POST', '/vat-tax/get-calculated-tax')], 403, (await app('POST', '/vat-tax/get-calculated-tax', {})).status);
            await S.fill('SA', token);
            const chosen = (await app('GET', '/shipping-method/chosen')).said;
            const group = one(`select cart_group_id g from carts where customer_id = ${me} and is_guest = 0 limit 1`).g;
            check('/shipping-method/chosen: the way of sending the basket keeps', [at('GET', '/shipping-method/chosen')], [Number(one(`select shipping_method_id m from cart_shippings where cart_group_id = '${group}'`).m)], chosen.filter((row) => row.cart_group_id === group).map((row) => Number(row.shipping_method_id)));
        },
        account: async () => {
            for (const [address, setting, table, column] of [['/customer/get-restricted-country-list', 'delivery_country_restriction', 'delivery_country_codes', 'country_code'], ['/customer/get-restricted-zip-list', 'delivery_zip_code_area_restriction', 'delivery_zip_codes', 'zipcode']]) {
                check(`${address}: what the office limits the delivery to`, [at('GET', address)], Number(one(`select count(*) c from ${table}`).c), (await app('GET', address)).said.length);
            }
            await app('PUT', '/customer/language-change', { current_language: 'en' });
            const before = one(`select app_language l from users where id = ${me}`).l;
            await app('PUT', '/customer/language-change', { current_language: 'sa' });
            check('/customer/language-change: the language of the messages follows the app', [at('PUT', '/customer/language-change')], ['en', 'sa'], [before, one(`select app_language l from users where id = ${me}`).l]);
            check('/taxmodule: the customer who is signed in, and no secret of theirs', [at('GET', '/taxmodule')], [me, false], await app('GET', '/taxmodule').then(({ said }) => [Number(said.id), ['password', 'remember_token', 'email_verification_token', 'social_id'].some((secret) => secret in said)]));
            const links = (await app('GET', '/deep-link/config')).said;
            check('/deep-link/config: the addresses the app opens', [at('GET', '/deep-link/config')], true, typeof links === 'object' && Object.keys(links).length > 0);

            const events = () => Number(one("select count(*) c from analytics_events where name = 'banner_clicked' and entity_id = '4'").c);
            const seen = events();
            const answers = [await app('POST', '/analytics/events', { events: [{ name: 'banner_clicked', entity_type: 'banner', entity_id: '4' }] }), await app('POST', '/analytics/events', { events: [{ name: 'order_paid', entity_type: 'order', entity_id: '4' }] })];
            check('/analytics/events: a banner that was tapped is counted, an event of its own making is not', [at('POST', '/analytics/events')], [204, 204, 1, 0], [...answers.map(({ status }) => status), events() - seen, Number(one("select count(*) c from analytics_events where name = 'order_paid'").c)]);

            rows("update login_setups set value = '1' where `key` = 'email_verification'");
            artisan('cache:clear');
            const waiting = 'customer3.sa@world.test';
            rows(`delete from phone_or_email_verifications where phone_or_email = '${waiting}'`);
            const held = one(`select email_verified_at, is_email_verified from users where email = '${waiting}'`);
            rows(`update users set is_email_verified = 0, email_verified_at = null where email = '${waiting}'`);
            const sent = await app('POST', '/auth/check-email', { email: waiting });
            const code = rows(`select token from phone_or_email_verifications where phone_or_email = '${waiting}'`)[0]?.token;
            check('/auth/check-email: a code is made for the address', [at('POST', '/auth/check-email')], [200, 6], [sent.status, String(code ?? '').length]);
            const wrong = await app('POST', '/auth/verify-email', { email: waiting, token: code === '000000' ? '111111' : '000000' });
            const still = Number(one(`select is_email_verified v from users where email = '${waiting}'`).v);
            await app('POST', '/auth/verify-email', { email: waiting, token: code });
            check('/auth/verify-email: a wrong code is refused, the right one proves the address', [at('POST', '/auth/verify-email')], [403, 0, 1], [wrong.status, still, Number(one(`select is_email_verified v from users where email = '${waiting}'`).v)]);
            rows(`update users set is_email_verified = ${Number(held.is_email_verified)} where email = '${waiting}'`);
            rows("update login_setups set value = '0' where `key` = 'email_verification'");
            artisan('cache:clear');

            const out = await app('GET', '/auth/logout');
            check('/auth/logout: the token opens nothing afterwards', [at('GET', '/auth/logout')], [200, 401], [out.status, (await app('GET', '/customer/info')).status]);
            token = await S.signIn('SA');
        },
        rider: async () => {
            const rider = one("select id, phone, country_code, is_active, auth_token from delivery_men where is_active = 1 limit 1");
            const inside = 'a8-rider-token-that-is-longer-than-thirty-characters';
            rows(`update delivery_men set auth_token = '${inside}' where id = ${rider.id}`);
            const drive = async (method, address, body) => {
                const answer = await fetch(`${BASE}/api/v2/delivery-man${address}`, { method, body: JSON.stringify(body), headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${inside}` } });

                return { status: answer.status };
            };
            const onDuty = () => Number(one(`select is_online a from delivery_men where id = ${rider.id}`).a);
            const v2 = (method, address) => [method, `/api/v2/delivery-man${address}`];
            rows(`insert into reviews (product_id, customer_id, delivery_man_id, comment, attachment, rating, status, is_saved, created_at, updated_at) values (0, ${me}, ${rider.id}, 'on time', '[]', 5, 1, 0, now(), now())`);
            const review = one(`select max(id) id from reviews where delivery_man_id = ${rider.id}`).id;
            const saved = await drive('PUT', '/save-review', { review_id: review, is_saved: 1 });
            const theirs = one(`select id from reviews where coalesce(delivery_man_id, 0) <> ${rider.id} limit 1`).id;
            check('/save-review: the rider keeps a review of their own and no other', [v2('PUT', '/save-review')], [200, 1, 404], [saved.status, Number(one(`select is_saved s from reviews where id = ${review}`).s), (await drive('PUT', '/save-review', { review_id: theirs, is_saved: 1 })).status]);
            const off = await drive('POST', '/change-status', { status: 0 });
            const then = onDuty();
            rows(`update delivery_men set is_active = 1, auth_token = '${rider.auth_token}' where id = ${rider.id}`);
            check('/change-status: the rider goes off duty', [v2('POST', '/change-status')], [200, 0], [off.status, then]);
            rows(`delete from reviews where id = ${review}`);
        },
    };

    for (const [name, walk] of Object.entries(parts)) {
        if (ONLY && !ONLY.includes(name)) continue;
        try {
            await walk();
        } catch (stopped) {
            check(`${name}: the walk reaches its end`, [], 'the end', String(stopped.stack).slice(0, 300));
        }
    }
    console.log(`${count()} checks, ${faults().length} faults`);
    process.exit(faults().length ? 1 : 0);
})();
