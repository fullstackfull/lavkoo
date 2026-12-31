/* Which rules of the older sheets a page of the shop really wears. They are written to resources/assets/front/first.json, and scripts/build-front.sh puts them in the
   small sheets a page waits for; the rest of each sheet comes without holding the page. A rule that is missed here arrives a moment later, never not at all.

     BASE=http://127.0.0.1:8871 SIGN_IN=somebody@shop.test:password node scripts/front/measure-first.js     (needs playwright and postcss; PLAYWRIGHT and FRONT_TOOLS say where they are) */
const { chromium } = require(process.env.PLAYWRIGHT || "playwright");
const fs = require("fs"), path = require("path"), postcss = require(require.resolve("postcss", { paths: [process.env.FRONT_TOOLS || "."] }));
const { addresses, signIn } = require("./pages");

const base = process.env.BASE, root = path.join(__dirname, "../..");
const sheets = ["theme", "home", "responsive1", "style", "custom"];

const matching = (sources) => {
    const states = /::?(?:-webkit-|-moz-|-ms-)[\w-]+(?:\([^()]*\))?|::[\w-]+|:(?:before|after|hover|focus|focus-within|focus-visible|active|visited|link|checked|disabled|enabled|valid|invalid|placeholder-shown|target)\b/g;
    const worn = {};
    for (const [name, selectorsOf] of Object.entries(sources)) {
        worn[name] = selectorsOf.filter((selectors) => {
            const bare = selectors.replace(states, "").split(",").map((one) => one.trim().replace(/[>+~]\s*$/, "$&*") || "*").join(",");
            try { return document.querySelector(bare) !== null; } catch { return true; }
        });
    }
    return worn;
};

(async () => {
    const sources = Object.fromEntries(sheets.map((name) => {
        const selectors = new Set();
        postcss.parse(fs.readFileSync(path.join(root, `public/assets/front-end/css/${name}.css`), "utf8")).walkRules((rule) => { if (rule.parent.name !== "keyframes") selectors.add(rule.selector); });
        return [name, [...selectors]];
    }));
    const all = Object.fromEntries(sheets.map((name) => [name, new Set()]));
    const browser = await chromium.launch();
    for (const [width, height] of [[360, 740], [1366, 850]]) {
        for (const signed of [false, true]) {
            const phone = width < 768, context = await browser.newContext({ viewport: { width, height }, isMobile: phone, hasTouch: phone, ...(phone ? { userAgent: "Mozilla/5.0 (Linux; Android 11; SM-A105F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36" } : {}) });
            const page = await context.newPage();
            await page.route((url) => !base.includes(url.hostname), (route) => route.abort());
            if (signed && await signIn(page, base, process.env.SIGN_IN) !== true) { console.log("nobody could sign in"); continue; }
            for (const { address } of await addresses(page, base)) {
                const answer = await page.goto(address, { waitUntil: "load" }).catch(() => null);
                await page.waitForTimeout(400);
                const worn = await page.evaluate(matching, sources).catch(() => null);
                if (worn) sheets.forEach((name) => worn[name].forEach((selectors) => all[name].add(selectors)));
                console.log(width, signed ? "customer" : "visitor", answer?.status(), new URL(page.url()).pathname, worn ? sheets.map((name) => all[name].size).join(" ") : "not read");
            }
            await context.close();
        }
    }
    await browser.close();
    fs.writeFileSync(path.join(root, "resources/assets/front/first.json"), JSON.stringify(Object.fromEntries(sheets.map((name) => [name, [...all[name]].sort()])), null, 1) + "\n");
})();
