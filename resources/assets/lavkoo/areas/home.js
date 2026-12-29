/** What the sections that sell do: the opening turns its pictures and a tab opens its shelf. What every composed page does stands in signature.js. */
document.addEventListener("DOMContentLoaded", () => {
    "use strict";
    const { lk } = window, done = new WeakMap();
    if (!lk) return;
    const each = (part, selector, work) => [...(part.matches?.(selector) ? [part] : []), ...part.querySelectorAll(selector)].forEach((element) => {
        if (!done.has(element)) { done.set(element, true); work(element); }
    });

    /* ---- the opening of a page: a row of slides a finger can push ---- */
    const opening = (root) => {
        const track = root.querySelector(".ml-hero__track"), slides = [...root.querySelectorAll(".ml-hero__slide")], points = [...root.querySelectorAll(".ml-hero__dots button")];
        const section = root.closest(".tbs") || root, goes = root.dataset.autoplay === "1" && slides.length > 1;
        const rests = new Set(["unseen"]);
        let at = 0, wanted = null;
        const rest = (why, does) => { does ? rests.add(why) : rests.delete(why); root.classList.toggle("is-resting", rests.size > 0); };
        const show = (place) => {
            at = place;
            slides.forEach((slide, one) => { slide.classList.toggle("is-active", one === at); slide.inert = one !== at; });
            points.forEach((point, one) => { point.classList.toggle("is-active", one === at); one === at ? point.setAttribute("aria-current", "true") : point.removeAttribute("aria-current"); });
        };
        const go = (place) => {
            wanted = (place + slides.length) % slides.length;
            show(wanted);
            track.scrollBy({ left: slides[wanted].getBoundingClientRect().left - track.getBoundingClientRect().left, behavior: lk.still() ? "auto" : "smooth" });
        };
        root.classList.add("is-resting");
        new IntersectionObserver(([entry]) => rest("unseen", !entry.isIntersecting), { threshold: .25 }).observe(root);
        section.addEventListener("mouseenter", () => rest("pointer", true));
        section.addEventListener("mouseleave", () => rest("pointer", false));
        root.addEventListener("focusin", (event) => rest("focus", event.target.matches(":focus-visible")));
        root.addEventListener("focusout", () => rest("focus", false));

        root.querySelectorAll("[data-rotate]").forEach((media) => {
            const pictures = [...media.querySelectorAll(".ml-frame")];
            let shown = 0;
            setInterval(() => {
                if (rests.size || document.hidden || lk.still() || section.classList.contains("is-held") || !media.closest(".is-active")) return;
                pictures[shown].classList.remove("is-on");
                shown = (shown + 1) % pictures.length;
                pictures[shown].classList.add("is-on");
            }, Number(media.dataset.rotate));
        });
        if (slides.length < 2) return;

        show(0);
        // A finger pushed the row: the slide most of which is in sight is the one that counts, unless a button is on its way to another.
        const sight = new IntersectionObserver((entries) => entries.forEach((entry) => {
            const place = slides.indexOf(entry.target);
            if (entry.intersectionRatio < .6 || (wanted !== null && wanted !== place)) return;
            wanted = null;
            if (place !== at) show(place);
        }), { root: track, threshold: .6 });
        slides.forEach((slide) => sight.observe(slide));
        track.addEventListener("pointerdown", () => { wanted = null; rest("touch", true); }, { passive: true });
        ["pointerup", "pointercancel"].forEach((name) => window.addEventListener(name, () => rest("touch", false), { passive: true }));
        points.forEach((point, place) => point.addEventListener("click", () => go(place)));
        root.querySelectorAll("[data-ml-slide]").forEach((button) => button.addEventListener("click", () => go(at + (button.dataset.mlSlide === "next" ? 1 : -1))));
        // The point fills for as long as the slide stays; that is the clock. It rests with everything else in a tab nobody looks at.
        if (goes) {
            root.classList.add("is-going");
            root.addEventListener("animationend", (event) => event.animationName === "lk-stays" && go(at + 1));
        }
    };

    /* ---- several shelves in one place ---- */
    const shelves = (bar) => {
        const tabs = [...bar.querySelectorAll("[data-ml-tab]")], panels = [...document.querySelectorAll(`[data-ml-tab-of="${bar.dataset.mlTabs}"]`)];
        const open = (place, focus) => {
            tabs.forEach((tab, one) => { tab.classList.toggle("is-active", one === place); tab.setAttribute("aria-selected", String(one === place)); tab.tabIndex = one === place ? 0 : -1; });
            panels.forEach((panel, one) => panel.classList.toggle("is-active", one === place));
            if (focus) tabs[place].focus();
            tabs[place].scrollIntoView({ block: "nearest", inline: "center", behavior: lk.still() ? "auto" : "smooth" });
        };
        tabs.forEach((tab, place) => {
            tab.addEventListener("click", () => open(place));
            tab.addEventListener("keydown", (event) => {
                const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key] * (getComputedStyle(bar).direction === "rtl" ? -1 : 1);
                if (step) { event.preventDefault(); open((place + step + tabs.length) % tabs.length, true); }
            });
        });
    };

    const start = (part) => {
        each(part, "[data-ml-slider]", opening);
        each(part, "[data-ml-tabs]", shelves);
    };
    start(document);
    document.addEventListener("lk:start", ({ detail }) => start(detail));
});
