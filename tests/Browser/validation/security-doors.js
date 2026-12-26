// Every address of the platform asked by nobody, by a customer and by a shop: which of them is not refused. Parts a, b and c.
// WORLD_ROUTES is what `w artisan route:list --json` answered, kept in a file. Only a world of this machine is asked.
const { BASE, PASSWORD } = require('./lib');
const routes = JSON.parse(require('fs').readFileSync(process.env.WORLD_ROUTES));
const mw = (r, w) => r.middleware.some((m) => m.includes(w));
const post = async (u, b, h = {}) => { const a = await fetch(BASE + u, { method: 'POST', headers: { 'content-type': 'application/json', accept: 'application/json', ...h }, body: JSON.stringify(b), redirect: 'manual' }); const t = await a.text(); try { return [a.status, JSON.parse(t)]; } catch { return [a.status, t.slice(0, 200)]; } };
const session = async (loginPage, form, address) => { // cookie session of a panel
  const jar = {}; const keep = (a) => a.headers.getSetCookie().forEach((c) => { const [k, v] = c.split(';')[0].split(/=(.*)/s); jar[k] = v; });
  const head = () => ({ cookie: Object.entries(jar).map(([k, v]) => `${k}=${v}`).join('; ') });
  let a = await fetch(BASE + loginPage, { redirect: 'manual' }); keep(a); const t = await a.text(); const token = (t.match(/name="_token"[^>]*value="([^"]+)"/) || t.match(/csrf-token" content="([^"]+)"/) || [])[1];
  a = await fetch(BASE + address, { method: 'POST', headers: { ...head(), 'content-type': 'application/x-www-form-urlencoded', accept: 'application/json' }, body: new URLSearchParams({ _token: token, ...form }), redirect: 'manual' }); keep(a);
  return { head: head(), said: `${a.status} ${(await a.text()).slice(0, 90)}`, token };
};
const ask = async (r, headers, base = {}) => {
  const uri = '/' + r.uri.replace(/\{[^}]+\?\}/g, '').replace(/\{[^}]+\}/g, '1').replace(/\/+$/, '');
  const method = r.method.split('|')[0];
  try { const a = await fetch(BASE + uri, { method, redirect: 'manual', headers: { accept: 'application/json', 'content-type': 'application/json', ...headers }, body: ['GET', 'HEAD'].includes(method) ? undefined : JSON.stringify(base) }); const t = await a.text(); return { uri, method, status: a.status, to: a.headers.get('location') || '', body: t.slice(0, 120).replace(/\s+/g, ' ') }; } catch (e) { return { uri, method, status: 0, body: String(e.cause || e) }; }
};
const all = async (list, headers, base) => { const out = []; let i = 0; await Promise.all(Array.from({ length: 12 }, async () => { while (i < list.length) { const r = list[i++]; out.push({ r, ...(await ask(r, headers, base)) }); } })); return out; };
const refused = (x) => [401, 403, 419, 404, 405, 429].includes(x.status) || (x.status >= 300 && x.status < 400 && /login|auth|\/$/.test(x.to));
const tell = (name, out) => { const open = out.filter((x) => !refused(x)); const count = {}; out.forEach((x) => { count[x.status] = (count[x.status] || 0) + 1; }); console.log(`\n== ${name}: ${out.length} asked, ${open.length} not refused`, JSON.stringify(count)); open.slice(0, 25).forEach((x) => console.log(`  ${x.status} ${x.method} ${x.uri} -> ${x.to.slice(-50)} ${x.body.slice(0, 100)}`)); };
(async () => {
  const admin = routes.filter((r) => mw(r, 'AdminMiddleware')); const vendor = routes.filter((r) => mw(r, 'SellerMiddleware'));
  const sellerApi = routes.filter((r) => mw(r, 'SellerApiAuth')); const phone = routes.filter((r) => mw(r, 'AuthenticatePlatformAdmin'));
  const rider = routes.filter((r) => mw(r, 'DeliveryManAuth')); const customer = routes.filter((r) => mw(r, 'Authenticate:api'));
  const [, c] = await post('/api/v1/auth/login', { email_or_phone: 'customer1.kw@world.test', password: PASSWORD, type: 'email', guest_id: 1 }, { 'X-Storefront': 'KW' });
  const [, s] = await post('/api/v3/seller/auth/login', { email: 'seller1.kw@world.test', password: PASSWORD });
  const v = await session('/vendor/auth/login', { email: 'seller1.kw@world.test', password: PASSWORD, vendorRememberMe: '' }, '/vendor/auth/login');
  console.log('customer', typeof c.token, 'seller', typeof s.token, JSON.stringify(s).slice(0, 80), 'vendor', v.said);
  const C = { authorization: `Bearer ${c.token}` }; const Se = { authorization: `Bearer ${s.token}` };
  const part = process.argv[2];
  if (part === 'a') { tell('nobody → admin panel', await all(admin, {})); tell('nobody → shop panel', await all(vendor, {})); }
  if (part === 'b') { tell('shop signed in → admin panel', await all(admin, { ...v.head, 'x-csrf-token': v.token })); tell('customer → admin panel', await all(admin, C)); }
  if (part === 'c') { for (const [n, l] of [['seller API', sellerApi], ['phone administration', phone], ['rider API', rider], ['customer API', customer]]) { tell(`nobody → ${n}`, await all(l, {})); if (n !== 'customer API') tell(`customer → ${n}`, await all(l, C)); if (n !== 'seller API') tell(`seller → ${n}`, await all(l, Se)); } }
})();
