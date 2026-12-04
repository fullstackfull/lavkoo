# The channel rate limiter did not hold the limit it said it held

**What this is.** A defect found by reading, not by a failing test — because there was no test. `ChannelRateLimiter` is the only
rate guard in the sales-channels module, `ChannelHttp` calls it before every single send, and nothing anywhere named the class.
Two of its three behaviours were wrong. Re-run the measurement rather than believe it:

```
php docs/gcc/audits/2026-12-04-the-channel-rate-limiter-did-not-hold/measure.php
```

Both numbers in each table come out of **one run**, against the shipped class and against the algorithm it replaced, so the
"before" figure does not have to be taken on trust: the script carries the old algorithm as `FixedWindowAsItWas`, copied out of
history and called by nothing else.

## The measurement, 2026-12-04

| a limit of 3 calls per second, spent either side of one boundary | calls that got out |
|---|---|
| the fixed window, as it was | **6 in 0.261s** |
| the window it has now | **3** |

| a store that cannot count (`CACHE_DRIVER=null`), limit 1 per hour | admitted | written down |
|---|---|---|
| the fixed window, as it was | **10 of 10** | **0** |
| the window it has now | 10 of 10 | **10** |

## Hole 1 — a fixed window is two budgets, not one

A fixed window counts per calendar interval. So a caller may spend the whole of window N at its last instant and the whole of
window N+1 at its first: `2 x max` calls separated by nothing. That is not a subtle overshoot of a generous quota. The numbers
that matter are in `config/sales_channels.php`:

| operation | published quota | what a fixed window permitted |
|---|---|---|
| `amazon.orders_search` | 18 per **hour** | 36 in a quarter of a second |
| `amazon.default` | 2 per second | 4 per second |
| `trendyol.claims_approve` | 5 per minute | 10 in an instant |

Amazon's SP-API quotas are enforced per account, and a repeated violation is not a thing to risk an SP-API account on. The
class's own first line said it "keeps this host inside a channel's published rate limit instead of finding it out from a 429";
for `amazon.orders_search` it could emit twice an hourly quota inside one second.

**The fix is the standard sliding-window counter**: the calls of the window before this one still weigh on it, by how much of a
window ago they were, which costs one more cache read and one key. Two things were needed, and only one of them is obvious —
the window key's lifetime had to grow from `perSeconds + 1` to `2 x perSeconds + 1`, because the NEXT window is what has to
read it, and a key that dies a second into its successor is a carry-over that is always zero. The test proves both halves
separately: shortening the lifetime again reddens the decay rows and **not** the boundary row, since at exactly the boundary a
`perSeconds + 1` key is still alive by one second.

Because the call is counted **before** the estimate is compared, the boundary is exact rather than approximate: a weighted
count normally lets one call too many through at a boundary instant, and here the caller is already in its own count.

## The defect had already failed CI once, under a name nobody connected to it

Before any of this was looked at, the burst had **already produced a red job**, and it had been sitting there looking like an engine problem.

Run **735** (`47303752696`, commit `7a7a03a4`, branch `gcc/r13-delete-the-unrouted-paystack-copy`), job **"Strict-mode tests, MariaDB 11.4.2"** (`144946411320`):

```
Tests: 9697, Assertions: 805009, Failures: 1, PHPUnit Deprecations: 8, Skipped: 155.

1) Tests\Feature\SalesChannels\ChannelHttpTest::test_our_own_limiter_makes_a_short_wait_and_hands_back_a_long_one
Failed asserting that exception of type "App\Services\SalesChannels\Exceptions\ChannelRateLimitedException" is thrown.
```

One failure in 9697 tests, and it is this class. That test sets a limit of **one call per 3600 seconds** and asserts the second call is handed
back to the queue. What the log pins down:

| What the log says | Line |
|---|---|
| the progress block carrying the `F` was printed at **10:00:23** | `657` |
| the block before it was printed at **09:59:18** | `656` |
| so the failing test ran inside a **65-second interval containing 10:00:00** | — |

For `perSeconds` of 3600 the window key is `intdiv(now, 3600)` — the clock hour — so 10:00:00 is *the only instant in that interval at which
anything about this test changes*. The first `acquire()` fell in the 09:00 window, the second in the 10:00 one, `Cache::increment` started the
new window's count again at one, `1 <= 1` held, and nothing was thrown. The assertion was correct and the code was wrong.

**It is not the database engine, whatever the job is called.** `ChannelRateLimiter` reads no database — no `DB::`, no model, no `Schema::` —
and the other 56 jobs of that same commit passed. A MariaDB job name on a failure in a class that never touches MariaDB is the job that
happened to be running at 10:00:00.

**It is not a flake either,** and the distinction matters, because a flake is a reason to re-run and this was a reason to read. A test whose
failure depends on wall-clock time *looks* exactly like a flake — it passes on every re-run that does not straddle an hour — and the standing
rule that "flake isn't a root cause" is what stopped it being re-run and forgotten. The sliding window makes it deterministic in both
directions: the carried 1.0 plus this call is 2, which is over a budget of 1, at every instant including that one.

The case is now pinned as a test of its own — `test_the_hour_boundary_that_failed_in_ci_still_refuses_the_second_call`, one call at 10:59:59
and the next at 11:00:00, refused for 3600 seconds — which fails with the carry-over removed and passes with it.

## Hole 2 — a cache that could not count said nothing

`catch (\Throwable) { return; }`, with no line written. Failing open is the right choice and was deliberate — a cache outage
must not stop every channel sync on the host — but it was **invisible**, and there was a second way into it that the catch
never saw: `Cache::increment()` returns `false` on the null store, `(int) false` is a count of zero, and zero is under every
limit. `CACHE_DRIVER=null` is a configuration, not a fault, and on it **every channel rate limit on this host was off**, with
nothing thrown and nothing logged.

Both paths now write one `warning` per uncounted call, naming the bucket (an account id and an operation name — no secret).
Per call and not once per process on purpose: during an outage the **rate** of those lines is the measurement an operator
needs. The call still goes through; only the silence is gone.

**For the owner, in the decision register:** whether failing open is right at all is a commercial question — an Amazon
account's standing against a channel sync outage — and it is not settled here. This audit only stops it happening unseen.

## What an operator will see differently

The refusal's `retryAfterSeconds` has two consumers, and both put it straight into a datetime column:
`ChannelOrderDispatcher::waitFor()` sets `channel_order_dispatches.next_attempt_at` (decrementing `attempts`, so a refusal is
not charged as a failed try) and `SyncStateStore::backOff()` sets `backoff_until`. Neither caps it, so nothing chokes -- but
the ceiling has moved: the old answer was never more than `per_seconds`, and a window spent OVER its budget can now be told to
wait up to roughly twice that. On `amazon.orders_search` that is a dispatch blocked for up to two hours rather than one. That
is the correct answer when the host really did overspend an hourly quota, and it is the honest one; it is written down here
because a queue row sitting two hours out would otherwise look like a fault.

What has NOT moved is how long a call may block a worker: the sleep still happens only when the wait is within
`sales_channels.http.max_wait_seconds` (3 by default), and anything longer is handed back to the queue exactly as before.

## A regression this nearly introduced, and what caught it

`acquire()` counts the call before it checks it, so a **refused** call also spent budget. With the old fixed wait that was
invisible: the answer was always "the end of the window", however many refusals had piled up. With a wait **computed** from the
count, a queue that retries a refusal charges the limit again on every retry, the count climbs with nothing leaving the host,
and each retry is told a longer wait than the last. A limiter that answers a longer wait each time you ask is worse than the
burst being closed.

So a call handed back to its queue now returns its slot, while a call that **sleeps** keeps it, because it then sends. What
found this was not inspection: it was an expected figure in the test being wrong (30 where 15 was written), and chasing the
arithmetic rather than amending the expectation. Two of the test's own numbers were wrong before the code's were.

## What was tested, and what it cost

`tests/Unit/SalesChannels/ChannelRateLimiterHoldsTheLineTest.php` — 9 tests, 30 assertions, 1.3s. Every window is driven by the
clock (`Carbon::setTestNow`) rather than by sleeping, which is possible because the class now reads `now()` instead of `time()`:
a behaviour-identical change in production, and the reason the edge of a window could not be tested before.

**Teeth, measured by breaking the code six ways:**

| the code changed back to | tests that redden |
|---|---|
| the window stops sliding | 3 |
| the window key dies with its own window | 1 (the decay rows only) |
| a store that cannot count read as a count of zero | 2 |
| the uncounted call no longer written down | 3 |
| a refused call keeps the slot it never used | 2 |
| the wait is the end of the window again | 3 |

The 137 existing tests of `ChannelHttpTest`, `SalesChannelsCommandsTest`, `AdminSalesChannelsOperationsTest` and
`TrendyolConnectorTest` — the four files that drive the limiter through `ChannelHttp` — pass unchanged.

## The same question asked of every money and security path

This defect was found by noticing that **no test named the class**. That is a cheap question, so it was asked of every class
whose name or path names money, or names security, and the answer is the reassuring one — the limiter was the exception rather
than an example:

```
php docs/gcc/audits/2026-12-04-the-channel-rate-limiter-did-not-hold/every-money-path.php
```

| classes under `app/Services` or `app/Http/Middleware` | money or finance | auth or security |
|---|---|---|
| examined | 152 | 85 |
| named by a test directly | 127 | 53 |
| reached through a caller | 20 | 28 |
| reached through a caller's caller | 3 | 2 |
| reached by a test that runs a command or calls a route | 1 | 1 |
| **reached by no test, by any of those routes** | **1** | **1** |

And neither survivor is reached by the application either:

- **`RefundRequestService`** (8 lines) — `class RefundRequestService {}`, an **empty** class that nothing in the application,
  the configuration, the routes or the views names. Dead, from the upstream vendor's tree, and left where it is deliberately:
  removing an upstream file to delete a class that cannot run anything buys nothing and costs merge friction when that tree
  moves.
- **`AuthorizationToolMiddleware`** (24 lines) — registered **nowhere**: not in the kernel, not in `bootstrap/app.php`, not on
  a route, not in config, and `git log -S` finds it never was. It sets `Authorization` from the `X-Access-Token` header
  **unconditionally**, so a request that does not send that header has its `Authorization` header overwritten with nothing.
  Dead today and harmless today; a hole the moment anybody aliases it onto a group. **It is a finding of its own and is not
  touched here** — this commit is the limiter's.

**What this measurement is not.** "No test names the class" is a lead, not a verdict, and the script answered **25** before it
was right, through three holes of its own, each found by checking a survivor by hand rather than by trusting the list:

1. **Naming is not reaching.** `GatewayReturnVerification` is driven thoroughly through its callers and named by no test.
2. **`config/` was not read**, so `PaymentFeeContributor` — registered there as a `::class` string — read as wired to nothing.
3. **A test reaches a class without naming anything at all.** `Artisan::call('fulfillment:compatibility')` and
   `$this->get(route(...))` name neither the command, the controller, nor what they hold; that hole alone accounted for
   `PaymentStatesSection`, `SanitizationPlan`, `SanitizationPlanner` and `PlatformExportThrottle`, every one of them covered.

The script now follows all three, which is why it is here to re-run rather than a number to quote. A grep count is not a census
until it has been asked what encloses each hit.

## What was not done

No call was made to any channel. No credential was read and none is needed: every measurement here is against the limiter and
a local cache. The module's master switches ship off and are untouched, `main` is untouched, and nothing was merged or
deployed.
