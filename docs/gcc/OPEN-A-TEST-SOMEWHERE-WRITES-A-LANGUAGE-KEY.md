# RESOLVED 2026-12-01: an artifact of two runs sharing one worktree, not a defect in the suite

**Verdict first, because the investigation below is long and its conclusion is short.** CI run 701's
`Tests, SQLite (PHP 8.3)` job -- the whole suite, one process, nothing else on the machine, on the round-10
integration head -- is **GREEN: 24,012 tests, 913,767 assertions, 409 skipped, no failures and no errors**. The
detector did not fire. Neither did it fire in any of the local reproductions (7,033 tests with the detector last;
`tests/Feature/Inventory` whole; `StrictModeTest` + `CiDatabaseTest` + `Inventory`; `tests/Feature/Address` alone
under strict mode).

What the original red run had that none of those had: **three other sessions running phpunit while it ran, and one
of them in the same checkout**. `resources/lang` is per-worktree, not per-process, so a write by a neighbour lands
in the files this run was hashing. That is the same root cause as the method error recorded further down, which was
mine, and it is the second time in one round that concurrency in one tree produced a finding that was not there.

**Nothing in `app/` or in any test needed a change.** What the episode is worth keeping for is the rule, which is now
in the handoff: one phpunit per worktree, checked with `pgrep -af phpunit` before starting one. The detector itself
is worth keeping exactly as it is -- it reported a real difference in the files it was given.

---

## The original measurement (kept for the record)

In a whole-suite run, something appeared to write a key into `resources/lang/en/new-messages.php`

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

---

## The suspect is cleared, and the hypothesis is sharper (2026-12-01, later)

`tests/Feature/Address` under `DB_STRICT_TESTS=1`, re-run **alone** with nothing else in the worktree:
**1,270 tests, 5,799 assertions, green, and it leaves the language files exactly as it found them.** So the only
CHANGED reading of the sweep is fully explained by the two processes sharing the worktree, and nothing about that
directory is suspect.

Reading `tests/Support/RestoresLanguageFiles` and `Tests\TestCase` changes what the detector's failure can mean:

- `Tests\TestCase` **remembers and restores the language files around EVERY test that boots the application**, before
  it as well as after it, and the copy is taken **once per process**.
- So an earlier test's write cannot still be on disk when a later test starts: the restore before that later test puts
  the process's original copy back.
- Therefore, when `RestockThroughTheRealRoutesTest` reports that *"rendering added an untranslated key"*, the key was
  written **during its own test** — by its own rendering — and the question is not "who wrote it" but **what earlier
  state made its own rendering meet a key that `translate()` does not know**. A setting, a cached translation table, a
  locale or a template branch left by an earlier test in the same process is the shape of the answer.

That is why both sweeps came back clean: hashing the files **around a whole directory** cannot see a write that the
per-test restore undoes, and the per-directory runs never put the detector downstream of the state that provokes it.

**The method that can find it** (one phpunit per worktree, every time): run each candidate directory and the detector
**in the same process**, with the detector last —

```bash
vendor/bin/phpunit --no-coverage <dir> tests/Feature/Inventory/RestockThroughTheRealRoutesTest.php
```

— and bisect over the directories that come before `Inventory` in the suite's own order. Read run 701's
`Tests, SQLite` job first: it runs the whole suite in one process with nothing beside it, so if the failure is there
its ordering is the reproduction, and if it is NOT there, the local run's ordering is the only reproduction and the
bisect starts from `tests/Unit` plus `tests/Feature/A*`.
