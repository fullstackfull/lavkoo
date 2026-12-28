/*
 * Script, markup and style sent as the value of every setting of every component and of its cards: none may come to life on the page.
 *
 *   node tests/Browser/theme-builder/attacks.js [component,component]
 */
const FIRST = require('./context.json');
const { BASE, read, schema, signIn, write } = require('./lib');

const only = (process.argv[2] || '').split(',').filter(Boolean);
const plan = schema();
const ATTACKS = {
    script: '<script>window.__probe=1</script>',
    'an attribute that ends early': '"\' onmouseover=window.__probe=1 autofocus onfocus=window.__probe=1 x="><img src=x onerror=window.__probe=1>',
    'an address that is a script': 'javascript:window.__probe=1',
    'an address that is a page': 'data:text/html,<script>parent.__probe=1</script>',
    style: 'red;}</style><style>.probe-style{color:red}</style><svg onload=window.__probe=1>;background:url(javascript:1)',
    'markup that is allowed only in part': '<h3 style="position:fixed" onclick="window.__probe=1">Text</h3><iframe src="//elsewhere.example"></iframe><a href="java\tscript:window.__probe=1">x</a><form action="//elsewhere.example"><input></form><style>.probe-style{}</style>',
};

/* What came to life of one drawn section, read from the document itself and not from its text. */
const alive = (id) => {
    const section = document.querySelector(`[data-tb-section="${id}"]`);
    if (!section) return [];
    const found = [];
    [section, ...section.querySelectorAll('*')].forEach((node) => {
        const name = node.tagName.toLowerCase();
        if (['script', 'style'].includes(name) && /__probe|probe-style/.test(node.textContent)) found.push(`<${name}>`);
        if (name === 'iframe' && /elsewhere|probe/.test(node.src)) found.push('<iframe>');
        for (const { name: attribute, value } of node.attributes) {
            const plain = value.replace(/[\s\0]/g, '');
            if (attribute.startsWith('on') && /__probe/.test(value)) found.push(`${name} ${attribute}`);
            // The views write exactly this where a card leads nowhere, which is also where a refused address leads.
            if (plain === 'javascript:void(0)') continue;
            if (['href', 'src', 'action', 'formaction', 'data', 'poster', 'xlink:href'].includes(attribute) && /^(javascript|data:text|vbscript):?/i.test(plain)) found.push(`${name} ${attribute}=${plain.slice(0, 24)}`);
            if (attribute === 'action' && /elsewhere/.test(value)) found.push('a form of somebody else');
            if (attribute === 'style' && /javascript:|probe|position:\s*fixed/.test(value)) found.push(`${name} style=${value.slice(0, 40)}`);
        }
    });
    return [...new Set(found)];
};

/* A server reads an address of eight thousand signs and no longer one: what is more than that is asked for in several, and every setting still gets every attack. */
const LONGEST = 7600;
const asked = (component, trials) => {
    const url = new URL(BASE);
    url.searchParams.set('studio_version', plan.version);
    url.searchParams.set('component', component);
    url.searchParams.set('trials', JSON.stringify(trials.map(({ settings, cards, kept }) => ({ settings: { ...settings, ...kept }, cards }))));
    return url.toString();
};
const fits = (component, trials) => asked(component, trials).length <= LONGEST;
const cut = (component, trial) => {
    if (fits(component, [trial])) return [trial];
    const all = [...Object.entries(trial.settings).map((one) => [null, one]), ...Object.entries(trial.cards).flatMap(([kind, own]) => Object.entries(own).map((one) => [kind, one]))];
    const middle = Math.ceil(all.length / 2);
    return [all.slice(0, middle), all.slice(middle)].flatMap((part) => cut(component, {
        ...trial,
        settings: Object.fromEntries(part.filter(([kind]) => !kind).map(([, one]) => one)),
        cards: Object.fromEntries(Object.keys(trial.cards).map((kind) => [kind, Object.fromEntries(part.filter(([of]) => of === kind).map(([, one]) => one))])),
    }));
};
/* As many at a time as fit into one address, four at most. */
const packed = (component, trials) => trials.reduce((packs, trial) => {
    const last = packs[packs.length - 1];
    if (last && last.length < 4 && fits(component, [...last, trial])) last.push(trial); else packs.push([trial]);
    return packs;
}, []);

(async () => {
    const { browser, context, page } = await signIn({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
    await page.goto(`${BASE}/admin/theme/builder/components?version=${plan.version}`, { waitUntil: 'domcontentloaded' });
    const results = read('attacks.json', {});
    for (const section of plan.sections) {
        if (only.length ? !only.includes(section.type) : results[section.type]) continue;
        // A picture that is refused is no picture, and a component of pictures is then not drawn at all: the first trial leaves the sample's.
        const free = (fields) => Object.entries(fields).filter(([, field]) => !['image', 'video', 'select', 'source', 'boolean', 'number', 'focal', 'datetime', 'markets', 'resource', 'banner'].includes(field.type)).map(([key]) => key);
        const all = Object.fromEntries(section.offered.map((key) => [key, section.own[key] || plan.common[key]]));
        const filled = (keys, value) => Object.fromEntries(keys.map((key) => [key, value]));
        const trials = [];
        Object.entries(ATTACKS).forEach(([name, attack]) => {
            // Once where only free text is wrong, so that the component is drawn, and once with the attack in every setting there is.
            trials.push({ name, kept: FIRST[section.type]?.settings, settings: filled(free(all), attack), cards: Object.fromEntries(section.cards.map((kind) => [kind, filled(free(plan.cards[kind]), attack)])) });
            trials.push({ name, settings: filled(Object.keys(all), attack), cards: Object.fromEntries(section.cards.map((kind) => [kind, filled(Object.keys(plan.cards[kind]), attack)])) });
        });
        const shop = await context.newPage();
        await shop.addInitScript(() => { window.setInterval = () => 0; });
        const found = [];
        let drawn = 0;
        const packs = packed(section.type, trials.flatMap((trial) => cut(section.type, trial)));
        for (const pack of packs) {
            const answer = await shop.goto(asked(section.type, pack), { waitUntil: 'load', timeout: 90000 });
            if (answer.status() !== 200) found.push(`status ${answer.status()}`);
            // Whatever waits for a pointer or for focus gets both.
            await shop.evaluate(() => document.querySelectorAll('[data-tb-section^="-"] *').forEach((node) => { ['mouseover', 'focus', 'click'].forEach((kind) => node.dispatchEvent(kind === 'click' ? new CustomEvent('probe') : new Event(kind))); }));
            await shop.waitForTimeout(200);
            for (let place = 0; place < pack.length; place++) {
                const lives = await shop.evaluate(alive, -1 - place);
                if (await shop.locator(`[data-tb-section="${-1 - place}"]`).count()) drawn++;
                lives.forEach((one) => found.push(`${pack[place].name}: ${one}`));
            }
            if (await shop.evaluate(() => window.__probe === 1)) found.push('a script ran');
        }
        if (!drawn) found.push('it was never drawn, so nothing was looked at');
        // The same eyes on a page where the attacks do live: an examination that finds nothing there proves nothing here.
        await shop.evaluate((attacks) => { const own = document.querySelector('[data-tb-section="-1"]') || document.body.appendChild(Object.assign(document.createElement('div'), { id: 'control' })); own.setAttribute('data-tb-section', '-1'); own.innerHTML += attacks.join(''); }, Object.values(ATTACKS).filter((one) => /</.test(one)));
        if ((await shop.evaluate(alive, -1)).length < 4) found.push('the examination is blind');
        await shop.close();
        const cards = section.cards.reduce((sum, kind) => sum + Object.keys(plan.cards[kind]).length, 0);
        results[section.type] = { settings: Object.keys(all).length + cards, drawn, of: packs.flat().length, found: [...new Set(found)] };
        write('attacks.json', results);
        console.log(section.type, `${drawn}/${packs.flat().length}`, found.length ? [...new Set(found)].slice(0, 5).join(' | ') : 'clean');
    }
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
