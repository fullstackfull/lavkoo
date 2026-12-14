# Round 20, seventh pass — one reader for the resend interval (card #288)

**Written 2026-12-14 09:05 UTC. Branch `claude/r20-the-stock-census-main-went-red-on-179717513021789`, draft PR 229.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
dc14aeaa2f3ca39acccb543f0e8ec4e5bf0ff606
```

Equal to local `HEAD`. **69 commits ahead of `origin/main`** (`47b612a9`, round 19, PR 228, merged 2026-12-13). Working
tree clean. Nothing of this pass is unpushed.

## What this pass did

Card #288: `otp_resend_time` had **no owner** and was read 46 times across 12 files with three different fallbacks —
`?? 60` (15 reads, including the configuration endpoint the apps read), `getWebConfig(...) > 0 ? ... : 0` (12), and `?? 1`
(7, five of them the gates that refuse an early resend). The baseline SQL carries no row for it, so on a fresh install the
app counted down sixty seconds while the server allowed a fresh code after one.

`app/Services/Identity/OneTimeCodeResendInterval::seconds()` now owns the answer; `WHAT_THE_APPS_ARE_TOLD` is 60, the figure
the endpoint already published. All 34 lines routed. A stored zero stays zero (deferring to #287's open decision), a stored
negative is floored, an absent or empty row answers the published figure.

Commit: `dc14aeaa` — 16 files, +578/−35.

## Completed, with evidence

| thing | evidence |
| --- | --- |
| the owner, and 34 reads routed to it | `grep -rc "getWebConfig(name: 'otp_resend_time')" app/ Modules/` → only the owner's own line |
| 12 imports, one per file, none duplicated | counted after the routing script, before the commit |
| the driving test | `tests/Feature/Security/OneTimeCodeResendIntervalTest.php` — 13 tests / 15 assertions |
| the census guard | `tests/Unit/Architecture/EveryResendIntervalComesFromTheOneOwnerTest.php` — 5 tests / 22 assertions |
| the HTTP driver | `CustomerPasswordResetWebTest::test_a_resend_inside_the_interval_sends_no_second_code` |
| seven teeth | each broke the fix and went red; every file restored, `md5sum -c` OK |
| four gates on `dc14aeaa` | leak-guard, arabic-review-guard, documentation-only (`false`), language-files-unchanged — all green |

## Test results of this pass

| net | result |
| --- | --- |
| one-time-code family + `tests/Unit/Security` | 210 tests, 967 assertions, **0 failures** |
| `tests/Unit/Architecture` | 565 tests, 2,368 assertions, 0 failures, 150 skipped |
| customer auth + registration + marketing + storefront sign-in | 290 tests, 1,652 assertions, 0 failures, 9 skipped |
| configuration endpoint + digital files | 161 tests, 465 assertions, 0 failures |
| the three files of this card together | 42 tests, 206 assertions, 0 failures |

One PHPUnit deprecation throughout, pre-existing.

## Modified files

`app/Services/Identity/OneTimeCodeResendInterval.php` (new);
`app/Http/Controllers/{RestAPI/v1/{ConfigController,OrderController},RestAPI/v1/auth/{CustomerAPIAuthController,EmailVerificationController,ForgotPasswordController,PhoneVerificationController},Customer/Auth/{CustomerAuthController,ForgotPasswordController,RegisterController,SocialAuthController},Web/WebController}.php`;
`app/Traits/CustomerTrait.php`; `tests/Feature/Security/{OneTimeCodeResendIntervalTest,CustomerPasswordResetWebTest}.php`;
`tests/Unit/Architecture/EveryResendIntervalComesFromTheOneOwnerTest.php`; this file and `docs/gcc/EXECUTION_STATE.md`.

## CI as it stands

Dispatch run **49244038982** (head `027eb184`, started 08:25:50Z) was still running when this was written:
**13 success, 19 in progress, 28 queued, 5 skipped, 0 failure**. It has now survived four pushes, which confirms the
mechanism measured in the sixth pass: `ci.yml:23-27` keys `concurrency` on `ci-${{ github.ref }}`, and a `pull_request`
run's ref is `refs/pull/229/merge` while a `workflow_dispatch` run's is `refs/heads/<branch>` — two different groups, so a
push cancels only the pull-request runs. A second dispatch on the branch would share the group with 49244038982 and wait
behind it, so none was started.

Pull-request run **49249141803** exists on `dc14aeaa`, queued; the next push will cancel it, as designed.

## The first executable next step

Read the dispatch run's conclusion and act on it:

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49244038982/jobs?per_page=100" --jq '[.jobs[] | .conclusion // .status] | group_by(.) | map({(.[0]): length}) | add'
```

Then **card #289**, which this pass measured and deliberately left:

> The remaining-time message a customer reads is a float. Carbon 3.12.3 signs and floats `diffInSeconds()` (measured:
> `30.001262`), so `$interval - $elapsed` is `29.998738`, and five sites concatenate it straight into a sentence —
> `CustomerAPIAuthController:247,332`, `CustomerAuthController:111`, `SocialAuthController:186,332` — which tells a customer
> "please try again after 29.998738 seconds". `CarbonInterval::seconds(29.998738)->cascade()->forHumans()` prints
> "29 seconds" where the true remainder is thirty, which is the nine other sites. Fourteen sites in all write the same
> arithmetic by hand and belong behind one method; seven more reuse the same figure for the block-arming window and must NOT
> be renamed into a resend question.

## Still open, unchanged by this pass

- **#287's decision, now more urgent:** every installation upgraded through `14.0` stores `0` in all five throttle figures,
  so "a stored zero" is the normal state, not an edge. Whether it should mean "the throttle is off" (needing an explicit
  switch) or be refused with `min:1` is the owner's call.
- Four of the five `*_is_required` keys have no `sa` text, so a Saudi operator sees a humanised English key.
- **#285's stale comment** in `tests/Feature/Catalog/BothProductViewsSayAProductIsNotThereTest.php` setUp still says the page
  answers with a TypeError where `pagination_limit` is absent — untrue since #286.
- Merging round 20 to main waits on a green run of the round's final head.

No secrets, credentials or personal data are in this file.
