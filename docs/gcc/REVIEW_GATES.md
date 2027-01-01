# LAVKOO GCC: review gates

As of 2026-12-24. The register of the reviews that a change needs before it merges or ships, who reads it, what they read first, and where the outcome is written. It answers master tracker requirement M1-13. **No review in this register has been requested or done.** The work of all six is on `main` all the same: it was merged with the gate open, and [the last section](#what-went-into-main-and-which-gate-was-open) names every step of `main`'s own line and every pull request that went in inside one. An empty "Outcome" is not a pass; a gate is open until a person has written an outcome here and in the pull request. Nothing in this document merges, approves or deploys anything.

## The rule

A pull request that changes seller money access, privileged administrator authentication, or the Arabic text that people read does not merge and does not ship before the named reviewer has read it and the outcome is written (1) in the pull request's conversation by the reviewer, and (2) in the outcome table of the review's pack, with a date. A review of one head says nothing about the next: when the head moves after a review, the row says which head was read. The reviewer is a person; Claude sessions and CI do not fill an outcome.

What NAMES a gate is `scripts/ci/review-gates-touched.php`, which the CI job `The review gates this change touches are named` runs on every pull request. It reads the paths the change touches, names the reviews that have to read them, and looks in their packs for an outcome about exactly that head; the paths of each review are listed in the script, each with its reason, and `tests/Fixtures/files-of-the-review-packs.json` holds the code of the pull requests each pack is about against them. **It reports and refuses nothing while the "Named reviewer" column below says that nobody is named**, and says so in its output. From the day the owner names a person for a review, a pull request that touches it is red until that person has approved its head, without a change to the script.

What stops a merge mechanically is not this document. It is the rule for `main` in `docs/gcc/BRANCH_PROTECTION.md` (one approving review, code owners, approval of the last push, no force push), which a person applies. **The owner decided on 2026-12-24 that it is not applied for now** (his decision 11, [DECISIONS.md](DECISIONS.md)), so nothing stops a merge mechanically: `main` is unprotected, this register is the only record of what was read, and the risk stays open (DR-4 in [DEFERRED_RISKS.md](DEFERRED_RISKS.md)). The `CODEOWNERS` of the rule landed with [PR 91](https://github.com/fullstackfull/lavkoo/pull/91) and is in the tree; the file does nothing until the rule is on.

## The register

| # | Review | Why | Pull requests | Read first | Reviewer role | Named reviewer | Requested | Outcome |
|---|---|---|---|---|---|---|---|---|
| [R1](reviews/R1-finance-seller-money-access.md) | Finance: seller money access | The seller API order tests and the shared product rule touch what a seller may see and change of an order's money. | [lavkoo 52](https://github.com/fullstackfull/lavkoo/pull/52) (130 files), [100](https://github.com/fullstackfull/lavkoo/pull/100) (a customer embedded in a payload carries no balances) | The pull request body; the seller order controllers it covers (`app/Http/Controllers/RestAPI/v2/seller/OrderController.php`, `v3/seller/OrderController.php`); the owner's comment in section 7 of the owner guide | finance owner | nobody named | not requested | none recorded |
| [R2](reviews/R2-security-gcc20-server.md) | Security: GCC-20 Super Admin (server) | A privileged administrator interface with its own authentication, audit trail and country scopes. | [lavkoo 71](https://github.com/fullstackfull/lavkoo/pull/71), [79](https://github.com/fullstackfull/lavkoo/pull/79), [80](https://github.com/fullstackfull/lavkoo/pull/80), [84](https://github.com/fullstackfull/lavkoo/pull/84) | `GCC-20-PLATFORM-ADMIN-API.md` (the rule, the seam, the owner decisions), then the controllers and middleware of the four pull requests | security reviewer | nobody named | not requested | none recorded |
| [R3](reviews/R3-security-gcc20-seller-app.md) | Security: GCC-20 Super Admin (seller app) | The app side of the same interface: the shell, the second factor, capabilities and sessions. | [lavkooappseller 4](https://github.com/fullstackfull/lavkooappseller/pull/4), [6](https://github.com/fullstackfull/lavkooappseller/pull/6) | The pull request bodies; the files they add under `lib/features/platform_admin` | security reviewer | nobody named | not requested | none recorded |
| [R4](reviews/R4-security-hotfix.md) | Security: hotfix stages 1 and 4 | The staged hotfix is cut from the server baseline and deployed in stages; stage 1 removes the open maintenance routes and the one-time codes in the log, stage 4 ports the private-files fix. | [lavkoo 78](https://github.com/fullstackfull/lavkoo/pull/78), [81](https://github.com/fullstackfull/lavkoo/pull/81), [85](https://github.com/fullstackfull/lavkoo/pull/85), [86](https://github.com/fullstackfull/lavkoo/pull/86) | The release plan and the owner guide for the stage, then the stage's net diff against the server baseline, never the CI evidence branch | security reviewer | nobody named | not requested | none recorded |
| [R5](reviews/R5-native-arabic-reader.md) | Native Arabic reader | Arabic text the customer, seller and administrator read. A machine reading is not enough for a legal or money sentence. | The four parts of [ARABIC_TEXT_FOR_REVIEW.md](ARABIC_TEXT_FOR_REVIEW.md). **247 lines of thirteen pull requests that MERGED before this reading was done**, and **120 lines that rounds 15, 16 and 17 merged after that freeze and that were on no list at all until 2026-12-08** ([42](https://github.com/fullstackfull/lavkoo/pull/42), [45](https://github.com/fullstackfull/lavkoo/pull/45), [52](https://github.com/fullstackfull/lavkoo/pull/52), [63](https://github.com/fullstackfull/lavkoo/pull/63), [64](https://github.com/fullstackfull/lavkoo/pull/64), [72](https://github.com/fullstackfull/lavkoo/pull/72), [74](https://github.com/fullstackfull/lavkoo/pull/74), [78](https://github.com/fullstackfull/lavkoo/pull/78), [87](https://github.com/fullstackfull/lavkoo/pull/87), [90](https://github.com/fullstackfull/lavkoo/pull/90), [107](https://github.com/fullstackfull/lavkoo/pull/107), [111](https://github.com/fullstackfull/lavkoo/pull/111), [115](https://github.com/fullstackfull/lavkoo/pull/115)), frozen in its first part because a regenerated list of unmerged work cannot hold them; the lines of the pull requests still open, in its second; and the apps' 20 lines in its third ([lavkooapp 7](https://github.com/fullstackfull/lavkooapp/pull/7), [lavkooappseller 6](https://github.com/fullstackfull/lavkooappseller/pull/6)), merged on 2026-12-06 and frozen for the same reason | The generated list (key, file and text of every added line, one table for each pull request of the server, and one table per app of what its branches add to `assets/language`) | native Arabic reader | nobody named | not requested | none recorded |
| [R6](reviews/R6-legal-finance-gcc-money.md) | Legal and finance: the GCC money and the selling companies | The tax rate, the model and the registration of each country, the selling company of each storefront, the invoice number, refunds in the original currency, the contract and the terms. They are decisions of the owner and rules of a country, not code. | [lavkoo 87](https://github.com/fullstackfull/lavkoo/pull/87) (the money of a storefront), [90](https://github.com/fullstackfull/lavkoo/pull/90) (the company on the order and the invoice), [98](https://github.com/fullstackfull/lavkoo/pull/98) (what an order keeps of its tax), [99](https://github.com/fullstackfull/lavkoo/pull/99) (the tax of a storefront, and its approval before it sells), [101](https://github.com/fullstackfull/lavkoo/pull/101) (a refund names the money and company), [102](https://github.com/fullstackfull/lavkoo/pull/102) (the tax rows add up to the order's tax), [103](https://github.com/fullstackfull/lavkoo/pull/103) (a refund from the original payment, not adopted) | The "Owner decisions open" section of each pull request body, and the requirements listed under each review in the master tracker | finance, a lawyer of each country | nobody named | not requested | none recorded |

## Review packs

One short file for each review, with the pull requests and their heads, what changes for money or security, the evidence and its CI state, the questions the reviewer decides and an empty outcome table: [R1](reviews/R1-finance-seller-money-access.md), [R2](reviews/R2-security-gcc20-server.md), [R3](reviews/R3-security-gcc20-seller-app.md), [R4](reviews/R4-security-hotfix.md), [R5](reviews/R5-native-arabic-reader.md), [R6](reviews/R6-legal-finance-gcc-money.md). A pack is a reading guide, never an approval: its outcome table is filled only by the reviewer.

## Readings that no pull request triggers

| What is read | Why | The sheet | Reader | Day | Ids read | Outcome |
|---|---|---|---|---|---|---|
| The restricted security annexes of 12 November | They hold the detail of 222 security findings, 27 of them P0, and nobody is recorded as having read them (`m:453`) | [reading sheet](reviews/restricted-annexes-reading-sheet.md) | *nobody is named* | | | |

The owner gives the annexes to the reader privately. The row is filled by the reader and by nobody else, and an empty one is not a pass.

## Who can be asked

**Nobody is named, so no review has been requested.** Naming somebody is the owner's act, and no session and no CI run does it: the name goes into the "Named reviewer" column, several people of one review are separated by a semicolon, and then each of them has to approve. The repository `fullstackfull/lavkoo` has one collaborator, its owner (read from the collaborators list on 2026-11-18). In the two apps other accounts have pushed onto `main` (the customer app last on 2026-12-22, the seller app last on 2026-11-12); whether one of those people reviews anything is for the owner to say. No document in the repositories names a finance owner, a security reviewer, a native Arabic reader or a lawyer of a country. A review is requested from a person who holds the authority and whose identity is known, so the owner is asked to name one person for each role (finance, security, native Arabic reader, and a lawyer for each of the five countries); the pack is then sent to them from the pull request and the "Requested" cell is filled with the date. Until then development goes on in the other axes and every gate stays open.

## What the tracker asks for

Each requirement of the [master tracker](MASTER_IMPLEMENTATION_TRACKER.md) names the reviews it needs. Counted over its 359 requirements (a requirement can need more than one): 204 need an owner decision, 117 a security review, 83 a finance review, 45 a legal review and 37 a native Arabic reader; 65 need none. The card of a requirement shows which. A requirement whose review is not done cannot reach READY FOR OWNER REVIEW, whatever its tests say.

## How to record an outcome

The reviewer fills one row of the outcome table at the end of the review's pack: their name as it stands in the "Named reviewer" column, the day (as 2026-12-22 is written), **the head that was read** (at least eight characters of the commit), the outcome, which starts with `approved`, `approved with changes` or `refused`, and a link to the review in the pull request. The "Requested" cell of this register then holds the day the pack was sent, and its "Outcome" cell points to the row in the pack.

What the check makes of a row: one that lacks the name, the day, the head or the outcome is reported and not counted. An outcome is about the head it names, so the review is open again when code changes after it; when only this register, the packs and the guard over them change, which is what recording an outcome does, it still counts. The last row about a head is the one that stands. A refusal is recorded the same way and keeps the pull request blocked. Do not edit the other rows. A reviewer who wants a check run again asks for it in the pull request; the evidence of a run is in the audit reports, not here.

## Known gaps

- No review is recorded as done anywhere; the owner guide and the charter name the reviews but hold no outcome.
- The apps' Arabic text IS in the generated list now (2026-11-29): `list_arabic_strings.py --apps` reads every remote branch of each app except `main` and lists what it adds to `assets/language`, which is 10 lines in each app, both on `origin/gcc/development`. A pair the diff also removes is left out: adding a key to the end of a keyed JSON file puts a comma on the line before it, so `customs_duty` (customer) and `this_market_is_paused` (seller) are reported as added while they are on `main` already. What is still outside the list for the apps: Arabic written into Dart source rather than into a translation file, and `en.json` keys whose Arabic counterpart is missing, neither of which this reads.
- **Measured on 2026-12-07, and this reader cannot close it by reading what is on the list:** the Arabic locale files hold thousands of keys whose "Arabic" is the humanised English key that `translate()` wrote at runtime (`app/Utils/language.php`: an unknown key is appended to `resources/lang/<code>/new-messages.php` with `ucfirst(str_replace('_', ' ', $key))` as its value). Counting values that equal exactly that, in `new-messages.php`: **`ae` 7,231 of 18,625** (10,176 are Arabic), `en` 8,763 of 11,911 (English, so expected), `es` 5,606 of 7,811, `ks` 642 of 2,921, `sa` 303 of 6,564, `bd` 443 of 546, `in` 282 of 385. So an Arabic reader of the locale with the most runtime writes sees the English key for about two keys in five, and the curated Arabic of this programme went into `sa`, which has almost no runtime writes at all -- which locale code the live site serves its Arabic from is a question for the owner, since reading it needs the production settings this delegation does not allow. `resources/lang/ks` is a further oddity worth one sentence: `ks` is **Kashmiri** in `GlobalConstant`'s language list, the directory came with the initial commit of 2026-11-04, and it holds 2,291 Arabic lines -- somebody read `ks` as KSA. None of this is the programme's doing and none of it is fixable by translating in a pull request; it is named here because it is the text people read, which is R5's subject.
- The thirteen pull requests this reader was sent MERGED into `main` on 2026-11-18..2026-12-06 with the reading still not done (2026-12-07). A merge reads no Arabic, so the text is live and unread, and the generated list could no longer find it: it lists what UNMERGED work adds, and regenerating the file dropped all 247 lines and both apps' 20. Those parts of [ARABIC_TEXT_FOR_REVIEW.md](ARABIC_TEXT_FOR_REVIEW.md) are frozen, the file says which part is frozen and why, and `tests/Unit/Ci/AppArabicStringsAreOnTheReaderListTest` fails if a regeneration drops them again. What is still true is that nothing has been read. **AND THE SAME THING HAD HAPPENED AGAIN BY THE NEXT MERGE, measured 2026-12-08: 120 Arabic lines of rounds 15, 16 and 17 were on `main` and on no list**, 88 of them nowhere in the file at all -- freezing what was dropped once does not stop the next merge dropping the next batch. They are now part 2 of the file, regenerated from the range by `list_arabic_strings.py --merged`, and the emptying is stopped mechanically rather than by remembering: `scripts/ci/arabic-review-guard.php` (CI job 'Every Arabic line added is on the reader's list', with `tests/Unit/Ci/EveryArabicLineAddedIsOnTheReadersListTest`) refuses a change that adds an Arabic line this file does not hold -- anywhere in the repository, not only under `resources/lang`.
- The list of Arabic lines is generated from the pull request refs (the server) and the remote branches (the apps), and is current only on the day it is generated; regenerate it with `docs/gcc/tools/list_arabic_strings.py` after a pull request or a branch moves.
- The security review of GCC-20 (R2, R3) has not been requested, and the GCC-20 pull requests state that they are not release ready before it. Their code is on `main` of the server and of the seller app since 2026-11-23, switched off; switching it on is what the review stands before.
- What the check does not read: the lists every change of the platform adds a line to (`config/gcc.php`, `.env.example`, the route files, the service providers, `.github/workflows/ci.yml`). What such a line names is read where it is written, but a change to one of those files alone is told of no review; the exceptions are `bootstrap/app.php` and `RouteServiceProvider.php`, which R2 reads, and the platform administrator's own route file. The files a pack is about and its review does not read are listed with their reasons in `tests/Unit/Ci/TheReviewGatesAChangeTouchesAreNamedTest.php`.
- What the check cannot know is whether the person whose name is in a row wrote it. The link to the pull request's conversation says so, and the approving review that [BRANCH_PROTECTION.md](BRANCH_PROTECTION.md) asks GitHub to hold, which needs a second account.

## What went into `main`, and which gate was open

Every step of `main`'s own line since 2026-11-12, when the owner's charter was written into it (`c5c04b7b`); nothing went in between that day and 23 November. **No reviewer was named on any of these days and no outcome was written, so every step that touches a review went in with that gate open.** The owner approved the merges of pull requests 230, 231 and 232 by name ([OWNER_DECISION_REGISTER.md](OWNER_DECISION_REGISTER.md), 0a, 0c and 0d), and on 2026-12-24 the merge of all that were open: 233 to 262 here and the last one of each app ([DECISIONS.md](DECISIONS.md), the record of that day). An approval to merge puts the work on `main`; it is not the reading a review asks for, and no row here takes it for one.

A step is a commit of `main`'s own line: the merge of a pull request or of a branch, a pull request squashed into one commit, or a commit pushed straight onto it. Somebody who merges `main` into a line of their own and pushes that has made one step, which brought that line in; the steps recorded before it stay, although git then counts them as the side that was merged. The reviews a step touches are those the check above names for the paths `main` changed in it and for those the head that went in had changed, and those whose pack names that head. What a head had changed is everything since it left `main`'s own line, whether `main` already held it by another way or not: a head merged behind the branch that carried its work is owed the same reading, and a head that was stacked on another pull request is counted with the work it stood on. "Merged with the gate open" is what was true on the day it went in; an outcome written afterwards is found in the pack and does not change the row.

The second table names the pull requests that have no step of their own, because a branch carried them in: every one whose last head `main` holds, with the step that brought that head. GitHub shows some of them as merged and others as closed without a merge, and the difference is only who pressed what: the work of both is on `main`. A pull request that is in neither table was closed with a last head `main` does not hold; what `main` took of it, if anything, came in under another one. A fast-forward has no merge commit, so the last commit of [170](https://github.com/fullstackfull/lavkoo/pull/170) carries its number and its earlier commits are the steps before it.

`docs/gcc/tools/build_review_merge_table.php` writes both tables from the history and from GitHub's list of the pull requests (`docs/gcc/tools/tracker-generator/data/lavkoo-pulls.json`, refreshed with `fetch_lavkoo_pulls.py`), and the same CI job is red when a step of `main` that a branch's own history holds has no row here. A squash leaves no trace of the head that was read, so its row says "not known here" until that list records the pull request as merged. A merge cannot carry its own row: the next branch that is cut from `main`, or takes it in, writes it with that command. On `main` itself the job names the steps that still wait for their row and is not red for them.

<!-- merge table: written by docs/gcc/tools/build_review_merge_table.php -->
232 steps of `main`. 184 of them touch a review (R1 145, R2 92, R3 0, R4 60, R5 109, R6 165; one step can touch several), and 184 of those went in with a gate open.

| Day (UTC) | On `main` | Head that went in | Came as | Reviews it touches | State |
|---|---|---|---|---|---|
| 2026-11-23 | `ebe35e87` | `05f8d250` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `a75ee775` | `49f5e58a` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `66d2b805` | `14889acd` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `fb7753af` | `7b908c07` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `28e2cf5e` | `93754fa0` | a branch | R6 | merged with the gate open |
| 2026-11-23 | `aa812101` | `35fc5b56` | a branch | none | no review reads it |
| 2026-11-23 | `a6af5b6f` | `1c5ccfeb` | a branch | R1, R6 | merged with the gate open |
| 2026-11-23 | `90cee361` | `7e6c93aa` | a branch | R1, R6 | merged with the gate open |
| 2026-11-23 | `b3d55343` | `431d0aeb` | PR 150 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `bb5485a8` | `bb5485a8` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `8f707ed9` | `8f707ed9` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `bdf95383` | `bdf95383` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `b1e19789` | `b1e19789` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `9fd5267c` | `9fd5267c` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `32b90e98` | `bb55ab83` | PR 109 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `3f127c96` | `3f127c96` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `9455f327` | `9455f327` | PR 170, fast-forward | R1, R6 | merged with the gate open |
| 2026-11-23 | `cf53814e` | `cf53814e` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `02860395` | `05c554a3` | PR 90 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `2b196c25` | `a7f58989` | PR 143 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `9ac403eb` | `9cb0fd84` | PR 144 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `1314ea3e` | `457b14b7` | PR 152 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `bb04309b` | `6d5a9bd3` | PR 166 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `427bb0c3` | `06fcfaf5` | PR 154 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `8e55f170` | `095d537f` | PR 145 | R1, R6 | merged with the gate open |
| 2026-11-23 | `fc5c15cb` | `8cd82250` | PR 70 | R6 | merged with the gate open |
| 2026-11-23 | `5f4c656b` | `cbd976a6` | PR 55 | R6 | merged with the gate open |
| 2026-11-23 | `e775fa30` | `14c85671` | PR 134 | none | no review reads it |
| 2026-11-23 | `4d7f549c` | `2a175311` | PR 91 | none | no review reads it |
| 2026-11-23 | `21a2f270` | `a0289e75` | PR 94 | none | no review reads it |
| 2026-11-23 | `9eb7b198` | `ea6827da` | PR 89 | R6 | merged with the gate open |
| 2026-11-23 | `edf5aa4b` | `aa7ba270` | PR 140 | none | no review reads it |
| 2026-11-23 | `28941c8c` | `65d2d096` | PR 16 | R1, R6 | merged with the gate open |
| 2026-11-23 | `d5b8323e` | `24cc1033` | PR 3 | none | no review reads it |
| 2026-11-23 | `a8219971` | `177d80bc` | PR 97 | none | no review reads it |
| 2026-11-23 | `adf079f2` | `df1c778a` | PR 27 | R1, R2 | merged with the gate open |
| 2026-11-23 | `4072c5be` | `a8069b1a` | PR 106 | R1, R4 | merged with the gate open |
| 2026-11-23 | `f2dadbbe` | `8af7d149` | PR 33 | R1 | merged with the gate open |
| 2026-11-23 | `d4bbdc3e` | `2ab62bb5` | PR 120 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `87a89d2c` | `b5a3b5d1` | PR 88 | R6 | merged with the gate open |
| 2026-11-23 | `f8b2e030` | `8858800a` | PR 57 | R5 | merged with the gate open |
| 2026-11-23 | `f1ad0399` | `edbb1675` | PR 59 | none | no review reads it |
| 2026-11-23 | `df3ca41b` | `75512094` | PR 60 | none | no review reads it |
| 2026-11-23 | `e6d77753` | `40020ae5` | PR 58 | R1 | merged with the gate open |
| 2026-11-23 | `8674ed8f` | `c26ad9da` | PR 61 | R1 | merged with the gate open |
| 2026-11-23 | `288b518f` | `61899f41` | PR 95 | none | no review reads it |
| 2026-11-23 | `66358d61` | `ead8e2a8` | PR 52 | R1, R5, R6 | merged with the gate open |
| 2026-11-23 | `4161c910` | `9a1c850c` | PR 68 | R1, R5, R6 | merged with the gate open |
| 2026-11-23 | `55599dc2` | `de0a7d5e` | PR 63 | R1, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `e38ac1b0` | `4096f1be` | PR 69 | R1, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `49e3732f` | `71c01d0d` | PR 113 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `60981e89` | `1ca1c4d8` | PR 2 | R6 | merged with the gate open |
| 2026-11-23 | `4a46c56d` | `af862ff3` | PR 21 | R6 | merged with the gate open |
| 2026-11-23 | `59cb2910` | `9908240c` | PR 100 | R1, R6 | merged with the gate open |
| 2026-11-23 | `34fcfc1a` | `cf7d3e28` | PR 5 | R5 | merged with the gate open |
| 2026-11-23 | `89bcc4f4` | `dea94433` | PR 139 | R1 | merged with the gate open |
| 2026-11-23 | `0d4c1b82` | `c1aac4f7` | PR 104 | none | no review reads it |
| 2026-11-23 | `ef059ce8` | `5c4b3e66` | PR 6 | none | no review reads it |
| 2026-11-23 | `d83fd463` | `d65a7f5d` | PR 26 | none | no review reads it |
| 2026-11-23 | `ab59e53e` | `eebb5884` | PR 24 | none | no review reads it |
| 2026-11-23 | `f4518fbf` | `cdf825b2` | PR 92 | none | no review reads it |
| 2026-11-23 | `4a6b84a5` | `832377a3` | PR 34 | none | no review reads it |
| 2026-11-23 | `f6b5e917` | `7fc382c8` | PR 11 | R6 | merged with the gate open |
| 2026-11-23 | `75de90a2` | `60a4c14c` | PR 165 | none | no review reads it |
| 2026-11-23 | `bdbdcf7a` | `588a10b3` | PR 159 | R5, R6 | merged with the gate open |
| 2026-11-23 | `855dbb98` | `3a23dadc` | PR 124 | none | no review reads it |
| 2026-11-23 | `db54ceed` | `7bdc7d9f` | PR 66 | none | no review reads it |
| 2026-11-23 | `e00215cc` | `f096f4bc` | PR 41 | none | no review reads it |
| 2026-11-23 | `9dacc363` | `de1270f8` | PR 18 | none | no review reads it |
| 2026-11-23 | `95ea92e7` | `ad09d6c6` | PR 7 | none | no review reads it |
| 2026-11-23 | `561b4f5a` | `bb0ec132` | PR 25 | none | no review reads it |
| 2026-11-23 | `e53e092c` | `20a99a50` | PR 22 | R6 | merged with the gate open |
| 2026-11-23 | `5f0f5fde` | `9b398748` | PR 10 | R6 | merged with the gate open |
| 2026-11-23 | `736487dc` | `5e128f06` | PR 93 | R6 | merged with the gate open |
| 2026-11-23 | `25cfd99b` | `59aa9789` | PR 23 | R6 | merged with the gate open |
| 2026-11-23 | `b0c412b0` | `f2e6f2c7` | PR 56 | R1, R6 | merged with the gate open |
| 2026-11-23 | `8bc91560` | `f2f482ac` | PR 160 | R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `3fc31a97` | `8c6236dc` | PR 40 | none | no review reads it |
| 2026-11-23 | `69f7e8c7` | `54a0be56` | PR 54 | none | no review reads it |
| 2026-11-23 | `e77fbcdb` | `d664ab4b` | PR 1 | none | no review reads it |
| 2026-11-23 | `0cb33c22` | `75afe858` | PR 20 | R1, R6 | merged with the gate open |
| 2026-11-23 | `6c468397` | `8a4eca3b` | PR 36 | R6 | merged with the gate open |
| 2026-11-23 | `9273776c` | `ce8786b7` | PR 122 | none | no review reads it |
| 2026-11-23 | `43abb9e4` | `d2d130f8` | PR 102 | R6 | merged with the gate open |
| 2026-11-23 | `ce0f4805` | `1b843fe4` | PR 161 | R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `60b70783` | `7509c94c` | PR 164 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `83c7f3f0` | `5cbc3844` | PR 17 | none | no review reads it |
| 2026-11-23 | `bf251cb2` | `dd5f95e4` | PR 12 | R1, R6 | merged with the gate open |
| 2026-11-23 | `da64512c` | `00b99740` | PR 31 | none | no review reads it |
| 2026-11-23 | `6a09a7ee` | `9510d42d` | PR 132 | none | no review reads it |
| 2026-11-23 | `75cd42c5` | `59133c35` | PR 15 | R6 | merged with the gate open |
| 2026-11-23 | `6766d29f` | `2ae74598` | PR 14 | R6 | merged with the gate open |
| 2026-11-23 | `eef014c8` | `41749729` | PR 73 | R2, R6 | merged with the gate open |
| 2026-11-23 | `9504e439` | `13eda6f1` | PR 110 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `453ff841` | `516881c5` | PR 13 | R1, R6 | merged with the gate open |
| 2026-11-23 | `f65716f9` | `1d000dfa` | PR 4 | none | no review reads it |
| 2026-11-23 | `37834539` | `9a57012e` | PR 99 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `0ac4ffce` | `01cefbc1` | PR 105 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `39c1c5f5` | `ebbce05a` | PR 135 | R1, R6 | merged with the gate open |
| 2026-11-23 | `61eda1a6` | `7c75b7f4` | PR 35 | R1, R6 | merged with the gate open |
| 2026-11-23 | `7e3a0fa5` | `73708954` | PR 29 | R1, R6 | merged with the gate open |
| 2026-11-23 | `41d0bcc2` | `7e19d284` | PR 111 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `21634c7a` | `331ee671` | PR 126 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `4cb2c15b` | `726e681e` | PR 32 | R1, R6 | merged with the gate open |
| 2026-11-23 | `1fe2a2d3` | `53b1d22f` | PR 123 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `509675a3` | `7a638ed1` | PR 117 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `8274b1c8` | `71a05e62` | PR 119 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `b6cb9490` | `a4356eed` | PR 51 | R1 | merged with the gate open |
| 2026-11-23 | `3690d26f` | `61798e85` | PR 44 | R1 | merged with the gate open |
| 2026-11-23 | `67a0701f` | `6b1bf942` | PR 125 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `d380ee1c` | `c440a9f1` | PR 114 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `8ae96f1a` | `cb3db363` | PR 80 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `a810d52c` | `d5755860` | PR 115 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `7dfbc6d4` | `18bd311f` | PR 133 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `a0396cea` | `7ca87a9f` | PR 129 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `a4ef06aa` | `d78ef203` | PR 45 | R5 | merged with the gate open |
| 2026-11-23 | `494cb4e1` | `2629b9f1` | PR 128 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `24858675` | `2976ebb2` | PR 127 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `1d9e2e71` | `fe588e44` | PR 138 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `100c1f23` | `4f66dce1` | PR 30 | R1, R6 | merged with the gate open |
| 2026-11-23 | `e8e86b2b` | `f96cc6cd` | PR 62 | R6 | merged with the gate open |
| 2026-11-23 | `33af99f2` | `47b78ab8` | PR 75 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `f6594603` | `8a7e7baf` | PR 82 | R1, R2, R5, R6 | merged with the gate open |
| 2026-11-23 | `dce25cf7` | `f6fb03af` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `283c77e3` | `b83fd189` | PR 85 | R1, R4 | merged with the gate open |
| 2026-11-23 | `be618cf1` | `3880a2c9` | a branch | R1, R6 | merged with the gate open |
| 2026-11-23 | `bd41ecfb` | `38301253` | a branch | R1, R6 | merged with the gate open |
| 2026-11-23 | `a2a5293f` | `772f1c36` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `2829432e` | `fafa1a2e` | PR 78 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `0c7da1bb` | `0f512114` | PR 81 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `44b64fba` | `49e170fe` | PR 86 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `a08616bb` | `0d3ab24d` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `39190d28` | `0969c157` | a branch | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-11-23 | `fd4aaeb9` | `82e036c2` | a branch | R4, R5 | merged with the gate open |
| 2026-11-23 | `ab1ff040` | `5495940d` | a branch | R4, R5 | merged with the gate open |
| 2026-11-23 | `ab655f75` | `ab655f75` | a push | none | no review reads it |
| 2026-11-23 | `c4314109` | `c4314109` | a push | R1, R5, R6 | pushed with the gate open |
| 2026-11-23 | `9a3a8ffc` | `9a3a8ffc` | a push | R6 | pushed with the gate open |
| 2026-11-23 | `a25cc624` | `a25cc624` | a push | R6 | pushed with the gate open |
| 2026-11-23 | `251007ad` | `251007ad` | a push | none | no review reads it |
| 2026-11-23 | `dc0acc32` | `dc0acc32` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `003917b3` | `003917b3` | a push | none | no review reads it |
| 2026-11-23 | `aacae799` | `aacae799` | a push | none | no review reads it |
| 2026-11-23 | `78e78c5e` | `78e78c5e` | a push | R1, R6 | pushed with the gate open |
| 2026-11-23 | `16c51fd9` | `16c51fd9` | a push | none | no review reads it |
| 2026-11-23 | `975018ff` | `975018ff` | a push | none | no review reads it |
| 2026-11-23 | `edcaefac` | `edcaefac` | a push | none | no review reads it |
| 2026-11-23 | `2ec5538b` | `2ec5538b` | a push | R6 | pushed with the gate open |
| 2026-11-23 | `eb411e05` | `eb411e05` | a push | none | no review reads it |
| 2026-11-23 | `2abbc9f9` | `2abbc9f9` | a push | none | no review reads it |
| 2026-11-23 | `b7fa8f56` | `b7fa8f56` | a push | none | no review reads it |
| 2026-11-23 | `f00e983d` | `f00e983d` | a push | R5 | pushed with the gate open |
| 2026-11-23 | `486a56c2` | `486a56c2` | a push | R5 | pushed with the gate open |
| 2026-11-23 | `340ace5c` | `340ace5c` | a push | R6 | pushed with the gate open |
| 2026-11-23 | `8f4811d6` | `8f4811d6` | a push | R6 | pushed with the gate open |
| 2026-11-24 | `a49d24bf` | `a49d24bf` | a push | R1, R6 | pushed with the gate open |
| 2026-11-24 | `7b05bea7` | `7b05bea7` | a push | R1, R6 | pushed with the gate open |
| 2026-11-24 | `9d603e12` | `9d603e12` | a push | R1, R6 | pushed with the gate open |
| 2026-11-24 | `6bcba001` | `6bcba001` | a push | none | no review reads it |
| 2026-11-24 | `b91a2009` | `b91a2009` | a push | R1 | pushed with the gate open |
| 2026-11-24 | `45600ed3` | `45600ed3` | a push | none | no review reads it |
| 2026-11-24 | `051a75c2` | `051a75c2` | a push | none | no review reads it |
| 2026-11-24 | `d5e7bb3c` | `d5e7bb3c` | a push | none | no review reads it |
| 2026-11-24 | `d3dd8143` | `d3dd8143` | a push | R1, R6 | pushed with the gate open |
| 2026-11-24 | `5694ae6b` | `5694ae6b` | a push | R6 | pushed with the gate open |
| 2026-11-24 | `90d11dc9` | `90d11dc9` | a push | none | no review reads it |
| 2026-11-24 | `d55b4646` | `53c7e16f` | a branch | R6 | merged with the gate open |
| 2026-11-24 | `287ae061` | `ac995b9a` | a branch | R1, R6 | merged with the gate open |
| 2026-11-24 | `7b23120f` | `6dc598e6` | a branch | R1, R2, R6 | merged with the gate open |
| 2026-11-24 | `450d700a` | `0904fc6e` | a branch | R6 | merged with the gate open |
| 2026-11-24 | `a7769f5f` | `5c62fca8` | a branch | R6 | merged with the gate open |
| 2026-11-24 | `583a5526` | `e8cf6e38` | a branch | R1, R6 | merged with the gate open |
| 2026-11-24 | `dabad3b1` | `487b0eac` | a branch | R1, R6 | merged with the gate open |
| 2026-11-24 | `ca4f68e0` | `bc397906` | a branch | R1, R2, R6 | merged with the gate open |
| 2026-11-25 | `ce536e2a` | `e8f03584` | a branch | R1, R2, R5, R6 | merged with the gate open |
| 2026-12-06 | `7df7b0f0` | `764d29fb` | PR 219, squashed | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-07 | `dd06beaa` | `eea5897a` | PR 221, squashed | R1, R2, R5, R6 | merged with the gate open |
| 2026-12-07 | `8feba418` | `0ccd50c1` | PR 225, squashed | R1, R5, R6 | merged with the gate open |
| 2026-12-08 | `6e6d4ea4` | `cffeb829` | PR 226 | R1, R5, R6 | merged with the gate open |
| 2026-12-08 | `93551da3` | `fc039aff` | PR 227 | R4, R5, R6 | merged with the gate open |
| 2026-12-13 | `47b612a9` | `75cf9f0d` | PR 228 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-14 | `1a47e320` | `9600aaf1` | PR 229 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-15 | `d6ab662b` | `c101383f` | PR 230 | R1, R5, R6 | merged with the gate open |
| 2026-12-16 | `07699b5a` | `1f05b277` | PR 231 | R1, R6 | merged with the gate open |
| 2026-12-16 | `1684e835` | `cdb194dc` | PR 232 | R1, R4, R6 | merged with the gate open |
| 2026-12-24 | `244443a3` | `e4549630` | PR 233 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `af93a325` | `5bebec1e` | PR 234 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `635347cd` | `e0434f50` | PR 235 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `1a15927f` | `a2258c97` | PR 236 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `242069f2` | `1814d6d5` | PR 237 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `78c91ea1` | `9d7aeb59` | PR 238 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `19dccc34` | `0c3b1578` | PR 239 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `cb680e10` | `147597ea` | PR 240 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `599d7c56` | `6bc29888` | PR 241 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `b8f64003` | `fd9c474d` | PR 242 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `f8a8f328` | `97a66238` | PR 243 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `64233ab1` | `bbf99304` | PR 244 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `848c5fdd` | `a3d6611f` | PR 245 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `df1499aa` | `636a2541` | PR 246 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `5fcee25d` | `9f6f18c4` | PR 247 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `b1b47059` | `5843b857` | PR 248 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `8c629067` | `719f9b2b` | PR 249 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `1f7829c1` | `14033feb` | PR 250 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `3bdb2f20` | `4c2af0a5` | PR 251 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `87ed3318` | `eb344d54` | PR 252 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `02f58d23` | `9690882c` | PR 253 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `187d637f` | `d0d68247` | PR 254 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `dab94496` | `2af7423e` | PR 255 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `e2c290df` | `81c1b6f2` | PR 256 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `16d716e9` | `07c7706c` | PR 257 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `f5b7cb6e` | `f24edec8` | PR 258 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `2a642245` | `9c53f177` | PR 259 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `f41204f7` | `f7e710eb` | PR 260 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `310bb472` | `9ad68979` | PR 261 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-24 | `13699359` | `93bcb175` | PR 262 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-25 | `d35f843a` | `2a8f23b2` | PR 263 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-26 | `f9b58203` | `edb30de5` | PR 276 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-26 | `8253984b` | `e287104e` | PR 277 | R1, R2, R5, R6 | merged with the gate open |
| 2026-12-27 | `0b1aff6d` | `51be6d15` | PR 278 | R1, R4, R5, R6 | merged with the gate open |
| 2026-12-27 | `ce2b380c` | `41435d24` | PR 279 | R1, R5, R6 | merged with the gate open |
| 2026-12-27 | `5d08ca0a` | `938af0a7` | PR 280 | none | no review reads it |
| 2026-12-27 | `180f9228` | `071e224e` | PR 281 | R1, R2, R5, R6 | merged with the gate open |
| 2026-12-29 | `8e7722ff` | `5d70c4e7` | PR 282 | R1, R5 | merged with the gate open |
| 2026-12-29 | `fd20ed81` | `9745b5d7` | PR 283 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-30 | `50180c42` | `58a1c885` | PR 284 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-30 | `8c9df49c` | `ff6dc971` | PR 285 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-31 | `636a1876` | `07a8ffbe` | PR 287 | R1, R5, R6 | merged with the gate open |
| 2026-12-31 | `3143f522` | `1b2d9f55` | PR 288 | R1, R2, R5, R6 | merged with the gate open |
| 2026-12-31 | `17dad0d3` | `cf86263e` | PR 289 | R1, R2, R5 | merged with the gate open |
| 2026-12-31 | `bf284f37` | `c0295c13` | PR 290 | R1, R2, R4, R5, R6 | merged with the gate open |
| 2026-12-31 | `df03f52c` | `b0c488ec` | PR 305 | none | no review reads it |
| 2026-12-31 | `7c6e814c` | `60db45e7` | PR 308 | R6 | merged with the gate open |

61 more pull requests went in inside one of these steps. 59 of them touch a review (R1 41, R2 38, R3 0, R4 1, R5 36, R6 58), and 59 of those went in with a gate open.

| Pull request | Its last head | Inside the step | Day (UTC) | On GitHub | Reviews it touches | State |
|---|---|---|---|---|---|---|
| PR 8 | `a8c6a42b` | `ebe35e87` | 2026-11-23 | merged | R6 | merged with the gate open |
| PR 9 | `f2866840` | `ebe35e87` | 2026-11-23 | merged | R6 | merged with the gate open |
| PR 19 | `74372ebf` | `ebe35e87` | 2026-11-23 | not merged | R2, R6 | merged with the gate open |
| PR 28 | `8c8d32a6` | `ebe35e87` | 2026-11-23 | not merged | R2, R6 | merged with the gate open |
| PR 37 | `2344fa30` | `ebe35e87` | 2026-11-23 | not merged | R2, R6 | merged with the gate open |
| PR 38 | `122960e9` | `ebe35e87` | 2026-11-23 | not merged | R2, R6 | merged with the gate open |
| PR 39 | `8149090c` | `ebe35e87` | 2026-11-23 | not merged | R2, R6 | merged with the gate open |
| PR 42 | `25349536` | `ebe35e87` | 2026-11-23 | not merged | R2, R5, R6 | merged with the gate open |
| PR 43 | `82b6dfa3` | `ebe35e87` | 2026-11-23 | not merged | R2, R5, R6 | merged with the gate open |
| PR 46 | `c07cd364` | `ebe35e87` | 2026-11-23 | merged | R6 | merged with the gate open |
| PR 47 | `e0dd5dc2` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 48 | `4a821d3c` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 49 | `b52d9b2a` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 50 | `98191fff` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 53 | `7e32bba2` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 64 | `216c2795` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 65 | `8e3479dc` | `ebe35e87` | 2026-11-23 | merged | R6 | merged with the gate open |
| PR 67 | `822e16c6` | `ebe35e87` | 2026-11-23 | not merged | R6 | merged with the gate open |
| PR 71 | `b83a8151` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 72 | `1c779d27` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 74 | `712509a1` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 76 | `0ad49d2a` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 77 | `81a28367` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 79 | `ebf59d2c` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 83 | `8ff34109` | `ebe35e87` | 2026-11-23 | merged | R1, R2, R5, R6 | merged with the gate open |
| PR 84 | `630d28e1` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 87 | `fd40399c` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 96 | `e624e43e` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 98 | `718edb99` | `ebe35e87` | 2026-11-23 | merged | R6 | merged with the gate open |
| PR 101 | `1447d433` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 103 | `d100dd01` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 107 | `62b8e4ad` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 108 | `11a9707f` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 112 | `eaa04e2f` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 116 | `8ab3a4dd` | `ebe35e87` | 2026-11-23 | merged | R1, R6 | merged with the gate open |
| PR 118 | `533e4cbf` | `ebe35e87` | 2026-11-23 | merged | none | no review reads it |
| PR 121 | `af88f045` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 130 | `c53ac2c3` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 131 | `cf0228b8` | `ebe35e87` | 2026-11-23 | not merged | R6 | merged with the gate open |
| PR 136 | `d95ed39b` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 137 | `f708d5f5` | `ebe35e87` | 2026-11-23 | not merged | R1, R6 | merged with the gate open |
| PR 141 | `9242fce7` | `ebe35e87` | 2026-11-23 | merged | R1 | merged with the gate open |
| PR 142 | `d4516614` | `ebe35e87` | 2026-11-23 | merged | R6 | merged with the gate open |
| PR 146 | `3688f6a7` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 147 | `6f9fea5d` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 148 | `0b2c5e79` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 149 | `ccb490a1` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 151 | `13bfc69e` | `1314ea3e` | 2026-11-23 | merged | R1, R6 | merged with the gate open |
| PR 153 | `b7ea97b6` | `ebe35e87` | 2026-11-23 | merged | R1, R2, R5, R6 | merged with the gate open |
| PR 155 | `1b1df467` | `ebe35e87` | 2026-11-23 | merged | R1, R6 | merged with the gate open |
| PR 156 | `60f5a605` | `a6af5b6f` | 2026-11-23 | merged | R1, R6 | merged with the gate open |
| PR 157 | `4504a41a` | `bb04309b` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 158 | `222fe1eb` | `ebe35e87` | 2026-11-23 | merged | R5, R6 | merged with the gate open |
| PR 162 | `3f4b23e5` | `ebe35e87` | 2026-11-23 | merged | R1, R4, R6 | merged with the gate open |
| PR 163 | `1f1b8086` | `ebe35e87` | 2026-11-23 | merged | R6 | merged with the gate open |
| PR 167 | `df7d03ab` | `ebe35e87` | 2026-11-23 | not merged | R1, R5, R6 | merged with the gate open |
| PR 168 | `d94390f3` | `90cee361` | 2026-11-23 | not merged | R1, R6 | merged with the gate open |
| PR 169 | `a7f58989` | `2b196c25` | 2026-11-23 | not merged | R1, R2, R5, R6 | merged with the gate open |
| PR 222 | `070090c5` | `6e6d4ea4` | 2026-12-08 | not merged | none | no review reads it |
| PR 223 | `24a7583e` | `6e6d4ea4` | 2026-12-08 | not merged | R6 | merged with the gate open |
| PR 224 | `18deaee3` | `6e6d4ea4` | 2026-12-08 | not merged | R1, R5, R6 | merged with the gate open |
<!-- end of the merge table -->

### The two apps

The two apps have a `main` of their own, and their reviews are R3 and R5. The rows were made on 2026-12-24 with the same tool, from a clone of each app and GitHub's list of its pull requests (`--print --history=<clone> --pulls=<list> --since=<commit>`); their history is not in this repository, so no check holds them. The customer app's step of 2026-12-22 is a line that `main` had been merged into, pushed that same day. [lavkooappseller 4](https://github.com/fullstackfull/lavkooappseller/pull/4), the read-only Super Admin shell of R3, went in inside the integration branch of the seller app's first step, and GitHub records it as merged ten seconds after that branch, at 2026-11-23T04:48:04Z.

**Customer app, `lavkooapp`, since `7bde7c19`**

23 steps of `main`. 8 of them touch a review (R1 0, R2 0, R3 0, R4 0, R5 8, R6 0; one step can touch several), and 8 of those went in with a gate open.

| Day (UTC) | On `main` | Head that went in | Came as | Reviews it touches | State |
|---|---|---|---|---|---|
| 2026-11-21 | `6b02c618` | `6b02c618` | a push | none | no review reads it |
| 2026-11-22 | `9743e5ed` | `7361ec24` | a branch | R5 | merged with the gate open |
| 2026-11-23 | `34c8b20c` | `34c8b20c` | a push | none | no review reads it |
| 2026-11-23 | `b9cc5155` | `b9cc5155` | a push | none | no review reads it |
| 2026-11-23 | `4c0290af` | `4c0290af` | a push | none | no review reads it |
| 2026-11-23 | `2216ac82` | `2216ac82` | a push | none | no review reads it |
| 2026-11-23 | `aee6c98a` | `aee6c98a` | a push | none | no review reads it |
| 2026-11-23 | `7c28f193` | `b49c6bf1` | a branch | R5 | merged with the gate open |
| 2026-11-24 | `78fa518b` | `9a4e1c2e` | a branch | R5 | merged with the gate open |
| 2026-11-25 | `45ebfad8` | `0d916324` | a branch | R5 | merged with the gate open |
| 2026-11-25 | `0981b9d8` | `c6d8ea64` | a branch | R5 | merged with the gate open |
| 2026-11-25 | `16fb7cb6` | `16fb7cb6` | a push | none | no review reads it |
| 2026-11-25 | `33c0dce8` | `0109e36e` | a branch | none | no review reads it |
| 2026-11-25 | `446ea005` | `8cd9becb` | a branch | R5 | merged with the gate open |
| 2026-12-06 | `34594214` | `eae7cbc6` | PR 30 | R5 | merged with the gate open |
| 2026-12-06 | `0ef7f9c8` | `30657461` | PR 31, squashed | none | no review reads it |
| 2026-12-06 | `92ebd6de` | `8dbb56aa` | PR 32, squashed | none | no review reads it |
| 2026-12-07 | `aa2cbc87` | `c779455b` | PR 33, squashed | none | no review reads it |
| 2026-12-09 | `5389391d` | `8b2ade02` | PR 35 | none | no review reads it |
| 2026-12-18 | `6fc98da3` | `cf6860fc` | a branch | none | no review reads it |
| 2026-12-22 | `e5134be2` | `137bb976` | a branch | none | no review reads it |
| 2026-12-23 | `03a0a429` | `03a0a429` | a push | none | no review reads it |
| 2026-12-24 | `886253ad` | `d30337a1` | PR 36 | R5 | merged with the gate open |

29 more pull requests went in inside one of these steps. 25 of them touch a review (R1 0, R2 0, R3 0, R4 0, R5 25, R6 0), and 25 of those went in with a gate open.

| Pull request | Its last head | Inside the step | Day (UTC) | On GitHub | Reviews it touches | State |
|---|---|---|---|---|---|---|
| PR 1 | `2a8c84c9` | `9743e5ed` | 2026-11-22 | merged | none | no review reads it |
| PR 2 | `6b745240` | `9743e5ed` | 2026-11-22 | not merged | none | no review reads it |
| PR 3 | `eda78143` | `9743e5ed` | 2026-11-22 | not merged | none | no review reads it |
| PR 4 | `08b9b9d0` | `9743e5ed` | 2026-11-22 | merged | none | no review reads it |
| PR 5 | `5526c4b0` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 6 | `547c9d94` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 7 | `56deea72` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 8 | `97399d4f` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 9 | `45bfed30` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 10 | `0ec24fd1` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 11 | `ba6f03b7` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 12 | `abf7ed97` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 13 | `9c276dd8` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 14 | `49b63de9` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 15 | `016fd713` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 16 | `b84de443` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 17 | `7713cd8e` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 18 | `4e3a895c` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 19 | `0ed2c844` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 20 | `80069745` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 21 | `3b22f15e` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 22 | `17081515` | `9743e5ed` | 2026-11-22 | not merged | R5 | merged with the gate open |
| PR 23 | `c8ecc7da` | `34594214` | 2026-12-06 | not merged | R5 | merged with the gate open |
| PR 24 | `81644dd7` | `34594214` | 2026-12-06 | not merged | R5 | merged with the gate open |
| PR 25 | `74e7fd3b` | `34594214` | 2026-12-06 | not merged | R5 | merged with the gate open |
| PR 26 | `c4807965` | `34594214` | 2026-12-06 | not merged | R5 | merged with the gate open |
| PR 27 | `1f518fa0` | `34594214` | 2026-12-06 | not merged | R5 | merged with the gate open |
| PR 28 | `272afaf0` | `34594214` | 2026-12-06 | not merged | R5 | merged with the gate open |
| PR 29 | `e3e52195` | `34594214` | 2026-12-06 | not merged | R5 | merged with the gate open |

**Seller app, `lavkooappseller`, since `d556fb4f`**

15 steps of `main`. 10 of them touch a review (R1 0, R2 0, R3 9, R4 0, R5 8, R6 0; one step can touch several), and 10 of those went in with a gate open.

| Day (UTC) | On `main` | Head that went in | Came as | Reviews it touches | State |
|---|---|---|---|---|---|
| 2026-11-23 | `2fba4835` | `ca722974` | PR 21 | R3, R5 | merged with the gate open |
| 2026-11-23 | `def6b880` | `40178cb2` | PR 22 | none | no review reads it |
| 2026-11-25 | `5fc44114` | `596ed26b` | a branch | R5 | merged with the gate open |
| 2026-11-25 | `d948b493` | `fecce0bb` | a branch | R3, R5 | merged with the gate open |
| 2026-11-25 | `4c1ebbe7` | `52cbfde9` | a branch | R3, R5 | merged with the gate open |
| 2026-11-25 | `a037f4ba` | `89ffe593` | a branch | R3, R5 | merged with the gate open |
| 2026-11-25 | `de5abfb8` | `1fca4251` | a branch | R3, R5 | merged with the gate open |
| 2026-11-25 | `a4745b64` | `d05df152` | a branch | R3 | merged with the gate open |
| 2026-11-25 | `30cbe2a9` | `d5e2db18` | a branch | R3 | merged with the gate open |
| 2026-12-06 | `fdd557e7` | `d932b676` | PR 26 | R3, R5 | merged with the gate open |
| 2026-12-06 | `6c976267` | `ec2ecc12` | PR 27, squashed | none | no review reads it |
| 2026-12-07 | `142feb57` | `f53cf51e` | PR 28, squashed | none | no review reads it |
| 2026-12-09 | `f6c402b5` | `e0eb9513` | PR 29 | none | no review reads it |
| 2026-12-18 | `60b3efb4` | `fa520736` | a branch | none | no review reads it |
| 2026-12-24 | `3432d5d1` | `ab6e6e78` | PR 30 | R3, R5 | merged with the gate open |

23 more pull requests went in inside one of these steps. 13 of them touch a review (R1 0, R2 0, R3 5, R4 0, R5 13, R6 0), and 13 of those went in with a gate open.

| Pull request | Its last head | Inside the step | Day (UTC) | On GitHub | Reviews it touches | State |
|---|---|---|---|---|---|---|
| PR 1 | `964557e8` | `2fba4835` | 2026-11-23 | merged | none | no review reads it |
| PR 2 | `e5fd7164` | `2fba4835` | 2026-11-23 | not merged | none | no review reads it |
| PR 3 | `7e9f6747` | `2fba4835` | 2026-11-23 | merged | none | no review reads it |
| PR 4 | `716f84d9` | `2fba4835` | 2026-11-23 | merged | R3, R5 | merged with the gate open |
| PR 5 | `83893fa3` | `2fba4835` | 2026-11-23 | not merged | R5 | merged with the gate open |
| PR 6 | `e4d7d029` | `2fba4835` | 2026-11-23 | not merged | R3, R5 | merged with the gate open |
| PR 7 | `3eba8696` | `2fba4835` | 2026-11-23 | merged | none | no review reads it |
| PR 8 | `7c207174` | `2fba4835` | 2026-11-23 | merged | R5 | merged with the gate open |
| PR 9 | `673aa9cd` | `2fba4835` | 2026-11-23 | merged | none | no review reads it |
| PR 10 | `99927e8b` | `2fba4835` | 2026-11-23 | not merged | none | no review reads it |
| PR 11 | `6491b825` | `2fba4835` | 2026-11-23 | merged | none | no review reads it |
| PR 12 | `03821fef` | `2fba4835` | 2026-11-23 | not merged | none | no review reads it |
| PR 13 | `8b6f6793` | `2fba4835` | 2026-11-23 | not merged | R5 | merged with the gate open |
| PR 14 | `2c3082cb` | `2fba4835` | 2026-11-23 | not merged | R5 | merged with the gate open |
| PR 15 | `c8162742` | `2fba4835` | 2026-11-23 | not merged | R5 | merged with the gate open |
| PR 16 | `7538ad9b` | `2fba4835` | 2026-11-23 | merged | none | no review reads it |
| PR 17 | `5b2fd407` | `2fba4835` | 2026-11-23 | merged | none | no review reads it |
| PR 18 | `3a034704` | `2fba4835` | 2026-11-23 | merged | R5 | merged with the gate open |
| PR 19 | `1a96cb60` | `2fba4835` | 2026-11-23 | not merged | R5 | merged with the gate open |
| PR 20 | `04a705a2` | `2fba4835` | 2026-11-23 | merged | R5 | merged with the gate open |
| PR 23 | `3585d842` | `fdd557e7` | 2026-12-06 | not merged | R3, R5 | merged with the gate open |
| PR 24 | `320651cc` | `fdd557e7` | 2026-12-06 | not merged | R3, R5 | merged with the gate open |
| PR 25 | `694e74a1` | `fdd557e7` | 2026-12-06 | merged | R3, R5 | merged with the gate open |
