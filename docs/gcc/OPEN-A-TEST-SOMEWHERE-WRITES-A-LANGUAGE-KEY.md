# Measured 2026-12-01: in a whole-suite run, something writes a key into `resources/lang/en/new-messages.php`

Found by running the **whole SQLite suite** locally — 23,818 tests, 913,239 assertions — which had not been done
since the month rolled over. The result was **64 errors and 1 failure**, and the two have nothing to do with each
other.

## The 64 errors were the container, and they are gone

Every one of them was `Call to undefined function bccomp()` or `bcadd()`: this container had no `bcmath` while CI's
own extension list has always had it. Installed; the three suites that carried them —
`Wallet/WalletCurrencyConsistencyTest`, `Payments/ARefundAndAReplayFinishInTheirOwnCountryTest`,
`Storefront/RefundFromOriginalPaymentTest` — are **114 tests, 550 assertions, green**. One criterion (D1-236) went
from CODED to MET on that, and the handoff now says the extension is needed.

## The 1 failure is real, and it is an ordering defect in the suite

```
Tests\Feature\Inventory\RestockThroughTheRealRoutesTest::test_the_order_edit_writer_does_not_give_back_units_a_partial_return_already_put_on_the_shelf
rendering added an untranslated key to resources/lang/en/new-messages.php
Failed asserting that two strings are identical.   ('98fbeb74c330049519399cc5e25436a3' ...)
```

**That test is the detector, not the culprit.** Run on its own it is green (1 test, 6 assertions), and
`git status` is clean afterwards. It hashes the three language files around its own rendering, so what it caught is
that **by the time the suite reached it, `resources/lang/en/new-messages.php` was not what it had been**: some
earlier test rendered a page whose `translate()` call met a key the files do not know, and `translate()` appends
such a key to that file.

Why it matters beyond a red test:

- `resources/lang` is **tracked**, and CI has a step of its own — `php scripts/ci/language-files-unchanged.php` —
  which fails a job that leaves those files changed. A key written by a test is indistinguishable from a key written
  by a feature.
- It is order-dependent, so it is invisible to every lane that runs its own directory and green on the file itself.
  This is the second defect of round 10 that hid behind *how* the suite was run (the first being a stale pin that
  skipped on SQLite and failed on both real engines).
- The same test also reported *"Test code or tested code did not remove its own error handlers"* at
  `RestockThroughTheRealRoutesTest.php:892`, which is a separate smell in the same place and may be the same cause.

## What is NOT known

**Which test writes the key.** It was not hunted down in this round, deliberately: the whole suite takes about two
hours on this box and bisecting it would have cost the rest of the round for one red test, while CI's own SQLite job
runs the same order and will name it if it reproduces there. Run 701 is the one to read.

## How to find it, for whoever picks it up

1. Read run 701's `Tests, SQLite (PHP 8.3)` job. If the same message appears, the job's own ordering is the
   reproduction and the tests before `Inventory` are the search space (PHPUnit runs `Unit` then `Feature`, each
   directory in order).
2. Narrow by halves over the directories that come before it, with
   `vendor/bin/phpunit --no-coverage <dirs> tests/Feature/Inventory/RestockThroughTheRealRoutesTest.php`: the
   detector is cheap and fails fast.
3. The culprit is a test that renders a page and does not restore the language files afterwards. The repository
   already has `tests/Support/RestoresLanguageFiles` for exactly this; the fix is almost certainly to use it rather
   than to change anything that renders.
4. A guard worth adding once it is found: a test that asserts every test which renders an admin or web page either
   uses that trait or is listed with a reason — the same shape as the registers in `tests/Unit/Ci`.

---

## The hunt, and the method error in it (2026-12-01, same day)

Two sweeps were run, each directory alone with the language files hashed before and after it: `tests/Unit` and every
`tests/Feature/*` directory. **One came back CHANGED — `tests/Feature/MyFatoorah` — and a serial re-run of that
directory was clean (249 tests, 1,196 assertions, files untouched), as was every one of its eleven files alone.**

The reason is a mistake worth recording rather than hiding: **the second sweep was started while a strict-mode run of
`tests/Feature/Address` was still running in the same worktree.** Two phpunit processes in one worktree share
`resources/lang`, so the sweep attributed to whichever directory it was running the write that the other process had
made. The repository already warns about exactly this — `scripts/ci/gate-in-chunks.sh` reads `/proc/<pid>/cwd` for
every other running phpunit and refuses if one is in the same worktree — and the handoff carries the rule. The sweep
did not go through that gate.

So the sweep's attribution is void, and its "clean" verdicts are weakened too. What survives:

- **The detector's finding stands.** The whole-suite run that produced it had the worktree to itself.
- **The strict-mode `tests/Feature/Address` run is a live suspect**, because it was the other process at the moment of
  the only CHANGED reading. It is worth re-running ALONE with the files hashed around it. (Run alone and leniently in
  the first sweep, `tests/Feature/Address` was clean, and the strict run of it that followed ended with
  `resources/lang` unchanged — so if it writes, it writes and then restores, which the hashing around a whole
  directory cannot see.)
- **The honest next step is unchanged and is now cheaper**: read CI run 701's `Tests, SQLite` job, which runs the
  whole suite in one process with nothing else beside it, and bisect from there — one phpunit per worktree, every
  time.
