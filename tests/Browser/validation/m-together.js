// Requests that arrive at one moment. Each one is written to a connection of its own up to its last byte; when all of them stand ready the last bytes go out in one go, so the
// server's processes start on them together. What came of it is read from the database of the world, which is the one named in its own settings.
const { execFileSync } = require('child_process');
const fs = require('fs');
const net = require('net');
const path = require('path');
const { BASE, PASSWORD } = require('./lib');

const HOME = path.dirname(process.env.WORLD_ARTISAN || '');
const DATABASE = fs.readFileSync(path.join(HOME, 'world.env'), 'utf8').match(/^LAVKOO_TEST_WORLD=(lavkoo_\w+)$/m)[1];

/** Rows of the database, each an object of texts. NULL is null. */
const rows = (sql) => {
    const [head, ...lines] = execFileSync('mysql', [DATABASE, '--batch', '--raw', '-e', sql]).toString().split('\n').slice(0, -1);
    const names = (head || '').split('\t');

    return lines.map((line) => Object.fromEntries(line.split('\t').map((value, at) => [names[at], value === 'NULL' ? null : value])));
};
const one = (sql) => { const [row] = rows(sql); return row ? Object.values(row)[0] : null; };
const write = (sql) => execFileSync('mysql', [DATABASE, '-e', sql]);

const requestText = ({ method = 'GET', address, headers = {}, body }) => {
    const isForm = typeof body === 'string';
    const text = body === undefined ? '' : isForm ? body : JSON.stringify(body);

    return [`${method} ${address} HTTP/1.1`, `Host: ${new URL(BASE).host}`, 'Connection: close', 'Accept: application/json',
        ...(body === undefined ? [] : [`Content-Type: ${isForm ? 'application/x-www-form-urlencoded' : 'application/json'}`]), `Content-Length: ${Buffer.byteLength(text)}`,
        ...Object.entries(headers).map(([name, value]) => `${name}: ${value}`), '', text].join('\r\n');
};

const answerOf = (raw, tookMs) => {
    const said = raw.toString();
    const headEnds = said.indexOf('\r\n\r\n');
    const head = said.slice(0, headEnds);
    let body = said.slice(headEnds + 4);
    if (/transfer-encoding: chunked/i.test(head)) body = body.replace(/(^|\r\n)[0-9a-f]+\r\n/gi, '').replace(/\r\n$/, '');
    let content = body;
    try { content = JSON.parse(body); } catch { content = body.slice(0, 300); }

    return { status: Number(head.split(' ')[1]), location: (head.match(/^location: (.*)$/im) || [])[1], said: content, tookMs };
};

/** Every request at once. `after` of a request holds its last byte back by so many milliseconds more. */
const together = async (requests) => {
    const ready = await Promise.all(requests.map((request) => new Promise((resolve, reject) => {
        const text = Buffer.from(requestText(request));
        const socket = net.connect(Number(new URL(BASE).port), '127.0.0.1', () => {
            socket.setNoDelay(true);
            socket.write(text.subarray(0, -1), () => resolve({ socket, last: text.subarray(-1), after: request.after || 0 }));
        });
        socket.on('error', reject);
    })));
    await new Promise((resolve) => setTimeout(resolve, 60));

    return Promise.all(ready.map(({ socket, last, after }, at) => new Promise((resolve, reject) => {
        const parts = [];
        let started = 0;
        socket.on('data', (part) => parts.push(part));
        socket.on('end', () => resolve({ ...answerOf(Buffer.concat(parts), Date.now() - started), asked: [requests[at].method || 'GET', requests[at].address] }));
        socket.on('error', reject);
        const letGo = () => { started = Date.now(); socket.write(last); };
        after ? setTimeout(letGo, after) : letGo();
    })));
};

/** One request of the app of a customer, ready to be sent with others. */
const appRequest = (market, token, method, address, body, headers = {}) => ({
    method, address: `/api/v1${address}`, body, headers: { 'X-Storefront': market, ...(token ? { Authorization: `Bearer ${token}` } : {}), ...headers },
});
const sellerRequest = (token, method, address, body, headers = {}) => ({ method, address: `/api/v3/seller${address}`, body, headers: { Authorization: `Bearer ${token}`, ...headers } });

/** Deadlocks and waits for a lock since the server started. */
const lockCounts = () => Object.fromEntries(rows("show global status where Variable_name in ('Innodb_deadlocks','Innodb_row_lock_waits','Innodb_row_lock_time')").map((row) => [row.Variable_name, Number(row.Value)]));

const artisan = (...words) => {
    try { return execFileSync(path.join(HOME, 'w'), ['artisan', ...words], { stdio: ['ignore', 'pipe', 'pipe'] }).toString(); } catch (failed) { return `${failed.stdout}${failed.stderr}`; }
};
const differences = () => Number((artisan('world:reconcile').match(/Differences: (\d+)/) || [])[1] ?? NaN);

const tally = (answers) => Object.entries(answers.reduce((counted, { status, said }) => {
    const words = `${status} ${said?.message || said?.messages || said?.errors?.[0]?.message || (typeof said === 'string' ? said.replace(/\s+/g, ' ').slice(0, 90) : '')}`.trim();
    return { ...counted, [words]: (counted[words] || 0) + 1 };
}, {})).map(([words, times]) => `${times}x ${words}`).join(' | ');

module.exports = { HOME, DATABASE, PASSWORD, rows, one, write, together, appRequest, sellerRequest, lockCounts, artisan, differences, tally };
