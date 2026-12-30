// A shop asks for its money at its own website and takes the request back: what it may take is the figure of the app, the request is a row in the money of the market, and nothing is left held afterwards.
//
//   w js e3-shop-money.js [KW EG ...] [--record]
const { launch, go, send, rows, judge } = require('./lib');
const S = require('./shopper');
const { inThePanel, seller, signInToTheApp } = require('./panels');

const MARKETS = process.argv.slice(2).filter((word) => /^[A-Z]{2}$/.test(word));
const one = (question) => rows(question)[0];

const theMarket = async (browser, market) => {
    const { check, faults, count } = judge('e3-shop-money', { market, device: 'desktop 1440' });
    const { currency, decimals } = S.OF[market];
    const coins = (amount) => Number((Number(amount ?? 0) + 1e-9).toFixed(decimals));
    const email = `seller1.${market.toLowerCase()}@world.test`;
    const { token } = await signInToTheApp(email);
    const owed = async () => {
        const { said } = await seller({ token, market }, 'GET', '/seller-center/payouts');

        return { withdrawable: said.withdrawable, ...(said.balances ?? said.balances_by_currency?.find(({ currency_code: code }) => code === currency)), key: said.accounts?.find((each) => each.currency === currency)?.key };
    };
    const page = await inThePanel(browser, email);
    page.who = email;
    page.on('dialog', (question) => question.accept());
    await go(page, '/vendor/business-settings/payouts');
    const before = await owed();
    const shown = S.amounts((await page.locator('body').innerText()).replaceAll('\u00a0', ' '));
    check('the shop\'s website: what it may take out is the figure of its app', [['GET', '/vendor/business-settings/payouts']], true, shown.some((figure) => Math.abs(figure - before.withdrawable) < 1.01 / 10 ** decimals), { role: 'seller', note: `${before.withdrawable} ${shown.slice(0, 12)}` });
    const wanted = coins(before.withdrawable / 4);
    if (wanted > 0) {
        const form = 'form[action$="/business-settings/payouts"]';
        const choice = page.locator(`${form} [name=account]`);
        const answer = await send(page, form, { ...(await choice.count() ? { account: before.key } : {}), amount: wanted.toFixed(decimals), method: 'bank_transfer' });
        const request = () => one(`select p.* from vendor_payout_requests p join sellers s on s.id = p.seller_id where s.email = '${email}' order by p.id desc limit 1`);
        const { id, amount, status } = request() ?? {};
        const money = request()?.currency ?? S.moneyOf(request());
        const held = (await owed()).withdrawable;
        check('the shop\'s website: its money is asked for in the money of the market and set aside', [['POST', '/vendor/business-settings/payouts']], [wanted, currency, true, coins(before.withdrawable - wanted)], [coins(amount), money, !['paid', 'rejected'].includes(status), coins(held)], { role: 'seller', note: answer });
        await go(page, '/vendor/business-settings/payouts');
        await page.locator(`form[action$="/payouts/${id}/cancel"] button`).click();
        await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.locator('.swal2-confirm').click()]);
        const after = (await owed()).withdrawable;
        check('the shop\'s website: the request is taken back and the money is there again', [['POST', '/vendor/business-settings/payouts/1/cancel']], ['rejected', coins(before.withdrawable)], [request().status, coins(after)], { role: 'seller' });
    }
    await page.context().close();

    return { market, checks: count(), faults: faults().length };
};

(async () => {
    const browser = await launch();
    const told = [];
    for (const market of MARKETS.length ? MARKETS : Object.keys(S.OF)) {
        try { told.push(await theMarket(browser, market)); } catch (fault) { console.log(`FAULT ${market} the script stopped: ${fault.stack.slice(0, 700)}`); told.push({ market, stopped: true }); }
    }
    console.log(JSON.stringify(told));
    await browser.close();
})();
