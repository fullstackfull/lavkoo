/*
 * The whole shop in another theme than ours: every kind of page, by day and by night, on a desk and on a phone, read for words nobody can read.
 *
 *   node tests/Browser/theme-builder/themes.js pure_ivory|forest|celebration|soft_beauty|violet...  [page,page]
 *
 * Each theme becomes a draft of its own and is never published. `violet` is no theme of ours: it is a ready-made one in colours a merchant might choose.
 * A word is compared with what is really behind it: the page is photographed once more without its words, and the colour under each of them is read from that picture.
 * STUDIO_CUSTOMER, STUDIO_CUSTOMER_PASSWORD and STUDIO_ORDER name a customer of the test shop and an order of theirs.
 */
const { execFileSync } = require('child_process');
const { BASE, OUT, read, signIn, write } = require('./lib');

const shop = (...of) => JSON.parse(execFileSync(process.env.STUDIO_PHP || 'php', ['tests/Browser/theme-builder/shop.php', ...of.map(String)], { encoding: 'utf8' }).trim().split('\n').pop());
const name = process.argv[2] || 'pure_ivory';
const only = (process.argv[3] || '').split(',').filter(Boolean);
const COLOURS = {
    violet: {
        light: { primary: '#5B2A86', on_primary: '#FFFFFF', accent: '#F2A65A', on_accent: '#1E1030', background: '#F6F1FB', surface: '#FFFFFF', surface_alt: '#E9DDF5', text: '#1E1030', muted_text: '#5C4B70', border: '#D9CBE8', highlight: '#F2A65A', glass_tint: '#FCF9FF' },
        dark: { primary: '#D9B8FF', on_primary: '#1E1030', accent: '#F2A65A', on_accent: '#1E1030', background: '#120A1C', surface: '#21142F', surface_alt: '#332046', text: '#F6F1FB', muted_text: '#BBA8D0', border: '#3E2A54', highlight: '#F2A65A', glass_tint: '#2A1A3C' },
    },
};
const slug = process.env.STUDIO_PRODUCT || shop('product').slug;
const order = process.env.STUDIO_ORDER || '';
const PAGES = {
    home: '/', list: '/products?data_from=latest', search: '/products?name=cream&data_from=search', category: '/category/skin-care', categories: '/categories', brands: '/brands', offers: '/offers', product: `/product/${slug}`, vendors: '/vendors',
    journal: '/blog', article: '/blog/read-a-label', contact: '/contacts', questions: '/helpTopic', track: '/track-order', words: '/business-page/our-story', nowhere: '/there-is-no-such-page',
    login: '/customer/auth/login', register: '/customer/auth/sign-up', basket: '/shop-cart',
    hall: '/my-account', profile: '/user-account', orders: '/account-oder', order: order ? `/account-order-details?id=${order}` : null, wishlist: '/wishlists', wallet: '/wallet', loyalty: '/loyalty', tickets: '/account-tickets', coupons: '/user-coupons', invite: '/refer-earn', addresses: '/account-address',
    full: '/shop-cart', address: '/checkout-details', pay: '/checkout-payment',
};
const WITH_A_BASKET = ['full', 'address', 'pay'];
const FOR_A_CUSTOMER = [...WITH_A_BASKET, 'basket', 'hall', 'profile', 'orders', 'order', 'wishlist', 'wallet', 'loyalty', 'tickets', 'coupons', 'invite', 'addresses'];

const NEXT = '.action-checkout-function:visible, .proceed_to_next_button:visible';
/* Puts one thing in the basket and goes the customer's way to where it is paid; what was put in is taken out again by the answer. Nothing is ordered. */
async function shopFor(one) {
    const lines = () => one.evaluate(() => [...new Set([...document.querySelectorAll('[data-cart-id]')].map((item) => item.dataset.cartId))]);
    await one.goto(`${BASE}/shop-cart`, { waitUntil: 'load' }); const before = await lines();
    await one.goto(`${BASE}/product/${slug}`, { waitUntil: 'load' });
    await Promise.all([one.waitForResponse((answer) => answer.url().includes('/cart/add')), one.locator('.add-to-cart-details-form .product-add-to-cart-button').first().click()]);
    await one.goto(`${BASE}/shop-cart`, { waitUntil: 'load' }); const mine = (await lines()).filter((id) => !before.includes(id));
    const sending = one.locator('.setShippingIdFunctionCartDetails:visible').first();
    if (await sending.count()) await Promise.all([one.waitForResponse((answer) => answer.url().includes('set-shipping-method')), sending.click()]);
    await one.waitForTimeout(1500);
    for (const at of [/checkout-details/, /checkout-payment/]) await Promise.all([one.waitForURL(at, { timeout: 30000 }), one.locator(NEXT).first().click()]).catch(() => {});
    return async (last) => {
        await last.goto(`${BASE}/shop-cart`, { waitUntil: 'load' });
        for (const key of mine) await last.evaluate((id) => fetch('/cart/remove', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token], meta[name=_token]')?.content || '' }, body: `key=${id}` }), key);
    };
}

/* Every line of words with its place and its colour, as it is laid over what stands behind it. */
const wordsOf = () => {
    const found = [];
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const clear = (node) => { let share = 1; for (let one = node; one && one !== document; one = one.parentElement) { const { opacity, visibility, display } = getComputedStyle(one); if (visibility === 'hidden' || display === 'none') return 0; share *= Number(opacity); } return share; };
    // What stays in sight while the page moves lies over some words in a picture of the whole page. Those are read when they come out from under it.
    const bars = [...document.querySelectorAll('body *')].filter((one) => getComputedStyle(one).position === 'fixed').map((one) => [one, one.getBoundingClientRect()]).filter(([, box]) => box.width && box.height);
    while (walk.nextNode()) {
        const node = walk.currentNode, parent = node.parentElement, words = node.textContent.trim();
        if (!words || !/[\p{L}\p{N}]/u.test(words) || parent.closest('details:not([open]) > :not(summary)') || parent.closest('script,style,noscript,template,option,.phpdebugbar,[inert]')) continue;
        const range = document.createRange(); range.selectNodeContents(node);
        const box = range.getClientRects()[0]; if (!box || box.width < 4 || box.height < 6 || box.left < 0 || box.right > innerWidth + 1) continue;
        if (bars.some(([bar, frame]) => !bar.contains(parent) && box.left < frame.right && box.right > frame.left && box.top < frame.bottom && box.bottom > frame.top)) continue;
        const share = clear(parent); if (share < .1) continue;
        // What a scrolling or clipped parent has cut away is not looked at.
        let cut = false; for (let one = parent; one && one !== document.body; one = one.parentElement) { const style = getComputedStyle(one); if (style.clipPath !== 'none' && one.clientWidth <= 2) cut = true; if (style.overflowX !== 'visible' || style.overflowY !== 'visible') { const frame = one.getBoundingClientRect(); if (box.left + 2 > frame.right || box.right - 2 < frame.left || box.top + 2 > frame.bottom || box.bottom - 2 < frame.top) cut = true; } }
        if (cut) continue;
        const style = getComputedStyle(parent);
        if (parent.closest(':disabled,[aria-disabled=true]')) continue;
        const paint = document.createElement('canvas').getContext('2d', { willReadFrequently: true }); paint.fillStyle = style.webkitTextFillColor || style.color; paint.fillRect(0, 0, 1, 1); const [r, g, b, a] = paint.getImageData(0, 0, 1, 1).data;
        found.push({ words: words.slice(0, 40), at: `${parent.tagName.toLowerCase()}.${String(parent.className.baseVal ?? parent.className).trim().split(/\s+/).slice(0, 2).join('.')}`, in: (parent.closest('[data-tb-section]')?.className.match(/tbs-[a-z_]+/) || [parent.closest('header,footer,nav,.lk-dock')?.tagName || ''])[0], ink: a ? [r, g, b].map((one) => Math.min(255, one)) : null, share: share * (a / 255), size: parseFloat(style.fontSize), heavy: Number(style.fontWeight) >= 700, struck: /line-through/.test(style.textDecorationLine), box: [box.left, box.top + scrollY, box.width, box.height].map(Math.round) });
    }
    return found.filter((one) => one.ink);
};
/* Reads the colours behind the words out of the picture without them. */
const compare = async ([picture, words, scale]) => {
    const image = new Image(); image.src = `data:image/png;base64,${picture}`; await image.decode();
    const paper = Object.assign(document.createElement('canvas'), { width: image.width, height: image.height }).getContext('2d', { willReadFrequently: true }); paper.drawImage(image, 0, 0);
    const light = (colour) => { const [r, g, b] = colour.map((one) => { const part = one / 255; return part <= .03928 ? part / 12.92 : ((part + .055) / 1.055) ** 2.4; }); return .2126 * r + .7152 * g + .0722 * b; };
    const apart = (one, other) => { const [high, low] = [light(one), light(other)].sort((a, b) => b - a); return (high + .05) / (low + .05); };
    return words.map((one) => {
        const [x, y, width, height] = one.box.map((side) => Math.round(side * scale));
        if (x < 0 || y < 0 || x + width > image.width || y + height > image.height || !width || !height) return null;
        const { data } = paper.getImageData(x, y, width, height); const read = [];
        const step = Math.max(1, Math.floor(width * height / 400));
        for (let place = 0; place < width * height; place += step) { const behind = [data[place * 4], data[place * 4 + 1], data[place * 4 + 2]]; const ink = one.ink.map((part, side) => part * one.share + behind[side] * (1 - one.share)); read.push([apart(ink, behind), behind]); }
        read.sort((a, b) => a[0] - b[0]);
        const [ratio, behind] = read[Math.floor(read.length / 4)];
        const least = one.size >= 24 || (one.size >= 18.6 && one.heavy) ? 3 : 4.5;
        return ratio < least ? { ...one, box: undefined, ratio: Math.round(ratio * 100) / 100, least, behind: behind.join() } : null;
    }).filter(Boolean);
};

(async () => {
    const worlds = read('themes-worlds.json', {});
    const { browser, context, page } = await signIn({ session: 'session-themes', viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    if (!worlds[name]) { worlds[name] = shop('complete', COLOURS[name] ? 'beauty_house' : name); write('themes-worlds.json', worlds); }
    const { version } = worlds[name];
    await page.goto(`${BASE}/admin/theme/builder?version=${version}&page=home`, { waitUntil: 'load', timeout: 90000 }); // A draft is seen by whoever has its editor open.
    if (COLOURS[name]) await page.evaluate(async ([address, id, look]) => { const { ok, body } = await window.themeBuilder.post(address, { version_id: id, look }); if (!ok) throw new Error(JSON.stringify(body).slice(0, 200)); }, [`${BASE}/admin/theme/studio/look`, version, COLOURS[name]]);
    const found = read(`themes-${name}.json`, {});
    const at = (path) => { const url = new URL(path, BASE); url.searchParams.set('studio_version', version); return url.toString(); };
    const reader = await browser.newPage(); await reader.goto('about:blank');
    const isIn = async (one) => { await one.goto(at('/user-account'), { waitUntil: 'domcontentloaded', timeout: 60000 }); return /user-account/.test(one.url()); };
    let customer = false, giveBack = null;
    for (const [place, path] of Object.entries(PAGES)) {
        if (!path || (only.length ? !only.includes(place) : found[place])) continue;
        const one = await context.newPage(); const errors = [];
        one.on('pageerror', (error) => { if (!/Transition was (skipped|aborted)/.test(error.message)) errors.push(error.message.slice(0, 120)); });
        if (FOR_A_CUSTOMER.includes(place) && !customer) {
            for (let tries = 0; tries < 2 && !(await isIn(one)); tries++) {
                await one.goto(`${BASE}/customer/auth/login`, { waitUntil: 'load' });
                await one.fill('input[name=user_identity]:visible', process.env.STUDIO_CUSTOMER || 'customer@example.test');
                await one.fill('input[name=password]:visible', process.env.STUDIO_CUSTOMER_PASSWORD || '12345678');
                await one.locator('form:has(input[name=user_identity]) button[type=submit]').first().click(); await one.waitForTimeout(4000);
            }
            customer = true;
        }
        if (WITH_A_BASKET.includes(place) && !giveBack) { await one.setViewportSize({ width: 1440, height: 900 }); giveBack = await shopFor(one); }
        const here = {};
        for (const [width, height, size] of [[1440, 900, 'desk'], [390, 844, 'phone']]) {
            await one.setViewportSize({ width, height });
            const answer = await one.goto(at(path), { waitUntil: 'load', timeout: 90000 }).catch((error) => ({ status: () => error.message.slice(0, 80) }));
            for (const mode of ['light', 'dark']) {
                await one.evaluate((dark) => { document.documentElement.dataset.lkMode = document.documentElement.dataset.kTheme = dark ? 'dark' : 'light'; document.querySelectorAll('img').forEach((picture) => { picture.loading = 'eager'; }); document.querySelectorAll('.ml-reveal, .lk-rise').forEach((item) => item.classList.add('is-in')); }, mode === 'dark');
                await one.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
                await one.waitForTimeout(500);
                await one.screenshot({ path: `${OUT}/themes/${name}-${place}-${size}-${mode}.jpg`, type: 'jpeg', quality: 70, fullPage: true });
                const words = await one.evaluate(wordsOf);
                const hidden = await one.addStyleTag({ content: '*,*::before,*::after,*::placeholder{color:transparent!important;-webkit-text-fill-color:transparent!important;text-shadow:none!important;text-decoration-color:transparent!important}' });
                const picture = (await one.screenshot({ type: 'png', fullPage: true })).toString('base64');
                await hidden.evaluate((node) => node.remove());
                const pale = await reader.evaluate(compare, [picture, words, 1]);
                const sideways = await one.evaluate(() => document.documentElement.scrollWidth - innerWidth);
                here[`${size} ${mode}`] = { status: answer.status(), at: new URL(one.url()).pathname, words: words.length, pale, sideways: sideways > 1 ? sideways : 0 };
            }
        }
        found[place] = { ...here, errors: [...new Set(errors)] };
        write(`themes-${name}.json`, found);
        const told = Object.entries(here).map(([kind, { status, at: where, words, pale, sideways }]) => `${kind} ${status}${where === new URL(at(path)).pathname ? '' : ` ${where}`} ${words} words, pale ${pale.length}${sideways ? `, sideways ${sideways}` : ''}`).join(' | ');
        console.log(place, told, errors.length ? `ERROR ${errors[0]}` : '');
        await one.close();
    }
    if (giveBack) { const last = await context.newPage(); await giveBack(last); }
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
