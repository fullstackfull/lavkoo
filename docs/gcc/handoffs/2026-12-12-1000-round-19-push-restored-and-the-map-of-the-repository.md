# Handoff — round 19: the push is restored, and the repository now carries its own map

Written 2026-12-12, after the owner's "RESUME DEVELOPMENT + INSTALL THREE TOOLS + SAVE
EVERYTHING TO GITHUB" instruction. Everything below was read back from GitHub, not from
this session's memory.

## 1. The last pushed commit, confirmed from GitHub

| | |
|---|---|
| Repository | `fullstackfull/lavkoo` |
| Branch | `gcc/r19-finish-the-remaining-code` |
| Last code commit | `5b2b4cc1007da73f10be59e8862d0b4559de0cd9`, then `e223b295` which corrects it |
| Confirmed with | `gh api repos/fullstackfull/lavkoo/git/ref/heads/gcc/r19-finish-the-remaining-code` |
| Remote HEAD | the commit that adds this handoff, the branch tip after the push that carries it |
| Pull request | [228](https://github.com/fullstackfull/lavkoo/pull/228), draft, base `main` |

The 403 that blocked every push since 8 December is gone. The push that cleared it was a
fast-forward, `8fcf0495..679bebc7`, 112 commits, no force and no history rewrite; the
graphify commits followed it. PR 228 read 146 commits and 535 changed files immediately after
the first push, and `origin/main...HEAD` is now 555 files, 50,024 insertions, 5,162 deletions.
Local HEAD and remote HEAD were compared character by character after each push.

Nothing is left unpushed. `git status` is clean.

## 2. The work that is finished

The two passes that were stranded locally are now on GitHub.

**`b9bb74f0` — the admin till and a seller's goods (pass 86).** Twenty-two Storefront
failures were not defects: five test worlds sold a seller's product at the admin till, which
the code refuses by design (task #193's rule). The worlds were corrected to build the
counter's goods under the till they sell at, through a new
`BuildsPosSaleWorld::theCountersGoodsBelongToTheShopOf($tillClass)`. One query-count pin
moved 26/25/26 → 25/26/26 on measured SQL. `docs/gcc/MIGRATION_REGISTER.md` was regenerated
because the new test files move its counts.

**`679bebc7` — a discount that is not a figure (pass 87).** Both product forms answered a
500 instead of a refusal when the posted discount was a word, because Laravel runs an
`after()` closure even when the field's own rules have already failed, and the closure
handed the word to `getDiscountAmount()`, which is typed `float`. A physical product with no
discount at all crashed the same way. Closed by one owner of the posted discount,
`app/Http/Requests/Concerns/ReadsThePostedDiscount.php`, which both forms now use in place
of six open-coded `getDiscountAmount()` calls, and by `discount_type => required|in:percent,flat`,
whose two messages reuse keys that already exist in all seven locales, so the change adds no
word and no Arabic line. The same pass made the preview-file read honest
(`$this->file('preview_file')`, not `$this['preview_file']`) and lower-cased the extension
before comparing it, so `payload.PHP` is refused where it was accepted.

**`5b2b4cc1` — the map of this repository.** The three tools the owner asked for are
installed, and the one that produces shareable files now has those files in the repository.

## 3. The three tools, and what each one actually does here

| Tool | State | Note |
|---|---|---|
| `cc-plugin-you-should-know@builtin` | enabled | `claude plugin list` shows it enabled. |
| `handoff@kha-marketplace` | installed (user scope), configured | Marketplace `KHAEntertainment/marketplace`; the plugin is pinned to `https://github.com/KHAEntertainment/handoff.git` at ref `v0.2.1`. `thresholdPercent` 80, `autoCompact` true. |
| `graphify` (`graphifyy` 0.9.129) | installed, built, committed | `uv tool install graphifyy`; the binary lands at `/root/.local/bin/graphify`, so a shell needs `export PATH="$HOME/.local/bin:$PATH"`. |

The handoff plugin's source was read before it was trusted: `hooks/hooks.json` is
`{ "modules": ["./register.ts"] }`, and `register.ts` watches how full the context is and
asks the agent to write a handoff, then queues a compaction. It touches no git, runs no
shell command and writes nothing itself. Its handoff path is `~/.claude/handoffs/<session>.md`,
**outside the repository**, so it dies with the container: a plugin handoff is not a
substitute for this file, and the repository handoff stays the deliverable.

## 4. The map, and how to use it

`graphify-out/` is 354 MB on disk and almost all of it is cache. What is committed is the
text half:

- `graphify-out/GRAPH_REPORT.md`, 269,437 bytes: 3,169 named communities, openable by a reader.
- `graphify-out/.graphify_labels.json` and its signature: the community names themselves, so a
  rebuild's `graphify cluster-only . --no-viz` reuses them instead of paying an LLM to invent
  them again.
- `graphify-out/.graphify_build.json`: nineteen bytes recording that the build was code-only.

**`graph.json` is NOT committed, and the reason is a gate, not its size.** The sequence, in
full, because the next session should not repeat it:

1. 123 MB raw is over GitHub's 100 MB file limit, so an archive is the only candidate.
2. One 6.7 MB `graph.json.gz` is reported by leak-guard as `binary-not-scanned`: the guard
   expands a `.gz` and subjects it to every content rule, but refuses one that expands past
   8 MB, and this expands to 123 MB. A file nobody read is not a file that is clean, and an
   allow entry for an unread 123 MB blob is the hole the guard's own comment warns about.
3. Nineteen parts of under 7 MB each answer that -- every byte then goes through the content
   rules, and leak-guard passes. Measured, and the restore was proved byte-exact with `cmp`.
4. But `arabic-review-guard` reads the whole branch as ONE diff with `--text`, and has its own
   8 MB budget. This branch's text diff is 3,901,370 bytes; the parts take it to 11,009,286,
   and the guard stops running rather than reporting anything. A gate that cannot run is worse
   than one that complains.

Making it run again means changing the gate, which is the owner's call. Two ways, both cheap:
leave `*.gz` out of that guard's diff -- leak-guard still expands and reads every byte, and
nothing in an archive is rendered to a customer -- or land the archive on `main` in a change of
its own, after which no later branch diff carries it. **Until the owner picks one, a session
rebuilds the map, which costs nothing:**

```
uv tool install graphifyy && export PATH="$HOME/.local/bin:$PATH"
graphify . --no-viz --code-only
```

AST only, no API key, no cost; `.graphifyignore` is in the repository, so the rebuild is the
narrow 77,656-node graph and not the 170 MB one. Then `graphify def NAME`,
`graphify callers NAME`, `graphify tests NAME`, `graphify outline FILE`,
`graphify query "<question>"` -- all of which were driven here against this build, including
against a copy downloaded back from GitHub with `gh api … -H 'Accept: application/vnd.github.raw'`
and compared byte for byte before the archive was withdrawn.

`.gitignore` takes the whitelist form for this directory (`/graphify-out/*` and four
negations), so nothing graphify writes reaches the repository unless it is named: the 215 MB
extraction cache, `manifest.json` (keyed to this machine's mtimes), the analysis and
partition caches, `.graphify_root` (an absolute path) and `cost.json` all stay out, and so
will any file a later version of the tool adds.

`.graphifyignore` keeps the vendored front-end out of the graph. Without it the first build
indexed `public/assets`, `resources/assets` and 459 minified libraries and came to 170 MB
and 120,197 nodes; the narrowed build is 123 MB and 77,656 nodes of this repository's own
code, with 233,503 edges.

The three hooks `graphify install --project` wrote into `.claude/settings.json` were
hardened before they were committed. Each is now
`command -v graphify >/dev/null 2>&1 && graphify hook-guard <kind> || true`, so a clone
without the tool installed runs none of them, and no git operation, test or push depends on
the tool being present.

The map holds node names and `file:line` locations, never values. Three secret-shaped
patterns matched by name — `DB_PASSWORD` (a workflow and gate-script variable),
`APP_KEY` (one wait script) and `client_secret` (an Amazon connector test name) — and each
was read and confirmed to be a name.

## 5. The last test results

Pass 87, run locally on PHP 8.3.6 / PHPUnit 11.5.55, from the directory list
`docs/gcc/tools/which_tests_name.php` produced for the changed files:

| Shard | Result |
|---|---|
| `tests/Feature/{Catalog,Storefront}` | 6,650 passed, 6 skipped, 37,471 assertions, 0 failed |
| `tests/Feature/{Security,StaffScope}` | 5,680 passed, 29 skipped, 40,779 assertions, 0 failed |
| `tests/Unit/Localization` | 18 passed, 47 assertions (the key-spelling census) |
| `tests/Unit` (pass 86) | 3,206 passed, 151 skipped, 829,454 assertions, 0 failed |
| New test of pass 87 | `ADiscountThatIsNotAFigureIsRefusedNotCrashedTest`, 18 passed, 30 assertions |
| Pinned test of pass 87 | `AnOversizedReadyFileIsRefusedByOneLimitTest`, 7 passed, 11 assertions (3 of them red before the fix, proved twice) |

The four non-test gates are green on the pushed tree: `leak-guard`,
`arabic-review-guard`, `language-files-unchanged`, and `documentation-only-change`, which
prints `false`.

**CI:** run `48957518127` is queued on `5b2b4cc1` as this is written. The run on `679bebc7`
(`48955249430`) was cancelled by the concurrency group when the graphify commit landed, so
`5b2b4cc1`'s run is the one to read. The last real red on this branch remains
`Fulfillment + security tests, MySQL 8` on `05e728af` (run 48179846798, job 147879955064);
105 MET rows and E-06's five criteria (`axis-e:135–139`) are waiting on a green run.

## 6. The files this round changed

Pass 86 (`b9bb74f0`): `tests/Support/BuildsPosSaleWorld.php`,
`tests/Support/BuildsOrderMoneyRowCurrency.php`, four
`tests/Feature/Storefront/*` worlds, `tests/Feature/Security/OneTimeCodesComeFromASecureSourceTest.php`,
`docs/gcc/MIGRATION_REGISTER.md`, `docs/gcc/EXECUTION_STATE.md`.

Pass 87 (`679bebc7`): `app/Http/Requests/Concerns/ReadsThePostedDiscount.php` (new),
`app/Http/Requests/ProductAddRequest.php`, `app/Http/Requests/ProductUpdateRequest.php`,
`tests/Feature/Catalog/ADiscountThatIsNotAFigureIsRefusedNotCrashedTest.php` (new),
`tests/Feature/Catalog/AnOversizedReadyFileIsRefusedByOneLimitTest.php`,
`docs/gcc/EXECUTION_STATE.md`.

Graphify (`5b2b4cc1`, then `e223b295`): `.gitignore`, `.graphifyignore` (new), `CLAUDE.md`,
`.claude/CLAUDE.md` (new), `.claude/settings.json`, `.claude/skills/graphify/**` (new, 132 KB),
`graphify-out/GRAPH_REPORT.md`, `graphify-out/.graphify_labels.json(.sig)`,
`graphify-out/.graphify_build.json`, and two reasoned entries in
`scripts/ci/leak-guard-allow.json` for the withdrawn archive's blob, which stays in the history
of a branch that may not be rewritten, and for the label cache's one line, where a community
hash reads as a telephone number.

## 7. The work that is not finished

**Waiting on a green CI run, not on code:** 105 MET rows and the five criteria of E-06
(`axis-e:135–139`). Read run `48957518127` first.

**Measured, provable, and not yet closed** — each of these was found by a census that is in
the tree, so the evidence is reproducible:

1. The preview-file branch still names a fixed 10 MB where every other upload asks
   `getFileUploadMaxSize()`. Deliberately left out of pass 87 to keep that commit to one
   subject.
2. Three walk-in cart labels collide: `rand(10, 1000)` as a cart name, three times.
3. 956 nullability divergences between fixture and production columns
   (`tests/Unit` census reports them).
4. 1,198 keys with no translated text in any locale; the wording is the reader's, not a
   branch's, so this is an owner decision, not a defect.
5. `paid_amount_is_less_than_total_amount` is missing from `ae` and `es`.
6. `ProductUpdateRequest::messages()` declares `code.min` for a rule the form does not
   apply.

**Not started, and still forbidden without separate owner approval:** merging into `main`
outside the standing pre-approval's conditions, production deploy or release, production
database access, real payments or shipping, credentials rotation, force-push, and any seller
app version change. G0 remains open.

## 8. The first executable step for the next session

```
cd /home/user/lavkoo
git fetch origin && git status
uv tool install graphifyy && export PATH="$HOME/.local/bin:$PATH"
graphify . --no-viz --code-only
gh api repos/fullstackfull/lavkoo/actions/runs/48957518127 --jq '.status, .conclusion'
```

If that run is green, flip the 105 MET rows and E-06's five criteria against it and cite
the job ids. If it is red, read the failing job's log and fix what it names.

Then take item 1 of §7 — the fixed 10 MB in the preview-file branch — which is a single
narrow change with a test already beside it
(`tests/Feature/Catalog/AnOversizedReadyFileIsRefusedByOneLimitTest.php`), and continue
through §7 in order.

No secrets, credentials or production values appear in this handoff.
