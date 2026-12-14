# Round 20, eighth pass — whole seconds, not a float (card #289)

**Written 2026-12-14 09:30 UTC. Branch `claude/r20-the-stock-census-main-went-red-on-179717513021789`, draft PR 229.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
563f43cbeb1bd56fe5133fbd371c4b38749c2eb9
```

Equal to local `HEAD`. **71 commits ahead of `origin/main`** (`47b612a9`). Working tree clean, nothing unpushed.

Commits of this pass and the one before it: `dc14aeaa` (card #288, the reader), `4534a5f0` (its record), `563f43cb`
(card #289, the arithmetic).

## What this pass did

Card #288 gave `otp_resend_time` one reader and deliberately left the arithmetic alone, with the reason measured. Card #289
is that arithmetic. Fourteen sites wrote the countdown by hand; Carbon 3.12.3 floats the difference, so five of them told a
customer to "please try again after 29.998738 seconds" and nine truncated a near-thirty-second wait to "29 seconds".

`remainingSecondsAfter()` rounds up and returns `int`; `tooSoonAfter()` keeps the `<` the fourteen compared with, so no
request changes its answer. A row with no issue time now answers nought rather than locking the customer out for good —
the one deliberate behaviour change, driven by two cases and written into the method's docblock.

## Completed, with evidence

| thing | evidence |
| --- | --- |
| the two methods, and 14 sites routed | `grep` finds 14 `->tooSoonAfter(` and 14 `->remainingSecondsAfter(` outside the owner |
| no hand-written interval arithmetic left | `grep -rn "iffInSeconds() < \$otp"` over `app/` → nothing |
| the rounding | `test_the_remaining_time_is_rounded_up_so_it_never_sends_a_customer_back_too_early` — 30, 59, 60 |
| no fraction reaches a customer | `test_the_remaining_time_a_customer_is_told_carries_no_fraction` |
| the gate did not move | `test_a_code_issued_the_whole_interval_ago_may_be_replaced` |
| the lock-out fix | `test_a_row_with_no_issue_time_does_not_lock_the_customer_out`, both null and `''` |
| the seven block-arming reads left alone | `THE_FILES_THAT_MAY_STILL_MEASURE_THE_WINDOW`, and the census fails if one stops |
| five teeth | 3, 2, 6, 7 and 1 failures; every file restored, `md5sum -c` OK |
| four gates on `563f43cb` | leak-guard, arabic-review-guard, documentation-only (`false`), language-files-unchanged |

## Test results of this pass

| net | result |
| --- | --- |
| one-time-code + auth + registration + marketing + storefront sign-in + `tests/Unit/Security` | 616 tests, 2,876 assertions, **0 failures**, 9 skipped (MySQL-only) |
| `tests/Unit/Architecture` | 567 tests, 2,372 assertions, 0 failures, 150 skipped |
| configuration endpoint + currency + storefront lists | 53 tests, 227 assertions, 0 failures |
| the two files of this card | 21 + 7 tests, 60 assertions, 0 failures |

One PHPUnit deprecation throughout, pre-existing.

## Modified files

`app/Services/Identity/OneTimeCodeResendInterval.php`;
`app/Http/Controllers/{Customer/Auth/{CustomerAuthController,ForgotPasswordController,SocialAuthController},RestAPI/v1/{OrderController,auth/CustomerAPIAuthController,auth/ForgotPasswordController},Web/WebController}.php`;
`tests/Feature/Security/OneTimeCodeResendIntervalTest.php`;
`tests/Unit/Architecture/EveryResendIntervalComesFromTheOneOwnerTest.php`; this file and `docs/gcc/EXECUTION_STATE.md`.

## CI as it stands

Dispatch run **49244038982** (head `027eb184`, started 08:25:50Z) when this was written: **20 success, 17 in progress,
23 queued, 5 skipped, 0 failure**. It has survived six pushes. A `pull_request` run exists on each new head and is cancelled
by the next push; a second dispatch would share the group with 49244038982 and wait behind it, so none was started.

## The first executable next step

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49244038982/jobs?per_page=100" --jq '[.jobs[] | .conclusion // .status] | group_by(.) | map({(.[0]): length}) | add'
```

Once it concludes, dispatch a run on the round's final head before any merge is considered:

```
gh api -X POST repos/fullstackfull/lavkoo/actions/workflows/414718399/dispatches -f ref=claude/r20-the-stock-census-main-went-red-on-179717513021789
```

## Still open, unchanged by this pass

- **#287's decision:** every installation upgraded through `14.0` stores `0` in all five throttle figures, so "a stored
  zero" is the normal state. Whether it should mean "the throttle is off" (needing an explicit switch) or be refused with
  `min:1` is the owner's call. The 46-read census and this pass both defer to it rather than taking it.
- Four of the five `*_is_required` keys have no `sa` text, so a Saudi operator sees a humanised English key.
- **#285's stale comment** in `tests/Feature/Catalog/BothProductViewsSayAProductIsNotThereTest.php` setUp — untrue since #286.
- Merging round 20 to main waits on a green run of the round's final head.

No secrets, credentials or personal data are in this file.
