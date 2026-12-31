/* The small shop of somebody: the basket at its foot says what the basket in the head says, and a quick look leads on inside the small shop. */
(function () {
    "use strict";
    const bar = document.querySelector("[data-lk-own-basket]"), basket = document.getElementById("cart_items");
    if (bar && basket) {
        const tell = () => {
            const count = parseInt(basket.querySelector(".navbar-tool-label")?.textContent, 10) || 0;
            bar.querySelector("[data-lk-own-count]").textContent = String(count);
            bar.querySelector("[data-lk-own-sum]").textContent = basket.querySelector(".cart-total-price")?.textContent.trim() || "";
            bar.hidden = count === 0;
        };
        new MutationObserver(tell).observe(basket, { childList: true, subtree: true, characterData: true });
        tell();
    }

    const home = document.querySelector(".lk-own-head__who")?.href;
    document.addEventListener("click", (event) => {
        const link = home && event.target.closest("#quick-view a[href*='/product/']");
        if (link) link.href = `${home}/${new URL(link.href).pathname.split("/product/")[1]}`;
    }, true);
})();
