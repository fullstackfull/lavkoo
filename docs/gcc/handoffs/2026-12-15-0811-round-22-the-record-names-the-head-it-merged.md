# Handoff — round 22, first pass: the record names the head it merged (round 21 is on `main`)

**Written** 2026-12-15 08:11Z. **Branch** `claude/r22-seven-keys-the-widest-family-left`, cut from the new `main`.
**Previous handoff** `2026-12-15-0623-round-21-the-register-line-that-goes-away-when-both-sides-say-one-thing.md`.

## `main` moved. Read this first.

| | |
| --- | --- |
| `main` | **`d6ab662b8f709c93a2834729b406fd2e09ba1914`** — read it back with `gh api repos/fullstackfull/lavkoo/git/ref/heads/main --jq .object.sha` |
| was | `1a47e320` (round 20) |
| this branch | the commit this handoff is committed into, cut from `d6ab662b`; `git rev-parse HEAD` |
| pull request 230 | **merged**, closed, 2026-12-15T08:08:24Z |

**Round 21 is on `main` as a true merge commit.** Two parents, `1a47e320` and `c101383f`. Its tree and `c101383f`'s tree
are both `b5e4ca157ae23ac8ea03a82ab4725df16b1e40e2`, and `git diff --stat c101383f origin/main` is empty, so the tree
`main` received is byte for byte the tree CI measured. **Do not re-land any of round 21's twenty-six commits.**

## The owner answered the merge question

`AUTONOMOUS_DEVELOPMENT_CHARTER.md` line 45 forbids a session merging into `main` without the owner's approval. The
question — *"Do you want round 21 merged into `main` once CI is green, or kept as a draft?"* — was put from the eighth
pass onward and carried in every handoff of the round. On 2026-12-15 the owner answered, in their own words:
**"Merge when green."**

It is written into `docs/gcc/OWNER_DECISION_REGISTER.md` as **section 0a**, which states at the same length what it does
NOT authorize: no production deploy or release, no advancing of `PILOT_BASELINE`, no production database access,
migration, export or backup, no real payments or shipping, no credentials rotation, no force-push or history rewrite, no
seller app version change, G0 still open — and **no later round**. That answer names round 21. **Round 22 asks again.**
The register's standing rule, that an answer there answers its own question and is never an approval to merge, is left
intact for every other entry; section 0a says in its own text that it is the one written exception.

## The run it was merged on

[49479538077](https://github.com/fullstackfull/lavkoo/actions/runs/49479538077) on `c101383f`, read at completion
2026-12-15T08:07:16Z: **62 jobs `success`, 2 deliberate skips, 1 failure.**

- The failure is `Deployment overlay (artifact, deploys nothing)` — OWNER_DECISION_REGISTER section 0 row 12, which cannot
  go green on any pull request until a pilot deployment moves `PILOT_BASELINE`. It already carried its one explanatory
  comment on the pull request (2026-12-15T01:58:54Z) and was not re-reported.
- The two skips are conditionals that did not fire: `The six release stage packages build, apply and roll back on a copy
  of the baseline`, and `The storefront-flag ALTER on ${{ matrix.engine }}` — whose unresolved matrix expression in its
  own name is the sign its matrix was empty.
- Last job to finish: `Fulfillment + security tests, MySQL 8`, 06:54:47Z to 08:07:00Z, green.

**Branch protection on `main` could not be read.** `gh api repos/fullstackfull/lavkoo/branches/main/protection` is
`403 Resource not accessible by integration` through this session's proxy — the same limitation row 12 records for
`actions/variables`. What `main` requires of a merge is therefore not knowable from here; what IS knowable is that the
merge was accepted, that it has two parents, and that its tree is the branch's.

## Correcting the previous handoff rather than rewriting it

The 0623 handoff says, in bold: *"The two differ on purpose while CI run 49477438108 is in flight on `abc282e8`."* That
was true when it was written and stopped being true when `c101383f` was pushed minutes later. The file is a dated
reading and is left as it is, the way this programme leaves every superseded reading; the correction is here. Its own
instruction — *"Check both commands agree before believing this file"* — is still the right one, and the table row it
sits beside (`abc282e8` **until this is pushed, then the same**) was already self-correcting.

## What round 21 was

The census of keys translated in some locales and asked for in a spelling only some hold went **311 → 44 keys, 109 → 86
call sites, 83 → 68 files** over thirteen passes. Each pass was measured before and after, and each rewrite proved by a
tooth test that puts the old spelling back and watches the guard refuse it.

**Sixteen of the 44 that remain are held on purpose and are not work.** Fifteen whose sibling spelling would change the
English a reader sees, plus `LIVE`, which `.claude/rules/status.md` names by its own spelling. The fifteen are tabulated
in `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php` with each one's English before and
after, under a test that fails if one moves quietly.

**"Merge when green" did not answer the wording question.** It is still open, and it is one decision that clears all
fifteen rows at once: who decides the wording when a sibling takes a full stop off a help sentence, puts an exclamation
mark on a refusal or takes one off, or changes a capital inside a label.

## State

| | |
| --- | --- |
| guard | `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php`, **19 tests / 231 assertions** |
| ceiling | `SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE` = **44** |
| floor | `SPELLINGS_THE_CENSUS_MUST_STILL_FIND` = **25** |
| actionable | **28 keys in seven families** |
| held | 15 wording rows + `LIVE` |

Family breakdown of the 44, keys/sites/files: 0/7→4/7 **10/10/6 (held)**; 1/7→5/7 7/17/12; 0/7→2/7 6/14/13; 2/7→3/7
6/11/10; 0/7→3/7 **5/7/7 (held)**; 0/7→1/7 4/11/10; 3/7→4/7 3/10/8; 1/7→4/7 1/2/2; 2/7→4/7 1/1/1; 2/7→5/7 **1/3/3
(`LIVE`, held)**.

## The first executable next step

Card #323: **own 1/7 → 5/7, 7 keys / 17 call sites / 12 files** — the widest of the 28 actionable keys.

```
cd /home/user/lavkoo
sed -i 's/count($now) !== 0 || count($then) !== 3/count($now) !== 1 || count($then) !== 5/' \
  /tmp/claude-0/s/246064219848/scratchpad/fam321.php
php /tmp/claude-0/s/246064219848/scratchpad/fam321.php
```

That prints the family's keys, sites and files, and which locales each key gains. Then: split SAFE from HELD by whether
the sibling leaves the English reader's text byte-identical, scan, rewrite with `rewrite321.py` pointed at a new tight
file, prove the tooth, run the focused net, commit, push.

**A rewrite's scan has THREE parts.** (1) The old English text as a SUBSTRING across every corrected pair of every
family at once — a KEY scan drowns at 8,325 hits. (2) The keys as quoted literals in `tests/` and `Modules/*/tests`.
(3) **The touched files by path AND basename.** The third was learnt on the thirteenth pass: moving
`Invalid_withdraw_request` closed a v2/v3 asymmetry and made two lines of
`tests/Unit/Ci/EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest.php` stale, and the quoted-literal scan missed it
because the key sits inside a longer double-quoted census key. When a register line goes stale that way, **delete it in
the same commit** — that register's own failure message says so.

**Do not go hunting for a bug in `readsTheSameToAnEnglishReader`.** It strips a trailing `.!?:;,…` and lowercases BY
DESIGN, with the reason in its own comment. It PROPOSES rows this programme then HOLDS on a stricter byte test.

## Gates, in this order, every commit

Revision-based, so **commit first, then gate**:

```
php scripts/ci/leak-guard.php --base=origin/main
php scripts/ci/arabic-review-guard.php --base=origin/main
php scripts/ci/language-files-unchanged.php
git diff --name-only origin/main...HEAD | php scripts/ci/documentation-only-change.php
```

`language-files-unchanged.php` takes no base argument and scans the WORKING TREE. `documentation-only-change.php` takes
paths on argv or stdin, **not** `--base=`.

## Standing

Never force-push, never `reset --hard`, never touch `resources/lang`. A push cancels the run in flight with about ten
minutes' delay — that is deferred coverage, not lost coverage, since the new head contains everything the cancelled head
had, and unpushed work on a reclaimable container is the larger risk. `gh api .../actions/jobs/{id}/logs` returns text
spanning more than one job: find the single `There were N failures:` header and take only the lines from there to the
`Tests: …` tally.
