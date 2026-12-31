/* The older sheets and scripts of the shop, made small. Run by scripts/build-front.sh, which fetches the three tools it needs.

   A sheet is served in two parts. `first-…` holds the rules that pages of the shop were seen to wear (resources/assets/front/first.json, written by
   measure-first.js), and a page waits for it. `rest-…` holds the sheet in its old order and place and comes without holding the page. Left out of it is a rule
   only when the name of its class stands nowhere: in no page, no script, no text and no value of the project, not as the beginning of a name that is put
   together, and not among the names people use in the words they write themselves. */
const fs = require("fs"), path = require("path"), { createHash } = require("crypto");
const tools = process.env.FRONT_TOOLS, tool = (name) => require(require.resolve(name, { paths: [tools] }));
const { PurgeCSS } = tool("purgecss"), postcss = tool("postcss"), esbuild = tool("esbuild");

process.chdir(path.join(__dirname, "../.."));
const front = "public/assets/front-end", first = JSON.parse(fs.readFileSync("resources/assets/front/first.json", "utf8"));
const groups = { base: ["theme", "master"], look: ["home", "responsive1", "style"], custom: ["custom"] };
const scripts = {
    [`${front}/js/custom.js`]: `${front}/js/custom.min.js`,
    [`${front}/js/theme.js`]: `${front}/js/theme.min.js`,
    [`${front}/js/sweet_alert.js`]: `${front}/js/sweet_alert.min.js`,
    [`${front}/js/account-order-details.js`]: `${front}/js/account-order-details.min.js`,
    "public/assets/back-end/js/toastr.js": `${front}/js/toastr.min.js`,
    "resources/assets/front-end/plugin/swiper/swiper-bundle.min.js": `${front}/plugin/swiper/swiper-bundle.min.js`,
};

const spoken = ["resources/themes", "resources/views", "app", "Modules", "config", "database/data", "resources/lang/en", "resources/assets/lavkoo", `${front}/js`, `${front}/auction`, `${front}/vendor`, `${front}/plugin`,
    "public/assets/back-end/js", "public/assets/backend/file-validation", "public/assets/backend/libs", "public/assets/modules", "public/js"];
const filesOf = (folder) => fs.existsSync(folder) ? fs.readdirSync(folder, { withFileTypes: true }).flatMap((entry) => {
    const place = `${folder}/${entry.name}`;
    return entry.isDirectory() ? filesOf(place) : /\.(php|js|json|html)$/.test(entry.name) ? [place] : [];
}) : [];
const content = spoken.flatMap(filesOf);

/* `"badge-" + kind` in a script and `badge-{{ $kind }}` in a page: every class that begins so is kept. */
const beginnings = new Set(content.flatMap((file) => [...fs.readFileSync(file, "utf8").matchAll(/(?<![\w-])([A-Za-z_]\w*(?:-\w+)*-{1,2})(?=['"`{$])/g)].map((found) => found[1])));
const written = /^(row|col|container|table|text|float|img|list|btn|w|h|figure|align|border|rounded|alert|badge|card|media|font|bg|ql|note|ck|blockquote|lead|small|embed|image|clearfix|d|[mp][tblrxyse]?)(-|$)/;
const beginsSo = new RegExp(`^(${[...beginnings].map((one) => one.replace(/[-.*+?^${}()|[\]\\]/g, "\\$&")).join("|")})`);

const stamp = (files) => `/* ${files.map((file) => `${path.basename(file)} ${createHash("sha1").update(fs.readFileSync(file)).digest("hex").slice(0, 12)}`).join(", ")} */\n`;
const small = (code, loader) => esbuild.transformSync(code, { loader, minify: true, legalComments: "inline", logLevel: "error" }).code;

(async () => {
    for (const [group, names] of Object.entries(groups)) {
        const files = names.map((name) => `${front}/css/${name}.css`);
        let worn = "", rest = "";
        for (const [index, file] of files.entries()) {
            const css = fs.readFileSync(file, "utf8"), wanted = first[names[index]] && new Set(first[names[index]]);
            const tree = postcss.parse(css);
            if (wanted) {
                tree.walkAtRules(/^(font-face|keyframes|-webkit-keyframes|import)$/, (rule) => rule.remove());
                tree.walkRules((rule) => { if (!wanted.has(rule.selector)) rule.remove(); });
                tree.walkAtRules((rule) => { if (rule.nodes && rule.nodes.length === 0) rule.remove(); });
            }
            worn += tree.toString() + "\n";
            const [kept] = await new PurgeCSS().purge({ content, css: [{ raw: css }], safelist: [written, beginsSo], defaultExtractor: (text) => text.match(/[A-Za-z0-9_-]+/g) || [] });
            rest += kept.css + "\n";
        }
        fs.writeFileSync(`${front}/css/first-${group}.min.css`, stamp([...files, "resources/assets/front/first.json"]) + small(worn, "css"));
        fs.writeFileSync(`${front}/css/rest-${group}.min.css`, stamp(files) + small(rest, "css"));
    }
    for (const [from, to] of Object.entries(scripts)) fs.writeFileSync(to, stamp([from]) + small(fs.readFileSync(from, "utf8"), "js"));
})();
