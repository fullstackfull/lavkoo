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
  `order_item_commissions.currency` still writes the system default over an amount in the storefront's currency
  (it takes the currency of the order's record since 2026-12-22); three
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
  recorded per attempt and idempotent). This is the largest unwritten block in the list. (2026-12-22: the
  platform's half is built and ships off; one provider's adapter and account are what is missing.)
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

---

## Re-measured 2026-12-07, after round 15: the lists above are stale, and what is left is not code

The bullets under "The 89 MISSING" told a session to start on E, D, A, G, F, B and H. Read against the tracker rows
themselves — which are authoritative, as the closing section of this file says — **five of those seven are now wrong**:

| what the list said | what the row says |
|---|---|
| **E** — the admin-cancelled wallet refund, one points rule, points per line, one credit helper | every one of them `OWNER-RESERVED` or an owner decision (E 306 names E04-F10; E 327, E 328, E 370, E 372 are recorded OWNER-RESERVED; E 325 and E 412 are **built and dormant**, waiting on LF-1 and on the policy) |
| **D** — BNPL has no code on any branch | round 15 wrote the platform half; what is left of D 143 is `Convert::default()`, which is **open financial decision 1** |
| **A** — a storefront identity distinct from its country | A 209 is `ARCHITECTURAL, reserved`: a `storefronts` table and a new key across a dozen tables, which cannot be built dormant because the point of it is that the key changes. Nothing is blocked by it while each market is one storefront per country **Built on 2026-12-22, additively and dormant** |
| **F** — a publish in AE not clearing SA's cached theme | the cache half closed in PR 112; the wake half is the **documented-global branch of I1-05**, pinned by `BeaconsThatWakeEveryMarketTest` |
| **B** — auction-module products belonging to one country | `Modules/Auction` is in **no tree of this repository** (`git log --all -- Modules/Auction` is empty), so there is no product, model or query to scope |

Of the 89, the rows that name no owner decision and no person were counted again. **Twenty-three remain, and twenty-one
of them need somebody who is not a session:** a native Arabic reader (I 408, K 296), a device or emulator run (F 142,
J 391, M 709), vendor documentation (H 481), the live seller-version values (K 317), production or a copy of the real
Saudi schema (M 27, M 488, M 857, M 878, M 879, M 993, M 995), a staging environment with its own `APP_KEY` and
outbound sinks (M 330, M 333), or named reviewers and verifiers (M 308, M 538, M 1012, M 1086, M 1298).

**The two a session can close are both the delivery itself:**

- **M 375 — `main`'s own CI is green.** It closes when round 15 reaches `main` and `main`'s run is read.
- **M 378 — no job WAS cancelled by its own ceiling in a run of a current head.** Its row records two jobs cancelled to
  the second on `main` @ `ce536e2a` (`Strict-mode tests, MariaDB 11.4.2` at 110.2 of 110 and `Storefront tests,
  MySQL 8` at 60.3 of 60) and says what follows: *the ceiling raise and the inner bound must reach `main` before any
  claim about its gate means anything.* Round 15 carries both, plus the two splits that gave the belt back by halving
  the suites rather than buying clock. So this closes on the same run, from the same merge.

So "complete the missing features" has a measured answer rather than a longer list: **the implementable ones are
written.** What remains is the owner's answers (above all LF-1 and the financial decisions, which would convert work
that is already built and dormant), a native Arabic reader, one device run, production access, and reviewers. That is
not a round of coding, and no amount of session time converts it.

---

## Corrected 2026-12-16, after rounds 18 to 23: the conclusion above was wrong, and five rounds of code proved it

The section above closes with **"the implementable ones are written"** and **"That is not a round of coding, and no amount of session
time converts it."** Both are false, and what refuted them is not an argument but the work that followed. Between that sentence and
today the programme shipped rounds 18, 19, 20, 21 and 22 into `main`, every one of them code: order panels that wrote any string a
POST carried into `payment_status`; a flat per-product tax charged as a percentage since the first commit; nine app list routes that
answered a 500 to any paging parameter that was not a positive number; `current_stock` written by six paths, four of which flipped its
sign; an admin PDF route that answered 500 on every request because `if ($pdfType = 'invoice')` is an assignment; the app's own
`/api/v1/config` endpoint, which answered 500 on a fresh install at five sites in one method. None of those needed a decision from
anybody.

**Why the reading was wrong, so the mistake is not repeated.** The method was to read what each unmet CRITERION said it was waiting
on, and the criteria were right: those rows really do wait on the owner, a reader, a device, staging or production. The error was
concluding from that that *the codebase* holds no more code work. A criterion is a claim about a requirement of this programme; a
defect in a route nobody had driven is in neither column. Every round since has found its work by reading CODE -- censuses over posted
figures, over refusals one side makes alone, over duplicated pairs, over fixtures against production's schema -- and not by reading the
tracker. **The tracker says what is left to PROVE. It does not say what is left to FIX.**

**The figures.** This file was written against MET 1,540 / CODED 130 / MISSING 89 of 1,759 and its re-measurement against 89 MISSING.
Today `count.php` prints **MET 1,583 / CODED 114 / MISSING 78 of 1,775 criteria across 359 requirements**, 96% in code and 89% proven.
`STATUS.md` carries the current figures and is the one to read; `EXECUTIVE_ASSESSMENT.md` is regenerated from the counter and cannot
disagree with it.

**What replaces this file for the blocked question.** [WHAT-WAITS-ON-SOMEONE-ELSE.md](./WHAT-WAITS-ON-SOMEONE-ELSE.md) is generated
from the tracker on every run and classifies all 192 unmet criteria by what their own text says they wait on, so it cannot go stale the
way this file did twice. The owner's questions themselves stay in
[OWNER_DECISION_REGISTER.md](./OWNER_DECISION_REGISTER.md).

This section corrects this file rather than deleting it: the reading it records was made honestly and the record of how it went wrong
is worth more than a tidy document.
