# Round 20, ninth and tenth passes — the KYC document type, and the two reds CI found (cards #290, #291)

**Written 2026-12-14 10:30 UTC. Branch `claude/r20-the-stock-census-main-went-red-on-179717513021789`, draft PR 229.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
d42b91cf41565acbfda15fc911b8ded8cb847c97
```

Equal to local `HEAD`. **76 commits ahead of `origin/main`** (`47b612a9`). Nothing unpushed but this file and the
`EXECUTION_STATE.md` section beside it.

Commits of these two passes:

| commit | subject |
| --- | --- |
| `1bc34e8c` | Measure the product views on the installation that used to break |
| `f4160c2c` | File a seller's KYC document under a type the gate can read (card #290) |
| `6b70ac24` | Take the rate register's one stale name out, where the read moved |
| `d42b91cf` | One declaration of the taxes table, not eleven in seven shapes (card #291) |

## What these passes did

**Card #290.** `SellerVerificationService::overallStatus()` groups a seller's KYC documents by `document_type` and asks
`$byType->get($type)` for each required type, so the word a seller files under has to be the required word character for
character. Both submit paths asked `required|string|max:60`, so `Identity` was accepted, stored, listed for the admin and
approvable — and the seller stayed `unverified` with every document approved, payout blocked and nothing saying why. The
vendor's form knew the answer and could not enforce it: a `<datalist>` suggests, the browser submits what is typed.

`documentTypeRule()` is now the one place either surface asks, `Rule::in($this->requiredDocumentTypes())` beside the
column's width, falling back to the width alone where the operator requires nothing (`overallStatus()` answers
`not_required` there, and `Rule::in([])` would refuse every submission). The form offers the list as a `<select>`.

**Card #291 and the register.** CI's six failures on head `027eb184` reduced to two causes, neither in the pass that was
running: a census entry naming a file that had stopped naming the column, and a fixture declaring one column of
production's seven. Both fixed; see `EXECUTION_STATE.md`'s tenth pass for the seven shapes the eleven `taxes` fixtures
declared.

## Completed, with evidence

| thing | evidence |
| --- | --- |
| one rule, both surfaces | `test_the_rule_bounds_the_type_by_the_required_list` + the panel and app refusal pairs |
| the gate's blindness, end to end | two APPROVED documents filed as `Identity`/`Business License` leave the seller `unverified`; the same two as `identity`/`business_license` make them `verified` |
| the operator's own list is the bound | `kyc_required_documents = 'national_id, commercial_register'` → `identity` refused 403, `commercial_register` filed |
| nothing required → the seller's own word | both surfaces accept `whatever_this_market_calls_it`, and 61 characters is still refused |
| the form offers what the server accepts | the rendered screen has the `<select>`, the two `<option>`s and no `<datalist>` |
| the excuse withdrawn | the two `document_type` entries are out of `EveryUnboundedWordIsAccountedForTest::ACCOUNTED_FOR`; the tool answers 6 fields where it answered 7 |
| five teeth (#290) | 1, 2, 3, 2 and 1 failures; every file restored, `md5sum -c` OK |
| the stale register name | the census failed on it in four CI jobs; a `// currency_rate` comment appended to that controller fails it again |
| the fixture, on a real engine | MariaDB 10.11.14 started locally, `phpunit.mysql.xml` pointed at it: the two formerly-erroring classes 12 tests / 32 assertions green |
| the group CI runs, not just the two classes | the three Catalog-job directories on that MariaDB: 1,148 tests, 3,274 assertions, nothing red; CI reported eight errors there, and the other 1,146 cases did not move |
| the fixture tooth, both engines in one pass | MariaDB: CI's exact `Unknown column 'is_active' in 'WHERE'`. SQLite: 12/12 green |
| four gates on `d42b91cf` | leak-guard, arabic-review-guard, documentation-only (`false`), language-files-unchanged |

## Test results of these passes

| net | result |
| --- | --- |
| the new KYC class | 15 tests, 39 assertions, 0 failures |
| the mechanical net (`which_tests_name.php`) on `f4160c2c` | 897 tests, 78,565 assertions, **0 failures** |
| `tests/Unit/Ci/EveryUnboundedWordIsAccountedForTest` | 6 tests, 15 assertions, 0 failures |
| the rate-column census | green, after the entry came out |
| the two Catalog classes on **MariaDB 10.11.14** | 12 tests, 32 assertions, 0 failures |
| **the whole Catalog group** (`Catalog Catalogue Theme`) on the same MariaDB | **1,148 tests, 3,274 assertions, 0 failures, 0 errors** (1 skipped) |

One PHPUnit deprecation throughout, pre-existing.

## Modified files

`app/Services/Marketplace/SellerVerificationService.php`;
`app/Http/Controllers/{Vendor/Marketplace,RestAPI/v3/seller}/SellerVerificationController.php`;
`resources/views/vendor-views/marketplace/seller-verification.blade.php`;
`tests/Feature/Security/AKycDocumentIsFiledUnderATypeTheGateCanReadTest.php` (new);
`tests/Unit/Ci/EveryUnboundedWordIsAccountedForTest.php`; `tests/Feature/Storefront/OrderStorefrontSnapshotTest.php`;
`tests/Support/TaxesTable.php` (new) and the eleven fixtures routed through it;
`tests/Feature/Catalog/BothProductViewsSayAProductIsNotThereTest.php`; `docs/gcc/MIGRATION_REGISTER.md`;
this file and `docs/gcc/EXECUTION_STATE.md`.

## CI as it stands

Run **49244038982** on `027eb184` is the last full picture: 41 success, 6 failure, 5 skipped, 13 running when it was last
read. Every one of the six is fixed on `d42b91cf`, so the next run on this head is where that is confirmed — the failures
are not reproducible on the old head's tree any more, and nothing was skipped or quarantined to get there.

## The first executable next step

Dispatch a run on this head and read it:

```
gh api -X POST repos/fullstackfull/lavkoo/actions/workflows/414718399/dispatches -f ref=claude/r20-the-stock-census-main-went-red-on-179717513021789
```

```
gh api "repos/fullstackfull/lavkoo/actions/runs/<id>/jobs?per_page=100" --jq '[.jobs[] | .conclusion // .status] | group_by(.) | map({(.[0]): length}) | add'
```

## Still open, unchanged by these passes

- **#287's decision:** every installation upgraded through `14.0` stores `0` in all five throttle figures, so "a stored
  zero" is the normal state. Whether that should mean "the throttle is off" or be refused with `min:1` is the owner's call.
- Four of the five `*_is_required` keys have no `sa` text, so a Saudi operator sees a humanised English key.
- **No guard compares a fixture's table declaration against the migration that owns it**, which is how seven shapes of one
  table stood. There are now three owner classes (`SystemTaxSetupsTable`, `DigitalProductVariationsTable`, `TaxesTable`)
  for such a guard to check against.
- `seller_verification_documents` has no migration in this repository, so every case that needs it infers a shape.
- Merging round 20 to main waits on a green run of the round's final head.

No secrets, credentials or personal data are in this file.
