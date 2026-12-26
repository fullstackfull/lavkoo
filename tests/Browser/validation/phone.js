// The platform administration of the phone, as its app asks it: an account, its second factor, and a request.
const { createHmac } = require('crypto');
const { BASE, PASSWORD, artisan } = require('./lib');
const { picture } = require('./pictures');

const API = '/api/platform-admin/v1';

const phone = async (token, method, address, body) => {
    const isForm = body instanceof FormData;
    const headers = { Accept: 'application/json', 'Accept-Language': 'en', ...(token && { Authorization: `Bearer ${token}` }), ...(body && !isForm && { 'Content-Type': 'application/json' }) };
    const answer = await fetch(BASE + API + address, { method, redirect: 'manual', headers, body: body && !isForm ? JSON.stringify(body) : body });
    const text = await answer.text();
    let said;
    try { said = JSON.parse(text); } catch { said = { text: text.slice(0, 200) }; }

    return { status: answer.status, said, data: said.data, code: said.errors?.[0]?.code ?? null, reason: said.errors?.[0]?.reason ?? null };
};

const digits = (secret, at = Date.now()) => {
    const bits = [...secret].map((letter) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(letter).toString(2).padStart(5, '0')).join('');
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(at / 30000)));
    const sum = createHmac('sha1', Buffer.from(bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)))).update(counter).digest();
    const from = sum[19] & 15;

    return String((sum.readUInt32BE(from) & 0x7fffffff) % 1000000).padStart(6, '0');
};

const grant = (admin, ...options) => artisan('gcc:platform-admin:grant', String(admin), ...options);
const enrol = (admin) => {
    const said = artisan('gcc:platform-admin:mfa:enroll', String(admin), '--replace');
    const secret = said.match(/Secret \(base32\): (\w+)/)?.[1];
    if (!secret) throw new Error(`no second factor: ${said.slice(0, 300)}`);
    artisan('gcc:platform-admin:mfa:confirm', String(admin), digits(secret, Date.now() - 30000));

    return said.match(/\b[a-z0-9]{5}-[a-z0-9]{5}\b/g);
};

/** Signs in with a password and a recovery code, and keeps the codes that are left for the acts that ask again. */
const operator = async (email, codes) => {
    const door = await phone(null, 'POST', '/auth/login', { email, password: PASSWORD, device_name: 'A phone of the test world' });
    const opened = await phone(null, 'POST', '/auth/mfa', { challenge: door.data?.challenge, recovery_code: codes.shift() });

    return { door, opened, token: opened.data?.token, prove: async () => (await phone(opened.data?.token, 'POST', '/auth/step-up', { recovery_code: codes.shift() })).status };
};

const form = (fields) => Object.entries(fields).reduce((all, [name, value]) => { value instanceof Blob ? all.append(name, value, 'picture.png') : all.append(name, value); return all; }, new FormData());
const image = (side = 1000) => new Blob([picture(side)], { type: 'image/png' });

module.exports = { API, phone, form, image, grant, enrol, operator };
