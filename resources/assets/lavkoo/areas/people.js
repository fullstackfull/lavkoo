// The list of people goes on by itself: near its end the next page is fetched and its cards are laid behind these. After a few pages the numbers are left standing, so that
// the foot of the page can be reached. Without this script, or when a page does not come, the numbers lead on as ever.
(() => {
    "use strict";

    const pagesByItself = 3;

    document.querySelectorAll("[data-lk-endless]").forEach((list) => {
        let left = pagesByItself, isAsking = false;
        const pager = () => list.parentElement.querySelector(":scope > nav:has(.lk-pager)");
        const next = () => pager()?.querySelector('a[rel="next"]');

        const goOn = async () => {
            if (isAsking || !next() || left === 0) return;
            isAsking = true;
            list.setAttribute("aria-busy", "true");
            const page = await fetch(next().href, { credentials: "same-origin" }).then((got) => (got.ok ? got.text() : null)).catch(() => null);
            const come = page && new DOMParser().parseFromString(page, "text/html").querySelector("[data-lk-endless]");
            list.removeAttribute("aria-busy");
            if (!come) return near.disconnect();
            list.append(...[...come.children].map((card) => document.importNode(card, true)));
            const further = come.parentElement.querySelector(":scope > nav:has(.lk-pager)");
            further ? pager().replaceWith(document.importNode(further, true)) : pager().remove();
            left -= 1;
            isAsking = false;
            near.disconnect();
            if (next() && left > 0) near.observe(pager());
        };

        const near = new IntersectionObserver((seen) => seen.some((one) => one.isIntersecting) && goOn(), { rootMargin: "600px 0px" });
        if (next()) near.observe(pager());
    });
})();
