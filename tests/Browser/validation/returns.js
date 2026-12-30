// The two hands of a return, by the buttons: the customer who asks for a line of a delivered order back on the page of that order, and the desk that opens the request and pays it into the wallet.
const { go, rows, shot } = require('./lib');
const S = require('./shopper');

/** Answers what the page promises before it is asked, and the request the way the database keeps it. */
const askBack = async (page, market, { order, line, picture }) => {
    await S.open(page, `${S.shopOf(market)}/account-order-details?id=${order}`);
    await S.ready(page);
    await page.locator(`[data-target="#refundModal${line}"]:visible`).first().click();
    const window_ = page.locator(`#refundModal${line}`);
    await window_.locator('textarea[name=refund_reason]').fill(S.TONGUE === 'fr' ? 'Le flacon est arrivé cassé. Ceci est un essai, sans vraie cliente.' : 'وصلت العبوة مكسورة، والتجربة لا تخص زبونًا حقيقيًا.');
    const promised = S.amounts(await window_.locator('.lk-receipt__sum').innerText()).at(-1);
    if (picture) await shot(page, picture, false);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => {}), window_.locator('form button[type=submit]').click()]);
    await page.waitForTimeout(1500);

    return { promised, request: rows(`select * from refund_requests where order_details_id = ${line}`)[0] };
};

/** Answers what the page of the request says is given back, and the request once it is paid. */
const payBack = async (owner, { request, picture, asked }) => {
    await go(owner, `/admin/refund-section/refund/details/${request}`);
    await owner.waitForFunction(() => window.jQuery && document.readyState === 'complete');
    const atTheDesk = S.amounts(await owner.locator('.k-return__falls').innerText()).at(-1);
    if (asked) await shot(owner, asked);
    await owner.locator(`[data-bs-target="#refundModal-${request}"]`).first().click();
    const window_ = owner.locator(`#refundModal-${request}`);
    await window_.locator('[name=payment_info]').waitFor();
    await window_.locator('select[name=payment_method]').selectOption('customer_wallet', { force: true });
    await window_.locator('[name=payment_info]').fill('TEST-RETURN');
    if (await window_.locator('[name=approved_note]').count()) await window_.locator('[name=approved_note]').fill(S.TONGUE === 'fr' ? 'Les articles sont revenus.' : 'عادت البضاعة.');
    await owner.waitForTimeout(600);
    // What is chosen has to stand on the lit pill: its letters are drawn for that ground.
    const isLit = await window_.locator('[data-k-choose]').evaluate((group) => { const [pill, chosen] = [group.querySelector('.k-segments__lit'), group.querySelector('label:has(input:checked)')]; return Math.abs(pill.offsetLeft - chosen.offsetLeft) < 2; });
    if (picture) await shot(owner, picture, false);
    await window_.locator('.form-submit').click();
    const sure = owner.locator('.swal2-confirm:visible');
    await sure.waitFor();
    await Promise.all([owner.waitForResponse((answer) => answer.url().includes('refund-status-update')), sure.click()]);
    await owner.waitForTimeout(2500);

    return { atTheDesk, isLit, now: rows(`select status, amount from refund_requests where id = ${request}`)[0] };
};

module.exports = { askBack, payBack };
