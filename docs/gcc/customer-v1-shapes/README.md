# The shape of every customer v1 answer the app reads

**These files are a contract between two repositories.** They are written by
[`tests/Feature/CustomerApi/AnswerShapesTest`](../../../tests/Feature/CustomerApi/AnswerShapesTest.php) and
[`ConfigAnswerShapeTest`](../../../tests/Feature/CustomerApi/ConfigAnswerShapeTest.php) in this repository, and read by
`test/customer_v1_answer_shapes_test.dart` in [`fullstackfull/lavkooapp`](https://github.com/fullstackfull/lavkooapp).

They are the customer half of what the seller app has had since K-V1.3 ([`../seller-v3-shapes`](../seller-v3-shapes/README.md)),
and **the asymmetry was the defect**: a change to a customer v1 answer was guarded by `ApiSnapshotService`, which compares
routes, methods, auth, permissions, rate limits and request *fields* and in which the words response and shape do not occur; and
by the app's own tests, which parse payloads a person captured by hand and so notice a change to the app's parser and never a
change to the server's answer. A key the server renamed reached a device.

## What a file holds

One per endpoint: the endpoint it belongs to, and the **shape** of its answer — every key path and the type at each. No values.

A shape and not a recorded body, for three reasons that each cost something the first time they were met:

* A golden **body** fails whenever a seed changes, which teaches people to regenerate it without reading the diff.
* A golden body of *this* API would carry a customer's name, phone, address and order references into a git repository.
* Two bodies differ in a hundred places, and the difference that matters is the one key that went away. Two shapes differ in
  exactly the places the contract differs.

Conventions inside a shape, the same as the seller files':

| notation | means |
|---|---|
| `"[]"` | a list. Its value is the **merge** of every element's shape, so a key only some rows carry is still recorded. |
| `"empty"` | a list that was empty in the test world: nothing is known about its elements. |
| `key?` | a key that only some elements of a list carried. |
| `"int\|null"` | the same key answered with either type. |
| `"(or)"` | this key is an object in some rows and a scalar (usually `null`) in others; both are kept. |

`{order}` in an endpoint is the id of an order a real checkout of the default market placed while the test ran.

## What is recorded, and why these

The list is named once, in [`tests/Support/CustomerV1Shapes.php`](../../../tests/Support/CustomerV1Shapes.php), and is the set
the owner's cross-repository questions are about:

| file | what it is the contract for |
|---|---|
| `storefronts.json` | the markets the app may offer — market selection and its sync |
| `config.json` | what the app is told about the market it chose: currency, decimals, loyalty programme, ways to pay, login options |
| `customer-info.json` | the customer's own record, and the two balances the market answers |
| `order-list.json` | the order history screen |
| `order-details.json`, `order-by-id.json`, `order-track.json` | one order, from the three sides the app reads it from |
| `cart.json` | the cart, with a row in it rather than empty |
| `address-list.json` | the address book |
| `wallet-list.json`, `loyalty-list.json` | money and points |
| `notifications.json` | the notification list |

`/api/v1/app-health` is deliberately **not** here although the app calls it: it is a write beacon that always answers 204 with
no body, so there is no shape for an app to be written against.

## Regenerating

Deliberately, never by hand, and **on the engine the platform runs on**:

```
DB_CONNECTION=mysql DB_DATABASE=<a throwaway test database> \
  CUSTOMER_V1_SHAPES_UPDATE=1 vendor/bin/phpunit -c phpunit.mysql.xml tests/Feature/CustomerApi
```

Part of the shape of an answer belongs to the engine rather than to the code: `orders.currency_rate` is a `DECIMAL`, and MySQL
and MariaDB hand PHP the string `"1.000000"` where SQLite hands it the integer `1`. A device is served the first. So the
**types** are recorded and checked on a real engine, and the SQLite run — the whole suite, on every push — checks the **keys**,
which are the code's own and are the half a rename or a dropped field moves. The seller contract was made red by exactly this
difference after its files were first recorded on SQLite.

Then: read the diff, say in the commit which screen of the customer app reads the key that moved, and carry the files across with
`tool/sync_customer_v1_shapes.sh` in `lavkooapp`. `MANIFEST.json` holds one SHA-256 per file; the app checks its copy against it,
so a hand edit on either side is red.

## What this does not cover

* The world is the **inferred** six-storefront checkout world the other storefront tests use, not the installation dump, so a key
  that only a real column would add is not here.
* The answers are of a shop with a little of everything, not of every state each screen has.
* The list is the **reads** the app makes, and it is a named list: a route added to the customer API is not added here by itself.
* A refusal shape is recorded only where the route refuses from this world.
* **Nothing yet makes the app's CI notice a backend change on its own.** The carry-over is a script a person runs, for the same
  reason the seller contract's is: a cloud job in the app repository cannot read the backend repository without a
  cross-repository credential, which is an owner decision and not a coding one.
