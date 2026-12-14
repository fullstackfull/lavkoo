# Round 20, third pass — the one surface that can un-pay an order now says who did it

**Written:** 2026-12-14 0659 UTC
**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Pull request:** [229](https://github.com/fullstackfull/lavkoo/pull/229) (draft, base `main`, subscribed)
**Head, read back from GitHub:** `15b1bdb685461c749164465184fa45e6c2154d0f` — equal to local `HEAD`, **53 commits ahead of `origin/main`**, working tree clean.
**`main` of record:** `47b612a9` (round 19, [228](https://github.com/fullstackfull/lavkoo/pull/228), merged 2026-12-13).

Read back with:

```bash
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

---

## What this pass did

**Card #283 — the admin panel is the only surface that can un-pay a paid order, and nothing recorded it.** Closed.

`orders.payment_status` has four writers. Three belong to the shop and may only move it towards `paid`: the vendor panel refuses with its
own sentence, seller API v2 with the condition round 18 added, seller API v3 at both of its writers. The fourth is the admin panel, and it
is the only one that can take a recorded payment back out of the record. **That table was already driven** —
`tests/Feature/Fulfillment/APaidOrderIsNotPutBackToUnpaidTest` holds it, with the admin's right pinned so no later reader harmonises it
away, and both costs of a wrongly un-paid order measured: the customer's digital download is refused outright, and a third-party courier is
dispatched to collect the whole amount in cash on an order already paid by card. What was missing was the other half of that right.
`Order` is in no subject map `AuditTrail` watches, so no observer wrote a line and the screen called nothing.

**The decision, with its reason.** The power stays. A payment marked in error happens — an offline transfer credited to the wrong order, a
gateway note read twice — and the person who has to correct it is the operator. Taking the right away would leave a column the platform can
write and never unwrite, and the correction would be made in the database instead, where nothing records it at all. So: an operator may
un-pay an order, and may not do it untraceably. **This is not an open owner decision** — the role difference was already a recorded choice
in the code, and this pass keeps it exactly as it was, adding only the line.

### What was built

| File | Change |
|---|---|
| `app/Services/Fulfillment/OrderPaymentStatusByHand.php` | **new, 124 lines.** The recorder, and the written reason the admin's power stays. |
| `app/Http/Controllers/Admin/Order/OrderController.php` | +12 −1. `updatePaymentStatus` writes through the recorder; the four refusals above it are untouched. |
| `tests/Feature/Security/AnOrderUnPaidByHandRecordsItselfTest.php` | **new, 299 lines.** 11 cases, 37 assertions. |
| `tests/Feature/Fulfillment/APaidOrderIsNotPutBackToUnpaidTest.php` | +5 −1, docblock only: the table now points at where the record is proved. |
| `docs/gcc/MIGRATION_REGISTER.md` | regenerated; see below. |
| `docs/gcc/EXECUTION_STATE.md` | +42, round 20's third-pass section. |

The line goes through `SensitiveAdminAction::performMoneyAction()`: the line is **unconditional**, so the gap closes on a shipping
installation and not only on one that has turned a switch on, and only the REFUSAL sits behind
`gcc.staff.sensitive_actions.money_required`, which ships off. The transaction is the recorder's own rather than
`performMoneyAction()`'s, because that one opens none while the refusal is off. Two action names, not one —
`order.payment_recorded_by_hand` and `order.payment_unrecorded_by_hand` — so a reader asking which orders were un-paid filters on the
action. The market is the ORDER's, read off its own snapshot the way `RefundController` reads it. A request posting the word the order
already holds decided nothing and records nothing.

**No seller-facing surface was loosened.** `test_no_surface_of_the_shops_reaches_the_recorder` asserts the vendor panel and both seller API
versions do not name the recorder and still carry their own refusal.

---

## Runs

| What | Result |
|---|---|
| `tests/Feature/Security/AnOrderUnPaidByHandRecordsItselfTest.php` | **11 tests, 37 assertions, 0 failures** |
| `tests/Unit/Ci` (before regenerating the register) | 423 tests, **2 failures** — the register had drifted, exactly as round 19 measured it would |
| `tests/Unit/Ci` (after `php docs/gcc/tools/build_migration_register.php`) | **423 tests, 77,227 assertions, 0 failures** |
| `tests/Unit/Ci/TheHubAndStatusDescribeTodayTest` + `OwnerDecisionsCanBeApprovedByNumberTest` (after the record was appended) | **13 tests, 217 assertions, 0 failures** |
| `php scripts/ci/leak-guard.php --base=origin/main` | EXIT 0 — nothing that looks like a secret or personal data was added |
| `php scripts/ci/arabic-review-guard.php --base=origin/main` | EXIT 0 — every Arabic line this change adds is on the reader's list |
| `php scripts/ci/documentation-only-change.php --base=origin/main` | `false` |
| `git diff --stat d3a3652e..HEAD -- resources/lang` | **empty** — this pass's content carries no language-file change, proved from the revision rather than from the tree |

**Five teeth, each applied alone, both files restored byte-identical (`md5sum -c`: both OK):**

| Mutation | Result |
|---|---|
| the recorder call taken out of the controller | 6 errors, 1 failure |
| the no-op recorded too | 1 failure |
| one action name for both directions | 1 failure |
| the `country:` argument dropped | 1 failure |
| `performMoneyAction()` replaced by a bare call, so the fail-closed mark is never taken | 1 failure |

The register moved because a new test file names the column words it counts — the behaviour card #276 measured. The audit-log migration
now reads 89 test files rather than 88, and twenty other rows gained one each. No structural change: pure count updates.

---

## What is NOT done

1. **The wide local net is still running** (`tests/Feature/Security tests/Feature/Refund tests/Feature/Fulfillment`, 6,890 tests,
   at 25% with no failure reported) in `/tmp/claude-0/s/246064219848/scratchpad/283/verify.log`. The push went ahead because every test
   file that can reach the changed code was run first — measured with
   `grep -rln "updatePaymentStatus\|update_payment_status\|payment-status" tests/`, which names 13 files — and because the fourth gate's
   concern was answered from the revision instead of the tree. **Nine of those 13 have not been run**, in
   `tests/Feature/Payment`, `tests/Feature/StaffScope` and `tests/Feature/Storefront`; they only mention the route and do not drive the
   admin action, but StaffScope is the directory whose omission caused the red of `273672fb`, so run them.
2. **CI on `15b1bdb6` is unread.** The matrix on `d3a3652e` had 60-odd jobs queued when this head superseded it; the only failure on that
   head was the known `Deployment overlay (artifact, deploys nothing)`.
3. **`tests/Unit/Ci` has not been re-run as a whole** since `EXECUTION_STATE.md` was appended — only the two guards that read it.
   `CiLanguageFilesStayUnchangedTest` was deliberately not run while another phpunit process was live.
4. **Card #284 is filed and not started** (see below). It is measured, not guessed.

---

## The next step, pasteable

```bash
cd /home/user/lavkoo && tail -c 400 /tmp/claude-0/s/246064219848/scratchpad/283/verify.log; pgrep -af "vendor/bin/phpunit"
```

When that run has finished, in this order:

```bash
cd /home/user/lavkoo && ./vendor/bin/phpunit tests/Feature/Payment/PaymeraCallbackTest.php tests/Feature/Security/SellerMarketRowBoundTest.php tests/Feature/Security/TheLegacySellerApiIsOutsideTheMarketGateTest.php tests/Feature/StaffScope/StaffGatewaySettingsTest.php tests/Feature/StaffScope/StaffOrderRoutesTest.php tests/Feature/StaffScope/StaffOrderScreensTest.php tests/Feature/StaffScope/StaffSixCountryMatrixTest.php tests/Feature/Storefront/SellerWorkContinuesWhileAMarketIsStoppedTest.php tests/Feature/Storefront/StorefrontStopContinuityTest.php
```

```bash
cd /home/user/lavkoo && ./vendor/bin/phpunit tests/Unit/Ci && php scripts/ci/language-files-unchanged.php
```

```bash
cd /home/user/lavkoo && gh api "repos/fullstackfull/lavkoo/commits/15b1bdb685461c749164465184fa45e6c2154d0f/check-runs?per_page=100" --jq '.check_runs[] | select(.conclusion=="failure") | "\(.id)  \(.name)"'
```

If that last command prints only `Deployment overlay (artifact, deploys nothing)`, the branch is green on its own terms.

---

## Card #284, filed this pass and measured

**The vendor's own Excel of one report prints zero in ten money columns its screen fills.** Four call sites format the order-transaction
report row. Three use the one service — `Vendor/TransactionReportController.php:90` (the vendor's SCREEN),
`Admin/TransactionReportController.php:99` and `:196`, plus `TransectionReportPdfService:66` for the PDFs card #237 fixed. The fourth,
`Vendor/TransactionReportController::orderTransactionExportExcel` (line 174), recomputes the row inline in ~40 lines.

1. The shared template reads the SERVICE's field names, and only three reads are behind `@if data-from == 'admin'`. The vendor's inline
   code sets none of `product_discount`, `coupon_discount`, `referral_discount`, `discounted_amount`, `shipping_charge`,
   `edit_due_amount`, `edit_return_amount`, `deliveryman_incentive`, `admin_discount`, `vendor_discount`. Each read falls through to the
   transaction MODEL, `order_transactions` has no such column, and `orderMoney()` tolerates null — so **ten money columns print zero** in
   a sheet a seller has no reason to disbelieve.
2. The one figure both compute disagrees: the vendor's inline `vendor_net_income` adds the order's **tax** to the seller's income and never
   touches `shipping_cost`, where the service subtracts it on inhouse shipping.

Also recorded there: `which_refusals_one_side_makes_alone.php` reports this method as vendor-only for `guest_customer` and `not_found`,
which is **not** a missing refusal — the admin's copy of those two words is inside the service. A true positive about duplication and a
false one about a refusal.
