# After the merge: which of the 130 CODED and 89 MISSING a session can actually close — 2026-12-05

The owner's point 8 of round 14: the merge is not the end, and the work continues straight into finishing the actionable 130
CODED and 89 MISSING. This file is the route, written before the merge so that the next session does not spend its first hour
rediscovering it. Figures are from `count.php`, never retyped: **MET 1,540 / CODED 130 / MISSING 89 of 1,759**.

## The one fact that changes the arithmetic

**CODED mostly does not mean "unwritten". It means "written, on a head nobody has measured."** The integration branch merges
every open pull request of all three repositories (46 + 7 + 3, each head an ancestor — `MERGE-TO-MAIN-GATE.md` steps 1 and 2),
so for the first time the code of those drafts sits on **one** head, and one gate run over it is evidence for all of them at
once. A criterion whose only reason for not being MET is "this is a draft head" or "no CI job has read this head" is closable by
**citing the gate run on the merged SHA** — a measurement, not a reinterpretation.

That is the cheapest large batch available after the merge, and it should be first.

## A first cut of the 130, by the reason each gives for not being MET

Counted by reading the reason text of every CODED line, which is a crude instrument: the sixth row is the residue the keywords
could not place, and every number here must be refined by reading the item. **It is a map, not a measurement.**

| how many | the reason it gives | can a session close it? |
|---|---|---|
| ~50 | the keywords could not place it | unknown — read these first, they are where the real work is |
| ~33 | waits on an owner decision | **no.** Record the decision it waits on; do not reword the criterion to raise the count |
| ~18 | built and dormant until a switch is listed or a migration runs | **no.** Listing a market or applying a migration is the owner's |
| ~14 | the code is on a draft head | **yes** — cite the gate run on the merged SHA |
| ~12 | no CI job has read the head | **yes** — cite the CI run on the merged SHA, job by job |
| 3 | waits on independent verification | **no.** The implementer does not write their own verification |

By axis, the 130 are: **M 49, I 31, D 13, E 11, A 8, H 6, B 5, K 4, J 2, F 1.** M and I hold 62% of them, so the first batch
after the merge should be an M-and-I pass, not a tour of every axis.

## The 89 MISSING

47 of the 89 name no owner decision in their text and 42 do. Of the 47, the ones a session can start on without waiting for
anybody, read from the tracker rather than guessed:

- **E** — admin-cancelled non-POS wallet-paid order returning its debit once; one rule for points across admin, vendor, seller
  API and delivery-man deliveries; points per LINE on delivery and refund; one helper for points-to-wallet, refund and referral.
- **D** — BNPL has no code on any branch (the order created only after an authorised payment, and capture/cancel/partial refund
  recorded per attempt and idempotent). This is the largest unwritten block in the list.
- **A** — a storefront identity distinct from its country; owner scope on ledgers, coupons, banners, shipping methods, flash
  deals and theme versions.
- **G** — every sensitive action writing an audit line with actor, country scope and before-and-after, failing closed when it
  cannot.
- **F** — a publish in AE not clearing SA's cached theme (the cache half is closed; the rest is named).
- **B** — auction-module products belonging to one country.
- **H** — the channel-market data verified against vendor documentation; an Amazon account with several marketplaces writing to
  the right one. (`noon` listings stay blocked on what noon publishes.)

The rest of the 47 need a person who is not a session: a native Arabic reader (I, K), a device or emulator run (J, K), the
production read, the old repository, repository settings, or named reviewers. Those are `COVERAGE_GAPS.md` rows, not tasks.

## The order to do it in

1. **The gate and CI citations.** One pass over the ~26 that wait only on a measurement of a head, citing the runs on the merged
   SHA. Largest gain per hour by a wide margin, and it needs no new code.
2. **Read the ~50 unplaced CODED**, M and I first. Expect a mix of real half-built code and criteria whose evidence has simply
   gone stale.
3. **The actionable MISSING, by axis**, starting with E (the money axis is where a defect costs most) and then D's BNPL block,
   which is the only large piece of genuinely unwritten work in the list.
4. **Never** a documentation-only round. The owner said so in this round's direction, and the rule is now in
   `EXECUTION_STATE.md`.

## What this file is not

It is not an approval to merge, not a change to any criterion, and not a count. `count.php` counts; this file points. If a
figure here and a figure from `count.php` disagree, `count.php` is right and this file is stale.
