# Handoff — round 13, third batch — 2026-12-05 08:40 UTC

Written in the session that picked up `2026-12-05-0700-round-13-batch-2-to-next-account.md`. **Everything is committed
and pushed**; no working copy holds an uncommitted change. Read that file and
`2026-12-03-1400-round-13-to-next-account.md` first: both still hold for everything this one does not contradict.

## 1. Figures — unchanged this batch, and read the branch they are counted on

`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` on `gcc/r13-the-seller-contract-sees-the-whole-shop`
at `30f1c818`:

| | |
|---|---|
| TOTAL | 1,759 |
| MET | 1,531 |
| CODED | 133 |
| MISSING | 95 |
| in code (met + coded) | 1,664 — 95% |
| proven (met) | 1,531 — 87% |

**These are not the 1,540 / 124 of the previous handoff, and nothing has gone backwards.** That reading was taken on
PR 213's branch; round 13's raises are spread over some thirty parallel `gcc/r13-*` branches and no branch holds all of
them. The figure to quote is always the one count.php prints on the head being discussed, which is why this table
names its head.

**No criterion was raised in this batch.** One MISSING criterion's EVIDENCE was rewritten with a measurement (M3-18,
below) and its mark deliberately left alone.

## 2. What was pushed

### `fullstackfull/lavkoo` — PR 215 (draft), branch `gcc/r13-the-seller-contract-sees-the-whole-shop`, head `30f1c818`

Every commit is also on `gcc/r14-safety-seller-contract`, which has no pull request and exists only so the work is
reachable if PR 215's branch is ever reset by another session.

| commit | what |
|---|---|
| `b6e3362e` | the rows five seller answers were measured against: a commission line, a ledger line with its description, a held shipment, a paid refund, `variant_product` |
| `de97d484` | the one ledger column two fixtures of one table both declared — the fix for 52 errors the commit before it would have cost CI |
| `aaf2e5c7` | the address an order was delivered to and the money it was paid with, so two more answers stop being measured against nothing |
| `741d5bcf` | the pull request index taken from the remote, and a partial local mirror stopped from understating the merge order by ten times |
| `bcac8fee` | a new guard: two fixtures of one table cannot disagree unseen where production declares nothing |
| `30f1c818` | the measured count of silent pairs written into that guard, and the wrong figure in `bcac8fee`'s own message named |

### `fullstackfull/lavkooappseller` — PR 25 (draft), same branch name, head `694e74a`

| commit | what |
|---|---|
| `e1862eb` | the five unbound answers bound, `nestedAt` so a key read at the wrong DEPTH is no longer credited, the dead `PaymentInfo` class deleted |
| `694e74a` | the address snapshot and the offline payment bound, and the expected-key contract refreshed for 49 paths that stopped being placeholders |

### `fullstackfull/lavkooapp` — PR 29, branch `gcc/r13-the-config-money-contract`

Untouched this batch. Its base is NOT the other two's; do not treat the three branches as one history.

## 3. What the batch actually proved, and the two findings worth carrying

**The seller contract now measures what reaches the app, not what the server happens to name.** Check 3 of
`seller_v3_answer_shapes_test.dart` compared key NAMES anywhere in an answer, so a key the app reads inside `customer`
counted as answered by a key of that name at any depth. `_Binding.nestedAt` resolves a named object at any depth across
all of a binding's endpoints and fails loudly when the name matches nothing. It caught a dead read the moment it was
switched on (`delivery_man` inside a customer object, which `App\Models\User` cannot answer). Seven answers and three
nested classes that had no binding at all are bound; `OfflinePaymentsEdit` has none on purpose, because it reads no key
by name and a binding for it would be an empty assertion that read as a covered one.

**Finding 1 — the same column type answers as two different JSON types, and both apps depend on it.**
`orders.shipping_address` and `orders.billing_address` both hold an id of `shipping_addresses`. `Order::$casts` casts
the first to `string` and declares no cast for the second, so the API answers `"7"` and `7`. The seller app mirrors it
exactly: `VatReportModel` declares `String? shippingAddress` beside `int? billingAddress`, each assigned from an
untyped read, so an INSTALLED app would throw on the day either cast was made to match the other. Both types are in the
recorded shapes now. **Nothing was changed: this is an API contract and the owner's call.**

**Finding 2 — the merge order was understating itself by ten times, and nobody could have seen it.**
`build_branch_merge_order.php` counts `refs/remotes/origin`, which is a mirror only as complete as the last fetch of the
checkout it runs in. The committed table said 22 branches were ahead of `main`; a freshly fetched checkout, on the same
base commit `ce536e2a`, finds **247** — 174 contained in another, **73** real merges, 32 of them clean. Nothing had been
merged in between. The tool now compares its mirror with `git ls-remote --heads` and STOPS rather than report a count it
cannot stand behind, and its containment pass is one `rev-list` per branch instead of one `is-ancestor` per pair, which
is what makes 247 branches a 1m42s run instead of 30,000 git processes.

## 4. The lesson of this batch, stated plainly

`b6e3362e` was pushed before the suite that covered it had finished, and that suite then found 52 errors in one file:
the shared fixture and a test file were each adding `vendor_ledger_entries.description` to the same table. The fix is
`de97d484`; the guard that makes the class of mistake visible is `bcac8fee`. **Push after the covering suite, not
beside it** — the brief's "commit then push per task" is not "push before the evidence".

## 5. Evidence — what was run, and the one thing that was not

Run and green, all on MariaDB 10.11.14 with `DB_STRICT_TESTS=1` and `GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES=1`
unless said otherwise:

- `tests/Feature/SellerV3/AnswerShapesTest` — 98 cases / 323 assertions, twice (once per recording).
- the **19 test files that share `GrantsSellerMarkets`**, in one process — 409 cases / 1,421 assertions. This is the run
  that found the duplicate column; after `de97d484` it is green.
- `tests/Unit/Architecture` — 365 cases (144 skipped, the engine-gated ones), SQLite PHP 8.3.6.
- `HarnessColumnTypesMatchProductionTest` 15/15, `HarnessFixturesAgreeWhereProductionIsSilentTest` 5/5 with its teeth
  confirmed both ways, `ExecutiveAssessmentIsCurrentTest` 8/8, the three document guards 21/21.
- seller app: `flutter test test/seller_v3_answer_shapes_test.dart` — 89 cases; `flutter analyze` clean on both edited
  files. Both files are unformatted at the base by the current `dart format` default, so the CI format gate reports them
  and does not fail on them, which is the behaviour its own comment describes.

**Not run to the end, and the next account should know it:** a wider sweep of
`tests/Feature/SellerV3 tests/Feature/Security tests/Feature/Storefront tests/Unit/Architecture` on MariaDB strict was
stopped by its own background time limit after about 45 minutes with no result read. It was started before `de97d484`,
so its answer would have been the duplicate column anyway. The 19-file run above covers the fixture this batch changed;
the wider sweep is CI's job on a fixed head.

**CI:** at 08:36 UTC the heads of PR 215 (`30f1c818`), PR 213 (`5965e586`) and PR 183 (`b38f501b`) each have 8
check-runs and all 8 are `queued`. That is runner congestion, not a verdict. Read them per job on the named head; do
not infer.

## 6. Next tasks, in the order I would take them

1. **Read the three queued runs per job.** PR 213's and PR 183's fixes (`5965e586`, `b38f501b`) have never had a green
   run read; PR 215's head is new.
2. **The remaining fixture-divergence groups** of `HarnessColumnTypesMatchProductionTest` (ceiling 28, eleven columns).
   The named groups are the work list and the guard refuses a stale entry, so each closure is self-checking.
3. **The 24 pairs of the new guard**, hardest first: the two `json`-against-`text` permission lists
   (`seller_api_keys.scopes`, `seller_roles.permissions`) are the only ones where the two worlds disagree about what is
   STORABLE.
4. **The inline-table half of the same question.** The new guard reads `tests/Support` only; the 2026-12-05 crash had
   one foot in a test file's own table. Measured across the whole `tests/` tree there are 170 disagreeing pairs, so this
   is its own increment and not a widening of the existing list.
5. **`CI_PER_HEAD.md` after each push**, now that it covers 216 heads rather than 170.

## 7. Still the owner's, and silence is not approval

Nothing in this batch asks the owner for anything it could decide itself. These are the items it ADDS or sharpens:

1. **The address-id cast asymmetry** (section 3, finding 1). Changing either cast changes a live API answer that an
   installed seller app's field types depend on. Not touched.
2. **`offline_payments.payment_info` is nullable and the app reads `.length` on it**, which throws on a null. Every row
   the platform's own writer makes carries keys, so a crash needs a row written by something else. Named in the binding
   and in the report; no parser changed without a reproducer.
3. **M3-18's second half, "every head has a run".** All three CI tables were re-read: `lavkoo` 216 heads of 216, every
   one with a run; the seller app 25 heads with 7 runless; the customer app 29 with 1. **All eight runless heads belong
   to CLOSED pull requests**, six of them stacked on a branch rather than `main`, which is why no workflow ever ran for
   them. Read literally the criterion can be satisfied only by pushing to the branches of closed pull requests. Read as
   "every OPEN head" it is satisfied today. The mark stays MISSING until the owner says which reading is the acceptance.
4. **`vendor_ledger_entries`** still has no migration and its dump is not in the tree, so `description` (and
   `reference_id`, already registered) can only be settled by one read-only `SHOW COLUMNS` on production. This batch took
   the wider of the two declared types, which cannot truncate, and said so beside the column.

Everything the earlier handoffs list as the owner's — E-01, register items 11 and 12, `orders.verification_code`, the
two release-path options, the Console State gate, `sent_at`, mixed-currency reports, MyFatoorah minor units, the digital
stock sentinel, legacy seller API v2, shipping, tax and regulatory — is untouched and still open.

## Independent verification of this batch

Re-checked after writing, against the tree and the remote rather than against this file:

- every figure in section 1 reprinted from `count.php` on `30f1c818`;
- every commit in section 2 confirmed present on both remote branches with `git log origin/...`;
- the 247 / 174 / 73 / 32 of section 3 reprinted from `MERGE_ORDER_BRANCHES.md`, which the tool wrote;
- the 216 / 25 / 29 head counts and the 8 runless heads reprinted from the three `CI_PER_HEAD*.md` files and from the
  pull request records read one by one;
- the 1,047 / 514 / 24 of the new guard recomputed by the guard itself.

## Further findings of the independent check

- `bcac8fee`'s commit message said 348 silent pairs. The number was never measured; the true count is 514. It is
  corrected in `30f1c818`, in the tree, with the wrong figure named rather than quietly replaced. A figure in a commit
  message is as much a claim as one in a report.
- The first attempt to prove the new guard's teeth edited a column production DOES declare, and the guard stayed green.
  That is correct behaviour and it would have been easy to read as a missing tooth: the second attempt was measured.
- `check_pr_ledger.py` reports `1 moved` immediately after any push to PR 215, because the ledger names the head it was
  generated at. The ledger is regenerated at the end of a batch and is one commit behind for its own pull request's row;
  that is a property of the table and not a staleness to chase.
