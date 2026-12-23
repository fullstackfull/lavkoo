# Deferred risk register

Sanitized: nothing here is a secret or a way to use a flaw. Every row is a risk that is **open**: not remediated and not considered safe. They do not stop independent development, and they are not raised again at every batch. Rotating or replacing a key or a secret, and changing a repository setting, need the owner's separate authorization; a row says where one was given, and none of them has been carried out.

**Who decided what, in one line: the owner has himself deferred DR-1 and DR-2 (2026-11-18) and approved the repair of DR-4 (2026-12-19); DR-7 was deferred under his delegation and not by him; DR-3, DR-5 and DR-8 are decided by nobody. No risk here is accepted as safe, and no P0 security id is accepted at all, by the owner or under his delegation.**

The rows stand in three tables, because an open risk is open for one of three reasons and only the first is the owner's own decision. The status of a row begins with one word, and the word says what an answer would change:

| Word | What it says |
|---|---|
| **Accepted** | It is carried as it stands, by a decision with a date. No row has this word today |
| **Deferred** | Decided, with a date: nothing is done about it now |
| **Approved** | The repair is decided, with a date, and nobody has carried it out yet |
| **Not decided** | The question was put and no answer is recorded |
| **Unknowable** | Nothing in the three repositories says what the risk is, so it can be neither accepted nor deferred on its merits |

There is no word for a risk that is closed. A closed one leaves this register for the document that records what closed it, and its number is not used again.

Last updated 2026-12-22. Linked from the hub ([README.md](README.md), "Read in this order") and from [STATUS.md](STATUS.md); `tests/Unit/Ci/DeferredRiskRegisterIsReachableTest` fails if that stops being true, if a row has no word or a decided row no date, or if the closure map holds an id that is not closed and this register does not name.

## 1. Decided by the owner himself

| ID | Risk | Owner decision | Status | Where it is described |
|---|---|---|---|---|
| DR-1 | Credentials and key material that are tracked in the repository (key files, a licence record) | 2026-11-18, the owner: no rotation, revocation or replacement now, for the Apple key, the application key, the payment keys, Firebase or any other credential | **Deferred.** Open. Not considered safe | `docs/integrations/security-findings.md` (SEC-15); plan decisions 11 and 15 |
| DR-2 | The application key on the live server may be the example key | 2026-11-18, the owner: the same decision (no change). The read-only comparison is section E of [`SERVER_PREFLIGHT.md`](SERVER_PREFLIGHT.md), for the authorized administrator | **Deferred.** Open | plan, server preflight |
| DR-4 | `main` has no branch protection in the three repositories (MEASURED 2026-12-18, not assumed: `rules/branches/main` answers 0 rules and `branches/main` answers `protected: false` with `enforcement_level: off`, for all three -- so no ruleset and no classic protection) | 2026-12-19, the owner («ابدأ بالخمسة», decision 40): the rule of [`BRANCH_PROTECTION.md`](BRANCH_PROTECTION.md) is approved for all three repositories, as that document sets it out. Applying it is an administrator's act and not a session's (charter, section 4) | **Approved.** Open: the rule waits for an administrator, and until then a red check stops no merge | [`BRANCH_PROTECTION.md`](BRANCH_PROTECTION.md) (the exact rule for a person to apply); the approval is in [`DECISIONS.md`](DECISIONS.md), under 2026-12-19 |

## 2. Deferred under the owner's delegation of 2026-12-20

The owner delegated the question ([`DECISIONS.md`](DECISIONS.md), point 6 of the delegation). He did not answer this one in his own words, so it is not one of the risks he has accepted.

| ID | Risk | Owner decision | Status | Where it is described |
|---|---|---|---|---|
| DR-7 | **SEC-E20-04, the half about the wallet.** A sale at a till that is paid from the customer's wallet is judged against the one platform-wide balance, and its debit names no market at the moment it is written: the market is copied onto the ledger row once the order exists | 2026-12-21, under the delegation: deferred. **The balance model is not what is open**: on 2026-11-23 the owner decided that each country has its own wallet in its own currency, and on 2026-12-19 that the account of a market becomes the authority market by market. What is left is code: `TillSaleWriter` (the balance check in `place()`, and `debitTheWallet()`) and `POSController::place_order()` of seller API v3 (the same two steps) have to name the till's market before the debit and judge the balance through `MarketBalanceReader`. The setting that lists the markets ships empty, and while it is empty the one balance is the authority on every surface, so this holds back the move to an account per market and changes nothing in the shop of today | **Deferred.** Open | [the closure map](audits/2026-11-25-p0-security-id-closure-map.md), its row for SEC-E20-04 |

## 3. Not decided, or not knowable

| ID | Risk | Owner decision | Status | Where it is described |
|---|---|---|---|---|
| DR-3 | The three repositories are public | None recorded. The question is decision 15 of the plan | **Not decided.** Open | plan decision 15 |
| DR-5 | A private repository would cost CI minutes: one full CI run is **930 runner-minutes**, measured | None: this is a figure DR-3 needs and not a question of its own | **Not decided.** Open with DR-3 | plan decision 15; the measurement is run 682 (`45831725884`, head `c723eb2c`, success): the sum of the wall times of its 50 jobs. GitHub's `/timing` endpoint answers 0 ms for this repository, so wall time is the measurable figure. The 460 this row used to carry was unverified and about half the truth |
| DR-8 | **The 16 NOT-RECOVERABLE P0 ids** (14 explicit, 2 conditional): SEC-E04-01, SEC-E04-02, SEC-E04-03, SEC-E04-04, SEC-E04-05, SEC-E05-01, SEC-E09-01, SEC-E10-02, SEC-E14-01, SEC-E14-02, SEC-E14-03, SEC-E14-04, SEC-E14-08, SEC-E17-01, SEC-E18-03, SEC-E22-05 | None is possible here, and that is recorded rather than decided (2026-12-21). Every SEC id points at a restricted annex that exists at no path on any ref (196 refs, 16,844 paths swept), and where the Discovery-01 dossiers state no technical fact for an id there is nothing to reconstruct. Two of them are retractions — the stated basis was REJECTED by the independent verifier and the residual defect was never stated. They cannot be closed, deferred on their merits, or accepted, because nobody here knows what they are | **Unknowable.** Open: they need the annex produced, or the authors of stages 1–3 naming which ids their work closed. That is an owner or author act, not a coding one | [the closure map](audits/2026-11-25-p0-security-id-closure-map.md), sections 1 and 4 |

## What left this register

- **DR-6** (SEC-E11-17, the integration centre's country scope), closed on 2026-12-22 and recorded in [the closure map](audits/2026-11-25-p0-security-id-closure-map.md), its conditional table. It should not have been deferred: the entry was measured on `StaffGovernanceRoutes`, which holds the rules of the audit log, while the integration centre's rules are in `StaffIntegrationRoutes` and had been on `main` since PR 219 and PR 228. **Its condition stays a step of the rollout.** It becomes a P0 when a second country is activated before the scopes are applied, and the scopes ship off (`GCC_STAFF_COUNTRY_SCOPES`). Before a second country opens, a person assigns each employee's countries and switches the scopes on, in the order of [GCC-14C](GCC-14C-STAFF-COUNTRY-SCOPES.md), "Before the switch is turned on".
- **The first half of DR-7** (SEC-E20-04, the figure a till charges), closed on 2026-12-21: the seller app's till charges what the shelf says and not what the client posts. The row above keeps the other half only, and the closure map's row holds both. That closure was incomplete, and is completed on 2026-12-23: the coupon, the tax and the price of a digital variation were still the client's word, and are the server's now.

## The two rows that need more than a cell

DR-4, the exact rule: `docs/gcc/BRANCH_PROTECTION.md` is what a person applies, and `.github/CODEOWNERS` is already in the tree (PR 91, merged in `faa06167`), doing nothing until the rule is on. Nothing is applied, and the state is MEASURED rather than unknown: on 2026-12-18 `repos/{owner}/{repo}/rules/branches/main` answers 0 rules and `repos/{owner}/{repo}/branches/main` answers `protected: false` with `required_status_checks.enforcement_level: off` in all three repositories, so `main` carries no ruleset and no classic protection anywhere. This sentence used to read "the real state of the rules is unverified (the proxy refuses the settings endpoints)", which was wrong twice: the proxy allows `api.github.com`, and the one endpoint that does refuse is `branches/main/protection` (403 `Resource not accessible by integration` -- GitHub's own answer, not the proxy's), which returns the detail OF a rule and needs admin, and there is no rule for it to return. The required checks are the names that document lists, and none of them is named after a matrix cell, because such a check vanishes when its job is renamed or skipped -- both measured, both in that document.

**DR-7 and DR-8 are the P0 security rows of the closure map that no code change closes today**, written here under point 6 of the owner's delegation, which asks that no P0 row be left open without either a named closure or a dated entry in this register. Of the 27 ids the map covers, 10 are CLOSED-WITH-TEST, 1 is OPEN and deferred here (DR-7), and 16 are NOT-RECOVERABLE and recorded here as unknowable (DR-8). **Nothing here claims any of them is safe.**

What this means for the work: nothing in the release plan treats these as handled; the staged hotfix does not rotate anything; no document or pull request claims the system is secure while they stay open; and development, tests and draft pull requests continue on the isolated branches.
