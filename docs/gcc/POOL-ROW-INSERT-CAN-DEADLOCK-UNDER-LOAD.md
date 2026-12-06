# A first-time pool row insert can raise a deadlock that nothing retries

**Status: a finding, not a fix. Observed once, not reproduced in isolation, mechanism confirmed by reading.** The
recommended change is one line and is written below, deliberately not applied: the evidence does not yet justify it,
and the experiment that would is named at the end.

## What was seen

The real-engine gate on `f00452fe`, chunk `concurrency-loyalty`:

    Tests\Feature\Concurrency\CountryPoolPublishTest::test_four_processes_buying_and_dividing_in_two_markets_never_show_a_market_more_than_it_holds
    worker 0 failed: SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock
    SQL: insert into `inventory_pools` (`created_at`, `dirty_at`, `location_id`, `product_id`, `storefront_country`, …)

## Why it can happen, from the code

`PoolAllocationService::allocate()` does two things:

```php
$this->ensureRow($key);

return DB::transaction(fn (): PoolAllocation => $this->divide(...), attempts: 3);
```

`ensureRow()` is **outside** that transaction, and the reason is documented and sound: an `INSERT IGNORE` of a row
that already exists takes a shared lock on it, and holding that while the division is worked out would make every
other division queue behind it.

What the reasoning does not cover is the deadlock the insert itself can raise. `inventory_pools` carries a unique key
(`ipool_location_product_variant_unique`), and two concurrent `INSERT IGNORE`s of the SAME key are a known InnoDB
deadlock: duplicate detection takes a shared next-key lock, and two inserters can each hold what the other needs. The
division two lines below is already protected from exactly this class of error by `attempts: 3`. The insert is not.

Nothing retries it further out either. Both callers — `Publishing\DirtyPoolRun:59` and `Publishing\StockPlanner:62`
and `:89` — call `allocate()` bare, with no transaction, no attempts and no catch. So a deadlock on a pool's FIRST
allocation propagates out of the publishing run.

## What the evidence does and does not support

- **Does**: the mechanism is real, documented InnoDB behaviour, and the retry that would absorb it is absent at this
  one point while present immediately below it.
- **Does not**: that it happens in practice. It appeared **once**. Five isolated runs of the same test on MariaDB
  10.11 passed, 5/5. And the gate was **not** running alone — other work was on the machine during that chunk, and a
  four-process test against a loaded MySQL is more likely to deadlock than the same test on a quiet one. The single
  observation is therefore partly an artefact of how it was measured.

## The recommended change

```php
private function ensureRow(PoolKey $key): void
{
    if (!InventoryPool::where($key->poolColumns())->exists()) {
        DB::transaction(
            fn (): bool => DB::table('inventory_pools')->insertOrIgnore($key->poolColumns() + ['created_at' => now(), 'updated_at' => now()]),
            attempts: 3,
        );
    }
}
```

A transaction around a single statement holds its locks for the same time the implicit one does, so the docblock's
reasoning about not making every division queue is untouched. `attempts: 3` only retries a deadlock, and matches the
policy the next line already sets. A run that never deadlocks behaves identically.

## Why it is not applied

A hardening with no test that can fail is weak, and this project's standard is that an unexecuted test is not proof.
A deadlock cannot be forced deterministically without mocking the connection, which this codebase rejects for good
reason — a test that mocks the driver asserts the mock.

## The experiment that would settle it

On an otherwise **idle** machine, run `CountryPoolPublishTest` 30 times and count deadlocks; then run it 30 times
again with deliberate load (several copies of the same test in parallel, each against its own database) and count
again. If the loaded rate is non-zero and the idle rate is zero, the finding is a load-sensitive robustness defect,
the fix above is justified, and the load harness is the regression net — not a proof of the fix, but a measurement
that can show the rate falling to zero. If neither rate is non-zero, the single observation was contention between
the gate and the work beside it, and that belongs in the record rather than in the code.

It needs the machine to itself, which is why it has not been run: doing it while a gate is in flight would repeat the
error that produced the observation.
