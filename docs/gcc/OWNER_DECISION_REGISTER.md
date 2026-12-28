# Owner decision register — every open decision in one place

**What this is.** One index of everything this programme is waiting on from the owner, from an outside party, or
from an act nobody here may perform. It was asked for so that the answers can be given **in one batch** instead of
one question at a time.

**What this is NOT.** It is not a new record. Every row points at the document that holds the full question, its
measured cost and its options; nothing is restated here that would then have two versions. It also decides nothing:
no row here has been answered by writing it down.

**How to answer it.** The numbered items each carry a recommendation, so a yes needs one word. Where no
recommendation is given, the row says why one would be an engineer asserting a business answer.

**What it cost to not answer so far: no code.** Section 5 lists what is already built and dormant behind a switch
whose default is today's behaviour, with the present behaviour pinned by a characterisation test. Whichever way each
question is answered, the answer applies to a measured starting point. That is the shape every one of these took
deliberately.

Standing rule, from the owner's own words: **silence is not approval** (`لا تعتبر عدم ردي موافقة`). Nothing in this
register has been treated as agreed because it went unanswered.

---

## 0. Nothing here waits for an answer to build with (2026-12-24)

On 2026-12-24 the owner answered the fifteen decisions that were left and closed the development with them. The record is [the owner's decisions of 2026-12-24](DECISIONS.md#2026-12-24--owner-decision-the-fifteen-that-close-the-development-final-owner-decisions--development-closure). What follows
separates the two things this register used to hold in one list.

**Settled, and not to be asked again.** The rows below that carry one of these say so in their own place.

| Decision | What it settles | Where its question stood |
|---|---|---|
| 1 | Each company numbers its own invoices, beside the order's number | section 2, `d:77` |
| 2, 3, 4 | Pay later is taken per country and per company, confirmed on the amount and the currency, and cancelled and refunded once | row 8 below |
| 5 | The market's currency and what the gateway's account takes, and no conversion to the dollar | section 1, item 19; financial decision 9 |
| 6 | The legal pages of today are version 1, and nobody is said to have approved them | section 2, `i:455` |
| 7 | How long each kind of record is kept is set per country, and nothing is deleted by itself | section 2, `i:861` |
| 8 | Levels 1 and 2 of the platform administrator, and level 3 stays shut | section 3, `l:331` |
| 9, 10, 14 | The merges and the approvals are recorded, and the reviews run within the way the work is done now | [`WHAT-EACH-MERGE-RESTS-ON.md`](WHAT-EACH-MERGE-RESTS-ON.md) |
| 11 | No branch protection and no change of a repository's privacy or settings for now | row 6 below |
| 12, 13 | Every flaw in the code is mended; no key is changed, and what that leaves open is written down as open | [`DEFERRED_RISKS.md`](DEFERRED_RISKS.md) |
| 15 | The old audit branch was moved forward to `main`, with its history | section 4 |

**Waits for an act outside the code.** None of these is a question, and none is done by building more.

| The act | Who can do it |
|---|---|
| Contracts and test accounts with Tabby, Tamara and each country's gateway, then one real trial payment through each | the owner, with each provider |
| The outside reviews: a lawyer of each country, an accountant, a native reader of Arabic, and a security reviewer who is given the restricted annex | people the owner names ([`WHAT-WAITS-ON-A-HUMAN-REVIEWER.md`](WHAT-WAITS-ON-A-HUMAN-REVIEWER.md)) |
| A staging server, and a copy of the live database's structure without its data | whoever runs the servers |
| The steps on the live server: the read-only checks of [`SERVER_PREFLIGHT.md`](SERVER_PREFLIGHT.md), the migrations, removing the two key files a server may still hand out | whoever runs the servers, on the owner's word |
| Signed builds, the stores, and the minimum version the seller app is asked for | the owner, on the store accounts |
| Opening a country | the owner, in the panel |

What is left of the owner's own is one yes or no, and no work waits for it: the lines of the three `CLAUDE.md` files that still say "discovery only" (`m:1389`).

## 0-A. The ranked list as it was asked

Ranked by what each unblocked, with the recommendation first. It is kept because other records point at its rows by number.

| # | The question in one line | Recommendation | What it unblocks |
|---|---|---|---|
| 1 | **E-01: which balance is the authority** — the customer row's column, or the per-market account? | Three costed options are written out; no session will choose it | **5 criteria not MET** (`e:28` `e:48` `e:49` `e:377` `e:438`; `e:375` is MET since 2026-12-22) and the sixth slice of GCC-15. **Answered on 2026-12-19 (option 2), and every slice is built since 2026-12-23**; the five wait for a CI run |
| 2 | **Financial decision 1: what a loyalty point is worth** (`Convert::default()`'s two decimals are no longer part of it: DECISIONS.md, "axis-d:146's last clause") | Options A and B are costed; A makes both writers credit one dollar's worth | `e:396`, `e:437` |
| 3 | **An authorised structure-only copy of the Saudi schema (P0-C)** | Grant it, read-only and data-free | **5 MISSING criteria** (`m:491` `m:860` `m:882` `m:997`, and `m:881`'s run) -- and, measured 2026-12-04, **`b:75` and `b:214` as well**, plus the ability of ANY clean environment to serve this application: 427 migrations create 146 tables while the code names 166, and **70 are created by no migration**, `users`, `products`, `orders`, `currencies`, `shops`, `sellers`, `admins` and `business_settings` among them. `installation/backup/database.sql`, which `CLAUDE.md` says to import before migrating, is in no ref this repository has ever held. See `audits/2026-12-04-the-schema-baseline-is-not-in-the-repository/` |
| 4 | **Is there to be a staging server at all** | Yes, behind authentication with outbound channels at sinks | `m:332` `m:335`, the release rehearsal, and most of G0 |
| 5 | **The restricted security annex, and the 222 SEC rows that all read OPEN** | Name a reader for the security role and record the P0 outcomes | `m:453` `m:452` `m:453` |
| 6 | **ANSWERED 2026-12-24 (decision 11) — not now.** It takes back the approval of 2026-12-19 ([decision 40](DECISIONS.md)), which nobody had applied. It was: **Branch protection on `main` in all three repositories**. Read 2026-12-22, `rules/branches/main` still answers **0 rules** for every one, and all three repositories are **public** | Nothing is to be done. For the day the owner asks for it, the order is in [`BRANCH_PROTECTION.md`](BRANCH_PROTECTION.md): pull request 233 is merged, then the pull request, the checks and no force push, then the approving review once a second person can give one. Put on in one go it stops every merge | `m:310` `m:313` `m:376` |
| 7 | **The seller app's live `seller_app_version_control` value** | Read it and record it with a date; no version was changed either way | `k:318` `k:319`, and it is the oldest open item on the list |
| 8 | **ANSWERED 2026-12-24 (decisions 2 to 4).** It was: **Q-09 and Q-33: which BNPL provider, in which markets, on whose merchant account, with the written confirmation** | Tabby and Tamara, each for each country and company by itself, switched on in the panel as the contract with that company allows | `d:466` `d:467` `d:468`, MET since 2026-12-24. A contract and a trial payment come before a customer sees either |
| 9 | **Q-11 and Q-13: which tax regime a cross-border sale is under, and the duty amounts and permitted classes** | Not an engineering answer; an export rule is a legal reading | `h:189` `m:688` **The code half was settled under the delegation on 2026-12-23 (DECISIONS.md): the shop names the tax it charges, and a reviewer's reading is entered for each route in `gcc.shipping.tax.routes`** |
| 10 | **G1-13: does a payment gateway or a payout destination belong to a market at all** | Not an engineering answer — a market column invented here would be a financial data model nobody chose | `g:342` `k:451` **The gateway half was answered under the delegation on 2026-12-22 (DECISIONS.md, `g:342`); the payout half on 2026-12-23 (DECISIONS.md, `k:451`)** |
| 11 | **`fullstackfull/lavkoo`'s CI queue is heavily oversubscribed and drains very slowly.** Measured 2026-12-05T03:05Z: 21 runs sit in `queued`, the oldest created 2026-12-04T15:36Z. **CORRECTED the same hour: an earlier version of this row said '0 in progress' and implied nothing was executing. That was a run-level artifact** -- GitHub keeps a run's status at `queued` until every one of its jobs has started, so the run-level filter counts a part-finished run as queued. At job level work IS happening, just slowly: the oldest run has **10 of its 58 jobs completed and 48 still queued after eleven hours**, and a newer run shows 2 completed, 1 running, 5 queued. CI is not dead; it is oversubscribed. Separately and still unexplained: **9 queued runs were cancelled together at 2026-12-04T18:26Z**, within 9 seconds of each other, at ages from 15 minutes to 3 hours, none superseded by a later push to its own branch -- the workflow's `concurrency` is keyed on `ci-${github.ref}`, so that is not the cause | Not an engineering answer: runner concurrency, Actions billing, or self-hosted runners. Nothing in the code fixes it, and nothing here will retry into a full queue because a re-run only lengthens it | **Every criterion flip that waits on green CI**, `b:75` (task #105) first. Five PRs (195, 199, 200, 201, 202) sit on cancelled runs with no green evidence, which under this programme's own rule is not 'waiting on review'. A criterion is not raised on a slow queue, only on a read result |
| 12 | **The `Deployment overlay` check cannot go green on ANY pull request, and this is not a CI defect.** Measured 2026-12-05: the job runs `build-overlay.php --base="$BASELINE"` where `BASELINE` is `vars.PILOT_BASELINE || '698aa1e'`, i.e. the commit the PILOT SERVER's code corresponds to -- not the pull request's base. So it is a RELEASE PACKAGE built against the deployed server, working exactly as designed and as its own comment says. `698aa1e` is dated **2026-11-06** and `gcc/r13-integration` is **1,161 commits** past it, so the package reports the whole accumulated set an overlay cannot deliver: ~37-41 items on every PR (22 under `Modules/**`, 8 under `public/**`, two deleted payment files, `composer.json`/`composer.lock`, `.htaccess`, `robots.txt`, `firebase-messaging-sw.js`). Verified on five PRs (183, 196, 204, 205, 206) that the intersection with each PR's own changed files is EMPTY -- including a docs-and-tests-only PR. **CORRECTED 2026-12-15, round 22: the intersection is not ALWAYS empty, and "empty" was a generalisation from five pull requests rather than a property of the check.** On pull request 231 (head `c65ff809`) the job printed 116 refusals over 116 distinct paths -- 55 files the release deletes, 56 under `Modules/**`, 11 under `public/**`, `composer.json` and `composer.lock`, and `.htaccess`, `robots.txt` and `firebase-messaging-sw.js` -- and **7 of the 116 are paths round 22 itself touches**, every one of them under `Modules/`, each refused with the same sentence: *"is outside the application directories. Add `--outside=Modules` ... if the release means to install it"*. That is a DEPLOYMENT FLAG and not a code defect: the rule is directory-based rather than change-based, and five of the seven were already in the list on pull request 230 before round 22 touched them. The two that are new to the list -- `Modules/Blog/resources/views/admin-views/blog/app-download-setup.blade.php` and `Modules/TaxModule/resources/views/6valley/offcanvas/_setup-vat-tax-calculation.blade.php` -- are a one-line spelling repoint each (`1 insertion(+), 1 deletion(-)`), and an overlay carrying them needs the same `--outside=Modules` that 54 other `Modules/**` paths in the list already need. So the verdict of this row is unchanged and the reasoning behind it is now exact: what the check reports is the deployed server's distance from the branch, and a path of the branch's own appears in it when the branch is the first thing to change that path since the baseline. Recorded in one comment on 231 rather than acted on, and nothing is suppressed or allow-listed. **I could not read whether `PILOT_BASELINE` is set: `gh api .../actions/variables` is 403 through this session's proxy.** Correcting my own earlier framing, published in a comment on #196: I called this a check to repair. It is not. The check is right; the baseline is old because nothing has been deployed | **Not an engineering answer.** It clears only when a pilot deployment happens and `PILOT_BASELINE` is advanced to that package's recorded `head` -- and production deploy is on the forbidden list without your approval. Advancing the variable WITHOUT a real deployment would make the check lie about what the server runs, so it must not be done as a CI fix | Every PR shows a red `Deployment overlay`, so a reviewer cannot see a REAL finding in it. Demonstrated: a stray `files.txt` of mine sat in that list on **ten branches** and read as one more baseline item until I diffed the list against each branch's own changes. **Separately buildable WITHOUT touching this check or the baseline (task #116, draft PR only):** add a per-PR check that fails only on paths the PR ITSELF puts outside the overlay's reach. That is an ADDITION for signal -- the baseline report stays exactly as it is, nothing is suppressed or allow-listed |
| 13 | **ANSWERED 2026-12-15 — "Move them all".** It was: **one wording answer closes 33 translation keys** -- each is asked for in a spelling some locales never translated, and each has a sibling more translators wrote whose English differs by a full stop or a capital. Section 2a tabulates all 33 with the English before and after | Answered in full: all 33 moved. **Measured, not guessed:** the family opened at 311 keys over 109 call sites, 278 were closed by passes that changed no English, and these 33 over 55 call sites were the whole remainder. Three of them turned out to change no English either, once the concatenation beside the call was read | **Done.** 55 call sites in 47 files repointed, and a census this programme ran for fifteen passes now measures zero. All 33 rows are pinned by name against a revert |
| 14 | **ANSWERED 2026-12-15 — "Move them all", a second time.** It was: the same wording question as row 13, asked about the storefront. `resources/themes`, the whole customer-facing shop front, was in no census until 2026-12-15 and asks for 1,617 keys of its own. 45 rows were corrected without asking; **47 changed the English a reader sees and were yours**. Section 2b tabulates all 47 with the English before and after | Answered in full: all 47 moved. **Measured, not guessed:** no key proposed two destinations, and no reader loses their own language — the one row whose locale count falls, `Starts At`, falls because the locale in question held the ENGLISH string under that key | **Done.** 75 call sites in 37 files repointed, every one under `resources/themes`, plus one ternary arm outside it that no census can read. All three census clauses assert an empty list again, and all 47 rows are pinned by name against a revert |
| 15 | **ANSWERED 2026-12-15 — "Move them all", a third time.** It was: the same wording question as rows 13 and 14, about five keys no census could see. The census read a `translate()` key only where the call handed over a plain literal, so a key written inside a conditional -- `translate($sort == 'ASC' ? 'low_to_high' : 'high_to_low')` -- was read by nothing. Teaching it to read a conditional's arms added 73 call sites and 52 keys; one finding was free and was corrected, and **these five changed the English a reader sees**. Section 2c tabulates all five with the English before and after | Answered in full: all five moved, the two whose gain the section wrote down as nil included. Three answers were written out and the second was the recommendation -- move only the three that gain a reader their own language -- and the owner chose the first | **Done.** 8 call sites in 4 files repointed, and all three of the census clause lists are now empty: the spelling backlog this census has worked through since round 21 is closed. All five rows are pinned by name against a revert and against being moved on again |

---

## 0a. ANSWERED — round 21 may be merged into `main` when CI is green (2026-12-15), and WAS, as `d6ab662b`

**The owner answered, in this session, on 2026-12-15: "Merge when green."** The question put to them, asked from the
eighth pass onward and recorded in every handoff of round 21, was: *"Do you want round 21 merged into `main` once CI is
green, or kept as a draft?"*

This is the approval `AUTONOMOUS_DEVELOPMENT_CHARTER.md` line 45 requires, which forbids a session merging into `main`
without it. Before this entry the register held no pre-approval of any kind — grepped case-insensitively for
`pre-approv|preapprov|standing approval`, 0 hits — which is why thirteen passes of round 21 sat in draft PR 230.

**What it authorizes, and nothing wider:**

| | |
|---|---|
| Authorized | Merging PR [230](https://github.com/fullstackfull/lavkoo/pull/230) — round 21, 26 commits, head `c101383f` — into `main` as a true merge commit, once its CI run is green. **Done 2026-12-15T08:08:24Z**: `main` is `d6ab662b`, a merge commit with two parents (`1a47e320`, `c101383f`) whose tree is `b5e4ca15`, byte for byte `c101383f`'s |
| "Green" means | Every job `success` or a deliberate `skipped`, EXCEPT `Deployment overlay (artifact, deploys nothing)`, which section 0 row 12 of this register records as unable to go green on ANY pull request and not a CI defect. No other red is tolerated |
| NOT authorized | Any production deploy or release; advancing `PILOT_BASELINE`; any production DB access, migration, export or backup; real payments or shipping; credentials rotation; force-push or history rewrite; a seller app version change; opening G0 |
| NOT authorized | Merging any LATER round. This answer names round 21. A future round asks again |
| Review gates on the day it went in | It touched R1, R5 and R6, and each of them was open: no reviewer is named and no outcome is written ([REVIEW_GATES.md](REVIEW_GATES.md#what-went-into-main-and-which-gate-was-open)). The answer above is leave to merge; it is not the outcome of a review, and those readings are still owed |

The general rule below — that an answer in this register answers its own question only and is never an approval to
merge — stands for every other entry. **This entry is the exception, because the question it answers WAS the merge
question**, and it is written here rather than inferred from any other row.

**The run the merge rested on.** [49479538077](https://github.com/fullstackfull/lavkoo/actions/runs/49479538077)
on `c101383f`, read at completion 2026-12-15T08:07:16Z: **62 jobs `success`, 2 `skipped`, 1 `failure`**. The one
failure is `Deployment overlay (artifact, deploys nothing)`, row 12 above. The two skips are deliberate conditionals,
not silent passes: `The six release stage packages build, apply and roll back on a copy of the baseline`, and `The
storefront-flag ALTER on ${{ matrix.engine }}` — whose unresolved matrix expression in its own name is the sign its
matrix was empty. The last job to finish, `Fulfillment + security tests, MySQL 8`, ran 06:54:47Z to 08:07:00Z and
passed. Branch protection on `main` could not be read to confirm what it requires: `gh api
repos/fullstackfull/lavkoo/branches/main/protection` is `403 Resource not accessible by integration` through this
session's proxy, the same limitation row 12 records for `actions/variables`.

## 0b. ANSWERED — a draft pull request is to be prepared for round 22 when the round is ready (2026-12-15), and it is NOT a merge approval

**The owner answered, in this session, on 2026-12-15: "Prepare PR when ready."** The question put to them at the end of
the tenth pass was: *"Round 22 still has no merge approval — hold it on the branch, or should I prepare a PR when the
round is ready?"* Two answers were offered — keep the work on the branch, or prepare a pull request once the round was
ready — and the owner chose the second.

**What it authorizes, and nothing wider:**

| | |
|---|---|
| Authorized | Opening ONE DRAFT pull request from `claude/r22-seven-keys-the-widest-family-left` into `main`, with a body describing the round, once the round is ready. `AUTONOMOUS_DEVELOPMENT_CHARTER.md` already permits a session to open a draft pull request; this entry records that it was also asked for by name |
| NOT authorized | **Merging round 22.** Section 0a's "Merge when green" was spent on round 21 and says in its own words that it names round 21 and that a future round asks again. Round 22 has no merge approval of any kind |
| NOT authorized | Marking that pull request ready for review, enabling auto-merge, or landing it by any other route; a production deploy or release; advancing `PILOT_BASELINE`; production DB access, migration, export or backup; real payments or shipping; credentials rotation; force-push or history rewrite; a seller app version change; opening G0 |
| What "ready" means here | The pass in flight is recorded and pushed, the branch ref has been read back from GitHub and equals the local head, and the four revision-based gates are at exit 0 on that head. It says nothing about CI, which cannot be green on `Deployment overlay (artifact, deploys nothing)` on any pull request — section 0, row 12 |

**Why this is written down rather than left to the charter.** The charter permits a draft pull request without asking,
so a later reader could take the mere existence of a pull request for round 22 as evidence that something about round 22
was approved. It was not. The only thing answered here is *whether to open one*; the answer carries no opinion on the
round's contents and no permission to land them.

**What was done under it, and the authorization is now spent.** On 2026-12-15 one draft pull request was opened:
[231](https://github.com/fullstackfull/lavkoo/pull/231), from `claude/r22-seven-keys-the-widest-family-left` into `main`,
base read back as `d6ab662b8f709c93a2834729b406fd2e09ba1914` and head as `66bdb77c9842c0b85888160bdcfd90e25070aa5d`,
17 commits, 163 files, +4,167 / -473, `draft: true`, `auto_merge: null`. Its own first paragraph says it is a draft and
that round 22 has no merge approval. **That is the whole of what this section authorizes**, so a later session must not
read it as leave to open a second pull request for the round, to mark 231 ready for review, to enable auto-merge on it,
or to merge it; each of those asks the owner again.

## 0c. ANSWERED — round 22 may be merged into `main` (2026-12-15), and WAS, as `07699b5a`; and its merge-record branch gets no pull request

**The owner answered, in this session, on 2026-12-15, twice.** First, with round 22 held at twelve passes and PR 231 in
draft: **"Merge round 22."** Then, asked whether to open a pull request for `claude/r22-merge-record`, the branch
carrying this round's merge record: **"Leave the branch."**

**Two records of one answer disagree on its day.** This heading says 2026-12-15. The merge's own message says "Merged on
the owner's authorization of 2026-12-16". The message is the older record: it was written with the merge, at 05:59 UTC on
2026-12-16, and this section about 18 hours later (`4b6dd846`). The history cannot say which day is right, so neither is changed.

The first answer is the approval `AUTONOMOUS_DEVELOPMENT_CHARTER.md` line 45 requires. Section 0b above says in its own
words that round 22 had no merge approval of any kind and that "Hold round 22 here" created none; this entry is that
approval, given afterwards and separately.

**What it authorizes, and nothing wider:**

| | |
|---|---|
| Authorized | Merging PR [231](https://github.com/fullstackfull/lavkoo/pull/231) — round 22, 23 commits over twelve passes, head `1f05b277` — into `main` as a true merge commit. **Done 2026-12-16T05:59:52Z**: `main` became `07699b5a`, parents `d6ab662b` and `1f05b277`, and `git diff --stat 1f05b277 07699b5a` was empty |
| Authorized | Leaving `claude/r22-merge-record` on the remote as it is, with **no pull request**. The branch is not deleted and not merged; its content was rewritten into `EXECUTION_STATE.md` on a later branch instead |
| NOT authorized | Any production deploy or release; advancing `PILOT_BASELINE`; any production DB access, migration, export or backup; real payments or shipping; credentials rotation; force-push or history rewrite; a seller app version change; opening G0 |
| NOT authorized | Merging any LATER round, and opening a pull request for `claude/r22-merge-record` at any time |
| Review gates on the day it went in | It touched R1 and R6, and each of them was open: no reviewer is named and no outcome is written ([REVIEW_GATES.md](REVIEW_GATES.md#what-went-into-main-and-which-gate-was-open)). The answer above is leave to merge; it is not the outcome of a review, and those readings are still owed |

**The run the merge rested on.** [49679238590](https://github.com/fullstackfull/lavkoo/actions/runs/49679238590) on
`1f05b277`, read at completion: **62 jobs `success`, 2 `skipped`, 1 `failure`**, the failure being `Deployment overlay
(artifact, deploys nothing)` — section 0 row 12, which cannot go green on any pull request. The two skips are the same
two deliberate conditionals section 0a names.

**And `main`'s own run on the merge was wholly clean**, as `main`'s own runs are when they pass -- `1a47e320` (round 20's merge) reported the same 60/5/0, and this is not a first.
[49730974276](https://github.com/fullstackfull/lavkoo/actions/runs/49730974276) on `07699b5a`: **60 jobs `success`, 5
`skipped`, no failure of any kind.** It is clean because the five skipped jobs are pull-request jobs — the two overlay
jobs, `Saudi baseline expectations unchanged`, the release-stage rehearsal and the storefront-flag measurement — so on a
push to `main` the standing overlay red neither passes nor fails. **This changes nothing about the deployment backlog**,
which row 12 measures and which a merge does not touch; what changed is only which jobs ran.

## 0d. ANSWERED — "ادمج عند الأخضر": round 23 may be merged into `main` when CI is green (2026-12-16), and WAS, as `1684e835`

**The owner answered, in this session, on 2026-12-16: "ادمج عند الأخضر"** — merge when green. The question put to them,
in their own language, was: *"هل أدمج الجولة 23 في `main` إذا جاء تشغيل CI أخضر؟"* — do I merge round 23 into `main` if
the CI run comes back green?

**Written down after the merge.** This section was first committed by `4b6dd846` at 23:52 UTC, 34 minutes after the merge, and
nothing written before the merge says that it was allowed: not its message, and not the description of the pull request. So it is a
COUNTER-EXAMPLE to the rule that an approval is committed first, and
[`WHAT-EACH-MERGE-RESTS-ON.md`](WHAT-EACH-MERGE-RESTS-ON.md) lists it as one. A later confirmation would not change the order.

**What it authorizes, and nothing wider:**

| | |
|---|---|
| Authorized | Merging PR [232](https://github.com/fullstackfull/lavkoo/pull/232) — round 23, 12 commits, head `cdb194dc` — into `main` as a true merge commit, once its CI run is green. **Done 2026-12-16T23:17:58Z**: `main` is `1684e835`, parents `07699b5a` and `cdb194dc`, and `git diff --name-only cdb194dc 1684e835` is empty |
| "Green" means | Every job `success` or a deliberate `skipped`, EXCEPT the two deployment jobs — `Deployment overlay (artifact, deploys nothing)` and `What this change asks of a deployment` — which are red by design on this round because the release deletes `app/Traits/RecaptchaTrait.php`, a thing an overlay cannot do. **A THIRD red was NOT covered**: the rule stated back to the owner before the merge was that any other red is fixed and a new run read, not merged around |
| NOT authorized | Any production deploy or release; advancing `PILOT_BASELINE`; any production DB access, migration, export or backup; real payments or shipping; credentials rotation; force-push or history rewrite; a seller app version change; opening G0 |
| NOT authorized | Merging any LATER round. This answer names round 23. A future round asks again |
| Review gates on the day it went in | It touched R1, R4 and R6, and each of them was open: no reviewer is named and no outcome is written ([REVIEW_GATES.md](REVIEW_GATES.md#what-went-into-main-and-which-gate-was-open)). The answer above is leave to merge; it is not the outcome of a review, and those readings are still owed |

**The run the merge rested on, and why it took three attempts.**
[49889156771](https://github.com/fullstackfull/lavkoo/actions/runs/49889156771) on `cdb194dc`. Attempt 1 completed **44
`success`, 2 `skipped`, 19 `failure`** — and seventeen of those nineteen were a **Docker Hub outage on GitHub's
runners**, not this change: each has an 80-line log, three `docker pull` attempts and `failed to authorize: failed to
fetch oauth token: unexpected status from POST request to https://auth.docker.io/token`, then `Could not open input
file: scripts/ci/language-files-unchanged.php` because the test step never started. Probed from this session's own
container at the time, `auth.docker.io` answered with HTTP 200 and a real token, so Docker Hub was up and the runners
could not authorize against it. Two `rerun-failed-jobs` calls later — attempt 2 at **56/2/7** as the outage cleared
mid-attempt, attempt 3 at **61 `success`, 2 `skipped`, 2 `failure`** — the only reds left were the two deployment jobs
this entry names, which is the condition above. The seventeen were reported to the owner as a comment on the pull
request ([issuecomment-7784772938](https://github.com/fullstackfull/lavkoo/pull/232#issuecomment-7784772938)) with the
verbatim log and the job ids, rather than left to read as this round's reds.

**`main`'s own run on `1684e835` is [49930026615](https://github.com/fullstackfull/lavkoo/actions/runs/49930026615),
and it concluded `success`** at 2026-12-17T00:48:15Z: 60 jobs successful, 5 skipped, 0 failures. The five skipped are
the pull-request-only jobs, the two deployment-overlay jobs among them, so this run neither confirms nor clears the two
reds the approval above was read against -- those jobs did not run. It says that every job a merge to `main` does run is
green on the merged tree.

## 1. Money and finance

### The eight numbered financial decisions

All eight are in `OPEN-FINANCIAL-DECISIONS.md`, each with what the platform does today, the options, what is blocked,
what is already done, and what is prepared and dormant.

| № | The decision | Prepared? |
|---|---|---|
| 1 | What a loyalty point is worth (E-14, LF-1, LF-2) | `WhatAPointIsWorth`, `4f349593` |
| 2 | Which currency a courier is paid in for a non-Saudi order (C-15) | `WhatACourierIsPaidIn`, `8614ca13` |
| 3 | Whether an admin-cancelled wallet-paid order refunds itself (E-13) | `WhenACancellationRefundsTheWallet`, `00f7670c` |
| 4 | What a payment a gateway took is worth in the stored unit (E-V1) | prepared |
| 5 | What happens when a refund takes back more points than the customer holds | `WhenARefundWouldTakePointsBelowZero` |
| 6 | What happens to the market accounts stamped with the wrong company | — |
| 7 | Which sale a gateway refund of a multi-vendor payment belongs to (D2-15) | — |
| 8 | Which date the dashboard's chart of a MONTH credits a day's takings to | 8A recommended; today's answer pinned |
| 9 | How a figure summed over SIX currencies is displayed, where no table row can carry it | **ANSWERED 2026-12-26 by the owner's decision 1 (F-045): the field shows and stores the decimals of the currency, repair (a) below. What follows is the state until then.** **DECIDED 2026-12-21 under the delegation — a BLOCK PER CURRENCY, shipped off. Built: the transaction-report and expense summary documents, the store's earning card, the admin earning page's cards and payment panel, and since 2026-12-22 the cards and panels of nine report screens, the vendor earning page's card among them, and the tax reports. Only the charts read the sum, by decision. `DECISIONS.md`, "Owner-register decision §3.7" and "sixth surface"** |

### Item 9, which is a LAYOUT question and the last thing holding the currency lane

> **DECIDED 2026-12-21 under the owner's delegation of 2026-12-20: a BLOCK PER CURRENCY, shipped off.** The recommendation below was
> taken as written. Its code half is built for the FOURTH of the five surfaces — the two transaction-report summary documents, 27 of the
> 32 cells — and the full record, with what reverses it, is in `docs/gcc/DECISIONS.md` under "Owner-register decision §3.7". **Since then
> (2026-12-22) the expense summary document, `total_store_earning`, and the cards and payment panel of the admin earning page are built
> too, and so are the vendor earning page's `total_earning` card, the payment panels of the order and transaction reports and the tax
> reports.** The charts were decided to stay one series. The sentence below that the data side "has NOT been written" is out of date for what is built; everything
> else here is kept as it stood.

Everything in the money-labelling lane that is a table has been put right: a table row can carry a currency, so
the order reports, the transaction reports, the product sheets, the admin earning report and the four per-order
PDFs each print the money the sale was actually made in. **Five surfaces are left, and they are left for one
reason: none of them is a row.**

| surface | what it is | why a currency cannot just be added |
|---|---|---|
| the vendor earning page's CHART | one series over every vendor and every currency | a line mixing riyals and dinars is a figure nobody can act on |
| the `total_earning` card above that table | one scalar | the same, in one number |
| `total_store_earning` on the vendor report | one scalar | the same |
| `order_transaction_summary_report_pdf` (admin 14 cells, vendor 13) | a block of labelled period totals | six markets means six blocks, or a column per market |
| `expense_transaction_summary_report_pdf` (5 cells) | the same shape | the same |

The table under the chart and the cards is ALREADY per-currency, so the vendor earning page is internally
inconsistent in a way it was not before this round: the table is right and the three figures above it still
convert everything into today's default. That is a reason to answer rather than a reason to revert the table.

**The recommendation: one series per currency and one block per currency** — six short blocks beside each other
rather than one wrong number — because a mixed total is not a smaller truth, it is a different and false one.

**What is prepared, and what deliberately is not.** The data side is small and well understood:
`TransectionReportPdfService` accumulates sixteen totals in one loop over the transactions, so grouping that loop
by the order's currency is a handful of lines and reuses all thirteen of its calculators untouched. It has NOT
been written, and that is the point: an unused method with no caller is dead code, and which shape the display
takes decides what the method should return. One answer settles all five surfaces at once; until it comes, the
three PDF documents' 32 cells and the two scalars stay exactly as they are, converting consistently, which is the
state they have always been in.

### Three measured arithmetic defects, which are not preferences

These are the rows to read before the rest, because each is wrong at a reachable setting rather than merely
undecided. All three sat behind financial decision 1 and the E-01 family, which is why none was repaired at first.

- **`e:396` — the top-up's double conversion. DECIDED AND BUILT ON 2026-12-22 under the delegation (DECISIONS.md, financial decision 12); nothing here is asked of you.** As it was written: The gateway top-up converts the payment into the default currency
  and the writer converts it straight back. The card records that this **loses money at a setting the admin field
  allows**, and that conversions two and three cancel exactly, so the stored figure is `Convert::usdPaymentModule`'s
  answer and nothing else.
- **`e:437` — a conversion credits what was paid.** The floor half is closed and measured; the card calls the other
  half bigger than it had described, and names what is still not covered: nothing restates a balance already written.
- **`d:146` — the commission half is fixed** (`Helpers::seller_sales_commission()` charged 1.23 where 1.235 was
  owed — four fils in every dinar the platform is owed — and now rounds to the order's own currency). What is left is
  `Convert::default()`, read by the loyalty credit: on today's riyal platform that rounding loses nothing; on a
  three-decimal default currency it loses a tenth of a fils per unit. **That two-decimal clause was
  decided under the delegation on 2026-12-22, and not by the owner**, behind a setting that ships at two decimals; what a point
  is worth stays financial decision 1 above.
  **The RATE clause of this row was DECIDED on 2026-12-21 under the delegation and is no longer open.** It was a
  separate question the code itself had written down: what the credit does when the store holds NO factor to convert at.
  Measured, three of the four such stores were a 500 after the order was already delivered and settled, and the fourth
  credited 3.75 times the points meant, in silence; and the panels, which convert through a different helper, credited at
  a factor the store does not hold in all four. **The points are now set aside and recorded, and the order's own
  business goes ahead.** The full record, with the option refused and what reverses it, is in `DECISIONS.md` under
  "Owner-register decision d:146 (the rate clause)".

### Reserved money rules (D18 and its family)

`e:352` (who earns, across the delivery paths) and `e:353` (per-line recorded points), both built on 2026-12-23 behind settings that ship off, `e:395` (the cent the three POS
paths and checkout disagreed on: built on 2026-12-23 behind a setting), `e:397` (one arithmetic helper across three credits: built on 2026-12-22 behind a setting, financial decision 12), `d:144` (the stored unit: built
without rewriting a stored figure), `d:614` (built; its three gateway settings ship off), `c:353` (per-account fulfilment currency),
`j:109` (Saudi whole numbers: built, the setting ships off), `j:427` (each market's own points rate: built on 2026-12-23), `b:363` (the unit of a
fixed-amount deal: built and proven), `m:930` (each market's own provider account and currency: built on 2026-12-24). None of these waits for an
answer now; what is still open of them is in the tracker's own row.

### Also still money, from the numbered owner items

- **Item 2 — releasing the percentage-coupon fix.** Approved as a fix, not as a release. The recommendation on
  record is to switch it on in staging against the measured table first.
- **Item 7 — the coupon budget is compared as a `float`** against `decimal(18,12)`, so a cart exactly at its budget
  is refused by a hair. `bccomp` at scale 12 is proposed and not applied, because it is a financial control.
- **Item 11 — a return naming no order line restocks its typed quantity uncapped**, and an order EDIT opens a second
  way in (14 units back for 13 that left the shelf). What a return with no order line *means* was the question.
  **Decided under the delegation, and not by the owner:** nothing goes back until a line names it, behind a setting that ships off (`DECISIONS.md`, §3.10).
- **RF-07 — the return-amount comparison.** Implemented on `gcc/r7-seller-isolation` **before** the decision was
  given, which the record states plainly. Three options: (a) exact decimal comparison, which is what the branch
  does; (b) numeric rounded to the store's decimals, which treats a Kuwaiti fils as noise; (c) revert. The branch
  must not merge before this is settled.
- **Item 19 — which currencies this MyFatoorah account is contracted and verified to settle. ANSWERED 2026-12-24 (decision 5):** the currencies
  the account of each country is written down as taking, else the market's own, and no conversion to the dollar. As it was asked: Four of the six
  markets cannot take the one gateway we have integrated. Nothing is broken; the policy is refusing a currency the
  account may not be able to settle.

### Two money questions this register did not carry, found by reading the blocked list

- **`d:238` and `d:241` — is an order edit's RETURN a share of the original payment?** Four of the six paths that give
  money back now ask what the buyer actually paid rather than converting the stored figure at today's rate. The two that
  do not are the admin's and the vendor's "return amount" screens, and they are different in kind: they credit
  `edit_return_amount` RAW, with no conversion of any kind, so there is no rate in them to take out. Making them a share
  of the original payment would CHANGE what an order edit refunds, which is a money rule and not a wiring decision.
  **No recommendation:** today's behaviour is at least consistent, and which of the two an order edit is meant to be is a
  business answer. `D1-10-REFUND-FROM-ORIGINAL-PAYMENT.md` holds the measurement.
  **Decided under the delegation on 2026-12-23, and not by the owner:** yes, it is a refund and gives back its share of what was paid, behind the two
  settings that ship off (`DECISIONS.md`, `d:241`).
- **`i:140` — whose money is a rider's cash-in-hand figure?** `CashCollectEvent` carries no order: it carries a rider's
  cash across many orders, so by construction the figure is the collecting operator's money and not one market's.
  **The recommendation is today's behaviour**, which the card already pins with tests: leave it as the operator's,
  because giving it another owner would be asserting that a rider's float belongs to a market.
  **Decided on 2026-12-23 under the owner's delegation of 2026-12-20:** the cash is kept in each currency of the orders it came from, behind a
  setting that ships off. It names a currency and no market, so nothing is asserted about the float. See `DECISIONS.md`.

---

## 2. Product and policy decisions that are not money

| Where | The question | Note |
|---|---|---|
| `a:211` / GCC-01 | Does a storefront need an identity distinct from its country? | Architectural: every market key IS the ISO country code, across a dozen tables and the `X-Storefront` header. **It cannot be built dormant, because the point of it is that the key changes.** Nothing is blocked today; it is what a seventh storefront in one country would need **Answered under the delegation on 2026-12-22:** the identity is additive and the key does not change, so it could be built dormant |
| `a:234` / GCC-17 | Who owns a promotion's market | Neither table is created by a migration of this repository **Decided and built on 2026-12-22 (`DECISIONS.md`, `a:234`): a set of markets in the mapping table** |
| `a:576` | The canonical phone column, or a suffix scan | A migration over live data, to be counted first |
| `a:779` | Retention versus anonymisation: does deleting an account have to weigh ORDERS? | Today a customer with a delivered order and no balance movement is removed outright and the order names a row that is gone |
| `b:29` | Is the Auction add-on in scope for the six markets? | The module **is not in this repository**, so there is nothing to scope **Built 2026-12-23 without a ruling:** the platform decides where auctions are offered, whatever the add-on holds. |
| `b:404` | The chosen canonical URL form — does the Saudi root stay at `/` or redirect to `/sa`? | The per-storefront redirect rules are built, and found a real defect doing it **Answered by D2 and built on 2026-12-22:** it stays at `/` |
| `d:360` / PERM-05 | The per-guest secret on every guest route | **DECIDED 2026-12-22 under the delegation and BUILT, ships off** (`gcc.identity.guest_id.proof`, DECISIONS.md PERM-05). Only the customer app has guests, so only it needs a release |
| `d:77` / GCC-13, D1-03 | **The shape of an invoice number, and the moment it is issued** | **ANSWERED 2026-12-24 (decision 1):** a series of its own for each company, beside the order's number; it is given at the sale, from the day that company names, and what was issued before that day is not renumbered. As it was asked: The format has NO default on purpose -- a made-up invoice number is a made-up identifier on a tax document -- so nothing is numbered until you choose one, and Saudi Arabia's invoice is unchanged byte for byte meanwhile. **2026-12-04 MEASURED the moment and did not decide it:** the number is allocated BY THE RENDER, so opening an invoice (since 2026-12-22 also the customer's own download, the copy for the order e-mail, both till receipts and the seller app's receipt answer) is what issues it -- a GET of the panel's `generate-invoice` or of the vendor's own copy, whichever operator gets there first. An invoice opened and never sent has therefore spent a number out of that company's series. Eight cases of `InvoiceSeriesNumberOnTheScreenTest` pin that behaviour on SQLite and on MariaDB 10.11.14 and NAME it rather than approve it; rule that assignment belongs at SENDING, or at payment, and that file is what changes. Every other clause of the criterion is now driven |
| `g:254` `g:255` `g:298` / G-12, G-16 | One role plus a set of countries, or a role per country and company? And is an entity scope worth having while `legal_entities.country` is UNIQUE? | An entity scope selects exactly the rows a country scope already selects **`g:254` and `g:255` were answered under the delegation on 2026-12-22 and are built, off as they ship: a role per country that only takes away, and the country is the company (DECISIONS.md, `g:254`)** |
| `g:299` | What counts as a **large** refund, and which action classes need a second approver | No code can pick a threshold **Built under the delegation and ships off:** a limit per currency and a second person for each class; which of them are switched on, and the limits, are still yours |
| `g:299` | Which actions may not proceed without their audit line | Each one added turns a missing note into a refused action **The sensitive actions are settled and proven (`g:299` is MET);** the classes that are not audited at all remain a question of breadth |
| `g:341` | Encrypting `live_values` at rest | Rewrites stored live credentials: a migration over production secrets. DR-1 and DR-2 sit here **Decided and built on 2026-12-22, ships off; the operator's conversion is left** |
| `h:105` | Which postal-code pattern to enforce per country | **DECIDED 2026-12-21 under the delegation — the PATTERNS STAND (the UPU's published formats, with the Emirates and Qatar operating none) and enforcement is now PER MARKET, shipping off in every one. `DECISIONS.md`, "Owner-register decision h:105". THE NOTE BELOW HAS BEEN OUT OF DATE SINCE ROUND 15: `MarketPostalCode` and `assertPostalCode()` have held every market's format since 2026-12-06, and all four checks this criterion names exist. The gap that was real is that `enforced` was ONE boolean over all six, so the only settings were judge nothing anywhere and judge everything everywhere — and the question is literally WHICH MARKETS. `enforced_in` now names them one at a time. WHICH to name is a POINT-4 item: it needs the stored codes of production addresses read, and that query is written out in the record and NOT run.** Recorded as found: No market has a postal-code rule at all, Saudi included **2026-12-22:** the four checks now run where an address is saved (`DECISIONS.md`, "An address in one of the five other markets is judged where it is saved"). |
| `i:357` | What a campaign budget caps, who may raise it, and whether the one active flash deal stays system-wide | Also decides whose money a campaign spends. **Decided and built 2026-12-23 under the delegation:** a campaign owns no money; the budget is each coupon's own, in its own currency. The flash deal is left as it is |
| `i:261` | Do the admin's coupons addressed to EVERY vendor count as a vendor's **own**? | 86 cases prove a seller and a vendor edit, switch and view nothing outside their own six rows -- on four engines, and under strict mode since run 729 -- but those six rows INCLUDE the admin's two addressed to every vendor, one of them borne by the platform. So the criterion's words are wider than what is proved, and no test settles which reading was meant; a test can only pin the answer you give. The same answer settles REPOINTED: a vendor-added coupon the admin re-addressed to every vendor is deletable by any vendor on both surfaces today. **Decided and built 2026-12-23 under the delegation: no,** behind a setting that ships off |
| `k:467` `k:468` / K-06, K-12 | How long an unsent offline sale may sit, and who may remove a failed one | **DECIDED 2026-12-21 under the delegation — TWO DAYS makes a queued POS sale OVERDUE, and an overdue sale is no longer the seller's to remove. `DECISIONS.md`, "Owner-register decision K-06/K-12". Nothing is deleted, nothing stops being sent: the register's own recommendation («يومان + مدير المتجر»), with the MANAGER half written out as the executive step and NOT built — the seller app has no manager, staff member or role of any kind, so that authority has to come from the server, which is a backend change, a contract change and an app release. THE TEXT BELOW WAS RIGHT: there was no behaviour to assert, because there was no rule in time at all — `maxAttempts` bounds the REPLAYS and `createdAt` was read by nothing for a limit.** Recorded as found: Until answered there is no behaviour for a test to assert. **The manager half is built since 2026-12-23, switched off (DECISIONS.md)** |
| `m:618`, `d:383` | POS and marketplace sales: same storefront rule, or declared out of scope | **The POS half is SETTLED (I2-09) and all three tills now carry the gate. The MARKETPLACE half was DECIDED 2026-12-22 under the delegation (DECISIONS.md, d:383): an order placed before the stop is an obligation and is dispatched; one placed after it is held for a person behind a setting that ships as today. Before that, 2026-12-04 PINNED today's answer instead of deciding it:** a channel obligation of a market a person has PAUSED is still materialised, and is stamped with that market, proved by two cases of `ChannelDispatchTest`. `ChannelOrderMaterializer` is exempt in `OrderCreatorRegister` as `not_a_new_sale`, on the reading that the gate refuses the START of a sale and never an obligation the platform already owes. Those two cases still hold for the shipped reading. What stays open is `m:618`, the storefront such a sale is recorded under (#49) |
| `m:1015` | Whether six legal entities' files and backups may sit in one place | **A legal reading nobody has given.** The engineering half is written (2026-12-23): [each market examined](./audits/2026-12-22-six-markets/01-files-uploads-rollback-backups.md). The questions are 14 to 16 of R6 |
| Item 8 | An SEO rule's `to_path` may be an absolute URL off the platform, by existing design | Admin-authored, not visitor-reachable. Close it or accept it |
| Item 12 | Which date a MONTH chart credits a day's takings to | 8A recommended; the month total is already right, which is why it was never reported |
| Item 13 | A `guest_id` that is not a number shares one cart between callers | A recommended: refuse a non-positive-integer id at the door. Cost: a released client that sends one stops working, and nobody here knows whether one does |
| Item 18 | Two seller notifications the installer seeds and a vendor can switch on are never sent | A recommended: add both entries. It **starts** sending two messages nobody receives today |
| `sent_at` | What `sent_at` on the abandoned-cart ledger means | Today a reminder the mail server refused carries a `sent_at` exactly like a delivered one, so every counter reading not-null as "sent" is counting ATTEMPTS. Separating them needs a second column or a status |
| `i:332` `i:357` / Q-04 | Are a coupon's usage limit and "first order" counted per STORE, or per customer across countries — and are the eligible products per store? | **ANSWERED BEFORE IT WAS ASKED, read 2026-12-22: per STORE.** GCC-17 (`DECISIONS.md`:32) says it in as many words, «each store has its own amounts, currency, limits, eligible items and redemption», so nothing is owed here. The code of both rows was built on 2026-12-23. What follows is what was asked. Written out in full as Q-04 of `audits/2026-11-12-0115-discovery-01/11-open-decisions-for-owner.md`. The mechanism is built and both halves are reachable; no code can pick which counting the business means |
| `a:734` / Q-15 | What the marketing consent model is per channel and per market, and whether a cart reminder may be sent before a consent is recorded | Q-15 of the same report, which says in its own words that it needs a legal reading. The record, the gate and the ways to stop exist for every channel that has a sender, behind switches that ship off (`DECISIONS.md`, `a:734`), so the answer is a legal reading of the policy per market and no longer a schema |
| `i:455` `j:329` / Q-16 | Which legal-document versions are approved, by whom and from what date — and whether a checkout is REFUSED when a required text was not accepted | **ANSWERED 2026-12-24 (decision 6):** the pages of today are kept as version 1, each country has versions of its own, and no legal approval is claimed. What is left is running the command on the live shop. As it was asked: Q-16 of the same report. The store, the versioning and the acceptance record are built; the DATA is yours to write, and `gcc:storefront:saudi-legal-baseline` is the command that writes it once you have **`i:856` and `i:858` left this row on 2026-12-23: the audit is complete and each finding of it has a criterion.** |
| `i:861` / R-105 | How long each historical table is kept: the audit trail, the ledgers, the stock movements and the orders | **ANSWERED 2026-12-24 (decision 7):** the days are set per country and per kind of record in the panel, and nothing is deleted by itself for now. As it was asked: No job removes such a row by itself, so nothing is lost while this is open. A period needs a legal reading per country, and a shorter one than the law asks for cannot be undone |
| `i:113` `m:780` / Q-32, Q-44 | Which Firebase project each app sends through, and whether the one `lavkoo_seller` topic is retired for per-store topics | Q-32 and Q-44 of the same report. Not only a decision: a per-market topic SILENCES a market until its own app build subscribes to its own name, which is a release in another repository |
| `l:231` / L-13 | What personal data an alert body and a platform-admin list may show | A notification is read on a lock screen by whoever holds the phone, so an entity id in an alert body needs this answered before the alert is built **The alert half was decided under the delegation on 2026-12-22 (DECISIONS.md, `l:231`): the push names nobody and nothing, and the rows are asked for by whoever may see them** |
| `k:206` `k:207` / Item 4 | Whether the seller app's VAT and tax surface is BOUND to the markets a token was granted, or RETIRED | `ATTENTION-SELLER-VAT-REPORT-IS-NOT-MARKET-SCOPED.md` holds both parts. Binding it narrows a figure a seller is shown today, across 58 routes, which is why it was not done under the delegation. **Decided and built 2026-12-23 under the delegation:** the 58 routes are closed whole to a shop limited to some markets, and answer every other shop as before |
| `k:391` | Whether a shop's staff get push tokens of their own, or only the account holder's device is registered | The criterion offers your acceptance as its own second branch. Today the shop's staff have no token of their own to store one in. **The first branch was built under the delegation on 2026-12-23**, behind a setting that ships off (`DECISIONS.md`, `k:391`); the acceptance was not given |
| `i:588` | Whether the four tax-template help sentences that claim compliance OF THE BUSINESS may stand | Tolerated by name, and the naming is what stops them drifting: 13 data sets prove a reworded text, another key or an unlisted view is not tolerated, so the list can only shrink. **The decision is only part of this row** — the rest is coverage this repository can widen, and the card names it **Decided under the delegation and built on 2026-12-23:** none of the four stands. Each now says what the field is for, and no text is tolerated by name. |
| `m:1259` | The ids of `OPEN_QUESTIONS.md` that read OPEN | **DECIDED 2026-12-22 under the delegation — nobody owes an answer for this row.** Its criterion asks for one register that SHOWS each open question with its status and answer, which is a property of the register and not of the answers. The register read 59 of 60 as unanswered because it did not read the records that answer them; it now names the record, by file and line, behind each answer and says what the answer leaves open. The questions that are open stay with the lists they come from. `DECISIONS.md`, "Owner-register decision m:1259" |
| `a:234` / GCC-17 | Who owns a promotion's market — the same question as `a:234`, one criterion on | **New, 2026-12-18, from reading the blocked list's unclassified rows.** `banners` and `flash_deals` have no market column and no derivation of their own, and no migration in this repository creates either table. The ledger half of the same criterion is closed: `wallet_transactions` and `loyalty_point_transactions` are `storefront` now. Giving a promotion a market is GCC-17's decision and nothing else moves this row **Decided and built on 2026-12-22 (`DECISIONS.md`, `a:234`): a set of markets in the mapping table** |
| `h:484` / H2 | Does an Amazon listing get a row per MARKETPLACE, or stay one row per account? | **New, 2026-12-18.** A listing is keyed `(account_id, listing_key)`, so one SKU sold in two marketplaces of one account is ONE row carrying no marketplace. The safe half is built — a price or stock patch **refuses** an account that spans more than one country (`CANNOT_BE_DECIDED`, nothing written) rather than taking the first id. Writing to the listing's own marketplace needs a change to that unique key and to the single currency an account carries, which is a schema decision and not a coding gap. **Settled under the delegation, 2026-12-23 (DECISIONS.md):** one account for each country, so neither the key nor the currency changes |
| `b:52` | Does a GLOBAL digital-stock write count as a price writer? | **New, 2026-12-18.** A product that is digital and sold in two countries has BOTH rows written by one sentinel. If that counts as a price writer the criterion can never be MET as worded; if it does not, it is MET once the three remaining writers are driven through their own routes. A ruling about what the requirement means, not a coding decision — and the row is double-gated, the other gate being a two-market product world no fixture builds |
| `k:413` / K-18, Q-43 (risk R-117) | Does the seller app follow a storefront's theme at all, or keep its own? | **New, 2026-12-18.** The image rules of both seller forms are written down as they stand and pinned by 26 tests (registration and the shop form disagree about the shop banner, 3:1 against 4:1, recorded and not harmonised). The criterion cannot be MET while the decision reads `active_theme`: any fixed per-slot answer changes what a seller sees for some config value, which is the report's own reason for stopping short. **One line is left to repoint** once R-117 is answered and GCC-07 lands, so what is left here is a line of code and what blocks it is the ruling. **Settled under the delegation on 2026-12-23 (DECISIONS.md): the images are the shop's and follow no theme. Built.** |
| `m:1193` | Whether report 10's proposed test packages B14 to B17 and A14 are approved | **DECIDED 2026-12-22 under the delegation, as item D1 of [`OWNER_DECISIONS_AR.md`](OWNER_DECISIONS_AR.md) — report 09 keeps its thirteen axes, and the one axis that was missing, leaked integration keys, is A15 in [`THREAT_MODEL.md`](THREAT_MODEL.md).** Webhook mixing is asked under A11 and A2, which report 09 does define. The packages are packages of tests and not axes: the threat model says by file which of them exist, and B14 is written. `DECISIONS.md`, "Owner-register decision m:1193". What follows is what was asked. **New, 2026-12-18.** Report 09 §2.2 says in as many words that they "were not defined in this report; they are added after the owner's approval", so the axis a threat-model class names does not exist until you approve it. Seven of the nine classes have an axis, one waits on B15, and one needs a keys axis nobody has written. `ThreatModelTest` goes RED the day the packages are approved, so the model is brought up to date instead of keeping a sentence that stopped being true |

---

### ANSWERED 2026-12-19 — the eleven criterion restatements, each to the wording its own row recommended («ابدأ بالخمسة»)

Each of these eleven was CODED or MISSING **on its own literal wording only**. In every case the platform's behaviour was
chosen for a stated reason, the reason was in the card, and a recommendation was on record. What was needed was one word a
row: restate the criterion, or rule that the behaviour changes.

**ANSWERED on 2026-12-19: restate all eleven, each to the wording its own row recommends.** The owner's «ابدأ بالخمسة»
approved the five of [`OWNER_DECISIONS_AR.md`](OWNER_DECISIONS_AR.md) §8, of which this was decision 37, and the approval and its
limits are recorded in [`DECISIONS.md`](DECISIONS.md). Carried out on 2026-12-20: every one of the eleven criteria now carries the
restated wording in the tracker, with **the wording it replaced quoted verbatim on its own row** so the change is visible to any
reader rather than silent.

**All eleven went to MET, and that is the part a reader should check hardest.** The ruling settles the WORDING; it does not prove
anything, and a mark may move only where the evidence ALREADY covered the new words. Each row below names the test that covers them
and what the restatement does NOT buy. Nine were CODED and two -- `f:47` and `m:1412` -- were MISSING, so the figures move
**1,593 -> 1,604 MET, 96 -> 87 CODED, 77 -> 75 MISSING of the same 1,766**. **The proven share rose from 90.2% to 90.8% because eleven
criteria were re-worded on the owner's ruling, not because anything was built**, and the dashboard says so where it states the
figures. Every row's old wording is in the tracker, so the move can be read back and undone by a reader who disagrees with it.

| criterion | what it asked for | what the platform does, and why | the ruling, and where the mark went |
|---|---|---|---|
| `f:47` | a publish in AE does not wake SA's apps | one FCM topic, kept on purpose: every customer app subscribes to `theme_updates_user_app` before login, so a per-market topic would SILENCE a market until its own build shipped. The wasted wake is measured harmless — the beacon carries no theme content and names the market it was for | **RULED: restated**, to I1-05's own wording. It now reads *"A publish in AE does not clear SA's cached theme, and does not wake another market's apps or is documented as global"*. **MISSING -> MET** on `StorefrontThemePublishTest`'s two per-storefront forget cases for the cache half and on `ThemeSyncBeacon`'s docblock with `BeaconsThatWakeEveryMarketTest` for the global branch. DOES NOT BUY: a per-market topic, and no client has been seen ignoring a beacon by its `storefront` key |
| `d:424` | a return with a wrong HMAC runs the failure hook | the hook was taken OFF that path on purpose: the address is public and a payment id is guessable, so running it would be a side effect on somebody else's order. Nothing paid is marked paid, which is asserted | **RULED: restated**, so that a request which cannot prove it is the gateway decides nothing -- the one of the eleven whose alternative would have been a security regression rather than merely a different choice. **CODED -> MET** on `PaymobSaudiBaselineTest`'s two named cases (the signature one covering four shapes). DOES NOT BUY: an unauthentic return still releases no hold, which the authentic return, the server-to-server confirmation and the recovery sweep each do instead |
| `m:1412` | a per-head CI table is published and every head has a run | all three tables are published and regenerated. The eight heads with no run belong to CLOSED pull requests based on branches other than `main`, so the clause read literally is satisfied only by pushing to closed pull requests' branches | **RULED: restated**, "every head" read as every OPEN head. **MISSING -> MET on a reading taken 2026-12-20, not on the stale one this row carried**: `lavkoo` 233 of 233 heads with a run and 0 without, the two app tables regenerated beside it, and 1 open pull request in `lavkoo` with 0 in each app -- so all eight runless heads are closed pull requests'. CORRECTED 2026-12-22: the customer app's committed table had been read on 2026-12-05 and held 29 heads of 35; both app tables were read again that day (35 heads with 1 runless, 29 with 7), so the eight and the reading stand. SAID AGAINST IT: for the apps the clause holds on an EMPTY open set, which proves nothing, and the reading is dated in the same way `m:24` is |
| `i:589` | configuration and PR bodies state that readiness is an engineering default | both places a run can read say it, and a case reads them. The third place the criterion names is pull request 38's BODY, which is in no tree, so no test can ever be written for it | **RULED: restated**, narrowed to the two places a run can reach -- "Configuration and the handoff record". **CODED -> MET** on `TheCurrentDocumentsNeverClaimMoreThanTheyShowTest`'s named case, whose teeth are measured. DOES NOT BUY: pull request 38's body is still unconfirmed, and the criterion no longer asks anyone to confirm it |
| `m:541` | the listed subsystems follow the scope, legal-entity included | a scope keyed by COUNTRY exists and selects exactly the rows an entity scope would, because `legal_entities.country` is UNIQUE. No scope keyed by entity exists | **RULED: restated**, the equivalence accepted; the clause now reads "a restricted employee reaches exactly the legal entities of their own markets". **CODED -> MET** on `ACountryScopeIsACompanyScopeTest` (6 tests, three mutations each watched red) with the eight families already closed. DOES NOT BUY: no column keyed by entity exists, and **the day a country may hold two companies this row goes back to MISSING** -- which the test asserts for itself |
| `i:137` | an order notification reads "exactly as today" | true while the switches are off and in a queue, and FALSE inside a process already narrowed to another market: a recordless order notified inside a payment taken elsewhere is told the PLATFORM's money, deliberately, because a legacy order's amounts are in it. Measured on both heads | **RULED: restated**, "exactly as today" replaced by what the platform does -- "in the platform's own money". **CODED -> MET** on the four cases of `OrderNotificationStorefrontTest`, and not on the withdrawn characterization pin. DOES NOT BUY: the difference is unchanged and stays pinned by a test of its own, so wanting a legacy order to follow the market it is notified in is a behaviour change. **Added 2026-12-18** |
| `i:683` | the console's four storefront steps are gated like the panel's | `gcc:storefront:state` takes the same four steps from a shell with a typed `--by` and no role check. All four named cases now exist and are green; what is left is whether a command with no session is in the criterion's scope at all | **RULED: restated**, to the sessions it meant -- "Every change made through the panel". **CODED -> MET** on `AdminStorefrontLifecycleScreenTest` (25 tests / 160 assertions) with `AdminStorefrontRoleFormTest`; teeth measured at 4 of 89 cases. DOES NOT BUY: `gcc:storefront:state` still takes the four steps from a shell and still files `system` as the actor, and its `--as` switch stays OFF because opening it is authorization without authentication. **Added 2026-12-18** |
| `m:963` | a change reaches the server only by the overlay path | the overlay now carries `Modules/` and `public/` too, with the same drift check, backup, journal and rollback. What the tests prove is that a change CAN reach the server that way, not that no other way exists — a deletion and a dependency-manifest change are still refusals by design | **RULED: restated** as the SUPPORTED path, with the drift refusal named, since that refusal is the half a test can carry. **CODED -> MET** on `OverlayDeploymentTest` (65 methods), two of them the refusals that give it teeth. DOES NOT BUY: a deletion and a dependency-manifest change stay refusals by design, and no other path to the server has been closed -- the restated words no longer claim one is. **Added 2026-12-18** |
| `m:24` | a per-head CI table is published and read | all three tables are published, generated and `--check`ed against the remote's heads. The reading is a SNAPSHOT by construction: true of the time it names and of no later moment, which is what a table of heads can be | **RULED: restated**, a dated snapshot accepted -- "as a dated reading, true of the time it names". **CODED -> MET** on the three generated tables, all regenerated 2026-12-20, each carrying the time it was taken. DOES NOT BUY: `--check` is a session's to run and no CI job runs it, and a table cannot name the head of the commit that writes it, so it is stale from the next push -- which IS the snapshot the ruling accepts. **Added 2026-12-18** |
| `i:660` | no order, payment or wallet top-up request leaves the app on a browse-only storefront | the five requests that DO leave are the four due payments of an order the customer ALREADY HAS and "order again", and each is deliberate: `axis-d` holds "Refund, cancel, due-payment, callback and status-check routes of placed orders do not carry the sale gate" as MET, so an app guard on those four would refuse precisely what the server allows and stop a customer settling money they already owe on an order placed before their market was paused; and reorder only refills the cart, where the gate this criterion's screen half proves with four killed mutations then applies. Measured in a test written to MEASURE the five, not to guard them | **RULED: restated**, the clause read as the paths that START a sale. **CODED -> MET** on the screen half's four killed mutations and on each of the five open paths being deliberate -- the four due payments because `axis-d` holds their exemption as MET, and "order again" because it refills the cart and starts no sale. DOES NOT BUY: the measuring test stays as the record of the five, and the card's own limits (no device, one width, a written storefront list, loose stand-ins) are untouched. **Added 2026-12-18** |
| `m:946` | every existing FEATURE carries a reuse class | what exists is a classification of **252 components in 17 subsystem tables**, re-counted on 2026-12-18 and guarded exactly (215 bare classes, 36 qualified, one deferred by name). Its own section 1 says it condenses about 400 annex rows, and the follow-up's 231 open coverage gaps are a figure in a dated report, not a live count. So "every" is a claim about the APPLICATION while the evidence is a classification of components, and no arithmetic over either document closes the gap | **RULED: restated** to what the matrix covers -- "Every subsystem component of the reuse matrix carries a class". **CODED -> MET** on `TheDiscoveryMatricesStillResolveAgainstTheMergedTreeTest::test_every_subsystem_of_the_reuse_matrix_is_classified`, which asserts the census exactly (252, the 215/36/1 split, five class totals) with three mutations confirmed red. DOES NOT BUY: the 231 open coverage gaps are untouched and are a dated figure, and an enumeration of the application's FEATURES is a fresh pass the restated words do not ask for. **Added 2026-12-19** |

### ANSWERED 2026-12-19 — the nine criteria whose subject no longer exists are WITHDRAWN («ابدأ بالخمسة»)

Nine acceptance criteria ask about a SET of open pull requests: the pairs that conflict and what to keep in each, the base every
stacked pull request sits on, a topological merge order across the three repositories, the duplicated work to be named so nothing
is re-implemented, the mapping of the legacy repository's #9-#16, and the CI state of all 99 open heads read per head on
2026-11-18. They are `h:716`, `m:47`, `m:48`, `m:49`, `m:50`, `m:52`, `m:1171`, `m:1407` and `m:1408`.

**That set was ended on purpose.** Every pull request of the programme has since been merged or closed; the one open today is 233,
the review request opened for this branch on 2026-12-19, which is based on `main`, stacked on nothing and without a sibling. So
there is no pair to conflict, no base to stack and no order to compute -- and there never will be again unless the programme goes
back to running many branches at once.

**No work of any kind closes them, and they must not be raised to MET.** A list that says "zero open, nothing to list" would be
true and would prove nothing: vacuous truth is not evidence, and marking them MET on it would inflate the 1,775 by nine.

| | the option | what it costs |
|---|---|---|
| **A — recommended** | **WITHDRAW the nine**, with the reason recorded on each row: a new mark that is not MET and not CODED, excluded from the denominator. The programme's figures then read **1,766** criteria, of which 1,593 MET | the ratio stops being permanently capped by nine rows nothing can close, and the record says exactly why each left. It is a bookkeeping change and changes no behaviour |
| B | **RESTATE them** to the world as it is -- "the open set, whatever its size, is recorded with its bases and conflicts" -- which `INTEGRATION_PR_STATE.md` and `MERGE_ORDER_BRANCHES.md` already generate, and then raise them on that generated evidence | honest, but it rewrites nine requirements to match what was built, which is the thing this programme has refused to do everywhere else |
| C | **Leave them open** | the completion figure can never reach 100%, and every future reader re-derives why nine rows are stuck |

**ANSWERED on 2026-12-19: option A, as recommended.** The owner's «ابدأ بالخمسة» approved the five of
[`OWNER_DECISIONS_AR.md`](OWNER_DECISIONS_AR.md) §8, of which this was one. All nine now carry the mark `[WITHDRAWN]` in the
tracker, each with the reason on its own row, and the programme's denominator is **1,766**: code completion reads 1,689 of
1,766 and proven-by-test 1,593 of 1,766. **The share rose because nine unmeetable rows left the count, not because anything was
proved**, and the dashboard says so in those words where it states the figures. Recorded in [`DECISIONS.md`](DECISIONS.md).

---

## 2a. ANSWERED — "Move them all": the 33 translation keys whose English moved (2026-12-15)

**The owner answered, in this session, on 2026-12-15: "Move them all."** All 33 calls below were repointed to the spelling
translators wrote, the English changed exactly as the table says, and one to four locales a row are now shown their own
language where they were shown the humanised English key. **The census this closes measures zero for the first time since it
was written**: the family opened at 311 keys and nothing in it is open.

**What the answer changed, and nothing wider:**

| | |
|---|---|
| Changed | The 33 `translate()` call families below, at **55 call sites in 47 files**. Each now asks for the sibling spelling, and the English a reader sees moves as the *English if moved* column says |
| Also changed | `.claude/rules/status.md` names the `bg-warning` badge by the shouted word `LIVE`, and that badge now reads `Live` — the one row where a rule in the repository reads differently afterwards. It was put to you as a group of its own, with the rule quoted under it |
| Not changed | No locale's own text. `resources/lang` is untouched by every commit of this round, so no Arabic, Bengali, Hindi or Kurdish wording moved — only which spelling the code asks for |
| Pinned | All 33 rows by name, in `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THEM_ALL` in `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php`. Two tests fail by name if a later pass puts one back, and two more check this table against that list in both directions, so the record below cannot drift from the code |

**Three of the 33 were never wording changes at all**, and only the pass that carried the answer out could see it: the census
reads the key `translate()` is handed and is blind to what PHP concatenates onto the result.
`Digital_Product_variations_are_required` and `discount_can_not_be_more_or_equal_to_the_price` were rendered as
`translate($key) . '!'`, so the sibling ending in `!` renders the same sentence once that `. '!'` goes — and moving the key
while leaving it would have rendered `the price!!`. `write_a_short_description_of_the_blog.` was rendered as
`translate($key).' '`, so its full stop moved into the concatenation. Those three render byte-identical English and reach
four more locales, so they were free corrections all along, held as wording for fifteen passes.

---

**What was asked.** Thirty-three places in this application asked for a sentence by a spelling that some locales had
translated and others had not, so every reader whose locale was missing that spelling was shown the humanised English key
instead of their own language. For each one a **sibling spelling existed that more translators wrote** — moving the call
there would give those readers their own language — **but the sibling's English was not byte for byte the English on the
screen.** A full stop appeared or vanished, or a capital changed inside a label.

**Why it was your decision and not a session's.** The English a reader sees is wording, and wording belongs to whoever owns
it. Nothing below was a bug: each row was a working label that read correctly in English, and was shown as English to
between three and seven of the seven locales. A session correcting one of them on its own judgement would have been editing
your copy. So none did, for fifteen passes.

**How large the family was.** The census opened at **311 keys over 109 call sites in 83 files**, measured 2026-12-13.
Thirteen passes of round 21 and two of round 22 corrected everything that cost an English reader nothing: **278 keys were
closed, every one proved by a test that puts the old spelling back and watches the guard refuse it by name.** What is below
was the whole remainder: **33 keys, 55 call sites, 47 files.** With the answer carried out there is no open work in this
family, and the guard asserts an empty census rather than a ceiling.

**The three ways to answer, and the one taken.** (1) *"Move them all"* — the 33 calls are repointed, one to four locales per
row gain their own language, and the English changes exactly as the table says. (2) *"Move the ones where only a full stop
moves, keep the capitals"* — group A below, 12 rows. (3) *"Leave them"* — the table stays as the record of why. **The answer
was (1), for all 33.** The same test that proved each correction also proved it in reverse, one row at a time.

**Reading the columns.** *reads its own language, now -> then* counts how many of the seven locales (`en`, `es`, `ae`, `bd`,
`in`, `ks`, `sa`) hold a real translation rather than English text; a locale counts when its text for the key carries a
character outside ASCII. `en` and `es` never count, because every `es` text this tree ships is English. *pinned by a test*
records the state when the question was put — fifteen rows were then pinned by name — and is left as it was read. **All 33
are pinned by name now**, which is what makes this table a record rather than a snapshot.

#### A trailing full stop or exclamation mark is gained or lost -- 12 rows

The sibling's English is the same sentence with its final mark added or taken away. Nothing else moves.

| asked for as | translators wrote | English today | English if moved | call sites | reads its own language, now -> then | pinned by a test |
|---|---|---|---|---|---|---|
| `something_went_wrong!` | `something_went_wrong.` | Something went wrong! | Something went wrong. | 3 | 3/7 -> 4/7 | no |
| `Digital_Product_variations_are_required` | `Digital_Product_variations_are_required!` | Digital Product variations are required | Digital Product variations are required! | 2 | 0/7 -> 4/7 | no |
| `tax_rate_is_required!` | `tax_rate_is_required` | Tax rate is required! | Tax rate is required | 2 | 0/7 -> 3/7 | **yes** |
| `write_a_short_description_of_the_blog.` | `write_a_short_description_of_the_blog` | Write a short description of the blog. | Write a short description of the blog | 2 | 1/7 -> 5/7 | no |
| `This_action_will_permanently_remove_all_items_from_your_current_cart.` | `This_action_will_permanently_remove_all_items_from_your_current_cart` | This action will permanently remove all items from your current cart. | This action will permanently remove all items from your current cart | 1 | 1/7 -> 5/7 | no |
| `configure_minimum_order_amount_free_delivery_threshold_and_product_reorder_level_to_optimize_order_flow_and_stock_management.` | `configure_minimum_order_amount_free_delivery_threshold_and_product_reorder_level_to_optimize_order_flow_and_stock_management` | Configure minimum order amount free delivery threshold and product reorder level to optimize order flow and stock management. | Configure minimum order amount free delivery threshold and product reorder level to optimize order flow and stock management | 1 | 1/7 -> 5/7 | no |
| `discount_can_not_be_more_or_equal_to_the_price` | `Discount_can_not_be_more_or_equal_to_the_price!` | Discount can not be more or equal to the price | Discount can not be more or equal to the price! | 1 | 0/7 -> 4/7 | **yes** |
| `if_the_app_is_not_installed_users_will_be_redirected_to_the_respective_app_store.` | `if_the_app_is_not_installed_users_will_be_redirected_to_the_respective_app_store` | If the app is not installed users will be redirected to the respective app store. | If the app is not installed users will be redirected to the respective app store | 1 | 0/7 -> 4/7 | **yes** |
| `on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios.` | `on_this_page_you_can_configure_app_deep_links_and_store_redirect_settings_for_android_and_ios` | On this page you can configure app deep links and store redirect settings for android and ios. | On this page you can configure app deep links and store redirect settings for android and ios | 1 | 0/7 -> 4/7 | **yes** |
| `please_provide_correct_app_identifiers_and_store_links_for_proper_redirection.` | `please_provide_correct_app_identifiers_and_store_links_for_proper_redirection` | Please provide correct app identifiers and store links for proper redirection. | Please provide correct app identifiers and store links for proper redirection | 1 | 0/7 -> 4/7 | **yes** |
| `this_setup_ensures_smooth_app_opening_experience_through_links_on_both_platforms.` | `this_setup_ensures_smooth_app_opening_experience_through_links_on_both_platforms` | This setup ensures smooth app opening experience through links on both platforms. | This setup ensures smooth app opening experience through links on both platforms | 1 | 0/7 -> 4/7 | **yes** |
| `to_save_the_changes` | `to_save_the_changes.` | To save the changes | To save the changes. | 1 | 0/7 -> 4/7 | no |

#### A capital changes inside the label -- 19 rows

The sibling's English is the same words in different case. One of them, `write_something`, also gains an ellipsis.
`UPCOMING` moved to `Upcoming` with the others and on to `upcoming` on 2026-12-28: the English read is the same, and that spelling has a text in all seven languages.

| asked for as | translators wrote | English today | English if moved | call sites | reads its own language, now -> then | pinned by a test |
|---|---|---|---|---|---|---|
| `invoice_date` | `Invoice_Date` | Invoice date | Invoice Date | 5 | 2/7 -> 3/7 | no |
| `out_of_stock.` | `Out_Of_Stock` | Out of stock. | Out Of Stock | 4 | 1/7 -> 5/7 | no |
| `sub_title_is_required` | `Sub_Title_is_required` | Sub title is required | Sub Title is required | 4 | 0/7 -> 1/7 | no |
| `recently_viewed` | `Recently_Viewed` | Recently viewed | Recently Viewed | 3 | 0/7 -> 1/7 | no |
| `Method_For` | `method_for` | Method For | Method for | 2 | 0/7 -> 3/7 | **yes** |
| `UPCOMING` | `upcoming` | UPCOMING | Upcoming | 2 | 2/7 -> 7/7 | no |
| `order_&_shipping_info` | `order_&_Shipping_Info` | Order & shipping info | Order & Shipping Info | 2 | 1/7 -> 4/7 | no |
| `App_Builder` | `app_builder` | App Builder | App builder | 1 | 0/7 -> 2/7 | no |
| `Category_name` | `Category_Name` | Category name | Category Name | 1 | 4/7 -> 5/7 | no |
| `Commerce_Experience` | `commerce_experience` | Commerce Experience | Commerce experience | 1 | 0/7 -> 2/7 | no |
| `Customer_App` | `customer_app` | Customer App | Customer app | 1 | 0/7 -> 3/7 | **yes** |
| `Error_Logs` | `error_logs` | Error Logs | Error logs | 1 | 0/7 -> 4/7 | **yes** |
| `Minimum_Order_Amount` | `Minimum_order_amount` | Minimum Order Amount | Minimum order amount | 1 | 0/7 -> 4/7 | no |
| `Social_Media_Links` | `Social_media_links` | Social Media Links | Social media links | 1 | 0/7 -> 4/7 | **yes** |
| `go_to_Apple_configuration` | `Go_to_Apple_Configuration` | Go to Apple configuration | Go to Apple Configuration | 1 | 0/7 -> 4/7 | **yes** |
| `open_theme_builder` | `Open_Theme_Builder` | Open theme builder | Open Theme Builder | 1 | 0/7 -> 3/7 | **yes** |
| `platform_policies` | `Platform_Policies` | Platform policies | Platform Policies | 1 | 2/7 -> 3/7 | no |
| `product_Barcode` | `product_barcode` | Product Barcode | Product barcode | 1 | 0/7 -> 3/7 | **yes** |
| `write_something` | `Write_Something...` | Write something | Write Something... | 1 | 0/7 -> 4/7 | **yes** |

#### A trailing colon is lost -- 1 row

The only row where the punctuation that moves is not a sentence-ending mark.

| asked for as | translators wrote | English today | English if moved | call sites | reads its own language, now -> then | pinned by a test |
|---|---|---|---|---|---|---|
| `Basic_Setup:` | `Basic_Setup` | Basic Setup: | Basic Setup | 1 | 1/7 -> 5/7 | no |

#### A project rule names the spelling -- 1 row

`.claude/rules/status.md` pins this badge by the shouted word, so moving it contradicts a rule in the repository.

| asked for as | translators wrote | English today | English if moved | call sites | reads its own language, now -> then | pinned by a test |
|---|---|---|---|---|---|---|
| `LIVE` | `live` | LIVE | Live | 3 | 2/7 -> 5/7 | **yes** |

**Not part of this question, and not touched by the answer:** the Arabic wording itself (every locale's own text is as its
translators wrote it), the key names, and anything outside `translate()` call sites. Nothing here touches money, a gate,
production data or a release.

---

## 2b. ANSWERED — "Move them all" again: the storefront's 47 translation keys (2026-12-15)

**The owner answered, in this session, on 2026-12-15: "Move them all."** The same answer they gave section 2a, now about the
shop front. All 47 calls below were repointed to the spelling translators wrote, the English changed exactly as the table
says, and one to four locales a row are now shown their own language where they were shown manufactured English.

**How the question arose.** `resources/themes` is the whole customer-facing storefront, and it asks for **1,617 translation
keys of its own**. The spelling census read four directories — `app`, `resources/views`, `Modules`, `tests` — and never that
one, so none of its calls had ever been measured. Adding it on 2026-12-15 opened 92 keys. **Forty-five were corrected in the
same pass** because their English was byte-identical; **the 47 here changed the English a reader sees, so they were yours.**

**What the answer changed, and nothing wider:**

| | |
|---|---|
| Changed | The 47 `translate()` calls below, at **75 call sites in 37 files, every one under `resources/themes`** — so the storefront moved and the admin panel, the vendor panel and the apps did not |
| Also changed | One call outside that directory, by hand: `resources/views/admin-views/customer/customer-view.blade.php:387` hands `translate()` a ternary whose arms are both literals, which no census could read at the time. Its billing arm moved to `Billing_address` with the rest; its shipping arm moved by hand in the pass before. **Both arms are read by the census since 2026-12-15** (section 2c), so putting either back now fails by name |
| Not changed | No locale's own text. `resources/lang` is untouched by every commit of this round, so no Arabic, Bengali, Hindi or Kurdish wording moved — only which spelling the code asks for |
| Pinned | All 47 rows by name, in `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO` in `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php`. One test fails by name if a later pass puts one back, and two more check this table against that list in both directions and its stated size against its own rows, so the record below cannot drift from the code |

---

**What was asked.** Forty-seven places in the storefront asked for a sentence by a spelling translated into fewer locales —
often none — than a sibling spelling translators wrote. Every reader whose locale lacked the asked spelling was shown the
English `translate()` manufactures from the key itself. **For ten of the 47 that was every reader of every locale**: the key
resolved to nothing at all, anywhere.

**Why it was your decision and not a session's.** Exactly as in 2a: the English a reader sees is wording, and wording belongs
to whoever owns it. None of these was a bug. Each was a working English label. A session moving one on its own judgement
would have been editing your copy, so none did.

**What was measured before the move, not after.** No key proposed two destinations — five of the 47 were reported by more
than one census clause, four of them by all three, and every clause named the same sibling. **No reader loses their own
language.** The only row whose locale count falls is `Starts At` → `starts_at`, 5/7 held to 4/7, and reading the files says
why: `bd` holds that key with the **English** string 'Starts At', so its reader goes from 'Starts At' to 'Starts at' — one
capital, not their language — while `sa` and `ae` go from that same English to actual Arabic.

**The size.** **47 keys, 75 call sites, 37 files.** With the answer carried out the storefront has no open row in this
family, and all three census clauses assert an empty list again.

**The three ways it could have been answered, and the one taken.** (1) *"Move them all"* — taken. (2) *"Move only the ten the
code resolves to nothing"*, the rows reading **0/7** below, where no reader could be worse off. (3) *"Leave them"*.

**Reading the columns.** *English today* is what a reader of a locale without the asked spelling was shown; *English after*
is what they are shown now. *own language, now → then* counts how many of the seven locales (`en`, `es`, `ae`, `bd`, `in`,
`ks`, `sa`) hold a real translation rather than English text, before and after; a locale counts when its text carries a
character outside ASCII, so `en` and `es` never count.

| Asked for as | Moved to | English today | English after | Sites | own language, now -> then |
|---|---|---|---|---|---|
| `APPLY` | `Apply` | APPLY | Apply | 1 | 2/7 -> 5/7 |
| `All Brands` | `all_brands` | All Brands | All brands | 1 | 1/7 -> 3/7 |
| `Amount Pay By Admin` | `Amount_pay_by_Admin` | Amount Pay By Admin | Amount pay by Admin | 1 | 1/7 -> 3/7 |
| `Auction Product Update` | `Auction_Product_update` | Auction Product Update | Auction Product update | 2 | 0/7 -> 1/7 |
| `Billing Address` | `Billing_address` | Billing Address | Billing address | 2 | 4/7 -> 5/7 |
| `Custom Date` | `Custom_date` | Custom Date | Custom date | 1 | 3/7 -> 5/7 |
| `Custom_Date` | `Custom_date` | Custom Date | Custom date | 1 | 3/7 -> 5/7 |
| `Edit Details` | `edit_details` | Edit Details | Edit details | 2 | 1/7 -> 5/7 |
| `Frequently Asked Questions` | `frequently_asked_questions` | Frequently Asked Questions | Frequently asked questions | 1 | 0/7 -> 5/7 |
| `Item condition` | `Item_Condition` | Item condition | Item Condition | 7 | 1/7 -> 3/7 |
| `JPG, JPEG, PNG Image size : Max 2 MB` | `JPG,_JPEG,_PNG_image_size_:_max_2_MB` | JPG, JPEG, PNG Image size : Max 2 MB | JPG, JPEG, PNG image size : max 2 MB | 6 | 1/7 -> 4/7 |
| `Log In` | `Log_in.` | Log In | Log in. | 1 | 1/7 -> 4/7 |
| `Loyalty Point` | `Loyalty_point` | Loyalty Point | Loyalty point | 1 | 1/7 -> 4/7 |
| `Paid by Wallet` | `Paid_By_Wallet` | Paid by Wallet | Paid By Wallet | 2 | 1/7 -> 3/7 |
| `Paid by Wallet ` | `Paid_By_Wallet` | Paid by Wallet  | Paid By Wallet | 1 | 0/7 -> 3/7 |
| `Pay Offline` | `Pay_offline` | Pay Offline | Pay offline | 2 | 3/7 -> 5/7 |
| `Pay Via Online` | `Pay_via_online` | Pay Via Online | Pay via online | 2 | 3/7 -> 5/7 |
| `Pay_Offline` | `Pay_offline` | Pay Offline | Pay offline | 1 | 3/7 -> 5/7 |
| `Pay_Via_Online` | `Pay_via_online` | Pay Via Online | Pay via online | 1 | 3/7 -> 5/7 |
| `Payment method` | `Payment_Method` | Payment method | Payment Method | 2 | 3/7 -> 5/7 |
| `Payment_method` | `Payment_Method` | Payment method | Payment Method | 1 | 3/7 -> 5/7 |
| `Phone number` | `phone_Number` | Phone number | Phone Number | 2 | 1/7 -> 5/7 |
| `Please select a payment method.` | `please_select_a_payment_method` | Please select a payment method. | Please select a payment method | 1 | 1/7 -> 3/7 |
| `Please_verify_through_the_user_app.` | `Please_verify_through_the_user_app` | Please verify through the user app. | Please verify through the user app | 1 | 0/7 -> 2/7 |
| `Product video` | `Product_Video` | Product video | Product Video | 3 | 1/7 -> 5/7 |
| `Returned by` | `Returned_By` | Returned by | Returned By | 1 | 0/7 -> 2/7 |
| `Sales Trend` | `sales_trend` | Sales Trend | Sales trend | 1 | 1/7 -> 3/7 |
| `Same As Shipping Address` | `same_as_shipping_address` | Same As Shipping Address | Same as shipping address | 1 | 1/7 -> 5/7 |
| `Same as Shipping Address` | `same_as_shipping_address` | Same as Shipping Address | Same as shipping address | 1 | 1/7 -> 5/7 |
| `Select category` | `Select_Category` | Select category | Select Category | 3 | 1/7 -> 5/7 |
| `Shopping cart` | `Shopping_Cart` | Shopping cart | Shopping Cart | 1 | 1/7 -> 4/7 |
| `Sign Up` | `Sign_up` | Sign Up | Sign up | 2 | 1/7 -> 4/7 |
| `Starts At` | `starts_at` | Starts At | Starts at | 2 | 1/7 -> 3/7 |
| `Sub total ` | `sub_total` | Sub total  | sub total | 1 | 0/7 -> 5/7 |
| `Tax Rate` | `tax_rate` | Tax Rate | Tax rate | 1 | 1/7 -> 5/7 |
| `Thank You For Your Purchase!` | `Thank_you_for_your_purchase!` | Thank You For Your Purchase! | Thank you for your purchase! | 1 | 1/7 -> 4/7 |
| `Thank You for Your Purchase!` | `Thank_you_for_your_purchase!` | Thank You for Your Purchase! | Thank you for your purchase! | 2 | 3/7 -> 4/7 |
| `Transaction_Type` | `transaction_type` | Transaction Type | Transaction type | 1 | 2/7 -> 5/7 |
| `Variant :` | `variant` | Variant : | variant | 1 | 0/7 -> 5/7 |
| `Zip Code` | `ZIP_Code` | Zip Code | ZIP Code | 2 | 4/7 -> 5/7 |
| `confirm_Password.` | `confirm_Password` | Confirm Password. | Confirm Password | 1 | 0/7 -> 5/7 |
| `delivery_man_review` | `delivery_man_Review` | Delivery man review | Delivery man Review | 1 | 2/7 -> 3/7 |
| `invite_Your_Friends_&_Businesses` | `invite_your_friends_&_businesses` | Invite Your Friends & Businesses | Invite your friends & businesses | 1 | 0/7 -> 4/7 |
| `new_Password.` | `new_Password` | New Password. | New Password | 1 | 0/7 -> 5/7 |
| `tracking_ID` | `tracking_id` | Tracking ID | Tracking id | 1 | 2/7 -> 5/7 |
| `very_good` | `very_Good` | Very good | Very Good | 2 | 2/7 -> 5/7 |
| `why_sell_with_Us` | `Why_Sell_With_Us` | Why sell with Us | Why Sell With Us | 1 | 2/7 -> 5/7 |

**Three of the 47 move more than a capital.** `Sub total ` and `Variant :` were asked for in a spelling **no locale holds**,
so every reader of all seven was shown manufactured English; both destinations are held by all seven, five in their own
language. `Paid by Wallet ` is the same shape at 4/7. Those three are where the wording cost is plainest — 'Sub total ' to
'sub total', 'Variant :' to 'variant' — and each was tabulated with its English before and after before being answered.

**One lands with a full stop it did not have**: `Log In` → `Log_in.`, rendering 'Log in.' on a button. It is the spelling
translators wrote for six locales against three, and it was put to the owner with that English shown.

## 2c. ANSWERED — "Move them all", a third time: five translation keys the census could not see until it learnt to read a conditional (2026-12-15)

**The owner answered "Move them all" on 2026-12-15**, the same answer given to 2a's 33 rows and to 2b's 47, and chosen over the
other two the section offered: moving only the three that gain a reader their own language, or leaving all five. All five calls
now ask for the spelling in the second column. `resources/lang` was not touched.

**How the question arose.** Until 2026-12-15 the census read a `translate()` call's key only where the call handed over a plain
quoted literal. It therefore never saw a key written inside a conditional — `translate($sort == 'ASC' ? 'low_to_high' :
'high_to_low')` hands over two spellings, both written out in the source, and the census read neither. Teaching the two
collectors to read a conditional whose arms are all literals added **73 call sites and 52 distinct keys** to the census. Of the
six findings that produced, **one was free and was corrected in the same pass** (`Pending_Products` → `pending_Products`,
byte-identical English); **these five changed the English a reader sees, so they were the owner's.**

**What changed, and what did not:**

| | |
|---|---|
| Changed | The five `translate()` calls below, at **8 call sites in 4 files**: two file-export headings, the vendor product list twice, and the sentence seller API v3 answers a courier's payment decision with |
| Not changed | No locale's own text. `resources/lang` is untouched by every commit of this round |
| Deliberately not touched | The `high_to_low` and `low_to_high` at `resources/themes/default/auction/web-views/partials/_product-list-header.blade.php:88-89`, which are an `<option value>` and a `request('sort_by')` comparison and not translation keys at all. Moving those would break the sort parameter of the auction list |
| Pinned now | All five rows by name in `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO` in `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php`: one test fails if any of the five old spellings is asked for again AND if any destination stops being asked for, so a revert and a further move both fail by name; another checks this table against that list in both directions |

---

**Reading the columns.** The same as 2a and 2b. *English today* is what a reader of a locale without the asked spelling was
shown; *English after* is what they are shown now. *own language, now → then* counts how many of the seven locales hold a real
translation rather than English text; a locale counts when its text carries a character outside ASCII, so `en` and `es` never
count.

| Asked for as | Moved to | English today | English after | Sites | own language, now -> then |
|---|---|---|---|---|---|
| `high_to_low` | `High_to_Low` | High to low | High to Low | 2 | 0/7 -> 5/7 |
| `low_to_high` | `Low_to_High` | Low to high | Low to High | 2 | 0/7 -> 5/7 |
| `approved_products` | `approved_Products` | approved products | approved Products | 2 | 4/7 -> 5/7 |
| `Delivery_man_payment_has_been_approved_successfully!` | `Delivery_man_payment_has_been_approved_successfully` | Delivery man payment has been approved successfully! | Delivery man payment has been approved successfully | 1 | 0/7 -> 0/7 |
| `Delivery_man_payment_request_has_been_Denied_successfully!` | `Delivery_man_payment_request_has_been_Denied_successfully` | Delivery man payment request has been Denied successfully! | Delivery man payment request has been Denied successfully | 1 | 0/7 -> 0/7 |

**The size.** **5 keys, 8 call sites, 4 files.**

**The three rows that gained.** `high_to_low` was in **no language file in any locale**, so every reader of all seven was shown
'High to low' manufactured from the key, while `High_to_Low` is held by all seven and read in Arabic, Bengali, Hindi and
Kurdish. `low_to_high` was held by `en`, `ae` and `es` — all three in English — against a destination five locales read in
their own language. `approved_products` already reached four; the destination adds `ae`. All three cost one capital letter on
the last word.

**The two rows that gained nothing, said plainly, as they were when the question was put.** The two
`Delivery_man_payment_...!` spellings are one ternary in
`app/Http/Controllers/RestAPI/v3/seller/DeliverymanWithdrawController.php`, the sentence the seller app is answered with when a
courier's payment is approved or denied. Neither spelling is in any language file, so every reader is shown the humanised key;
the destination without the exclamation mark is held by `en` alone, in English, and by no locale in its own language.
**Moving them gained nobody their own language.** The only thing that changed is the exclamation mark. They were put to the
owner with their gain written down as nil and with the honest recommendation that they were the least worth moving of the
five, and the owner moved them with the other three.

**What a session may not do with this.** Put one of the five back on its own judgement — the test above fails by name if it
does, and the commit that reverts one has to say who decided it and take the row out of the list. And never add an asked
spelling to `resources/lang` to make it resolve: that would make the census silent without a translator having written
anything.
## 2d. OPEN — two sentences whose translated sibling says the same thing, found while closing round 24's last two batches (2026-12-18)

**The question, in one line: may the admin panel's emergency-contact success and the seller app's review-status success ask for
the spelling all seven locales already hold, at the cost of one English word each?**

The same shape as 2a, 2b and 2c and far smaller: **2 keys, 2 call sites, 2 files.** Neither was moved on this track's own
judgement, for the reason rows 13 to 15 were raised under — both moves change the English a reader sees, and the English is the
owner's.

| asked for | held | the sibling a translator wrote | held | what the reader sees today | what they would see | who gains their own language |
|---|---:|---|---:|---|---|---|
| `emergency_contact_updated_successfully` | 0/7 | `emergency_contact_update_successfully` | 7/7 | Emergency contact updated successfully | Emergency contact update successfully | `sa` `ae` `ks` in Arabic, `bd` in Bengali, `in` in Hindi |
| `review_status_updated_successfully.` | 0/7 | `review_status_updated.` | 7/7 | Review status updated successfully. | review status updated. | `bd` in Bengali, `in` in Hindi, `sa` `ks` in Arabic |

The call sites are `app/Http/Controllers/Admin/Deliveryman/EmergencyContactController.php:69` and
`app/Http/Controllers/Vendor/ReviewController.php:141`. Each sibling is already asked for by that screen's own twin —
`Vendor/DeliveryMan/EmergencyContactController.php:73` and `Admin/Product/ReviewController.php:218` — so answering yes also
settles a pair that says two things for one event, and answering no leaves the pair as it is.

**What each answer costs, measured rather than described.** Row 1 costs an English reader the past tense: `en` and `es` hold
"Emergency contact update successfully" for the sibling, so the sentence an English operator reads loses its *-d*. Row 2 costs
more: `ae`, `en` and `es` hold "review status updated." for the sibling, so an English reader loses the word *successfully* and
the opening capital. Those are the two costs; nothing else in either sentence changes.

**Why the keys resolve in no locale at all, and why that is not a bug to fix here.** `translate()` looks a key up with
`array_key_exists` in the active locale's `messages.php` and `new-messages.php` only, and a key it does not find it WRITES into
`new-messages.php` with `ucfirst(str_replace('_', ' ', removeSpecialCharacters($key)))` as the text. So on any installation where
these two actions have been performed, the locale's own file now holds that ENGLISH sentence under the key — which is how an
Arabic reader comes to have English filed under an Arabic key. Re-measured on this tree on 2026-12-18: **1,197 distinct keys the
application asks for are held by no locale in any spelling**, over `app`, `resources/views`, `resources/themes`, `Modules` and
`tests`, by a reader narrower than the census's own (single-quoted literals, spaces normalised to underscores as `translate()`
normalises them). That agrees to within one key with the 1,198 this programme recorded in round 19, so the family has not grown.
**Those 1,195 others need WORDING, which is the native reader's MISSING criterion and not a question**: a session may not give a
key text to make a census resolve, and none has.

**The three sentences that are NOT in the table above**, measured the same day and left out on purpose, because no held sibling
says what they say: `emergency_contact_deleted_successfully` (0/7, asked for by both panels' `delete`; the nearest held key is
`deleted_successfully` 7/7, which drops "emergency contact" from the sentence), `emergency_contact_delete_failed` (0/7) and
`contact_status_change_failed` (0/7, in an arm only a cancelling model event reaches). `reply_text_is_required` (0/7, both review
panels) is left out for the same reason: `this_field_is_required` is 7/7 but drops the field's name, `write_something` is 3/7 and
all three of those hold the English, and `field_is_required` is 4/7 and holds no English at all. All four are among the 1,195.

**What a session may not do with this.** Move either row before it is answered, and never add either key to `resources/lang` to
make the census resolve it. `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest` fails by name if the call
sites stop asking for the spelling this table says they ask for, or if a locale is given text for one of the two keys.

## 3. Security gates, and what may not be opened without you

| Where | The question |
|---|---|
| `l:331`, L-15 | **GCC-20's write levels.** Only level 1 can be granted; a grant row carrying a higher level buys nothing because no route reads the level as a permission. Opening any of it in code would weaken a security gate this round may not weaken. The independent parts — the audit chain, the step-up, the market scope, the console grant path — are built and proven **Answered on 2026-12-20, «المستوى 2 فقط», and again on 2026-12-24 (decision 8): levels 1 and 2 are authorised and built; level 3 stays shut, and `l:331`, which asks for it, is settled as not to be done now** |
| `GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE` | **The console state gate ships OFF and stays OFF.** `--as` typed by a terminal operator sets an administrative identity for execution; it does not prove the identity of the person holding the shell. The examination is `CONSOLE_IDENTITY_AND_THE_AS_FLAG.md`; the switch was not enabled and is not to be read as operational authentication |
| `config/database.php` `strict => false` | **New, 2026-12-04.** Both reasons it had to stay are now gone — all 33 `'%D'` groupings are repaired with figures measured, and both `SET sql_mode` statements are deleted. What is NOT established is that the whole application is strict-conformant: the strict CI jobs run named directories, not every suite. So the evidence this decision needs is a **full strict-mode run of every suite**, which does not exist yet. `ReportsAStrictServerStillRefusesTest` asserts the setting so it cannot change silently instead |
| Item 17 | Whether the branding-row repair on the two payment starts merges — a production read on a money path. The draft pull request is the gate. **Eight more reads of the same shape are untouched** |
| Item 1 | The seller app version: no version was changed, because reverting is itself a version change needing the same evidence |
| `i:285`'s third coupon list, `CouponController::getSellerWiseCoupon` | **New, 2026-12-05, and it is a REVIEW GATE rather than a question — the defect is already fixed on the branch.** `GET /api/v1/coupons/{slug}/seller-wise-coupons` narrowed `customer_id` only for callers who were not signed in, so a signed-in customer asking a shop for its coupons was answered the code, title and discount of a coupon issued to a DIFFERENT customer. **It was the sole outlier of three:** `list()` and `applicable_list()` on the same controller both read `whereIn('customer_id', [$customer_id, '0'])`, and the fix is that same condition, so it restores the platform's own rule rather than introducing one. **Bounded, and the bound was measured rather than assumed: the code is not spendable by the wrong customer** — `OrderManager::getTotalCouponAmount()` refuses a coupon whose `customer_id` is neither 0 nor the caller's — so what leaked is the existence and worth of another customer's coupon, not money. **It changes a LIVE route with every flag off** (a signed-in customer is shown fewer coupons than before, which is the point), so it needs the same sign-off as any live Saudi-facing change; two mutations pin that it changes nothing at all for a caller who is not logged in. The draft pull request is the gate |
| A seller's `first_order` coupon stores NULL where the admin's stores 0 (`CouponService::getCouponData()` line 25, `RestAPI/v3/seller/CouponController.php` line 82) | **DECIDED 2026-12-21 under the delegation — (أ), every write path answers the column with 0. `DECISIONS.md`, "Owner-register decision §3.19". THE TEXT BELOW IS WHAT WAS FOUND IN 2026-12-05 AND IT HAD GONE STALE: four of the five write paths already wrote 0 by the time the delegation arrived, and what was actually left was the seller API's own `update()`, which wrote the column inside its two type branches only — so an edit CHANGING a coupon's type to `first_order` left the previous type's customer id on the row. That is now closed; the back-fill is written out in `DECISIONS.md` and deliberately NOT run, because it is a production data write.** Recorded as found: **New, 2026-12-05. A real defect, MEASURED, deliberately NOT fixed, and the question is which of two repairs you want.** `coupons.customer_id` is nullable and its migration comment says `0 = all customer`; NULL is neither 0 nor a customer, and the two code paths that read it disagree about which. All three customer lists use `whereIn('customer_id', [$customer_id, '0'])`, which never matches NULL, so they offer such a coupon to **nobody**. The checkout asks `$coupon['customer_id'] != 0 && ... != $user['id']`, and PHP's `null != 0` is **false**, so it treats the coupon as **everybody's** and deducts — placing an order with one is tested and the discount lands. Invisible to all, spendable by all. **It is reachable:** both seller write paths validate `customer_id` with `required_if:coupon_type,discount_on_purchase,free_delivery` and then write it unconditionally, so the one type they do not require it for — `first_order` — stores NULL; the admin's `getAddData()` writes 0 on that same branch, so admin-written coupons cannot be affected. **The v3 seller API is the path actually open** (it validates `coupon_type` as `required` with no `in:` rule, so any authenticated seller can send `first_order`); the vendor web form offers only the two types that do require a customer, so there NULL needs a POST made by hand. **No money is at risk and nothing leaks:** a first-order coupon is meant for everybody, so the checkout's reading matches the intent and the lists' does not. What is at stake is discoverability, plus the next reader of this column meeting two answers. **Two repairs are open and they are not equivalent.** (a) Make the seller paths write 0 for `first_order`, matching the admin path — the coupon becomes visible to every customer, which is what the seller presumably meant, but it CHANGES WHAT ALREADY-WRITTEN seller coupons do once any backfill runs, and a backfill is a production DB write that is forbidden without you. (b) Leave the write side and make the three lists read NULL as everybody — same visible outcome, no write change, but it writes the looser reading into three more places and keeps two meanings for one column. I have done NEITHER. Both readings are now pinned by tests that fail if either moves, so whichever you choose cannot change the other half unnoticed. **Needed from you: (a) or (b), and whether a backfill of existing NULL rows is ever on the table.** |
| `orders.verification_code` reaches the seller app in plain text (`RestAPI/v3/seller/OrderController::list()`, and `order-detail`) | **New, 2026-12-05. Found by widening the seller v3 contract, NOT changed, and the question is whether it is intended.** `OrderManager::handleOrderData()` writes `random_int(100000, 999999)` to this column on every order, and `ChannelOrderMaterializer` line 150 and `POSController` line 478 do the same. What the code is FOR is settled by the one place that compares it: `RestAPI/v2/delivery_man/DeliveryManController` line 776 asks `$order->verification_code == $request['verification_code']`, so it is a **handover proof the customer holds and the courier must be told by them**; `resend_verification_code()` regenerates it and notifies. **The seller answer sends it because the answer is the bare model** -- `$orders->items()`, no API resource, no `select()` in `OrderRepository::getListWhereIn()`, and `Order` declares no `$hidden` -- so every authenticated seller and every seller staff member with order access can read the code of every one of their orders without the customer. Where the seller is also the one delivering, or can tell their own rider, the proof proves nothing. **Bounded:** it is the seller's OWN orders only (the market and seller scope are tested), it is not money, and no code reaches a log or a recorded file -- the shape files hold key paths and leaf types and never a value. **Nothing was changed.** Hiding the column or dropping it from this answer is a change to a live Saudi-facing route on the fulfilment path, and the courier app may read the same model elsewhere, so it needs your sign-off and a check of every reader first. The contract now carries the key, so if it ever stops being sent that is red rather than silent. **PRECEDENT FOUND 2026-12-05, same day, by widening the nested customer of this same answer: neither repair would be a new kind of change to this route.** This answer ALREADY withholds eleven columns of the embedded customer -- `wallet_balance`, `loyalty_point` and `referral_code` through `HidesCustomerBalances`, which strips `User::BALANCE_ATTRIBUTES` from a customer embedded in somebody else's payload, and `password`, `remember_token`, `temporary_token`, `cm_firebase_token`, `cm_firebase_token_web`, `payment_card_last_four`, `payment_card_brand` and `payment_card_fawry_token` through `User::$hidden`, whose own comment names THIS answer as the reason it does. So somebody has already drawn this line on this route twice, by both of the mechanisms named above, and the recorded shapes now hold it shut: if either stopped being applied, four shapes would gain the keys and the suite would be red in the commit that did it. **Needed from you: is the seller meant to see the customer's handover code? If not, whether `$hidden` on the model or an API resource on this one answer is the repair you want** |
| Both Flutter repositories' `dart format` gate | **New, 2026-12-04, and it is a gate that cannot bite.** The step checks only the Dart files a change touches and passes anything unformatted at the BASE as *inherited*, so it can fail a NEW file and never an existing one. Measured on the seller app, file by file: **370 of the first 400 tracked `.dart` files are unformatted**, and **359 of 400** even with `formatter: page_width: 140` — the code is not `dart format`'d at all, so a page width would not rescue it. Making the gate mean something is a **359-file reformat across runtime code**, which is a decision about a large diff on code this round is not otherwise touching, not a defect to repair. Nothing was reformatted and no formatter setting was added. Measured in `audits/2026-12-04-flutter-suites-first-run/README.md` |
| A three-decimal currency loses its third decimal on the coupon forms whenever `decimal_point_settings` is 2 (`usdToDefaultCurrencyForEditing()`, `app/Utils/currency.php:145`) | **DECIDED 2026-12-21 under the delegation — (ب), REFUSE THE MISMATCH: a market whose currency uses more decimals than the platform SHOWS is not ready to sell, and the readiness report names the number to raise. `DECISIONS.md`, "Owner-register decision §3.18". **The gate SHIPS OFF: it was written on and the measurement withdrew it — 6,216 tests green with it off, 591 failures and 12 errors with it on, because the test suite switches storefront currency on for three-decimal markets at two decimals.** (أ) refused — it makes the currencies table the master of money and that table has no decimals column; (ج) refused — a trap for the operator rather than an answer. The vendor form's hard `step=".01"`, which this row names, now follows the decimals the field is filled with; the THIRTY other view files carrying the same hard step are the same family and are NOT closed.** Recorded as found: **New, 2026-12-07. A real money loss, MEASURED on both engines, deliberately NOT repaired, and the question is which repair.** The edit field is floored to the PLATFORM's decimals setting, not to the currency's own, and a field is not a read-out: it posts back what it shows. So on a dinar market with the setting at 2 -- which is what the platform falls back to when the setting is absent -- a seller who opens a coupon of 50.505 and presses Save writes 50.5, and five fils of the minimum purchase are gone from the row. `StorefrontCouponFormMoneyTest::test_a_three_decimal_coupon_keeps_its_third_decimal_whatever_the_operator_typed` (since F-045, 2026-12-26; until then it was named for the loss it measured) pins the shown figures, the stored figures after the save, and the vendor form's hard-coded `step=".01"`, which stops the seller typing the decimal back in even having noticed; rounding the helper instead of flooring it turns the case red, so it reads the helper and not a coincidence. THREE REPAIRS, each with a cost: (a) show and store to the CURRENCY's decimals, which is right and makes the platform setting no longer the authority on money -- it would also start accepting a third decimal on a riyal market if the currency table says 3; (b) refuse the mismatch, so a market whose currency has more decimals than the setting cannot be opened until the setting is raised, which is a configuration gate rather than arithmetic; (c) leave it, and record that a three-decimal market must run with the setting at 3, which is what the Saudi platform does today and what every passing case above assumes. Nothing is changed under this delegation because all three change what a seller's money field means. Saudi is unaffected either way: the riyal has two decimals and the setting is 2. |
| `ChannelRateLimiter`, failing open | **New, 2026-12-04.** A cache that cannot count lets every channel call through: measured, `CACHE_DRIVER=null` admitted 10 of 10 calls against a limit of 1 per hour. Failing open is deliberate -- a cache outage must not stop every channel sync on the host -- and it is now logged per uncounted call instead of silent. **Whether it should fail open at all is yours:** the trade is an Amazon SP-API account's standing, where a repeated quota violation is not a small thing, against a sync outage while the cache is down. No code can pick that. `docs/gcc/audits/2026-12-04-the-channel-rate-limiter-did-not-hold/` |
| `g:341` — `App\Models\Setting` casts `live_values` to `array`, not `encrypted:array` | **New, 2026-12-18, and it is the only reason G-16's credential criterion stays MISSING.** Masking is built and pinned value for value on both screens and both save paths; what is left is ENCRYPTED AT REST. Changing that cast rewrites every stored live credential, which is a migration over production secrets and therefore yours — and it is where DR-1 and DR-2 sit **Decided under the delegation on 2026-12-22, and not by the owner: encrypted value by value and not by that cast (DECISIONS.md, `g:341`)** |

---

## 4. Acts, not decisions — nobody here may perform these

| What | Why it is not ours | Rows |
|---|---|---|
| An authorised structure-only copy of the Saudi schema (P0-C) | The charter forbids touching live data | `m:491` `m:860` `m:882` `m:997`, `m:881`'s run |
| A staging environment | There is no staging server | `m:332` `m:335` |
| Branch protection and a required review | **Not to be done now, by the owner's decision 11 of 2026-12-24.** It was a repository-admin action, approved on 2026-12-19 (decision 40). `BRANCH_PROTECTION.md` has the order that does not lock `main` and a body for each repository; `php docs/gcc/tools/compare_branch_protection.php` says what is in force and what would lock (read 2026-12-22: 0 rules on all three, and no branch is protected by a rule of the older kind either). **The review needs a second person**: one account is the only author and the only code owner, and GitHub does not take an author's own approval. **The ids were stale and are corrected, 2026-12-18:** `m:308` is a MET criterion about a review register, `m:311` is about Arabic strings and `m:374` is a prose bullet | `m:310` `m:313` `m:376` |
| The restricted security annex, and an outcome per P0 | The annex is at no path on any ref of the three repositories. Of the 27 P0 ids the closure map covers, 16 cannot be described without it (DR-8 of `DEFERRED_RISKS.md`); the triage's own status column reads OPEN in all 222 rows, because closing one there needs a signature. A [reading sheet](reviews/restricted-annexes-reading-sheet.md) with every id is ready for the person you name (2026-12-23) | `m:453` `m:452` `m:453` |
| A native Arabic reader's approval | Asked for in the pull-request bodies; no answer on record | `i:412` `k:298` `k:299` |
| CI on the app repositories' heads | `flutter test` there rewrites `pubspec.lock` in a tree this track does not own; the customer app has 1 head of 35 with no run, the seller app 7 of 29 (read 2026-12-22: [`CI_PER_HEAD_CUSTOMER_APP.md`](CI_PER_HEAD_CUSTOMER_APP.md), [`CI_PER_HEAD_SELLER_APP.md`](CI_PER_HEAD_SELLER_APP.md)). The three rows that ask for a device are walked on an emulated phone in CI since 2026-12-24 (DECISIONS.md) and wait for nobody | `k:318` `k:391` `m:1412` |
| The ALTER measured on **MariaDB 11.4.2** | It was measured on MySQL 8.0.46; the engine not measured is the one the pilot will run on | `m:996` |
| The provider city codes for the five other markets | They come from the provider that will serve each market — a commercial step | `m:686` |
| An operation noon does not publish | noon has no operation that enumerates an account's listings. Settled under the delegation, 2026-12-23 (DECISIONS.md): the listings of the codes somebody names are read | `h:365` |
| A second verifier pass a container restart lost | **DECIDED 2026-12-22 under the delegation — nothing is written off, and both passes are run to the end. This row said that neither could be run again, and that was not so.** GitHub still answers for all 26 heads of that batch, the ones that have moved included, and the CI re-read is [`CI_OF_THE_BATCH_OF_2026-11-17.md`](CI_OF_THE_BATCH_OF_2026-11-17.md). The completeness pass is one reading, at one commit, of every row that was not MET there, by readers who did not write them; its answers are `docs/gcc/tools/data/completeness-pass.json`, one for each of 160 rows. `DECISIONS.md`, "Owner-register decision m:1303". **The id was stale and is corrected, 2026-12-18:** `m:1298` is a prose bullet | `m:1303` |
| Read access to `pharmacyksa98`, where the legacy pull requests live (Q-30) | Nine of the nineteen UNKNOWN rows of the preserve/extend matrix are this one grant: five `Dependent-On-PR` rows and the PR-state item. **`m:427` waited on it until 2026-12-22 and does not now:** that row asks that each feature carry a class, `Unknown / Requires Verification` is one of the six, and the rows this grant would settle carry it by name. The grant would still turn them into one of the other five | none waits on it |
| Whether the audit branch's documents reach `main` at all | **Nothing is left to answer (corrected 2026-12-22).** They did, on 2026-11-23, by `fd4aaeb9`; the branch holds no commit that `main` has not got. What is left is work and no decision: the branch stands where it was merged, so its own README and CLAUDE.md are the old ones. **It was moved forward to the tip of `main` on 2026-12-24, without force, on the owner's word (decision 15).** What `m:1389` still names is the older wording of the three `CLAUDE.md` files, which a session does not change by itself | `m:1389` |
| The ORDER in which the security set and the GCC chain are merged | **Nothing is left to answer (corrected 2026-12-22).** Both sets have been in `main` since `ebe35e87`, 2026-11-23. The order they were tested in is the table "Merges in order" of `audits/2026-11-18-all-in-one-integration/README.md`, run 293 on `8598331b`; the waves of `MERGE_ORDER.md` section 3 were a plan no run tested. Any new merge into `main` is still yours | `m:1172` |
| Which branch the charter and the D-01B authorization cover | Settled under the delegation of 2026-12-20, with nothing for the owner to name: a branch chosen after the fact would be evidence made to fit. Each is placed by what its own text names. D-01B names its output directory (written at 10:55 UTC on 2026-11-12, first report at 11:35), and the charter names a kind of work, runtime code (13:40, first commit at 13:49). Both came first. What keeps the criterion open is in [`WHAT-EACH-MERGE-RESTS-ON.md`](WHAT-EACH-MERGE-RESTS-ON.md): merges for which no approval was written before them | `m:1387` |
| The hotfix tip's whole suite on MySQL 8 and MariaDB 11.4.2 | **Nothing is left to answer (corrected 2026-12-24).** The job `hotfix-tip-whole-suite` ran on the tip `fafa1a2e` and is green on both engines (run 51506228194, jobs 159239482400 and 159239481826) | `m:287` |

### Four production reads, each one `select`, none of them attempted

| The read | What it would tell you |
|---|---|
| `wallet_transactions` rows of the broken shape — `transaction_type = 'order_place'` behind no order, and whether any carries a non-zero debit | whether anything from the (now fixed) wallet-debit window needs reconciling |
| `select status, count(*) from myfatoorah_refunds group by status` | whether anybody is owed money the hub could not show |
| `select id, seller_is, count(*) from orders where seller_id = 1 group by seller_is` | whether the house's figures were ever actually disclosed to a vendor |
| the declared type of `vendor_ledger_entries.reference_id` | whether `PayoutService` is writing into a column of the type it assumes. **OPEN:** your condition 6 governs until the read is made |

---

## 5. What is already built and waiting on an answer

The cost of leaving a question open is not stalled development. In every case below the work is done and dormant,
and the default is today's behaviour:

`WhatAPointIsWorth` · `WhatACourierIsPaidIn` + `hold_currency_unconvertible` (a shipment whose stamp is not the
currency its figures were converted into is HELD rather than sent, because a right label over a wrong figure is
worse) · `WhenACancellationRefundsTheWallet` · `WhenARefundWouldTakePointsBelowZero` · the market accounts, backfill,
shadow writer, read switch and per-market money and loyalty settings of GCC-15 (five of its six slices) ·
`gcc.staff.money_actions.scoped` · `gcc.staff.credentials.masked` · `gcc.staff.credentials.encrypted` · `gcc.staff.gateway_settings.scoped` ·
`gcc.identity.guest_id.unguessable` · `gcc.identity.guest_id.must_be_issued` · `gcc.identity.guest_id.proof` (`not_asked`) · `gcc.account_deletion.refuse_while_balance_remains` ·
`gcc.coupons.percentage_of_the_eligible_total` · the audit chain, step-up, market scope and console grant path of
GCC-20 · the BNPL capability register, listing both providers and confirming neither ·
`gcc.seller.customers_served_only`, which is the whole of what `a:780` waits on: a seller's customer lookups answer only the
customers that shop has served or added, built and dormant, so the answer here is the switch and not a rewrite.

Beside each sits a characterisation test of what the platform does **today**, so an answer can be applied to a
measured starting point rather than to a guess.

---

## 6. What stays forbidden whatever is answered here

Restated so the register itself carries the boundary, from the charter and the owner's standing direction: merging
into `main`; production deployment or release; production database access, export, backup or migration; changing
real balances; activating a market; enabling a reserved feature switch; approving a new financial source; executing
a real financial transfer; changing legal or tax policy; bypassing a security test to reach green; treating G0 as
closed without its evidence and approval; a seller app version change without verified release evidence; force-push
or history rewrite.

An answer in this register is an answer to its question **only** — never an approval to merge, release or activate.

---

## Where each full record lives

| Document | Holds |
|---|---|
| `OPEN-FINANCIAL-DECISIONS.md` | financial decisions 1–8, each with options and what is prepared |
| `OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md`, `OPEN-E01-DECISION-BRIEF.md` | E-01, its three costed options and the six rows it blocks |
| `tracker/owner-decisions.md` | the chronological record: every item as it was raised, with the measurement and the recommendation, and what left the list |
| `audits/2026-12-04-missing-triage/README.md` | all 95 MISSING criteria filed by what has to happen first |
| `audits/2026-12-04-coded-triage/README.md` | all 134 CODED criteria and the clause each one leaves unproven |
| `CONSOLE_IDENTITY_AND_THE_AS_FLAG.md` | the console state gate's examination |
| `DEFERRED_RISKS.md` | the open risks nobody has repaired, by who decided them: the owner himself, his delegation, or nobody |
| `GO_NO_GO_TODAY.md`, `AUTONOMOUS_DEVELOPMENT_CHARTER.md` | the launch gates, and the boundary of section 6 |
| `WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md` | a resolved money defect, kept as the record of how it was measured |
