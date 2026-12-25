# Reuse classification — the six classes, and what carries no class yet

Updated: 2026-12-22. Requirement **M2-V1** of [the master tracker](./MASTER_IMPLEMENTATION_TRACKER.md): every existing Laravel and Flutter
feature is classified as **Reuse As-Is**, **Extend Existing**, **Refactor Carefully**, **New Capability Required**, **Dependent on Open PR**
or **Unknown / Requires Verification** *before it is designed*.

The classification itself is Discovery-01 report 04,
[`04-preserve-extend-refactor-new-matrix.md`](./audits/2026-11-12-0115-discovery-01/04-preserve-extend-refactor-new-matrix.md): 252 components
over seventeen subsystem tables, at base SHA `lavkoo@7f42777`. That report is Arabic and it is not rewritten here — it is a dated audit
artifact. **This document is the key**, and it exists because the report's own key (its lines 19 to 25) defines **five** classes and the
requirement names **six**. Five of the six are there under another name; the sixth is not a class in the report at all, and this is where it
is one.

Who needs this: anybody about to design a change. The class is read before the design, and a row that lands in the sixth class below is a
row whose class is **not yet decided** — designing against it is designing against a guess.

## Which list is the feature list

**The reuse matrix of report 04, with the rows of the annexes it condenses**: 252 components over seventeen subsystem tables, and the 407 rows
of section 5 of the annexes E01 to E23 they were made from. "Each feature is classified" (`m:427`) is read against that list and no other. It is
the list the owner's decision 37 accepted for the sister criterion `m:946`, whose wording since 2026-12-19 is "Every subsystem component of the
reuse matrix carries a class" ([its row in the register](./OWNER_DECISION_REGISTER.md)), so the word "feature" means one thing in both.

**The class of every row of it is in [REUSE_CLASSIFICATION_REGISTER.md](./REUSE_CLASSIFICATION_REGISTER.md)**, which
`docs/gcc/tools/build_reuse_classification.php` writes from the reports themselves: the row, the mark it carries, the class, where the class was
recorded, and a count per class. A row whose own mark names no class is classed there only by citing a line that carries one; the rows for which
no line does are printed under the sixth class, by name, with who settles each.

**The 286 coverage gaps of the Discovery-02 follow-up are not features and are not on the list** (36 closed, 231 open, 19 partial, as counted in
[its section 3.1](./audits/2026-11-12-1240-discovery-02-followup/03-n1-n8-and-coverage-gaps.md)). A gap is a question the discovery could not
answer. It stays an open question with an owner, in [COVERAGE_GAPS.md](./COVERAGE_GAPS.md), and is given no class to make a number come out.

**A feature that is not on that list yet** gets its row in [FEATURE_CLASSES.md](./FEATURE_CLASSES.md), in a commit older than its code. CI reads
the order out of the git history.

## The six classes, and report 04's names for them

| The requirement's class | Report 04's class | Its own definition, and what the name change is |
|---|---|---|
| **Reuse As-Is** | `Preserve` | "stays as it is; neither its meaning nor its contract changes. Any later addition is backward compatible." The same class under another name — `Preserve` says what is done to it, `Reuse As-Is` says what is done with it. |
| **Extend Existing** | `Extend` | "stays and is extended by compatible additions: nullable columns, extra keys, or a new dimension with a Saudi default." |
| **Refactor Carefully** | `Refactor` | "is restructured internally, and is accepted only after characterization tests of the current Saudi behaviour." The report's `Isolate` class (E10, E13) is folded into this one, as its own section 1 says. |
| **New Capability Required** | `New` | "does not exist in the tree today, and is built." |
| **Dependent on Open PR** | `Dependent-On-PR` | "depends on work in an old repository or pull request whose state is unsettled (E21-F03). Not settled before the ancestry is." |
| **Unknown / Requires Verification** | *no class* | **The one the report does not have.** What is unknown is written inside the rows instead, which lets an unverified item carry a class that reads as a decision. The register below is that class. |

A composite class in the report (`Preserve ثم Extend`, `Refactor (محدود)`) is read by its leading word, as the report's section 1 says it
intends.

## Unknown / Requires Verification — the rows whose class is not yet a decision

Eleven rows of report 04 carry an unknown inside them (`UNKNOWN`, `غير معلوم`, `غير محسوم`). Each is listed with the line it is on, so that a
reader can go to it, and with **who can settle it** — which is the part a class alone never says. Nothing here is a reclassification of the
report: the report's own class is given, and the point is that it is provisional.

| Report 04 line | Row | Report 04's class | What is unknown | Who can settle it |
|---|---|---|---|---|
| 71 | The untracked base schema (the dump and the missing migrations) | `New (documentation / tool)` | No migration can be verified without it | **The owner**: a schema-only extract from a production-identical copy, read-only (Q-27, Q-29; P0-C) |
| 168 | Amazon: finishing PR-C and the `amazon-feeds` branch | `Dependent-On-PR` | The live state of old PR #12 | **The owner**: read access to `pharmacyksa98` (Q-30) |
| 187 | The legacy channel-commission row check (`costs:check-legacy-commission-slots`) | `Preserve (read only)` | Whether rows in the old shape exist at all (E21-F14) | **The owner**: the command run read-only on an isolated copy (Q-10) |
| 191 | Odoo: the merged code and the state of PR #15 | `Dependent-On-PR` | The live state of #15; whether the module's migrations ran on production | **The owner**: read access to `pharmacyksa98` (Q-30) and the production `migrations` table |
| 400 | Amazon: the completion (PR-C, PR #12, `amazon-feeds`) | `Dependent-On-PR` | The live state of #12 and whether commits exist after 2026-11-11 | **The owner**: read access to `pharmacyksa98` (Q-30) |
| 401 | Trendyol (PR-D, #13) and Noon (PR-E, #14) | `Dependent-On-PR` | The live state of #13 and #14 | **The owner**: read access to `pharmacyksa98` (Q-30) |
| 402 | Odoo (PR-F, #15) | `Dependent-On-PR` | The live state of #15; the module's migrations on production | **The owner**: read access (Q-30) and the production `migrations` table |
| 403 | Guards and safeguards (PR-G, #16, on `integration-cdef`) | `Dependent-On-PR` | The live state of #16 | **The owner**: read access to `pharmacyksa98` (Q-30) |
| 404 | Customer app: CI, tests, tooling, docs and `ksaapp98@1a34a4d` | `Dependent-On-PR` | The origin of `lavkooapp@0df8b09` | **The author of `lavkooapp`**, by statement (E21 question 6) |
| 406 | Seller app (`lavkooappseller`) | `Preserve (origin unknown)` | Three commits, no earlier repository available, mixed identity | **The owner**, by statement on the app's origin (E21 question 8) |
| 499 | What production actually runs, and how far the migrations were applied | evidence row, `E21 §6 F06` | The running commit and the applied migrations | **The owner**: a read-only server preflight ([`SECURITY_RELEASE_PLAN.md`](./SECURITY_RELEASE_PLAN.md) H-0) |

And the eight items report 04's own limits section (its line 453 onward) states as UNKNOWN, none of which any class covers:

| What is unknown | Who can settle it |
|---|---|
| The real production build: the commit the server runs and the migrations applied since `698aa1e` (E21-F06, P0) | **The owner**: a read-only read of `migrations` and the last deployment's `MANIFEST.json` |
| The state of old PRs #12 to #16 | **The owner**: read access to `pharmacyksa98` (Q-30) |
| CI results on `lavkoo@89f1be9`, `lavkoo@cbf2cdd` and `lavkoo@f61939f` | **A CI read** of those heads, which have since moved |
| Production setting values: `business_settings`, `addon_settings`, `currencies`, `provider_*` | **The owner**: one isolated read-only query |
| Whether legacy-shape commission rows exist in `operational_cost_entries` (E21-F14) | **The owner**: the check command on an isolated copy |
| The seller app's origin, its final identifiers and its store release state | **The owner**, by statement (E21 questions 7 and 8) |
| Tabby and Tamara capability in the six countries — no account; the code is there since 2026-12-24 and ships off (F-001) | **The providers** (Q-33); the owner answered Q-09 |
| Paymob's operational behaviour — no tests | **The owner**: a merchant account on a test environment |

**Nine of the nineteen are one decision.** Read access to `pharmacyksa98` (Q-30) settles the five `Dependent-On-PR` rows and the PR-state
bullet; a read-only production preflight settles the schema row, the settings bullet and the production-build bullet.

## Where the classification lives, and how a designer reaches it

Report 04 is on `main` and on the integration branch — the tracker's older record that it was "on one branch only, of 142" is no longer
true — and a reader arrives at it by following links from the hub: [`README.md`](./README.md) names
[`STATUS.md`](./STATUS.md), which names
[the Discovery-01 README](./audits/2026-11-12-0115-discovery-01/README.md), which names report 04. The hub names this key directly, so the
six classes are one hop from where a session starts.

`tests/Unit/Ci/ReuseClassificationIsTheSixClassesTest` keeps all of that true: the six classes are named here, each of report 04's five is
mapped onto one of them, every report-04 line cited above really carries an unknown, every row of the register names who can settle it, and
both documents stay reachable from the hub. `tests/Unit/Ci/EveryRowOfTheFeatureListCarriesOneReuseClassTest` reads the matrix and the annexes
again with a reader of its own and is red when a row of the list has no class, or one that is not of the six.

## What this document does NOT say

- It does not say that a class is the RIGHT one, or that it truly came before the design. A machine sees that a class was recorded, and where;
  whether it is right, and whether it came first, is read by the reviewer of each pull request. That is how `m:949` is filed
  ([WHAT-WAITS-ON-A-HUMAN-REVIEWER.md](./WHAT-WAITS-ON-A-HUMAN-REVIEWER.md)), and the pull request template asks for the class before it asks
  what changed.
- It does not reclassify a single row of report 04 or of an annex. The classes are the reports' own; a class found on another line is cited there.
- It does not say that every class is a decision. The rows above whose class is provisional, and the rows the register prints as undecided, are
  read before anything is designed on them.
- It settles no owner question. Every "who can settle it" above is a person or an access decision, and none of them is code.
