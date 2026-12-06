# The Saudi baseline change: `orders.is_pause`, and why it is a representation and not a behaviour

**Branch:** `gcc/r14-integration` · **Base:** `main` · **Written:** 2026-12-06 · **Status:** the evidence the owner's approval of
2026-12-06 was conditional on

The owner approved correcting the Saudi golden pack's `orders.is_pause` value **on the condition that the diff proves the change is
confined to how the fixture represents a value, and changes neither the Saudi response nor any business rule**. That proof is here, and
it is measured rather than argued. Nothing in it asks for the guard to be weakened: the guard stays exactly as it is, and the change goes
through it, with `[saudi-baseline-change]` on the merge pull request, which is the procedure the guard itself prints.

## 1. What the guard reports

```
$ BASE_SHA=$(git rev-parse origin/main) HEAD_SHA=HEAD bash .github/scripts/saudi-baseline-guard.sh
::error title=Saudi baseline changed::This pull request modifies or deletes an existing golden answer of the Saudi baseline pack.
M  tests/Fixtures/SaudiGolden/cash_on_delivery.json
M  tests/Fixtures/SaudiGolden/offline_payment.json
M  tests/Fixtures/SaudiGolden/wallet.json
```

Three files. No golden file is deleted, renamed or emptied.

## 2. Before and after, every differing value, compared as data and not as text

The three files were parsed and walked key by key, so that nothing hides in whitespace or key order. **One value differs per file:**

| file | path | before | after |
|---|---|---|---|
| `cash_on_delivery.json` | `/rows/orders[0]/is_pause` | `0` (int) | `"0"` (string) |
| `offline_payment.json` | `/rows/orders[0]/is_pause` | `0` (int) | `"0"` (string) |
| `wallet.json` | `/rows/orders[0]/is_pause` | `0` (int) | `"0"` (string) |

The value is the same value. Only its PHP type changed, from `int` to `string`.

## 3. Why that path cannot be a response or a rule

Every golden file holds `status`, `body` and `rows`. `status` is the HTTP status, `body` is `$response->json()` -- the JSON the customer
app receives -- and `rows` is what the order left in the database, captured by
`DB::table('orders')->orderBy('id')->get()` in `SaudiGoldenResponsesTest::rowsLeftBy()`: **raw rows from the driver, not Eloquent, so not
through `App\Models\Order`'s `'is_pause' => 'boolean'` cast.**

The differing path is `/rows/orders[0]/is_pause`. So:

- **`status` is untouched in all three files.** The Saudi store answers what it answered.
- **`body` is untouched in all three files.** The customer app receives byte-identical JSON. `is_pause` is not in it at all.
- What changed is one column as the DATABASE DRIVER hands it back, which is a fact about the column's declared type and nothing else.

## 4. Why the string is the right answer, and the integer was the harness's

Production declares the column in `database/migrations/2022_10_29_182930_add_is_pause_cause_to_orders_table.php`:

```php
$table->string('is_pause', 20)->default(0)->after('order_amount');
```

A `VARCHAR(20)`. A MySQL or MariaDB driver returns `"0"` from a varchar, always. The golden files recorded `0` because the TEST FIXTURE
used to declare the column as an integer, so the pack was pinning an artefact of the harness and calling it Saudi behaviour. Correcting
the fixture to the type production has made the pack's own capture `"0"`.

Which direction this moves the pack matters: it is now STRICTER, not looser. Before, the pack would have accepted an integer where a real
installation gives a string, and that is exactly the class of divergence this programme spent the round closing.

## 5. Measured on real engines, not only in the fixture

CI run `47565216829` on `571ad633` -- the same code as the frozen `2c1b8d68` -- ran 59 jobs: **56 success, 3 skipped** (the three skipped
are the pull-request-only jobs, this guard among them). Two of the successes are the pack itself, on both engines:

| job | engine | result |
|---|---|---|
| Saudi baseline pack | MySQL 8 | success |
| Saudi baseline pack | MariaDB 11.4.2 | success |

So the corrected expectation is what a real MySQL 8 and a real MariaDB 11.4.2 actually produce. That is the part a fixture alone could not
have told us.

## 6. What this does not cover

This note covers one column's representation in three captured rows. **It is not an approval of any change to Saudi behaviour**, and the
owner said so in the same breath. If a later change moves a `status`, a `body`, a figure, a rule or a written answer, it is outside this
and needs its own decision. The guard remains in place to force that conversation, and this change is being made through it rather than
around it.
