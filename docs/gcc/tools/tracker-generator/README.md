# The tracker generator

`MASTER_IMPLEMENTATION_TRACKER.md`, `tracker/*.md` and `PR_LEDGER.md` were **generated** from this directory. It lived only in the scratch space of one session until 2026-11-18, and was published so that any session could regenerate them.

## DO NOT RUN THIS AGAINST THE PUBLISHED FILES

**Measured on 2026-12-17, by running it and then restoring the files from `HEAD`.** `python3 gen_main.py ../.. 2026-11-23` completes without error and writes the state of **2026-11-23** over whatever is there:

| | the published tracker | what the generator writes |
|---|---:|---:|
| requirements | 359 | 359 |
| acceptance criteria | 1,766 | 1,753 |
| MET | 1,613 | 867 |
| CODED | 86 | 377 |
| WITHDRAWN | 9 | 0 |

The published count is 1,766 and not 1,775 because nine criteria are WITHDRAWN on the owner's decision of 2026-12-19: see
[`../../DECISIONS.md`](../../DECISIONS.md). The generator knows nothing of that mark either.

So it no longer reproduces the published files, byte for byte or otherwise: **it rolls the tracker back four weeks, and it does so silently.** The sentence that used to stand here said it reproduced them, which is how one session came to run it and have to restore 16 files.

The reason is not a defect in the generator. Every criterion raised since its last run was raised by **editing `tracker/*.md` directly**, each with its date, its head and its CI citation — `grep -c 'RAISED MISSING -> MET' docs/gcc/tracker/*.md` finds them, and none of that text is in `data/` or in `gen_main.py`. Four weeks of corrections live only in the published files.

**So the published `tracker/*.md` files are the source of truth now, and they are edited by hand.** Write a correction into the card, dated, with the head and the proof, as every correction since 2026-11-24 does. This directory is kept as the record of how the 2026-11-23 assessment was produced, and for `batch_measure.py`, which only reads. Re-adopting it as the generator means first carrying four weeks of hand corrections into `data/` and `gen_main.py` and proving the output matches the published files — that is a piece of work, not a step.

`tests/Unit/Ci/TheTrackerGeneratorIsNotTheTrackersSourceAnyMoreTest` keeps the four figures above honest: it counts the published tracker and fails when this page's figures stop matching it.

## What is here

| File | Role |
|---|---|
| `data/` | The inputs, as plain files so that the leak guard can read them (an archive is refused): `data/journals/wf_*/journal.jsonl` (the assessor and verifier results of the master-tracker workflows), `data/context.json` (the numbers and sentences of sections 9 and 10) and `data/lavkoo-pulls.json` (the pull request index the ledger reads). |
| `gen_tracker.py` | Loads the journals, applies the verifiers' corrections, checks every cited blob with `git show`. |
| `gen_main.py` | **The state of the work.** `CRITERIA`, `UPDATES`, `NEXT_CURRENT`, `EXTRA_LINKS` and `OVERRIDES` say, per requirement and criterion, what the draft pull requests did, its state (MET, CODED, MISSING) and the CI evidence. Everything that moved after the assessors read the trees is here. Writes the tracker. |
| `gen_pr_ledger.py` | Writes `PR_LEDGER.md` from `data/lavkoo-pulls.json` and the requirements that name each pull request. |
| `batch_measure.py` | Compares the criteria of the working copy with a published ref: `python3 batch_measure.py <repo-root> [BASE_REF]` prints the moves (MISSING to CODED, CODED to MET, ...) and the totals. |

## Run it

**`gen_main.py` and `gen_pr_ledger.py` write over the published files with the 2026-11-23 state. Read the section above before you run either.** To see what they would write without losing anything, write it somewhere else:

```bash
cd docs/gcc/tools/tracker-generator
export GCC_REPOS_ROOT=/home/user  # the directory that holds the clones lavkoo, lavkooapp, lavkooappseller (for the evidence check)
mkdir -p /tmp/tracker-as-of-2026-11-23/tracker
python3 gen_main.py /tmp/tracker-as-of-2026-11-23 2026-11-23   # NOT ../..
```

`batch_measure.py` only reads, and is safe:

```bash
python3 batch_measure.py ../../../.. origin/main   # what moved against a published ref
```

If one of them is run against `../..` by mistake, nothing is lost as long as the tree was clean: restore each file it touched with `git show HEAD:<path> > <path>` (`git status --porcelain` lists them; there were 16 on 2026-12-17) and re-count with the snippet in `TheFinalCompletionDashboardIsWhatItsToolProducesTest`.

`GCC_TRACKER_DATA` overrides the place of `data/`. Keep the data as plain files: the leak guard refuses an archive, and refuses nothing it can read. The evidence check reads blobs of the three clones at the refs the criteria name, so those refs must be fetched; a ref that is not there is reported as an evidence failure, not hidden.

## Rules for editing `gen_main.py`

**These are the rules as they stood while this was the generator.** They still describe how a criterion earns MET, which is the part that matters, and the first two apply to a correction written into `tracker/*.md` by hand just as they did here. The mechanical ones below (`CRITERIA`, `data/context.json`) apply only if this directory is ever re-adopted as the generator.

- **A criterion is MET only with a successful proof on the correct head**: a named test or job, run on that head, read job by job. A pull request body, a local run or a job that does not cover the behaviour is CODED at best.
- **The index of a criterion is its position in the requirement's list in the tracker text**; check it against the generated card before writing it (an index was wrong more than once).
- Add a block before `def apply_override`. Use `CRITERIA.setdefault(id, {}).update({...})` or `CRITERIA[id][index] = (...)`; never reassign `CRITERIA`. `_NOT_READ` removes the words "CI not read" from a text when evidence is added.
- When pull requests are added, add them to `data/context.json` (`lavkoo_prs`) and to `data/lavkoo-pulls.json`.
- Never record an approval by Claude or by CI in the review state; a review is recorded only for a named person who wrote it.
