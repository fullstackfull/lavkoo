# The fifteen findings of CI 875, read one by one

**Run:** [`47653978352`](https://github.com/fullstackfull/lavkoo/actions/runs/47653978352) (CI 875), job *No secret or
personal data added* · **Head:** `5928c85e` · **Base:** `ce536e2a` · **Read:** 2026-12-06

The owner's instruction was to start here, before anything else, and to settle each of the fifteen with evidence —
without printing a secret, without a blanket allow-list, and without disabling the guard. This is that reading.

## 1. What the fifteen are

All fifteen are **one rule on fifteen files**: `binary-not-scanned`, on the gzipped PHPUnit run logs that Round 14
committed as its gate evidence.

```
docs/gcc/audits/2026-12-06-round-14-gates/logs/final_mariadb_2c1b8d68.log.gz   binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/final_sqlite_0192d664.log.gz    binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/final_sqlite_2c1b8d68.log.gz    binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/final_sqlite_73921299.log.gz    binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_2c1b8d68_chunk1.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_2c1b8d68_chunk2.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_2c1b8d68_chunk3.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_2c1b8d68_chunk4.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_2c1b8d68_chunk5.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_73921299_chunk1.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_73921299_chunk2.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_73921299_chunk3.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/mariadb_73921299_chunk4.log.gz  binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/prove_pool_fix.log.gz           binary-not-scanned
docs/gcc/audits/2026-12-06-round-14-gates/logs/prove_pool_fix2.log.gz          binary-not-scanned
```

**Not one finding is a credential rule.** `private-key`, `api-token`, `jwt`, `url-credentials`,
`credential-literal`, `saudi-mobile-number`, `gcc-mobile-number` and `email-address` each matched **nothing** in this
change, and no file-name rule (`environment-file`, `key-material`, `database-dump`, `archive`, `credential-file`,
`runtime-output`) matched either. `binary-not-scanned` does not say "a secret is here". It says the opposite and
something worse: **nobody read this file**, and the guard will not call an unread file clean.

So the question to settle is not "is this a secret" but "what is inside the fifteen files nobody read".

## 2. What is inside them

Each file is a single-member gzip stream whose contents are the plain text PHPUnit printed. They were expanded and put
through **every content rule of the guard itself** — the same `rulesBrokenBy()` the CI job calls, on every line of all
fifteen:

| | |
|---|---|
| files expanded | 15 / 15 |
| lines read | 11,992 |
| largest expanded file | 551,868 bytes (`final_sqlite_0192d664`), well inside the guard's 8,000,000-byte bound |
| **content findings, all rules, all lines** | **0** |

A second, independent census by hand, counting occurrences and never printing a value:

| pattern | occurrences | what they are |
|---|---:|---|
| `password`, `passwd` | 0 | — |
| `api_key` / `api-key` | 0 | — |
| `APP_KEY`, `base64:` | 0 | — |
| `BEGIN … PRIVATE` | 0 | — |
| `mysql://` and other URL credentials | 0 | — |
| any e-mail address | 0 | — |
| `+966` / `+971` / `+965` / `+974` / `+973` / `+968` | 0 | — |
| `secret` | 4 | four printings of one PHPUnit test NAME, `ActionOnSecretDetectionIsWrittenDownTest::test_the_two_apps_carry_one_scanner_and_it_still_refuses_and_stays_silent` |
| `Bearer` | 1 | one test name, `CouponBehaviourPinsTest::test_a_vendor_coupon_takes_its_discount_from_the_vendors_lines_only_and_the_order…` |
| `DB_` | 17 | `DB_STRICT_TESTS=1`, `EXPECT_DB_DRIVER`, and skip reasons naming them |

The MariaDB runs took their password on the command line (`DB_PASSWORD=… script`), which PHPUnit never prints, and
nothing in these logs reaches a live provider — `tests/Unit/Ci/NoTestReachesALiveProviderTest` is the guard for that.

**Verdict on all fifteen: no real credential, no real personal data.** Every one is a false alarm of a single kind —
plain text that happened to be compressed.

Because no finding is real, **nothing here needs rotating**, and §2 step 5 of
[`SECRET-SCAN-ACTION-ON-DETECTION.md`](SECRET-SCAN-ACTION-ON-DETECTION.md) (report to the owner, rotation is the
owner's, DR-1) is **not** triggered by this run. That is stated as a conclusion from the reading above, not as a
reassurance: had any of the fifteen held a live value, removing the line would not have removed it from the published
history, and the record would say so instead.

## 3. How it is closed — by reading the files, not by excusing them

The allow-file was available and is the wrong instrument here. An entry per file **excuses a file instead of reading
it**, and it would have excused a credential inside one of those `.gz` files exactly as readily as it excuses a clean
test log. Fifteen such entries would have left the hole open and growing: every future gate log lands as one more
`binary-not-scanned` and one more entry, and a secret in any of them passes.

So the guard was taught to **expand a `.gz` and read what is inside**. The findings are gone because the files are now
**scanned and clean**, not because they are forgiven.

**No allow entry was added for any of the fifteen, and none is proposed.** `scripts/ci/leak-guard-allow.json` is left
exactly as `5928c85e` had it — **28 entries, every one of them narrowed to a rule, a path and usually a single line,
and every one about a line that is in the published history and cannot be removed without a rewrite**. Three of those
28 arrived with this integration branch itself and were read when they were made (the noon PEM-delimiter fixture and
the guard's own reworded comment, both owner-approved 2026-11-26; the M2-04 format-mask line, owner-approved
2026-11-30). This triage neither adds to that file nor reopens those three:

```
$ git diff ce536e2a..HEAD -- scripts/ci/leak-guard-allow.json | grep -c '^+ '   # before this fix: 18 lines, 3 entries
$ git diff 5928c85e..HEAD -- scripts/ci/leak-guard-allow.json                   # this fix: (empty)
```

Had the fifteen been excused instead, that file would have grown to **43** entries in one change, 15 of them saying
nothing more than "a file nobody read, read by nobody".

The change is in `scripts/ci/leak-guard.php`, and it makes the guard **stricter**, which is the only direction a
security control may move at a merge gate:

| | before | after |
|---|---|---|
| a clean gzipped log | `binary-not-scanned` — unread, and only an allow entry gets past it | read whole, silent |
| **a credential inside a gzipped file** | `binary-not-scanned` — reported as unread, then allow-listed away with the rest | **refused, by rule, at its own line number** |
| a `.gz` name over bytes that are not gzip | `binary-not-scanned` | `binary-not-scanned` (the magic decides, not the name) |
| a gzip stream that expands only in part | `binary-not-scanned` | `binary-not-scanned` (the trailer's declared length is checked, so a half-read stream is never called clean) |
| `prod.sql.gz`, `files.tar.gz` | `database-dump` / `archive` by name | unchanged — reading a dump is not a way to accept it |

A modified `.gz` is read **whole** rather than as a patch between two compressed blobs, which reads more of it than the
change added, never less.

## 4. The proof that it still catches the real thing

The owner asked for exactly this. `tests/Unit/Deploy/LeakGuardTest` gained four cases, and the whole file is green at
**129 tests**; `tests/Unit/Ci` and `tests/Unit/Deploy` together are green at **489 tests, 3,686 assertions**.

| case | asserts |
|---|---|
| `…a_gzipped_file_is_expanded_and_read_rather_than_reported_as_one_nobody_read` | a clean gzipped log is silent, **and an AWS key inside one is found as `api-token` at line 2** |
| `…a_gzip_stream_it_cannot_expand_whole_is_reported_rather_than_read_in_part` | a misnamed `.gz` and a truncated stream are both still `binary-not-scanned`, and the truncated one yields no line-level finding — it is not half-read and called clean |
| `…a_compressed_dump_or_archive_keeps_its_file_name_rule_whatever_it_holds` | `db/prod.sql.gz` is still `database-dump`, `files.tar.gz` still `archive` |
| `…a_modified_gzipped_file_is_read_whole_because_a_patch_between_two_streams_says_nothing` | a secret appended to an existing `.gz` is found at line 3 |

Run against a scratch repository, all three copies of the scanner agreeing, a secret buried in a `.gz` and the two
unreadable shapes beside it:

```
logs/notgzip.log.gz     binary-not-scanned
logs/run.log.gz:2       api-token
logs/truncated.log.gz   binary-not-scanned
leak-guard: 3 finding(s). The matched text is not printed on purpose.
exit=1
```

The guard still exits non-zero, still names the rule and the line, and still never prints the value.

## 5. The same hole was in both apps, and is closed there too

The two Flutter apps carry one ported copy of this scanner between them
(`.github/scripts/leak-guard.php`), and `ActionOnSecretDetectionIsWrittenDownTest` requires the two app copies stay
**byte-identical with each other**. Both received the identical change and are byte-identical after it
(`f3770423…`), both read the buried secret in the scratch repository, and both report their own repositories clean.
Neither app had a `.gz` finding today; the hole was there waiting all the same.

## 6. What this does not claim

- It does not claim the apps' nine pre-existing whole-history findings are resolved. They are real, unrotated, recorded
  under **DR-1**, and untouched by this: §4 of `SECRET-SCAN-ACTION-ON-DETECTION.md` is still accurate.
- It does not claim GitHub's own secret scanning or push protection is on. That still cannot be read from a session
  here (`security_and_analysis: null`).
- It does not claim a pattern scanner is a proof of absence. It recognises shapes, and a person reading what is
  committed remains the control — which is what §1 of the scanner's own header says.

## 7. Confirmed on the merge SHA — CI 877

Read from GitHub, not predicted: run [`47671416322`](https://github.com/fullstackfull/lavkoo/actions/runs/47671416322)
(**CI 877**) on head **`c6bfa487`**, the pull-request head this merge goes in on.

| job | conclusion |
|---|---|
| **No secret or personal data added** | **success** |
| Saudi baseline expectations unchanged | success |
| PHP syntax (8.2) | success |
| PHP syntax (8.3) | success |

The security gate is closed on the SHA that merges, and closed the right way: the allow file is the same 28 entries
`5928c85e` carried, and the fifteen files are green because the guard now reads them.
