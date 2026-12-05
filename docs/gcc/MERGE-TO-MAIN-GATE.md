# Merging `gcc/r14-integration` into `main` — the owner's nine steps, and what each one reads

**Status: steps 1 to 6 are done and recorded below. Step 7 (the full test set on the fixed SHA) is running; steps 8 and 9 follow it.**
Nothing here deploys. `main` is not a server: a merge into it is a merge, and the release conditions stay in
`docs/gcc/LAUNCH-CLOSURE.md` and in G0.

The owner's authorization sets out the order: read every open pull request, derive the dependency order, do not merge a stacked
branch twice, combine in integration branches, verify conflict-free, run the minimum build / security / money checks, run the full
final test set **on a fixed SHA**, merge, verify `main`.

## 1 and 2. Every open pull request, and the order they depend on each other in

| repository | open PRs | all heads are ancestors of `gcc/r14-integration` |
|---|---|---|
| `fullstackfull/lavkoo` | 46 | yes |
| `fullstackfull/lavkooapp` | 7 | yes |
| `fullstackfull/lavkooappseller` | 3 | yes |

Read on 2026-12-05 from `gh api .../pulls?state=open` and checked one head at a time with
`git merge-base --is-ancestor <head> gcc/r14-integration`, not from memory. Because every head is already an ANCESTOR of the
integration branch, the dependency order is the order they were merged in and is recorded in the branch's own history
(`git log --merges`); there is nothing left to order.

## 3. No stacked branch merged twice

A head that is an ancestor cannot be merged again: `git merge` on it is a no-op. The integration branch holds one merge commit per
head, and the branches that were stacked on each other (the r13 series) contributed their own commits once, through the merge of
the branch that carried them.

## 4 and 5. Combined, and conflict-free

The combining was done on `gcc/r14-integration` in each repository; conflicts were resolved when each head was merged and the
repairs are their own commits (`c7eef0cf` -- "Repair what the branches meeting broke: a duplicate column and five fixture types"
-- is the clearest of them). The branch is **1163 commits ahead of `main` and 0 behind it**, so the merge into `main` is a
fast-forward and cannot conflict.

| repository | integration head | behind `main` |
|---|---|---|
| `fullstackfull/lavkoo` | see "the fixed SHA" below | 0 |
| `fullstackfull/lavkooapp` | `d04e67c` | 0 |
| `fullstackfull/lavkooappseller` | `694e74a` | 0 |

## 6. The minimum build, security and money checks

The three non-test gates of `.github/workflows/ci.yml`, run locally over the whole `main`..integration diff because GitHub Actions
on this account has 16 runs queued and **0 in progress** (12+ hours, while githubstatus reports Actions operational), so no head
can get a verdict there:

| check | command | result |
|---|---|---|
| every PHP file we own parses | `find app routes config database tests bootstrap Modules scripts -name '*.php' ... php -l` | **5316 files, no syntax errors** |
| no secret or personal data added | `php scripts/ci/leak-guard.php --base=origin/main` | **nothing that looks like a secret or personal data was added** |
| Saudi baseline expectations unchanged | `bash .github/scripts/saudi-baseline-guard.sh` | **no existing golden answer is modified or deleted** |

The fourth gate, `Deployment overlay (artifact, deploys nothing)`, is red on nearly every head and is **working as designed**: it
measures the release against the commit the pilot server runs (`698aa1e`, 2026-11-06) and reports the whole accumulated backlog,
identically for every pull request. `overlay-signal` ("What this change asks of a deployment") is the job that answers the
per-change question. See `docs/gcc/OWNER_DECISION_REGISTER.md`, section 0, row 12.

## 7. The full test set on a fixed SHA

To be filled in when the two runs end: the SQLite suite (~25.2k tests) and the MariaDB suite, both on the SHA named below and
neither re-run after it.

## 8 and 9. The merge, and reading `main` back

To follow step 7. `main` is unprotected (recorded as DR-4), so the merge is a push; it is still made as a merge of the integration
branch and not as a force-push or a history rewrite, both of which stay forbidden.
