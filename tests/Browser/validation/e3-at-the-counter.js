// The owner's own till in a shop of one country (WORLD_COUNTRY), with the mouse: a sale to a customer with a name, with what the cashier lets go and a coupon, paid in cash with change; one to
// nobody by card with a tenth off; one out of the wallet, which is called off. What was sold at a counter is not asked back on the website: the first sale goes back whole, when the desk calls it off. The bill of the till, the receipt it prints, the page of
// the sale, the invoice, the customer's own page and the database are held against the sum worked out by hand.
//
//   WORLD_COUNTRY=IQ node e3-at-the-counter.js [--record]
const path = require('path');
const { WAIT, ALONE, BASE, PASSWORD, SHOTS, launch, visitor, signIn, go, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');
const F = require('./figures');

(async () => {
    if (!ALONE) throw new Error('WORLD_COUNTRY names the one country of the shop.');
    const market = ALONE;
    const { check, faults } = judge('e3-at-the-counter', { market });
    const of = S.OF[market];
    const coins = (amount) => Number((Number(amount) + 1e-9).toFixed(of.decimals));
    const order = (id) => rows(`select * from orders where id = ${id}`)[0];
    const browser = await launch();
    const [customer] = rows(`select u.id, u.email, u.f_name, u.l_name from users u join shipping_addresses a on a.customer_id = u.id and a.is_guest = 0 where u.email like 'customer%.${market.toLowerCase()}@world.test' and u.is_active = 1 order by u.wallet_balance desc, u.id limit 1`);
    const wallet = () => coins(S.walletOf(market, customer.id));
    const inOffers = 'id not in (select product_id from flash_deal_products) and id not in (select product_id from deal_of_the_days)';
    const goods = rows(`select id, name, unit_price, discount, discount_type from products where added_by = 'admin' and status = 1 and product_type = 'physical' and current_stock > 40 and (variation is null or variation in ('', '[]')) and ${inOffers} order by discount > 0 desc, unit_price desc limit 2`)
        .map((product) => ({ ...product, price: Number(product.unit_price), off: F.offOf(product) }));
    const stock = () => goods.map(({ id }) => Number(rows(`select current_stock from products where id = ${id}`)[0].current_stock));

    const till = await signIn(browser, 'owner');
    till.setDefaultTimeout(WAIT);
    // Orders came in while the till stood still, and the panel says so over whatever is open.
    await till.addLocatorHandler(till.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
    const broken = [];
    till.on('pageerror', (fault) => broken.push(`${new URL(till.url()).pathname}: ${fault.message}`));
    till.on('response', (answer) => answer.status() >= 400 && answer.url().startsWith(BASE) && broken.push(`${answer.status()} ${new URL(answer.url()).pathname}`));
    // As shipped a till keeps every part of a sale to its last digit, cuts the sum to whole coins, and its panel cuts what it shows (gcc.pos.how_a_till_counts_a_sale, the owner's choice).
    const cut = (amount) => Number((Math.floor(amount * 10 ** of.decimals + 1e-4) / 10 ** of.decimals).toFixed(of.decimals));
    // A paper is added up by whoever holds it: its parts are whole coins that make the total, so each of them may stand a part of a coin beside the figure to the last digit.
    const paper = (said) => ({ ...said, cut: (amount, part) => (part !== 'total' && Math.abs(said[part] - amount) < 1 / 10 ** of.decimals ? Number(said[part]) : cut(amount)) });
    const column = (said) => coins(said.goods + (said.tax ?? 0) - said.discount - said.extra - said.coupon);
    const rung = (parts) => { const sum = F.together(parts); return { ...sum, total: cut(sum.total) }; };
    const quiet = async () => { await till.waitForLoadState('networkidle'); await till.waitForTimeout(500); };
    const TILL = [['GET', '/admin/pos'], ['POST', '/admin/pos/order-place']];

    const pick = async (product, quantity) => {
        await go(till, `/admin/pos?searchValue=${encodeURIComponent(product.name)}`);
        await quiet();
        await till.locator(`.action-select-product[data-id="${product.id}"]:visible`).first().click();
        const add = till.locator('.action-add-to-cart:visible');
        await add.waitFor();
        await add.click();
        await quiet();
        await till.keyboard.press('Escape');
        await quiet();
        const many = till.locator(`.k-bill__line .product-qty[data-product-key="${product.id}"]`);
        if (quantity > 1) { await many.fill(String(quantity)); await many.press('Tab'); await quiet(); }
    };
    const sellTo = async (id) => {
        await till.locator('.k-whom .custom_dropdown_toggle').click();
        // The first thirty stand in the list, and the shop is asked for the others by name or number.
        const called = till.locator(`.k-whom .action-customer-change[data-id="${id}"]`).first();
        if (!await called.isVisible()) await till.locator('.k-whom .custom_dropdown_search').pressSequentially(rows(`select phone from users where id = ${id}`)[0].phone.slice(-9), { delay: 40 });
        await called.click();
        await quiet();
        await till.keyboard.press('Escape');
    };
    const letGo = async (amount, kind) => {
        await till.click('#extra_discount');
        await till.locator('#type_ext_dis').selectOption(kind, { force: true });
        await till.fill('#dis_amount', String(amount));
        await till.locator('.action-extra-discount').click();
        await quiet();
    };
    const takeCoupon = async (code) => {
        await till.click('#coupon_discount');
        await till.fill('#coupon_code', code);
        await till.locator('.action-coupon-discount').click();
        await quiet();
    };
    /** The bill while it is written: every line that is not there is nothing. */
    const bill = () => till.evaluate(() => {
        const figure = (box) => { const said = box?.querySelector('dd .k-num, dd.k-num')?.innerText.match(/\d[\d,]*(?:\.\d+)?/)?.[0]; return said ? Number(said.replaceAll(',', '')) : 0; };
        const all = [...document.querySelectorAll('.k-bill__sums > div')];
        const [coupon, extra] = ['#coupon_discount', '#extra_discount'].map((button) => all.find((line) => line.querySelector(button)));
        const total = document.querySelector('.k-bill__total');
        const [goods, ...rest] = all.filter((line) => ![coupon, extra, total].includes(line));
        const before = rest.filter((line) => line.compareDocumentPosition(coupon) & Node.DOCUMENT_POSITION_FOLLOWING);
        const after = rest.filter((line) => !before.includes(line));

        const lines = [...document.querySelectorAll('.k-bill__line .k-bill__price')].map((price) => Number(price.innerText.match(/\d[\d,]*(?:\.\d+)?/)[0].replaceAll(',', ''))).sort((one, other) => one - other);

        return { lines, goods: figure(goods), discount: figure(before[0]), coupon: figure(coupon), extra: figure(extra), tax: figure(after[0]), total: figure(total) };
    });
    /** The receipt, whose lines always stand in one order: after the total, how it was paid. */
    const receiptOn = (page) => page.locator('.k-receipt').first().evaluate((paper) => {
        const figure = (line) => Number((line.querySelector('dd').innerText.match(/-?\d[\d,]*(?:\.\d+)?/)?.[0] ?? '0').replaceAll(',', ''));
        const [, sums, paid] = [...paper.querySelectorAll('dl')].map((list) => [...list.children]);
        const names = ['goods', 'discount', 'extra', 'subtotal', ...(sums.length > 6 ? ['tax'] : []), 'coupon', 'total'];

        const lines = [...paper.querySelectorAll('li strong')].map((price) => Number(price.innerText.match(/\d[\d,]*(?:\.\d+)?/)[0].replaceAll(',', ''))).sort((one, other) => one - other);

        return { lines, ...Object.fromEntries(sums.map((line, at) => [names[at], figure(line)])), paid: figure(paid[1]), change: figure(paid[2]) };
    });
    /** Ends the sale, and answers its row, its bill and the receipt that came out of the slot. */
    const ring = async (picture, { by = 'cash', gives = null } = {}) => {
        await till.locator(`label[for="${by}"]`).click();
        if (gives) await till.locator('.pos-paid-amount-element').fill(String(gives));
        await till.waitForTimeout(300);
        const written = await bill();
        await shot(till, `${market}-${picture}-bill`, false);
        const last = S.lastOrder();
        await till.locator('#submit_order').click();
        await till.locator('.swal2-confirm:visible').click();
        await till.locator('#print-invoice.show').waitFor();
        await quiet();
        const receipt = await receiptOn(till);
        await shot(till, `${market}-${picture}-receipt`, false);
        // The paper alone, as it leaves the printer.
        await till.evaluate(() => {
            const sheet = document.body.appendChild(Object.assign(document.createElement('div'), { id: 'the-paper-alone' }));
            sheet.style.cssText = 'position:absolute;inset:0 auto auto 0;z-index:99999;padding:24px;background:#fff;width:420px';
            sheet.append(document.querySelector('.k-receipt').cloneNode(true));
        });
        await till.locator('#the-paper-alone').screenshot({ path: path.join(SHOTS, `${market}-${picture}-paper.png`) });
        await till.evaluate(() => document.getElementById('the-paper-alone').remove());

        return { row: S.ordersAfter(market, last)[0], written, receipt };
    };

    // To a customer with a name: two of the dearer goods and one of the other, something let go by the cashier, and the coupon anybody may use.
    const before = stock();
    const coupon = rows(`select * from coupons where code = '${market}-TEST-01'`)[0];
    const pieces = [2, 1];
    const nets = goods.map((product, at) => pieces[at] * (product.price - product.off));
    const extra = goods[1].price < 100 ? coins(goods[1].price / 20) : Math.round(goods[1].price / 20);
    const off = Math.min((nets[0] + nets[1]) * Number(coupon.discount) / 100, Number(coupon.max_discount) || Infinity);
    const byHand = rung({ goods: goods[0].price * 2 + goods[1].price, discount: goods[0].off * 2 + goods[1].off, extra, coupon: off, tax: F.taxesOf(nets, off + extra).reduce((sum, tax) => sum + tax, 0) });
    await go(till, '/admin/pos');
    await quiet();
    await till.locator('.action-new-order').click().catch(() => {});
    await quiet();
    for (const [at, product] of goods.entries()) await pick(product, pieces[at]);
    await sellTo(customer.id);
    await letGo(extra, 'amount');
    await takeCoupon(coupon.code);
    const step = 10 ** Math.floor(Math.log10(byHand.total));
    const gives = Math.ceil(byHand.total / step) * step;
    const first = await ring('till', { gives });
    if (!check('the till: the sale is booked and paid', TILL, ['POS', 'paid', 'cash', customer.id], [first.row?.order_type, first.row?.payment_status, first.row?.payment_method, first.row?.customer_id], { note: `${first.row?.order_status} ${JSON.stringify(first.written)}` })) process.exit(1);
    check('the till: what the customer gets back', TILL, [gives, coins(gives - byHand.total)], [first.receipt.paid, first.receipt.change]);
    check('the till: the goods have left the shelf', TILL, [before[0] - 2, before[1] - 1], stock());
    await go(till, `/admin/orders/details/${first.row.id}`);
    await quiet();
    const onThePage = await receiptOn(till);
    await shot(till, `${market}-till-sale`);
    const page = await visitor(browser);
    page.setDefaultTimeout(WAIT);
    await S.signInOnTheSite(page, market, { email: customer.email });
    await S.open(page, `${S.shopOf(market)}/account-order-details?id=${first.row.id}`);
    await S.ready(page);
    const ofTheCustomer = await F.billOn(page);
    await shot(page, `${market}-till-sale-of-the-customer`);
    const invoice = F.billIn(market, await S.paperOf(page, market, first.row.id), { till: true });
    for (const [name, said] of Object.entries({ 'the bill of the till': first.written, 'the receipt': first.receipt, 'the page of the sale': onThePage, 'the page of the customer': ofTheCustomer, 'the invoice': invoice })) {
        check(`the till: the column of ${name} adds up`, TILL, said.total, column({ discount: 0, extra: 0, coupon: 0, ...said }));
    }
    check('the till: the lines are the same on the screen and on the paper, and make the goods without what is off them', TILL, [first.receipt.lines, coins(first.receipt.goods - first.receipt.discount)], [first.written.lines, coins(first.receipt.lines.reduce((sum, amount) => sum + amount, 0))]);
    const working = `${goods.map((product, at) => `${pieces[at]} × ${product.price}${product.off ? ` − ${pieces[at]} × ${product.off}` : ''}`).join(' + ')} − ${extra} let go by the cashier − coupon ${coupon.code} (${Number(coupon.discount)} %, at most ${Number(coupon.max_discount)}) + ${F.taxRate()} % tax`;
    F.beside({ market, check, about: [...TILL, ['GET', '/admin/orders/details/{id}'], ['GET', '/account-order-details'], ['GET', '/generate-invoice/1']], name: 'the till: cash, with a name', order: first.row.id, working, byHand, places: {
        'the bill of the till': paper(first.written), 'the receipt': paper(first.receipt), 'the page of the sale': paper(onThePage), 'the page of the customer': paper(ofTheCustomer), 'the invoice': paper(invoice), 'the database': paper(F.rowOf(first.row)) } });

    // To nobody, by card, with a tenth off the bill.
    const one = cut((goods[1].price - goods[1].off) * (1 + F.taxRate() / 100));
    const tenth = 3 * (goods[1].price - goods[1].off) / 10;
    await go(till, '/admin/pos');
    await quiet();
    await till.locator('.action-new-order').click().catch(() => {});
    await quiet();
    await pick(goods[1], 3);
    await sellTo(0);
    await letGo(10, 'percent');
    const second = await ring('till-card', { by: 'card' });
    await go(till, `/admin/orders/details/${second.row.id}`);
    await quiet();
    F.beside({ market, check, about: TILL, name: 'the till: by card, to nobody, a tenth off', order: second.row.id, working: `3 × ${goods[1].price}${goods[1].off ? ` − 3 × ${goods[1].off}` : ''} − a tenth of it`, byHand: rung({ goods: 3 * goods[1].price, discount: 3 * goods[1].off, extra: tenth, tax: 9 * tenth * F.taxRate() / 100 }), places: {
        'the bill of the till': paper(second.written), 'the receipt': paper(second.receipt), 'the page of the sale': paper(await receiptOn(till)), 'the database': paper(F.rowOf(second.row)) } });
    check('the till: the column of the receipt of a card adds up, and the bill says the same', TILL, [second.receipt.total, true], [column(second.receipt), ['goods', 'discount', 'extra', 'total'].every((part) => second.written[part] === second.receipt[part])]);
    check('the till: a card is taken for the whole of it', TILL, ['card', 'paid', 0], [second.row.payment_method, second.row.payment_status, second.receipt.change]);

    // Out of the wallet, and called off by the desk: the money goes back by itself, for the till took it.
    const [had, shelf] = [wallet(), stock()];
    if (had >= one) {
        await go(till, '/admin/pos');
        await quiet();
        await till.locator('.action-new-order').click().catch(() => {});
        await quiet();
        await pick(goods[1], 1);
        await sellTo(customer.id);
        const third = await ring('till-wallet', { by: 'wallet' });
        check('the till: the wallet pays the whole of it', TILL, ['wallet', coins(one), coins(had - one)], [third.row.payment_method, coins(third.row.order_amount), wallet()]);
        const said = await S.askPanel(till, `${BASE}/admin/orders/status`, { id: third.row.id, order_status: 'canceled' });
        check('the till: a sale out of the wallet that is called off gives the money and the goods back', [['POST', '/admin/orders/status']], ['canceled', had, shelf], [order(third.row.id).order_status, wallet(), stock()], { note: JSON.stringify(said).slice(0, 300) });
    } else console.log(`note  ${market} the customer has ${had} in the wallet, which buys nothing at the till`);

    // The first sale goes back. Its customer cannot ask for it on the website, handed over or not: the desk calls it off, the goods stand on the shelf again, and the cash is given back by hand.
    const purse = wallet();
    const shelfNow = stock();
    const said = await S.askPanel(till, `${BASE}/admin/orders/status`, { id: first.row.id, order_status: 'canceled' });
    await S.open(page, `${S.shopOf(market)}/account-order-details?id=${first.row.id}`);
    await S.ready(page);
    check('the till: a cash sale that is called off is closed, puts the goods back and leaves the wallet alone; the customer has no button for it', [['POST', '/admin/orders/status'], ['GET', '/account-order-details']],
        ['canceled', [shelfNow[0] + 2, shelfNow[1] + 1], purse, 0], [order(first.row.id).order_status, stock(), wallet(), await page.locator('[data-target^="#refundModal"]:visible, [data-target^="#refund"]:visible').count()], { note: JSON.stringify(said).slice(0, 120) });
    await go(till, `/admin/orders/details/${first.row.id}`);
    await quiet();
    await shot(till, `${market}-till-called-off`);

    check('the counter: nothing on the pages fails', TILL, [], [...new Set(broken)]);
    check('the books agree after the sales at the counter, but for what the wallet is cut by', TILL, [], S.missedByTheBooks(artisan('world:reconcile'), { isWhole: S.intoTheWallet(market).isWhole }));
    await browser.close();
    process.exit(faults().length ? 1 : 0);
})();
