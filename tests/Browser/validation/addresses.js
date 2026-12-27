// What the scripts that ask one address after another share: each address is sent what its page sends by whoever is signed in, and what the database holds afterwards
// (or what the answer carries) is what counts.
const { BASE, PASSWORD, rows, judge } = require('./lib');
const { picture } = require('./pictures');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

const words = (name) => process.argv.find((word) => word.startsWith(`--${name}=`))?.slice(name.length + 3).split(',');

module.exports = ({ script, market, role, home }) => {
    const [only, steps] = [words('only'), words('steps')];
    const { check, faults, count } = judge(script, { market, role });
    const one = (question) => { const [row] = rows(question); return row ? Object.values(row)[0] : null; };
    const aPicture = { name: 'tick.png', mimeType: 'image/png', buffer: picture(300) };
    /** Puts a row there for the address to work on, and answers its id. */
    const made = (table, values) => {
        rows(`INSERT INTO ${table} (${Object.keys(values).map((name) => `\`${name}\``).join(',')}) VALUES (${Object.values(values).map((value) => (value === null ? 'NULL' : value === 'NOW()' ? value : `'${String(value).replace(/'/g, "''")}'`)).join(',')})`);

        return one(`SELECT MAX(id) FROM ${table}`);
    };
    const there = (table, id) => Number(one(`SELECT COUNT(*) FROM ${table} WHERE id=${id}`));
    let page;
    let token;
    /** The page of whoever is signed in; its token goes with every address asked. */
    const use = async (signedIn) => {
        page = signedIn;
        await page.goto(BASE + home, { waitUntil: 'domcontentloaded' });
        token = await page.locator('meta[name="_token"], meta[name="csrf-token"]').first().getAttribute('content');

        return page;
    };

    const send = async (method, address, fields = {}, { asked = false } = {}) => {
        const form = new FormData();
        for (const [name, value] of Object.entries({ _token: token, _method: method, step_up_password: PASSWORD, ...fields })) {
            for (const item of Array.isArray(value) ? value : [value]) {
                form.append(name, item?.buffer ? new File([item.buffer], item.name, { type: item.mimeType }) : String(item));
            }
        }
        const reply = await page.request.fetch(`${BASE}${address}`, {
            method: method === 'GET' ? 'GET' : 'POST', timeout: 60000, maxRedirects: 5, headers: { 'X-CSRF-TOKEN': token, Referer: `${BASE}${home}`, ...(asked ? { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } : {}) },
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
        const wanted = await known(word);

        return { status, isASheet: body.subarray(0, 2).toString() === 'PK', holds: wordsOf(body).toLowerCase().includes(escaped(wanted).toLowerCase()) };
    });
    /** What the database holds for the page to show: nothing at all would be found on any page, so it is a fault of the question. */
    const known = async (word) => {
        const wanted = await word();
        if (wanted === null || wanted === undefined || ['', 'NULL', 'undefined'].includes(String(wanted))) throw new Error('the database holds nothing to look for');

        return String(wanted);
    };
    /** A page of the panel draws what only it holds. */
    const draws = (id, scenario, address, word) => step(id, scenario, { status: 200, holds: true }, async () => {
        const { status, text } = await send('GET', address);
        const wanted = await known(word);

        return { status, holds: text.includes(wanted) || text.includes(escaped(wanted)) };
    });
    const now = { created_at: 'NOW()', updated_at: 'NOW()' };
    /** What a request of the page answers with holds what the database holds. */
    const holds = (id, scenario, address, word) => step(id, scenario, { status: 200, holds: true }, async () => {
        const { status, text, json } = await send('GET', address);
        const said = json ? JSON.stringify(json) : text;
        const wanted = await known(word);

        return { status, holds: [wanted, escaped(wanted), JSON.stringify(wanted).slice(1, -1), JSON.stringify(escaped(wanted)).slice(1, -1)].some((one) => said.includes(one)) };
    });
    const go = async (groups) => {
        for (const [name, run] of Object.entries(groups)) if (!only || only.includes(name)) { try { await run(); } catch (fault) { console.log(`STOPPED ${name}: ${fault.message.split('\n')[0]}`); process.exitCode = 1; } }
        console.log(`${count()} checks, ${faults().length} faults`);
        process.exit(faults().length || process.exitCode ? 1 : 0);
    };

    return { one, made, there, use, send, step, removes, wordsOf, escaped, sheet, draws, holds, now, aPicture, run: go };
};
