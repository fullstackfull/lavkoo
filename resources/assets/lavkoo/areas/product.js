/* The page of a product: its photographs over the whole screen, brought nearer with two fingers or two taps. */
(function () {
    "use strict";

    const page = document.querySelector(".lk-product"), over = document.getElementById("lk-photos");
    if (!page || !over) return;
    const main = page.querySelector(".quickviewSlider2"), line = over.querySelector(".lk-photos__line"), wrapper = line.querySelector(".swiper-wrapper");
    const count = over.querySelector(".lk-photos__count bdi"), ways = [...over.querySelectorAll(".lk-show__way")];
    let large = null;

    const photographs = () => [...main.querySelectorAll(".swiper-slide img")];
    const fill = () => wrapper.replaceChildren(...photographs().map((image) => {
        const slide = Object.assign(document.createElement("div"), { className: "swiper-slide" }), frame = Object.assign(document.createElement("div"), { className: "swiper-zoom-container" });
        frame.append(Object.assign(new Image(), { src: image.currentSrc || image.src, alt: image.alt }));
        slide.append(frame);
        return slide;
    }));
    const tell = (at) => { count.textContent = `${at + 1} / ${photographs().length}`; };

    const enlarge = (at) => window.lkNeeds("swiper").then(() => {
        if (!window.Swiper) return;
        window.lk.open("lk-photos");
        const many = photographs().length > 1;
        ways.forEach((way) => way.hidden = !many);
        count.parentElement.hidden = !many;
        if (!large) {
            fill();
            large = new window.Swiper(line, {
                initialSlide: at, spaceBetween: 32, zoom: { maxRatio: 4 }, keyboard: { enabled: true },
                navigation: { nextEl: ways[1], prevEl: ways[0] }, on: { slideChange: ({ activeIndex }) => tell(activeIndex) },
            });
        } else {
            large.slideTo(at, 0);
        }
        tell(at);
    });
    const now = () => main.swiper ? main.swiper.activeIndex : 0;

    main.addEventListener("click", (event) => {
        const photograph = event.target.closest(".easyzoom a");
        if (!photograph) return;
        event.preventDefault();
        enlarge(now());
    });
    page.querySelectorAll("[data-lk-photos]").forEach((button) => button.addEventListener("click", () => enlarge(now())));
    over.addEventListener("close", () => {
        if (!large) return;
        large.zoom.out();
        if (main.swiper) main.swiper.slideTo(large.activeIndex, 0);
    });

    /* What one buys stays beside what one reads, and is never taller than the window lets it be seen. */
    const sheet = page.querySelector(".lk-item__buy");
    new ResizeObserver(() => sheet.style.setProperty("--tall", `${sheet.offsetHeight}px`)).observe(sheet);
})();
