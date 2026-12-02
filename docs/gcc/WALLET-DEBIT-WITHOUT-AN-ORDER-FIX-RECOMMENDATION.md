# A refused wallet checkout keeps the money — the window, the measurement, and the one-line fix

**Status: RESOLVED 2026-12-02. The owner approved it as item 16 of the round-12 direction and the fix is on
`gcc/r12-integration`.** Everything below is kept as the record of what was wrong, how it was measured and what was
recommended; this header is the only part that has been added. The owner's words were "ممنوع إنشاء طلب أو خصم محفظة
مرتين" — never place an order or debit a wallet twice.

**What shipped,** and it is the one-line fix this document recommended, plus the group guard that stops the crash the
same window caused:

| where | the line | what it stops |
|---|---|---|
| `app/Utils/OrderManager.php`, the wallet debit | `if ($walletPayment !== null && $orderPlacedIds !== [])` | a checkout that wrote NO order taking the money |
| `app/Utils/OrderManager.php`, the group loop | `if (!self::theCartGroupIsStillThere(...)) { $groupsThatWereGone++; continue; }` | a group another checkout already ordered being ordered again out of a stale copy, which used to die with `Undefined array key 0` |
| `app/Utils/OrderManager.php`, after the commit | `OrderRefused::because(OrderRefused::CART_CHANGED)` | the customer being told to go and look for an item that never went out of stock |

**Why `$orderPlacedIds !== []` and not "the cart was still there".** A multi-vendor cart can place one group and find
another gone. That customer HAS an order and must pay for it, so the question the debit has to ask is not whether
anything was lost but whether anything was written — which is the question the line directly under it,
`$orderPlacedIds === [] ? $checkoutSubmit?->release() : …`, has always asked.

**The proof.** `tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest` said in its own last paragraph
that "a fix turns this file red and the assertions have to be rewritten to the new behaviour. That rewrite is the
proof the fix worked." The fix turned 4 of its 6 cases red and the file now asserts the fixed figures, with the old
ones kept in each docblock for comparison. Teeth: put `&& $orderPlacedIds !== []` back to an unconditional
`$walletPayment !== null` and those 4 go red again. The customer-facing half is
`tests/Feature/Checkout/WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest` (9 cases): remove the group guard and
5 of them error with the original `Undefined array key 0` at `app/Utils/Helpers.php:606`, deterministically, on
SQLite, with no timing in it.

**What is NOT changed:** the source of any customer balance, the overdraft rule, the points rules, refund behaviour,
currency conversion, and no production data or deployment. E-01 stays suspended.

---

**Original status (kept): a recommendation for the owner. No production code is changed by this document or by the
test it cites.** The defect is root-caused, reproduced deterministically on both engines, and pinned by a
characterisation test. What is open is only the owner's word, because the line to change is on the money path of
every wallet checkout on this platform — the customer app's and the website's.

Read first: the reproducer
`tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest`, whose docblock carries the path and the
measurements; and `docs/gcc/WALLET-RACE-COMMISSION-FIX-RECOMMENDATION.md`, which is the OTHER consequence of this
same cleared-cart window and whose recommended option does **not** cover this one (see "Does option C stop this?"
below).

## What is broken, in one paragraph

`OrderManager::generateOrder()` reads the cart **twice**, and the second read is never checked for being empty. The
wallet endpoint reads it first (`OrderController::placeOrderByWallet`, `app/Http/Controllers/RestAPI/v1/OrderController.php:539-543`),
sums `order_amount_with_tax` into the amount it will debit, and refuses an *empty* cart there (`:561-563` — sound,
and covered by `tests/Feature/Wallet/EmptyCartWalletOrderTest`). `generateOrder()` then reads the cart again for
itself at **`app/Utils/OrderManager.php:2017`**, outside the transaction it opens at `:2076`. When that second read
comes back empty, the order loop at `:2169` has nothing to iterate and writes no order row, nothing throws, and the
wallet debit at **`app/Utils/OrderManager.php:2322-2327`** is reached anyway — it asks whether a wallet payment was
requested and never whether an order was written. The transaction then **commits normally**, and the refusal is
decided afterwards by the *caller*, from the empty id list, at `OrderController.php:618` (app) and
`WebController.php:1048` (website). There is no rollback left to undo the debit.

### The transaction boundary, stated precisely

The question asked of this finding was whether the debit is written *outside* the transaction that the refusal rolls
back, or *inside* a transaction that commits before the refusal is decided. **It is the second.** The debit is the
last statement of `generateOrder`'s own transaction and is committed by it. The refusal is not a rollback at all — it
is a caller's `return` that happens after the commit.

The contrast is what locates the boundary, and both halves of it are measured:

| refusal | where it is decided | wallet rows | balance |
|---|---|---|---|
| a line out of stock | `InsufficientStockException` **inside** the transaction (`OrderManager.php:2345`) | **0** | untouched |
| a coupon past its cap | `CouponNoLongerAvailableException` **inside** the transaction (`:2356`) | **0** | untouched |
| the cart was cleared | the caller, **after** the commit (`OrderController.php:618`) | **1** | **debited** |

`app/Http/Controllers/Web/WebController.php:1049-1052` states the first row as though it were the whole rule —
"generateOrder returns [] after rolling back its transaction … so the customer was charged nothing". It is true of
the two refusals it names and false of the third. The API controller's comment at `OrderController.php:616-617` is
narrower and happens to be literally correct ("refused for stock or for its coupon's limit"), which is why nobody
had read the gap off the code.

One line **below** the debit, at `OrderManager.php:2332`, the same transaction already asks the question the debit
does not:

    $orderPlacedIds === [] ? $checkoutSubmit?->release() : $checkoutSubmit?->record(orderIds: $orderPlacedIds);

## What it costs — measured, not inferred

Three outcomes, all on one page of the reproducer, and none of them the kind of double-spend the wallet lock was
built to stop. The overdraft guard decides which one you get: `WalletOverdraft::refuses()` only refuses a debit
that is `> 0`, so a zero debit is always written and a full debit is written whenever what is left still covers it.

1. **A customer whose balance still covers the amount is charged in full for an order that does not exist.**
   Measured: balance `100.00` → `89.99`, zero `orders` rows, stock untouched at 10, and a 403 telling the customer
   their cart is out of stock. **This needs no race at all** — two tabs, a retried request or a slow network reach
   the same state, and the reproducer's test for it runs one request in one process. This is the serious outcome and
   it is a real loss of a customer's money.
2. **A customer whose balance a racing checkout has already emptied is charged `0.00` and left with a phantom
   ledger row**: `wallet_transactions` gains an `order_place` / `order payment` entry standing behind no order.
   No money moves. What it costs is the ledger's meaning — `App\Services\Wallet\Reconciliation\WalletPaymentMatcher`
   and every wallet figure on the admin and vendor reports read `order_place` as a customer paying for an order.
   This is the row that makes
   `tests/Feature/Concurrency/WalletBalanceCurrencyConcurrencyTest::test_two_simultaneous_wallet_orders_for_the_whole_balance_place_one_and_never_overdraw_the_wallet`
   fail about 2 runs in 12 on a real engine (`wallet_transactions => 1` expected, 2 found).
3. **The answer the customer is given is wrong in both cases**: "The following items in your cart are currently out
   of stock", from the caller's generic empty-id branch, for a cart that was in fact completed by another checkout.

### Why the phantom row's amount is zero in the race

The loser of the race is not refused at the endpoint's empty-cart guard because its own read of the cart is *half*
stale: `OrderManager::getVendorWiseCartList()` fetches the cart rows with `CartManager::getCartListQuery()` into a
**Collection** (`app/Utils/CartManager.php:69-111`, a `->get()`), groups that collection in memory, and then
**re-queries** every figure on the group — `cart_grand_total()`, `get_shipping_cost()`,
`getOnlyCartProductPriceGrandTotal()`. A delete that lands between the fetch and those re-queries leaves the group
present with a grand total of `0`, so the list is not empty, the guard passes, and the amount handed to the order
writer is `0.00`.

That is the same window seen from one step earlier, and it is worth stating because it means the endpoint's
empty-cart guard cannot be relied on as the only one: it is a read, and the figures beside it are read again.

### One correction to the record

The field note that opened this investigation paired the loser's answer `[403, 'Cart is empty']` with the phantom
row. Those two cannot be the same request. `translate('cart_is_empty')` is returned by this endpoint at exactly one
place, `OrderController.php:561-563`, and that `return` happens **before** the wallet is touched at all — which is
why `EmptyCartWalletOrderTest` measures zero ledger rows and an untouched balance for it. A request refused with
"Cart is empty" wrote nothing; a request that wrote the phantom row was refused with "The following items in your
cart are currently out of stock", from the caller's generic empty-id branch at `:618`. The `'Cart is empty'` refusal
in `WalletBalanceCurrencyConcurrencyTest`'s accepted list was observed on a run that PASSED: the ledger assertion
sits above the refusal assertion, so a run that finds two rows never reaches it. Both observations are real; they
are from different runs.

## The reproducer

`tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest` — six tests, driven entirely by hand, no
timing in any of them, the same technique as `tests/Feature/Wallet/CommissionReReadsTheClearedCartTest`. It is a
**characterisation** test: every assertion states what the code does today, with a message saying the behaviour is
wrong and that a fix must rewrite it.

| engine | result |
|---|---|
| SQLite (`phpunit.xml`) | 6 tests, 15 assertions, green |
| MariaDB 10.11.14 (`phpunit.mysql.xml`, socket, `pharmacy_testing_hac`) | 6 tests, 15 assertions, green |

Both engines reproduce it identically, and nothing in it needs a locking engine: the defect is a missing condition,
not a race. The race only decides *which* of the three outcomes a customer gets.

**Teeth, confirmed by mutation.** With the debit at `OrderManager.php:2322` guarded by
`$walletPayment !== null && $orderPlacedIds !== []` (applied locally, measured, reverted — the tree carries no
runtime change), 4 of the 6 tests fail: the three that assert the phantom debit, plus the source assertion. The
control and the inside-the-transaction stock refusal stay green, which is exactly right.

## Does option C of the commission recommendation stop this? No.

`docs/gcc/WALLET-RACE-COMMISSION-FIX-RECOMMENDATION.md` recommends option **C**: beside the `CouponGrant` check at
`OrderManager.php:2144`, *"re-read the cart group under the snapshot the rest of the transaction will use"* and
refuse on the normal path.

It does not reach this defect, and the reason is in the code rather than in the wording. C's guard is keyed on **the
cart groups of `$vendorWiseCartList`** — that is the only thing inside the transaction that names a group to
re-read. In the window this document is about, `$vendorWiseCartList` is **itself empty**: `generateOrder`'s own
re-read at `:2017` came back with no groups at all. A guard that asks "are the rows of each of my groups still
there?" has nothing to iterate, does not fire, and the debit at `:2322` is reached exactly as it is today.

The two findings are the same window at different depths:

- `generateOrder`'s re-read still **sees** the cart and the delete lands later, inside the transaction → the
  commission's `$carts[0]` raises (`CommissionReReadsTheClearedCartTest`). **C fixes this one.**
- `generateOrder`'s re-read comes back **empty** → no order, no exception, debit committed, caller refuses
  (this document). **C does not fix this one.**

Extending C to treat `$vendorWiseCartList === []` as the same refusal would cover both with one condition, and that
is worth doing when C is implemented. It is not a substitute for the fix below, because it changes what seven
surfaces are told, while the fix below changes only whether a refused checkout keeps the customer's money.

## The smallest safe fix — RECOMMENDED

One condition, at `app/Utils/OrderManager.php:2322`:

    if ($walletPayment !== null && $orderPlacedIds !== []) {

**What it does.** A wallet payment is only ever written for a transaction that wrote at least one order. A
transaction that wrote none takes nothing, so the caller's existing refusal is honest and the customer's balance is
exactly what it was.

**Why this one.**

1. **It takes no new lock and adds no lock in a new order.** The documented sequence — the customer's row, then the
   products by id, then the coupon — is untouched, so no new deadlock is possible. This was the owner's stated
   requirement.
2. **It adds no query and changes no arithmetic.** Not one commission, tax, discount or total is computed
   differently. `$orderPlacedIds` is already in scope and already read on the next line.
3. **It cannot fire on a checkout that placed an order**, which is every working wallet checkout on the platform.
   The only state it changes is "a wallet payment was requested and no order was written", which is broken today in
   every one of its three outcomes.
4. **It fixes the app and the website with one line**, because `OrderController.php:610` and `WebController.php:1041`
   both arrive here. Fixing them at the callers would be two changes and would leave the next caller exposed.
5. **It does not make the condition the debit's own invention.** `OrderManager.php:2332`, one line below, already
   branches on `$orderPlacedIds === []`.
6. It leaves the unconditional debit's *shape* intact — one `if`, same place — so the reproducer keeps naming the
   right line if the window is ever reopened.

**Cost.** One condition. No migration, no setting, no new translation key, no query, no lock.

**What else it touches.** `generateOrder` has two other paths that end with no orders, and both already `return`
from the transaction closure **before** the debit: `OneOrderPerPayment::mayBuild()` refusing a duplicate settlement
(`:2091-2097`) and `OneOrderPerCheckoutSubmit` answering a repeat submit with the orders it already placed
(`:2103-2108`). Neither is debited today and neither changes. `walletPayment` is passed by exactly two callers, both
normal checkouts with the default `reject` stock policy; the post-payment `allow_oversell` caller passes none, so the
rule that a settled payment must never be refused is unaffected. There is exactly one writer of
`order_place` / `order payment` in the codebase (`OrderManager.php:2323`), so no other ledger path is involved.

**What it does NOT answer.**

- **The message.** A customer whose cart was completed by another checkout is still told their items are out of
  stock. That is C's job (extended to the empty list), not this line's.
- **Why the two reads can disagree at all.** `generateOrder` re-reading a cart its caller has already read, and
  deciding nothing when the two differ, is the shape behind this defect, the commission crash and the half-stale
  group above. Collapsing the two reads into one would change the amounts on a multi-vendor cart and touches every
  caller; it is not a refactor and is explicitly out of scope here.
- **The cart-cleared window itself.** The cart is still deleted after the commit (`OrderManager.php:2721`), so the
  window stays open and the other two symptoms stay reachable until C lands. Closing the window by locking the cart
  rows is option D of the sibling document, which was rejected for now and for reasons that have not changed.
- **The point-of-sale tills**, which debit the wallet on their own paths and do not come through `generateOrder`.
  Not measured here, and not claimed either way.

## What a reviewer would need to accept it

1. `tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest` rewritten to the fixed behaviour — no
   ledger row, balance to the cent, still no order — and green on **both** engines. That rewrite is the proof; a
   fix that leaves this file green has not been applied.
2. Its control test and its inside-the-transaction stock refusal test **unchanged** and green, so the fix is shown
   to have moved only the third row of the boundary table.
3. `tests/Feature/Wallet/EmptyCartWalletOrderTest` and `tests/Feature/Wallet/CommissionReReadsTheClearedCartTest`
   unchanged and green: the fix must not borrow either neighbour's window.
4. `tests/Feature/Concurrency/WalletBalanceCurrencyConcurrencyTest` green on a real engine across at least a dozen
   consecutive runs, with its strict `wallet_transactions => 1` assertion **as it stands** — it is the field
   measurement that found this, it fails about 2 in 12 today, and it is the only check that the fix holds under a
   real race. One green run proves nothing at that rate.
5. `tests/Feature/Wallet/` and the checkout and concurrency directories green on both engines (529 wallet tests on
   each today), so no other wallet or order path moved.
6. The website path measured, not assumed: a web wallet checkout whose cart was cleared leaves the balance intact,
   and the stale comment at `WebController.php:1049-1052` corrected in the same change.
7. A read of `wallet_transactions` on the live database for existing rows of this shape — `transaction_type =
   'order_place'` with no order it can be the payment of — so the owner knows whether anything already needs
   reconciling, and whether any of them carry a **non-zero** debit. **That read is the owner's to authorise; no
   production access was made for this document, and nothing here claims what production holds.**

## What is NOT recommended, explicitly

- **Refusing on the amount rather than on the order.** Skipping the debit when the amount is `0.00` would silence
  the phantom row and leave outcome 1 — the full charge for no order — exactly as it is. It also breaks a real
  behaviour the platform pins deliberately: a cart holding a free product is a real order worth `0.00` and is placed
  with a zero-debit row
  (`WalletDebitBoundaryCharacterizationTest::test_api_wallet_order_of_zero_is_currently_placed_as_paid_with_a_zero_debit_row`).
  The question is whether an order was written, never what it cost.
- **Moving the debit outside the transaction** so the caller can decide first. It would put the debit where a
  committed order could exist unpaid, which is strictly worse and is the reason the comment at
  `OrderManager.php:2048-2049` gives for the debit being inside.
- **Compensating after the fact** — writing a credit when the caller sees an empty list. Two rows where there should
  be none, and a reconciliation that has to pair them.
