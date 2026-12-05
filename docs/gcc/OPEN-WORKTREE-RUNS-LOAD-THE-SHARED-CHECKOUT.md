# OPEN: a test run in a round-10 worktree loads `app/` from the MAIN checkout, not from the worktree

Measured 2026-12-01 on `gcc/r10-id` in `/home/user/wt/id`. Nothing in `app/` was changed to find this and nothing
is proposed here; it is a fact about the harness that decides whether any of this round's measurements mean what
they say.

## The measurement

`vendor/` in each round-10 worktree is a SYMLINK to the main checkout's `vendor/`. Composer's autoloader computes
its base directory from `__DIR__` inside `vendor/composer/`, and PHP resolves that through the symlink, so the base
directory is the MAIN checkout and not the worktree:

```
$ cd /home/user/wt/id
$ php -r 'require "vendor/autoload.php";
          echo (new ReflectionClass("App\\Services\\Tax\\IncludedTax"))->getFileName(), "\n";'
/home/user/lavkoo/app/Services/Tax/IncludedTax.php
```

Driven rather than inferred. `App\Services\Tax\IncludedTax::withinGross` was changed in the WORKTREE from
`($gross * $percent) / (100 + $percent)` to `($gross * $percent) / 100` -- the net-tax formula, 20 per cent too big
at a Saudi rate, the one mutation `IncludedTaxRecordedOnTheOrderTest` exists to catch. With the worktree file
mutated, `tests/Feature/Checkout/IncludedTaxRecordedOnTheOrderTest.php` was still 8 tests / 28 assertions GREEN, and
`IncludedTax` loaded from the worktree copy answered 16.666... for a gross of 100 at 20 per cent, because the class
PHP had loaded was the main checkout's. The mutation was reverted immediately (`git checkout` of that one path) and
the worktree is clean.

`tests/` behaves the same way for anything resolved through the `Tests\` namespace; a file named on the phpunit
command line is read from the worktree, so a suite can be the worktree's while every class it exercises is the main
checkout's.

## Why it matters, and why it did not spoil this lane's figures

1. **Mutation testing in a worktree is not possible and silently reports zero teeth.** A lane that edits `app/`
   under `/home/user/wt/<x>`, runs the suite, sees it green and concludes "no teeth" would be measuring nothing.
   Anybody doing it the other way -- editing `/home/user/lavkoo/app` -- changes the code under every OTHER lane's
   concurrent run, so mutation testing is either void or unsafe while the worktrees share one `vendor/`.
2. **A lane whose branch carries different application code than the main checkout measures the main checkout.**
   This lane's figures are safe only because it checked: `git diff HEAD <main checkout HEAD> -- app/ config/
   database/ routes/ Modules/` is EMPTY, and `/home/user/lavkoo` is at the same commit `8d582d8f` with a clean
   working tree. Every run cited on `gcc/r10-id` therefore exercised the code of that commit, which is the code the
   branch holds. A lane that lands application code on its own branch and then runs its suite in its worktree would
   be proving the code it did NOT write.
3. It is also why no teeth figure appears in any criterion this lane raised. Each raised line cites a run and names
   the cases that are the criterion; none claims a mutation count it could not take.

## What would close it

A real `vendor/` per worktree (or a `composer dump-autoload` whose base directory is the worktree), after which the
check in point 2 is unnecessary. Until then any lane citing a run from a worktree should state that its branch
carries no application-code difference from the main checkout, and no lane should report mutation coverage measured
in a worktree.

## Second, smaller finding in the same container: no bcmath

`php -m` lists no `bcmath` and there is no `bcmath.so` under `/usr/lib/php/20230831`. The consequence is recorded on
axis D criterion D1-236: `tests/Feature/Storefront/RefundFromOriginalPaymentTest.php` is 27 tests with 2 ERRORS on
both SQLite and MariaDB 10.11.14, `Error: Call to undefined function bcadd()` at lines 152 and 168, and those two
cases are exactly the two the criterion names (a three-decimal currency's refunds adding up to what was paid, and an
order split any number of ways). The other 25 are green on both engines. The test is not at fault and was not
touched. Installing `php8.3-bcmath` on the runner would make that criterion one run from MET; doing it mid-round
changes the shared container for every lane, so it is left to the owner or to the CI track.
