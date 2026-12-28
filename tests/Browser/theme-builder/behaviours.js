/*
 * The settings that change what a section does and not how it stands there: how long a picture stays, when a strip comes, whether a film begins. Each is watched at work, with one value and with another.
 *
 *   node tests/Browser/theme-builder/behaviours.js [component.setting,component.setting]
 *
 * effects.js calls such a setting "written and not seen"; report.js takes the word of this file for it, and of nothing else.
 */
const { BASE, read, schema, signIn, write } = require('./lib');

const only = (process.argv[2] || '').split(',').filter(Boolean);
const PLACE = '/public/assets/lavkoo/placeholders';

/* What of a section changes while nobody touches it: `said` is what is read from it, again and again, for as long as it is watched. */
const timesOf = (selector, said, lasts) => ({ watch: `(section) => [...section.querySelectorAll(${JSON.stringify(selector)})].map(${said}).join()`, lasts });
const WATCHED = [
    ['ticker', 'seconds', { seconds: 10 }, { seconds: 120 }, { say: `(section) => getComputedStyle(section.querySelector('.lk-ticker ul')).animationDuration` }],
    ['ticker', 'reverse', { reverse: 0 }, { reverse: 1 }, { say: `(section) => { const { animationName, animationDirection } = getComputedStyle(section.querySelector('.lk-ticker ul')); return animationName + ' ' + animationDirection; }` }],
    ['hero_banner', 'autoplay', { autoplay: 1, interval: 2000 }, { autoplay: 0, interval: 2000 }, timesOf('.ml-hero__slide', '(one) => one.classList.contains("is-active")', 5000)],
    ['hero_banner', 'interval', { autoplay: 1, interval: 2000 }, { autoplay: 1, interval: 15000 }, timesOf('.ml-hero__slide', '(one) => one.classList.contains("is-active")', 5000)],
    ['hero_banner', 'ken_burns', { ken_burns: 1 }, { ken_burns: 0 }, { say: `(section) => getComputedStyle(section.querySelector('.is-active .ml-hero__media img')).animationName` }],
    ['floating_strip', 'after_seconds', { after_seconds: 0 }, { after_seconds: 60 }, timesOf('.lk-floating', '(one) => one.hidden', 2500)],
    ['floating_strip', 'closed_for_days', { after_seconds: 0, closed_for_days: 1 }, { after_seconds: 0, closed_for_days: 60 }, { say: `(section) => { const strip = section.querySelector('[data-lk-floating]'); strip.querySelector('.lk-floating__close').click(); return Math.round((Number(localStorage.getItem('lk-floating-' + strip.dataset.lkFloating)) - Date.now()) / 864e5) + ' days'; }` }],
    ['video_banner', 'autoplay', { autoplay: 1, video: `${PLACE}/film.mp4` }, { autoplay: 0, video: `${PLACE}/film.mp4` }, { say: `(section) => String(section.querySelector('video').asked || 0)`, after: 1500 }],
    ['video_banner', 'loop', { loop: 1, video: `${PLACE}/film.mp4` }, { loop: 0, video: `${PLACE}/film.mp4` }, { say: `(section) => String(section.querySelector('video').loop)` }],
    ['product_slider', 'autoplay', { style: 'rail', autoplay: 1, interval: 2000 }, { style: 'rail', autoplay: 0 }, timesOf('.ml-rail', '(one) => Math.round(one.scrollLeft)', 5000)],
    ['product_slider', 'interval', { style: 'rail', autoplay: 1, interval: 2000 }, { style: 'rail', autoplay: 1, interval: 15000 }, timesOf('.ml-rail', '(one) => Math.round(one.scrollLeft)', 5000)],
    ['promotional_banner', 'rotate_ms', { rotate_ms: 1500 }, { rotate_ms: 15000 }, timesOf('.ml-tile__frame', '(one) => one.classList.contains("is-on")', 5000)],
    ['banner_mosaic', 'rotate_ms', { rotate_ms: 1500 }, { rotate_ms: 15000 }, timesOf('.ml-tile__frame', '(one) => one.classList.contains("is-on")', 5000)],
    ['stats_bar', 'animate', { animate: 1 }, { animate: 0 }, timesOf('b', '(one) => one.textContent', 1800)],
];
const CARDS = {
    hero_banner: { slide: { image: `${PLACE}/wide-rose.webp`, title: 'Test' } },
    promotional_banner: { banner: { image: `${PLACE}/wide-rose.webp`, image_2: `${PLACE}/wide-sage.webp` } },
    banner_mosaic: { mosaic_tile: { image: `${PLACE}/wide-rose.webp`, image_2: `${PLACE}/wide-sage.webp` } },
};

(async () => {
    const plan = schema();
    const { browser, context, page } = await signIn({ session: 'session-behaviours', viewport: { width: 1280, height: 900 }, reducedMotion: 'no-preference' });
    await page.goto(`${BASE}/admin/theme/builder/components?version=${plan.version}`, { waitUntil: 'domcontentloaded' });
    const results = read('behaviours.json', {});
    /* What a section says with one value. Each value has a page of its own, so neither holds the other back. */
    const said = async (type, settings, { say, watch, lasts = 0, after = 300 }) => {
        const one = await context.newPage();
        await one.addInitScript(() => {
            localStorage.clear();
            HTMLMediaElement.prototype.play = function () { this.asked = (this.asked || 0) + 1; return Promise.resolve(); };
        });
        const address = new URL(BASE);
        const trials = [{ settings, cards: CARDS[type] || {} }];
        Object.entries({ studio_version: plan.version, component: type, trials: JSON.stringify(trials) }).forEach(([name, value]) => address.searchParams.set(name, value));
        const started = watch ? `(() => { const from = Date.now(); window.__said = []; document.addEventListener('DOMContentLoaded', () => { const section = document.querySelector('[data-tb-section="-1"]'); if (!section) return; const read = ${watch}; const turn = () => { const now = read(section); if (window.__said.at(-1) !== now) window.__said.push(now); }; turn(); setInterval(turn, 60); section.scrollIntoView({ block: 'center' }); }); })()` : null;
        if (started) await one.addInitScript(started);
        await one.goto(address.toString(), { waitUntil: 'load', timeout: 90000 });
        await one.mouse.move(2, 2);
        await one.evaluate(() => document.querySelector('[data-tb-section="-1"]')?.scrollIntoView({ block: 'center' }));
        await one.waitForTimeout(watch ? lasts : after);
        const answer = watch ? await one.evaluate(() => window.__said) : await one.evaluate(`(${say})(document.querySelector('[data-tb-section="-1"]'))`);
        await one.close();
        return watch ? `${answer.length - 1} changes, last ${String(answer.at(-1)).slice(0, 60)}` : answer;
    };
    for (const [type, setting, one, other, how] of WATCHED) {
        const name = `${type}.${setting}`;
        if (only.length ? !only.includes(name) : results[name]?.acts) continue;
        try {
            const [first, second] = [await said(type, one, how), await said(type, other, how)];
            results[name] = { with: one, says: first, instead: other, then: second, acts: first !== second };
        } catch (fault) { results[name] = { acts: false, broken: fault.message.slice(0, 200) }; }
        write('behaviours.json', results);
        console.log(results[name].acts ? 'acts ' : 'NOT  ', name, '|', results[name].says, '|', results[name].then, results[name].broken || '');
    }
    await browser.close();
})().catch((error) => { console.error(error.message.slice(0, 600)); process.exit(1); });
