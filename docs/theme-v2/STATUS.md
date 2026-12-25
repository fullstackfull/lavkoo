# LAVKOO Signature Glass & Theme Studio 2.0

The one page that says what was built, where it lives, what was measured and what is still open.
Branch `feature/lavkoo-theme-studio-v2` in `lavkoo` and `lavkooapp`, from `main`. Nothing here is merged, published or switched on.

## Where it stands

| Phase | State |
|---|---|
| 1 Source assessment | done |
| 2 Visual foundation | done |
| 3 Motion and performance | done, measured in a lab only |
| 4 Website | done for every page reached by the review below |
| 5 Customer app | see `docs/theme-v2/STATUS.md` of `lavkooapp` |
| 6 Theme Studio 2.0 | done |
| 7 Presets and market compatibility | done |
| 8 Final visual QA | done for the website and the studio: [screenshots](screenshots), [recordings](recordings) |

A shop that never opens the studio keeps its look: a version with no look is drawn as `main` draws it, and that is the preset called Classic. Three repairs reach it all the same: names
for screen readers, a section text written per language, and a newsletter form that did nothing and now subscribes.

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
| `ThemeEngineService`, `ThemeStarterPresets` | themes, versions, revisions, per-surface publishing, schedule, rollback | **Reuse ours**, which does more; presets become data of the same engine |
| `WcagContrastValidator` | `PublishValidator` | **Improve.** Contrast of the look, light and dark, over glass, is checked before publishing |
| `ThemeStudioPage`, `theme-studio.blade` (Filament) | Theme Builder and App Builder | **Improve ours.** Filament is not brought in |
| `QuickEditSlots`, `quick_slot`, `quick_edit_assets` | click on a section selects it | **Adapt.** Empty places and "+" are put into the preview frame by the editor's script, so a visitor's page never carries them |
| `StorefrontContent`, `StorefrontBasicsPage` | business pages and settings | **Skip** |
| `perf-*` branches | own caches | **Skip** the page cache; keep the habit of sizes, lazy images and deferred scripts |

## How it works

* `app/Services/Theme/Experience/` holds the contract: every value has a group, a type, bounds and a default. A value it does not know, or out of bounds, is refused
  when it is saved and ignored when it is drawn. No text of a setting ever reaches the page as CSS, HTML or script.
* A look is stored sparse under `settings.experience` of a version: `engine`, `preset`, the changed values, and `app` for what differs in the customer app. A value that is
  absent is inherited: defaults, then preset, then the shared brand, then the market, then the app.
* The website receives typed custom properties and `data-lk-*` attributes; the app receives `tokens.experience`, beside the older `colors`, `typography` and `layout`, which
  are filled from the look so an app of an older build keeps working. The shape is in [experience-contract.json](experience-contract.json).
* Motion has four levels, one spelling everywhere: `off`, `subtle`, `elegant`, `enhanced`. The device's reduced motion wins over the theme.
* The studio edits a draft only. Undo and redo are kept for the draft on the server; a drag of a slider is one step.

## Decisions

* **Glass is live in few places** (header, bottom bar, open menus, the hero caption). Cards are solid with a glass edge, so a list of products costs no blur.
* **Prices, totals, payment and forms sit on solid surfaces.**
* **Pages are not kept or prefetched**, for the reason above.
* **Presets change a draft and never publish.** Classic stays in the same list.
* **The scoped employee** could not reach the studio's own controller; it now stands in the list of theme screens, behind the same market check as the builder.
* **A market follows the look of the brand only while it chose nothing itself.** A market with colours or measures of its own in the older settings stays as it is when another market
  publishes a look, until somebody chooses a look for it. While a look is worn, the older form shows those fields locked.
* **No migration** was needed.


The look is compiled by `scripts/build-look.sh` and its result is committed, so a release installs files and builds nothing.

## Performance, before and after

Lab only: headless Chromium in one container, the same machine, the same sample data and the same server for both; the median of three loads. "Phone" is 390×844 with the
processor slowed four times and about 1.6 Mbps with 150 ms. "Before" is Classic, which is what `main` draws. INP is the slowest answer to a few scripted taps, not a field value.

| Page | LCP before | LCP after | CLS before | CLS after | INP before | INP after | Weight before | Weight after |
|---|---|---|---|---|---|---|---|---|
| Home, desktop | 1068 ms | 616 ms | 0.037 | 0.001 | 24 ms | 104 ms | 2031 KB | 1282 KB |
| Home, phone | 10716 ms | 2288 ms | 0.000 | 0.006 | 56 ms | 80 ms | 2145 KB | 1172 KB |
| Products, desktop | 624 ms | 736 ms | 0.000 | 0.001 | 24 ms | 56 ms | 1994 KB | 1224 KB |
| Products, phone | 3104 ms | 2580 ms | 0.000 | 0.002 | 24 ms | 40 ms | 2327 KB | 1145 KB |
| Product, desktop | 652 ms | 668 ms | 0.000 | 0.001 | 16 ms | 80 ms | 1604 KB | 1083 KB |
| Product, phone | 2816 ms | 2488 ms | 0.000 | 0.000 | 40 ms | 32 ms | 1930 KB | 975 KB |

Read with care:

* The targets (LCP 2.5 s, CLS 0.1, INP 200 ms) are met on all but one line: **the product list on a phone is at 2.58 s**, 80 ms over.
* The home pages do not show the same sections in both looks, so their difference is of two pages, not of one style. The list and the product are the fair comparison.
* Two desktop pages paint later than before (112 ms and 16 ms), and a tap is answered later on most pages. That is the price of the glass, and it stays under the target.
* No real phone and no field data were at hand. Safari and Firefox were not run.

## Accessibility

axe-core with the rules of WCAG 2.2 AA, light and dark, on 21 pages (home, list, product, cart, checkout, payment, wallet, loyalty, orders, addresses, profile, wish list, tickets, referral,
sign-in, contact, terms, help, brands, categories, sellers): no finding left. Buttons, fields and rows without a name were given one, in Classic too. In the studio three findings
remain, all of them pale words of the panel's own shell, which this work does not touch. A machine finds only part of what matters: nobody has yet read the shop with a
screen reader.

## Tests

| What | Result |
|---|---|
| The theme's own tests (contract, presets, inheritance, bounds, contrast, preview, publish, rollback, copy between markets, undo, app payload, languages) | pass on SQLite, and on MariaDB 10.11 in strict mode |
| Theme, StaffScope, Permissions, Storefront, Security, Localization, Ci, before the last fixes | what failed was registers that did not know the new routes, and one fault of mine: scheduling read a theme that could not be read. All fixed, and those tests pass |
| Everything else (cart, coupons, checkout, orders, payment, wallet, loyalty, markets, seller API) | runs in the CI of pull request 264 |

By hand, in a browser on sample data: register and sign in, search, change of language, add to cart, quantity, shipping choice, address, up to the choice of payment. No order was
paid: the container has no payment gateway and must not have one.

An independent reading of the whole change found no way in for a script and no way across markets, and ten faults in inheritance, undo, copying and export. All ten are repaired, each
with a test, or with a run in the browser where the fault was in the studio's own script (undo and publish now wait for a change that is still being saved).

## Pictures

[screenshots](screenshots): 31 pictures taken from the running shop and studio, with sample products. `before-after-*` hold `main` on the left and this branch on the right.
[recordings](recordings): the header that gathers, the travelling product photo, add to cart, light and dark, the bottom bar, live editing in the studio.

## Commits

| Commit | What |
|---|---|
| `02ef1999` | the class of the feature, before its code |
| `8710fa95` | the contract of the look |
| `41b091f5` | the website |
| `06ffdae5` | Theme Studio |
| `324af0aa`, `f37b3fb9` | the words, and the Arabic reader's list |
| `4ee2569b`, `cec5c10a` | language of the visitor, pages that read badly |
| `257a2fbc`, `67405ebc` | registers and CI |
| `4b89d326`, `feeb1511` | names for a screen reader, the scheduled publish |
| `8e401991` | the repairs of the independent reading: the colours a market chose, and undo |
| `098c8c3e` and the commit after it | what the whole suite of CI asked for: the product code guard and two registers |

## Known limitations

* Lab figures only, as said above, and the product list on a phone is slightly over its target.
* The Arabic of the studio is on the reader's list and has not been read by the native reader the gate asks for (R5).
* The sample products are drawn pictures. With real photographs on a coloured ground, `product.image_background` may need another choice.
* Only the Saudi theme exists in the sample data. A look for the other five markets is proven by tests, not by a published theme.
* The text of a banner that is linked from Banner Setup has one language and wins over the text of the slide, as before.
* "Deployment overlay" of CI is red on every pull request, for the reason in `docs/gcc/OWNER_DECISION_REGISTER.md`, section 0, row 12. For this change alone the person who
  deploys names `--outside=public/assets/lavkoo`; "What this change asks of a deployment" lists the files and passes.
* A browser without `backdrop-filter` gets solid panes, and one without cross-document transitions simply changes pages.
