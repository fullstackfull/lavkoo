# The wallet race's `Undefined array key 0` — the four fix shapes, measured, with a recommendation

**Status: a recommendation for the owner. No production code is changed by this document.**
The defect is root-caused, reproduced and pinned; what is open is only the SHAPE of the fix, because the function it
lives in is on the commission path of every checkout on this platform and not only the wallet one.

Read first: `docs/gcc/EXECUTION_STATE.md` ("the wallet defect is SOLVED") and the reproducer
`tests/Feature/Wallet/CommissionReReadsTheClearedCartTest`, whose docblock carries the measured window and the worker
trace that named the line.

## What is actually broken, in one paragraph

`Helpers::sales_commission_before_order()` (`app/Utils/Helpers.php:602-607`) re-reads the carts table by group id and
indexes the result at `[0]` twice with no guard. It is called from `OrderManager::getOrderAddData()`
(`app/Utils/OrderManager.php:1399`) while the order's transaction is open. When two checkouts of one customer race,
the loser blocks on `User::lockForUpdate()`, the winner commits and then deletes the cart rows, and the loser's
snapshot for plain reads is taken *after* that delete because its first statement in the transaction was a locking
read. Its re-read comes back empty and `$carts[0]` raises.

**It is not an over-draw and not a partial order.** The raise happens before the wallet debit and the transaction rolls
back. What it costs is the *answer*: a customer who should be told their balance is short gets a 500, and the operator
reads `Undefined array key 0` instead of a refusal.

## What the platform already has, which decides most of this

This repository already contains the exact mechanism a clean refusal needs, built for the coupon decision of
2026-11-26:

- `App\Services\Checkout\OrderRefused` — a refusal reason carried beside the answer. Its docblock states the contract
  that matters here: **`generateOrder()` answers a refusal with an EMPTY LIST of order ids, the return type is not
  changed, and a surface that has not been taught the new vocabulary keeps printing exactly what it prints today.**
- `CouponNoLongerAvailableException` plus the `$stockPolicy === 'allow_oversell'` branch in the transaction body
  (`OrderManager.php:2116-2137`) — the house pattern for "refuse on the normal path, report and allow on the
  post-payment path, because the gateway has already taken the money".
- The lock order the transaction documents and keeps: customer row, then products by id, then the coupon row.

So the fix does not need a new mechanism. It needs to decide WHERE the empty cart is noticed.

## The four shapes

### A — guard inside `sales_commission_before_order()`, return 0 on an empty cart

One line, no caller touched.

**Reject.** It converts a 500 into a *wrong order*: the loser would carry on and write an order row with zero admin
commission, and the platform would silently forgo its commission on every order that ever hits this window. A 500 the
operator can see is strictly better than a money figure that is quietly wrong. This option is listed only so that it
is on the record as considered and refused.

### B — guard inside `sales_commission_before_order()`, raise a typed exception

One line plus an exception class, and the existing refusal plumbing turns it into "your cart changed".

**Workable, but it puts the decision in the wrong place.** That helper does not know whether its caller is a normal
checkout or a settled payment, so it cannot honour the `allow_oversell` rule the platform applies to every other
in-transaction refusal. The post-payment path would start throwing where today it must never throw.

### C — notice it in the transaction, where every other refusal of this kind is noticed  ← **RECOMMENDED**

After the locks are taken and before the first order row is written — i.e. beside the `CouponGrant` check at
`OrderManager.php:2116` — re-read the cart group under the snapshot the rest of the transaction will use, and:

- **normal path:** set `OrderRefused::because('your_cart_was_completed_by_another_checkout')` and return, which is the
  empty-ids answer every one of the six callers already reads as a refusal;
- **`allow_oversell` (post-payment) path:** `Log::warning` and carry on, exactly as the coupon refusal does, because
  the gateway has already taken the money.

**Why this one.**

1. **It gives the correct answer, not merely a quieter wrong one.** The loser of a wallet race is *supposed* to be
   refused; this is the first option that actually refuses it.
2. **It changes no arithmetic.** Not one commission, tax, discount or total is computed differently. Every figure on
   every existing path is byte-identical, which is the property that makes it safe to put on the path of every
   checkout.
3. **It takes no new lock and no lock in a new order**, so the documented lock sequence (customer, products, coupon)
   is untouched and no new deadlock is possible. This is the requirement the owner stated.
4. **It cannot fire on a checkout that has a cart.** The only state it refuses is "this cart group has no rows left",
   which for a single checkout is already a 500 today. The blast radius is exactly the set of checkouts that are
   broken now.
5. **It follows the pattern the owner already approved** for the coupon case, down to the `allow_oversell` branch, so
   there is one way this platform refuses inside the order transaction rather than two.
6. The unguarded `$carts[0]` stays exactly as it is and becomes unreachable. Leaving it alone keeps the reproducer's
   assertion meaningful: if a future change reopens the window, the reproducer turns red again at the same line.

**Cost.** One new translation key, one `if` in the transaction body, one extra `SELECT` per checkout against
`carts (cart_group_id, is_checked)` — the same read the commission already performs immediately afterwards, so the
query count per order is unchanged if the guard's read is the one passed on to the commission.

### D — hold the cart rows until the transaction closes

`lockForUpdate()` the cart rows inside the transaction and move
`CartManager::cartCleanByCartGroupIds()` inside the commit.

**Reject for now.** It introduces a fourth lock, taken in a new position, on a table every checkout writes — the one
change here that can deadlock in a way nothing currently does, and moving the cart delete inside the transaction
changes when the cart disappears for every checkout on the platform, paid and unpaid. It is the "correct by
construction" answer and it is also the only one of the four that could make a working checkout fail. If the owner
wants it, it needs its own measured round with the concurrency suite on a locking engine, not a slot in this one.

## What proves C once it is approved

| proof | how |
|---|---|
| the defect is gone | `tests/Feature/Wallet/CommissionReReadsTheClearedCartTest` — its reproducer test is written to fail the moment the commission stops throwing, so it must be rewritten to assert the refusal. That rewrite IS the proof |
| the answer is a refusal, not a 500 | `tests/Feature/Wallet/EmptyCartWalletOrderTest` extended: empty ids plus the new reason key |
| the race it was found in | `tests/Feature/Concurrency/WalletCheckoutConcurrencyTest` — expects `['placed','refused']`, which is what it has always asserted and has never been able to get |
| no figure moved | the Saudi golden pack (`tests/Feature/Address/SaudiGoldenResponsesTest`) and the checkout, coupon, POS and wallet groups on both engines |
| the post-payment path still never refuses | a settled-payment checkout whose cart was cleared logs and builds its order |

## What is NOT recommended, explicitly

Passing the in-hand `$vendorWiseCart` to the commission instead of re-reading the cart. It looks like the obvious
simplification — the data is already in memory at the call site — but `sales_commission_before_order()` computes the
commission from the WHOLE cart group's order total and reads the FIRST row's seller, while `$vendorWiseCart` is one
vendor's slice. On a multi-vendor cart the two are different numbers. Changing that changes what sellers are charged,
which is a money change dressed as a refactor. It is recorded here so the next reader does not mistake it for free.
