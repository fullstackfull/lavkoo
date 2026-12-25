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
| 8 Final visual QA | screenshots and recordings in [screenshots](screenshots) |

A shop that never opens the studio sees no change: a version with no look is drawn exactly as `main` draws it, and that is the preset called Classic.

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
* **No migration** was needed.

