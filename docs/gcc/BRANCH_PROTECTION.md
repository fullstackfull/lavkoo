# Protecting `main`: the exact rule, for a person to apply

**Not to be applied for now.** On 2026-12-24 the owner decided that no branch is protected and no setting of a repository is changed ([his decision 11](DECISIONS.md)), and that this replaces every earlier approval, the one of 2026-12-19 below included. This page is kept for the day he asks for it, and the risk stays open in [DEFERRED_RISKS.md](DEFERRED_RISKS.md) (DR-4).

Register item DR-4 and requirement M1-16 of the master tracker. The owner approved this rule on 2026-12-19 ([decision 40](DECISIONS.md)). **Nothing here is applied.** Branch protection, rulesets and repository settings are not something the autonomous sessions may change (charter section 4); this file is the exact rule so that the owner, or an administrator the owner names, can apply it in a few minutes and so that the result can be checked.

What is in force is read and not remembered:

```bash
php docs/gcc/tools/compare_branch_protection.php
```

It reads the live rule of `main` and the checks its head really reported, in `lavkoo`, `lavkooapp` and `lavkooappseller`, and says what differs from this file. It changes nothing: every call is a GET that needs no administrator. **Read 2026-12-22: no rule is in force in any of the three**, the same answer as on 2026-12-18. The one endpoint that refuses a reader is `branches/main/protection` (403 `Resource not accessible by integration`, GitHub's own answer): it returns the detail of a rule of the older kind and is for administrators, as is the list of who may bypass a rule.

## The order that does not lock `main`

Applied in one go today, the approved rule would stop every merge, for two reasons:

- **One of its checks is reported by nobody yet.** `Every test and gate passed or was skipped` is a job of the branch of pull request 233. The workflow of `main` does not hold it, and a required check that nobody reports stays pending for ever.
- **Nobody is named who could give the approval it asks for.** One account opened all 297 pull requests of the three repositories, the same account is the only code owner, and GitHub does not take the approval of a pull request from its own author. A second account can write to the customer app, where it pushed onto `main` on 2026-11-21, 2026-11-25 and 2026-12-22; whether the person behind it reviews anything is for the owner to say.

So it goes on in three steps. Each of them is the owner's act:

| Step | What | Where | When |
|---|---|---|---|
| **1** | merge pull request 233, which brings the job and this file | `lavkoo` | when the owner decides it |
| **2** | the ruleset bodies below: a pull request, no force push, no deletion, an up-to-date branch and the named checks. **No approval yet** | all three | in `lavkoo` after step 1. In the two apps on any day: the head of their `main` reports every check of their lists |
| **3** | one approving review, from a code owner, given after the last push | all three | when a second person has write access and is named in `.github/CODEOWNERS` |

**Step 2 is less than what the owner approved, and it is not the end of it.** Until step 3 a change can go into `main` without anybody having approved it. The other way out is a bypass for the administrator, which would let the one account merge without an approval: a conscious choice, written in the table below by whoever makes it. Nobody has made it.

**Step 2 also ends pushing straight onto `main`**, in all three and for everybody. Whoever does it today is told before the rule goes on, above all the second account of the customer app: from then on the push is refused, and the work comes as a pull request.

If the rule is wanted in `lavkoo` before pull request 233 is merged, leave the first name out of `required_status_checks` and add it after the merge. The two others are reported by `main` today. Take the body from this branch: until the merge, the copy of this file on `main` holds an older list of ten names, and three of those exist no more.

**What the rule asks of each open pull request when another one is merged.** The branch has to take the new `main` in ("Require branches to be up to date"), and from then on it holds a merge that has no row in [REVIEW_GATES.md](REVIEW_GATES.md) yet, so the check `The review gates this change touches are named` is red until the branch writes it: `php docs/gcc/tools/build_review_merge_table.php`, and a commit. GitHub's own *Update branch* button does the first half alone. `main` is not made red by this: two merges one after the other leave a row to write, and its run names it and passes.

Run the comparison before each step and after it. A rule that stops something it should not is switched off in one place: Settings, Rules, Rulesets, *protect main*, enforcement *Disabled*.

## Before the rule is switched on

1. **`main` must be green first.** A required check that is already red blocks every pull request. **This is now met:** run [`49930026615`](https://github.com/fullstackfull/lavkoo/actions/runs/49930026615) on `1684e835`, the current `main`, finished on 2026-12-17 with 65 jobs, 60 success and 5 skipped, no failure. `main` has not moved since (2026-12-22). (The earlier reading here was that `main` was red on `Tests\Feature\SalesChannels\TorodShipmentDiscoveryTest`, whose order was stamped at a fixed instant; that one-line repair landed long ago.)
2. **Decide what the required check costs.** The one check below waits for every job of the workflow, the sales-channel ones included, and those are the long ones: 52 to 108 minutes on the slowest engine against a 110-minute ceiling. That is the cost of a merge gate that means "everything passed". If the owner does not want to wait for them, they come out of the `needs:` list of the `every-gate-passed` job in the same change -- which is then the one visible place that decision lives, instead of a list of names a reader has to compare with a workflow.

## The rule for `main` (repository ruleset, target branch `main`)

| Setting | Value | From step |
|---|---|---|
| Require a pull request before merging | on | 2 |
| Required approving reviews | **1** (0 until step 3) | 3 |
| Dismiss stale approvals when new commits are pushed | on | 2 |
| Require review from Code Owners | on (reads `.github/CODEOWNERS`, in the tree since `faa06167`; the file does nothing until this setting is on) | 3 |
| Require approval of the most recent push | on (the pusher cannot approve their own last push) | 3 |
| Require conversation resolution before merging | on | 2 |
| Require status checks to pass | on, with the checks below | 2 |
| Require branches to be up to date before merging | on | 2 |
| Block force pushes | on | 2 |
| Restrict deletions | on | 2 |
| Require linear history | off (the repository merges with merge commits; the integration branches rely on it) | |
| Bypass | nobody; if an administrator must be able to bypass, that is a conscious choice written down here | 2 |

## Required status checks (the names GitHub shows)

Three names, from the jobs of `.github/workflows/ci.yml` on the branch of pull request 233. Until that is merged, `main` reports the last two and not the first (read on `1684e835`, 2026-12-22):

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

In each repository: Settings, Rules, Rulesets, New ruleset, New branch ruleset, target `main`, then the table above up to step 2. The same as a ruleset body, for `POST /repos/{owner}/{repo}/rulesets` (the `integration_id` of the checks is left out so that any app that reports the name counts):

### `fullstackfull/lavkoo`, after pull request 233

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
        "required_approving_review_count": 0,
        "dismiss_stale_reviews_on_push": true,
        "require_code_owner_review": false,
        "require_last_push_approval": false,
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

### `fullstackfull/lavkooapp`, the customer app

Six checks, and they are all the jobs of its workflow on `main`. The workflow runs on every pull request, no job of it carries an `if:`, and the head of `main` (`e5134be2`) reported all six green on 2026-12-22:

- `storefront-header`
- `analyze-whole-project`
- `test-whole-suite (off)`
- `test-whole-suite (on)`
- `Changed Dart files are formatted`
- `No secret or personal data added`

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
        "required_approving_review_count": 0,
        "dismiss_stale_reviews_on_push": true,
        "require_code_owner_review": false,
        "require_last_push_approval": false,
        "required_review_thread_resolution": true } },
    { "type": "required_status_checks", "parameters": {
        "strict_required_status_checks_policy": true,
        "required_status_checks": [
          { "context": "storefront-header" },
          { "context": "analyze-whole-project" },
          { "context": "test-whole-suite (off)" },
          { "context": "test-whole-suite (on)" },
          { "context": "Changed Dart files are formatted" },
          { "context": "No secret or personal data added" } ] } }
  ],
  "bypass_actors": []
}
```

### `fullstackfull/lavkooappseller`, the seller app

Five checks, and they are all the jobs of its workflow on `main` (`60b3efb4`), green on 2026-12-18. `build-android` waits for `analyze-and-test` and is skipped when that one is red. GitHub counts a skipped check as passed, so the build is never required without the other:

- `analyze-and-test`
- `The whole suite with storefronts on`
- `build-android`
- `No analyzer finding added`
- `No secret or personal data added`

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
        "required_approving_review_count": 0,
        "dismiss_stale_reviews_on_push": true,
        "require_code_owner_review": false,
        "require_last_push_approval": false,
        "required_review_thread_resolution": true } },
    { "type": "required_status_checks", "parameters": {
        "strict_required_status_checks_policy": true,
        "required_status_checks": [
          { "context": "analyze-and-test" },
          { "context": "The whole suite with storefronts on" },
          { "context": "build-android" },
          { "context": "No analyzer finding added" },
          { "context": "No secret or personal data added" } ] } }
  ],
  "bypass_actors": []
}
```

### Step 3, in all three

The values the owner approved, in the `pull_request` rule of the same ruleset, on the day a second person can give the approval:

```json
{
  "required_approving_review_count": 1,
  "require_code_owner_review": true,
  "require_last_push_approval": true
}
```

Neither app has a `.github/CODEOWNERS` on `main`, so the second value asks nothing there until it has one.

## How to check it afterwards

1. `php docs/gcc/tools/compare_branch_protection.php`. After step 2 it names the three values of step 3 and nothing else; after step 3 it names nothing and ends with status 0.
2. Open a draft pull request from a branch with a failing test: it cannot be merged.
3. Push directly to `main` from a clone: it is refused. Do not try this with a branch that has anything to lose.
4. The next time a job is renamed, the list above and the ruleset change together. `EveryRequiredCheckNamesAJobTheWorkflowProducesTest` fails the build if they do not. It reads this repository's workflow; for the two apps, and for what `main` itself reports, the comparison is what says so.

## What stays open

- DR-3 and DR-5 (a private repository costs runner minutes). The path filter for documentation-only changes is built (`scripts/ci/documentation-only-change.php`, `d7d7cfb8`) and `sales channels A-M` is now two jobs cut at `Ad`, so M1-16 step 3 is done in the workflow; what is still open is the owner's answer on the minutes.
- **The second person of step 3.** Nobody is named, in `CODEOWNERS` or here, and naming somebody is the owner's act. The named reviewers of [REVIEW_GATES.md](REVIEW_GATES.md) are the same question asked for the content of a change.
- Whether an administrator may bypass the rule.
- Auto-merge and merge queues, which are not turned on and not recommended before the rule has held for some time.
