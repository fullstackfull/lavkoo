/* Shared by the acceptance scripts. They run against an isolated test shop only (see README.md). */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const BASE = process.env.STUDIO_URL || 'http://127.0.0.1:8330';
const OUT = process.env.STUDIO_OUT || path.join(process.cwd(), 'storage', 'app', 'acceptance');
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/.test(BASE)) throw new Error('The acceptance run works on a local test shop only.');
fs.mkdirSync(OUT, { recursive: true });

exports.BASE = BASE;
exports.OUT = OUT;
exports.schema = () => JSON.parse(fs.readFileSync(path.join(OUT, 'schema.json'), 'utf8'));

/* A run that changes the language of the panel signs in for itself, so as not to change it for the others. */
exports.signIn = async ({ session = 'session', ...options } = {}) => {
    const browser = await chromium.launch();
    const kept = path.join(OUT, `${session}.json`);
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options, storageState: fs.existsSync(kept) ? kept : undefined });
    await context.route((url) => !url.href.startsWith(BASE), (route) => (/^(data|blob):/.test(route.request().url()) ? route.continue() : route.abort()));
    const page = await context.newPage();
    page.setDefaultTimeout(30000);
    const answer = await page.goto(`${BASE}/admin/theme`, { waitUntil: 'domcontentloaded' });
    if (answer.status() !== 200 || !/\/admin\/theme/.test(page.url())) {
        await context.clearCookies();
        // The shop lets only so many sign in within a minute; the run waits its turn.
        for (let isRefused = true; isRefused;) {
            await page.goto(`${BASE}/login/admin`);
            await page.fill('input[name=email]', process.env.STUDIO_EMAIL || 'admin@example.test');
            await page.fill('input[name=password]', process.env.STUDIO_PASSWORD || '12345678');
            const said = page.waitForResponse((answer) => answer.request().method() === 'POST' && /\/login$/.test(new URL(answer.url()).pathname));
            await page.locator('button[type=submit]').first().click();
            isRefused = (await said).status() === 429;
            if (isRefused) await page.waitForTimeout(61000);
        }
        await page.waitForURL((url) => !/login/.test(url.pathname));
        await context.storageState({ path: kept });
    }
    return { browser, context, page };
};

exports.write = (name, value) => fs.writeFileSync(path.join(OUT, name), JSON.stringify(value, null, 1));
exports.read = (name, otherwise) => (fs.existsSync(path.join(OUT, name)) ? JSON.parse(fs.readFileSync(path.join(OUT, name), 'utf8')) : otherwise);

/* A picture that is still on its way wears a shimmer, which is no answer about a setting. */
exports.picturesAreIn = (page) => page.evaluate(async () => {
    const pictures = [...document.images];
    pictures.forEach((picture) => { picture.loading = 'eager'; });
    const until = Date.now() + 9000;
    while (Date.now() < until && pictures.some((picture) => !picture.complete)) await new Promise((done) => setTimeout(done, 60));
    document.querySelectorAll('.lk-waiting').forEach((one) => one.classList.remove('lk-waiting'));
});

/* The shop does not count what an admin looks at, so the test shop is told which products this visitor has seen. */
exports.haveLookedAt = async (context) => {
    const visitor = (await context.cookies()).find(({ name }) => name === 'k_vid');
    execFileSync(process.env.STUDIO_PHP || 'php', ['tests/Browser/theme-builder/shop.php', 'seen', decodeURIComponent(visitor.value)]);
};

/* What is only written on the elements: a class, an attribute, a measure nobody reads. It is no answer yet, for a sheet that lost its rule leaves all three standing. */
exports.isSeen = (changes) => changes.some((kind) => !['markup', 'behaviour', 'style'].includes(kind));

/* Runs inside the page: what a shopper sees of one section, as a list of named facts that can be compared with another's. */
exports.facts = (id) => {
    const section = document.querySelector(`[data-tb-section="${id}"]`);
    if (!section) return null;
    const LOOK = ['color', 'backgroundColor', 'backgroundImage', 'borderRadius', 'borderTopWidth', 'borderTopColor', 'borderTopStyle', 'boxShadow', 'opacity', 'fontSize', 'fontWeight', 'textAlign',
        'objectFit', 'objectPosition', 'filter', 'backdropFilter', 'display', 'justifyContent', 'alignItems', 'columnGap', 'rowGap', 'aspectRatio', 'letterSpacing', 'animationName', 'animationDuration', 'visibility', 'transform', 'maskImage', 'order', 'textDecorationLine'];
    // The numbers in names tell two copies apart; a number that stands alone is a setting.
    const plain = (text) => (/^-?[\d.]+$/.test(text) ? text : text.replace(/\d{6,}|-\d+/g, '#'));
    const home = section.getBoundingClientRect();
    const facts = {};
    [section, ...section.querySelectorAll('*')].forEach((node, place) => {
        const name = `${place}:${node.tagName}`;
        const style = getComputedStyle(node);
        const box = node.getBoundingClientRect();
        facts[`markup ${name}`] = `${node.className.baseVal ?? node.className}`.replace(/\b(is-in|lk-rise|is-active|lk-waiting)\b/g, '').trim();
        facts[`look ${name}`] = LOOK.map((key) => style[key]).join('|') + ['::before', '::after'].map((part) => { const own = getComputedStyle(node, part); return own.content === 'none' ? '' : own.content + own.backgroundColor + own.backgroundImage + own.opacity + own.transform; }).join('|');
        facts[`size ${name}`] = box.width || box.height ? [box.width, box.height, box.left - home.left, box.top - home.top].map(Math.round).join(',') : 'none';
        const words = [...node.childNodes].filter((child) => child.nodeType === 3).map((child) => child.textContent.trim()).join(' ').trim();
        if (words && !node.closest('[data-unit]')) facts[`words ${name}`] = words;
        for (const { name: key, value } of node.attributes) {
            if (['class', 'style', 'id', 'data-tb-section', 'data-analytics-id', 'aria-controls', 'aria-labelledby', 'for'].includes(key)) continue;
            facts[`${key === 'src' || key === 'srcset' || key === 'poster' ? 'picture' : key === 'href' ? 'link' : key.startsWith('data-') ? 'behaviour' : 'markup'} ${name} ${key}`] = plain(value);
        }
        if (node.tagName === 'IMG') facts[`picture ${name} shown`] = node.currentSrc;
        if (node.getAttribute('style')) facts[`style ${name}`] = plain(node.getAttribute('style'));
    });
    return facts;
};
