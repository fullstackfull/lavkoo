// The parts of an order as each place says them - the basket, the page of the payment, the page of the order, the invoice, the app, the row in the database - beside the sum worked out by
// hand from the price list and from what was promised. A place that knows nothing of a part yet, as the basket of a coupon, says nothing of it here either.
//
// Every journey of a shop of one country adds its orders to one table per market, `figures-<market>.md` beside the pictures; walked again, an order takes the place of its own.
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { SHOTS, rows } = require('./lib');
const { OF, amounts } = require('./shopper');

/** What is taken off one piece, to the last digit: 5 % of 7.870 is 0.3935, and two pieces are 0.787 cheaper. The shop writes whole coins once for each line, so a sum is cut there and not at the piece. */
const offOf = (product) => Number((['percent', 'percentage'].includes(product.discount_type) ? Number(product.unit_price) * Number(product.discount) / 100 : Number(product.discount)).toFixed(8));

/** What the shop adds to so many of a hundred of its goods: nothing where its prices hold the tax already. */
const taxRate = () => { const [set] = rows('select tax_ids, is_included from system_tax_setups where is_active = 1 and is_default = 1'); return !set || Number(set.is_included) ? 0 : Number(rows(`select sum(tax_rate) as rate from taxes where is_active = 1 and id in (${JSON.parse(set.tax_ids ?? '[0]').map(Number).join() || 0})`)[0].rate ?? 0); };
/** The tax of each line, to the last digit: of what it costs once its own part of the coupon is off. */
const taxesOf = (nets, off = 0) => { const all = nets.reduce((sum, net) => sum + net, 0); return nets.map((net) => taxRate() / 100 * (net - off * net / all)); };

const PARTS = { goods: 'the goods', discount: 'off the goods', extra: 'off at the till', coupon: 'the coupon', referral: 'the invitation', tax: 'the tax', shipping: 'the sending', total: 'together' };
/** The words the shop writes before each part of its receipt, in the languages the walks read. */
const WORDS = {
    goods: ['سعر المنتج', 'item price', "prix de l'article", 'prezzo articolo'], discount: ['خصم المنتج', 'item discount', "remise sur l'article", 'sconto articolo'], extra: ['خصم إضافي', 'extra discount', 'remise supplémentaire', 'sconto extra'], coupon: ['خصم الكوبون', 'coupon discount', 'remise du code promo', 'sconto coupon'],
    referral: ['خصم الدعوة', 'referral discount', 'remise de parrainage', 'sconto invito'], tax: ['الضريبة', 'tax', 'taxe', 'imposta'], shipping: ['الشحن', 'shipping', 'livraison', 'spedizione'],
};
const marks = Object.fromEntries(Object.entries(OF).map(([market, { currency }]) => [market, currency === 'EUR' ? '€' : currency]));
const cents = (market, amount) => Number((Math.abs(Number(amount)) + 1e-9).toFixed(OF[market].decimals));

/** The paper on the page of the order, for its customer and for whoever looked it up with its number and a phone. */
const billOn = async (page) => {
    const lines = await page.locator('.lk-bill dl').first().locator('.lk-receipt__line').evaluateAll((all) => all.map((line) => [line.querySelector('dt').innerText.trim().toLowerCase(), line.querySelector('dd').innerText]));
    const said = { total: amounts(await page.locator('.lk-bill .lk-receipt__sum').first().innerText()).at(-1) };
    for (const [part, words] of Object.entries(WORDS)) {
        const line = lines.find(([word]) => words.includes(word));
        if (line) said[part] = amounts(line[1]).at(-1);
    }

    return said;
};

/** The sums at the foot of the invoice, which always stand in the same order: read by their place, for the letters of an Arabic paper come out of a PDF in no order at all. */
const billIn = (market, file, { referral = false, till = false } = {}) => {
    const text = execFileSync('pdftotext', ['-layout', file, '-']).toString();
    const mark = marks[market];
    // The mark stands on one side of every amount of the paper. On its other side the number of the line may stand, which is no amount.
    const readBy = (pattern) => [...text.matchAll(new RegExp(pattern, 'g'))].map(([, amount]) => Number(amount.replaceAll(',', '')));
    const before = readBy(`${mark}\\s*-?([\\d,]+(?:\\.\\d+)?)`);
    const said = before.length ? before : readBy(`-?([\\d,]+(?:\\.\\d+)?)\\s*${mark}`);
    const parts = ['goods', 'discount', ...(till ? ['extra'] : []), 'subtotal', 'coupon', ...(referral ? ['referral'] : []), 'tax', ...(till ? [] : ['shipping']), 'total', ...(till ? ['paid', 'change'] : [])];

    return Object.fromEntries(parts.map((part, place) => [part, said[said.length - parts.length + place]]).filter(([part]) => part in PARTS));
};

const rowOf = (order) => {
    const [lines] = rows(`select sum(qty * price) as goods, sum(discount) as discount from order_details where order_id = ${order.id}`);
    // What a cashier lets go is kept as it was typed: an amount, or so many of a hundred.
    const extra = order.extra_discount_type === 'percent' ? (lines.goods - lines.discount) * order.extra_discount / 100 : order.extra_discount;

    return { goods: lines.goods, discount: lines.discount, extra, coupon: order.discount_amount, referral: order.refer_and_earn_discount, tax: order.total_tax_amount, shipping: order.shipping_cost, total: order.order_amount };
};

/** What the parts make: whoever works it out by hand gives the parts and not the sum. */
const together = (parts) => ({ ...parts, total: ['goods', 'tax', 'shipping'].reduce((sum, part) => sum + Number(parts[part] ?? 0), 0) - ['discount', 'extra', 'coupon', 'referral'].reduce((sum, part) => sum + Number(parts[part] ?? 0), 0) });

/** Puts what everybody says beside what was worked out by hand, one judgement per place, and keeps the table. A place that cuts a figure where the others round it brings its own `cut`. */
const beside = ({ market, check, about, name, order, byHand, places, working }) => {
    const parts = Object.keys(PARTS).filter((part) => [byHand, ...Object.values(places)].some((said) => cents(market, said?.[part] ?? 0) !== 0) || part === 'total');
    for (const [place, said] of Object.entries(places)) {
        // The receipt leaves out what is nothing, and a place that asks for a part that is due has to say it.
        const known = parts.filter((part) => said.silentOn === undefined || !said.silentOn.includes(part));
        check(`${name}: ${place} says what was worked out by hand`, about, Object.fromEntries(known.map((part) => [part, (said.cut ?? ((amount) => cents(market, amount)))(byHand[part] ?? 0, part)])), Object.fromEntries(known.map((part) => [part, cents(market, said[part] ?? 0)])));
    }
    const file = path.join(SHOTS, `figures-${market}.json`);
    const kept = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {};
    kept[name] = { order, working, parts, byHand, places };
    fs.writeFileSync(file, JSON.stringify(kept, null, 1));
    const written = (amount) => cents(market, amount).toLocaleString('en-US', { minimumFractionDigits: OF[market].decimals });
    fs.writeFileSync(path.join(SHOTS, `figures-${market}.md`), `The figures of ${OF[market].country}, in ${marks[market]}\n` + Object.entries(kept).map(([title, table]) => `\n### ${title} (order ${table.order})\n\n${table.working ? `By hand: ${table.working}\n\n` : ''}`
        + `| | by hand | ${Object.keys(table.places).join(' | ')} |\n|---|${'---:|'.repeat(1 + Object.keys(table.places).length)}\n`
        + table.parts.map((part) => `| ${PARTS[part]} | ${written(table.byHand[part] ?? 0)} | ${Object.values(table.places).map((said) => (said.silentOn?.includes(part) ? '–' : written(said[part] ?? 0))).join(' | ')} |`).join('\n') + '\n').join(''));
};

module.exports = { taxRate, taxesOf, offOf, billOn, billIn, rowOf, together, beside };
