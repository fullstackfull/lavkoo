# Round 20, sixth pass — the five throttle figures are checked, and the overlay finding is corrected

**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Draft PR:** 229 (base `main`, subscribed)
**Verified head:** read back below from `gh api .../git/ref/heads/...`, equal to local at the time of writing.
**`main` of record:** `47b612a9` (round 19, PR 228, merged 2026-12-13).

---

## What this pass did

### 1. Corrected a finding the pass before it had already pushed (`027eb184`)

The fifth pass recorded, in `EXECUTION_STATE.md` and in its own handoff addendum, that
`Deployment overlay (artifact, deploys nothing)` skips on a documentation-only head **because** `ci.yml:195` gates "the five
deployment jobs" on `documentation_only != 'true'`, and called that a mechanical confirmation. **Both halves were wrong.**

- Line 195 gates the **test** matrix, and six further test jobs (636, 795, 930, 999, 1084, 1160). No deployment job reads
  `documentation_only`.
- The overlay's only condition is `ci.yml:574`, `if: github.event_name == 'pull_request'`. So are `Saudi baseline
  expectations unchanged` (435) and `What this change asks of a deployment` (615); the other two of the supposed five are
  gated on dispatch inputs (493, 525).
- **One commit settles it.** `eec99f39` has two runs: `workflow_dispatch` 49215386150 **skipped** the overlay, and
  `pull_request` 49215351895, same sha and same tree, **ran it and it failed**. A commit cannot be documentation-only in one
  run and code-bearing in the other.
- And it could not have applied anyway: the `decide` job sets `BASE: github.event.pull_request.base.sha` — main, not the
  commit's parent — so every head of this branch reads as code-bearing, and a non-pull-request event prints
  `documentation_only=false` outright.

The matrix figures were corrected in the same commit. **68 / 27 / 5 / 0 came from `/commits/{sha}/check-runs`**, which
answers `filter=latest` — one check run per *name*, by recency, across BOTH of the commit's suites. That blend belongs to no
run and is why a failure that is on the sha did not appear in it. Per run, from `/actions/runs/{id}/jobs`:

| run | event | success | cancelled | skipped | failure |
| --- | --- | --- | --- | --- | --- |
| 49215386150 | `workflow_dispatch` | **60** (28 MariaDB 11.4.2, 23 MySQL 8, 4 SQLite, 5 meta-guards) | 0 | 5 | **0** |
| 49215351895 | `pull_request` | 23 | 39 | 2 | 1 (the overlay) |

What survives unchanged: **both real engines ran this branch's code and passed**, on the one head left alone long enough.

### 2. Card #287 — the five throttle figures, checked as the screen already says they are

See `EXECUTION_STATE.md`, "Round 20, sixth pass", for the measurements. In short: `updateOtpSetup` wrote five security
settings from a plain `Request`; a word stored in any of them stops the OTP attempt block being reached, and a negative is a
block length that has already run out. `OtpSetupRequest` now applies the form's own `required` and `min="0"`, with `integer`
/ `numeric` so that `min` measures a figure and not a string. 25 tests, 35 assertions, five teeth.

**Reported, not changed:** with the figure at `0` — which the 14.0 update seeds and which the screen posts back on a plain
Save — the resend gate reads every row as unblocked and the attempt block is never reached. Pinned as characterisation, for
the reason the earlier pass gave for the adjacent window gap. The decision is named as #287's next task.

### 3. Card #283's CI read is in flight

`workflow_dispatch` run **49244038982** was dispatched on `027eb184`, the first head carrying the code of cards #284, #285
and #286. Dispatch runs are never cancelled (`cancel-in-progress: ${{ github.event_name == 'pull_request' }}`, ci.yml:27),
so this one survives the next push — which is the whole reason it was dispatched rather than read off the pull-request run.

---

## What is NOT done

- #283 stays open until run 49244038982 concludes and is read.
- #287's next task — whether `0` means "off" or is refused — is the owner's decision, not a session's.
- Four of the five `*_is_required` keys have no `sa` text. They are now sent by the server, so a Saudi operator sees the
  humanised key. Fixing it means Arabic text and a regenerated `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md`.

---

## Verified head

```
$ gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
86bf2f6de90552423911188cee5608aaadfe9217
```

Equal to local at the time of writing, 67 commits ahead of `origin/main`, working tree clean. The commit before it,
`027eb184`, carries the overlay correction; `86bf2f6d` carries card #287's code.

## Runs taken for this pass

| what | result |
| --- | --- |
| `TheOtpThrottleFiguresAreCheckedTest` | 25 tests, 35 assertions, 0 failures |
| the OTP and admin-route families (10 files) + `tests/Unit/Security` | 314 tests, 1,251 assertions, 0 failures, 35.8 s |
| `tests/Unit/Architecture` | 560 tests, 2,346 assertions, 0 failures, 150 skipped |
| four gates on `027eb184` and on `86bf2f6d` | leak-guard 0, arabic-review-guard 0, documentation-only `false`, language-files-unchanged 0 |
| `build_migration_register.php` | 191 lines, no drift |

**The whole `tests/Feature/Security` + `tests/Unit/Security` net was STARTED and STOPPED, not completed.** It is 5,057 tests
and reached 305 in eight minutes, which projects past two hours; the chunk is `security-and-permissions` in
`scripts/ci/gate-chunks-real-engine.txt` and CI takes it on every head, so the wide net is being taken by run 49244038982
rather than locally. The kill stranded nothing in `resources/lang` — the tree was checked immediately afterwards and held
only this pass's own files. Said here plainly because a stopped run is not a passed one.

## First executable next step

```bash
cd /home/user/lavkoo && gh api "repos/fullstackfull/lavkoo/actions/runs/49244038982/jobs?per_page=100" \
  --jq '[.jobs[] | .conclusion // .status] | group_by(.) | map({(.[0]): length}) | add'
```

That is card #283's read, on `027eb184` — the first head carrying #284, #285 and #286. If it is still mostly queued, do not
wait on it: pick the next card and keep the pushes coming, as this pass did.
