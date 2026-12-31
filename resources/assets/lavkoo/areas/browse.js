/* Looking for something. The address of a list says all that is chosen in it: every tool only changes the address, and the page is read from it again, so the way back, a copied link and a new tab agree. */
(function () {
    "use strict";

    const each = (selector, work, part = document) => part.querySelectorAll(selector).forEach(work);
    const plain = (words) => words.toLocaleLowerCase().replace(/œ/g, "oe").normalize("NFKD").replace(/[\u064B-\u065F\u0670\u0300-\u036f\u0640]/g, "").replace(/[أإآٱ]/g, "ا").replace(/ى/g, "ي").replace(/ة/g, "ه").trim();

    /* ---- names one looks through: a word sifts them, and only the first stand there until all are asked for ------------------------------------------------- */
    each("[data-lk-more]", (list) => {
        const items = [...list.children], most = Number(list.dataset.lkMore), part = list.parentElement, button = part.querySelector("[data-lk-more-of]"), field = part.querySelector("[data-lk-names-search]");
        const none = part.querySelector(".lk-narrow__none"), more = button && button.innerHTML;
        const chosen = (item) => item.querySelector('[aria-current], [aria-checked="true"], .is-open') || item.matches(".is-open");
        const show = () => {
            const word = field ? plain(field.value) : "", all = !button || button.getAttribute("aria-expanded") === "true";
            let shown = 0;
            items.forEach((item, at) => {
                item.hidden = word ? !plain(item.textContent).includes(word) : !all && at >= most && !chosen(item);
                shown += item.hidden ? 0 : 1;
            });
            if (none) none.hidden = shown > 0;
            if (button) button.hidden = Boolean(word);
        };
        if (button) button.addEventListener("click", () => {
            const all = button.getAttribute("aria-expanded") !== "true";
            button.setAttribute("aria-expanded", String(all));
            if (all) button.textContent = button.dataset.less; else button.innerHTML = more;
            show();
        });
        if (field) field.addEventListener("input", show);
        show();
    });
    document.addEventListener("click", ({ target }) => {
        const button = target.closest("[data-lk-unfold]");
        if (!button) return;
        const open = button.getAttribute("aria-expanded") !== "true";
        button.setAttribute("aria-expanded", String(open));
        button.parentElement.classList.toggle("is-open", open);
    });

    each("[data-lk-order]", (order) => order.addEventListener("change", () => order.form.requestSubmit()));

    /* custom.js empties the message to a shop once it was sent; its window goes with it. */
    each("#shop-view-chat-form", (message) => message.addEventListener("reset", () => message.closest("dialog").close()));

    /* ---- a list of products ----------------------------------------------------------------------------------------------------------------------------------- */
    const list = document.querySelector("[data-lk-list]"), form = list && list.closest("form");
    if (!form) return;
    const goods = list.querySelector("#ajax-products-view"), bones = list.querySelector("[data-lk-list-bones]"), sheet = list.querySelector("#lk-filter");
    const KEPT = ["brand_ids[]", "min_price", "max_price", "product_type", "sort_by", "in_stock", "on_offer", "min_rating"];
    const wide = matchMedia("(min-width: 992px)");
    let asked = null;

    const address = () => new URL(location.href);
    const manyOf = (at, key) => [...at.searchParams].filter(([name]) => new RegExp(`^${key}\\[\\d*\\]$`).test(name)).map(([, value]) => value);
    const setMany = (at, key, values) => {
        [...at.searchParams.keys()].filter((name) => new RegExp(`^${key}\\[\\d*\\]$`).test(name)).forEach((name) => at.searchParams.delete(name));
        values.forEach((value) => at.searchParams.append(`${key}[]`, value));
    };

    /* What stands on the tools is what the address says. */
    const price = { line: form.querySelector("#price_range_slider"), low: form.querySelector("#thumb_min"), high: form.querySelector("#thumb_max"), from: form.querySelector("#min_price"), to: form.querySelector("#max_price") };
    const drawPrice = () => {
        const most = Number(price.high.max) || 1;
        price.line.style.setProperty("--from", `${price.low.value / most * 100}%`);
        price.line.style.setProperty("--rest", `${100 - price.high.value / most * 100}%`);
        price.low.style.zIndex = Number(price.low.value) > most / 2 ? 2 : 1;
        price.high.style.zIndex = 1;
    };
    const read = () => {
        const at = address(), said = (name, otherwise) => at.searchParams.get(name) || otherwise;
        each(".product-list-filter-input", (field) => {
            const value = said(field.name, { product_type: "all", sort_by: "latest", data_from: "default", min_rating: "all" }[field.name]);
            if (field.type === "checkbox") { field.checked = value === field.value; return; }
            if (field.type !== "radio") { field.value = value; return; }
            field.checked = field.value === value;
            const own = field.closest(".lk-list-which__one");
            if (own) own.classList.toggle("is-active", field.checked);
        }, form);
        each("[data-lk-many]", (names) => {
            const now = manyOf(at, names.dataset.lkMany);
            each("[data-value]", (one) => one.setAttribute("aria-checked", String(now.includes(one.dataset.value))), names);
        }, form);
        if (price.line) {
            price.from.value = said("min_price", "");
            price.to.value = said("max_price", "");
            price.low.value = said("min_price", 0);
            price.high.value = said("max_price", price.high.max);
            drawPrice();
        }
        const word = form.querySelector(".search-page-button-input");
        if (word) word.value = said("product_name", "");
        const type = said("product_type", "all"), chosen = goods.querySelector("[data-lk-chosen-count]");
        each(".product-type-digital-section", (part) => { part.hidden = type === "physical"; }, form);
        each(".product-type-physical-section", (part) => { part.hidden = type === "digital"; }, form);
        each("[data-lk-chosen]", (mark) => { mark.hidden = !chosen; mark.textContent = chosen ? chosen.dataset.lkChosenCount : ""; }, form);
    };

    const go = (to, { keep = true, top = false } = {}) => {
        const before = location.href;
        if (asked) asked.abort();
        asked = new AbortController();
        const own = asked, waits = setTimeout(() => {
            goods.classList.remove("is-new");
            goods.replaceChildren(...[...bones.content.cloneNode(true).children].map((one) => { const cell = document.createElement("div"); cell.className = "product-with-bg"; cell.append(one); return cell; }));
        }, 160);
        goods.setAttribute("aria-busy", "true");
        if (keep) history.pushState(null, "", to);
        if (top || list.getBoundingClientRect().top < 0) window.scrollTo({ top: scrollY + form.getBoundingClientRect().top - 110, behavior: window.lk.still() ? "auto" : "smooth" });
        return fetch(to, { headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" }, cache: "no-store", signal: own.signal })
            .then((answer) => answer.ok ? answer.json() : Promise.reject(new Error(String(answer.status))))
            .then((answer) => {
                clearTimeout(waits);
                if (typeof answer.html_products !== "string") {
                    window.lk.say(answer.message || list.dataset.lkListFailed, { kind: "wrong" });
                    history.replaceState(null, "", before);
                    return go(before, { keep: false });
                }
                goods.innerHTML = answer.html_products;
                goods.classList.toggle("is-new", !window.lk.still());
                each(".view-page-item-count", (count) => { count.textContent = Number(answer.total_product).toLocaleString("en-US"); });
                window.lk.start(goods);
                if (typeof window.renderQuickViewFunction === "function") window.renderQuickViewFunction();
                read();
            })
            .catch((reason) => {
                clearTimeout(waits);
                if (reason.name !== "AbortError") location.assign(to);
            })
            .finally(() => { if (asked === own) goods.removeAttribute("aria-busy"); });
    };
    /** Changes what is chosen and asks again from the first page. */
    const choose = (change) => {
        const to = address();
        change(to);
        to.searchParams.delete("page");
        to.searchParams.delete("page_no");
        go(to.href);
    };
    const put = (to, name, value) => { if (value) to.searchParams.set(name, value); else to.searchParams.delete(name); };

    form.addEventListener("change", ({ target }) => {
        if (target === price.low || target === price.high) return askPrice();
        if (target.matches(".product-list-filter-input")) choose((to) => put(to, target.name, ["all", "default"].includes(target.value) || (target.type === "checkbox" && !target.checked) ? "" : target.value));
    });
    const askPrice = () => choose((to) => {
        put(to, "min_price", Number(price.from.value) > 0 ? price.from.value : "");
        put(to, "max_price", price.to.value);
    });
    form.addEventListener("input", ({ target }) => {
        if (target !== price.low && target !== price.high) return;
        if (Number(price.low.value) > Number(price.high.value)) target.value = target === price.low ? price.high.value : price.low.value;
        price.from.value = Number(price.low.value) > 0 ? price.low.value : "";
        price.to.value = price.high.value === price.high.max ? "" : price.high.value;
        drawPrice();
    });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        choose((to) => {
            const word = form.querySelector(".search-page-button-input");
            if (word) put(to, "product_name", word.value.trim());
            put(to, "min_price", Number(price.from.value) > 0 ? price.from.value : "");
            put(to, "max_price", price.to.value);
        });
    });
    form.addEventListener("click", (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) return;
        const link = event.target.closest("a[href]");
        if (!link) return;
        if (link.matches("[data-value]")) {
            event.preventDefault();
            const key = link.closest("[data-lk-many]").dataset.lkMany;
            choose((to) => {
                const now = manyOf(to, key);
                setMany(to, key, now.includes(link.dataset.value) ? now.filter((one) => one !== link.dataset.value) : [...now, link.dataset.value]);
            });
        } else if (link.matches("[data-lk-go], .lk-pager a")) {
            event.preventDefault();
            go(link.href, { top: link.matches(".lk-pager a") });
        } else if (link.matches("[data-lk-keeps]")) {
            const to = new URL(link.href);
            [...address().searchParams].forEach(([name, value]) => { if (KEPT.includes(name.replace(/\[\d+\]$/, "[]")) && value) to.searchParams.append(name, value); });
            link.href = to.href;
        }
    });
    form.addEventListener("keydown", (event) => {
        if (event.key === " " && event.target.matches("[data-value]")) { event.preventDefault(); event.target.click(); }
    });
    addEventListener("popstate", () => go(location.href, { keep: false }));
    wide.addEventListener("change", () => { if (wide.matches && sheet.open) sheet.close(); });
    each("[data-lk-many] [data-value]", (one) => one.setAttribute("role", "checkbox"), form);
    read();
})();
