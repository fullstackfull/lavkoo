## CURRENT OWNER INSTRUCTION — STANDING DEVELOPMENT DELEGATION (2026-11-12)

**Read first, before the older DISCOVERY ONLY text below:** https://github.com/fullstackfull/lavkoo/blob/main/docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md

The owner has approved **continuous independent development** on isolated feature branches across all three LAVKOO repositories. This later written authorization overrides earlier Discovery-only / single-test-PR approval limits **for branch coding, isolated testing, CI repair, and reviewed immediate pushes/draft PRs**. Do **not** repeatedly ask the owner to approve routine coding decisions. Choose safe reversible technical solutions, implement real code in small increments, self-review, commit and push immediately, open draft PRs, then continue another independent task.

**Still forbidden without separate approval:** merging into main, production deploy/release, production DB access/migration/export/backup, real payments/shipping, credentials rotation, force-push or history rewrite, destructive financial/data changes, weakening security gates. G0 stays open and GCC implementation must not merge/release before its gates. For financial/security-sensitive work, development in a feature branch is permitted, but merging/release requires appropriate review. No seller app version change without verified release/minimum evidence. Preserve Saudi behavior and six-market approved design.

This instruction is **active now**. The historical restrictions and existing audit requirements below are preserved for record, but any conflicting blanket ban on isolated coding is superseded by this signed owner delegation.

---
# CLAUDE.md

## Project Rules
@.claude/rules/translate.md
@.claude/rules/response-style.md
@.claude/rules/coding-standards.md
@.claude/rules/auction-ui.md

## Commands

### Artisan
- `php artisan serve` — dev server
- `php artisan migrate` — apply pending migrations (see Database note below)
- `php artisan optimize:clear` — clear all caches
- `php artisan generate:entity {name}` — scaffold model + repo interface + impl
- `php artisan file:permission` — fix storage permissions after deployment

### Frontend (Laravel Mix 5)
- `npm run dev` / `npm run watch` / `npm run prod`

## Database
**Critical:** Never run `php artisan migrate` on an empty database. Import `installation/backup/database.sql` first, then migrate.

## Architecture

**Flow:** Controller → Service → Repository → Model. Controllers are thin; logic lives in `app/Services/`. Repos in `app/Contracts/Repositories/`. Helpers in `app/Utils/`.

**Routes** (non-standard, loaded by `app/Providers/RouteServiceProvider.php`):
- Admin: `routes/admin/routes.php`
- Vendor: `routes/vendor/routes.php`
- Web: `routes/web/routes.php`
- API v1/v2: `routes/rest_api/v{1,2}/api.php`
- API v3 seller: `routes/rest_api/v3/seller.php`
- Each `Modules/` dir has its own RouteServiceProvider.

**Modules** (`nwidart/laravel-modules`): each is a self-contained mini-app. `modules_statuses.json` enables five — `Blog`, `Gateways`, `TaxModule`, `AI`, `Auction` — but only `Modules/AI`, `Modules/Blog` and `Modules/TaxModule` are in this repository. `Modules/Gateways` is gitignored (`.gitignore:25`); `Modules/Auction` was never committed on any ref, so its classes exist in no checkout and `getCheckAddonPublishedStatus(moduleName: 'Auction')` answers 0. Every reference to an absent add-on's code asks that helper first — `tests/Unit/Architecture/EveryCallOfAnAbsentAddonsCodeAsksWhetherItIsPublishedTest.php` pins all 83, excepting the two dormant `auctionProduct()` relations on `Brand` and `Category`.

**Bootstrap:** `AppServiceProvider` loads themes, settings, payment configs, and add-on states from DB at boot. Many behaviors are DB-driven, not code-driven.

**AI Module:** `Modules/AI/AIProviders/AIProviderManager.php` selects active provider (OpenAI/Claude) from DB config.

**Addresses:** one central system — regions/cities live in `address_regions` / `address_cities` (ids, never names, are keys); couriers, warehouses and marketplaces are only mapped to them through `provider_city_mappings`. Saudi addresses use region + city + district + National Address; `zip` stays and is never derived from the National Address. Mode `off|soft|strict` is the `unified_address_mode` setting (`App\Services\Address\AddressSchema`); code ships dormant until its migrations run. All writes go through `ShippingAddressService`, orders keep an immutable copy (`AddressSnapshot`). Read `docs/address/README.md` before touching any address, city or provider-mapping code.

**Frontend:** Vue 2 + Bootstrap 4 + Laravel Mix 5 — intentionally legacy, be conservative.

## Design

One look for the website, both panels, the seller centre and the two apps. Before drawing or changing anything a person sees, read:
- `docs/design-system/README.md` — the look, the tokens, the parts (`x-k.*` in the panels, `x-lk.*` on the website), movement, words and figures, what a redesign may not lose, and what is checked before a page is done.
- `docs/design-references/README.md` — the owner's reference pictures and links, what was learnt from each, and the licence of every library. Read the licence before using anything of anybody else; paid work needs the owner's approval.
- `docs/design-system/register/README.md` — every page of the web with its design state. A new page needs its row (`php scripts/design/register.php build`), and `composed` is written only when the page has a composition of its own.

Sources of the look: `resources/assets/lavkoo-panels/` (panels, built with `bash scripts/build-panels.sh`) and `resources/assets/lavkoo/` (website, built with `bash scripts/build-look.sh`). Never edit the built files under `public/assets/lavkoo-panels/` or `public/assets/lavkoo/css|js`. Use a part that exists before drawing a new one; a new part is described in the design system in the same change.

## Lavkoo GCC — Shared Planning and Multi-Claude Sessions

**Current repo name:** `fullstackfull/lavkoo` (formerly planned as PharmacyKSA GCC). Related Flutter apps: `fullstackfull/lavkooapp` (customer) and `fullstackfull/lavkooappseller` (seller).

**Mandatory first read for any GCC task:** `docs/gcc/README.md`, `docs/gcc/DECISIONS.md`, `docs/gcc/STATUS.md`, `docs/gcc/COLLABORATION.md`, `docs/gcc/DISCOVERY_PROMPT_01.md` and latest `docs/gcc/handoffs/`.

**Currently approved stage is DISCOVERY ONLY.** No implementation, application source edits, database changes, production writes, merging or deployment. Audit Markdown reports/handoffs are the only permitted write exception. Commit and **publish to GitHub immediately** after each meaningful documentation checkpoint and report exact remote commit SHA, link and branch. Preserve other Claude accounts' work, read latest remote state first, and never force push. Git push is not deployment. Full rules: `docs/gcc/COLLABORATION.md`.

## 2026-11-12 — Limited owner-authorized coding exception (feature branch ONLY)

The older statement above that all GCC work is DISCOVERY ONLY has been superseded **only for this branch's first bounded Phase 0-B workstream**, by the explicit owner authorization in [`docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md`](docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md). This permits new Saudi regression/characterization tests and evidence-based **test/fixture/CI-only** fixes, after examining failing GitHub Actions, running tests solely in proven isolated ephemeral CI/test environments, and publishing reviewed atomic commits immediately to the feature branch. A **draft PR** may be opened for owner review. **NO** production runtime code edits, migrations, actual production access, secrets handling, seller version change, merges, deployments, GCC phases 1–17, or GCC-20 implementation. If a real runtime defect is found, write a reproducer and STOP for owner authorization before fixing production code. `main` remains unaffected. This narrow exception does NOT retroactively authorize unrelated actions.

## 2026-11-12 — Coupon-boundary owner-approved exception, THIS BRANCH ONLY

The older DISCOVERY ONLY statement above is superseded **solely for this narrow coupon task** by the owner's explicit approval at `docs/gcc/PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md` on this branch. Permitted: isolated regression tests for coupon eligibility below/equal/above `min_purchase`, and **only if rendered text is demonstrably misleading**, a narrowly localized customer-facing wording correction. Existing `OrderManager::getTotalCouponAmount()` already uses `min_purchase > eligible total`, so do not change this condition. Do not confuse admin's `min_purchase > discount amount` rule with eligibility. Prevent `translate()` from writing into `resources/lang` during tests. Seller app version verification is read-only and documented on audit branch, with no seller app/version/server gate changes. Before every commit check diff/security, then push immediately after review; draft PR only; NO merge, main modifications, production, migrations, other business logic changes, GCC phases or G0 approval.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- `graph.json` is not in the repository, so a session builds it once, which takes minutes and costs nothing: `uv tool install graphifyy && export PATH="$HOME/.local/bin:$PATH"`, then `graphify . --no-viz --code-only` (AST only, no API key). It cannot be committed as it stands: 123 MB is over GitHub's 100 MB file limit, a 7 MB gzipped copy is a file leak-guard reports as unread because it expands a `.gz` only up to 8 MB, and 7 MB of archive in a branch's diff puts that diff past arabic-review-guard's own 8 MB budget, which stops the gate running. Committing the parts separately answers the first two and not the third. What IS committed is `graphify-out/GRAPH_REPORT.md`, the named communities a reader can open (3,225 at `508e0776`), and `graphify-out/.graphify_labels.json` with its signature, which carries one name per community and must never shrink, so `graphify cluster-only . --no-viz` gives the rebuilt graph those names without paying an LLM to invent them again. The hooks in `.claude/settings.json` are guarded by `command -v graphify`, so a container without the tool runs none of them, and nothing in git, a test or a push depends on the tool being there.
- When graphify-out/graph.json exists, use the graph before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. For a precise structural lookup, run a terse `file:line` command — `graphify def NAME`, `graphify callers NAME` / `graphify callees NAME` (add `--depth 3` for callers of callers), `graphify chain FROM TO`, `graphify importers FILE`, `graphify tests NAME`, or `graphify outline FILE`; `callers` already cross-checks with rg, so do not grep again to confirm. Use `graphify query "<question>"` for a broad question about how a feature spans files. Read raw files only for the lines these commands point to. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. When the answer is under a Markdown heading, `graphify section "<heading>"` prints that section's text, so the .md need not be opened. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost), but **do not commit the
  `graphify-out/` files it writes**. Measured on 2026-12-12: `update` re-keyed the label table by community id and dropped
  the 345 names it could not place, writing a raw symbol name for each into the untracked `.graphify_labels.pending.json`
  (`Illuminate\Pagination\LengthAwarePaginator`, `ProviderFulfillment`). The committed labels file went 3,169 -> 2,824
  entries with nothing added and nothing renamed -- a pure loss of the names the file exists to preserve. `graphify
  cluster-only . --no-viz` on the same rebuilt graph lost none: 3,169 -> 3,225, 0 lost, 0 renamed, 56 added for the 56 new
  communities. So: `update` to keep your own session's graph answering, `cluster-only` before you commit, and check
  `python3 -c 'import json; print(len(json.load(open("graphify-out/.graphify_labels.json"))))'` has not gone down.
- Committing the graph itself is an owner decision, not a session's: it needs either `*.gz` left out of arabic-review-guard's diff (leak-guard would still expand and read every byte) or the archive landed on `main` in a change of its own. Until then, rebuild locally and commit nothing from `graphify-out/` but the two files above.
- The graph was built AST-only (`graphify . --no-viz --code-only`), so it costs no API key and reads no document semantics. `.graphifyignore` keeps the vendored front-end bundles and the installer out of it; without it the graph is 170 MB of minified libraries.
