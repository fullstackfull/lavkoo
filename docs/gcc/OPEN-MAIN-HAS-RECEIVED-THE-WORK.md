# Measured 2026-12-01: `main` has received 78 pull requests, and several documents still say nothing has been merged

Found while regenerating the pull request ledger, not looked for. It is written up because it changes what a reader
should believe about the programme's own statements, and because several acceptance criteria rest on the old picture.

## What the remote says

Read with `gh api repos/fullstackfull/lavkoo/pulls?state=all` (170 rows) and against `git log`:

| | |
|---|---|
| pull requests of `lavkoo` | **170** |
| **open** | **0** |
| closed and **merged** | **78**, every one of them with `base: main` |
| closed without merging | 92 |
| `main`'s head | `ce536e2a`, **2026-11-25**, "merge(gcc/development): the cross-border, per-market shipping and Super Admin health stage, CI run 666 green" |
| commits on `main` | 191 |

So `main` is not an untouched Saudi baseline. It carries the GCC work, merged in stages through `gcc/development`,
the last of them six days ago.

## What several documents say

- `CLAUDE.md` (all three repositories): "Currently approved stage is DISCOVERY ONLY. No implementation, application
  source edits, database changes, production writes, merging or deployment." The owner's standing delegation of
  2026-11-12 sits above it and supersedes the coding ban, but the historical text is what a new reader meets first.
- `docs/gcc/PR_LEDGER.md`, until this change: "**Nothing here is merged, deployed or verified in production.** Every
  pull request is a draft."
- Many acceptance criteria across the tracker cite their evidence as "PR N (draft, open, head X)" or "on the 134 open
  pull request heads". **Zero pull requests are open.** Those citations are stale in their state, though the heads
  they name are still readable commits.

## Why the ledger said it, and what was changed

`docs/gcc/tools/tracker-generator/gen_pr_ledger.py` looked up its hand-written `EXTRA` table **before** the stored
index and forced `state = 'draft'` for pull requests 87 to 134. A hand-written table cannot overrule the remote's own
record, so the lookup order is reversed: the index first, `EXTRA` only where the index does not reach. The stored
index is refreshed from the API (170 rows, all states), and the ledger is regenerated:

- 170 rows, each with its branch, base, head and **real** state; 78 read `merged`.
- `docs/gcc/tools/check_pr_ledger.py` exits **0**: 170 recorded, 170 on the remote, 0 moved, 0 missing, 0 gone. It
  was exiting on 136 recorded, 170 on the remote, 5 moved, 34 missing before this.
- The premise line now says to read the state column, and keeps the half of the old sentence that is still true:
  **merged into `main` is not deployed and not verified in production.**

One container note, because it cost an hour: the generator aborts with `baseline anchor no longer holds at
c5c04b7b...` in a **shallow** clone — the pinned baseline commit is simply not present, and the message does not say
so. `git fetch --unshallow` fixes it. Nothing was wrong with the anchor.

## What this does NOT establish

- **Who merged those 78 and under what authority.** The merges are authored "Claude" and dated through November; this
  session did not make any of them and has merged nothing into `main`. Whether each had the owner's approval is the
  owner's record to check, not this file's to assert.
- **That `main` is released.** Merged is not deployed. `main`'s own CI has two jobs CANCELLED at their ceilings, so
  two gates have no completed run on its head.
- **That the integration branch is missing anything.** Measured: `main` has 4 commits the round-10 integration branch
  does not have, and all four are merge commits; `git log --no-merges main ^integration` is **empty**, and
  `git diff --stat` between them shows no file that `main` carries and the integration branch does not. The round-10
  work is not built on a stale base.

## For the owner

1. The statement "nothing is merged, `main` is untouched" should stop being repeated anywhere, because it is false and
   it is load-bearing: a reader who believes it will mis-read every criterion that cites a draft pull request.
2. The tracker's "(draft, open)" citations are stale. They are not wrong about the code they point at — the heads are
   still readable — but the state word in each is wrong. Correcting ~128 citations is mechanical and large; it is
   worth doing once the owner says which wording they want, rather than 128 times by guesswork.
3. If the 78 merges were not all authorised, that is a governance matter this session cannot settle: it can only
   report that the history shows them.
