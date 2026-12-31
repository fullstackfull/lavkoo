/* Every page of a shop twice: once with the large sheets as they were written, once with the small ones it is served. Every element, those that are hidden among them,
   is asked for all it wears. What differs is printed; "0 differences" at the end means that the change is not to be seen.

     BASE=http://127.0.0.1:8871 SIGN_IN=somebody@shop.test:password node scripts/front/compare.js [family …]     (ENGLISH=1 for the other direction, ALL=1 for light and dark on both sizes) */
const { chromium } = require(process.env.PLAYWRIGHT || "playwright");
const fs = require("fs"), path = require("path");
const { addresses, signIn } = require("./pages");

const { BASE, SIGN_IN, ENGLISH, ALL } = process.env, only = process.argv.slice(2);
const sheet = (name) => fs.readFileSync(path.join(__dirname, "../../public/assets/front-end/css", `${name}.css`), "utf8");
const large = { base: ["theme", "master"], look: ["home", "responsive1", "style"], custom: ["custom"] };
const asItWas = (page) => page.route(/\/(first|rest)-(base|look|custom)\.min\.css/, (route) => {
    const [, part, group] = route.request().url().match(/\/(first|rest)-(\w+)\.min/);
    return route.fulfill({ contentType: "text/css", body: part === "first" ? large[group].map(sheet).join("\n") : "" });
});

const worn = (states) => {
    /* As a page looks once it was used: windows open, menus out, fields wrong. */
    document.querySelectorAll(".lk-waiting").forEach((one) => one.classList.remove("lk-waiting"));
    if (states) {
        document.querySelectorAll(".modal, .dropdown-menu, .collapse, .tab-pane, .toast, .offcanvas").forEach((one) => one.classList.add("show"));
        document.querySelectorAll(".form-control, .custom-control-input, .form-check-input").forEach((one) => one.classList.add("is-invalid"));
        document.querySelectorAll("form").forEach((one) => one.classList.add("was-validated"));
        document.querySelectorAll(".nav-link, .page-item, .list-group-item").forEach((one) => one.classList.add("active"));
    }
    const asked = `align-content align-items align-self appearance aspect-ratio background-attachment background-color background-image background-position-x background-position-y background-repeat background-size
        border-bottom-color border-bottom-left-radius border-bottom-right-radius border-bottom-style border-bottom-width border-collapse border-left-color border-left-style border-left-width border-right-color
        border-right-style border-right-width border-top-color border-top-left-radius border-top-right-radius border-top-style border-top-width bottom box-shadow box-sizing clip-path color column-gap content cursor
        direction display fill filter flex-basis flex-direction flex-grow flex-shrink flex-wrap float font-family font-size font-style font-weight grid-auto-flow grid-template-areas justify-content justify-items
        left letter-spacing line-height list-style-type margin-bottom margin-left margin-right margin-top max-height max-width min-height min-width object-fit object-position opacity order outline-style outline-width
        overflow-x overflow-y padding-bottom padding-left padding-right padding-top pointer-events position resize right row-gap stroke text-align text-decoration-line text-decoration-color text-indent text-overflow
        text-shadow text-transform top transform vertical-align visibility white-space word-break z-index`.split(/\s+/);
    const place = (one) => { const parent = one.parentElement; return parent ? `${place(parent)}>${one.tagName.toLowerCase()}${/^(?!swiper-|media-guide-)./.test(one.getAttribute("id") ?? "") ? `#${one.getAttribute("id")}` : ""}:${[...parent.children].filter((other) => other.tagName === one.tagName).indexOf(one)}` : "html"; };
    const said = {};
    for (const one of document.querySelectorAll("html, body, body *:not(script):not(style):not(link):not(noscript):not(noscript *)")) {
        for (const part of ["", "::before", "::after"]) {
            const style = getComputedStyle(one, part || null);
            if (part && (style.content === "none" || style.content === "normal")) continue;
            said[place(one) + part] = [one.className?.toString().slice(0, 60) ?? "", ...asked.map((name) => style.getPropertyValue(name))].join("\u0001");
        }
    }
    return { asked, said };
};

(async () => {
    const browser = await chromium.launch();
    let faults = 0, read = 0;
    for (const [width, height, colorScheme] of ALL ? [[360, 740, "light"], [360, 740, "dark"], [1366, 850, "light"], [1366, 850, "dark"]] : [[360, 740, "light"], [1366, 850, "dark"]]) for (const signed of SIGN_IN ? [false, true] : [false]) {
        const phone = width < 768;
        const sides = await Promise.all([true, false].map(async (old) => {
            const context = await browser.newContext({ viewport: { width, height }, isMobile: phone, hasTouch: phone, colorScheme, reducedMotion: "reduce" });
            await context.addInitScript((scheme) => { try { localStorage.setItem("lk-mode", scheme); } catch {} }, colorScheme);
            const page = await context.newPage();
            await page.route((url) => !BASE.includes(url.hostname), (route) => route.abort());
            if (old) await asItWas(page);
            if (signed) await signIn(page, BASE, SIGN_IN);
            if (ENGLISH) { await page.goto(BASE); await page.evaluate(async () => { const _token = document.querySelector("meta[name=_token]").content; await fetch("/change-language", { method: "POST", headers: { "X-Requested-With": "XMLHttpRequest" }, body: new URLSearchParams({ _token, language_code: "en" }) }); }); }
            return { page };
        }));
        for (const { family, address } of await addresses(sides[0].page, BASE)) {
            if (only.length ? !only.includes(family) : ["basket", "account"].includes(family) !== signed && family !== "home") continue;
            for (const states of [false, true]) {
                const [was, is] = await Promise.all(sides.map(async ({ page }) => {
                    if (!states) await page.goto(address, { waitUntil: "load" }).catch(() => null);
                    await page.waitForTimeout(states ? 300 : 1200);
                    return page.evaluate(worn, states).catch((error) => ({ asked: [], said: {}, error: String(error).slice(0, 200) }));
                }));
                const found = was.error || is.error ? { [`not read: ${was.error ?? is.error}`]: [""] } : {};
                for (const [place, all] of Object.entries(was.said)) {
                    if (is.said[place] === all) continue;
                    const [of, ...wears] = all.split("\u0001"), now = is.said[place]?.split("\u0001").slice(1), who = `${place.split(">").pop()} .${of}`;
                    if (!now) { (found["is not there"] ??= []).push(who); continue; }
                    wears.forEach((value, at) => { if (now[at] !== value) (found[`${was.asked[at]}: ${value.slice(0, 60)} -> ${now[at].slice(0, 60)}`] ??= []).push(who); });
                }
                read++;
                const lines = Object.entries(found);
                faults += lines.length;
                console.log(lines.length ? "DIFFERS" : "same", width, colorScheme, signed ? "customer" : "visitor", states ? "used" : "fresh", new URL(address).pathname + new URL(address).search, Object.keys(was.said).length);
                lines.slice(0, 12).forEach(([what, who]) => console.log(`    ${what}  (${who.length}) ${who[0]}`));
            }
        }
        for (const { page } of sides) await page.context().close();
    }
    await browser.close();
    console.log(`${read} pages read, ${faults} differences`);
})();
