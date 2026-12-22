# R2: Security, GCC-20 Super Admin (server)

As of 2026-11-18; the pull requests read again on 2026-12-22. **Not requested. No reviewer is named. No outcome is recorded.** The work is on `main` all the same: it was merged with this gate open, and the reading is still owed. The register is [REVIEW_GATES.md](../REVIEW_GATES.md). The GCC-20 pull requests state that they are not release ready before this review: their code ships switched off, and switching it on is what the review stands before.

## What the reviewer decides

Whether a platform-owner API with its own authentication, second factor, grants and audit trail is safe to ship, and whether it can reach or change anything a staff member or seller must not.

## Pull requests (read 2026-12-22: **on `main` since 2026-11-23, merged with the gate open**, a stack)

GitHub shows the four as closed on 2026-11-24 without a merge. That is said of the pull request: the head of each is part of `main`'s history, by the merge named here.

| PR | Head that went in | Base | What it is | On `main` with | CI of that head |
|---|---|---|---|---|---|
| [lavkoo 71](https://github.com/fullstackfull/lavkoo/pull/71) | `b83a8151` | #64 | level 1: a read-only monitor for the platform owner (off by default) | `ebe35e87`, the integration branch | 22 of 23 green, overlay red by design |
| [lavkoo 79](https://github.com/fullstackfull/lavkoo/pull/79) | `ebf59d2c` | #71 | second factor and session rules (default off) | `ebe35e87` | 22 of 23, same |
| [lavkoo 80](https://github.com/fullstackfull/lavkoo/pull/80) | `cb3db363` | #79 | grants that can end and be narrowed, a tamper-evident audit trail, isolation tests | `ebe35e87`; by its own name as `8ae96f1a` | 22 of 23, same |
| [lavkoo 84](https://github.com/fullstackfull/lavkoo/pull/84) | `630d28e1` | #80 | the API reaches the markets of the grant that the staff country scope leaves out | `ebe35e87` | 22 of 23, same |

**`main` has moved since.** [What went into `main`, and which gate was open](../REVIEW_GATES.md#what-went-into-main-and-which-gate-was-open) names every later step that touches this review.

## Read in this order

`GCC-20-PLATFORM-ADMIN-API.md` (the rule, the seam, the owner decisions), then the middleware and controllers of #71, the second-factor and session code of #79, the grant and audit code of #80, and the scope intersection of #84. Everything is off by default: read what happens with the switches on.

## Behaviour that changes when it is switched on

A separate administrator guard with its own credentials; a second factor and session limits; grants with an end date and a narrowed scope; an audit chain that detects tampering; a read of every market that the staff country scope would otherwise hide.

## Questions for the reviewer

1. Can a grant reach a market, an entity or an endpoint it does not name? (the isolation tests of #80 say not; read them against the code.)
2. Is the audit chain's tamper evidence what the owner needs, and where is it kept?
3. Is the second factor enforced on every route, including the ones added after #79?

## Outcome (written by the reviewer, in the pull request and here)

| Reviewer | Date | Head read | Outcome | Link |
|---|---|---|---|---|
| | | | | |
