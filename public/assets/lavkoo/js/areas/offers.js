/** A set goes into the basket with one touch, and so does the code of a coupon to where it is needed. */
document.addEventListener("DOMContentLoaded", () => {
    "use strict";
    const { lk } = window, done = new WeakMap();
    if (!lk) return;
    const each = (part, selector, work) => [...(part.matches?.(selector) ? [part] : []), ...part.querySelectorAll(selector)].forEach((element) => {
        if (!done.has(element)) { done.set(element, true); work(element); }
    });

    /* ---- a code goes with one touch, and its ticket says so ---- */
    const copies = (button) => button.addEventListener("click", async () => {
        const code = button.dataset.mlCopy, said = button.querySelector("[data-said]");
        try {
            await navigator.clipboard.writeText(code);
        } catch {
            // A page without a secure address has no clipboard of its own.
            const field = Object.assign(document.createElement("textarea"), { value: code, readOnly: true });
            field.style.cssText = "position:fixed;opacity:0";
            document.body.append(field); field.select(); document.execCommand("copy"); field.remove(); button.focus();
        }
        button.classList.add("is-copied");
        if (said) said.textContent = said.dataset.said;
        setTimeout(() => { button.classList.remove("is-copied"); if (said) said.textContent = ""; }, 1800);
    });

    /* ---- the set goes into the basket one after the other, so its lines stand there in order ---- */
    const bundle = (button) => button.addEventListener("click", async () => {
        const $ = window.jQuery, address = document.querySelector("#route-cart-add"), forms = [...button.closest(".ml-bundle").querySelectorAll(".ml-bundle__form")];
        if (!$ || !address || button.dataset.pending) return;
        const words = button.innerHTML;
        let refused = "";
        button.dataset.pending = "1"; button.textContent = button.dataset.busy;
        for (const form of forms) {
            await new Promise((goOn) => $.post({ url: $(address).data("url"), headers: { "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content") }, data: $(form).serializeArray().concat({ name: "buy_now", value: 0 }) })
                .done((answer) => { if (answer.status === 0) refused = answer.message || refused; })
                .fail(({ responseJSON }) => { refused = responseJSON?.message || refused || window.inTheirWords("An unexpected error occurred. Please try again."); }).always(() => goOn()));
        }
        delete button.dataset.pending; button.innerHTML = words;
        refused ? lk.say(refused, { kind: "wrong" }) : lk.done(button);
        window.updateNavCart?.(() => window.openCartDrawer?.());
    });

    const start = (part) => {
        each(part, "[data-ml-copy]", copies);
        each(part, "[data-ml-bundle]", bundle);
    };
    start(document);
    document.addEventListener("lk:start", ({ detail }) => start(detail));
});
