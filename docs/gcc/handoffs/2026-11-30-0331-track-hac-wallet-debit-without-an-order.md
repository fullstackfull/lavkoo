# Track H/A/C — 2026-11-30 0331 UTC — a refused wallet checkout keeps the money

Branch `wt/hac`, worktree `/home/user/wt/hac`, started from `566d54ff`. Nothing pushed; no runtime code changed.

## What was asked and what was found

The task was to find where the race loser's phantom `wallet_transactions` row is written, why the refusal does not
undo it, and to pin it with a deterministic reproducer. The phantom row is real, and it is the **mild** outcome of
the defect behind it.

`OrderManager::generateOrder()` reads the cart a second time for itself at `app/Utils/OrderManager.php:2017`, outside
its transaction and after the wallet endpoint has already read the cart, summed the amount and passed its own
empty-cart guard. Nothing refuses that second read for being empty. When it is empty: no order row is written, nothing
throws, and the wallet debit at `app/Utils/OrderManager.php:2322-2327` is reached anyway — it asks whether a wallet
payment was requested and never whether an order was written. **The transaction then commits normally**, and the
refusal is decided afterwards by the caller from the empty id list (`OrderController.php:618`, `WebController.php:1048`).

So the debit is NOT outside the transaction the refusal rolls back: it is inside a transaction that commits before the
refusal is decided. The contrast proves it — a stock or coupon refusal is raised *inside* the transaction and takes
the debit back with it (measured: 0 rows, balance to the cent).

**Measured consequence, one request, no race:** balance `100.00` and a cart of `10.01`, cart cleared between the two
reads → `100.00` becomes `89.99`, zero `orders` rows, stock untouched, and a 403 telling the customer their cart is
out of stock. The race's zero-value row is the same defect with an amount of `0.00`, which happens because the
loser's own cart read is half stale (`getVendorWiseCartList` groups a fetched Collection and then re-queries every
figure on the group).

`app/Http/Controllers/Web/WebController.php:1049-1052` carries a comment stating the opposite as a general rule —
"generateOrder returns [] after rolling back its transaction … so the customer was charged nothing". True of the two
refusals it names, false of this third one. The website path has the same defect.

## What was written

| file | what it is |
|---|---|
| `tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest` | characterisation reproducer, 6 tests, hand-driven, no timing |
| `docs/gcc/WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md` | the recommendation, the smallest safe fix, and what a reviewer needs |

| run | engine | result |
|---|---|---|
| the reproducer | SQLite (`phpunit.xml`) | 6 tests, 15 assertions, green |
| the reproducer | MariaDB 10.11.14 (`phpunit.mysql.xml`, socket, `pharmacy_testing_hac`) | 6 tests, 15 assertions, green |
| `tests/Feature/Wallet/` | SQLite | 529 tests, 2063 assertions, 1 skipped, green |
| `tests/Feature/Wallet/` | MariaDB 10.11.14 | 529 tests, 2063 assertions, 1 skipped, green |

Teeth confirmed by mutation: with the debit guarded by `$orderPlacedIds !== []` (applied locally, measured, reverted;
the tree carries no runtime change) 4 of the 6 fail, and the control and the inside-the-transaction stock refusal stay
green.

## For the next reader

- The recommended fix in `docs/gcc/WALLET-RACE-COMMISSION-FIX-RECOMMENDATION.md` (option C) does **not** cover this.
  C's guard is keyed on the cart groups of `$vendorWiseCartList`, and in this window that list is itself empty, so C
  has nothing to notice. Extending C to treat `$vendorWiseCartList === []` as the same refusal would cover both.
- `WalletBalanceCurrencyConcurrencyTest` was not touched. Its strict `wallet_transactions => 1` assertion is the field
  measurement that found this and should stay red until the fix lands.
- Nothing was recorded against axis E's cards: the wallet axis is not this track's. The finding belongs there when the
  owner answers.
- No production access of any kind was made. Whether live `wallet_transactions` already holds rows of this shape, and
  whether any carry a non-zero debit, is a read the owner must authorise; it is listed as evidence 7 in the
  recommendation.
