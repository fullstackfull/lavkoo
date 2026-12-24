# R4: Security, the staged hotfix

As of 2026-11-18; the pull requests read again on 2026-12-22. **Not requested. No reviewer is named. No outcome is recorded.** The history of the hotfix line is on `main` all the same, merged with this gate open; no stage of it is on the server, and that is what this review stands before. The register is [REVIEW_GATES.md](../REVIEW_GATES.md). The deferred risks ([DEFERRED_RISKS.md](../DEFERRED_RISKS.md)) are open and are not changed by this review: no key was rotated.

## What the reviewer decides

Whether each stage of the hotfix, cut from the server baseline `698aa1e`, may be deployed by the owner, in the order of the release plan.

## Pull requests (read 2026-12-22: **on `main` since 2026-11-23, merged with the gate open**)

GitHub shows the four of the hotfix line as closed on 2026-11-24 without a merge, because their base is the server baseline and not `main`. Their heads are part of `main`'s history, by the merges named here. `main` already held the fixes in its own form, so the merges changed little of it: `2829432e` thirteen files (four blank lines of code, tests, and the words of two languages), and `283c77e3`, `0c7da1bb` and `44b64fba` none. **Nothing of that deploys the hotfix.** What the owner puts on the server is the stage packages of the release plan, built from this line.

| PR | Head that went in | What it is | On `main` with | CI of that head |
|---|---|---|---|---|
| [lavkoo 85](https://github.com/fullstackfull/lavkoo/pull/85) | `b83fd189` | the first stage: removes the open maintenance routes and stops logging one-time codes (named "stage 0" in its title) | `283c77e3` | 7 of 7 green |
| [lavkoo 78](https://github.com/fullstackfull/lavkoo/pull/78) | `fafa1a2e` | the whole hotfix from the baseline: 24 pull requests as one net change each. **This is the tip of the release** ([the plan](../SECURITY_RELEASE_PLAN.md) says why the nine commits after it are not in it) | `2829432e` | SQLite green on PHP 8.2 and 8.3 (jobs 134602320713, 134602320904); MySQL 8 cancelled (134602320676); no MariaDB job; overlay red by design |
| [lavkoo 81](https://github.com/fullstackfull/lavkoo/pull/81) | `0f512114` | CI evidence for the hotfix with a 45-minute MySQL job (do not merge) | `0c7da1bb` | SQLite green on both (134602492508, 134602492543), MySQL 8 green (134602492587); overlay red by design |
| [lavkoo 86](https://github.com/fullstackfull/lavkoo/pull/86) | `49e170fe` | CI evidence only: the baseline hotfix tree on MariaDB 11.4.2 and MySQL 8 (do not merge) | `44b64fba` | SQLite green on both (134602504342, 134602504271), MySQL 8 green (134602504178), MariaDB 11.4.2 green (134602504192); overlay red by design |
| [lavkoo 106](https://github.com/fullstackfull/lavkoo/pull/106) | `a8069b1a` | **main-based**, for `main`: the same removal of the one-time-code log calls as stage 0, applied to `main`, which kept them (the vendor password reset and the Zender gateway), with the same scan test | `ebe35e87`, the integration branch; by its own name as `4072c5be` | cancelled at that head (read 2026-12-22) |

**`main` has moved since.** [What went into `main`, and which gate was open](../REVIEW_GATES.md#what-went-into-main-and-which-gate-was-open) names every later step that touches this review.

## Read in this order

The release plan and the owner guide for the stage, then **the stage's net diff against the server baseline**, never the CI evidence branches (#81 and #86 deploy nothing). `SERVER_PREFLIGHT.md` and `MERGE_ORDER.md` say what the owner checks on the server first.

## Questions for the reviewer

1. Does the net diff of a stage contain only what its title says, and does it apply to the server's tree as it is?
2. Is any route or log line a stage removes still reachable through another path?
3. Is the order of stages safe if only the first is deployed?

## Outcome (written by the reviewer, in the pull request and here)

| Reviewer | Date | Head read | Outcome | Link |
|---|---|---|---|---|
| | | | | |
