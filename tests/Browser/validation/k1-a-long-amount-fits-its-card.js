// The first page of the panel holds the money of any shop: a sum of millions of dinars stays inside its card, on a computer and on a phone, and the
// skyline is as tall in a shop of one currency as in a shop of several.
//
//   PLAYWRIGHT=$(npm root -g)/playwright node k1-a-long-amount-fits-its-card.js        (no server is asked for anything)
const { execFileSync } = require('child_process');
const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');

const root = path.join(__dirname, '../../..');
const drawn = execFileSync('php', [path.join(__dirname, 'draw-the-parts.php'), 'desk'], { encoding: 'utf8' });
const address = 'http://127.0.0.1/desk';
const wrong = [];
const check = (what, expected, actual) => {
    const right = JSON.stringify(expected) === JSON.stringify(actual);
    console.log(`${right ? 'ok   ' : 'WRONG'} ${what}: ${JSON.stringify(actual)}`);
    if (!right) wrong.push(what);
};
const SUMS = {
    'thousands of riyals': ['SAR 128,450.75', '1,204', 'SAR 106.69', 'SAR 2,310.00'],
    'millions of dinars': ['IQD 1,284,507,250', '10,204', 'IQD 125,882', 'IQD 23,100,750'],
    'pounds with their name in letters': ['1,284,507,250 ل.س', '10,204', '1,125,882 ل.س', '23,100,750 ل.س'],
    'dinars of three decimals': ['KWD 12,845,072.125', '10,204', 'KWD 1,258.825', 'KWD 231,007.500'],
};

(async () => {
    const browser = await chromium.launch({ args: ['--no-proxy-server', '--host-resolver-rules=MAP * ~NOTFOUND'] });
    const context = await browser.newContext({ reducedMotion: 'reduce' });
    await context.route('**/*', (route) => (route.request().url() === address ? route.fulfill({ contentType: 'text/html', body: drawn }) : route.abort()));
    const page = await context.newPage();
    const faults = [];
    page.on('pageerror', (fault) => faults.push(fault.message));
    await page.goto(address);
    for (const sheet of ['kohl/css/console.css', 'lavkoo-panels/css/panels.css']) await page.addStyleTag({ path: path.join(root, 'public/assets', sheet) });
    for (const script of ['kohl/js/kohl.js', 'lavkoo-panels/js/panels.js', 'lavkoo-panels/js/motion.js']) await page.addScriptTag({ path: path.join(root, 'public/assets', script) });

    for (const [name, words] of Object.entries(SUMS)) {
        for (const direction of ['ltr', 'rtl']) {
            const outside = [];
            for (const width of [1920, 1440, 1024, 768, 390, 320]) {
                await page.setViewportSize({ width, height: 900 });
                outside.push(...await page.evaluate(async ({ words, direction, width }) => {
                    document.documentElement.dir = direction;
                    const figures = [...document.querySelectorAll('.k-fig__value')];
                    figures.forEach((figure, at) => window.lavkooPanels.writeFigure(figure, words[at]));
                    const stand = () => figures.map((figure) => JSON.stringify(figure.firstElementChild.getBoundingClientRect())).join();
                    for (let [before, still] = ['', 0]; still < 6;) {
                        await new Promise((done) => requestAnimationFrame(done));
                        still = stand() === before ? still + 1 : 0;
                        before = stand();
                    }
                    return figures.map((figure) => {
                        const line = figure.firstElementChild.getBoundingClientRect();
                        const card = figure.closest('.k-fig').getBoundingClientRect();
                        return line.left < card.left - 1 || line.right > card.right + 1 ? `${width}: ${figure.innerText.trim()}` : null;
                    }).filter(Boolean);
                }, { words, direction, width }));
            }
            check(`${name} stay inside their cards (${direction})`, [], outside);
        }
    }

    await page.setViewportSize({ width: 1440, height: 900 });
    const rows = () => page.evaluate(() => Object.fromEntries(['legend', 'sky'].map((part) => [part, document.querySelector(`.k-desk__${part}`).getBoundingClientRect().height])));
    for (const [shop, currencies] of [['one currency', []], ['two currencies', ['SAR', 'KWD']]]) {
        await page.evaluate((currencies) => {
            const bar = document.querySelector('[data-k-currencies="sales"]');
            bar.replaceChildren(...currencies.map((code) => Object.assign(document.createElement('button'), { type: 'button', textContent: code })));
            bar.hidden = currencies.length === 0;
            document.querySelector('.k-desk__stage').style.height = '640px';
        }, currencies);
        const { legend, sky } = await rows();
        check(`in a shop of ${shop} the skyline takes the room that is left`, [true, true], [legend < 80, sky > 330]);
    }
    check('no script fails', [], faults);

    await browser.close();
    console.log(wrong.length ? `${wrong.length} wrong` : 'all as they should be');
    process.exit(wrong.length ? 1 : 0);
})();
