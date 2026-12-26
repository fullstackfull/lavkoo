// The pages of a shopper as an eye reads them: words that cannot be told from what lies behind them, a raw key, a picture that did not come, a page wider than the phone, a word of the
// other language, the money of another shop.
//
//   w js e2-eyes.js [KW SA …] [--width=390] [--language=en] [--dark] [--record]
const { launch, visitor, shot, rows, judge } = require('./lib');
const S = require('./shopper');

const word = (name, other) => (process.argv.find((said) => said.startsWith(`--${name}=`)) ?? `=${other}`).split('=')[1];
const [WIDTH, LANGUAGE, DARK] = [Number(word('width', 1440)), word('language', 'sa'), process.argv.includes('--dark')];
const markets = process.argv.slice(2).filter((said) => S.OF[said]);
const SIGNS = { SAR: ['SAR', 'ر.س'], AED: ['AED', 'د.إ'], KWD: ['KWD', 'د.ك'], QAR: ['QAR', 'ر.ق'], BHD: ['BHD', 'د.ب'], OMR: ['OMR', 'ر.ع'], EGP: ['EGP', 'E£', 'ج.م'], SYP: ['SYP', 'ل.س'] };

const look = (page) => page.evaluate(() => {
    // A colour is written in many ways; a canvas answers the same four figures for all of them.
    const brush = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
    const known = {};
    const shade = (text) => known[text] ??= (() => {
        brush.clearRect(0, 0, 1, 1);
        brush.fillStyle = text;
        brush.fillRect(0, 0, 1, 1);
        const [r, g, b, a] = brush.getImageData(0, 0, 1, 1).data;

        return { r, g, b, a: a / 255 };
    })();
    const light = ({ r, g, b }) => [r, g, b].map((part) => part / 255).map((part) => (part <= 0.03928 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4)).reduce((sum, part, at) => sum + part * [0.2126, 0.7152, 0.0722][at], 0);
    const over = (top, under) => ({ r: top.r * top.a + under.r * (1 - top.a), g: top.g * top.a + under.g * (1 - top.a), b: top.b * top.a + under.b * (1 - top.a), a: 1 });
    // What lies behind a word: the colours up to the first full one; a picture or a gradient cannot be said, and is left to the eye.
    const behind = (element) => {
        const layers = [];
        for (let at = element; at; at = at.parentElement) {
            const style = getComputedStyle(at);
            if (style.backgroundImage !== 'none' || Number(style.opacity) < 0.95) return null;
            if ([...at.children].some((child) => ['absolute', 'fixed'].includes(getComputedStyle(child).position) && child !== element && child.contains(element) === false && child.offsetWidth >= element.offsetWidth && child.querySelector('img, picture'))) return null;
            const colour = shade(style.backgroundColor);
            if (colour && colour.a > 0) layers.push(colour);
            if (colour?.a === 1) break;
            if (['absolute', 'fixed'].includes(style.position) && !(colour?.a === 1)) return null;
        }

        return layers.reverse().reduce((under, layer) => over(layer, under), { r: 255, g: 255, b: 255, a: 1 });
    };
    const [faint, latin] = [new Map(), new Map()];
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        const [text, element] = [node.textContent.trim(), node.parentElement];
        if (text.length < 2 || ['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'OPTION'].includes(element.tagName) || !element.checkVisibility({ opacityProperty: true, visibilityProperty: true }) || !element.getClientRects().length) continue;
        const [front, back] = [shade(getComputedStyle(element).color), behind(element)];
        if (front && back) {
            const [one, other] = [light(over(front, back)), light(back)].sort((a, b) => b - a);
            const contrast = (one + 0.05) / (other + 0.05);
            if (contrast < 3 && !element.closest('[disabled], .disabled')) faint.set(text.slice(0, 40), `${contrast.toFixed(1)} ${element.className?.slice?.(0, 40)}`);
        }
        if (/[a-z]{3,}/i.test(text) && !/@|\d{4}|https?:|^\W*$/.test(text)) latin.set(text.slice(0, 40), element.closest('[class]')?.className?.toString().slice(0, 40) ?? '');
    }

    return {
        text: document.body.innerText,
        faint: [...faint].map(([text, why]) => `${text} (${why})`),
        latin: [...latin].map(([text, where]) => `${text} (${where})`),
        // A picture further down is fetched when it is reached: only one that came and is nothing counts.
        broken: [...document.images].filter((one) => one.complete && one.currentSrc && !one.naturalWidth && !one.currentSrc.startsWith('data:') && one.checkVisibility()).map((one) => one.currentSrc.replace(location.origin, '')).slice(0, 5),
        wide: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    };
});

(async () => {
    const browser = await launch();
    const all = [];
    for (const market of markets.length ? markets : ['KW']) {
        const { check, faults, count } = judge('e2-eyes', { market, language: LANGUAGE, device: `${WIDTH}${DARK ? ' dark' : ''}` });
        const at = S.shopOf(market);
        const page = await visitor(browser, { width: WIDTH, height: WIDTH < 500 ? 844 : 1000, context: { colorScheme: DARK ? 'dark' : 'light', isMobile: WIDTH < 500, hasTouch: WIDTH < 500 } });
        page.setDefaultTimeout(60000);
        const [goods] = rows(`select id, slug from products where storefront_country = '${market}' and status = 1 and product_type = 'physical' and current_stock > 5 and variation in ('[]', '') order by id desc limit 1`);
        const [buyer] = rows(`select u.email, o.id as bought from users u join orders o on o.customer_id = u.id and o.is_guest = 0 and o.storefront_country = '${market}' where u.email like 'customer%.${market.toLowerCase()}@world.test' and u.is_active = 1 order by o.id desc limit 1`);
        const foreign = Object.entries(SIGNS).filter(([code]) => code !== S.OF[market].currency).flatMap(([, signs]) => signs);
        const latinSeen = new Set();

        const judged = async (name, address, path) => {
            const answer = await S.open(page, `${at}${address}`);
            await S.ready(page).catch(() => {});
            await page.waitForTimeout(400);
            const seen = await look(page);
            const raw = [...new Set(seen.text.match(/\b[a-z]+(?:_[a-zA-Z]+)+\b|\{\{|\bundefined\b|\bNaN\b/g) ?? [])];
            const money = foreign.filter((sign) => new RegExp(`(^|[\\s(])${sign.replace('.', '\\.')}($|[\\s)\\d])`, 'm').test(seen.text));
            check(`${name}: opens, is as wide as the screen, and no picture, raw word or money is out of place`, [['GET', path]], [200, true, [], [], []], [answer.status(), seen.wide <= 1, seen.broken, raw, money]);
            check(`${name}: every word can be told from what lies behind it`, [['GET', path]], [], seen.faint);
            if (LANGUAGE !== 'en') seen.latin.filter((text) => !/\d[.,]\d|ml-price/.test(text)).forEach((text) => latinSeen.add(text));
            if (seen.faint.length || seen.broken.length) await shot(page, `e2-eyes-${market}-${name}-${WIDTH}${DARK ? '-dark' : ''}`);
        };

        await S.open(page, at || '/');
        if (LANGUAGE !== 'sa') {
            await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.evaluate((code) => document.querySelector(`[data-language-code="${code}"]`).click(), LANGUAGE)]);
        }
        const outside = [['home', '/'], ['all goods', '/products'], ['department', '/category/skin-care'], ['product', `/product/${goods.slug}`], ['shops', '/vendors'], ['brands', '/brands'], ['sign in', '/customer/auth/login'], ['sign up', '/customer/auth/sign-up'], ['tracking', '/track-order'], ['empty basket', '/shop-cart'], ['help', '/helpTopic'], ['contact', '/contacts']];
        for (const [name, address] of outside) await judged(name, address, address);
        await S.signInOnTheSite(page, market, { email: buyer.email });
        const inside = [['account', '/user-account'], ['orders', '/account-oder'], ['order', `/account-order-details?id=${buyer.bought}`], ['wallet', '/wallet'], ['points', '/loyalty'], ['addresses', '/account-address'], ['wish list', '/wishlists'], ['tickets', '/account-tickets'], ['coupons', '/user-coupons'], ['invitations', '/refer-earn']];
        for (const [name, address] of inside) await judged(name, address, address.split('?')[0]);
        if (latinSeen.size) console.log(`      ${market}: words in Latin letters on Arabic pages: ${[...latinSeen].slice(0, 60).join(' | ')}`);
        all.push({ market, checks: count(), faults: faults().length });
        await page.context().close();
    }
    console.table(all);
    await browser.close();
    process.exit(all.some(({ faults }) => faults) ? 1 : 0);
})();
