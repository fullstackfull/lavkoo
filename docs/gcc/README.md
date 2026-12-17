# Lavkoo GCC — Canonical Project Hub

> Formerly discussed as **PharmacyKSA GCC**. Current canonical product name: **Lavkoo**.
> Updated: 2026-12-17. Status: **rounds 14 to 23 are merged into `main`, which is `1684e835`; round 23 was merged on the owner's own answer of 2026-12-16 ("ادمج عند الأخضر" — merge when green, recorded as section 0d of [OWNER_DECISION_REGISTER.md](./OWNER_DECISION_REGISTER.md)) after a CI run read job by job on the head that merged, and nothing is deployed or verified in production — the pilot server runs `698aa1e` of 2026-11-06, and G0 is open** (see [STATUS.md](./STATUS.md), section "What is true today", for the figures, the reds and what the open gate means). The discovery-only wording of 2026-11-12 further down is historical; the instruction in force is [AUTONOMOUS_DEVELOPMENT_CHARTER.md](./AUTONOMOUS_DEVELOPMENT_CHARTER.md), which grants coding in isolated branches and withholds merge, release and production.

## Repositories (current)

| System | Canonical repository | Purpose |
|---|---|---|
| Laravel website, admin, APIs | [fullstackfull/lavkoo](https://github.com/fullstackfull/lavkoo) | Canonical home of GCC planning |
| Flutter customer app | [fullstackfull/lavkooapp](https://github.com/fullstackfull/lavkooapp) | Customer-facing mobile app |
| Flutter seller app | [fullstackfull/lavkooappseller](https://github.com/fullstackfull/lavkooappseller) | Seller/vendor mobile app |

**Important:** The old repositories `fullstackfull/pharmacyksa98` and `fullstackfull/ksaapp98` remain separate GitHub resources. Old PR numbers **#9–#16** refer to the *old backend repository*, not necessarily to `lavkoo`. Review branch ancestry and file diffs before deciding what was transferred. The seller app is part of the scope; do not treat it as the customer app.

## Read in this order

1. [DECISIONS.md](./DECISIONS.md) — approved GCC scope and non-negotiable architecture.
2. [STATUS.md](./STATUS.md) — current stage, risks, pending work, and ownership; then [PR_LEDGER.md](./PR_LEDGER.md) for every pull request and its base and head.
3. [DISCOVERY_PROMPT_01.md](./DISCOVERY_PROMPT_01.md) — Claude Code audit prompt; **code read-only**.
4. [COLLABORATION.md](./COLLABORATION.md) — mandatory collaboration, handoff and immediate GitHub publishing protocol.
5. [MASTER_IMPLEMENTATION_TRACKER.md](./MASTER_IMPLEMENTATION_TRACKER.md) — every requirement of the original plan by axis A to M, with its state, evidence, what remains and the next coding task; progress is read from here, not from the pull request list.
6. [REUSE_CLASSIFICATION.md](./REUSE_CLASSIFICATION.md) — the six classes every existing feature is classified as before it is designed (Reuse As-Is, Extend Existing, Refactor Carefully, New Capability Required, Dependent on Open PR, Unknown / Requires Verification), the Discovery-01 report that holds the classification, and the nineteen rows whose class is not yet a decision with who can settle each.
7. [EXECUTIVE_ASSESSMENT.md](./EXECUTIVE_ASSESSMENT.md) — where the six-country platform stands today, in figures printed from the tracker, with every statement tagged VERIFIED, INFERRED or UNKNOWN, and the dependencies that unblock the most.
8. [COVERAGE_GAPS.md](./COVERAGE_GAPS.md) — the current register of what could not be inspected, each row naming who can close it. Read it before believing any statement about what has been verified.
9. [DEFERRED_RISKS.md](./DEFERRED_RISKS.md) — the risks the owner has decided not to act on (DR-1 to DR-5: tracked credentials, the live application key, the public repositories, unprotected `main`, the CI cost of a private repository). They are **open and not remediated**: read them before believing any statement about how safe the system is.
10. [SECRET-SCAN-ACTION-ON-DETECTION.md](./SECRET-SCAN-ACTION-ON-DETECTION.md) — what happens when the secret and personal-data scan finds something, in all three repositories: the value is never published, a false alarm goes in the allow file with a reason, real data is reported to the owner privately, and rotation stays the owner's under DR-1. Its worked example is [SECRET-SCAN-CI-875-TRIAGE.md](./SECRET-SCAN-CI-875-TRIAGE.md) — the fifteen findings that stood in front of the merge to `main`, read one by one and settled by teaching the guard to expand a `.gz` rather than by excusing fifteen files nobody had read. Beside it, [MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md](./MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md) separates the two deployment-overlay reds — which stop no merge and are a deployment runbook — from anything that would stop safe code going into `main`.
11. [OWNER_DECISION_REGISTER.md](./OWNER_DECISION_REGISTER.md) — every decision that is still the owner's, in one place: the question, the options, the impact, the risk, a recommendation, what can be built while the answer is pending, and what stays forbidden whatever the answer is. Read it before asking the owner anything, and before recording a card as blocked.
12. [MIGRATION_REGISTER.md](./MIGRATION_REGISTER.md) — every schema change this programme has added since the deployed baseline `698aa1e`, generated from the migrations themselves: its class, why no existing table suffices where it makes a new one, what it does to rows already there, how it rolls back (or, where a rollback would destroy data, the reason its own `down()` gives for doing nothing), and how many test files name what it made. Read it before reviewing a release, instead of opening the migrations one at a time.
13. [G0_AND_STAGING_READINESS_PACK.md](./G0_AND_STAGING_READINESS_PACK.md) — the index over readiness: which artefact answers each item staging and G0 require, its verdict, and what it is still waiting for; then [GO_NO_GO_TODAY.md](./GO_NO_GO_TODAY.md) for C1 to C10 and [STAGING_PLAN.md](./STAGING_PLAN.md) for the scenarios and the device checks. It also separates **development completion** from **launch readiness**, and lists what is actually launch-blocking with the owner of each.
14. [WHAT-WAITS-ON-SOMEONE-ELSE.md](./WHAT-WAITS-ON-SOMEONE-ELSE.md) — every criterion that is not MET, filed by what its own text says it waits on: an owner decision, a human reviewer, a device or store, staging, production data, a switch that ships off, an app repository, or add-on source this repository does not hold. Generated from the tracker on every run, so it cannot describe a world that has moved on. Read it to see the shape of what is left; read item 11 for the questions themselves.
15. [FINAL_COMPLETION_DASHBOARD.md](./FINAL_COMPLETION_DASHBOARD.md) — **the one page that answers "where has the project reached"**: code completion, completion proven by a passing test, launch readiness, every axis A to M, the three repositories, the six markets, the G0 gates, what the owner has to answer and the next five actions. Every figure is counted off a file in this repository and names it, because the directive that asked for this page forbids a percentage with no measurable basis. Generated on every run, like items 12 and 14, so it cannot describe a world that has moved on.

## Working agreement

- **Preserve → Extend → Isolate → Verify.** Do not rebuild working inventory, themes, payments, or channel integrations.
- **GitHub is the durable memory** for multiple Claude accounts: conversations are not the source of truth.
- Record audit and workstream reports in unique versioned `docs/gcc/audits/` or `docs/gcc/handoffs/` files, then commit and **push the relevant remote branch immediately after a meaningful checkpoint**.
- (Historical, 2026-11-12; superseded by the owner's charter, see STATUS.md.) The **first task is discovery only**, with one exception: saving reports, status, and handoffs as documentation. No application-code or production changes without explicit permission.
- A Git push is not deployment. Never merge to `main`, deploy, run production migrations, or enable integrations without the owner's explicit approval.
- Every session must refresh from GitHub, inspect open PRs, read the canonical docs, and leave a remote-pushed handoff with links and exact commit SHAs.

Approved default first-launch storefront: **Saudi Arabia**. Countries planned from the beginning: **SA, AE, KW, QA, BH, OM**.

## New scope: GCC-20 Super Admin Mobile

The existing **seller Flutter app** will additionally support a secure, separately authenticated **platform Super Admin** mode with cross-country oversight and scoped per-country management. It must not turn seller accounts into platform admins. See [GCC-20-SUPER-ADMIN-MOBILE.md](./GCC-20-SUPER-ADMIN-MOBILE.md). Isolated-branch implementation is covered by [the owner's charter](./AUTONOMOUS_DEVELOPMENT_CHARTER.md): its section 3 item 2 names GCC-20 among the code a session may write in a feature branch, and that section ends "implementing a feature in an isolated branch does not imply that it may be merged or released", so **merge and release stay unapproved**. (Historical, 2026-11-12; superseded by that charter: "Discovery only; no application-code changes approved.")
