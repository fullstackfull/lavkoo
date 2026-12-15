# Round 21, twelfth pass — the five rows of the 0/7 family the English can afford, and the ten it cannot

**Written** 2026-12-15 05:58 UTC. **Branch** `claude/r21-the-record-names-the-head-it-merged`.
**Draft PR** [230](https://github.com/fullstackfull/lavkoo/pull/230). **`origin/main`** `1a47e320`.

## The head

| where | SHA | how to read it |
| --- | --- | --- |
| local | the commit this handoff is committed into | `git rev-parse HEAD` |
| GitHub | the same, after the push this handoff is part of | `gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged --jq .object.sha` |

Before this push the two differed on purpose: GitHub held `5c6eb0cc` (the eleventh pass's handoff) and the local
branch held `517a5772` on top of it, the twelfth pass's code, committed and gate-green but deliberately unpushed so
that the run it starts would be the run of a head carrying its record too. **Check both commands agree before
believing this file.** The branch is 25 commits ahead of `main` with this handoff on it.

| commit | what it is | pushed before this handoff |
| --- | --- | --- |
| `5c6eb0cc` | the eleventh pass's handoff | yes |
| `517a5772` | the twelfth pass's code: five keys moved, ten pinned | **no** |
| this one | the twelfth pass's record and this handoff | **no** |

## What this pass did

The family at own 0/7 → 4/7 was the second-largest of the 54 keys the census reported: **15 keys / 20 call sites / 13
files**. Measured twice, a pass apart, identical both times.

**Five were corrected, over 10 call sites in 7 files** — the five whose sibling leaves the English reader's text
byte-identical:

| asked | sibling | sites | readers gained |
| --- | --- | --- | --- |
| `public` | `Public` | 5 | sa, bd, in, ks |
| `reCAPTCHA` | `ReCAPTCHA` | 2 | sa, ae, in, ks |
| `Currency_code_is_required` | `currency_code_is_required` | 1 | sa, ae, bd, in |
| `Currency_name_is_required` | `currency_name_is_required` | 1 | sa, ae, bd, in |
| `Currency_symbol_is_required` | `currency_symbol_is_required` | 1 | sa, ae, bd, in |

The seven files: the four telemetry developer views and `monitoring/sections/apis.blade.php` (the five `public`
sites), `_3rd-party-recaptcha-setup.blade.php` (both `reCAPTCHA` sites), and
`app/Http/Requests/Admin/CurrencyAddRequest.php` (the three `required` messages).

The census fell **54 → 49 keys, 109 → 99 sites, 83 → 76 files**. Keys no longer reported: exactly those five. Keys
newly reported: none. Ceiling `SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE` 54 → 49; floor
`SPELLINGS_THE_CENSUS_MUST_STILL_FIND` 35 → 30.

## The correction this pass turned on, which the next session must not undo

The card as first written said the other ten slipped through a **gap** in `readsTheSameToAnEnglishReader`. Reading the
clause showed the opposite. It strips a trailing `.!?:;,…` and lowercases before comparing, deliberately and with the
reason in its own comment; what it refuses is surrounding whitespace and a changed FIRST letter. **It reports these
ten on purpose. Do not go looking for a bug in it.** That correction is now carried in three places: the guard's
docblock, the commit message of `517a5772`, and `docs/gcc/EXECUTION_STATE.md`.

## The owner's question, which is the point of this pass

Ten rows are **not moved**, because the sibling changes what an English reader sees:

| asked | sibling | the English reader's change |
| --- | --- | --- |
| `if_the_app_is_not_installed_…_app_store.` | without the stop | loses a full stop |
| `on_this_page_you_can_configure_…_and_ios.` | without the stop | loses a full stop |
| `please_provide_correct_app_identifiers_…_redirection.` | without the stop | loses a full stop |
| `this_setup_ensures_smooth_app_opening_…_platforms.` | without the stop | loses a full stop |
| `discount_can_not_be_more_or_equal_to_the_price` | `…_the_price!` | gains an exclamation mark |
| `write_something` | `Write_Something...` | `Write something` → `Write Something...` |
| `Error_Logs` | `error_logs` | `Error Logs` → `Error logs` |
| `Social_Media_Links` | `Social_media_links` | `Social Media Links` → `Social media links` |
| `go_to_Apple_configuration` | `Go_to_Apple_Configuration` | `Go to Apple configuration` → `Go to Apple Configuration` |
| `identify_Number` | `identify_number` | `Identify Number` → `Identify number` |

None of that is a translator's decision and none is a branch's. The ten stay in the census, counted in the ceiling,
pinned in `SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES`, under
`test_the_ten_spellings_whose_sibling_would_change_the_english_are_still_asked_for_as_they_are`, which fails if a
later increment moves one quietly. Same PRESENT-not-ABSENT shape as `LIVE` in the eleventh pass.

**So eleven of the 49 keys the census still reports are rows this programme has decided not to move.** The actionable
remainder is **38 keys in eight families**. A session reading only the ceiling will overcount the backlog by eleven.

## Completed, with evidence

- `517a5772` carries eight changed files: the guard, five Blade views, one Blade partial and one request class.
- The rewriter reported `files changed: 7`, `sites rewritten: 10`, `keys placed: 5 of 5`, both refusal lists empty;
  `php -l` over the seven returned 0 syntax failures.
- Guard: **19 tests / 221 assertions**, 0 failures (was 18 / 206).
- **Tooth proved.** Reverting `CurrencyAddRequest.php` to the old spelling made the guard fail with
  `'Currency_code_is_required' is being asked for again where 'currency_code_is_required' is the spelling translators
  wrote for more readers; this call was corrected once already` at 19 tests / 216 assertions / 1 failure. Restored,
  `md5sum -c` passed and the guard returned to 221 assertions.
- `tests/Feature/Currency tests/Unit/Localization tests/Feature/Localization tests/Fixtures/LanguageFileGuard`:
  **103 tests / 570 assertions**, green.
- **Four gates green on `517a5772`**: `leak-guard` — nothing that looks like a secret or personal data was added;
  `arabic-review-guard` — every Arabic line this change adds is on the reader's list; `language-files-unchanged` —
  the run left `resources/lang` exactly as it was; `documentation-only-change` — `false`.
- **Nothing under `resources/lang` was touched**, checked before and after every run.
- The scan that the eleventh pass's lesson demands was run BEFORE the rewrite, not after: the five keys as quoted
  literals across `tests/` and `Modules/*/tests` (only `public` hit, all noise), no test naming the three view paths,
  and the one test naming `CurrencyAddRequest` asserts `->errors()->keys()` — field names, not message text.

## Not verified yet

- **The CI run of this head.** The last completed run, **49459756667 on `5c6eb0cc`**, finished
  `failure=1 skipped=2 success=62` with **nothing cancelled** — the first clean read-out of round 21 — and its one red
  is `Deployment overlay (artifact, deploys nothing)`, the known acceptable one. The head this handoff is committed
  into has not been run.
- The focused local net over `tests/Unit/Architecture tests/Feature/Security tests/Unit/Localization
  tests/Feature/Localization tests/Fixtures/LanguageFileGuard tests/Feature/Currency` was still running when this was
  written. Its log: `/tmp/claude-0/s/246064219848/scratchpad/r21-320-net.log`, ending at `EXIT=`.

## Missing work, named exactly

The eight actionable families of the 38 keys that remain, widest first:

| own → sibling | keys | sites | files |
| --- | --- | --- | --- |
| 0/7 → 3/7 | 10 | 20 | 16 |
| 1/7 → 5/7 | 7 | 17 | 12 |
| 0/7 → 2/7 | 6 | 14 | 13 |
| 2/7 → 3/7 | 6 | 11 | 10 |
| 0/7 → 1/7 | 4 | 11 | 10 |
| 3/7 → 4/7 | 3 | 10 | 8 |
| 1/7 → 4/7 | 1 | 2 | 2 |
| 2/7 → 4/7 | 1 | 1 | 1 |

Plus the two held groups, which are NOT work: 0/7 → 4/7 (the ten above, 10 sites in 6 files) and 2/7 → 5/7 (`LIVE`,
3 sites in 3 files).

## The first next step, executable as written

```bash
cd /home/user/lavkoo
git rev-parse HEAD
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged --jq .object.sha
```

If they agree, read the run this push started, and only then take the next family:

```bash
gh api "repos/fullstackfull/lavkoo/actions/runs?branch=claude/r21-the-record-names-the-head-it-merged&per_page=5" \
  --jq '.workflow_runs[] | "\(.id) \(.head_sha[0:8]) \(.status) \(.conclusion)"'
```

The next family is **own 0/7 → 3/7, 10 keys / 20 sites / 16 files**. Measure it with the same reflection harness
(`newInstanceWithoutConstructor()` on the guard, `setAccessible(true)` on `keysTheSourceAsksFor`,
`textsEveryLocaleHolds`, `spellingsThatCostAReaderTheirOwnLanguage`), split it the way this pass split its own —
the rows whose English is byte-identical move, the rest are named — scan the OLD English text as a SUBSTRING across
every corrected pair before committing, then commit, run the four gates on the commit, and record the pass.

**A push cancels the run in flight, with about ten minutes' delay**: a run read fifteen seconds after a push still
shows its jobs `running` and is cancelled all the same. Five runs of this round were lost that way. Push once per
pass, with the record in the same push, and wait for the read-out.

## The merge question, still open

Round 21 is 25 verified commits in draft PR
[230](https://github.com/fullstackfull/lavkoo/pull/230). `docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md` line 45 forbids
a session merging into `main`, and `docs/gcc/OWNER_DECISION_REGISTER.md` holds no pre-approval (grepped
case-insensitively for `pre-approv|preapprov|standing approval`: 0 hits). **Does the owner want round 21 merged into
`main` once CI is green, or kept as a draft?** Asked and unanswered since the eighth pass.
