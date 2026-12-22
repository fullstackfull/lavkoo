# What happens when the secret and personal-data scan finds something

The triage's urgent item **SEC-E21-04 step 6** asks for a secret scan in every repository's release gate **together with
a defined action on detection**. The scan is in CI; this document is the action. It covers all three repositories —
`fullstackfull/lavkoo`, `fullstackfull/lavkooapp`, `fullstackfull/lavkooappseller` — because until now the action was
written for the backend only, in two places and in passing, and for the two apps nowhere at all.

`tests/Unit/Ci/ActionOnSecretDetectionIsWrittenDownTest` keeps this document and the scanner in step: if the scanner
stops exiting non-zero, starts printing what it matched, or the allow file moves, that test goes red here rather than
leaving a document that describes something the code no longer does.

## 1. What the scan prints, and what it never prints

`scripts/ci/leak-guard.php` reads **only the lines a change adds** and ends a run that found something with **exit
status 1** and two lines:

```
leak-guard: N finding(s). The matched text is not printed on purpose.
Remove the data and rotate anything that was real: a secret in an earlier commit is still in the history. A false alarm is allowed with a reasoned entry in scripts/ci/leak-guard-allow.json.
```

**The matched text is never printed.** A CI log is readable by everyone who can read the repository, so printing the
finding would publish the secret more widely than the commit did. The scanner names the rule and the file; it does not
quote the value. `tests/Unit/Deploy/LeakGuardTest` pins both the exit status and the silence.

The two apps run the same scanner between them (`.github/scripts/leak-guard.php`, byte-identical in the two app
repositories), **ported** from the backend's rather than rewritten. It is not byte-identical to the backend's copy and
was never meant to be: the paths differ, a Flutter repository's fixtures are `test/`, `integration_test/` and
`assets/language/` rather than `tests/*.php` and `resources/lang/`, its vendored files are lockfiles and generated
Dart, and each app reads `.github/scripts/leak-guard-allow.json` as its allow file. The recorded evidence of M1-V2 said
"byte-identical to the backend"; that clause is wrong and is corrected here. What IS identical in all three is the
behaviour this document rests on: a non-zero exit on a finding, and the matched value withheld.

## 2. The action, in order

1. **Do not re-run the job to see if it passes.** It reads the change, not the weather.
2. **Do not paste the finding into an issue, a pull request comment, a chat message or a commit message.** The scanner
   withheld the value on purpose; a human re-publishing it undoes that in one line. Refer to it by rule and file.
3. **Decide which of two things it is**, from the file and the rule alone:
   - **A false alarm** — an invented fixture, a dialling code reached through unrelated digits, an eight-digit total
     that is not a telephone number. Add a **reasoned** entry to `scripts/ci/leak-guard-allow.json` (in the apps,
     `.github/scripts/leak-guard-allow.json`) naming the file and why the match is not real data, and push that with
     the change. An allow entry with no reason is refused in review.
   - **Real data** — a credential, a key, a certificate, a keystore, a token, or the telephone number or e-mail address
     of a real person.
4. **For real data: remove it from the change, and tell the owner privately — not in the repository.** A commit that
   has been pushed is in the published history whether or not the next commit deletes it, so removal is necessary and
   not sufficient. The channel is the owner's private one; nothing about the value goes into the repository, the pull
   request or the CI logs.
5. **Rotation is the owner's**, and it is deliberately not automatic: `DEFERRED_RISKS.md` **DR-1** records the owner's
   decision that there is **no rotation, revocation or replacement now**, and the autonomous-development charter keeps
   the rotation of real credentials for the owner. So whoever finds a real secret **reports it and stops**. No session
   rotates a credential, revokes a key or edits a provider's console on its own.
6. **The branch does not advance on a red scan.** A pull request whose scan is red is not merged, and the fix is a new
   commit on the same branch, never a force-push that hides the earlier one (history rewriting is forbidden by the
   charter, and a rewrite does not remove the object from a fork or from anyone's clone).

## 3. Who is told

| what was found | who is told | how |
|---|---|---|
| a false alarm | nobody beyond the review | the allow-file entry carries the reason |
| real data added by this change | **the owner**, privately | outside the repository, naming rule and file, never the value |
| real data already in the published history | **the owner**, privately, and it is recorded as a risk | `DEFERRED_RISKS.md`, which is where DR-1 already records the tracked credentials |
| a live secret seen in a CI log | **the owner**, privately, at once | `docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md` line 46 already says: stop and alert the owner privately without printing it |

There is no automated notification, and this document does not invent one: GitHub reports `main` as unprotected with
no ruleset (DR-4), so the scan is **a red check and not a gate**. Whoever opens the pull request is the person who has
to read it.

## 4. What is NOT true yet, said plainly

- Nothing here waits for a merge any more: the `leak-guard` job of all three repositories is on `main` and runs on every
  pull request (the customer app at `6fc98da3`, the seller app at `60b3efb4`, both read on 2026-12-22 and green there). This
  line said until that day that the two apps had it on their development branches only.
- `main` is unprotected in all three repositories (DR-4), so a red scan blocks nothing mechanically.
- The apps carry nine pre-existing whole-history findings (Google API keys in `google-services.json`, both
  `GoogleService-Info.plist` files and `lib/firebase_options.dart`, and one e-mail address in app-store metadata). The
  scan is range-scoped for that reason, and both apps' `CLAUDE.md` forbid touching those files. They are **real and
  unrotated**, and DR-1 is where that is recorded.
- GitHub's own secret scanning and push protection cannot be read from a session here (the repository API answers
  `security_and_analysis: null`), so nothing in this document claims they are on.
