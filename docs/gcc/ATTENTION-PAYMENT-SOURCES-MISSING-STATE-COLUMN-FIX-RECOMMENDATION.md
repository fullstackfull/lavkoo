# The attention screen's two payments sources query a `state` column neither table has

**Status: FIXED on `gcc/r6-integration`, under the standing development delegation of 2026-11-12 (branch coding on an
isolated feature branch; merging and release still need review). Not merged to `main`, not released.** The defect was
root-caused, reproduced on both engines, pinned by a characterisation test, and then corrected: `stateColumn: 'status'`
on both sources, two words, no migration and no schema change.

This document is kept as the record of the finding rather than rewritten, because the reasoning is what a reviewer of
the fix needs. What changed since it was written:

| Then | Now |
|---|---|
| The two sources took `AttentionSource`'s `state` default | Both pass `stateColumn: 'status'`, each with the reason beside it |
| `AttentionPaymentSourcesNameAColumnTheirTablesDoNotHaveTest` asserted the wrong behaviour | `AttentionPaymentSourcesCountTheRowsWaitingTest` asserts the right one: 1, 2 and 3, on both engines, with no engine skip |
| The guard listed two known-broken sources | The guard asserts the set is **empty**, with `assertCount(11, …)` still first |
| The fix was measured through a `CorrectedAttentionRegistry` bound for one test | The defect is measured through a `RegressedAttentionRegistry`, which keeps both failure modes on record — silence on SQLite, 42S22 on a real engine — and is the teeth check for the counts |
| `StaffSliceSixScreensTest` was red on the real-engine gate, and CI 685's two Staff-scope jobs failed on MySQL 8 and MariaDB 11.4.2 | Green on SQLite and on MariaDB locally; CI on the fixed tip is the confirmation |

**The production question below is still open and still matters.** It is no longer a precondition for the fix — the
fix is what makes the page work at all on a real engine — but it is what tells an operator whether anybody is owed
money today.

Read first: the reproducer `tests/Feature/SalesChannels/AttentionPaymentSourcesCountTheRowsWaitingTest`, whose
docblock carries the same finding, and `tests/Feature/StaffScope/StaffSliceSixScreensTest`, which is how it was found.

## What is actually broken, in one paragraph

`app/Services/SalesChannels/Attention/AttentionRegistry.php` declares twelve attention sources (eleven when this was written; the twelfth, `orders_after_a_stop`, is shown only while its setting is `held_for_a_person`). `AttentionSource`
(`app/Services/SalesChannels/Attention/AttentionSource.php:69`) defaults `public string $stateColumn = 'state'`. Two
sources take that default and must not: `payment_mismatches` (line ~182, `MyFatoorahPaymentAttempt`, `states:
['mismatch']`) and `refunds` (line ~192, `MyFatoorahRefund`, `states: [STATUS_FAILED, STATUS_REJECTED]`). **Neither
`myfatoorah_payment_attempts` nor `myfatoorah_refunds` has a `state` column.** Both call it `status`. Every other part
of the feature already says so: the creating migrations declare `status` and nothing adds `state` later, the model's
constants are `STATUS_*`, and each of the two sources' own `columns` map reads the state as `'reason' => 'status'`.

The third source in the same file is the proof it was an oversight rather than a design: `order_links` passes
`stateColumn: 'shipment_link_state'` with the comment *"Its state lives in `shipment_link_state`, not `state`: this
table's `state` means the ORDER's status"*. The author understood the distinction and these two were missed.

Nothing else about these two sources is wrong. Every translation key the screen needs for them already exists in
`resources/lang/en/new-messages.php` — `attention_source_payment_mismatches`, `attention_source_refunds`,
`attention_state_mismatch`, `attention_state_failed`, `attention_state_rejected`, `attention_why_refunds` — and every
other column either source names (`invoice_id`, `myfatoorah_reference`, `last_error_message`, `last_verified_at`,
`requested_at`) is real. The feature is complete apart from the column name.

## The two consequences, measured

Both were verified on this branch at `03215c97`. The second is the one that matters.

### 1. On MySQL/MariaDB the hub answers 500 — loud, and already red in CI

`AttentionCollector::summary()` (`app/Services/SalesChannels/Attention/AttentionCollector.php:50`, a `->count()`)
raises, and `Admin\SalesChannels\ChannelHubController::index` has nothing to catch it.

Measured against MariaDB 10.11.14 by running the **unmodified** gate test:

```
tests/Feature/StaffScope/StaffSliceSixScreensTest::test_the_hub_shows_only_the_accounts_of_the_employees_markets

SQLSTATE[42S22]: Column not found: 1054 Unknown column 'state' in 'WHERE'
  (Connection: mysql, Database: pharmacy_testing_m,
   SQL: select count(*) as aggregate from `myfatoorah_payment_attempts` where `state` in (mismatch)
        and `myfatoorah_payment_attempts`.`id` not in (select `source_row_id` from `channel_attention_reviews`
        where `source` = payment_mismatches and `alert_state` = closed))

FAILURES! Tests: 1, Assertions: 4, Failures: 1
```

The failure is at `StaffSliceSixScreensTest.php:471`, an `assertOk()` that got a 500. That suite reaches it because
its `setUp()` runs `2026_11_08_100001_create_myfatoorah_payment_attempts_table.php` for the payment monitor's own
tests, so `AttentionRegistry::all()` stops skipping `payment_mismatches` — the registry skips a source whose table has
not been migrated, which is why most suites never see this. **That failing test is correct and must not be touched.**
It is the evidence.

### 2. On SQLite the query does not fail, and that is the real harm

Laravel's SQLite grammar quotes the identifier as `"state"`, and SQLite reads a double-quoted word it cannot resolve as
a **string literal**. So `"state" in ('mismatch')` compares the text `state` to `mismatch` and is false of every row,
for ever. Both payments sources count **0, always**. The hub loads, renders, and tells an administrator that nothing is
waiting.

The same unmodified gate test, same branch, on SQLite:

```
tests/Feature/StaffScope/StaffSliceSixScreensTest::test_the_hub_shows_only_the_accounts_of_the_employees_markets
OK. Tests: 1, Assertions: 7
```

Green. It has been green on SQLite the whole time.

What that costs, measured by the reproducer with three rows inserted that every part of the feature agrees need a
person — one payment captured for 165.000 SAR against an expected 150.000 SAR, one refund the gateway failed, one
refund the gateway rejected, all recorded a week ago:

| `summary()` key | reported | correct |
|---|---|---|
| `by_source['payment_mismatches']` | **0** | 1 |
| `by_source['refunds']` | **0** | 2 |
| `by_domain['payments']` | **absent** | 3 |
| `total` | **0** | 3 |
| `late` (over 24h) | **0** | 3 |
| `items()` rows for either source | **0** | 3 |

The `refunds` source's own stated reason for existing is *"A customer is owed money and no machine tries again."* A
person is supposed to see that on a screen and never does. There is no error, no log line and no warning anywhere: the
only signal is a number that is too small, on a screen whose entire job is to be the number.

And it is not confined to the count. `AttentionActions` filters by the same column at lines 293 and 310, so a person
who finds the refund another way cannot record what they found either — the review refuses with
`attention_row_is_no_longer_waiting`, which is false. Asserted in the reproducer.

## All eleven sources against the real schema

Checked twice by two independent methods, which agree: at runtime with `Schema::hasColumn` against the tables the
feature's own migrations build (the guard test below), and statically by reading the `Schema::create` block of each
table's creating migration.

| source | table | declared `stateColumn` | real? | `since` column | real? |
|---|---|---|---|---|---|
| `return_decisions` | `channel_return_decisions` | `state` | yes | `sent_at` | yes |
| `package_splits` | `channel_package_splits` | `state` | yes | `sent_at` | yes |
| `shipment_sends` | `channel_shipment_sends` | `state` | yes | `sent_at` | yes |
| `dispatches` | `channel_order_dispatches` | `state` | yes | `last_attempt_at` | yes |
| `stock_events` | `channel_stock_events` | `state` | yes | `updated_at` | yes |
| `odoo_postings` | `odoo_posting_queue` | `state` | yes | `needs_review_since` | yes |
| `amazon_reports` | `amazon_report_runs` | `state` | yes | `requested_at` | yes |
| `amazon_feeds` | `amazon_feed_submissions` | `state` | yes | `submitted_at` | yes |
| **`payment_mismatches`** | **`myfatoorah_payment_attempts`** | **`state`** | **NO — it is `status`** | `last_verified_at` | yes |
| **`refunds`** | **`myfatoorah_refunds`** | **`state`** | **NO — it is `status`** | `requested_at` | yes |
| `order_links` | `external_order_mappings` | `shipment_link_state` | yes | `updated_at` | yes |

`stateColumn` and `since` are the only two the registry puts into SQL — `stateColumn` in the `whereIn` of
`AttentionCollector::query()` and `AttentionActions`, `since` in the `late` count. The other five per-source columns
(`reference`, `account`, `reason`, `detail`, `order`) are read off the model as attributes, so a wrong name there is a
blank cell rather than a wrong count; **all 44 of them across the eleven sources were checked against their migrations
too, and all 44 are real.** The defect is exactly two words wide.

## The fix

`stateColumn: 'status'` on each of the two sources in `AttentionRegistry::declared()`, placed as `order_links` places
it. Nothing else: no migration, no schema change, no new column, no behaviour switch, no change to either model, view
or action. Two lines added.

**Why there is no alternative shape worth listing.** The column is not ambiguous — `status` is the only state column
these tables have, the sources' own `columns` maps already name it, and the states the sources filter on
(`mismatch`, `failed`, `rejected`) are exactly the values written into `status` (`App\Enums\MyFatoorah\AttemptStatus`
and `MyFatoorahRefund::STATUS_*`). Renaming the tables' column to `state` instead would be a migration on a payments
table to accommodate a typo, and would break every other reader of `status`.

### What it changes on each engine

- **MySQL/MariaDB:** the query stops raising. `ChannelHubController::index` answers 200 again and
  `StaffSliceSixScreensTest::test_the_hub_shows_only_the_accounts_of_the_employees_markets` goes green. This is the
  change the gate is waiting for.
- **SQLite:** the counts change from 0 to the real numbers. Nothing that was passing stops: the 35 assertions of the
  existing `AttentionCollectorTest` and `AdminAttentionScreenTest` do not build either payments table, so those
  sources are skipped there and the suites are untouched by this.
- **Both:** rows that have been sitting in `mismatch`, `failed` and `rejected` since the tables were created on
  2026-11-08 become visible the moment the fix deploys. On an installation that has taken real payments, the hub's
  count will JUMP on the first page load after the fix. That is the defect ending, not a new one — but somebody should
  be told to expect it rather than read it as a regression.

### What the fix does NOT answer

- **It does not say whether any such rows exist in production.** Nobody on this branch may read the production
  database, and the gateway's own migration notes say it "has never been enabled in production". If that is still
  true the blast radius is zero and this is a latent defect; if it is not, there are unseen refunds. **Determining
  which is an owner action, and it should happen before the fix rather than after**, because the fix is what makes the
  number visible. A read-only `select status, count(*) from myfatoorah_refunds group by status` answers it.
- **It does not settle anything.** The screen it repairs only shows and records; `AttentionCollector` sends nothing and
  `review` leaves the operation's own state exactly as true as it was. A refund that becomes visible is still a refund
  a person has to go and make.
- **It does not explain why the review trail is empty for these two sources**, beyond this cause. If any
  `channel_attention_reviews` row exists for `source = 'payment_mismatches'` or `'refunds'`, it was written by
  something other than the screen, and that is worth a look.
- **It does not address the general risk.** SQLite silently accepting an unknown quoted identifier as a string literal
  makes every column name in a `where` unverified by a green SQLite run. This is the second time it has cost this
  project a defect (the first was `order_details.refund_request`). The guard below closes it for this registry only.

### What evidence a reviewer needs, and what was produced

Written as a prescription before the fix; each line now records what was actually measured.

1. **The characterisation green BEFORE the fix, on both engines** — it asserted the broken behaviour, so it had to
   pass on the unfixed tree or it was asserting nothing. Measured at `60e6e799`: SQLite 8 tests / 66 assertions /
   1 skipped; MariaDB 10.11 8 tests / 57 assertions / 3 skipped.
2. **The same file rewritten by whoever applied the fix**, so that every `assertSame(0, …)` became the real count.
   Done: `AttentionPaymentSourcesNameAColumnTheirTablesDoNotHaveTest` → `AttentionPaymentSourcesCountTheRowsWaitingTest`
   (`git mv`, so the history follows). It could not have been skipped: the old
   `test_neither_payments_table_has_the_state_column_its_attention_source_queries` asserted
   `$source->stateColumn === 'state'`, so the fix turned that file red on the first run.
3. **The counts proven to come from the column and not from the fixtures.** The teeth check is now inverted — a
   `RegressedAttentionRegistry` puts `state` back for the length of one test and measures *both* failure modes, so
   this file still holds the evidence for why the column is named: 0/0/0 on SQLite, `42S22` and a 500 page on a real
   engine.
4. **`StaffSliceSixScreensTest::test_the_hub_shows_only_the_accounts_of_the_employees_markets` green on a real
   engine** — the only test that reached consequence 1 by itself. Measured with the new characterisation alongside it:
   46 tests / 307 assertions on SQLite, 46 / 306 on MariaDB 10.11 (the one-assertion difference is the engine branch
   in the teeth check). Then the whole of `tests/Feature/SalesChannels`, `tests/Unit/SalesChannels`,
   `tests/Feature/StaffScope` and `tests/Feature/Reports` on both engines, for anything else that read these sources.
5. **The guard's exception list emptied.** `test_every_registered_sources_state_column_is_a_column_of_its_table` now
   asserts `assertSame([], $missing)`, with `assertCount(11, …)` still first so a source this suite stops building is
   reported rather than silently unchecked.

Still open, and the reason this document stays: **the production question in the section above.** The fix makes the
page work; only that query says whether anybody is owed money right now.

## Everything else that reads these two sources' state, and needs nothing

All of it is fixed by the same two words, because every reader goes through `$source->stateColumn`:

| reader | line | what it does today for these two sources |
|---|---|---|
| `AttentionCollector::query()` | `AttentionCollector.php:132` | the `whereIn` that raises on MySQL and matches nothing on SQLite |
| `AttentionCollector::itemOf()` | `AttentionCollector.php:155` | `AttentionItem->state` is `''` (the attribute is absent) |
| `AttentionActions::rowInAnAlertState()` | `AttentionActions.php:293` | review refuses `attention_row_is_no_longer_waiting` |
| `AttentionActions::rowStillWaitingForSomebody()` | `AttentionActions.php:310` | same |
| `AttentionActions::review()` audit | `AttentionActions.php:117,140` | would write `observed_state`/`operation_state_unchanged` as `''` |
| `resources/views/admin-views/sales-channels/attention.blade.php` | `:88` | `translate('attention_state_' . $item->state)` → `translate('attention_state_')` |

That last row is worth naming: with `$item->state` empty the view asks for an empty translation key, and `translate()`
writes an unknown key into `resources/lang/{locale}/new-messages.php`. It cannot fire today because the rows are never
listed, but it is one more thing the fix quietly removes. No view, action or model needs editing.

## The guard — recommended, and built

**Verdict: worth it, and it is in the reproducer rather than in a file of its own.**

`test_every_registered_sources_state_column_is_real_except_the_two_this_file_characterises` walks
`AttentionRegistry::all()` and resolves each source's `stateColumn` against the real schema, asserting the exact set of
failures rather than a count. A companion test does the same for the `since` column.

Why it is cheap and reliable here, rather than noisy:

- `AttentionRegistry::all()` **already** filters by `Schema::hasTable()`, so the question is only ever asked of a table
  that exists. There is no dormant-migration noise to suppress, which is the usual reason a schema guard like this
  rots.
- Each source resolves its own table through `(new $model())->getTable()`, so nothing has to be kept in step by hand.
- The eleven tables are all buildable from the feature's REAL migrations by traits that already exist —
  `BuildsSalesChannelSchema` (nine of them), `BuildsOdooWorld` (`odoo_posting_queue`) and
  `BuildsMyFatoorahSchema::runMyFatoorahMigrations()` (the two payments tables). No new schema trait was written and no
  shape was typed in, so the guard measures production columns.
- It asserts `assertCount(11, $sources)` first, so a twelfth source whose table this suite does not build fails the
  guard instead of being silently skipped — which is the failure mode that would otherwise make it worthless.

It fails in both directions a reader needs: a twelfth source declared with a wrong column appears in the set, and the
moment these two are corrected the set empties and the exception list has to be emptied with it. That second direction
is the reason the exception list is named explicitly instead of the test asserting "nine are fine".

What it does not catch: a source whose `stateColumn` exists but is the *wrong* existing column — `order_links` would
pass this guard whichever of `state` or `shipment_link_state` it named, and only its comment says which is right. That
class of error needs a reader, not a test, and this guard does not pretend to cover it.
