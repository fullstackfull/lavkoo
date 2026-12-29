/* The pages the shop tells of itself: a letter is signed while it is written, a question is found by its words, a long page has its contents beside it. */
document.addEventListener("DOMContentLoaded", () => {
    "use strict";

    const signed = document.querySelector("[data-lk-signed]"), name = document.getElementById("cf-name");
    if (signed && name) {
        const sign = () => { signed.textContent = ""; if (name.value.trim()) signed.append(signed.dataset.lkSigned, Object.assign(document.createElement("b"), { textContent: name.value.trim() })); };
        name.addEventListener("input", sign);
        sign();
    }
    const letter = document.getElementById("contact-form");
    if (letter) letter.addEventListener("submit", () => letter.classList.add("is-waiting"));

    const sent = document.querySelector(".lk-letter__sent");
    if (sent) sent.closest(".lk-letter").scrollIntoView({ block: "center" });

    /* ---- a question by its words: an alef is an alef, whatever stands on it ------------------------------------------------------------------------------------- */
    const plain = (text) => text.toLowerCase().replace(/œ/g, "oe").normalize("NFKD").replace(/[\u0300-\u036f\u064B-\u0655\u0640]/g, "").replace(/[\u0623\u0625\u0622]/g, "\u0627").replace(/\u0629/g, "\u0647").replace(/\u0649/g, "\u064A");
    const find = document.querySelector("[data-lk-find]");
    if (find) {
        const list = document.querySelector(find.dataset.lkFind), none = document.querySelector("[data-lk-none]");
        const asked = [...list.children].map((one) => ({ one, words: plain(one.textContent) }));
        find.addEventListener("input", () => {
            const wanted = plain(find.value).split(/\s+/).filter(Boolean);
            asked.forEach(({ one, words }) => { one.hidden = !wanted.every((word) => words.includes(word)); });
            none.hidden = asked.some(({ one }) => !one.hidden);
        });
    }
    const wanted = /^#faq-ask-\d+$/.test(location.hash) && document.querySelector(location.hash);
    if (wanted) { wanted.click(); wanted.focus(); }

    /* ---- the contents of a long page --------------------------------------------------------------------------------------------------------------------------- */
    const contents = document.querySelector("[data-lk-contents]"), text = contents && document.querySelector(contents.dataset.lkContents);
    if (!text) return;
    const parts = [...text.querySelectorAll("h2, h3")].filter((part) => part.textContent.trim());
    if (parts.length < 3) return;
    const links = parts.map((part, at) => {
        part.id = part.id || `part-${at + 1}`;
        const line = document.createElement("li"), link = Object.assign(document.createElement("a"), { href: `#${part.id}`, textContent: part.textContent.trim() });
        line.append(link);
        contents.querySelector("ol").append(line);
        return link;
    });
    contents.hidden = false;
    const read = new Set();
    const watch = new IntersectionObserver((seen) => {
        seen.forEach(({ target, isIntersecting }) => read[isIntersecting ? "add" : "delete"](target));
        const here = parts.findIndex((part) => read.has(part));
        if (here >= 0) links.forEach((link, at) => link.classList.toggle("is-here", at === here));
    }, { rootMargin: "-15% 0px -55%" });
    parts.forEach((part) => watch.observe(part));
});
