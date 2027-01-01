/* The offers of several sellers of one article: what is chosen on the page is priced at each of them, and goes along to the one that is opened. */
(function () {
    "use strict";

    const AT = "#choose=";
    const form = document.querySelector(".add-to-cart-details-form"), source = form && form.querySelector("[data-lk-told]");
    if (!source || !window.lk || !window.lk.costOf) return;
    const told = JSON.parse(source.textContent), kinds = ["color", ...told.kinds];
    const optionsOf = (name) => [...form.querySelectorAll(`[name="${CSS.escape(name)}"]`)];
    const chosen = (name) => (optionsOf(name).find((option) => option.checked) || {}).value || "";
    const typeOf = (pick) => { const cost = window.lk.costOf(told, pick); return Object.keys(told.variants).find((type) => told.variants[type] === cost); };

    /* What was chosen at another seller is chosen here too. */
    const chooseWhatCameAlong = () => {
        if (!location.hash.startsWith(AT)) return;
        const wanted = decodeURIComponent(location.hash.slice(AT.length));
        const search = (left, picked) => left.length === 0
            ? (typeOf((name) => (picked[name] || {}).value || "") === wanted ? picked : null)
            : (optionsOf(left[0]).length ? optionsOf(left[0]) : [undefined]).reduce((found, option) => found || search(left.slice(1), { ...picked, [left[0]]: option }), null);
        Object.values(search(kinds, {}) || {}).filter((option) => option && !option.checked).forEach((option) => option.click());
        history.replaceState(history.state, "", location.pathname + location.search);
    };

    const offers = [...document.querySelectorAll("[data-lk-offer]")].map((row) => ({ row, variants: JSON.parse(row.dataset.lkOffer) }));
    const tell = () => {
        const type = typeOf(chosen);
        offers.forEach(({ row, variants }) => {
            const variant = type && variants[type], link = row.querySelector("[data-lk-choose]"), there = row.querySelector("[data-lk-there]");
            if (link) link.hash = variant ? AT + encodeURIComponent(variant.type) : "";
            if (!variant) return;
            row.querySelector("[data-lk-price] .lk-price__now").textContent = variant.price;
            row.querySelector("[data-lk-total]").textContent = variant.total;
            if (!row.classList.contains("is-gone")) there.textContent = variant.is_there ? there.dataset.lkThere : there.dataset.lkGone;
        });
    };

    window.addEventListener("load", () => { chooseWhatCameAlong(); tell(); });
    form.addEventListener("change", () => setTimeout(tell));
})();
