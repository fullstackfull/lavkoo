# Protecting `main`: the exact rule, for a person to apply

Register item DR-4 and requirement M1-16 of the master tracker. **Nothing here is applied.** Branch protection, rulesets and repository settings are not something the autonomous sessions may change (charter section 4); this file is the exact rule so that the owner, or an administrator the owner names, can apply it in a few minutes and so that the result can be checked. The reading side IS possible and was done: **measured 2026-12-18**, `repos/{owner}/{repo}/rules/branches/main` answers 0 rules and `repos/{owner}/{repo}/branches/main` answers `protected: false` with `required_status_checks.enforcement_level: off`, in `lavkoo`, `lavkooapp` and `lavkooappseller` alike -- so `main` has no ruleset and no classic protection in any of the three, and the rule below is unapplied rather than unknown. This passage used to say the reading was not possible from the session's network because "the proxy refuses the settings endpoints"; that was wrong twice over. The proxy allows `api.github.com`. The single endpoint that refuses is `branches/main/protection` (403 `Resource not accessible by integration` -- GitHub's own answer, carrying GitHub's `documentation_url`, not a proxy error), and it refuses because it returns the detail OF a protection rule and needs admin to do it, while `branches/main` reports whether there is one at all and needs no admin. Applying the rule is still an administrator's act, so read those two endpoints again to check the result rather than trusting this paragraph.

## Before the rule is switched on

1. **`main` must be green first.** A required check that is already red blocks every pull request. **This is now met:** run [`49930026615`](https://github.com/fullstackfull/lavkoo/actions/runs/49930026615) on `1684e835`, the current `main`, finished on 2026-12-17 with 65 jobs, 60 success and 5 skipped, no failure. (The earlier reading here was that `main` was red on `Tests\Feature\SalesChannels\TorodShipmentDiscoveryTest`, whose order was stamped at a fixed instant; that one-line repair landed long ago.)
2. **Decide what the required check costs.** The one check below waits for every job of the workflow, the sales-channel ones included, and those are the long ones: 52 to 108 minutes on the slowest engine against a 110-minute ceiling. That is the cost of a merge gate that means "everything passed". If the owner does not want to wait for them, they come out of the `needs:` list of the `every-gate-passed` job in the same change -- which is then the one visible place that decision lives, instead of a list of names a reader has to compare with a workflow.

## The rule for `main` (repository ruleset, target branch `main`)

| Setting | Value |
|---|---|
| Require a pull request before merging | on, **1** approving review |
| Dismiss stale approvals when new commits are pushed | on |
| Require review from Code Owners | on (reads `.github/CODEOWNERS`, in the tree since `faa06167`; the file does nothing until this setting is on) |
| Require approval of the most recent push | on (the pusher cannot approve their own last push) |
| Require conversation resolution before merging | on |
| Require status checks to pass | on, with the checks below |
| Require branches to be up to date before merging | on |
| Block force pushes | on |
| Restrict deletions | on |
| Require linear history | off (the repository merges with merge commits; the integration branches rely on it) |
| Bypass | nobody; if an administrator must be able to bypass, that is a conscious choice written down here |

## Required status checks (the names GitHub shows)

Three names, from the jobs of `.github/workflows/ci.yml` on `main`:

- `Every test and gate passed or was skipped`
- `No secret or personal data added`
- `Every Arabic line added is on the reader's list`

The first is the whole workflow. It is a job that needs every other job but the two overlay ones, runs `if: always()`, and is red unless each of them ended `success` or `skipped`. The other two are the secret scan and the Arabic reader's list, required by name as well because they are the gates a reader of the merge box should see without opening the run, and because both jobs carry no `if:`, so they report on every change -- which is the property a required check needs.

**A required check must come from a job that always reports**, and that rule is the whole reason this list is three names and not thirteen. Two ways it was broken here, both measured:

- **A rename.** A required check names a job's DISPLAY name, so `Tests, SQLite (PHP 8.2)` stopped existing the day that job gained its `shard` axis (the names end `, storefront-security-channels` or `, the-rest` now) and `Strict-mode tests, MariaDB 11.4.2` the day that one gained `group`. Both were still in this list two months later, and a required check that nothing reports stays pending for ever.
- **A skipped matrix.** On the check-runs endpoint of `1684e835`, `alter-time-measurement` was skipped by its `if:` and GitHub reported ONE check run named `The storefront-flag ALTER on ${{ matrix.engine }} (measurement, migrates nothing)` -- the template, placeholder unfilled. The jobs behind the old list's `Fulfillment + security tests, …`, `Address tests, …` and `Strict-mode tests, …` names all carry the documentation-only `if:`, so on a documentation-only change not one of those names exists. Required by name, they would have blocked exactly the cheap pull requests the path filter was added for.

Applied as it stood, in other words, the old list would have made `main` unmergeable, in two independent ways. `tests/Unit/Ci/EveryRequiredCheckNamesAJobTheWorkflowProducesTest` is what stops that happening again: it expands every job's name over its matrix and fails when a name required here is one the workflow cannot produce, or comes from a job that can be skipped.

**Never required: `Deployment overlay (artifact, deploys nothing)`.** It compares a head with the server baseline and is red by design for every branch that is not the baseline hotfix line (it lists the files an overlay never deploys, such as `robots.txt` and `firebase-messaging-sw.js`, which already differ between the baseline and `main`). It decides how a release is packaged, not whether a change is correct. `What this change asks of a deployment` reads its artifact and is left out for the same reason.

## Applying it

In the repository: Settings, Rules, Rulesets, New ruleset, New branch ruleset, target `main`, then the table above. The same as a ruleset body (the `integration_id` of the checks is left out so that any app that reports the name counts):

```json
{
  "name": "protect main",
  "target": "branch",
  "enforcement": "active",
  "conditions": { "ref_name": { "include": ["refs/heads/main"], "exclude": [] } },
  "rules": [
    { "type": "deletion" },
    { "type": "non_fast_forward" },
    { "type": "pull_request", "parameters": {
        "required_approving_review_count": 1,
        "dismiss_stale_reviews_on_push": true,
        "require_code_owner_review": true,
        "require_last_push_approval": true,
        "required_review_thread_resolution": true } },
    { "type": "required_status_checks", "parameters": {
        "strict_required_status_checks_policy": true,
        "required_status_checks": [
          { "context": "Every test and gate passed or was skipped" },
          { "context": "No secret or personal data added" },
          { "context": "Every Arabic line added is on the reader's list" } ] } }
  ],
  "bypass_actors": []
}
```

Repeat for the customer app (`lavkooapp`) and the seller app (`lavkooappseller`): their `main` has no workflow today, so the rule there is pull request, one review and no force push, with no required checks until a workflow exists (M1-16, step 5 of "what remains").

## How to check it afterwards

1. `GET /repos/fullstackfull/lavkoo/rules/branches/main` lists the active rules; the four rule types above must be there.
2. Open a draft pull request from a branch with a failing test: it cannot be merged.
3. Push directly to `main` from a clone: it is refused. Do not try this with a branch that has anything to lose.
4. The next time a job is renamed, the list above and the ruleset change together. `EveryRequiredCheckNamesAJobTheWorkflowProducesTest` fails the build if they do not.

## What stays open

- DR-3 and DR-5 (a private repository costs runner minutes). The path filter for documentation-only changes is built (`scripts/ci/documentation-only-change.php`, `d7d7cfb8`) and `sales channels A-M` is now two jobs cut at `Ad`, so M1-16 step 3 is done in the workflow; what is still open is the owner's answer on the minutes.
- Whether an administrator may bypass the rule.
- Auto-merge and merge queues, which are not turned on and not recommended before the rule has held for some time.
