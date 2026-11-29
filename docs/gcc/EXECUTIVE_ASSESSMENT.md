# Executive assessment — where the six-country platform stands

As of **2026-11-30**. Requirement **M3-01** of [the master tracker](./MASTER_IMPLEMENTATION_TRACKER.md): a clear summary of how far the
project is from a six-country platform, its critical risks and dependencies, every statement tagged **VERIFIED**, **INFERRED** or
**UNKNOWN**, and *true of the situation today, not only of an audit date*.

Discovery-01 report 01 ([`audits/2026-11-12-0115-discovery-01/01-executive-summary.md`](./audits/2026-11-12-0115-discovery-01/01-executive-summary.md), Arabic, base
`lavkoo@7f42777`, 2026-11-12) is the audit-date assessment and stays as it is: it is a dated artifact, and its premises — that no pull
request exists in the three repositories and that the answer to any application change is No-Go — were true when it was written and are not
true now. This document is the living half, and it is not a rewrite of that one.

**Why it cannot go stale quietly.** Every figure below is printed by
[`count.php`](./audits/2026-11-24-post-merge-assessment/count.php) from the tracker cards, and
`tests/Unit/Ci/ExecutiveAssessmentIsCurrentTest` runs that script and fails when a figure here is not the figure it prints. No number in
this file was typed from memory.

**So this document is a deliberate tripwire, and the trip has a one-command fix.** A criterion moved in any axis file makes that test fail
until the table and the headline below are refreshed: run
`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` and copy its rows in. That is the cost of a summary that cannot quietly
stop being true, and it is the failure report 01 shows when it is not paid.

---

## 1. The figures

**VERIFIED (counted from the tracker cards by `count.php`, 2026-11-30).** Of **1,758** acceptance criteria over **359** requirements:
**1,199 MET** (a named passing test or CI job), **416 CODED** (the code exists and no cited test has run it) and **143 MISSING**. So
**1,615 of 1,758 (92%) are in code** and **1,199 of 1,758 (68%) are proven**. The three states sum to 1,758.

| Axis | Requirements | Criteria | MET | CODED | MISSING | In code | Proven |
|---|---:|---:|---:|---:|---:|---:|---:|
| A — six-country base and customer identity | 37 | 173 | 135 | 28 | 10 | 94% | 78% |
| B — catalogue and products | 18 | 91 | 53 | 30 | 8 | 91% | 58% |
| C — inventory and fulfillment | 18 | 94 | 82 | 9 | 3 | 97% | 87% |
| D — orders, checkout and payments | 37 | 179 | 121 | 48 | 10 | 94% | 68% |
| E — wallets, loyalty and financial records | 18 | 88 | 63 | 10 | 15 | 83% | 72% |
| F — themes and brand | 16 | 77 | 61 | 13 | 3 | 96% | 79% |
| G — admin panel and staff permissions | 20 | 103 | 81 | 13 | 9 | 91% | 79% |
| H — shipping and integrations | 34 | 157 | 134 | 12 | 11 | 93% | 85% |
| I — marketing, policies and operations | 37 | 185 | 131 | 46 | 8 | 96% | 71% |
| J — Flutter customer app | 20 | 98 | 57 | 37 | 4 | 96% | 58% |
| K — Flutter seller app | 23 | 104 | 63 | 27 | 14 | 87% | 61% |
| L — GCC-20 super admin | 18 | 94 | 67 | 15 | 12 | 87% | 71% |
| M — security, tests and deployment | 63 | 315 | 151 | 128 | 36 | 89% | 48% |
| **All** | **359** | **1,758** | **1,199** | **416** | **143** | **92%** | **68%** |

**VERIFIED.** **259** requirements wait on an owner decision and **267** on a review. **2** are partially done and **0** are untouched.
**20** are launch-ready.

**VERIFIED.** The evidence cited by a MET or CODED criterion was read after the merge for **250** of them, on a draft head for **625**, and
names neither for **740**. **179** distinct test files are cited.

## 2. What those figures do and do not mean

- **INFERRED: a 68% proven figure is not 68% of a six-country platform.** A criterion is one sentence of one requirement, and the
  requirements are not of one size. The figure says what share of the written acceptance criteria carry a named passing test — which is the
  honest thing it says and the only thing.
- **VERIFIED: the capability ships off.** Of the 65 `GCC_*` switches in `config/gcc.php` whose default is a boolean, exactly **two** default
  on — `GCC_SALE_GATE_AT_THE_TILL` and `GCC_PLATFORM_ADMIN_MFA_REQUIRED`, both owner-approved. Every other new capability is dormant, and
  the first test of each asserts that with it off nothing changed.
- **VERIFIED: GCC code is on `main`.** `main` at `ce536e2a` is a merge of `gcc/development` ("the cross-border, per-market shipping and
  Super Admin health stage"), and `docs/gcc` on `main` carries 211 files. The earlier record that the audit documents live on one branch of
  142 is no longer true.
- **UNKNOWN: nothing is known about production.** What commit the server runs, what engine, what `APP_MODE`, which migrations have been
  applied: no session has read any of it, and [`SERVER_PREFLIGHT.md`](./SERVER_PREFLIGHT.md) H-0 has never been run. A merge is not a
  deployment, and no statement here is a statement about a live shop.
- **UNKNOWN: the gate on the current heads.** CI has not run on the heads these rounds produce; the last read per-job table is older than
  the code. Row 16 of [`COVERAGE_GAPS.md`](./COVERAGE_GAPS.md) is that gap.

## 3. How far from six markets, by what is left rather than by a percentage

**VERIFIED, from the MISSING column above.** The three axes furthest from proven are **M** (36 missing of 315), **E** (15 of 88) and
**K** (14 of 104); the closest are **C** (3 of 94), **F** (3 of 77) and **J** (4 of 98).

**VERIFIED.** Axis M's own 36 are mostly not code: nineteen of them cannot be closed from a container at all — they need the owner, a
production read, an outside party, a CI run or a push — and that triage is in the axis card and in this round's handoff.

**INFERRED.** The shape of what remains across the axes is the same three things in different proportions: a market dimension that exists
and is switched off, a decision nobody has written down, and a proof that needs a machine or a person this programme does not have. Very
little of it is a rewrite, which is report 04's own conclusion and has not changed.

## 4. The critical risks and the dependencies

**VERIFIED.** [`DEFERRED_RISKS.md`](./DEFERRED_RISKS.md) holds **five** rows, DR-1 to DR-5, and all five are **open and not remediated**:
tracked credentials, the live application key, the public repositories, unprotected `main`, and the CI cost of a private repository. No
document may claim the system is secure while they stay open, and this one does not.

**VERIFIED.** The Discovery-02 security triage's P0 set is mapped in
[`audits/2026-11-25-p0-security-id-closure-map.md`](./audits/2026-11-25-p0-security-id-closure-map.md), one row per explicit P0. The axis-M card
records that closure means a merge and an owner acceptance, neither of which a session performs.

**VERIFIED.** **G0 is open.** The owner's charter
([`AUTONOMOUS_DEVELOPMENT_CHARTER.md`](./AUTONOMOUS_DEVELOPMENT_CHARTER.md)) permits branch work, isolated testing and draft pull requests
and forbids merging to `main` for release, production deployment, production data access, real payments or shipping, credential rotation,
history rewriting and the weakening of a financial or security control.

**The dependencies that block the most, in order of how much they unblock.** The ORDER is INFERRED from the gap register; that each item
exists, and that no session can supply it, is VERIFIED.

1. **A read-only production read** (VERIFIED that it is unavailable). It settles the running commit, the real Saudi schema, the production setting values and the legacy
   commission rows — rows 1 to 4 of `COVERAGE_GAPS.md`, and with them axis M's M2-01, M2-16 and M2-V4.
2. **Read access to the old repository** (`pharmacyksa98`, Q-30; VERIFIED unreadable from here). It settles nine of the nineteen rows of the reuse classification's
   unknown register ([`REUSE_CLASSIFICATION.md`](./REUSE_CLASSIFICATION.md)).
3. **Repository settings** in three repositories: branch protection, required review, CODEOWNERS (VERIFIED unreadable: the proxy refuses the settings endpoints). `BRANCH_PROTECTION.md` says exactly what
   to apply, and no session can apply or read it. It closes two axis-M criteria and DR-4.
4. **Three named people**: a finance owner, a security reviewer and a native Arabic reader (VERIFIED: this repository has one collaborator, its owner). The Arabic list is complete and nobody has read
   it; every Requested and Outcome cell of the review register is empty.
5. **A staging environment** (VERIFIED absent). It does not exist, and the release runbook has never been rehearsed anywhere.

## 5. What is not inspected

**VERIFIED.** Every statement above is from the tracker, from git or from a named document in this repository. What could not be inspected is a register
of its own: [`COVERAGE_GAPS.md`](./COVERAGE_GAPS.md), 23 gap classes, each naming who can close it. Read it before believing any claim
about what has been verified — including the claims in this file, whose tags are the same three words report 01 used.

**UNKNOWN, and stated rather than filled in:** readiness per market. The tracker counts criteria, not markets, and no document in this
repository says what share of the Kuwaiti or Omani journey is proven as against the Saudi one. The six-country journey matrix
(`SixCountryJourneyMatrixTest`) declares the stages per country and the per-country deny-by-default and isolation matrices exist, but a
per-market readiness figure would be a new measurement and is not invented here.

## 6. What this document grants

**VERIFIED: nothing.** It is an assessment, not an approval. G0 is the owner's gate, it is open, and no figure above moves it.
