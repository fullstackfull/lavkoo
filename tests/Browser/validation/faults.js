// What becomes of the orders when a part of the shop falls over while people are buying: customers of three markets order for cash again and again, the part is
// taken away for a moment, and afterwards every order is counted against what its customer was told. Run it through the world's own `w js faults.js`.
const { execFileSync, execSync } = require('child_process');
const fs = require('fs');
const { rows } = require('./lib');
const { signIn, buy } = require('./shopper');

const HOME = process.env.WORLD_HOME;
const pid = (name) => fs.readFileSync(`${HOME}/run/${name}.pid`, 'utf8').trim();
const DATABASE = fs.readFileSync(`${HOME}/world.env`, 'utf8').match(/^DB_DATABASE=(.+)$/m)[1];
const wait = (ms) => new Promise((done) => setTimeout(done, ms));
const sh = (command) => execSync(command, { stdio: 'pipe', shell: '/bin/bash' }).toString();
const quietly = (command) => { try { sh(command); } catch { /* the part may be gone already */ } };
const everyConnection = () => quietly(`mariadb -N -e "select concat('kill ', id, ';') from information_schema.processlist where user='${DATABASE}'" | mariadb -f 2>/dev/null`);

const FAULTS = {
    'nothing (to compare with)': [() => {}, () => {}],
    'the database drops every connection for two seconds': [async () => { for (let time = 0; time < 20; time++) { everyConnection(); await wait(100); } }, () => {}],
    'the processes that answer are killed': [() => quietly(`pkill -KILL -P ${pid('fpm')}`), () => {}],
    'the cache stops answering for three seconds': [async () => { sh(`kill -STOP ${pid('redis')}`); await wait(3000); }, () => sh(`kill -CONT ${pid('redis')}`)],
    'the mail and the outside services are gone': [async () => { sh(`kill -STOP ${pid('outside')}`); await wait(4000); }, () => sh(`kill -CONT ${pid('outside')}`)],
    'the background workers are killed in the middle of their work': [() => { quietly(`kill -KILL ${pid('worker-1')}`); quietly(`kill -KILL ${pid('worker-2')}`); }, () => {}],
};

(async () => {
    const only = process.argv[2];
    const customers = [];
    for (const market of ['KW', 'AE', 'SA']) for (const number of Array.from({ length: Number(process.env.BUYERS || 2) }, (_, place) => place + 1)) customers.push({ market, token: await signIn(market, `customer${number}`) });
    const count = () => Number(rows('select count(*) as n from orders')[0].n);
    for (const [name, [take, give]] of Object.entries(FAULTS)) {
        if (only && !name.includes(only)) continue;
        const [last] = rows('select coalesce(max(id),0) as id from orders');
        const told = [], other = {};
        let going = true;
        const people = customers.map(async ({ market, token }) => {
            while (going) {
                const answer = await buy(market, token).catch((error) => ({ orders: [], step: 'line', answer: error.cause?.code || error.message.slice(0, 80) }));
                answer.orders.forEach((id) => told.push(Number(id)));
                if (!answer.orders.length) { const said = `${answer.step}: ${String(answer.answer).slice(0, 90)}`; other[said] = (other[said] || 0) + 1; }
            }
        });
        await wait(3000);
        await take();
        await give();
        await wait(6000);
        const lateAt = told.length;
        await wait(3000);
        going = false;
        await Promise.all(people);
        const made = rows(`select id, order_amount, (select count(*) from order_details where order_id = orders.id) as 'lines' from orders where id > ${last.id}`);
        const ids = made.map(({ id }) => Number(id));
        console.log(JSON.stringify({
            fault: name, toldOfAnOrder: told.length, ordersMade: ids.length, toldButNotMade: told.filter((id) => !ids.includes(id)).length, madeButNotTold: ids.filter((id) => !told.includes(id)).length,
            withoutGoods: made.filter((order) => Number(order.lines) === 0).length, buyingAgainAfterwards: told.length > lateAt, refusals: other,
        }));
    }
    console.log(sh(`${process.env.WORLD_ARTISAN} world:reconcile 2>&1 | tail -4`).trim());
})();
