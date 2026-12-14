# Round 20, twentieth pass — the vendor till that warned and then served itself (card #299)

**Written 2026-12-14 13:30 UTC. Branch `claude/r20-the-stock-census-main-went-red-on-179717513021789`, draft PR 229.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
e0a481ca69d300223ace022c345e140501a82811
```

Equal to local `HEAD`. **90 commits ahead of `origin/main` (`47b612a9`).** The commit that carries this file and the
`EXECUTION_STATE.md` section beside it is the 91st, pushed straight after it with the same four gates run on it.

| commit | subject |
| --- | --- |
| `710aae4f` | Record the sixteenth to nineteenth passes and the handoff beside them (#297, #300, #298) |
| `e0a481ca` | Close the vendor till behind both of its switches, at the route group (#299) |

## What this pass did

**The defect.** `Vendor/POS/POSController::index` read the two switches that decide whether a seller has a till at all -- the
platform's `seller_pos` and the seller's own `pos_status` -- answered `ToastMagic::warning(translate('access_denied!!'))` when
either was off, **and then returned the till view anyway**. It was the only reading of either switch in the whole vendor till.
The `pos` group is **eighteen routes across three controllers**; `CartController` (nine) and `POSOrderController` (three,
`placeOrder` among them) read neither. So a seller the platform had not opened the till to could add lines, take cash and
place a sale, through the very screen the warning had just appeared on. Only the sidebar hid the link
(`layouts/vendor/partials/_side-bar` asks `$sellerPOS == 1 && $seller['pos_status'] == 1`), and a hidden link is not a closed
door. `sellers.pos_status` is `$table->boolean('pos_status')->default(0)`
(`2022_02_01_214654_add_pos_status_to_sellers_table`), so OFF is the state of every newly approved seller -- the ordinary
case, not an edge of it.

**The fix is on the route GROUP, not on the screen that used to ask.** `App\Http\Middleware\EnsureTheTillIsOpenToThisSeller`,
aliased `vendor.till` in `bootstrap/app.php` and carried by `Route::group(['prefix' => 'pos', ...])`, reads the seller the way
the controller read it, passes the request through when both switches are on, and otherwise answers
`translate('access_Denied')`: 403 JSON to a request that expects JSON, like the seller app's own twin
(`RestAPI/v3/seller/POSController::get_invoice`, which answers that key for this condition), and the message plus the vendor
dashboard to a panel screen. All seven locales hold `access_Denied` in their own script (`en, sa, bd, in, ks` in
`messages.php`; `ae, es` in `new-messages.php`), so no new word enters the application. The warning, and the
`VendorRepositoryInterface` and `ToastMagic` the removal left with no other caller in that file, are gone.

**The twin's own 500 went with it.** `get_invoice` read `BusinessSetting::where('type', 'seller_pos')->first()->value`, a 500
wherever that row is not installed -- #245's family. It is `getWebConfig(name: 'seller_pos')` now, which answers null for a
missing row, and `null == 0` holds, so the till is refused rather than crashed.

**The fixtures had to say the till is open, because none of them did.** `BuildsPosSchema`'s `sellers` had no `pos_status` at
all, and `VendorPanelTestCase` declared it `tinyInteger(...)->default(1)` -- the opposite of production's default, the one
thing about this column that matters. Both now carry production's `boolean('pos_status')->default(0)`, `seller_pos` is seeded
`1` beside the other switches in each, and every world that drives a vendor till route states `'pos_status' => 1` on its
seller. The two in-test `seller_pos` inserts the base now makes redundant were removed, so the setting has one owner per
world.

## Completed, with evidence

- `app/Http/Middleware/EnsureTheTillIsOpenToThisSeller.php` (new, 53 lines) and its `vendor.till` alias.
- `routes/vendor/routes.php`: the `pos` group carries the alias; all **18** of its routes do.
- `app/Http/Controllers/Vendor/POS/POSController.php`: the warning, the now-dead repository parameter and two imports removed;
  a docblock line on `index()` saying where the switches live now.
- `app/Http/Controllers/RestAPI/v3/seller/POSController.php`: `getWebConfig` in place of the null-row read; the
  `BusinessSetting` import deleted.
- `tests/Feature/Pos/TheVendorTillOpensOnlyWhenBothSwitchesDoTest.php` (new): **12 tests, 48 assertions**.
- `tests/Unit/Ci/EveryRefusalOneSideMakesAloneIsReadTest.php`: the stale OPEN row for this pair deleted. OPEN now holds one
  row, #283's.
- `docs/gcc/SERVER_PREFLIGHT.md`: a new row **C8**, the distribution of `sellers.pos_status`.

## Test results of this pass

The new test reads the eighteen routes out of the router rather than listing them, so a route added to the group is a route it
covers. It drives every one of them with each switch closed in turn and pins all eighteen answers at 302; it pins the 403 and
the exact JSON for a request that expects JSON, the sale that writes no order and takes no stock, and a freshly inserted
seller refused on the column default alone. Two controls hold the other line: with both of the vendor's switches off the
**admin** till still takes a line, and no route outside `vendor.pos.*` carries the alias.

**Tooth:** pulling `'middleware' => ['vendor.till']` off the group fails **10 of the 12**; the two that stay green are the two
admin controls, which is what a control is for. Restored from a byte copy with `md5sum -c ... OK`.

`bootstrap/app.php` is in the changed set and every test loads it, so `which_tests_name.php` names **1,534 files** -- the
whole suite. It was run as batches by directory rather than as one command:

| batch | tests | assertions | failures | skipped |
|---|---|---|---|---|
| `tests/Feature/Pos`, `Concurrency/PosStockConcurrencyTest`, `Checkout/ThePanelTillsOfAStoppedMarketSellNothingTest`, `Unit/Ci`, `Unit/Http/Middleware` | 921 | 78,880 | 0 | 8 |
| `tests/Feature/Security` (all 23 vendor-panel classes) | 5,004 | 19,762 | 0 | 17 |
| `tests/Unit`, `tests/Fixtures`, `tests/Feature/Localization`, `tests/Feature/Storefront` | 9,626 | 869,603 | 0 | 155 |

`which_refusals_one_side_makes_alone.php` no longer prints any `POS/POSController` row: 20 actions with differing words, down
to 19.

**15,551 tests, 968,245 assertions, 0 failures, 180 skipped** across the three batches. The fourth gate,
`language-files-unchanged.php`, was run on the working tree after the last of them: *the run left resources/lang exactly as
it was*.

## Modified files

`app/Http/Middleware/EnsureTheTillIsOpenToThisSeller.php` (new), `bootstrap/app.php`, `routes/vendor/routes.php`,
`app/Http/Controllers/Vendor/POS/POSController.php`, `app/Http/Controllers/RestAPI/v3/seller/POSController.php`,
`tests/Feature/Pos/TheVendorTillOpensOnlyWhenBothSwitchesDoTest.php` (new), `tests/Feature/Pos/PosTillTestCase.php`,
`tests/Support/BuildsPosSchema.php`, `tests/Feature/Security/VendorPanelTestCase.php`,
`tests/Feature/Security/VendorPosOwnershipTest.php`, `tests/Feature/Security/VendorCouponChatAndPosShopOwnershipTest.php`,
`tests/Feature/Concurrency/PosStockConcurrencyTest.php`,
`tests/Feature/Checkout/ThePanelTillsOfAStoppedMarketSellNothingTest.php`,
`tests/Unit/Ci/EveryRefusalOneSideMakesAloneIsReadTest.php`, `docs/gcc/EXECUTION_STATE.md`,
`docs/gcc/SERVER_PREFLIGHT.md`, this file.

No secrets, no credentials and no personal data are in any of them; all four gates were run on the commits, not on the
working tree.

## CI as it stands

Run **49281551239** on `710aae4f`: `{"failure":1,"in_progress":16,"queued":19,"skipped":2,"success":27}` when read. The one
failure is `Deployment overlay (artifact, deploys nothing)`, which fails on every PR of this round **by design**
(OWNER_DECISION_REGISTER, section 0, row 12). No other job has failed on this head.

## The first executable next step

```
LEFT=app/Http/Controllers/RestAPI/v2/seller RIGHT=app/Http/Controllers/RestAPI/v3/seller \
  php docs/gcc/tools/which_refusals_one_side_makes_alone.php
```

**Pin the census's other two runs**, which is the register's own named next task
(`tests/Unit/Ci/EveryRefusalOneSideMakesAloneIsReadTest`, docblock, "Scope"). The register pins only the DEFAULT run,
`Admin` against `Vendor`; the tool also reads `RestAPI/v2/seller` against `v3/seller` and `Web` against `RestAPI/v1` when
`LEFT`/`RIGHT` name them, and those two were read once and never pinned -- v3 strictly stricter than v2 but for the money
rule, and the Web pair's two differences both a refusal living one layer down in `CartManager`. Nothing holds either reading
today, so either can drift back without a red.

**Not** "read the next unread row of the default run": there are none. All 19 rows the census now prints are filed in one of
the register's three verdicts, and the register ran green on `e0a481ca` (40 tests, 80 assertions, in the first batch above).
An earlier draft of this section said otherwise and was wrong.

## Still open, unchanged by this pass

- **#283** -- the admin panel is the only surface that can un-pay a paid order, and nothing records it. The owner's call;
  the register's one OPEN row and `OPEN-FINANCIAL-DECISIONS.md`.
- **#287's decision** -- every installation upgraded through `14.0` stores `0` in all five throttle figures; whether zero
  means "the throttle is off" or should be refused with `min:1` is the owner's to settle.
- **#298's backlog** -- 358 keys, 696 sites, 373 files, widest first: `Paid_Amount` -> `paid_amount` (22), `currency` ->
  `Currency` (19), `sku` -> `SKU` (18), `sl` -> `SL` (14), `disabled` -> `Disabled` (10).
- **A card of its own:** `bootstrap/app.php` aliases `'storefront.wallet'` **twice** (lines 178 and 181) -- a duplicate array
  key PHP resolves silently to the same class.
- **Merging round 20 to main** waits on a green run of the round's final head.

---
_Generated by [Claude Code](https://claude.ai/code)_
