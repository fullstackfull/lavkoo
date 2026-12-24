# Open decision — what type `vendor_ledger_entries.reference_id` has in production

Written 2026-12-01 while repairing the strict-mode storefront job of CI runs 693 and 698.

## What was measured

`PayoutService::requestPayout()` reserves the amount against the seller's balance before it writes the request, and
gives that reserve a reference of its own making:

```php
referenceId: 'pending-' . uniqid(),   // app/Services/Marketplace/PayoutService.php:102
```

It is **the only non-numeric `reference_id` any writer in this tree passes**. Every other call site passes a row id,
and two of them cast it (`InventoryService`: `$referenceId ? (int) $referenceId : null`).

`vendor_ledger_entries` is not created by any migration in this repository — it comes with the installed dump — so the
only declarations a test can read are the harness fixtures, and **they disagree**:

| fixture | declares |
|---|---|
| `tests/Support/BuildsWalletAndVendorLedgerSchema.php` | `string('reference_id', 100)` |
| `tests/Support/BuildsSellerLedgerWorld.php` | `string('reference_id', 100)` |
| `tests/Support/GrantsSellerMarkets.php` | `unsignedBigInteger` (until this change) |
| `tests/Support/BuildsSliceFiveMarketplaceSchema.php` | `unsignedBigInteger` (until this change) |

Against an integer column a strict server refuses the insert outright:

```
SQLSTATE[22007]: 1366 Incorrect integer value: 'pending-probe' for column vendor_ledger_entries.reference_id
```

and because that insert is inside `VendorLedger::record()`'s transaction, the rollback of the surrounding transaction
then fails with `1305 SAVEPOINT trans3 does not exist`, which is the message CI showed. The seller's payout request
answers **500**. On SQLite the same insert is accepted silently, which is why no test could see it.

## What was changed, and what was not

The two disagreeing fixtures now declare `string('reference_id', 100)`, matching the two the money tracks wrote. The
strict-mode suite `SellerWorkContinuesWhileAMarketIsStoppedTest` goes from 39 errors + 4 failures to **52 green**.
`app/` is untouched: no money path, no reference, no idempotency rule.

## What the owner has to decide

**One read-only statement settles it:**

```sql
SHOW COLUMNS FROM vendor_ledger_entries LIKE 'reference_id';
```

- **If it is a varchar**, nothing more is needed: the fixtures now match production and `PayoutService` is correct.
- **If it is an integer**, that one line is a live defect and not a harness problem:
  - on a lenient server the reserve's reference is stored as `0`;
  - idempotency asks for the reference of the event (`VendorLedger::eventAlreadyRecorded()`), so **every payout
    reserve looks like the same event**: the second request of a seller's life would return the first reserve instead
    of making its own;
  - on a strict server the payout request fails with 500, as measured above.

  The fix would then be in `PayoutService`, and it touches money, so it is the owner's: either the reserve is written
  after the request row and carries that row's id, or the column is widened to a varchar by a migration of this
  programme (expand-only, lossless, the same shape as `2026_11_30_120000_widen_orders_transaction_ref`).

Until that read is done, no code in `app/` has been changed on the strength of a guess.

---

## Owner decision, 2026-12-01

The owner authorised the read and set the conditions. Recorded verbatim in
`docs/gcc/tracker/owner-decisions.md`; in summary:

1. `SHOW COLUMNS FROM vendor_ledger_entries LIKE 'reference_id';` may be run **read-only, by an authorised
   administrator**. This session has no production access and did not run it.
2. No production write, no migration on production, no balance movement.
3. **If the column is `VARCHAR`**: the fixture correction stands, once it is shown to match the real schema and the
   tests pass. (The correction is already pushed as `8d582d8f` on `gcc/r10-m`, with the strict-mode suite green.)
4. **If the column is `INTEGER`**: a safe fix may be developed **on a development branch only**, and the owner
   prefers widening the column to `VARCHAR(100)` with an **expand-only** migration that keeps every stored value and
   every old reference, on five conditions: old and new references both shown intact; an idempotency test that a
   reserve cannot be made twice; a concurrency test that nothing is debited twice; MySQL **and** MariaDB in strict
   mode; and no production balance touched.
5. No migration reaches production without the owner's separate approval after reading the results.
6. **If the column's type cannot be read from production, the question stays open**: its type is not to be assumed and
   no money rule is to be changed on a guess.

### State of this item

**Still open — pending the administrator's read.** Condition 6 therefore applies: nothing in `app/` has been changed,
and nothing will be, on the strength of either hypothesis. What is pushed is the harness correction only, which is
what makes the strict-mode gate able to run at all.

Under condition 4 the migration and its four tests may be *prepared* without being activated. If they are, they will
be written as files that no deploy runs — not under `database/migrations/` — so that CI cannot apply a schema change
to a column whose production type is still unknown, and the preparation will say so in its own header.

---

## Prepared under condition 4, and deliberately not active (2026-12-01)

Condition 4 allows the fix to be **developed** on a development branch if the column turns out to be an integer. It is
prepared, and it is kept **out of the migration chain** on purpose: CI applies every migration it finds, and applying
a schema change to a column whose production type is unknown is what condition 6 forbids.

- **The migration**: `docs/gcc/prepared/widen_vendor_ledger_reference_id.php.prepared` — expand-only, guarded by
  `hasTable`/`hasColumn`, widening to `VARCHAR(100)` to match `payment_requests.transaction_id` and
  `orders.transaction_ref`, with a deliberately empty `down()` (narrowing back would refuse or destroy every
  non-numeric reference written since). Its header carries the three steps to adopt it, including the entry it would
  need in `GccMigrationsContractTest::NOT_EXPAND_ONLY`, because a `change()` has to be argued.
- **The proof**: `tests/Unit/Architecture/PreparedVendorLedgerReferenceWideningTest` builds the ledger with
  `reference_id` **as an integer** — the shape the question is about, asserted to be that shape rather than assumed —
  and drives the prepared file against it. **6 tests, green on MariaDB 10.11.14 both leniently (20 assertions) and
  with `DB_STRICT_TESTS=1` (21), and skipped on SQLite, which stores text in an integer column without complaint so
  the "before" half cannot exist there.**

What it establishes, against the owner's conditions:

| condition | what was measured |
|---|---|
| old references intact | the three rows written before the widening (`1`, `987654321`, `null`) read back byte for byte after it, and the column reads `varchar` |
| new references accepted | the reference `PayoutService` writes is refused **before** (error 1366 under strict) or silently stored as **0** (lenient), and accepted and stored whole **after** |
| idempotency, no double reserve | after the widening two different reserves are two entries and the SAME reserve asked twice is one entry; **before** it, leniently, two different reserves collapse into one event — the second payout of a seller's life reserves nothing and is answered with the first reserve's row — and strictly, neither is written and the request answers 500 |
| no double debit | the repeated reserve leaves one row and one debit: 100 earned, 40 reserved, balance 60 |
| both engines, strict mode | MariaDB in both strictnesses here; **MySQL 8 is not installed in this container**, so that half is CI's to run, and the directory is in both real-engine groups and in the strict-mode job |
| the concurrent case | **NOT done**: two simultaneous reserves need the repository's own concurrent runner and belong in `tests/Feature/Concurrency` beside the other wallet races. It is named in the owner's conditions and is the first task if the read says "integer" |
| nothing applied to production | nothing was: no production access, no migration in the chain, no `app/` change |
