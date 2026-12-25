# LAVKOO Signature Glass & Theme Studio 2.0

The one page that says what was built, where it lives, what was measured and what is still open.
Branch `feature/lavkoo-theme-studio-v2` in `lavkoo` and `lavkooapp`, from `main`. Nothing here is merged, published or switched on.

Theme Studio has pages of its own: [what it does and how to extend it](THEME_STUDIO_PRO.md), [the acceptance run of every component](BUILDER_ACCEPTANCE.md), [the six ready-made themes](STARTER_THEMES.md).

## Where it stands

| Phase | State |
|---|---|
| 1 Source assessment | done |
| 2 Visual foundation | done |
| 3 Motion and performance | done, measured in a lab only |
| 4 Website | done for every page reached by the review below |
| 5 Customer app | see `docs/theme-v2/STATUS.md` of `lavkooapp` |
| 6 Theme Studio 2.0 | done |
| 7 Six ready-made themes and market compatibility | done |
| 8 Final visual QA | done for the website and the studio: [screenshots](screenshots), [recordings](recordings) |
| 9 Closing round: polish, Arabic, acceptance, purchase end to end, six markets, speed | done; what needs a person or a real device is under "What only an outside test can close" |

**Six ready-made themes, one engine** (the owner's later instruction, which replaces "one theme" of the same week): LAVKOO Signature Glass, Pure Ivory, Forest, Soft Beauty, Celebration
and Classic. Each is a set of values of the same contract, so a surface receives the resolved values and an app build that knows no name of a look draws them all the same. A storefront keeps
as many themes as it likes and shows its customers one: starting from a ready-made theme writes an inactive theme with one draft, publishing it publishes it, and showing it to customers is an
act of its own (or a box to tick while publishing). The theme set aside keeps its versions and can be shown again. Classic is the earlier flat storefront: no glass, no motion, square corners,
and the colours a version already had in the older settings.

**A release of this branch shows the new look at once**, on every market, whether or not anybody opens the studio: a stored version without a look is drawn in Signature Glass.
Nothing stored is rewritten or deleted, so the way back is to install the previous release, or to choose Classic. Every theme that is not the one customers see is listed apart, where it can be
opened, shown, exported or deleted.

## What was studied, and what was done with it

Reference: `ecommerce-vendor`, branch `feat-storefront-glass-home` (identical to `stage`); `perf-efficiency-pass`, `perf-leftovers` and `fix-vendor-test-findings`
were read for what they change in the storefront only. No file, name, colour, key, text or rule of it was copied.

| Reference file or feature | What LAVKOO had | Decision |
|---|---|---|
| `styles_glass`, `styles_glass_pages`, `styles_glass_product` | Bootstrap 4 theme, plain cards | **Adapt.** The idea of one glass pane with a body, an edge and a gloss; rewritten as mixins driven by typed tokens (`_base.scss`) |
| `scripts_glass`: header that gathers, lite mode, hero turns, rise on arrival | sticky header, slider | **Adapt.** Header gathers with transform alone; weak devices get solid panes; the pointer-leaning hero is skipped (cost without meaning) |
| `header_glass`, `preference_toggles` | header with search, cart, account, language | **Improve.** The markup and every route of it stay; light and dark added |
| `page_motion`, `page_motion_styles` | none | **Adapt.** Cross-document view transitions and one travelling product photo; the header is named only while pages change, or its glass stops blurring |
| `opening_script`, `opening_styles`, `pages_script`, `browsing_script` (pages opened inside pages, prefetch) | full page loads | **Skip.** They keep pages of the shop in memory. Cart, price, country and session belong to the server here, and a kept page could show an old one |
| `view_memory` | none | **Adapt.** Only the light or dark choice, in `localStorage`; never currency, language or account |
| `home.blade`, `home_hero`, `home_rails`, `home_blocks`, `home_brands`, `home_promises` | section registry of the theme engine | **Reuse ours.** The sections, their schedule and markets exist; they gain the new look and three settings each |
| `product_card`, `gallery`, `buy_bar`, `actions`, `quick_view` | product card, gallery, quick view | **Improve.** Same markup and handlers; sticky buying bar and press feedback added |
| `ThemeEngineService`, `ThemeStarterPresets` | themes, versions, revisions, per-surface publishing, schedule, rollback | **Reuse ours**, which does more; its many themes become one |
| `WcagContrastValidator` | `PublishValidator` | **Improve.** Contrast of the look, light and dark, over glass, is checked before publishing |
| `ThemeStudioPage`, `theme-studio.blade` (Filament) | Theme Builder and App Builder | **Improve ours.** Filament is not brought in |
| `QuickEditSlots`, `quick_slot`, `quick_edit_assets` | click on a section selects it | **Adapt.** Empty places and "+" are put into the preview frame by the editor's script, so a visitor's page never carries them |
| `StorefrontContent`, `StorefrontBasicsPage` | business pages and settings | **Skip** |
| `perf-*` branches | own caches | **Skip** the page cache; keep the habit of sizes, lazy images and deferred scripts |

## How it works

* `app/Services/Theme/Experience/` holds the contract: every value has a group, a type, bounds and a default. A value it does not know, or out of bounds, is refused
  when it is saved and ignored when it is drawn. No text of a setting ever reaches the page as CSS, HTML or script.
* A look is stored sparse under `settings.experience` of a version: the changed values, and `app` for what differs in the customer app. A value that is
  absent is inherited: defaults, then the shared brand, then the market, then the app.
* The website receives typed custom properties and `data-lk-*` attributes; the app receives `tokens.experience`, beside the older `colors`, `typography` and `layout`, which
  are filled from the look so an app of an older build keeps working. The shape is in [experience-contract.json](experience-contract.json).
* Motion has four levels, one spelling everywhere: `off`, `subtle`, `elegant`, `enhanced`. The device's reduced motion wins over the theme.
* The studio edits a draft only. Undo and redo are kept for the draft on the server; a drag of a slider is one step.

## Decisions

* **Glass is live in few places** (header, bottom bar, open menus, the hero caption). Cards are solid with a glass edge, so a list of products costs no blur.
* **Prices, totals, payment and forms sit on solid surfaces.**
* **Pages are not kept or prefetched**, for the reason above.
* **The first publish of a storefront puts its theme in service**; from then on another theme takes its place only when somebody says so. A design from a file or from another market becomes a
  draft of that market's own theme, or a theme of its own where that is asked for.
* **The picture of the hero is framed in the studio**: how it fills its place, and the point that always stays in view, on every width.
* **The scoped employee** could not reach the studio's own controller; it now stands in the list of theme screens, behind the same market check as the builder.
* **A market follows the look of the brand only while it chose nothing itself.** A market with colours or measures of its own in the older settings stays as it is when another market
  publishes a look, until somebody chooses a look for it. While a look is worn, the older form shows those fields locked.
* **No migration** was needed.


The look is compiled by `scripts/build-look.sh` and its result is committed, so a release installs files and builds nothing.

## Performance, before and after

Lab only: headless Chromium in one container, the same machine and the same sample data for both. "Phone" is 390×844 with the processor slowed four times and about 1.6 Mbps with
150 ms. "Before" is `main`. "After" is this branch on 2026-12-25, the median of three to seven loads. INP is the slowest answer to a few scripted taps, not a field value.

| Page | LCP before | LCP after | CLS before | CLS after | INP before | INP after | Weight before | Weight after |
|---|---|---|---|---|---|---|---|---|
| Home, desktop | 1068 ms | 612 ms | 0.037 | 0.001 | 24 ms | 128 ms | 2031 KB | 1287 KB |
| Home, phone | 10716 ms | 2348 ms | 0.000 | 0.005 | 56 ms | 64 ms | 2145 KB | 1170 KB |
| Products, desktop | 624 ms | 828 ms | 0.000 | 0.014 | 24 ms | 88 ms | 1994 KB | 1226 KB |
| Products, phone | 3104 ms | 2400 ms | 0.000 | 0.002 | 24 ms | 40 ms | 2327 KB | 1142 KB |
| Product, desktop | 652 ms | 668 ms | 0.000 | 0.001 | 16 ms | 56 ms | 1604 KB | 1085 KB |
| Product, phone | 2816 ms | 2136 ms | 0.000 | 0.000 | 40 ms | 32 ms | 1930 KB | 944 KB |

Read with care:

* The targets (LCP 2.5 s, CLS 0.1, INP 200 ms) are met on every line. The product list on a phone was 2.58 s: pictures of the closed filter no longer load first, seven style sheets that
  paint nothing above the fold no longer hold the page, and a web font no page used is gone. No picture lost quality and no library was added.
* That line is the closest to its target. While another job loaded the same machine it read 2.41, 2.46 and once 2.78 s; on the quiet machine, 2.40 s over seven loads.
* The home pages do not show the same sections in both looks, so their difference is of two pages, not of one style. The list and the product are the fair comparison.
* Two desktop pages paint later than before, and a tap is answered later on most pages. That is the price of the glass, and it stays under the target.
* No real phone and no field data were at hand. Safari and Firefox were not run.

## Accessibility

axe-core with the rules of WCAG 2.2 AA, light and dark, on 21 pages (home, list, product, cart, checkout, payment, wallet, loyalty, orders, addresses, profile, wish list, tickets, referral,
sign-in, contact, terms, help, brands, categories, sellers): no finding left. Buttons, fields and rows without a name were given one. The studio is clean too, except for one pale grey (`#8792a6`) of
the admin panel's own shell, which every admin page shares and this work does not touch. A machine finds only part of what matters: nobody has yet read the shop with a
screen reader.

## Tests

| What | Result |
|---|---|
| The theme's own tests (contract, the six looks, inheritance, bounds, contrast, preview, publish, rollback, copy between markets, undo, app payload, languages) | pass on SQLite, and on MariaDB 10.11 in strict mode |
| Theme, StaffScope, Permissions, Storefront, Security, Localization, Ci, before the last fixes | what failed was registers that did not know the new routes, and one fault of mine: scheduling read a theme that could not be read. All fixed, and those tests pass |
| Everything else (cart, coupons, checkout, orders, payment, wallet, loyalty, markets, seller API) | runs in the CI of pull request 264 |

**A whole purchase, in this branch and in `main` side by side**, each on its own test database: sign in, search, cart, coupon, shipping, address, payment, the order and its page. Cash on
delivery, and a card through a stand-in for the PayTabs server that ran on this machine. Both sides gave the same totals (65.40, coupon 5.60, shipping 15.00), the same states of order and
payment, the same stock, and left the wallet untouched. The cash purchase was repeated at the size of a phone. No real provider was called.

**Six markets**: `EachOfTheSixMarketsKeepsItsOwnLookTest` publishes six looks and reads each market's website and app back: no look, draft or setting of one appears in another, a change of
the default market moves nothing, and an app that does not know the look still finds the fields it reads.

**The studio in a browser**: colour, radius and blur changed on a draft, taken back and done again, seen at the width of a phone and of a desk, published, and read on the shop. The whole
run is one film: [studio-design-to-publish.mp4](recordings/studio-design-to-publish.mp4).

An independent reading of the whole change found no way in for a script and no way across markets, and ten faults in inheritance, undo, copying and export. All ten are repaired, each
with a test, or with a run in the browser where the fault was in the studio's own script (undo and publish now wait for a change that is still being saved).

## Arabic

[ARABIC_REVIEW.md](ARABIC_REVIEW.md): what was reworded, the words in use, and nine choices for the owner. **No native reader has read it yet**, and R5 stays open until one does.

## Pictures

[screenshots](screenshots): taken from the running shop and studio, with sample products. `before-after-*` hold `main` on the left and this branch on the right.
[recordings](recordings): the header that gathers, the travelling product photo, add to cart, light and dark, the bottom bar, and the studio from a change to the published shop.

## Putting it on the server

Nothing here deploys anything. When the owner decides to:

1. **Read the check "What this change asks of a deployment"** of the pull request: it lists what this change alone needs. It has no migration, no new package, and deletes no file.
2. **Build the package** with `scripts/deploy/build-overlay.php --base=<what the server runs> --head=<the release>`, and add `--outside=public` after
   reading what lies there: the 21 files of `public/assets/lavkoo` and `public/assets/front-end/css/theme.css`. Tried from `main` to this branch: the package builds, nothing is refused.
3. **Back up, install, then `php artisan optimize:clear`**, as `docs/gcc/RELEASE_PATH_BEYOND_THE_OVERLAY.md` describes.
4. **Look at the shop**: home, list, product, cart, payment page and an order, in light and dark, on a phone and on a desk. The new look is live from this moment.
5. **Way back**: install the previous package and clear the caches. No data has to be restored.

**Why "Deployment overlay" is red, here and on every pull request.** That check does not judge this change. It packs everything between the commit the pilot server runs (`698aa1e`, of
2026-11-06) and the pull request, and refuses because files deleted since then, `composer.json`, `composer.lock` and folders outside the application cannot be installed by copying. Its
refusal is true and it stays as it is: neither the check nor its base was touched. It turns green when the server is brought up to date and `PILOT_BASELINE` is set to that commit, which is
a production step for the owner. It is recorded in `docs/gcc/OWNER_DECISION_REGISTER.md`, section 0, row 12.

## What only an outside test can close

* A real phone, Android and iPhone, above all the smoothness of glass and motion. Lab figures are lab figures.
* An iOS build, which needs macOS and the owner's signing.
* Safari and Firefox.
* A native Arabic reader (R5), and somebody who uses a screen reader.

## Known limitations

* The sample products are drawn pictures. With real photographs on a coloured ground, `product.image_background` may need another choice.
* The text of a banner that is linked from Banner Setup has one language and wins over the text of the slide, as before.
* A browser without `backdrop-filter` gets solid panes, and one without cross-document transitions simply changes pages.
