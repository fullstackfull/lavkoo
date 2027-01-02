# What each merge into `main` rests on

> Written by [`tools/each_approval_precedes_its_work.php`](tools/each_approval_precedes_its_work.php) `--write`, from the history of the
> three repositories and [`tools/data/approvals-and-merges.json`](tools/data/approvals-and-merges.json). Do not edit it by hand.
> `--check` says whether it is current, and `tests/Unit/Ci/EachApprovalPrecedesTheWorkItEnablesTest.php` asks it in CI.

The rule, in [`COLLABORATION.md`](COLLABORATION.md) under "Scope / approvals", is that an approval is committed before the merge it
allows. **This was not always done**, and each row says which of three things the history shows:

- **Written before.** The approval was written down first.
- **Words only.** There was something when the merge was made: a commit message that quotes the owner, or an approval that does not say
  whether it means this merge too. The history cannot show that it was given for this merge and before it.
- **COUNTER-EXAMPLE.** When the work was done or merged, nothing in the three repositories said that it was allowed. An instruction
  that names other work does not say so: the one of 2026-11-24 is for the branch `gcc/development` alone, and allows no merge of
  another branch.

A confirmation written afterwards is worth having. It is no proof of the order, and it is never counted as one here (`axis-m`:1387).

All times are UTC. "First written" is the commit that first put the words down. The date the words carry is not used.

| | Written before | Words only, or in the same commit | COUNTER-EXAMPLE |
|---|---|---|---|
| Approval documents (4) | 4 | 0 | 0 |
| Dated approvals inside other documents (26) | 14 | 8 | 4 |
| Merges into `main` of `lavkoo` (176) | 5 | 129 | 42 |
| Merges into `main` of `lavkooapp` (15) | 5 | 3 | 7 |
| Merges into `main` of `lavkooappseller` (15) | 8 | 2 | 5 |

## The approvals that are documents of their own

| Document | First written | Placed by | Its first work |
|---|---|---|---|
| [`AUTONOMOUS_DEVELOPMENT_CHARTER.md`](AUTONOMOUS_DEVELOPMENT_CHARTER.md) | `26c9c4a8`, 2026-11-12 13:40 | The kind of work it names | `590ed03c`, 2026-11-12 13:49, 9 min after it |
| [`PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md`](PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md) | `e2672cd1`, 2026-11-12 12:57 | The head it cites and the branch it names | `9ff84785`, 2026-11-12 12:58, 33 s after it |
| [`PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md`](PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md) | `4c1fcdb0`, 2026-11-12 13:33 | The head it cites and the branch it names | `23d34097`, 2026-11-12 13:34, 23 s after it |
| [`PHASE0-D01B-LIMITED-AUTHORIZATION.md`](PHASE0-D01B-LIMITED-AUTHORIZATION.md) | `c8b6ed3e`, 2026-11-12 10:55 | The output directory it names | `52055fe4`, 2026-11-12 11:35, 40 min after it |

## The dated approvals inside other documents

Every dated heading of `DECISIONS.md`, `OWNER_DECISION_REGISTER.md` and `STATUS.md` is in one of these two tables, except the reports of
a day's work. A reader chose the commits each approval allowed. The order between them is measured.

| Approval | First written | What the history shows |
|---|---|---|
| [`DECISIONS.md`](DECISIONS.md), "Owner decisions, 2026-11-22" | `0b2d16fe`, 2026-11-22 09:52 | Written 1 h 13 min before `e27c84f3` (GCC-21, stages A and B). |
| [`DECISIONS.md`](DECISIONS.md), "2026-11-23 — Owner decision: per-country wallets" | `5495940d`, 2026-11-23 15:03 | Written 17 h 28 min before `5694ae6b` (E-07, balances carried into one market's accounts). Dormant tables and readers for such accounts were written before it, on feature branches the charter allows. |
| [`DECISIONS.md`](DECISIONS.md), "2026-11-24 — Owner decision: the master storefront switch" | `16807f5e`, 2026-11-24 13:39 | Written 17 min before `0904fc6e` (A1-02, the check against legacy mode with a second market live). |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-19 — Owner decision: the five of the closure report" | `8e199344`, 2026-12-20 00:18 | Written 28 min before `f6e562d3` (decision 37, eleven criteria restated), 35 min before `dcb04795` (decisions 1 and 46 recorded). No order to read in `8e199344` (decision 56, nine criteria withdrawn), the commit that wrote it down. Decision 40, branch protection, is an administrator's act and has left no commit. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — Owner decision: GCC-20 level 2 only" | `d35279fb`, 2026-12-20 01:49 | Written 11 h 34 min before `870c4eb8` (slice L2-1), 12 h 5 min before `9608c851` (slice L2-2), 12 h 36 min before `53c26e24` (slice L2-3), 12 h 52 min before `212897f9` (slice L2-4), 13 h 9 min before `ce8f5fc6` (slice L2-5), 13 h 52 min before `c0f75361` (slice L2-6). No order to read in `d35279fb` (level 2 can be granted, and buys nothing yet), the commit that wrote it down. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — The owner DELEGATED list C" | `996a3145`, 2026-12-20 23:27 | Written 49 min before `14a089cf` (the first ruling carried into code: what a payment is worth). |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "0a. ANSWERED — round 21 may be merged into main" | `d6ab662b`, 2026-12-15 08:08, in its message. Here only by `79e4de1a`, 2026-12-15 08:15 | No order to read in `d6ab662b` (the merge of pull request 230), the commit that wrote it down. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "0c. ANSWERED — round 22 may be merged into main" | `07699b5a`, 2026-12-16 05:59, in its message. Here only by `4b6dd846`, 2026-12-16 23:52 | No order to read in `07699b5a` (the merge of pull request 231), the commit that wrote it down. The two disagree on the day of the answer: the heading says 2026-12-15 and the merge 2026-12-16. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "0d. ANSWERED — "ادمج عند الأخضر": round 23 may be merged into main" | `4b6dd846`, 2026-12-16 23:52 | **COUNTER-EXAMPLE.** Written down 34 min after `1684e835` (the merge of pull request 232). The section says that the question was put and answered before the merge. Nothing written before the merge says so. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "ANSWERED 2026-12-19 — the nine criteria whose subject no longer exists" | `8e199344`, 2026-12-20 00:18 | No order to read in `8e199344` (nine criteria withdrawn), the commit that wrote it down. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "2a. ANSWERED — "Move them all"" | `78422104`, 2026-12-15 11:08 | No order to read in `78422104` (33 translation keys), the commit that wrote it down. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "2b. ANSWERED — "Move them all" again" | `b7e6cbef`, 2026-12-15 13:19 | No order to read in `b7e6cbef` (47 translation keys), the commit that wrote it down. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "2c. ANSWERED — "Move them all", a third time" | `ea0f0e6e`, 2026-12-15 17:43 | No order to read in `ea0f0e6e` (5 translation keys), the commit that wrote it down. |
| [`STATUS.md`](STATUS.md), "2026-11-24 — One branch, merged into main after its tests" | `2b595171`, 2026-11-24 15:43 | Written 1 h 30 min before `583a5526` (the first stage merged after it). |
| [`EXECUTION_STATE.md`](EXECUTION_STATE.md), "Owner decisions taken (do not re-ask)" | `29493cf2`, 2026-11-24 22:13 | Written 17 h 42 min before `ffa1efdc` (A1-17, a broadcast on its own market's topic), 17 h 58 min before `410f8c59` (F-13, a market's own name and logos), 22 h 16 min before `00d2ec58` (I2-09, the sale gate at the three tills). Read here for the six decisions first written on 2026-11-24. A1-02 is placed under its own heading in `DECISIONS.md`. A1-03 carries out GCC-19 of that file, and its work (`998257be`) was there before these words. E-02 has no work yet. |
| [`EXECUTION_STATE.md`](EXECUTION_STATE.md), "Taken 2026-11-26, on the five-track round's findings" | `02bc3d14`, 2026-11-26 11:27 | Written 49 min before `203c1051` (a coupon's limits, inside the order's own transaction), 49 min before `75636aa5` (a percentage coupon, judged by its share of the total), 26 min before `5931ae7a` (the order-status push, after the order's own commit), 25 min before `5fe734b5` (a market's redirects for search engines), 38 min before `de925a1c` (the proofs of the stop that redirects). `STATUS.md` reports these five as implemented. The stop that redirects was already on the round's branch (`0a74c4e8`), and the decision accepted it on condition of the proofs. |
| [`2026-12-06-ROUND-14-MERGE-HANDOFF.md`](handoffs/2026-12-06-ROUND-14-MERGE-HANDOFF.md), "Pre-approval to merge into main once the final gates pass." | `f7410ccd`, 2026-12-06 13:14 | Written 7 h 27 min before `7df7b0f0` (the merge of pull request 219). The branch was squashed, so on `main` the words arrive with the merge itself. They were first written on the branch. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-24 — Owner decision: the fifteen that close the development" | `c92ec28f`, 2026-12-24 15:42, in its message. Here only by `eb2b07f1`, 2026-12-24 18:58 | Written 36 min before `499407d0` (Tabby and Tamara, by each company's own account), 43 min before `b874bf32` (an order through both of them), 1 h 7 min before `65df1d24` (what each provider agreed to, on the company's account), 1 h 29 min before `80930911` (the currency of a payment), 1 h 56 min before `a4e170ac` (each company's own invoice numbers), 2 h 38 min before `ebcaee73` (how long each record is kept, and a trail nobody changes), 2 h 38 min before `bb1b7f9b` (a second factor for the panel's highest role), 2 h 38 min before `3518eaf6` (what MTN Cash and Paymera answer is checked), 2 h 39 min before `7adb0eb6` (no private key is served), 2 h 51 min before `b1cbef0d` (every call out checks who it speaks to). No order to read in `c92ec28f` (the market served first moves, and no record with it), the commit that wrote it down. The message came before all of it. Its words were first written in the message of the first commit; the record in `DECISIONS.md` was written the same evening, after the code. |
| [`DECISIONS.md`](DECISIONS.md), "What was merged on 2026-12-24, on whose word" | `eb2b07f1`, 2026-12-24 18:58 | **COUNTER-EXAMPLE.** Written down 4 h 4 min after `244443a3` (the first of the thirty merges, pull request 233), 4 h 1 min after `13699359` (the last of them, pull request 262). The owner's words came before the merges, in the conversation. Nothing written in the repository before the merges says so. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-25 — GCC-20 level 2: daily management of the platform" | `54892400`, 2026-12-25 19:10, in its message. Here only by `c03b7165`, 2026-12-25 20:04 | Written 54 min before `62889a63` (nineteen capabilities, a limit on acts), 54 min before `4c28f99f` (the routes and what stands behind them). The message came before the work. Its words were first written in the message of the commit that classed it; the record in `DECISIONS.md` was written the same evening, after the code. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-26 — Owner decisions: the six questions of the final report" | `03cba1ed`, 2026-12-26 10:50 | Written 41 min before `64ef7884` (F-045, the decimals of each currency), 24 min before `4a815f8e` (F-046, who pays for a discount), 1 h 27 min before `f26ed2c0` (F-047, the cost of a product stays with its shop), 1 h 3 min before `14778a42` (F-048, what the acts of the phone stand on). The message came before the work, in the conversation. It was written into the record in 03cba1ed, before the first of these commits. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-26 — The owner's three answers on the "invite a friend" discount" | `3f7d6ce9`, 2026-12-26 15:58 | **COUNTER-EXAMPLE.** Written down 14 min after `0d50dba1` (the referral discount as a coupon the platform pays), 14 min after `ef2e6835` (an edited order keeps its referral discount). The answer came in the conversation, before the work; the record was written with the code or after it, on the same day. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-26 — The owner's answer on the customer's delivery code" | `76ca1f22`, 2026-12-26 17:33 | No order to read in `76ca1f22` (a rider finishes an order with the customer's code), the commit that wrote it down. The answer came in the conversation, before the work; the record was written with the code or after it, on the same day. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-26 — "Fix all of them": what the owner's answer changes" | `9d7a4aa2`, 2026-12-26 19:10 | **COUNTER-EXAMPLE.** Written down 30 min after `8abae13c` (the twelve faults still open). The answer came in the conversation, before the work; the record was written with the code or after it, on the same day. |
| [`DECISIONS.md`](DECISIONS.md), "2027-01-02 — The owner agrees to the lines of the lists, the new checks and the merge" | `5ddfc5b5`, 2027-01-02 02:26 | Written 1 s before `d9a27abe` (the lines of the lists and the two groups of checks). The merge it allows comes after it. |
| [`DECISIONS.md`](DECISIONS.md), "2027-01-02 — The owner agrees to the lines of four more lists" | `d233b3fd`, 2027-01-02 11:46 | No order to read in `d233b3fd` (the lines of the four lists), the commit that wrote it down. The answer came in the conversation, before the work; the record was written with the lines, in one change. |

### Listed, because the history cannot place them

| Heading or sentence | First written | Why |
|---|---|---|
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — Decision 37 carried out" | `f6e562d3`, 2026-12-20 00:46 | Reports how an approval of 2026-12-19 was carried out. It approves nothing of its own; the work is placed under that approval. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — Decision 1 carried out" | `dcb04795`, 2026-12-20 00:53 | Reports how an approval of 2026-12-19 was carried out. It approves nothing of its own; the work is placed under that approval. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — Decision 46 carried out" | `dcb04795`, 2026-12-20 00:53 | Reports how an approval of 2026-12-19 was carried out. It approves nothing of its own; the work is placed under that approval. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — Owner decision: the structure-and-data copy is authorised" | `8652ad7a`, 2026-12-20 01:11 | What it allows is a copy on a disposable host. That leaves no commit in any of the three repositories, so the history cannot place it. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — GCC-20's write levels: the groundwork is done" | `1ce14714`, 2026-12-20 01:25 | Says that no class was named, so it approves nothing. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — GCC-20 level 2, slice L2-1" | `870c4eb8`, 2026-12-20 13:24 | Reports one slice of the work that the owner's decision on level 2 allows. It approves nothing of its own; the slice is placed under that decision. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — GCC-20 level 2, slice L2-2" | `9608c851`, 2026-12-20 13:55 | Reports one slice of the work that the owner's decision on level 2 allows. It approves nothing of its own; the slice is placed under that decision. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — GCC-20 level 2, slice L2-3" | `53c26e24`, 2026-12-20 14:26 | Reports one slice of the work that the owner's decision on level 2 allows. It approves nothing of its own; the slice is placed under that decision. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — GCC-20 level 2, slice L2-4" | `212897f9`, 2026-12-20 14:41 | Reports one slice of the work that the owner's decision on level 2 allows. It approves nothing of its own; the slice is placed under that decision. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — GCC-20 level 2, slice L2-5" | `ce8f5fc6`, 2026-12-20 14:59 | Reports one slice of the work that the owner's decision on level 2 allows. It approves nothing of its own; the slice is placed under that decision. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-20 — GCC-20 level 2, slice L2-6" | `c0f75361`, 2026-12-20 15:41 | Reports one slice of the work that the owner's decision on level 2 allows. It approves nothing of its own; the slice is placed under that decision. |
| [`DECISIONS.md`](DECISIONS.md), "Security decision — the fate of the 23 explicit P0 ids" | `336c7b0d`, 2026-12-21 06:36 | A decision taken under the delegation of 2026-12-20 and not an approval by the owner. Its date is the delegation's, which is placed above. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-22 — Decisions that stood in two other files" | `59af5e6f`, 2026-12-22 12:56 | Says itself that nothing in it was decided on that day. Each part of the copy is listed by its own date. |
| [`DECISIONS.md`](DECISIONS.md), "The owner's, recorded on 2026-11-24" | `59af5e6f`, 2026-12-22 12:56 | A copy, made on 2026-12-22, of what `EXECUTION_STATE.md` has held since 2026-11-24. The decisions are placed there, by the words that were written first. |
| [`DECISIONS.md`](DECISIONS.md), "The owner's, of 2026-11-26, on the findings of the five-track round" | `59af5e6f`, 2026-12-22 12:56 | A copy, made on 2026-12-22, of what `EXECUTION_STATE.md` has held since 2026-11-26. The decisions are placed there, by the words that were written first. |
| [`DECISIONS.md`](DECISIONS.md), "Taken under the charter on 2026-12-19" | `59af5e6f`, 2026-12-22 12:56 | Decisions taken under the charter and not approvals by the owner. The charter is an approval document of its own and is placed among those. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "0b. ANSWERED — a draft pull request is to be prepared for round 22" | `66bdb77c`, 2026-12-15 18:48 | What it allows is opening one draft pull request, which is no commit. Pull request 231 was opened from `66bdb77c`, the commit that first wrote this answer down. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "ANSWERED 2026-12-19 — the eleven criterion restatements" | `f6e562d3`, 2026-12-20 00:46 | The same answer as decision 37 of the five in `DECISIONS.md`, where it was written first and is placed. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "2d. OPEN — two sentences" | `67ddefc1`, 2026-12-18 07:21 | An open question: nothing is approved. |
| [`STATUS.md`](STATUS.md), "2026-11-12 — GCC-20 new owner request" | `14796795`, 2026-11-11 23:49 | Says itself that no application code change is authorised, so it approves nothing. |
| [`STATUS.md`](STATUS.md), "2026-11-12 — Owner approved standing autonomous branch development" | `c5c04b7b`, 2026-11-12 13:41 | Points to `AUTONOMOUS_DEVELOPMENT_CHARTER.md`, which is an approval document of its own and is placed among those. |
| [`STATUS.md`](STATUS.md), "a pointer, by the owner's decision of 2026-11-19" | `31f8046e`, 2026-11-19 21:20 | Says that part of the work is tracked outside these repositories. What it allowed is not here to be read. |
| [`DECISIONS.md`](DECISIONS.md), "The panel's highest role signs in with a second factor" | `eb2b07f1`, 2026-12-24 18:58 | Reports how a part of the owner's decisions of that day was carried out. It approves nothing of its own; the work is placed under them. |
| [`DECISIONS.md`](DECISIONS.md), "2026-12-26 — How decision 2 is carried out: who pays for a discount" | `616968a5`, 2026-12-26 11:51 | Says how decision 2 of the same day is carried out. The approval is that decision, and it is placed there. |
| [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), "0. Nothing here waits for an answer to build with" | `eb2b07f1`, 2026-12-24 18:58 | Says where each question of the register stands. The answers are in `DECISIONS.md` and are placed there. |

## Merges into `main` of `lavkoo`

The earlier merges of this `main`, the last of them on 2026-11-11 (`f61939f8`), are older than the first approval in the repository (`c8b6ed3e`, 2026-11-12). On `main` itself, 39 commits were made between the first of these and the last. They are no merges and are not judged here.

| Merges | Landed | What they rest on |
|---|---|---|
| `ebe35e87` to `fb7753af`, 4 of them | 2026-11-23 08:39 to 2026-11-23 11:42 | **COUNTER-EXAMPLE.** No message and no document written before them names an approval. `DECISIONS.md` had repeated the day before that nothing merges into `main` without the owner's own (`0b2d16fe`), and the first word quoted is in `28e2cf5e`, hours later and about other work. |
| `28e2cf5e` to `a6af5b6f`, 3 of them | 2026-11-23 15:08 to 2026-11-23 15:09 | **Words only.** Their own messages: "owner's instruction to land the ready work now". Item 4 of the decision on per-country wallets, written five minutes before the first of these (`5495940d`), also lets independent fixes merge once their required tests pass. The messages do not name it. |
| `90cee361` to `b3d55343`, 2 of them | 2026-11-23 15:32 to 2026-11-23 15:35 | **Words only.** The message of `28e2cf5e`, which was on `main` before them: "owner's instruction to land the ready work now". The same item 4 (`5495940d`) was written before these too, and their messages do not name it. |
| `32b90e98` | 2026-11-23 16:34 | **COUNTER-EXAMPLE.** It merged E-05, which `DECISIONS.md` had held back by name an hour and a half before (`5495940d`, item 3 of the per-country wallets), until it agreed with that decision. The message names no release of the hold, the words of `cf53814e` came after it, and the test cases the decision named were replaced on the next day by `9d603e12`. The wallet of a country with its own currency stayed closed throughout. |
| `02860395` to `ab1ff040`, 117 of them | 2026-11-23 16:54 to 2026-11-23 17:50 | **Words only.** The message of `cf53814e`, which was on `main` before them: "Owner's final decision: every real piece of work goes into main". The same message lets what fails be repaired after the assembly. That is wider than item 4 of `5495940d`, by which a fix merges once its required tests pass. |
| `d55b4646` to `a7769f5f`, 5 of them | 2026-11-24 08:59 to 2026-11-24 14:56 | **Words only.** The message of `cf53814e`, which was on `main` before them: "Owner's final decision: every real piece of work goes into main". That was said about the assembly of the day before. The instruction of 2026-11-24 in `STATUS.md`, that each tested stage is merged, was written down only after the last of these (`2b595171`, 15:43). |
| `583a5526` to `dabad3b1`, 2 of them | 2026-11-24 17:13 to 2026-11-24 17:14 | **Written before.** [`STATUS.md`](STATUS.md), "2026-11-24 — One branch, merged into main after its tests", first written by `2b595171`, 1 h 30 min before the first of them. The instruction is for a TESTED stage, and no CI run shows that these were: GitHub lists none for the heads they merged (`e8cf6e38`, `487b0eac`). The first message says that run 651 was cancelled and claims local runs, the second claims one directory. The runs on `main` after them, 652 and 653, failed. The second merge put back, a minute later, a test file the first had lost. |
| `ca4f68e0` to `ce536e2a`, 2 of them | 2026-11-24 22:54 to 2026-11-25 09:40 | **Written before.** [`STATUS.md`](STATUS.md), "2026-11-24 — One branch, merged into main after its tests", first written by `2b595171`, 7 h 10 min before the first of them. |
| `7df7b0f0` | 2026-12-06 20:42 | **Written before.** [`2026-12-06-ROUND-14-MERGE-HANDOFF.md`](handoffs/2026-12-06-ROUND-14-MERGE-HANDOFF.md), "Pre-approval to merge into main once the final gates pass.", first written by `f7410ccd`, 7 h 27 min before it. |
| `dd06beaa` to `8feba418`, 2 of them | 2026-12-07 11:55 to 2026-12-07 16:51 | **COUNTER-EXAMPLE.** They came from branches of their own, which the instruction of 2026-11-24 does not cover. Their messages name no approval, and the descriptions of pull requests 221 and 225 call each a draft ("Draft, deliberately", "Still a draft"). |
| `6e6d4ea4` | 2026-12-08 09:05 | **COUNTER-EXAMPLE.** The description of its pull request, 226, says "Draft, and not a request to merge", that the charter keeps merging to `main` outside what a session may do, and that its money paths want a finance and a security review before any merge. The merge's message names no approval and no review. It came from a branch of its own, which the instruction of 2026-11-24 does not cover. |
| `93551da3` | 2026-12-08 20:01 | **COUNTER-EXAMPLE.** It came from a branch of its own, which the instruction of 2026-11-24 does not cover. Neither its message nor the description of pull request 227 names an approval. |
| `47b612a9` | 2026-12-13 09:31 | **COUNTER-EXAMPLE.** It came from a branch of its own, which the instruction of 2026-11-24 does not cover. Its message names no approval, and the description of pull request 228 ends "Draft: for owner review". Run 1119 on its head (49072485470) had ended two hours before with seven failing test jobs. Three handoffs of 2026-12-12 and 2026-12-13 speak of a "standing pre-approval" and quote none; the only one written down is that of round 14. |
| `1a47e320` | 2026-12-14 22:25 | **COUNTER-EXAMPLE.** It came from a branch of its own, which the instruction of 2026-11-24 does not cover. Neither its message nor the description of pull request 229 names an approval. The handoffs that speak of a "standing pre-approval" quote none, and on the next day the register said that it held no pre-approval of any kind (section 0a). |
| `d6ab662b` | 2026-12-15 08:08 | **Words only.** Its own message: "Merged on the owner's authorization of 2026-12-15". |
| `07699b5a` | 2026-12-16 05:59 | **Words only.** Its own message: "Merged on the owner's authorization of 2026-12-16". |
| `1684e835` | 2026-12-16 23:17 | **COUNTER-EXAMPLE.** Its message names no approval, and the description of pull request 232 still said that merging it needs the owner's separate word. The register dates the answer to the same day, and that was first written after the merge (section 0d). |
| `244443a3` to `13699359`, 30 of them | 2026-12-24 14:53 to 2026-12-24 14:56 | **COUNTER-EXAMPLE.** Their messages name no approval. The owner's words of 2026-12-24 («ادمج انت واعمل فحص واحد اخير», «الدمج بلمين ما بينشر بس ادمج انت مثل ما حكيتلك») came before the first of them, in the conversation, and were first written down after the last, in `DECISIONS.md`. |

### Each of them

| Merge | Landed | Subject | Rests on |
|---|---|---|---|
| `ebe35e87` | 2026-11-23 08:39 | merge(gcc): the backend integration branch into main | **COUNTER-EXAMPLE** |
| `a75ee775` | 2026-11-23 09:12 | merge(gcc): the staff country-scope rule for the route the product-identity lane added | **COUNTER-EXAMPLE** |
| `66d2b805` | 2026-11-23 11:16 | merge(gcc): resetting a rate limit means emptying the store the counters moved to | **COUNTER-EXAMPLE** |
| `fb7753af` | 2026-11-23 11:42 | merge(gcc): the orders table of the address fixture gives itself ids, as production does | **COUNTER-EXAMPLE** |
| `28e2cf5e` | 2026-11-23 15:08 | merge(gcc): a storefront's legal texts come back in the configured order (closes main's only red job) | words only |
| `aa812101` | 2026-11-23 15:08 | merge(gcc): restore the money-under-a-race proof of the wallet top-up fix | words only |
| `a6af5b6f` | 2026-11-23 15:09 | merge(gcc): the tills refuse an over-sell instead of absorbing it (E-11 base) | words only |
| `90cee361` | 2026-11-23 15:32 | merge(gcc): the till server total and the money-rounding fix (E-11) | words only |
| `b3d55343` | 2026-11-23 15:35 | merge(gcc): the markets a seller and a seller staff member may use (K-09, off by default) | words only |
| `32b90e98` | 2026-11-23 16:34 | merge(gcc): the wallet and loyalty ledger attribution (E-05), on main's guarded writers | **COUNTER-EXAMPLE** |
| `02860395` | 2026-11-23 16:54 | merge(gcc): the legal entity registry (GCC-13) | words only |
| `2b196c25` | 2026-11-23 16:58 | merge(gcc): one selling company per order (D1-02) | words only |
| `9ac403eb` | 2026-11-23 17:01 | merge(gcc): one selling company per point-of-sale receipt (D1-02) | words only |
| `1314ea3e` | 2026-11-23 17:06 | merge(gcc): per-company payment gateway accounts (GCC-19, D2-07) | words only |
| `bb04309b` | 2026-11-23 17:06 | merge(gcc): one confirmation address per payment (GCC-21, D2-07) | words only |
| `427bb0c3` | 2026-11-23 17:08 | merge(gcc): a refund goes back through the account that took the payment (D2-07) | words only |
| `8e55f170` | 2026-11-23 17:19 | merge(gcc): the one-locked-writer wallet work, without losing what main grew since | words only |
| `fc5c15cb` | 2026-11-23 17:22 | merge(security): the admin search module filter, which main already carries | words only |
| `5f4c656b` | 2026-11-23 17:24 | merge(gcc): gcc/fix-referral-first-order-notification, whose work main already carries | words only |
| `e775fa30` | 2026-11-23 17:24 | merge(gcc): gcc/p0-admin-signin-guards, whose work main already carries | words only |
| `4d7f549c` | 2026-11-23 17:24 | merge(gcc): gcc/p0-branch-protection-draft, whose work main already carries | words only |
| `21a2f270` | 2026-11-23 17:24 | merge(gcc): gcc/p0-ci-every-test-directory-on-a-real-engine, whose work main already carries | words only |
| `9eb7b198` | 2026-11-23 17:24 | merge(gcc): gcc/p0-coupon-use-count-strict-sql, whose work main already carries | words only |
| `edf5aa4b` | 2026-11-23 17:24 | merge(gcc): gcc/p0-discovery-test-calendar-independent, whose work main already carries | words only |
| `28941c8c` | 2026-11-23 17:24 | merge(gcc): gcc/p0-order-owner-is-guest-scope, whose work main already carries | words only |
| `d5b8323e` | 2026-11-23 17:24 | merge(gcc): gcc/p0-remove-duplicate-payment-routing, whose work main already carries | words only |
| `a8219971` | 2026-11-23 17:24 | merge(gcc): gcc/p0-saudi-golden-responses, whose work main already carries | words only |
| `adf079f2` | 2026-11-23 17:24 | merge(gcc): gcc/p0-seller-v2-refund-approved-gate, whose work main already carries | words only |
| `4072c5be` | 2026-11-23 17:24 | merge(gcc): gcc/p0-stop-logging-one-time-codes, whose work main already carries | words only |
| `f2dadbbe` | 2026-11-23 17:24 | merge(gcc): gcc/p0-vendor-withdraw-close-post, whose work main already carries | words only |
| `d4bbdc3e` | 2026-11-23 17:24 | merge(gcc): gcc/p1-coupon-behaviour-pins, whose work main already carries | words only |
| `87a89d2c` | 2026-11-23 17:24 | merge(gcc): gcc/p1-wallet-reconcile-command, whose work main already carries | words only |
| `f8b2e030` | 2026-11-23 17:24 | merge(gcc): gcc/security-admin-profile-idor, whose work main already carries | words only |
| `f1ad0399` | 2026-11-23 17:24 | merge(gcc): gcc/security-customer-web-account-takeover, whose work main already carries | words only |
| `df3ca41b` | 2026-11-23 17:24 | merge(gcc): gcc/security-rest-existing-account-check, whose work main already carries | words only |
| `e6d77753` | 2026-11-23 17:24 | merge(gcc): gcc/security-seller-password-reset, whose work main already carries | words only |
| `8674ed8f` | 2026-11-23 17:24 | merge(gcc): gcc/security-vendor-shop-idor, whose work main already carries | words only |
| `288b518f` | 2026-11-23 17:25 | merge(gcc): the wallet balance writers guard, whose work main already carries (E-03) | words only |
| `66358d61` | 2026-11-23 17:27 | merge(security): seller product ownership, with main's stronger gates kept | words only |
| `4161c910` | 2026-11-23 17:27 | merge(security): the auction AI and barcode sheet work, which main already carries | words only |
| `55599dc2` | 2026-11-23 17:28 | merge(security): the upload extension hardening, which main already carries | words only |
| `e38ac1b0` | 2026-11-23 17:29 | merge(security): the digital files private disk work, which main already carries | words only |
| `49e3732f` | 2026-11-23 17:33 | merge(gcc): the theme delivery cache key tells the two apps apart | words only |
| `60981e89` | 2026-11-23 17:33 | merge(gcc): gcc/p0-admin-coupon-translation-key, whose work main already carries | words only |
| `4a46c56d` | 2026-11-23 17:33 | merge(gcc): gcc/p0-api-edit-order-due-payment-ownership, whose work main already carries | words only |
| `59cb2910` | 2026-11-23 17:33 | merge(gcc): gcc/p0-embedded-customer-without-balances, whose work main already carries | words only |
| `34fcfc1a` | 2026-11-23 17:33 | merge(gcc): gcc/p0-missing-message-keys, whose work main already carries | words only |
| `89bcc4f4` | 2026-11-23 17:33 | merge(gcc): gcc/p0-report-pagination-stable-order, whose work main already carries | words only |
| `0d4c1b82` | 2026-11-23 17:33 | merge(gcc): gcc/p0-saudi-baseline-ci-job, whose work main already carries | words only |
| `ef059ce8` | 2026-11-23 17:33 | merge(gcc): gcc/p0-saudi-wallet-characterization, whose work main already carries | words only |
| `d83fd463` | 2026-11-23 17:33 | merge(gcc): gcc/p0-seller-admin-permission-characterization, whose work main already carries | words only |
| `ab59e53e` | 2026-11-23 17:33 | merge(gcc): gcc/p0-stock-holds-characterization, whose work main already carries | words only |
| `f4518fbf` | 2026-11-23 17:33 | merge(gcc): gcc/p0-test-empty-real-database, whose work main already carries | words only |
| `4a6b84a5` | 2026-11-23 17:33 | merge(gcc): gcc/p0-wallet-checkout-pos-boundary-tests, whose work main already carries | words only |
| `f6b5e917` | 2026-11-23 17:33 | merge(gcc): gcc/p0-wallet-overdraft-guard, whose work main already carries | words only |
| `75de90a2` | 2026-11-23 17:33 | merge(gcc): gcc/p1-commission-and-ledger-per-line, whose work main already carries | words only |
| `bdbdcf7a` | 2026-11-23 17:33 | merge(gcc): gcc/p1-payment-currency-never-usd-by-accident, whose work main already carries | words only |
| `855dbb98` | 2026-11-23 17:33 | merge(gcc): gcc/p1-saudi-literals-guard, whose work main already carries | words only |
| `db54ceed` | 2026-11-23 17:33 | merge(gcc): gcc/security-admin-handler-allowlists, whose work main already carries | words only |
| `e00215cc` | 2026-11-23 17:33 | merge(gcc): gcc/security-blog-unpublished-posts, whose work main already carries | words only |
| `9dacc363` | 2026-11-23 17:33 | merge(gcc): gcc/p0-checkout-stock-tests, whose work main already carries | words only |
| `95ea92e7` | 2026-11-23 17:33 | merge(gcc): gcc/p0-paymera-callback-security, whose work main already carries | words only |
| `561b4f5a` | 2026-11-23 17:33 | merge(gcc): the referral reward characterization tests | words only |
| `e53e092c` | 2026-11-23 17:34 | merge(gcc): p0-web-due-payment-authorization, whose work main already carries | words only |
| `5f0f5fde` | 2026-11-23 17:34 | merge(gcc): p0-loyalty-balance-lock, whose work main already carries | words only |
| `736487dc` | 2026-11-23 17:34 | merge(gcc): p1-remove-order-debug-file, whose work main already carries | words only |
| `25cfd99b` | 2026-11-23 17:34 | merge(gcc): the trusted request identity, which main already carries | words only |
| `b0c412b0` | 2026-11-23 17:35 | merge(gcc): the payment hook state fix, which main already carries | words only |
| `8bc91560` | 2026-11-23 17:35 | merge(gcc): gcc/p1-public-payment-endpoints-rate-limited, whose work main already carries | words only |
| `3fc31a97` | 2026-11-23 17:35 | merge(gcc): gcc/security-business-page-unpublished, whose work main already carries | words only |
| `69f7e8c7` | 2026-11-23 17:35 | merge(gcc): gcc/security-cart-update-variation-owner, whose work main already carries | words only |
| `e77fbcdb` | 2026-11-23 17:35 | merge(gcc): gcc/p0-saudi-baseline-ci, whose work main already carries | words only |
| `0cb33c22` | 2026-11-23 17:35 | merge(gcc): gcc/p0-seller-order-scoping, whose work main already carries | words only |
| `6c468397` | 2026-11-23 17:35 | merge(gcc): gcc/p0-wallet-currency-consistent-debit, whose work main already carries | words only |
| `9273776c` | 2026-11-23 17:35 | merge(gcc): gcc/p1-legacy-behaviour-pins, whose work main already carries | words only |
| `43abb9e4` | 2026-11-23 17:35 | merge(gcc): gcc/p1-order-tax-rows-per-line, whose work main already carries | words only |
| `ce0f4805` | 2026-11-23 17:35 | merge(gcc): gcc/p1-paymob-saudi-baseline-pinned, whose work main already carries | words only |
| `60b70783` | 2026-11-23 17:35 | merge(gcc): gcc/p1-order-notifications-per-storefront, whose work main already carries | words only |
| `83c7f3f0` | 2026-11-23 17:35 | merge(gcc): gcc/p0-rma-receive-idempotency, whose work main already carries | words only |
| `bf251cb2` | 2026-11-23 17:35 | merge(gcc): gcc/p0-wallet-debit-result-handling, whose work main already carries | words only |
| `da64512c` | 2026-11-23 17:35 | merge(gcc): gcc/p0-wallet-withdraw-boundary-tests, whose work main already carries | words only |
| `6a09a7ee` | 2026-11-23 17:35 | merge(gcc): gcc/p1-gateway-registry-consistency, whose work main already carries | words only |
| `75cd42c5` | 2026-11-23 17:35 | merge(gcc): gcc/p0-loyalty-refund-characterization, whose work main already carries | words only |
| `6766d29f` | 2026-11-23 17:35 | merge(gcc): gcc/p0-wallet-loyalty-ci-coverage, whose work main already carries | words only |
| `eef014c8` | 2026-11-23 17:35 | merge(gcc): gcc/security-admin-module-any-of, whose work main already carries | words only |
| `9504e439` | 2026-11-23 17:36 | merge(gcc): gcc/p1-storefront-legal-pages, whose work main already carries | words only |
| `453ff841` | 2026-11-23 17:36 | merge(gcc): the POS wallet atomicity work, which main already carries | words only |
| `f65716f9` | 2026-11-23 17:36 | merge(gcc): p0-coupon-minimum-boundary, whose work main already carries | words only |
| `37834539` | 2026-11-23 17:36 | merge(gcc): the storefront tax setup test support | words only |
| `0ac4ffce` | 2026-11-23 17:37 | merge(gcc): p1-storefront-legal-review, whose work main already carries | words only |
| `39c1c5f5` | 2026-11-23 17:37 | merge(gcc): the one-currency settlement work, which main already carries | words only |
| `61eda1a6` | 2026-11-23 17:38 | merge(gcc): gcc/p0-pos-wallet-server-total, whose work main already carries | words only |
| `7e3a0fa5` | 2026-11-23 17:38 | merge(gcc): gcc/p0-referral-reward-idempotency, whose work main already carries | words only |
| `41d0bcc2` | 2026-11-23 17:38 | merge(gcc): gcc/p1-storefront-lifecycle, whose work main already carries | words only |
| `21634c7a` | 2026-11-23 17:38 | merge(gcc): gcc/p1-order-answer-market, whose work main already carries | words only |
| `4cb2c15b` | 2026-11-23 17:38 | merge(gcc): gcc/p0-wallet-seller-withdraw-scoping, whose work main already carries | words only |
| `1fe2a2d3` | 2026-11-23 17:38 | merge(gcc): gcc/p1-notification-stop-pins, whose work main already carries | words only |
| `509675a3` | 2026-11-23 17:38 | merge(gcc): gcc/p1-order-writers-gate-list, whose work main already carries | words only |
| `8274b1c8` | 2026-11-23 17:38 | merge(gcc): gcc/p1-stop-mode-pins, whose work main already carries | words only |
| `b6cb9490` | 2026-11-23 17:38 | merge(gcc): gcc/security-review-scope-segments, whose work main already carries | words only |
| `3690d26f` | 2026-11-23 17:38 | merge(gcc): gcc/security-seller-self-approval, whose work main already carries | words only |
| `67a0701f` | 2026-11-23 17:38 | merge(gcc): gcc/p1-marketing-stop-registry, whose work main already carries | words only |
| `d380ee1c` | 2026-11-23 17:38 | merge(gcc): gcc/p1-legal-text-publisher, whose work main already carries | words only |
| `8ae96f1a` | 2026-11-23 17:38 | merge(gcc): gcc/p1-platform-admin-grants-audit, whose work main already carries | words only |
| `a810d52c` | 2026-11-23 17:38 | merge(gcc): gcc/p1-storefront-admin-screens, whose work main already carries | words only |
| `7dfbc6d4` | 2026-11-23 17:38 | merge(gcc): gcc/p1-legal-versus-operating-rules, whose work main already carries | words only |
| `a0396cea` | 2026-11-23 17:39 | merge(gcc): the coupon form money work, which main already carries | words only |
| `a4ef06aa` | 2026-11-23 17:39 | merge(gcc): security-social-login-confirmation, whose work main already carries | words only |
| `494cb4e1` | 2026-11-23 17:40 | merge(gcc): the market wallet and loyalty accounts work (GCC-15) | words only |
| `24858675` | 2026-11-23 17:40 | merge(gcc): p1-theme-banner-folder-and-identity, whose work main already carries | words only |
| `1d9e2e71` | 2026-11-23 17:41 | merge(gcc): the route parity guard, and staff country scoping on the admin till | words only |
| `100c1f23` | 2026-11-23 17:41 | merge(gcc): the v3 POS paid-amount guard, which main already carries in a stronger form | words only |
| `e8e86b2b` | 2026-11-23 17:41 | merge(gcc): the customer password reset work, which main already carries | words only |
| `33af99f2` | 2026-11-23 17:43 | merge(gcc): gcc/release/security-integration, whose work main already carries | words only |
| `f6594603` | 2026-11-23 17:43 | merge(gcc): gcc/p1-staff-scope-reports, whose work main already carries | words only |
| `dce25cf7` | 2026-11-23 17:43 | merge(gcc): gcc/release/security-gcc-integration-ci, whose work main already carries | words only |
| `283c77e3` | 2026-11-23 17:43 | merge(gcc): gcc/release/security-hotfix-stage0, whose work main already carries | words only |
| `be618cf1` | 2026-11-23 17:45 | merge(gcc): ledger attribution reaches the referral and trait wallet writers (E-05) | words only |
| `bd41ecfb` | 2026-11-23 17:46 | merge(gcc): merge-pos-over-quantity, whose work main already carries | words only |
| `a2a5293f` | 2026-11-23 17:46 | merge(gcc): release/all-integration-ci, whose work main already carries | words only |
| `2829432e` | 2026-11-23 17:48 | merge(gcc): gcc/release/security-hotfix | words only |
| `0c7da1bb` | 2026-11-23 17:48 | merge(gcc): gcc/release/security-hotfix-ci | words only |
| `44b64fba` | 2026-11-23 17:48 | merge(gcc): gcc/release/security-hotfix-ci-mariadb | words only |
| `a08616bb` | 2026-11-23 17:48 | merge(gcc): gcc/release/security-hotfix-confirmations | words only |
| `39190d28` | 2026-11-23 17:48 | merge(gcc): gcc/release/security-hotfix-package, whose work main already carries | words only |
| `fd4aaeb9` | 2026-11-23 17:49 | merge(gcc): another Claude account's GCC tracker and planning documents | words only |
| `ab1ff040` | 2026-11-23 17:50 | merge(gcc): the other Claude account's tracker updates | words only |
| `d55b4646` | 2026-11-24 08:59 | merge(gcc/development): E-07 complete — the market accounts are filled, mirrored and switchable | words only |
| `287ae061` | 2026-11-24 11:59 | merge(gcc/development): E-13 — a refund, a return amount, a cancellation and a delivery's points are each p... | words only |
| `7b23120f` | 2026-11-24 13:54 | merge(gcc/development): the six markets are reachable, and queued work carries its market | words only |
| `450d700a` | 2026-11-24 13:56 | merge(gcc/development): the check that keeps an operator out of legacy mode with a second market live (A1-02) | words only |
| `a7769f5f` | 2026-11-24 14:56 | merge(gcc/development): the red MariaDB job fixed, the safety check hardened, and four requirements closed | words only |
| `583a5526` | 2026-11-24 17:13 | merge(gcc/development): a market reads its own balance, the dinar keeps its fils, and the strict-mode job f... | an approval written before it |
| `dabad3b1` | 2026-11-24 17:14 | merge(gcc/development): restore the gateway registry test I destroyed | an approval written before it |
| `ca4f68e0` | 2026-11-24 22:54 | merge(gcc/development): the stage CI run 655 proved green on bc39790 | an approval written before it |
| `ce536e2a` | 2026-11-25 09:40 | merge(gcc/development): the cross-border, per-market shipping and Super Admin health stage, CI run 666 gree... | an approval written before it |
| `7df7b0f0` | 2026-12-06 20:42 | Round 14 integration: six-market storefront core, security gates and CI (#219) | an approval written before it |
| `dd06beaa` | 2026-12-07 11:55 | Round 15 into main: BNPL platform half, per-market notifications, the audit trail, and three capabilities t... | **COUNTER-EXAMPLE** |
| `8feba418` | 2026-12-07 16:51 | Round 16 as one tree: the referral stop, two dormant vendor messages, five served defects, a channel order'... | **COUNTER-EXAMPLE** |
| `6e6d4ea4` | 2026-12-08 09:05 | Merge round 17: the guest-ownership family, the seller mirror, and three run-only criteria (#226) | **COUNTER-EXAMPLE** |
| `93551da3` | 2026-12-08 20:01 | Merge round 18: the broadcast stop, four served defects, and the checks that make a citation checkable (#227) | **COUNTER-EXAMPLE** |
| `47b612a9` | 2026-12-13 09:31 | Merge pull request #228 from fullstackfull/gcc/r19-finish-the-remaining-code | **COUNTER-EXAMPLE** |
| `1a47e320` | 2026-12-14 22:25 | Merge pull request #229 from fullstackfull/claude/r20-the-stock-census-main-went-red-on-179717513021789 | **COUNTER-EXAMPLE** |
| `d6ab662b` | 2026-12-15 08:08 | Merge pull request #230 from fullstackfull/claude/r21-the-record-names-the-head-it-merged | words only |
| `07699b5a` | 2026-12-16 05:59 | Merge pull request #231 from fullstackfull/claude/r22-seven-keys-the-widest-family-left | words only |
| `1684e835` | 2026-12-16 23:17 | Merge pull request #232 from fullstackfull/claude/r23-close-the-code-that-is-left | **COUNTER-EXAMPLE** |
| `244443a3` | 2026-12-24 14:53 | Merge pull request #233 from fullstackfull/claude/r23-citations-and-the-blocked-list-grouping | **COUNTER-EXAMPLE** |
| `af93a325` | 2026-12-24 14:53 | Merge pull request #234 from fullstackfull/claude/r28-payments-and-records | **COUNTER-EXAMPLE** |
| `635347cd` | 2026-12-24 14:54 | Merge pull request #235 from fullstackfull/claude/r28-panel-and-storefronts | **COUNTER-EXAMPLE** |
| `1a15927f` | 2026-12-24 14:54 | Merge pull request #236 from fullstackfull/claude/r28-prices-and-orders | **COUNTER-EXAMPLE** |
| `242069f2` | 2026-12-24 14:54 | Merge pull request #237 from fullstackfull/claude/r28-tills-and-refunds | **COUNTER-EXAMPLE** |
| `78c91ea1` | 2026-12-24 14:54 | Merge pull request #238 from fullstackfull/claude/r28-couriers-and-refunds | **COUNTER-EXAMPLE** |
| `19dccc34` | 2026-12-24 14:54 | Merge pull request #239 from fullstackfull/claude/r28-consent-and-payouts | **COUNTER-EXAMPLE** |
| `cb680e10` | 2026-12-24 14:54 | Merge pull request #240 from fullstackfull/claude/r28-loyalty | **COUNTER-EXAMPLE** |
| `599d7c56` | 2026-12-24 14:54 | Merge pull request #241 from fullstackfull/claude/r28-coupons | **COUNTER-EXAMPLE** |
| `b8f64003` | 2026-12-24 14:54 | Merge pull request #242 from fullstackfull/claude/r28-seller-markets | **COUNTER-EXAMPLE** |
| `f8a8f328` | 2026-12-24 14:55 | Merge pull request #243 from fullstackfull/claude/r28-legal-documents | **COUNTER-EXAMPLE** |
| `64233ab1` | 2026-12-24 14:55 | Merge pull request #244 from fullstackfull/claude/r28-credit-notes | **COUNTER-EXAMPLE** |
| `848c5fdd` | 2026-12-24 14:55 | Merge pull request #245 from fullstackfull/claude/r28-second-approver | **COUNTER-EXAMPLE** |
| `df1499aa` | 2026-12-24 14:55 | Merge pull request #246 from fullstackfull/claude/r28-app-money-and-receipts | **COUNTER-EXAMPLE** |
| `5fcee25d` | 2026-12-24 14:55 | Merge pull request #247 from fullstackfull/claude/r28-channel-lists | **COUNTER-EXAMPLE** |
| `b1b47059` | 2026-12-24 14:55 | Merge pull request #248 from fullstackfull/claude/r28-channel-accounts | **COUNTER-EXAMPLE** |
| `8c629067` | 2026-12-24 14:55 | Merge pull request #249 from fullstackfull/claude/r28-market-accounts | **COUNTER-EXAMPLE** |
| `1f7829c1` | 2026-12-24 14:55 | Merge pull request #250 from fullstackfull/claude/r28-open-a-market | **COUNTER-EXAMPLE** |
| `3bdb2f20` | 2026-12-24 14:55 | Merge pull request #251 from fullstackfull/claude/r28-one-identity | **COUNTER-EXAMPLE** |
| `87ed3318` | 2026-12-24 14:55 | Merge pull request #252 from fullstackfull/claude/r28-staging-and-rehearsal | **COUNTER-EXAMPLE** |
| `02f58d23` | 2026-12-24 14:55 | Merge pull request #253 from fullstackfull/claude/r28-own-warehouses | **COUNTER-EXAMPLE** |
| `187d637f` | 2026-12-24 14:56 | Merge pull request #254 from fullstackfull/claude/r28-cross-border-tax | **COUNTER-EXAMPLE** |
| `dab94496` | 2026-12-24 14:56 | Merge pull request #255 from fullstackfull/claude/r28-unsent-sales | **COUNTER-EXAMPLE** |
| `e2c290df` | 2026-12-24 14:56 | Merge pull request #256 from fullstackfull/claude/r28-seventh-market | **COUNTER-EXAMPLE** |
| `16d716e9` | 2026-12-24 14:56 | Merge pull request #257 from fullstackfull/claude/r28-table-owners | **COUNTER-EXAMPLE** |
| `f5b7cb6e` | 2026-12-24 14:56 | Merge pull request #258 from fullstackfull/claude/r28-proved-by-ci | **COUNTER-EXAMPLE** |
| `2a642245` | 2026-12-24 14:56 | Merge pull request #259 from fullstackfull/claude/r28-apps-against-the-server | **COUNTER-EXAMPLE** |
| `f41204f7` | 2026-12-24 14:56 | Merge pull request #260 from fullstackfull/claude/r28-apps-walked-through | **COUNTER-EXAMPLE** |
| `310bb472` | 2026-12-24 14:56 | Merge pull request #261 from fullstackfull/claude/r28-arabic-reading-sheets | **COUNTER-EXAMPLE** |
| `13699359` | 2026-12-24 14:56 | Merge pull request #262 from fullstackfull/claude/r28-proved-by-ci-2 | **COUNTER-EXAMPLE** |

## Merges into `main` of `lavkooapp`

This `main` has no earlier merge. On `main` itself, 7 commits were made between the first of these and the last. They are no merges and are not judged here.

| Merges | Landed | What they rest on |
|---|---|---|
| `9743e5ed` | 2026-11-22 20:45 | **COUNTER-EXAMPLE.** Its message names no approval, and `DECISIONS.md` of this repository had repeated that morning that nothing merges into `main` without the owner's own (`0b2d16fe`). |
| `7c28f193` | 2026-11-23 02:47 | **Words only.** Its own message: "applying the owner's unification rule to this repository". |
| `78fa518b` to `446ea005`, 5 of them | 2026-11-24 23:51 to 2026-11-25 14:46 | **Written before.** [`STATUS.md`](STATUS.md), "2026-11-24 — One branch, merged into main after its tests", first written by `2b595171`, 8 h 7 min before the first of them. |
| `34594214` | 2026-12-06 16:29 | **Words only.** [`2026-12-06-ROUND-14-MERGE-HANDOFF.md`](handoffs/2026-12-06-ROUND-14-MERGE-HANDOFF.md), "Pre-approval to merge into main once the final gates pass.", first written by `f7410ccd`, 3 h 15 min before it. The pre-approval was given for round 14, and this is that round's branch in this repository. It names the pull request of the server and not the apps. That the owner's order had named the apps too was first written two hours after this merge (`6c5bd487`). |
| `0ef7f9c8` to `5389391d`, 4 of them | 2026-12-06 20:42 to 2026-12-09 01:20 | **COUNTER-EXAMPLE.** They came from branches of their own, which the instruction of 2026-11-24 does not cover. Neither their messages nor the descriptions of pull requests 31, 32, 33 and 35 name an approval. |
| `6fc98da3` | 2026-12-18 19:38 | **Words only.** Its own message: "The owner approved this merge on 2026-12-18". |
| `e5134be2` | 2026-12-22 12:32 | **COUNTER-EXAMPLE.** Its message names no approval, it came by no pull request, and no record here speaks of an approval. It joined `main` to another line of work, which was then pushed to `main`. |
| `886253ad` | 2026-12-24 14:58 | **COUNTER-EXAMPLE.** Its message names no approval. The owner's words of 2026-12-24 («ادمج التطبيقين») came before it, in the conversation, and were first written down after it, in `DECISIONS.md` of the server. |

### Each of them

| Merge | Landed | Subject | Rests on |
|---|---|---|---|
| `9743e5ed` | 2026-11-22 20:45 | Merge the customer app integration batch into main | **COUNTER-EXAMPLE** |
| `7c28f193` | 2026-11-23 02:47 | merge(gcc): the J-11 push-per-storefront branch into the integration branch | words only |
| `78fa518b` | 2026-11-24 23:51 | merge(gcc/development): the customer app stage CI run 51 proved green on 9a4e1c2 | an approval written before it |
| `45ebfad8` | 2026-11-25 01:05 | merge(gcc/development): the customs-duty line, CI run 52 green on 0d91632 | an approval written before it |
| `0981b9d8` | 2026-11-25 02:54 | merge(gcc/development): the central address catalogue client, CI run 54 green on c6d8ea6 | an approval written before it |
| `33c0dce8` | 2026-11-25 13:27 | merge(gcc/development): the account page and the legal texts follow the market, CI run 58 green on 0109e36 | an approval written before it |
| `446ea005` | 2026-11-25 14:46 | merge(gcc/development): the app reads the market's money and can show a merchant a draft, CI run 62 green o... | an approval written before it |
| `34594214` | 2026-12-06 16:29 | Round 14 integration: the market list, the money contract, the maintenance push and the browse-only notice ... | words only |
| `0ef7f9c8` | 2026-12-06 20:42 | style(ci): format the six files the format gate names against main (#31) | **COUNTER-EXAMPLE** |
| `92ebd6de` | 2026-12-06 21:24 | ci: build main, so a gate red on it cannot stay invisible (#32) | **COUNTER-EXAMPLE** |
| `aa2cbc87` | 2026-12-07 04:23 | refactor(address): the template's country leaves the address form, and a scan keeps the next one out (J-14)... | **COUNTER-EXAMPLE** |
| `5389391d` | 2026-12-09 01:20 | Merge pull request #35 from fullstackfull/gcc/r19-customer-scan-refuses | **COUNTER-EXAMPLE** |
| `6fc98da3` | 2026-12-18 19:38 | Merge the app-version fix into main: the app reports the version it ships | words only |
| `e5134be2` | 2026-12-22 12:32 | Merge remote-tracking branch 'origin/main' | **COUNTER-EXAMPLE** |
| `886253ad` | 2026-12-24 14:58 | Merge pull request #36 from fullstackfull/claude/adoring-davinci-xtmecg | **COUNTER-EXAMPLE** |

## Merges into `main` of `lavkooappseller`

This `main` has no earlier merge. On `main` itself, 0 commits were made between the first of these and the last. They are no merges and are not judged here.

| Merges | Landed | What they rest on |
|---|---|---|
| `2fba4835` | 2026-11-23 04:47 | **COUNTER-EXAMPLE.** Its message names no approval of the merge, and `DECISIONS.md` of this repository had repeated the day before that nothing merges into `main` without the owner's own (`0b2d16fe`). |
| `def6b880` | 2026-11-23 15:10 | **Written before.** [`DECISIONS.md`](DECISIONS.md), "2026-11-23 — Owner decision: per-country wallets", first written by `5495940d`, 7 min before it. Item 4 lets an independent fix merge once its tests pass, and the section's last words name this one: the version of this app is raised to meet the minimum the server publishes. |
| `5fc44114` to `30cbe2a9`, 7 of them | 2026-11-25 00:25 to 2026-11-25 16:21 | **Written before.** [`STATUS.md`](STATUS.md), "2026-11-24 — One branch, merged into main after its tests", first written by `2b595171`, 8 h 41 min before the first of them. |
| `fdd557e7` | 2026-12-06 16:34 | **Words only.** [`2026-12-06-ROUND-14-MERGE-HANDOFF.md`](handoffs/2026-12-06-ROUND-14-MERGE-HANDOFF.md), "Pre-approval to merge into main once the final gates pass.", first written by `f7410ccd`, 3 h 19 min before it. The pre-approval was given for round 14, and this is that round's branch in this repository. It names the pull request of the server and not the apps. That the owner's order had named the apps too was first written two hours after this merge (`6c5bd487`). |
| `6c976267` to `f6c402b5`, 3 of them | 2026-12-06 20:42 to 2026-12-09 01:20 | **COUNTER-EXAMPLE.** They came from branches of their own, which the instruction of 2026-11-24 does not cover. Neither their messages nor the descriptions of pull requests 27, 28 and 29 name an approval. |
| `60b3efb4` | 2026-12-18 19:37 | **Words only.** Its own message: "The owner approved this merge on 2026-12-18". |
| `3432d5d1` | 2026-12-24 14:58 | **COUNTER-EXAMPLE.** Its message names no approval. The owner's words of 2026-12-24 («ادمج التطبيقين») came before it, in the conversation, and were first written down after it, in `DECISIONS.md` of the server. |

### Each of them

| Merge | Landed | Subject | Rests on |
|---|---|---|---|
| `2fba4835` | 2026-11-23 04:47 | merge(gcc): the seller app's integration branch into main | **COUNTER-EXAMPLE** |
| `def6b880` | 2026-11-23 15:10 | merge(seller): the shipped version meets the backend's published minimum | an approval written before it |
| `5fc44114` | 2026-11-25 00:25 | merge(gcc/development): the seller app stage CI run 52 proved green on 596ed26 | an approval written before it |
| `d948b493` | 2026-11-25 02:55 | merge(gcc/development): the Super Admin's health screen, CI run 56 green on fecce0b | an approval written before it |
| `4c1ebbe7` | 2026-11-25 03:25 | merge(gcc/development): the market's unreconciled costs on the health card, CI run 57 green on 52cbfde | an approval written before it |
| `a037f4ba` | 2026-11-25 04:59 | merge(gcc/development): what each market has left open, and the health alerts, CI run 60 green on 89ffe59 | an approval written before it |
| `de5abfb8` | 2026-11-25 13:28 | merge(gcc/development): the seller is told which market stopped, and a push opens the market it belongs to,... | an approval written before it |
| `a4745b64` | 2026-11-25 14:50 | merge(gcc/development): a role sees its own app and a refused balance is not a zero, CI run 69 green on d05... | an approval written before it |
| `30cbe2a9` | 2026-11-25 16:21 | merge(gcc/development): the Android build passes without a bigger heap, CI run 71 green on d5e2db1 | an approval written before it |
| `fdd557e7` | 2026-12-06 16:34 | Round 14 integration for the seller app (#26) | words only |
| `6c976267` | 2026-12-06 20:42 | style(ci): format the one file that left main's format gate red (#27) | **COUNTER-EXAMPLE** |
| `142feb57` | 2026-12-07 04:30 | test(session): the token's way back to plaintext is closed by a scan, and the secure store gets a CI step o... | **COUNTER-EXAMPLE** |
| `f6c402b5` | 2026-12-09 01:20 | Merge pull request #29 from fullstackfull/gcc/r19-seller-scan-refuses | **COUNTER-EXAMPLE** |
| `60b3efb4` | 2026-12-18 19:37 | Merge the app-version fix into main: the shipped version clears the floor the backend seeds | words only |
| `3432d5d1` | 2026-12-24 14:58 | Merge pull request #30 from fullstackfull/claude/adoring-davinci-xtmecg | **COUNTER-EXAMPLE** |
