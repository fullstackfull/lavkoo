// With a session and the token of its own page: a shop asks what the administration writes (a), and an employee what he was not given (b).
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
  keep(await fetch(BASE + loginPage, { redirect: 'manual', headers: head() })); return { head: { ...head(), 'x-xsrf-token': decodeURIComponent(jar['XSRF-TOKEN'] || '') }, said: `${a.status} ${(await a.text()).slice(0, 90)}`, token };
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
  const writes = (l) => l.filter((r) => !/^GET/.test(r.method) && !/logout/.test(r.uri));
  const admin = routes.filter((r) => mw(r, 'AdminMiddleware')); const vendor = routes.filter((r) => mw(r, 'SellerMiddleware'));
  const v = await session('/vendor/auth/login', { email: 'seller1.kw@world.test', password: PASSWORD, vendorRememberMe: '' }, '/vendor/auth/login');
  const L = require('./lib'); const browser = await L.launch();
  const page = await L.signIn(browser, 'staff2.sa'); const cookies = await page.context().cookies(); await browser.close();
  const d = { head: { cookie: cookies.map((k) => `${k.name}=${k.value}`).join('; '), 'x-xsrf-token': decodeURIComponent((cookies.find((k) => k.name === 'XSRF-TOKEN') || {}).value || '') } };
  const [w] = await all([vendor.find((r) => r.uri.startsWith('vendor/dashboard'))], v.head); console.log('the shop opens its own', w.r.uri, w.status);
  const [o] = await all([routes.find((r) => r.uri === 'admin/dashboard')], d.head); console.log('the order desk opens the dashboard', o.status, o.to);
  if (process.argv[2] === 'a') tell('a shop, its own token sent → what the administration writes', await all(writes(admin), v.head));
  const mine = new Set(['dashboard', 'orders', 'order_management']);
  const other = admin.filter((r) => { const m = r.middleware.map((x) => (x.match(/ModulePermissionMiddleware:(.+)|^module:(.+)/) || []).slice(1).find(Boolean)).filter(Boolean); return m.length && !m.some((x) => x.split(',').some((y) => mine.has(y))) && !/logout/.test(r.uri); });
  if (process.argv[2] === 'b') tell('the order desk → parts of the administration it was not given', await all(other, d.head));
  if (process.argv[2] === 'd') { const none = admin.filter((r) => !r.middleware.some((x) => /module/i.test(x))); console.log('no module asked:', none.length); console.log(none.map((r) => `${r.method.split('|')[0]} ${r.uri}`).join('\n')); }
})();
