# The shape of every seller v3 answer the app reads

**These files are a contract between two repositories.** They are written by
[`tests/Feature/SellerV3/AnswerShapesTest`](../../../tests/Feature/SellerV3/AnswerShapesTest.php) in this repository and read by
`test/seller_v3_answer_shapes_test.dart` in [`fullstackfull/lavkooappseller`](https://github.com/fullstackfull/lavkooappseller).
Criterion **K-V1.3**: *a change to a seller v3 answer cannot pass unnoticed by the app.*

## What a file holds

One per endpoint: the endpoint it belongs to, and the **shape** of its answer — every key path and the type at each. No values.

A shape and not a recorded body, for three reasons that each cost something the first time they were met:

* A golden **body** fails whenever a seed changes, which teaches people to regenerate it without reading the diff.
* A golden body of *this* API would carry a customer's name, address and references into a git repository.
* Two bodies differ in a hundred places, and the difference that matters is the one key that went away. Two shapes differ in
  exactly the places the contract differs.

Conventions inside a shape:

| notation | means |
|---|---|
| `"[]"` | a list. Its value is the **merge** of every element's shape, so a key only some rows carry is still recorded. |
| `"empty"` | a list that was empty in the test world: nothing is known about its elements. |
| `key?` | a key that only some elements of a list carried. |
| `"int\|null"` | the same key answered with either type. |
| `"(or)"` | this key is an object in some rows and a scalar (usually `null`) in others; both are kept. |

## Regenerating

Deliberately, never by hand, and **on the engine the platform runs on**:

```
DB_CONNECTION=mysql DB_DATABASE=<a throwaway test database> \
  SELLER_V3_SHAPES_UPDATE=1 vendor/bin/phpunit -c phpunit.mysql.xml tests/Feature/SellerV3
```

Part of the shape of an answer belongs to the engine rather than to the code: `orders.currency_rate` is a `DECIMAL`, and MySQL and
MariaDB hand PHP the string `"1.000000"` where SQLite hands it the integer `1`. A device is served the first. So the **types** are
recorded and checked on a real engine, and the SQLite run — the whole suite, on every push — checks the **keys**, which are the
code's own.

Then: read the diff, say in the commit which screen of the seller app reads the key that moved, and carry the files across with
`tool/sync_seller_v3_shapes.sh` in `lavkooappseller`. `MANIFEST.json` holds one SHA-256 per file; the app checks its copy against
it, so a hand edit on either side is red.

## What this does not cover

* The world is the **inferred** seller world the other seller tests use, not the installation dump, so for most of its tables a key
  that only a real column would add is not here. **`shops`, `products`, `orders` and the nested `customer` are the exceptions, and
  deliberately so.**
  `SellerController::shop_info()` answers `response()->json($shop)`, `ProductController::list()` answers
  `response()->json($products)` and `v3/seller/OrderController::list()` answers `$orders->items()` — the whole model in each case,
  with no resource and no `select()` (`OrderRepository::getListWhereIn()` has none in ~180 lines, ending in `->get()`).
  `App\Models\Shop` and `App\Models\Order` declare no `$hidden` at all; `App\Models\Product` hides exactly two columns. Four more
  answers nest the shop, four nest a product row, and `order-detail` nests the order. So for those three tables every column the
  model's `$fillable`, its `@property` docblock, its `$casts` and the migrations together prove is there is declared in the fixture,
  and the contract can notice one of them moving. The check that it is complete rather than merely wider: for all three, the set of
  **declared keys that no shape carries is empty** — `shops`, `products` 70 declared / 76 recorded, `orders` 58 declared / 71
  recorded. The nested `customer` is the fourth and reads differently, in a way worth saying out loud: `v3/seller/OrderController`
  eager-loads `'customer'` with no closure and `Order::customer()` is a plain `belongsTo(User::class)`, so the nested object is the
  whole `users` row less `User::$hidden`, and it appears in FOUR answers — `order-list`, `order-detail`, `refund-list` and
  `refund-single-item`. The fixture declared five of its columns and `User` declares twenty-eight that are not hidden, so 21 keys
  were in neither direction of the contract; they are declared now, 18 of them reaching the recorded shapes. **The three that do
  not are not a gap — they are a gate, and the shape now holds it shut.** `wallet_balance`, `loyalty_point` and `referral_code` are
  `User::BALANCE_ATTRIBUTES`, and `HidesCustomerBalances` strips them from a customer embedded in somebody else's payload. Had that
  trait stopped being applied, these four shapes would each gain three keys and this suite would be red in the commit that did it.
  That is the first time one of these files is pinning a privacy decision rather than a key name, and it is the useful shape of the
  whole mechanism: `User::$hidden` already names eight more — `password`, `remember_token`, `temporary_token`, the two firebase
  tokens and the three card columns — with a comment on that property naming this very answer as the reason it does. What is still out of reach is only a column the **installation dump alone** would add: the dump is not in this
  repository, so nothing here can enumerate it. Any other table of this world is still as narrow as its own tests need; read a
  controller's answer before treating its model's declared-but-unrecorded keys as a hole rather than an upper bound.
* **One thing the `orders` widening made visible, and it is a question rather than a finding closed here.** `OrderManager` writes
  `random_int(100000, 999999)` to `orders.verification_code` on every order, and because this endpoint answers the bare model, the
  **order's delivery verification code is sent to the seller app**. That is existing behaviour and was not changed; the recorded
  shape now carries the key and its type (never a value — these files hold no values at all), so it is visible rather than
  invisible. Whether the seller should be given the code the customer is meant to present is in the owner decision register.
  **The customer widening then supplied the precedent that decision was missing**: this same answer already withholds eleven
  columns of the embedded customer, three through `HidesCustomerBalances` and eight through `User::$hidden`, so neither repair
  named in the register would be a new kind of change to this route.
* **And one recorded type was corrected rather than added, by a column two endpoints away.** `order-breakdown.json`'s
  `shipping.borne_by` moved `null` → `string`: `SellerOrderBreakdownService` answers `'borne_by' => $order?->shipping_responsibility`,
  and while that column was missing from the fixture the recording was a shape no device is ever served, because `OrderManager`
  writes `getWebConfig(name: 'shipping_method')` to it on every order. A fixture thinner than its table does not merely narrow
  this contract; it can make a third endpoint's recorded shape wrong.
* The answers are of a shop with a little of everything, not of every state each screen has.
* The list is the **reads** the app makes. A write's answer is a message and a status, and the app's handling of every refusal
  shape is pinned separately (`api_error_handler_body_shapes_test.dart`).
* A route added to the seller API is not added here by itself. `tests/Feature/Security/SellerApiPermissionGateTest` walks the
  routing table and so asks its question of every route there is; this file asks a sharper question of a named list.
* **Nothing yet makes the app's CI notice a backend change on its own.** The carry-over is a script a person runs. The options for
  closing that, and what each costs, are in
  [`../handoffs/2026-11-30-2200-track-klj-r9.md`](../handoffs/2026-11-30-2200-track-klj-r9.md); it needs a cross-repository read,
  which is an owner decision and not a coding one.
