// Two pieces chosen while the price of an option is still on its way: the late answer leaves the two standing, and two go into the basket.
//   node quantity-while-the-price-is-asked.js <market> <slug of a product with options>
const { BASE, launch, visitor } = require('./lib');

const [market, slug] = process.argv.slice(2);

(async () => {
    const browser = await launch();
    const page = await visitor(browser);
    await page.goto(`${BASE}/${market.toLowerCase()}/product/${slug}`, { waitUntil: 'load' });
    await page.waitForTimeout(1000);
    let held = 0;
    await page.route(/variant[-_]price/, async (route) => {
        held += 1;
        const answer = await route.fetch();
        await new Promise((resolve) => setTimeout(resolve, 2500));
        await route.fulfill({ response: answer });
    });
    const quantity = page.locator('.product-details-cart-qty:visible').first();
    await page.evaluate(() => { const options = [...document.querySelectorAll('.addToCartDynamicForm input[type=radio]')]; const other = options.find((option) => !option.checked) || options[0]; other.checked = true; other.dispatchEvent(new Event('change', { bubbles: true })); });
    await page.waitForTimeout(300);
    await page.locator('.btn-number[data-type=plus]:visible').first().click();
    const chosen = await quantity.inputValue();
    await page.waitForTimeout(9000);
    const kept = await quantity.inputValue();
    console.log(held > 0 && chosen === '2' && kept === '2' ? 'PASSED' : 'FAILED', { held, chosen, kept });
    await browser.close();
})();
