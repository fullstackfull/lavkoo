# Round 20, sixteenth to nineteenth passes — a clearance entry with no product, a shipping method that is not there, three refusal spellings every reader's language is written under, and the register catching its own commit (cards #297, #300, #298)

**Written 2026-12-14 12:00 UTC. Branch `claude/r20-the-stock-census-main-went-red-on-179717513021789`, draft PR 229.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
eb6fe76ae6c0cdb5f15b13dc1f941bc6b1593e68
```

Equal to local `HEAD`. **88 commits ahead of the branch point `75cf9f0d`.** Working tree clean but for this file and the
`EXECUTION_STATE.md` section beside it.

| commit | subject |
| --- | --- |
| `f5cd84d0` | A clearance entry whose product is gone is refused, and the asymmetry census gets its register (#297) |
| `49fb9186` | Refuse the admin shipping-method edit view for a method that is not there (#300) |
| `cdf033df` | Ask for the three refusal spellings that every reader's language is written under (#298) |
| `eb6fe76a` | File the four shipping and digital-file rows under the spelling the census now prints (#298's own consequence) |

## What these passes did

**#297 — the unread rows of the one-side-refuses census.** Reading all 21 `Admin` against `Vendor` rows produced three
different things. A defect: `StockClearanceProductService::checkConditions()` answered `$product ? ... : null`, so a product
that cannot be found read as "nothing is wrong" and the posted figure was written with no rule applied — measured through the
real vendor route before the fix, `discount_type=flat, discount_amount=-500` stored and answered `status => true`. The state
is reachable because `Vendor\Product\ProductController::delete` does not clear the `stock_clearance_products` row and the
table carries no foreign key. A translation: `Admin/Auth/LoginController::logout` named `translate('logged out successfully')`
where its twin names the snake key, and only the snake key is translated, so a Saudi operator read the humanised key where a
seller of the same market read Arabic. And the register the census never had: `EveryRefusalOneSideMakesAloneIsReadTest` files
all 35 differences under ROLES (13), WORDINGS (20) or OPEN (2), each with its reading, and fails both on a difference in none
of them and on a filed line the census no longer prints.

**#300 — a WORDINGS row of that new register.** `Admin/Shipping/ShippingMethodController::getUpdateView` handed whatever the
repository answered to a view that reads `$method['id']`, so an unknown id was a 500 on a GET; the vendor twin has always
refused and redirected. The `$id == 1` branch in the same method protected nothing — `update()`, `updateStatus()` and
`delete()` all take id 1 and the index renders the edit link for every row — so it is removed and the refusal that remains is
about a row that is not there. The key is the one two other controllers already answer for an unavailable method, with text in
all seven locales.

**#298 — the blind spot #297's logout finding named.** `translate()` matches with `array_key_exists` in the ACTIVE locale's two
files and nowhere else, and a key it cannot find it WRITES into that locale's `new-messages.php` with the humanised key as the
text, then serves it — so a missing key is manufactured English filed as though a translator wrote it. Three refusal spellings
were measured key by key and locale by locale: `access_denied` held by `sa`, `ae`, `ks` only (25 sites); `access_denied!` held
by `ae` alone and in English there (4); `not_configured` held by all seven but English in `bd` and `in` (31). All now ask for
`access_Denied` and `Not_Configured`, which all seven hold with every non-Latin locale in its own script — 60 calls in 51
files. `access_denied!!` was rejected as a target: `ae`'s text for it is English, so moving there would have taken Arabic from
an Arabic reader. That rule is a condition in the census, driven by a planted case.

**#298's own consequence.** The 197-file net for `cdf033df` reported two failures, both in the register #297 had built four
commits earlier. Four of the 29 call sites the respelling moved are the vendor side of a pair the register holds, so the census
began printing `right only: access_Denied` where the register still filed `access_denied` -- unread on one side, stale on the
other, both halves red at once. `eb6fe76a` re-files those four rows under the spelling the census now prints; every reading is
unchanged, and `POS/POSController.php::index right only: access_denied!!` keeps its own spelling because that target was
measured and rejected. This is the first time one of this programme's census registers has caught a later commit of this
programme's own, which is what #297 wrote it for.

## Completed, with evidence

| thing | evidence |
| --- | --- |
| the clearance entry with no product is refused | both reachable surfaces driven; tooth: the ternary back → both tests fail |
| the admin logout says it in the reader's language | 8 assertions over the key both panels now name |
| every census difference is filed with a reading | 40 tests / 80 assertions; teeth: a deleted row reads unread, a stale row reads stale |
| the shipping edit view refuses an unknown id | redirect + the flashed refusal read out of `laravel-toaster-magic::messages`; ids 1 and 7 still open |
| the fixture matches production, not the ceiling | `cost` declared `DECIMAL(40,20) NOT NULL DEFAULT 0` after the nullability guard caught the first draft |
| each respelled key answers in the reader's own script | `translate()` asked under `Session::put('local', …)` for sa, ae, bd, in, ks: non-ASCII and not the humanised key |
| no call asks for an old spelling | grep over app/, resources/views/, Modules/, tests/: 25 + 4 + 31 → 0 |
| the respelling costs no reader their language | the rejected `access_denied!!` target is a test of its own |
| the census cannot go quiet | ceiling 358 with a floor of 300, and a test that all seven locales are read |
| the three corrections cannot be absorbed | tooth: one call reverted in `Vendor/Auth/RegisterController` → exactly two failures |
| no Arabic, Bengali or Hindi text changed | the staged lang diff is two English lines, both `access Denied` → `Access denied` |

## Test results of these passes

| net | result |
| --- | --- |
| the mechanical net on `49fb9186`'s change (48 files) | 686 tests, 6,597 assertions, 0 failures, 1 skipped |
| the 197-file subset for `cdf033df` | 4,308 tests, 33,542 assertions, **2 failures**, 4 skipped |
| those 2 failures | both halves of the asymmetry register, on the four rows `cdf033df` respelled; fixed in `eb6fe76a` |
| the net `eb6fe76a` names (28 files) | 295 tests, 5,434 assertions, 0 failures, 1 skipped |
| `tests/Unit/Localization/` after the third clause | 35 tests, 132 assertions, 0 failures |
| `ARefusalRespelledAnswersInTheReadersOwnLanguageTest` | 4 tests, 33 assertions, 0 failures |
| `EveryRefusalOneSideMakesAloneIsReadTest` | 40 tests, 80 assertions, 0 failures |

One PHPUnit deprecation throughout, pre-existing.

## Modified files

**#298 (55):** `tests/Unit/Localization/ARefusalRespelledAnswersInTheReadersOwnLanguageTest.php` (new);
`tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php`;
`tests/Feature/Security/SellerRegistrationGatesTest.php`; 50 controllers and views under `app/Http/Controllers/`,
`resources/views/` and `Modules/`; `resources/lang/en/messages.php`; `resources/lang/es/new-messages.php`.
Earlier in this write-up's range: `49fb9186` (3 files) and `f5cd84d0` as their own commits.

## CI as it stands

Run **49275464278** on `49fb9186` had 10 jobs green and only `Deployment overlay (artifact, deploys nothing)` failing — the
standing by-design failure of every PR this round (OWNER_DECISION_REGISTER, section 0, row 12) — with 52 jobs still open when
`cdf033df` was pushed. The authority for the round is the run on the round's final head.

```
gh api "repos/fullstackfull/lavkoo/actions/runs/<id>/jobs?per_page=100" --jq '.jobs[] | select(.conclusion != "success" and .conclusion != "skipped" and .conclusion != null) | "\(.conclusion)  \(.name)"'
```

## The first executable next step

Card #299, measured read-only during this pass and ready to code: **the vendor till's 18 routes consult the two switches
nowhere but one warning.** `Vendor/POS/POSController::index` warns `access_denied!!` when `$vendor['pos_status'] == 0 ||
getWebConfig('seller_pos') == 0` and then renders the till; `CartController` (9 routes) and `POSOrderController` (3 routes,
`placeOrder` among them) read neither switch, and `sellers.pos_status` is
`$table->boolean('pos_status')->default(0)` — so OFF is the state of every newly approved seller. The v3 twin
(`RestAPI/v3/seller/POSController::get_invoice`, lines 711-716) returns 403 for the same condition, and reads it as
`BusinessSetting::where('type','seller_pos')->first()->value`, which is #245's null-row family and a 500 where the row is
absent. Enforce at the route group, drive both switches separately, and use `getWebConfig` on the API side too.

## Still open, unchanged by these passes

- **The 358-key spelling backlog** the new census now reports (696 sites, 373 files), widest first: `Paid_Amount` →
  `paid_amount` (22), `currency` → `Currency` (19), `sku` → `SKU` (18), `sl` → `SL` (14), `disabled` → `Disabled` (10).
  Each needs the same locale-by-locale measurement: a respelling may cost no reader the language they already read.
- **The register's own next task**, written into its docblock: pin the census's other two runs, `v2/seller` against
  `v3/seller` and `Web` against `RestAPI/v1`.
- **#283** (the admin panel is the only surface that can un-pay a paid order, and nothing records it) is still open and is one
  of the register's two OPEN rows.
- **#287's decision (the owner's):** every installation upgraded through `14.0` stores `0` in all five throttle figures.
  Whether zero means "the throttle is off" or should be refused with `min:1` is unresolved.
- **Merging round 20 to main** waits on a green run of the round's final head.

No secrets, credentials or personal data are in this file.
