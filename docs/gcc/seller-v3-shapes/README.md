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
  that only a real column would add is not here. **`shops` is the exception, and deliberately so**, because
  `SellerController::shop_info()` answers `response()->json($shop)` — the whole model, with no resource, no `select()` and no
  `$hidden` on `App\Models\Shop` — and four more answers nest that same object. Every column `Shop::$fillable`, its `@property`
  docblock and the migrations together prove is on that table is declared in the fixture, so the contract can notice one of them
  moving. What is still out of reach there is only a column the **installation dump alone** would add: the dump is not in this
  repository, so nothing here can enumerate it. Any other table of this world is still as narrow as its own tests need.
* The answers are of a shop with a little of everything, not of every state each screen has.
* The list is the **reads** the app makes. A write's answer is a message and a status, and the app's handling of every refusal
  shape is pinned separately (`api_error_handler_body_shapes_test.dart`).
* A route added to the seller API is not added here by itself. `tests/Feature/Security/SellerApiPermissionGateTest` walks the
  routing table and so asks its question of every route there is; this file asks a sharper question of a named list.
* **Nothing yet makes the app's CI notice a backend change on its own.** The carry-over is a script a person runs. The options for
  closing that, and what each costs, are in
  [`../handoffs/2026-11-30-2200-track-klj-r9.md`](../handoffs/2026-11-30-2200-track-klj-r9.md); it needs a cross-repository read,
  which is an owner decision and not a coding one.
