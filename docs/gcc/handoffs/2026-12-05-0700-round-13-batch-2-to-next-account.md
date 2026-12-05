# Handoff — round 13, second batch — 2026-12-05 07:00 UTC

Written because the owner is moving to a new Claude account. **Everything in this session is committed and pushed**; no
working copy has an uncommitted or unpushed change. Read this with `docs/gcc/handoffs/2026-12-03-1400-round-13-to-next-account.md`,
which still holds for everything this file does not contradict.

## 1. Figures — unchanged this batch

| | |
|---|---|
| TOTAL | 1,759 |
| MET | 1,540 |
| CODED | 124 |
| MISSING | 95 |

**No criterion was raised in this batch.** Every commit here is harness fidelity, contract coverage or a comment — work
that makes a later raise honest, not a raise itself.

## 2. What was pushed

### `fullstackfull/lavkoo`, branch `gcc/r13-the-seller-contract-sees-the-whole-shop` — PR 215 (draft)

| SHA | What |
|---|---|
| `b312dbb7` | Close the nested `customer` row the seller app is sent (K-V1.3). `users` fixture widened from 5 recorded columns to all 21 the answer carries, each with its migration cited. |
| `a64b86d1` | Tracker addendum: the app half and the `neverAnswered` mechanism. |
| `f4afd154` | Fixtures keep an id as the **string** production keeps: `storages.data_id` ×17, `products.category_id`/`sub_category_id`/`sub_sub_category_id` ×16. Seeded 4/5/6 so four shapes record `int` where they recorded `null`. `DIVERGENCES_AT_MOST` 193 → 160. |
| `abe5f33d` | **Fixtures store JSON where production stores JSON.** 18 declarations over 9 columns. `DIVERGENCES_AT_MOST` 160 → **142**, both `json` groups out of `NAMED_DIVERGENCES`. |

### `fullstackfull/lavkooappseller`, same branch name — PR 25 (draft)

| SHA | What |
|---|---|
| `503f099` | Watch the `customer` on an order; second kind of excuse (`neverAnswered`) with its own test and its own failure advice. |
| `5859911` | The five Dart files the format gate attributes to this branch, formatted. |
| `b9e6052` | Shapes re-synced from `f4afd154`; 12 leaf types `null` → `int`, 0 keys moved. |
| `2f3cc32` | Comment: the format gate judges the same commit by two different bases. |

### `fullstackfull/lavkooapp`, branch `gcc/r13-the-config-money-contract` — PR 29

| SHA | What |
|---|---|
| `e3e5219` | The same format-gate comment. **This moved PR 29's head, so its green run is now on the previous SHA** — see §4. |

## 3. The one thing worth carrying forward as a lesson

**The column name is not the column.** Three separate times in one task:

1. `refund_requests.payment_info` is a `longText` in production and shares its name with the `offline_payments.payment_info`
   that is a `json`. Four declarations correctly untouched.
2. A rewrite script skipped 2 of 18 because its table tracker knew `Schema::create(` and not the `createTableOnce(` helper.
   **The guard caught it, not the script** — a measurement disagreeing with a script finds what the script cannot see.
3. The three seeds predicted to start failing sit on `refund_requests`, `admins` and `products`. Not one was a column the
   change touched.

And from the batch before it: **a fixture can be wrong about a column's type in a way no recorded answer can see**, because
an unseeded column records a bare `null`. Correcting the type moves nothing until the column is also seeded.

## 4. Open reds, each already triaged — do not re-diagnose from scratch

| PR | Red | Verdict |
|---|---|---|
| 210, 211, 213, 214 | `Deployment overlay (artifact, deploys nothing)` | **The documented owner-blocked issue**, not the PRs' diffs. Each already carries one comment saying so. Needs owner register items 11 and 12. **Do not weaken the deployment guard.** |
| 213 | `Tests, SQLite (PHP 8.3)` on `faf1ac9f` | **NEW, not yet read.** Arrived 2026-12-05 06:19Z. Read the job before anything else on that PR. |
| 183 | `Strict-mode tests, MariaDB 11.4.2` on `9449798e` | **NEW, not yet read.** Arrived 06:18Z. PR 183 is one of the two heads whose six-digit executable-comment gate MySQL refused (task #101); check whether this is that or something new. |
| 215 | matrix still running on `abe5f33d` | Not yet read. |
| lavkooapp 29 | was green, head now moved by `e3e5219` | A comment-only change; expect green again. **b:73's MET evidence cites the SHA whose run was green — do not treat the moved head as unproving it, but do confirm the new run.** |

## 5. Evidence that is running and must be read to the end

A 171-file MariaDB blast radius of the six tables `abe5f33d` changed was at **1,464 / 4,466 with 0 failures** when this was
written. Log: `/tmp/claude-0/s/010086345292/scratchpad/hs-json.log`. **That path dies with the container**, so if it is gone,
PR 215's own matrix is the authoritative read and is enough.

The earlier full MariaDB run was **deliberately stopped**: it was executing inside the same worktree that was being edited,
and PHPUnit loads test files lazily, so it had become a mixed read of two trees. A run whose tree changed under it proves
nothing. If a full local run is wanted, start it in a worktree nobody is editing.

## 6. Next tasks, in the order I would take them

1. **Read PR 213's SQLite red and PR 183's strict-mode red.** Both are unread signals, and unread reds are the one thing
   that must not be inherited silently.
2. **Close the `unsignedBigInteger → integer` divergence group** — the largest remaining at 20 column groups (e.g.
   `digital_product_variations.product_id` ×8, `offline_payments.order_id` ×7). Production stores these as a signed 4-byte
   `integer`; the fixtures take 8 unsigned bytes, so an id above 2,147,483,647 passes here and fails there. Same method as
   `abe5f33d`: scope by `(table, column)`, state production from the migration, see the guard's bound fall, **and seed
   anything that records a bare `null`** or the correction stays invisible.
3. The remaining named divergence groups after that: `text → string` ×10, `integer → boolean` ×5, `longText → text` ×4,
   `integer → tinyInteger` ×4, and the singletons including `sellers.stock_limit` (decimal → integer).
4. **A second refund row in a paid state** for the shape world. Today `refund-list` and `refund-single-item` record
   `payment_info: null` because the only refund the contract answers is *pending*, and a pending refund honestly has no
   payment information. A paid row would let the contract pin that column's real leaf type.
5. Bind the 5 unasked endpoints (`order-breakdown`, `order-shipment-holds`, `refund-list`, `refund-single-item`,
   `seller-center-markets`) and the 5 remaining nested order classes (`BillingAddressData`, `Shipping`, `OfflinePayments`,
   `OfflinePaymentsEdit`, `PaymentInfo`).
6. Consider recording each binding's path prefix, to close the documented **name-vs-path** limit in the Dart contract:
   check 3 matches key *names*, not key *paths*. That limit is stated in the suite header rather than hidden.

## 7. Still blocked on the owner — do not treat silence as approval

Register items **11** (CI capacity) and **12** (overlay baseline / pilot deployment); the `orders.verification_code` row
(now strengthened with a found precedent); option 1 vs 2 in `RELEASE_PATH_BEYOND_THE_OVERLAY.md` §5; the digital-stock
sentinel ruling; register item 4 (bind vs retire `api/v2/seller`); the mixed-currency period question; **E-01**; the
**Console State Gate**; the **Abandoned Cart `sent_at`** meaning; E-07; E-13; MyFatoorah's per-market minor-unit switch;
D1-01's marketplace half; i:258's coupon scope; the invoice-number format; the structure-only Saudi schema copy; whether
`ChannelRateLimiter` should fail open; hardening `config/database.php`'s `strict => false`; Q-44; Q-07/Q-08; branch
protection on `main` (DR-4); the `0f116cb9` live-route change review gate; the unset-coupon-customer write side; and
PR 182 vs PR 184 (recommendation: carry `3bf0364f` onto 184, close 182).

**Forbidden without separate approval and untouched by this session:** merging to `main`, production deploy, production DB
access or migration, real payments or shipping, credentials rotation, force-push or history rewrite, weakening a security
gate. **G0 remains open.** No seller app version was changed. Saudi behaviour preserved.
