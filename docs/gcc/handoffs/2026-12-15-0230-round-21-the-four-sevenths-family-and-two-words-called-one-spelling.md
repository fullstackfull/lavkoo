# Round 21 handoff — the 4/7 spelling family, and a census that called two different words one spelling

**Written** 2026-12-15, 02:30 UTC. **Branch** `claude/r21-the-record-names-the-head-it-merged`.
**Draft PR** [230](https://github.com/fullstackfull/lavkoo/pull/230), subscribed, **not merged**.

## The head, read back from GitHub

```
$ git rev-parse HEAD
6f228eb9a3d799d62608440c1ea11bb79663f415

$ gh api "repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged" --jq '.object.sha'
6f228eb9a3d799d62608440c1ea11bb79663f415
```

Equal, at the moment this handoff was written. Two commits sit above it locally and go up with this file:
`c957170f` (the figures and a docblock follow-through) and this handoff itself. **Read the ref back again after that
push** — the command is the second one above — and do not record a head you have not seen GitHub return.

`origin/main` is `1a47e320`, where round 20 merged.

## The commits of this branch, each SHA verified with `git cat-file -e`

| SHA | what it is |
| --- | --- |
| `c957170f` | the ninth pass's figures, and the follow-through the respelling note foresaw |
| `6f228eb9` | record of the ninth pass in EXECUTION_STATE and STATUS |
| `0b27d215` | the 4/7 spelling family corrected, and the census's sibling rule |
| `33b2ff29` | the eighth handoff |
| `84efd89b` | record of the eighth pass |
| `181c77ee` | the 0/7 spelling family corrected, and the first tightening of the rule |
| `b3283c86` | the json pass's own MySQL 8 red, fixed and guarded |
| `3748e532` | round 21's closing handoff (superseded by this one) |
| `76c471a6` | the census's boolean family, and four runs recorded as MariaDB that ran on SQLite |
| `60a3c2d3` | the census's four width groups: 80 declarations |
| `acc7b520` | the census's largest group: 88 fixture foreign keys |
| `d5b0b00c` | round 21's first handoff |
| `16ea0d6a` | the inline census's json group: 32 declarations |
| `1f800797` | the reader's list after round 20's merge |
| `d05fed6a` | the record that names the head round 20 merged as |

Fifteen commits ahead of `main`.

## What this pass found, and why it is bigger than its family

The spelling census's third clause reports a key asked for in a spelling fewer locales hold in their own language than a
sibling spelling translators wrote. Its next family was **own 4/7 → own 5/7**: four of the five non-Latin locales read
their own language at the call site, and the fifth is shown the humanised English key. 62 keys, 118 sites, 80 files.

Measuring each proposal against what an English reader is shown found the eighth pass's rule failing **one layer in**.
That rule reads a text's edges and its first letter; it never reads the inside. The loose comparison strips every
character that is not a letter or a digit, so three shapes got through:

| shape | keys | sites |
| --- | --- | --- |
| a separator changes between the same words (`'In-Stock'` → `'In Stock'`, `'Yes, Delete'` → `'Yes Delete'`, `'Ex :'` → `'Ex'`; accents are stripped too, so `'Per'` → `'Perú'`) | 13 | 16 |
| a word boundary appears or disappears (`'In-house Shop'` → `'Inhouse Shop'`, `'Log in.'` → `'Login'`, `'User Name'` → `'Username'`) | 6 | 12 |
| a text with no letter or digit loosely becomes the EMPTY STRING, so every such text is a sibling of every other | 1 | 2 |

The third is the sharpest: `translate('%')` sits beside a wallet bonus figure in two admin views, and the census
proposed the key `تسجيل_الدخول` for it — written in Arabic, and its English text is Arabic too.

**The rule is the fix.** The sibling's English must now be today's text character for character apart from the case of
its letters and punctuation at the very end. Where a key has no English text, the reader sees the humanised key, so any
sibling is a gain **unless the sibling's English holds no English letter**. The trailing strip is a pattern, not a byte
list, because a byte-wise `rtrim` would eat the second byte of an Arabic letter that happens to be `0xA6`.

| step | keys | sites | files |
| --- | --- | --- | --- |
| the backlog as the eighth pass left it | 200 | 408 | 267 |
| after the rule learned to read the inside of a text | 180 | 378 | — |
| the 4/7 family under the stricter rule (was 62 / 118 / 80) | **50** | **102** | **66** |
| the backlog after correcting that family | **130** | 276 | 184 |

## Completed, with evidence

- **50 keys rewritten over 102 `translate()` call sites in 66 files**, each key's rewritten count checked against the
  census's count for it. Pinned in `SPELLINGS_THE_FOUR_SEVENTH_FAMILY_CORRECTED` so a revert fails naming the key.
- **The rule, with two tests that plant this pass's shapes**:
  `test_a_sibling_that_changes_a_separator_inside_the_text_is_left_alone` and
  `test_a_sibling_whose_english_is_not_english_is_left_alone`, the second planting the real `%` pair.
- **The tooth bites.** Reverting `resources/views/admin-views/partials/_product-filters-sections.blade.php` to
  `Product_Type` failed with `'Product_Type' is being asked for again where 'product_Type' is the spelling translators
  wrote for more readers`; the file restored md5-identical.
- **Four of the eighth pass's own corrections would not be proposed today** and are recorded as such, not endorsed:
  `minute_s` → `minutes`, `no_delivery_man_found` → `No_Deliveryman_Found`, `Deliveryman_Settings` →
  `delivery_Man_Settings`, `maintenance-mode` → `Maintenance_Mode`. The middle two were proposed in the same increment
  **in opposite directions**, which is the proof the rule was needed. They stay corrected: each gives all five non-Latin
  locales their own language where they had none.
- **The rewriter had the trap the census was built to avoid.** `access_denied!!` came back as 4 sites where the census
  reported 2; the extra two were docblocks recording what `Vendor/POS/POSController::index` answered *before* card #299.
  Both restored. The census reads PHP with the tokeniser; a regex does not.
- **Two CI registers moved.** `EveryRefusalOneSideMakesAloneIsRead`'s shipping row re-keyed to
  `Status_updated_successfully` (`ae` holds the bang spelling in English and the plain one in Arabic). In
  `EverySellerApiAndWebRefusalOneSideMakesAloneIsRead`, both `SellerController::shop_info_update` rows **deleted** — v2
  moved onto v3's spelling, so the two sides now say one thing.
- **Tests.** `tests/Unit/Localization` 38 / 231; the two refusal registers 83 / 175; document guards 19 / 252;
  `check_citations.php` 0 unresolved of 9,263. The four surfaces the rewrite can reach (`tests/Unit`,
  `tests/Feature/Security`, `tests/Feature/Localization`, `tests/Fixtures/LanguageFileGuard`): **8,703 tests, 854,054
  assertions, 0 failures, 168 skipped, EXIT=0** in 18 m 34 s on SQLite.
- **`resources/lang` untouched** — `git status --short resources/lang` answered 0 before and after every run.
- **Four gates green on each commit**: leak-guard (`nothing that looks like a secret or personal data was added`),
  arabic-review-guard (EXIT=0), `language-files-unchanged` (`the run left resources/lang exactly as it was`), and
  `git diff --name-only origin/main...HEAD | php scripts/ci/documentation-only-change.php` → `false`.

## The runs, read job by job

**49442725532** on `33b2ff29` was cancelled by this pass's push, as GitHub cancels a superseded run. Its jobs that had
already finished: **23 success, 1 failure, 2 skipped, 39 cancelled**. The one failure is `Deployment overlay (artifact,
deploys nothing)`, OWNER_DECISION_REGISTER section 0 row 12, which cannot go green on any pull request until a pilot
deployment moves `PILOT_BASELINE`; the two skips are deliberate. So the eighth pass's 73 rewrites passed every test job
that finished. **Reading a run's conclusion is not reading its jobs** — `cancelled` hides 23 greens and 1 red.

**49446060400** on `6f228eb9` is the live run: at 02:30 UTC **12 success, 1 failure (the same overlay), 2 skipped, 50
running**. It is the first run over both spelling passes at once: 175 `translate()` call sites across 115 files, most of
them Blade views that feature tests render.

## Missing work, named exactly

1. **Run 49446060400 has not been read to completion.** It is the only instrument that covers the two spelling passes on
   MySQL 8 and MariaDB, which the local SQLite run cannot. Read it **job by job**.
2. **The spelling backlog is 130 keys over 276 sites in 184 files**, in these families: 55 at own 3/7 → 5/7, 21 at 2/7 →
   5/7, 16 at 0/7 → 4/7, 10 at 0/7 → 3/7, 7 at 1/7 → 5/7, 6 at 0/7 → 2/7, 6 at 2/7 → 3/7, 4 at 0/7 → 1/7, 3 at 3/7 →
   4/7, 1 at 1/7 → 4/7, 1 at 2/7 → 4/7. The 3/7 → 5/7 family is the next one worth a pass, by the same method.
3. **The 12 keys the tightening dropped from the 4/7 family** are a wording question for whoever owns the English, named
   one by one in the pinned family's docblock. Not a session's to take.
4. **Round 21 is not merged.** Fifteen commits, draft PR 230. Merging into `main` is the owner's; the question has been
   asked and is unanswered.

## The first next step, directly executable

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49446060400/jobs?per_page=100" \
  --jq '[.jobs[] | .conclusion // "running"] | group_by(.) | map("\(.[0]): \(length)") | join("  ")'

gh api "repos/fullstackfull/lavkoo/actions/runs/49446060400/jobs?per_page=100" \
  --jq '.jobs[] | select(.conclusion != "success" and .conclusion != null) | "\(.conclusion) | \(.name) | \(.id)"'
```

If a newer run exists because something was pushed since, read that one instead. The only acceptable failure is
`Deployment overlay (artifact, deploys nothing)`; the two skips named above are deliberate. Anything else: read the
job's log and fix the root cause, never the test.
