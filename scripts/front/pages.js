/* The pages of the shop, one or more of each family. `BASE` is a shop on this machine that holds goods, `SIGN_IN` is `email:password` of a customer in it. */
module.exports.families = {
    home: ["/"],
    lists: ["/products", "/products?data_from=latest", "/categories", "/brands", "/vendors", "/products?name=nothing-is-called-this"],
    product: ["@/product/"],
    doors: ["/customer/auth/login", "/customer/auth/sign-up", "/customer/auth/recover-password", "/vendor/auth/registration/index"],
    basket: ["/shop-cart", "/checkout-details", "/checkout-payment", "/checkout-shipping", "/order-placed"],
    account: ["/user-account", "/account-oder", "/account-address", "/account-address-add", "/wishlists", "/wallet", "/loyalty", "/refer-earn", "/user-coupons", "/account-tickets", "/user-restock-requests", "/product-compare/index", "/chat/vendor"],
    words: ["/contacts", "/helpTopic", "/business-page/about-us", "/business-page/terms-and-conditions", "/business-page/privacy-policy", "/blog", "/track-order", "/no-such-page"],
};

/* `@/product/` stands for the first address of that kind on the list of products; a page that is not in this shop answers with another and does no harm. */
module.exports.addresses = async (page, base) => {
    await page.goto(`${base}/products`, { waitUntil: "domcontentloaded" });
    const found = await page.$$eval("a[href]", (links) => links.map((link) => link.href));
    return Object.entries(module.exports.families).flatMap(([family, paths]) => paths.flatMap((path) => {
        const address = path.startsWith("@") ? found.find((href) => href.startsWith(base + path.slice(1))) : base + path;
        return address ? [{ family, address }] : [];
    }));
};

module.exports.signIn = async (page, base, who) => {
    if (!who) return false;
    const [email, password] = who.split(":");
    await page.goto(`${base}/customer/auth/login`, { waitUntil: "domcontentloaded" });
    const status = await page.evaluate(async ([user_identity, password]) => {
        const _token = document.querySelector("meta[name=_token]").content;
        return (await fetch("/customer/auth/login", { method: "POST", headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" }, body: new URLSearchParams({ _token, user_identity, password, login_type: "manual-login" }) })).text();
    }, [email, password]);
    await page.goto(`${base}/user-account`, { waitUntil: "domcontentloaded" });
    return page.url().includes("user-account") || status;
};
