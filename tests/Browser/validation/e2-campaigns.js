// The newsletter of a market, which reaches only who agreed, and a campaign of a market, which is seen in its shop alone and only while it lasts.
//
//   w js e2-campaigns.js [KW SA …] [--record]
const fs = require('fs');
const os = require('os');
const path = require('path');
const { BASE, launch, signIn, visitor, shot, rows, artisan, judge } = require('./lib');
const S = require('./shopper');

const OUTSIDE = process.env.WORLD_OUTSIDE;
const markets = process.argv.slice(2).filter((said) => S.OF[said]);
const letters = async () => (await fetch(`${OUTSIDE}/received?kind=mail&limit=400`)).json();

const newsletter = async (browser, market, check) => {
    const issue = `e2-${market}-${Date.now()}`.toLowerCase();
    const text = path.join(os.tmpdir(), `${issue}.txt`);
    fs.writeFileSync(text, 'A calm week.\n\nThe invented text of a test issue.\n');
    const send = (where, really) => artisan('newsletter:send', issue, `--market=${where}`, ...(really ? ['--subject=A calm week', `--text=${text}`, '--send'] : [])).trim();
    const subscribe = async (site, email) => {
        await S.open(site, S.shopOf(market) || '/');
        const box = site.locator('input[name="subscription_email"]').first();
        await box.fill(email);
        await Promise.all([site.waitForNavigation({ waitUntil: 'domcontentloaded' }), box.press('Enter')]);
    };
    const [reader] = rows(`select id, email from users where email like 'customer%.${market.toLowerCase()}@world.test' and is_active = 1 order by id limit 1 offset 8`);
    const stranger = `reader${Date.now()}@world.test`;
    const signedIn = await S.signInOnTheSite(await visitor(browser), market, { email: reader.email });
    await subscribe(signedIn, reader.email);
    const outside = await visitor(browser);
    await subscribe(outside, stranger);
    const kept = rows(`select email, storefront_country from subscriptions where email in ('${reader.email}', '${stranger}') and storefront_country = '${market}' order by email`).map((row) => row.email);
    check('the newsletter: who gives an address is on the list of this shop', [['POST', '/subscription']], [reader.email, stranger].sort(), kept);

    const said = [send(market, false), send(market, true), send(market, true)];
    const mine = (await letters()).filter(({ subject, to }) => /A calm week/.test(subject) && [reader.email, stranger].some((one) => JSON.stringify(to).includes(one)));
    const recent = mine.filter(({ body }) => body.includes('invented text'));
    const sent = rows(`select count(*) as many from newsletter_deliveries where issue = '${issue}' and sent_at is not null`)[0].many;
    check('the newsletter: it goes once, to who agreed, and not to an address that somebody typed', [], [true, false, true], [recent.some(({ to }) => JSON.stringify(to).includes(reader.email)), recent.some(({ to }) => JSON.stringify(to).includes(stranger)), Number(sent) >= 1 && / 0 of the /.test(said[2])], { note: said.join(' || ').slice(0, 380) });
    const letter = recent.find(({ to }) => JSON.stringify(to).includes(reader.email));
    const link = letter?.body.match(/href="([^"]*marketing\/unsubscribe[^"]*)"/)?.[1].replaceAll('&amp;', '&');
    const answer = link ? await S.open(outside, link) : null;
    const button = outside.locator('form[action*="unsubscribe"] button:visible');
    if (await button.count()) await Promise.all([outside.waitForNavigation({ waitUntil: 'domcontentloaded' }), button.first().click()]);
    check('the newsletter: its last line stops it', [['GET', '/marketing/unsubscribe/{token}']], [200, 'withdrawn'], [answer?.status(), rows(`select decision from customer_marketing_consents where customer_id = ${reader.id} and purpose = 'newsletter' and market = '${market}' order by id desc limit 1`)[0]?.decision]);
    fs.unlinkSync(text);
    await signedIn.context().close();
    await outside.context().close();
};

const campaign = async (browser, market, check) => {
    const other = market === 'KW' ? 'SA' : 'KW';
    const title = `حملة ${market} ${Date.now() % 100000}`;
    // The look of the shops, campaigns included, is the work of the role that holds the themes.
    const desk = await signIn(browser, 'designer');
    const page = `${BASE}/admin/commerce/campaigns`;
    const opened = await desk.goto(page, { waitUntil: 'domcontentloaded' });
    const send = (address, fields, who = desk) => who.evaluate(async ([where, what]) => {
        const body = new URLSearchParams(what);
        body.set('_token', document.querySelector('input[name=_token], meta[name="csrf-token"], meta[name="_token"]').value ?? document.querySelector('meta[name="csrf-token"], meta[name="_token"]').content);

        return (await fetch(where, { method: 'POST', body })).status;
    }, [address, fields]);
    const day = (days) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 16);
    await send(`${page}/store`, [['name', title], ['page', 'home'], ['priority', '90'], ['starts_at', day(-1)], ['ends_at', day(3)], ['storefront_countries[]', market], ['overrides', JSON.stringify([{ slot: 'bottom', section: { type: 'promotional_banner', settings: { title } } }])]]);
    const made = rows(`select id, status from experience_campaigns where name = '${title}'`)[0];
    check('the campaign: the designer makes one for this market', [['POST', '/admin/commerce/campaigns/store']], [200, 'draft'], [opened.status(), made?.status]);
    if (!made) return;

    const site = await visitor(browser);
    const seen = async (where) => { await S.open(site, S.shopOf(where) || '/'); return (await site.content()).includes(title); };
    const draft = await seen(market);
    const state = () => rows(`select status from experience_campaigns where id = ${made.id}`)[0].status;
    await send(`${page}/update`, [['id', made.id], ['status', 'active']]);
    const asked = state();
    const chief = await signIn(browser, 'owner');
    await chief.goto(page, { waitUntil: 'domcontentloaded' });
    await send(`${page}/update`, [['id', made.id], ['status', 'active']], chief);
    check('the campaign: who draws it does not start it, the owner does', [['POST', '/admin/commerce/campaigns/update']], ['draft', 'active'], [asked, state()]);
    const live = [await seen(market), await seen(other)];
    check('the campaign: nobody sees the draft; live, it is on the home of this shop and of no other', [['POST', '/admin/commerce/campaigns/update'], ['GET', '/']], [false, true, false], [draft, ...live]);
    await S.open(site, S.shopOf(market) || '/');
    await shot(site, `e2-campaign-${market}`);
    await send(`${page}/update`, [['id', made.id], ['starts_at', day(-2)], ['ends_at', day(-1)]], chief);
    check('the campaign: once its time is over it is gone, with no press of a button', [['GET', '/']], ['active', false], [state(), await seen(market)]);
    await send(`${page}/delete`, [['id', made.id]]);
    await desk.context().close();
    await site.context().close();
};

(async () => {
    const browser = await launch();
    const all = [];
    for (const market of markets.length ? markets : ['KW']) {
        const { check, faults, count } = judge('e2-campaigns', { market });
        await newsletter(browser, market, check);
        await campaign(browser, market, check);
        all.push({ market, checks: count(), faults: faults().length });
    }
    console.table(all);
    await browser.close();
    process.exit(all.some(({ faults }) => faults) ? 1 : 0);
})();
