/* The journal: how far an article is read, which part of it one is at, and its address to take along. In the app the page is shown when it has come. */
document.addEventListener("DOMContentLoaded", () => {
    "use strict";

    const waits = document.getElementById("app-blog-preloader");
    if (waits) waits.classList.add("is-gone");

    const chosen = document.querySelector(".lk-journal__subjects [aria-current]");
    if (chosen) chosen.parentElement.scrollLeft = chosen.offsetLeft - chosen.parentElement.clientWidth / 2 + chosen.offsetWidth / 2;

    const text = document.querySelector(".lk-article__text");
    if (!text) return;

    const read = document.querySelector("[data-lk-read]"), links = [...document.querySelectorAll(".lk-article__contents a")];
    const parts = links.map((link) => document.getElementById(link.hash.slice(1)));
    if (matchMedia("(max-width: 991.98px)").matches && links.length) links[0].closest("details").open = false;
    let asked = false;
    const measure = () => {
        asked = false;
        const { top, height } = text.getBoundingClientRect();
        read.style.setProperty("--read", Math.max(0, Math.min(1, (innerHeight * .6 - top) / height)));
        const here = parts.reduce((last, part, at) => (part && part.getBoundingClientRect().top < innerHeight * .4 ? at : last), -1);
        links.forEach((link, at) => link.classList.toggle("is-here", at === here));
    };
    addEventListener("scroll", () => { if (!asked) { asked = true; requestAnimationFrame(measure); } }, { passive: true });
    measure();

    const copy = document.querySelector("[data-lk-copy]");
    copy.addEventListener("click", async () => {
        try { await navigator.clipboard.writeText(copy.dataset.lkCopy); } catch { return prompt(copy.getAttribute("aria-label"), copy.dataset.lkCopy); }
        window.lk.say(copy.dataset.said, { kind: "good" });
    });
});
