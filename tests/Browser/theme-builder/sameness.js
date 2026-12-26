/*
 * Does a change of the code alter pages that nobody touched? Pictures of the same shop from two editions, laid over each other.
 *
 *   node tests/Browser/theme-builder/sameness.js take NAME [VERSION]    on the edition from before, and again on the new one
 *   node tests/Browser/theme-builder/sameness.js compare BEFORE AFTER   writes sameness.json, marks what differs in red, ends with 1 when a page changed
 *
 * Both editions must stand on the same database and files. Without a version it is the theme the test shop shows.
 */
const fs = require('fs');
const path = require('path');
const { BASE, OUT, picturesAreIn, signIn } = require('./lib');

const [, , task, one, two] = process.argv;
const HOME = path.join(OUT, 'sameness');
const PAGES = (process.env.SAMENESS_PAGES || '/ /products /categories /brands /vendors /shop-cart /contacts /p/skin-care /p/make-up /p/hair-care /p/perfumes /p/body-care /p/well-being /p/brands-a-z /p/brand-of-the-month /p/collections /p/season /p/gifts /p/offers /p/skin-care-guide /p/our-story /p/help').split(' ');
const WAYS = [
    { name: 'desktop', viewport: { width: 1440, height: 900 } },
    { name: 'phone', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
    { name: 'dark-phone', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, dark: true },
];
// What moves with the clock or on its own says nothing about the change.
const STILL = '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important}.ml-reveal{opacity:1!important;transform:none!important}[data-unit],[class*="cz-countdown-"],.phpdebugbar,.toast{visibility:hidden!important}';

// The first picture of a long page can miss a photograph that is still being painted: the page is ready when two in a row are the same.
const settled = async (page) => {
    let shot = await page.screenshot({ fullPage: true });
    for (let tries = 0; tries < 5; tries += 1) {
        await page.waitForTimeout(250);
        const next = await page.screenshot({ fullPage: true });
        if (next.equals(shot)) return next;
        shot = next;
    }
    return shot;
};

const take = async (name, version) => {
    const folder = path.join(HOME, name);
    fs.mkdirSync(folder, { recursive: true });
    // One sign-in for all: the shop lets only so many in within a minute. It is of its own, because the shop shows whoever had a draft open the draft.
    const first = await signIn({ session: 'sameness' });
    if (version) await first.page.goto(`${BASE}/admin/theme/builder?version=${version}&page=home`, { waitUntil: 'load', timeout: 90000 });
    await first.browser.close();
    await Promise.all(WAYS.map(async ({ name: way, dark, ...options }) => {
        const { browser, context } = await signIn({ session: 'sameness', ...options, reducedMotion: 'reduce' });
        for (const address of PAGES) {
            const page = await context.newPage();
            const answer = await page.goto(`${BASE}${address}${version ? `?studio_version=${version}` : ''}`, { waitUntil: 'load', timeout: 90000 });
            if (dark) await page.evaluate(() => { document.documentElement.dataset.lkMode = document.documentElement.dataset.kTheme = 'dark'; });
            await page.addStyleTag({ content: STILL });
            await picturesAreIn(page);
            await page.evaluate(() => document.querySelectorAll('.lk-waits').forEach((one) => one.classList.remove('lk-waits')));
            // Loaded is not painted: a picture is only in the screenshot once it has been decoded.
            await page.evaluate(async () => { await document.fonts.ready; await Promise.all([...document.images].filter((picture) => picture.naturalWidth).map((picture) => picture.decode().catch(() => {}))); });
            const file = `${way}${address.replace(/\W+/g, '_')}.png`;
            if (answer.status() === 200) fs.writeFileSync(path.join(folder, file), await settled(page));
            else console.log(way, address, answer.status());
            await page.close();
        }
        await browser.close();
    }));
};

const compare = async (before, after) => {
    const { browser, context } = await signIn();
    const page = await context.newPage();
    const picture = (name, file) => `data:image/png;base64,${fs.readFileSync(path.join(HOME, name, file)).toString('base64')}`;
    const files = [...new Set([before, after].flatMap((name) => fs.readdirSync(path.join(HOME, name)).filter((file) => file.endsWith('.png'))))].sort();
    const seen = {};
    fs.mkdirSync(path.join(HOME, 'marked'), { recursive: true });
    for (const file of files) {
        if (![before, after].every((name) => fs.existsSync(path.join(HOME, name, file)))) { seen[file] = 'only in one of the two'; continue; }
        const { share, sizes, marked } = await page.evaluate(async ([left, right]) => {
            const read = async (address) => { const image = new Image(); image.src = address; await image.decode(); return image; };
            const pair = [await read(left), await read(right)];
            const [width, height] = [Math.max(...pair.map((image) => image.width)), Math.max(...pair.map((image) => image.height))];
            const paint = (image) => { const canvas = Object.assign(document.createElement('canvas'), { width, height }); const brush = canvas.getContext('2d', { willReadFrequently: true }); brush.drawImage(image, 0, 0); return { canvas, brush, data: brush.getImageData(0, 0, width, height) }; };
            const [first, second] = pair.map(paint);
            let different = 0;
            for (let spot = 0; spot < first.data.data.length; spot += 4) {
                const apart = Math.max(...[0, 1, 2, 3].map((part) => Math.abs(first.data.data[spot + part] - second.data.data[spot + part])));
                if (apart <= 24) continue;
                different += 1;
                second.data.data.set([255, 0, 0, 255], spot);
            }
            second.brush.putImageData(second.data, 0, 0);
            return { share: different / (width * height), sizes: pair.map((image) => `${image.width}x${image.height}`), marked: different ? second.canvas.toDataURL('image/png').split(',')[1] : null };
        }, [picture(before, file), picture(after, file)]);
        seen[file] = { share: Number((share * 100).toFixed(3)), sizes };
        if (marked) fs.writeFileSync(path.join(HOME, 'marked', file), Buffer.from(marked, 'base64'));
    }
    await browser.close();
    fs.writeFileSync(path.join(HOME, 'sameness.json'), JSON.stringify(seen, null, 1));
    // A thousandth of a page is a letter drawn half a pixel aside, not a change.
    const changed = Object.entries(seen).filter(([, said]) => typeof said === 'string' || said.share > 0.1 || said.sizes[0] !== said.sizes[1]);
    changed.forEach(([file, said]) => console.log(file, JSON.stringify(said)));
    console.log(`${files.length} pages looked at, ${changed.length} changed`);
    process.exitCode = changed.length ? 1 : 0;
};

(task === 'take' && one ? take(one, two) : task === 'compare' && two ? compare(one, two) : Promise.reject(new Error('take NAME [VERSION] | compare BEFORE AFTER')))
    .catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
