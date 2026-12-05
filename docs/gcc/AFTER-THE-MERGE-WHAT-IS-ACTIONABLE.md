# After the merge: which of the 130 CODED and 89 MISSING a session can actually close — 2026-12-05

The owner's point 8 of round 14: the merge is not the end, and the work continues straight into finishing the actionable 130
CODED and 89 MISSING. This file is the route, written before the merge so that the next session does not spend its first hour
rediscovering it. Figures are from `count.php`, never retyped: **MET 1,540 / CODED 130 / MISSING 89 of 1,759**.

## The claim this file opened with was wrong, and here is the measurement that replaced it

The first version of this file said that CODED mostly means "written on a head nobody has measured", and that one gate run
over the merged SHA would therefore lift roughly 26 criteria to MET by citation. **That was a guess dressed as arithmetic, and
reading the criteria killed it.** Measured over all 130 CODED lines of `docs/gcc/tracker/axis-*.md`:

| measured | what the criterion's own text says |
|---|---|
| **3** | mention that no CI job has read the head — and **all 3** also name an owner decision or a dormant switch |
| **0** | have an unread head as their ONLY stated blocker |
| 30 | cite a draft pull request; 14 of those also name an owner decision, 6 a dormant switch, **13 name neither** |
| 52 | name an owner decision |
| 23 | name a switch that ships empty, a dormant feature or an unapplied migration |
| 32 | contain the words "no test" |

So **the cheap batch does not exist.** The gate run on the merged SHA is still required evidence — it is the owner's point 1 and
point 5 — but it is not a lever that moves the count, and a session that expected one would have spent its first hour looking for
it.

Two of the 13 draft-cited criteria that name no owner decision were read in full, to see whether the hypothesis survived
anywhere:

- **D, "orders and money rows store the currency code in force at placement"** — the implementer wrote four reasons it is not MET,
  and none is a missing measurement: no independent verification step exists so every figure is self-measured;
  `order_item_commissions.currency` still writes the system default over an amount in the storefront's currency; three
  order-creating paths record no currency because their orders carry none; and per-row decimal places are still read from the
  platform setting at print time.
- **I, "cart add, wishlist and order viewing are not gated"** — names uncovered routes: order-again, six other API cart routes, the
  website's own cart and wishlist pages, and wishlist routes that carry neither middleware nor gate. Owner question Q-40 sits
  inside it.

Both are blocked by work, not by a reading. That is the shape to expect.

## What this means for the order of work

The remaining 130 are not a measurement backlog. **Each CODED line already names, in its own tail, the specific thing that is
missing** — a route nobody drives, a column that writes the wrong currency, a verification step the implementer cannot perform on
their own work. The route is therefore to read the tail and do what it says, item by item, and the only real grouping available is
by what KIND of missing thing it names:

1. **The 32 that say "no test".** Write the test. This is the largest honest batch and it needs no decision from anybody.
2. **The 13 draft-cited criteria naming neither an owner decision nor a dormant switch.** Read each; expect uncovered paths and
   self-measurement, as both samples showed.
3. **The 23 dormant ones and the 52 owner-named ones.** Not closable by a session. Keep them stated; never reword one to move it.
4. **The 3 that mention an unread head** close only after their owner decision and their switch, so the CI citation is the last
   step of those three, not the first.

By axis the 130 are: **M 49, I 31, D 13, E 11, A 8, H 6, B 5, K 4, J 2, F 1.** M and I hold 62%, so the first pass after the merge
should be an M-and-I pass.

## The 89 MISSING

Measured the same way: **55 of the 89 name an owner decision or an owner question, and 34 name none.** By axis they are
**M 28, E 9, K 8, D 7, G 7, L 7, A 6, H 5, B 3, J 3, C 2, F 2, I 2.** Of the 34 that name nobody's decision, the ones a session
can start on, read from the tracker rather than guessed:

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

1. **The 32 CODED criteria whose own text says "no test".** Write the missing test. No decision from anybody is needed, and this
   is the only large batch in the list with that property.
2. **The 34 MISSING that name no owner decision**, starting with E (the money axis is where a defect costs most) and then D's BNPL
   block, which is the largest genuinely unwritten piece.
3. **The 13 draft-cited CODED criteria that name neither an owner decision nor a dormant switch**, read one at a time. Expect
   uncovered routes and self-measurement rather than a missing CI read.
4. **Never** a documentation-only round. The owner said so in this round's direction, and the rule is now in
   `EXECUTION_STATE.md`. This file is the last documentation this round owes before implementation resumes.

## What this file is not

It is not an approval to merge, not a change to any criterion, and not a count. `count.php` counts; this file points. If a
figure here and a figure from `count.php` disagree, `count.php` is right and this file is stale.
