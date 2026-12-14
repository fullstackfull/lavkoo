# Handoff — the run that proved rows, the merge nobody noticed, and the next command

Written 2026-12-14, succeeding `2026-12-14-0220-round-20-three-operator-figures-that-reached-nothing-and-the-next-command.md`,
which is kept as the record of its own moment. Every push on this branch was read back from GitHub before it was called
done, and none used `--force`, a reset or a history rewrite.

## 1. The last pushed commit, confirmed from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

**`fc72e9915070109fd5e0e39ba524cef6696d0154`**, read back after the push and equal to the local `HEAD`. The commits of this stretch, each pushed and
each read back the same way:

| sha | files, +/− | what it was |
|---|---|---|
| `19c85cb8` | 1, +21 | the net figures, the four gates and the branch's first green run |
| `094d333a` | 15, +202 −44 | cite the branch's first green run, and watch for the opposite rot |
| `fc72e991` | 3, +100 −7 | the round-20 record, and the two documents that had not noticed a merge |

**45 commits ahead of `origin/main`.** Draft pull request **229** (base `main`), subscribed for its events.

## 2. `main` is not where the two first-read documents said it was

`main` is **`47b612a9`**: pull request 228 took round 19 into it at 09:31:55Z on 2026-12-13. `docs/gcc/README.md` and
STATUS.md's "What is true today" both went on saying five rounds and `93551da3` for a day, and
`TheHubAndStatusDescribeTodayTest` -- added in round 19 for exactly this staleness -- was green throughout, because it
checks the figures, the newest ROUND and two refused sentences, and a merge moves none of the three. Both documents are
corrected in this stretch; the guard's gap is **card #282** and is not patched here.

**`main`'s own run on that head is red.** [49093163088](https://github.com/fullstackfull/lavkoo/actions/runs/49093163088),
seven required jobs, every one of them the single assertion
`NoSecondStockEngineTest::test_only_two_services_of_the_chain_name_the_stock_figure_at_all`. The fix is on THIS branch
(the hundred and forty-fourth pass) and `main` stays red until this branch merges. Anybody reading `main`'s CI should
know that before concluding anything about it.

## 3. What this stretch added

See `docs/gcc/EXECUTION_STATE.md`, section **"Round 20, first pass"**, which carries the figures job by job. In short:
run [49193607120](https://github.com/fullstackfull/lavkoo/actions/runs/49193607120) (the branch's first completed green
run, 60 of 65 jobs success) was mapped class by class into `docs/gcc/tests-to-ci-jobs.json`; `axis-i`:208 was flipped
CODED -> MET on two concurrency jobs read from their logs; 26 stale "no CI run has read this head" claims were rewritten
into their past tense and the rule is now held by
`tests/Unit/Ci/NoCriterionLeavesAStaleNoRunClaimStandingTest.php`; and I1-09's `none` row was narrowed to the SMS and
WhatsApp half that is genuinely untested, with the card registered in the contradiction guard by card and not by line.

**1,583 MET, 114 CODED, 78 MISSING of 1,775** criteria across 359 requirements -- in code 1,697 of 1,775 (96%), proven
1,583 of 1,775 (89%).

## 4. What is NOT done

- **Card #280**, the next executable one: `PaymentRoutingController` is in no staff-country registry and no census, so a
  restricted employee may write a rule that hides another market's payment gateways. The shape is settled (see §6).
- **Card #282**, the guard that cannot see a merge.
- The three ratchets `axis-k`:204 waits on are still open; the row stays CODED and the run does not change that.
- **Nothing is deployed.** The pilot server runs `698aa1e` of 2026-11-06 and **G0 is open**. No production access, no
  migration on production, no real payment, no credential rotation, no merge into `main` beyond the standing
  pre-approval.

## 5. Last test results

| what | result |
|---|---|
| `tests/Unit/Ci` | 420 tests, 77,204 assertions, 0 failures (1 PHPUnit deprecation, pre-existing) |
| the net's ten directories | 9,329 tests, 128,505 assertions, 348 skipped, 0 failures, 37m 04s, exit 0 |
| `leak-guard --base=origin/main` | EXIT 0, "nothing that looks like a secret or personal data was added" |
| `arabic-review-guard --base=origin/main` | EXIT 0, "every Arabic line this change adds is on the reader's list" |
| `documentation-only-change --base=origin/main` | prints `false` |
| `language-files-unchanged` | EXIT 0, "the run left resources/lang exactly as it was", run with the tree free of a live phpunit |

## 6. The first executable next step

Card #280, in one sitting. `app/Http/Controllers/Admin/Marketplace/PaymentRoutingController.php` has four actions
(`index`, `store`, `update`, `destroy`) and is named by neither `StaffMarketplaceRoutes` nor any census, so
`ScopeMarketplaceToStaffCountries` never runs on it. A `payment_routing_rules` row carries its own `storefront` column
(nullable, and only where the column's migration has run), which is which SHOP the rule governs.

The rule language of `StaffMarketplaceRoutes` resolves a part to PRODUCT ids or SELLER ids; a market-bound subject is
the third kind, and `StaffCountryScope::allows(string $country)` is the primitive it asks. The precedent for every
decision is already written: `commission_rule.posted` refuses a rule that governs every market rather than guessing at
it, and `ThemeManagementController::refuseAnotherMarket()` is how the refusal is said inline.

```
php artisan test tests/Feature/Security tests/Unit/Architecture
```

is the net for it. Register the controller, give `index` a list-shaped rule, judge `store` by the posted `storefront`
and refuse when it names none, judge `update` and `destroy` by the row's own `storefront` and refuse likewise, narrow
the list, then decide and WRITE DOWN whether `ExchangeRateController` is out of the regime and whether the address
catalogue is an owner decision. Mutate each guard once, restoring the file byte-identical, before calling it driven.
