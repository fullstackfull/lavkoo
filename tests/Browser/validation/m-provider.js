// A card provider that does as it is told, in place of PayTabs, on 127.0.0.1: it takes, refuses, says nothing, is slow, breaks off, or answers what is no answer.
const crypto = require('crypto');
const http = require('http');
const { BASE } = require('./lib');
const t = require('./m-together');

const sales = new Map();
let behaviour = 'takes';
let asked = [];
const PAGES = { broken: '{"tran_ref": "TS', empty: '', page: '<html><title>502 Bad Gateway</title></html>', words: '"later"' };

const server = http.createServer((request, answer) => {
    let text = '';
    request.on('data', (part) => { text += part; });
    request.on('end', () => {
        const body = JSON.parse(text || '{}');
        const starts = request.url.endsWith('/payment/request');
        asked.push({ url: request.url, body, at: Date.now(), behaviour });
        const [how, wait] = behaviour.split(':');
        const say = (status, content) => { answer.writeHead(status, { 'Content-Type': 'application/json', Connection: 'close' }); answer.end(content); };
        if (how === 'cuts') return request.socket.destroy();
        if (how === 'fails') return say(500, '{"code":1,"message":"Internal error"}');
        if (how === 'denies') return say(401, '{"code":1,"message":"Authentication failed. Check authentication header."}');
        if (PAGES[how] !== undefined) return say(200, PAGES[how]);
        const reply = () => {
            if (starts) {
                const reference = `TST${crypto.randomBytes(6).toString('hex').toUpperCase()}`;
                sales.set(reference, { ...body, letter: null });

                return say(200, JSON.stringify({ tran_ref: reference, redirect_url: `http://127.0.0.1:${server.address().port}/page/${reference}` }));
            }
            const sale = sales.get(body.tran_ref);
            if (!sale) return say(404, '{}');
            const amount = String(how === 'less' ? Number(sale.cart_amount) / 2 : sale.cart_amount);
            const letter = { takes: 'A', less: 'A', refuses: 'D', waits: 'P', slow: 'A' }[how] || 'A';

            return say(200, JSON.stringify({
                tran_ref: body.tran_ref, tran_type: 'Sale', cart_id: sale.cart_id, cart_currency: sale.cart_currency, cart_amount: amount, tran_currency: sale.cart_currency, tran_total: amount,
                payment_result: { response_status: letter, response_code: '831000', response_message: letter === 'A' ? 'Authorised' : 'Declined' },
            }));
        };
        return how === 'slow' ? setTimeout(reply, Number(wait || 40) * 1000) : reply();
    });
});

let key;
let kept;
// The programs of a world reach the ten ports from its own on and nothing else (scripts/staging-world/lib.sh); the eighth is free.
/** Every market is given a provider at this address until `close()`: the row of the gateway is the only place its address stands. */
const open = async () => {
    await new Promise((resolve) => server.listen(Number(new URL(BASE).port) + 7, '127.0.0.1', resolve));
    kept = t.one("select test_values from addon_settings where key_name='paytabs'");
    const values = JSON.parse(kept);
    key = values.server_key;
    t.write(`update addon_settings set test_values='${JSON.stringify({ ...values, base_url: `http://127.0.0.1:${server.address().port}` })}' where key_name='paytabs'`);
    t.artisan('cache:clear');
};
const close = () => { t.write(`update addon_settings set test_values='${kept}' where key_name='paytabs'`); t.artisan('cache:clear'); server.close(); };

const sign = (content) => crypto.createHmac('sha256', key).update(content).digest('hex');
/** What the browser of the customer brings back, and what the provider's own server sends. */
const form = (payment, letter = 'A') => {
    const fields = { cartId: payment.id, respMessage: 'Said', respStatus: letter, tranRef: payment.reference };
    const text = new URLSearchParams(Object.entries(fields).sort()).toString();

    return { method: 'POST', address: payment.back, body: new URLSearchParams({ ...fields, signature: sign(text) }).toString() };
};
const notification = (payment, letter = 'A') => {
    const body = { tran_ref: payment.reference, cart_id: payment.id, payment_result: { response_status: letter } };

    return { method: 'POST', address: payment.back, body, headers: { Signature: sign(JSON.stringify(body)) } };
};

/** From "pay" in the app to the page of the provider, or the refusal of the shop. */
const start = async (who, fields = {}, address = '/digital-payment') => {
    const [begun] = await t.together([t.appRequest(who.market, who.token, 'POST', address, {
        customer_id: who.id, is_guest: 0, address_id: who.address, billing_address_id: who.address, payment_method: 'paytabs', payment_platform: 'app', payment_request_from: 'app', ...fields,
    })]);
    const link = begun.said?.redirect_link;
    if (!link) return { begun };
    const page = await fetch(link, { redirect: 'manual' });
    const reference = (page.headers.get('location') || '').split('/page/')[1];

    const back = reference ? new URL(sales.get(reference).return) : null;

    return { begun, page, id: new URL(link).searchParams.get('payment_id'), reference, amount: reference && sales.get(reference).cart_amount, back: back && back.pathname + back.search };
};

module.exports = { open, close, start, form, notification, behave: (word) => { behaviour = word; }, asked: () => asked, forget: () => { asked = []; } };
