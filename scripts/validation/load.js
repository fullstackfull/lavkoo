// How a test world stands under many visitors at once. Reads only, and only a world on this machine:
//   node scripts/validation/load.js http://127.0.0.1:8420 4,16,48 15 [web|api|all]
// Each visitor comes from an address of its own (127.0.1.x), as visitors do, so the limits per address are the ones a person meets.
const http = require('http');
const [base = 'http://127.0.0.1:8420', steps = '4,16,48', seconds = '15', kind = 'all'] = process.argv.slice(2);
const { hostname, port } = new URL(base);
if (!/^127\./.test(hostname)) throw new Error('only a test world on this machine');

const MARKETS = (process.env.MARKETS || 'SA,AE,KW,QA,BH,OM,EG,SY').split(',');
const agent = new http.Agent({ keepAlive: false, maxSockets: Infinity });
const ask = (path, { from, headers = {} }) => new Promise(answer => {
  const began = process.hrtime.bigint();
  const done = status => answer({ status, ms: Number(process.hrtime.bigint() - began) / 1e6, body });
  let body = '';
  const request = http.get({ hostname, port, path, agent, localAddress: from, headers, timeout: 60000 }, reply => {
    reply.on('data', part => { if (body.length < 400000) body += part; });
    reply.on('end', () => done(reply.statusCode));
  });
  request.on('timeout', () => request.destroy(new Error('timeout')));
  request.on('error', error => done(error.message === 'timeout' ? 'timeout' : error.code || 'error'));
});
const pick = list => list[Math.floor(Math.random() * list.length)];
const at = (list, share) => list.length ? list[Math.min(list.length - 1, Math.floor(list.length * share))] : 0;

(async () => {
  const subjects = {};
  for (const market of MARKETS) {
    const reply = await ask('/api/v1/products/latest?limit=20&offset=1&guest_id=1', { from: '127.0.1.1', headers: { 'X-Storefront': market, lang: 'en' } });
    let products = [];
    try { products = JSON.parse(reply.body).products || []; } catch { /* counted below as a market with no products */ }
    subjects[market] = products.map(product => ({ slug: product.slug, id: product.id }));
  }
  console.log('products to look at:', MARKETS.map(market => `${market} ${subjects[market].length}`).join(' '));

  const asks = {
    web: [
      ['home', 3, () => '/'],
      ['list', 3, () => `/products?data_from=${pick(['latest', 'best-selling', 'top-rated'])}&page=${pick([1, 2, 3])}`],
      ['search', 1, () => `/products?name=${pick(['serum', 'cream', 'oil', 'mask'])}&data_from=search&page=1`],
      ['product', 4, market => subjects[market].length ? `/product/${pick(subjects[market]).slug}` : '/'],
      ['basket', 1, () => '/shop-cart'],
    ],
    api: [
      ['api config', 1, () => '/api/v1/config'],
      ['api latest', 3, () => `/api/v1/products/latest?limit=10&offset=${pick([1, 2, 3])}&guest_id=1`],
      ['api categories', 1, () => '/api/v1/categories?guest_id=1'],
      ['api details', 3, market => subjects[market].length ? `/api/v1/products/details/${pick(subjects[market]).slug}?guest_id=1` : '/api/v1/config'],
    ],
  };
  const mix = (kind === 'all' ? [...asks.web, ...asks.api] : asks[kind]).flatMap(([name, weight, path]) => Array(weight).fill({ name, path }));

  for (const visitors of steps.split(',').map(Number)) {
    const seen = {}, statuses = {};
    const until = Date.now() + Number(seconds) * 1000;
    let count = 0;
    const began = Date.now();
    await Promise.all(Array.from({ length: visitors }, async (_, number) => {
      const from = `127.0.${1 + Math.floor(number / 250)}.${2 + number % 250}`;
      const market = MARKETS[number % MARKETS.length];
      while (Date.now() < until) {
        const { name, path } = pick(mix);
        const headers = { lang: number % 2 ? 'sa' : 'en', 'X-Storefront': market, Cookie: `storefront=${market}`, 'User-Agent': 'lavkoo-load' };
        const address = name.startsWith('api') || !process.env.PATHS || market === 'SA' ? path(market) : `/${market.toLowerCase()}${path(market)}`;
        const reply = await ask(address, { from, headers });
        count++;
        (seen[name] ||= []).push(reply.ms);
        statuses[reply.status] = (statuses[reply.status] || 0) + 1;
        if (reply.status !== 200 && !(statuses.examples ||= []).some(example => example.startsWith(`${reply.status} ${name}`)) && statuses.examples.length < 6) statuses.examples.push(`${reply.status} ${name} ${address}`);
      }
    }));
    const all = Object.values(seen).flat().sort((a, b) => a - b);
    const { examples = [], ...codes } = statuses;
    console.log(JSON.stringify({ visitors, asked: count, perSecond: +(count / ((Date.now() - began) / 1000)).toFixed(1), codes, p50: Math.round(at(all, .5)), p95: Math.round(at(all, .95)), max: Math.round(at(all, 1)) }));
    console.log('   ' + Object.entries(seen).map(([name, times]) => { times.sort((a, b) => a - b); return `${name} ${Math.round(at(times, .5))}/${Math.round(at(times, .95))}`; }).join(' | '));
    if (examples.length) console.log('   ' + examples.join('\n   '));
  }
})();
