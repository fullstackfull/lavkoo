// What the app is sent for the home page of every market, held against what the website draws there on a phone.
//
//   APP_TREE=/path/to/lavkooapp node tests/Browser/validation/e1-app.js [SA,AE,KW]
//
// The headers are the ones the app compiles from its own list of components, so a section the app cannot draw shows up here as it does on a phone.
const fs = require('fs');
const path = require('path');
const { BASE, launch, visitor } = require('./lib');

const MARKETS = (process.argv[2] || 'SA,AE,KW,QA,BH,OM,EG,SY').split(',');
const registry = fs.readFileSync(path.join(process.env.APP_TREE, 'lib/features/dynamic_theme/engine/capability_registry.dart'), 'utf8');
const DRAWN = [...registry.split('components = [')[1].split('];')[0].matchAll(/^\s*'([a-z_]+)',/gm)].map(([, type]) => type);
const number = (name) => registry.match(new RegExp(`int ${name} = (\\d+)`))[1];
const HEADERS = { 'X-UI-Components': DRAWN.join(','), 'X-UI-Engine': number('engineVersion'), 'X-UI-Schema': number('schemaVersion'), Accept: 'application/json' };
const plain = (text) => String(text ?? '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();

const sent = async (market, lang) => {
    const answer = await fetch(`${BASE}/api/v1/theme/home?page=home&device=phone`, { headers: { ...HEADERS, 'X-Storefront': market, lang } });
    return { status: answer.status, ...await answer.json() };
};
const goods = async (market, lang, section) => {
    const source = section.source;
    if (!source?.endpoint || section.type === 'newsletter') return null;
    const address = new URL(source.endpoint, `${BASE}/`);
    Object.entries(source.params || {}).forEach(([name, value]) => [].concat(value).forEach((one) => address.searchParams.append(Array.isArray(value) ? `${name}[]` : name, one)));
    const answer = await fetch(address, { headers: { 'X-Storefront': market, lang, Accept: 'application/json' } });
    const body = await answer.json().catch(() => null);
    return { status: answer.status, some: (Array.isArray(body) ? body : body?.products || body?.brands || body?.data || [body]).filter(Boolean).length };
};

(async () => {
    const browser = await launch();
    let faults = 0;
    for (const market of MARKETS) {
        for (const [lang, code] of [['sa', 'ar'], ['en', 'en']]) {
            const app = await sent(market, lang);
            const page = await visitor(browser, { width: 390, height: 844 });
            const home = `${BASE}/${market === 'SA' ? '' : `${market.toLowerCase()}/`}`;
            await page.goto(home, { waitUntil: 'domcontentloaded' });
            await page.evaluate(async (language) => {
                const link = document.querySelector(`.change-language[data-language-code="${language}"]`);
                await fetch(link.dataset.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="_token"],meta[name="csrf-token"]').content, 'Content-Type': 'application/json' }, body: JSON.stringify({ language_code: language }) });
            }, lang);
            await page.goto(home, { waitUntil: 'load' });
            const web = await page.$$eval('[data-tb-section]', (list) => list.map((node) => ({ id: Number(node.dataset.tbSection) || 'campaign', type: ([...node.classList].find((name) => /^tbs-[a-z_]+$/.test(name) && !/^tbs-(align|head)/.test(name)) || '').slice(4), text: node.textContent.replace(/\s+/g, ' ') })));
            await page.close();

            const told = [];
            if (app.status !== 200) told.push(`the app was answered ${app.status}`);
            // A campaign's section belongs to no theme and so has no number.
            const sections = await Promise.all((app.sections || []).map(async (section) => ({ ...section, id: section.id || 'campaign', goods: await goods(market, lang, section) })));
            const onTheWeb = new Map(web.map((section) => [section.id, section]));
            const inTheApp = new Map(sections.map((section) => [section.id, section]));
            const onlyWeb = web.filter((section) => !inTheApp.has(section.id)).map((section) => section.type || 'main_menu');
            const empty = sections.filter((section) => !onTheWeb.has(section.id) && (section.goods?.status === 200 && !section.goods.some || section.settings?.terms?.length === 0)).map((section) => section.type);
            const onlyApp = sections.filter((section) => !onTheWeb.has(section.id) && !empty.includes(section.type)).map((section) => section.type);
            const undrawable = sections.filter((section) => !DRAWN.includes(section.type)).map((section) => section.type);
            const shared = (list, other) => list.filter((section) => other.has(section.id)).map((section) => section.id).join();
            if (undrawable.length) told.push(`sent what the app cannot draw: ${undrawable}`);
            if (shared(web, inTheApp) !== shared(sections, onTheWeb)) told.push('in another order');
            for (const section of sections.filter((one) => onTheWeb.has(one.id))) {
                const title = plain(section.settings?.title);
                if (title && !onTheWeb.get(section.id).text.replace(/\s+/g, '').includes(title.replace(/\s+/g, ''))) told.push(`${section.type}: the app is told "${title}", the website does not say it`);
                if (section.goods && (section.goods.status !== 200 || !section.goods.some)) told.push(`${section.type}: its goods answer ${section.goods.status} with ${section.goods.some} at ${section.source.endpoint}`);
            }
            if (onlyApp.length) told.push(`only the app has ${onlyApp}`);
            if (onlyWeb.some((type) => type !== 'main_menu')) told.push(`only the website has ${onlyWeb}`);
            faults += told.length;
            console.log(`${market} ${code}: website ${web.length}, app ${sections.length} of revision ${app.revision}, only on the website [${onlyWeb}], only in the app [${onlyApp}], without goods and so drawn by neither [${empty}], withheld ${JSON.stringify(app.compatibility?.withheld ?? {})} | ${told.length ? told.join('; ') : 'the same sections, order and titles'}`);
        }
    }
    await browser.close();
    console.log(faults ? `${faults} differences` : 'no difference');
    process.exit(faults ? 1 : 0);
})();
