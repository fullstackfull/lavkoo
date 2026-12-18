# Deferred risk register

Sanitized: nothing here is a secret or a way to use a flaw. These are risks the owner has decided not to act on yet. They are **open**: not remediated and not considered safe. They do not stop independent development, and they are not raised again at every batch. Rotating or replacing a key or a secret, and changing a repository setting, need the owner's separate authorization; this register records that none is given.

Last updated 2026-11-29. Linked from the hub ([README.md](README.md), "Read in this order") and from [STATUS.md](STATUS.md); `tests/Unit/Ci/DeferredRiskRegisterIsReachableTest` fails if that stops being true.

| ID | Risk | Owner decision | Status | Where it is described |
|---|---|---|---|---|
| DR-1 | Credentials and key material that are tracked in the repository (key files, a licence record) | 2026-11-18: no rotation, revocation or replacement now, for the Apple key, the application key, the payment keys, Firebase or any other credential | Deferred. Open. Not considered safe | `docs/integrations/security-findings.md` (SEC-15); plan decisions 11 and 15 |
| DR-2 | The application key on the live server may be the example key | Same decision (no change). The read-only comparison is section E of [`SERVER_PREFLIGHT.md`](SERVER_PREFLIGHT.md), for the authorized administrator | Deferred. Open | plan, server preflight |
| DR-3 | The three repositories are public | Not decided | Open | plan decision 15 |
| DR-4 | `main` has no branch protection in the three repositories | Not decided | Open | [`BRANCH_PROTECTION.md`](BRANCH_PROTECTION.md) (the exact rule for a person to apply); the owner guide's section 7 does not mention protection |
| DR-5 | A private repository would cost CI minutes: one full CI run is **930 runner-minutes**, measured | Information for DR-3 | Open | plan decision 15; the measurement is run 682 (`45831725884`, head `c723eb2c`, success): the sum of the wall times of its 50 jobs. GitHub's `/timing` endpoint answers 0 ms for this repository, so wall time is the measurable figure. The 460 this row used to carry was unverified and about half the truth |

DR-4, the exact rule: `docs/gcc/BRANCH_PROTECTION.md` is what a person applies, and `.github/CODEOWNERS` is already in the tree (PR 91, merged in `faa06167`), doing nothing until the rule is on. Nothing is applied, and the real state of the rules is unverified (the proxy refuses the settings endpoints). The required check is one name, `Every test and gate passed or was skipped`, because a check named after a matrix cell vanishes when that job is renamed or skipped -- both measured, both in that document.

What this means for the work: nothing in the release plan treats these as handled; the staged hotfix does not rotate anything; no document or pull request claims the system is secure while they stay open; and development, tests and draft pull requests continue on the isolated branches.
