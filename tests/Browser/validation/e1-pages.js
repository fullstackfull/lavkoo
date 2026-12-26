// The shop's own pages of each market as a visitor sees them: at three widths, in Arabic and English, light and dark. Every page is measured (wider than the screen, cut words, letters too pale,
// pictures that did not come, errors of a script, English left in an Arabic page) and a picture is kept to be looked at by a person.
//
//   node tests/Browser/validation/e1-pages.js [markets] [pages] [widths] [languages] [modes]     each a list with commas, or - for all
const fs = require('fs');
const path = require('path');
const { BASE, SHOTS, launch, visitor } = require('./lib');

const MARKETS = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'EG', 'SY'];
const WIDTHS = { phone: 390, small: 320, tablet: 820, desktop: 1440, large: 1920 };
const LANGUAGES = { ar: 'sa', en: 'en' };
const asked = process.argv.slice(2).map((one) => (!one || one === '-' ? null : one.split(',')));
const markets = asked[0] || MARKETS;
const widths = asked[2] || ['phone', 'tablet', 'desktop'];
const languages = asked[3] || ['ar', 'en'];
const modes = asked[4] || ['light', 'dark'];
const axe = process.env.AXE ? fs.readFileSync(process.env.AXE, 'utf8') : null;
const at = (market) => (market === 'SA' ? '' : `/${market.toLowerCase()}`);
const PAGES = {
    home: () => '/', categories: () => '/categories', brands: () => '/brands', brand: () => '/brand/elvane', products: () => '/products', category: () => '/category/skin-care',
    product: (seen) => seen.product || '/products', offers: () => '/products?offer_type=discounted', vendors: () => '/vendors', search: () => '/products?data_from=search&name=serum', empty: () => '/products?data_from=search&name=zzzzqqqq',
    cart: () => '/shop-cart', contact: () => '/contacts', faq: () => '/helpTopic', about: () => '/about-us', login: () => '/customer/auth/login', signup: () => '/customer/auth/sign-up', track: () => '/track-order', missing: () => '/no-such-page-here',
};
const pages = asked[1] || ['home'];

/* Runs in the page: what a careful visitor would trip over. */
const measure = (language) => {
    const isSeen = (node) => { const box = node.getBoundingClientRect(); const worn = getComputedStyle(node); return box.width > 1 && box.height > 1 && worn.visibility !== 'hidden' && Number(worn.opacity) > 0.05 && !node.closest('[hidden],[aria-hidden=true],.sr-only,.visually-hidden,.lk-sr'); };
    const name = (node) => `${node.closest('[data-tb-type]')?.dataset.tbType || ''}<${node.tagName.toLowerCase()}.${`${node.className.baseVal ?? node.className}`.trim().split(/\s+/).slice(0, 2).join('.')}>`;
    const clipsAbove = (node) => { for (let up = node.parentElement; up && up !== document.body; up = up.parentElement) if (/(auto|scroll|hidden|clip)/.test(getComputedStyle(up).overflowX)) return true; return false; };
    const all = [...document.querySelectorAll('body *')].filter(isSeen);
    const wide = document.documentElement.scrollWidth - innerWidth;
    const words = all.filter((node) => [...node.childNodes].some((child) => child.nodeType === 3 && child.textContent.trim().length > 1) && !['SCRIPT', 'STYLE', 'NOSCRIPT', 'OPTION'].includes(node.tagName));
    const cut = words.filter((node) => { const worn = getComputedStyle(node); return worn.overflowX === 'hidden' && node.scrollWidth > node.clientWidth + 2 && worn.textOverflow !== 'ellipsis' && worn.webkitLineClamp === 'none'; }).map((node) => `${name(node)} ${node.textContent.trim().slice(0, 40)}`);
    const outside = words.filter((node) => { const box = node.getBoundingClientRect(); return (box.right > innerWidth + 2 || box.left < -2) && !clipsAbove(node) && getComputedStyle(node).position !== 'fixed'; }).map((node) => `${name(node)} ${node.textContent.trim().slice(0, 40)}`);
    // Words that a card, and not a row that is swiped, cuts off at its edge.
    words.forEach((node) => {
        const area = document.createRange(); area.selectNodeContents(node); const box = area.getBoundingClientRect();
        for (let up = node; up && up !== document.body; up = up.parentElement) {
            const worn = getComputedStyle(up);
            if (/(auto|scroll)/.test(worn.overflowX) || /slider|swiper|owl|tns|rail|marquee|ticker|track/.test(`${up.className.baseVal ?? up.className}`)) return;
            if (!/(hidden|clip)/.test(worn.overflowX) || worn.textOverflow === 'ellipsis') continue;
            const edge = up.getBoundingClientRect();
            if (box.width && (box.left < edge.left - 3 || box.right > edge.right + 3) && box.right > edge.left && box.left < edge.right) cut.push(`${name(node)} ${node.textContent.trim().slice(0, 40)}`);
        }
    });
    // Words in the very colour of what they stand on: axe leaves these undecided.
    const paper = (node) => { for (let up = node; up; up = up.parentElement) { const worn = getComputedStyle(up); if (worn.backgroundImage !== 'none') return null; if (!/, 0\)$|transparent/.test(worn.backgroundColor)) return worn.backgroundColor; } return null; };
    const unseen = words.filter((node) => paper(node) === getComputedStyle(node).color).map((node) => `${name(node)} ${node.textContent.trim().slice(0, 30)}`);
    const pictures = [...document.images].filter((one) => isSeen(one) && one.complete && !one.naturalWidth).map((one) => one.currentSrc || one.src);
    // Words of a brand, of a product or of an address are Latin in every language.
    const latin = language !== 'ar' ? [] : words.filter((node) => !node.closest('[data-no-translate],.lk-brand,[class*=product],[class*=brand],[class*=shop],[class*=vendor],bdi,code,[dir=ltr],[lang=en]')).map((node) => [...node.childNodes].filter((child) => child.nodeType === 3).map((child) => child.textContent.trim()).join(' ').replace(/\s+/g, ' '))
        .filter((text) => /[A-Za-z]{3,}/.test(text) && !/[\u0600-\u06ff]/.test(text) && !/LAVKOO|@|https?:|^English$/i.test(text));
    return { wide, unseen: [...new Set(unseen)].slice(0, 8), cut: [...new Set(cut)].slice(0, 8), outside: [...new Set(outside)].slice(0, 8), pictures: [...new Set(pictures)].slice(0, 8), latin: [...new Set(latin)].slice(0, 30), sections: [...document.querySelectorAll('[data-tb-section]')].map((one) => one.dataset.tbType || one.dataset.tbSection), height: document.documentElement.scrollHeight, dir: document.documentElement.dir, mode: document.documentElement.dataset.lkMode };
};

(async () => {
    const browser = await launch();
    const found = [];
    const folder = path.join(SHOTS, process.env.E1_SET || 'pages');
    fs.mkdirSync(folder, { recursive: true });
    for (const market of markets) for (const language of languages) {
        const page = await visitor(browser, { width: 1440, height: 900 });
        const errors = [];
        page.on('pageerror', (error) => { if (!/Transition was (skipped|aborted)/.test(error.message)) errors.push(error.message.slice(0, 140)); });
        const seen = {};
        await page.goto(`${BASE}${at(market)}/`, { waitUntil: 'domcontentloaded' });
        await page.evaluate(async (code) => {
            const choice = document.querySelector(`.change-language[data-language-code="${code}"]`);
            if (!choice) throw new Error(`${code} is not offered`);
            await fetch(choice.dataset.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="_token"],meta[name="csrf-token"]').content, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ language_code: code }) });
        }, LANGUAGES[language]);
        seen.product = await page.evaluate(() => { const link = document.querySelector('a[href*="/product/"]'); return link && new URL(link.href).pathname; });
        if (seen.product && at(market)) seen.product = seen.product.replace(at(market), '');
        for (const which of pages) for (const mode of modes) for (const width of widths) {
            errors.length = 0;
            await page.setViewportSize({ width: WIDTHS[width], height: width === 'phone' || width === 'small' ? 844 : 950 });
            await page.evaluate((wanted) => localStorage.setItem('lk-mode', wanted), mode);
            const address = PAGES[which] ? PAGES[which](seen) : `/p/${which}`;
            const answer = await page.goto(`${BASE}${at(market)}${address}`, { waitUntil: 'load' }).catch((error) => ({ status: () => error.message.slice(0, 80) }));
            await page.evaluate(async () => { document.querySelectorAll('img').forEach((one) => { one.loading = 'eager'; }); for (let y = 0; y < document.body.scrollHeight; y += 900) { scrollTo(0, y); await new Promise((done) => setTimeout(done, 40)); } scrollTo(0, 0); const until = Date.now() + 25000; while (Date.now() < until && [...document.images].some((one) => !one.complete)) await new Promise((done) => setTimeout(done, 80)); await Promise.race([Promise.all([...document.images].map((one) => one.decode().catch(() => {}))), new Promise((done) => setTimeout(done, 4000))]); });
            const facts = await page.evaluate(measure, language);
            if (axe) {
                await page.evaluate(axe);
                facts.pale = await page.evaluate(async () => (await window.axe.run(document, { runOnly: ['color-contrast', 'image-alt', 'button-name', 'link-name', 'label'] })).violations.flatMap((rule) => rule.nodes.slice(0, 6).map((node) => `${rule.id} ${node.target.join(' ').slice(-90)} ${(node.any[0]?.data?.contrastRatio ?? '')} ${node.html.replace(/\s+/g, ' ').slice(0, 70)}`)));
            }
            const name = `${market}-${which}-${language}-${mode}-${width}`;
            await page.screenshot({ path: path.join(folder, `${name}.jpg`), type: 'jpeg', quality: 55, fullPage: true }).catch(() => {});
            const line = { name, status: answer.status(), ...facts, errors: [...new Set(errors)] };
            found.push(line);
            const wrong = [line.status !== 200 && which !== 'missing' && `status ${line.status}`, line.wide > 1 && `wider by ${line.wide}`, line.unseen.length && `unseen ${JSON.stringify(line.unseen)}`, line.cut.length && `cut ${JSON.stringify(line.cut)}`, line.outside.length && `outside ${JSON.stringify(line.outside)}`, line.pictures.length && `no picture ${JSON.stringify(line.pictures)}`,
                line.latin.length && `latin ${JSON.stringify(line.latin)}`, line.errors.length && `errors ${JSON.stringify(line.errors)}`, line.pale?.length && `axe ${JSON.stringify(line.pale)}`, line.dir !== (language === 'ar' ? 'rtl' : 'ltr') && `direction ${line.dir}`, line.mode !== mode && `mode ${line.mode}`].filter(Boolean);
            console.log(name, `${line.sections.length} sections`, wrong.join(' ; ') || 'nothing wrong');
        }
        await page.context().close();
    }
    fs.writeFileSync(path.join(folder, `found-${Date.now()}.json`), JSON.stringify(found, null, 1));
    await browser.close();
})().catch((fault) => { console.error(fault.message); process.exit(1); });
