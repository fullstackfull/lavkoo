# ROUND 12 — BATCH 7 HANDOFF (2026-12-03)

**Branch:** `gcc/r12-integration` · **head: `e2ab6099`** · **pushed** · nothing merged, nothing deployed, no market activated.
**Figures (`count.php`, the only quotable ones):** **1,508 MET / 156 CODED / 95 MISSING** of 1,759 · in code 1,664 (95%) · proven 86%.
Round 12 started this batch at 1,501 / 162 / 95.

---

## 1. The owner's seven items — all seven done

| item | asked | done |
|---|---|---|
| **16, option B** | tell the customer the cart changed; never claim an order unless provable from one of theirs; never place an order or debit a wallet twice | `OrderRefused::CART_CHANGED`, read by all seven placement paths; the wallet debit guarded on `$orderPlacedIds !== []`; `SPEAKS_FOR_ITSELF` keeps the "your cart has not been changed" reassurance off this one refusal so it cannot contradict itself |
| **15** | `fav_icon` read with `?? ''` plus a test proving no 500 without the setting | `_firebase-script.blade.php` guarded; `StaffRealViewsTest` deletes all five branding rows and asserts 200 + `data-favicon=""` |
| **K-15.6** | do NOT raise the analyzer baseline; read `encryptedSharedPreferences` in the plugin and prove whether the warning is real | read in the plugin's own Java: **every** use is guarded by `&& !config.shouldMigrateOnAlgorithmChange()`, which **defaults true** — the option was **inert**. Removed from the seller app's call site; baseline back at **39**, not raised |
| **4 / H1-07** | prepare the route-rate screen behind a closed switch, with permissions, auditing, currency, decimals, input validation | built. `admin/shipping/route-rates`. **CODED → MET** |
| **5 / F-07.1** | reword to the behaviour actually proven, API apart from the web noindex controls; no MET without evidence for every condition | one unprovable criterion → **two MET criteria**, one per mechanism, exceptions written into the wording |
| **6 / E-01** | still suspended; the source of the authoritative balance must not change | **untouched** |
| **7** | read CI 714 on `6fda25de`, verify on `e5006570`, do not attribute old CI success to a new test | both read per job: **54 success / 2 skipped by design / 0 failures** each. 715 is the **first** run carrying the preview-mark scan |

**Item 16 closed a money defect that had been waiting for exactly this word.** A wallet checkout whose cart had been
cleared debited the customer **in full** for an order that does not exist — 100.00 → 89.99, no `orders` row, stock
untouched — because the debit asked whether a wallet payment was *requested* and never whether an order was *written*,
and the refusal was a caller's `return` after the commit. `docs/gcc/WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md`
is now **RESOLVED**. Its characterisation test said in its own words that a fix would turn it red and the rewrite would
be the proof: 4 of 6 cases went red and the rewrite is committed, every old figure kept in the docblocks.

---

## 2. Six criteria closed beyond the items (CODED → MET)

1. **H1-07's route rate** — the card's own blocker was "there is no operator's screen … nowhere to enter them but SQL".
2. **F-07.1 × 2** — split per mechanism: the web mark keys on the token being PRESENT (a middleware), the API marks the
   PAYLOAD that holds a draft (the controller). The old sentence demanded of the API something that would be a defect.
3. **All twelve sale-gated routes refused by a real request** — the list is taken from the ROUTER, both surfaces, both
   refusal shapes, both bindings (the app names its storefront in a header; the website names none and gets the default).
4. **Every GCC migration applies, rolls back in reverse and re-applies** — 59 of them, on BOTH real engines, its own
   strict-mode CI job.
5. **No Saudi literal reaches a Kuwaiti order** — a placed order, every one of its 53 columns scanned, with a CONTROL
   that proves the scan CAN find one (`orders.bring_change_amount_currency` reads `SAR` with the switches off).

Two cards closed what they had measured as open and stay CODED for one named reason each: the **abandoned-cart ledger**
now has the migration its unique key was only ever asserted in a test, and the **lifecycle screen** now refuses pause
and resume to a role without the permission, records WHEN a change was made, and asserts from/to/reason/by at the screen.

---

## 3. The owner's extra decision of this batch, and what it means

Asked which reading of "every lifecycle change is permission-gated" they meant, the owner chose **every route, the
console included**. `gcc:storefront:state` now asks for `--as=<admin id or e-mail>`, signs that employee in on the admin
guard so the rule it meets is the **panel's own**, and refuses one who is missing, suspended or holds no lifecycle
permission; the audit line then names the employee instead of `System`.

**It ships OFF** — `GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE` / `gcc.storefronts.lifecycle.console_requires_an_employee`.
**This switch is the owner's to open**, and the criterion stays CODED until it is: turning it on takes the step away from
an operator who holds a shell and nothing else, which on a platform where the shell may be the only way in during an
incident is an operational decision. The code is here and tested in both states (teeth: ignoring the switch so it is
always gated reddens **8** cases — which is what proves it really ships closed).

---

## 4. CI — read, and what is outstanding

| run | head | outcome |
|---|---|---|
| [714](https://github.com/fullstackfull/lavkoo/actions/runs/46903862881) | `6fda25de` | 54 success, 2 skipped by design, 0 failures |
| [715](https://github.com/fullstackfull/lavkoo/actions/runs/46934540925) | `e5006570` | 54 success, 2 skipped by design, 0 failures |
| [716](https://github.com/fullstackfull/lavkoo/actions/runs/46946237279) | `314dabba` | **FAILED**: 11 jobs, 3 distinct failures — **all three mine, all three fixed in `e2ab6099`** |
| **NEW, dispatched 2026-12-03** | `e2ab6099` | **READ IT FIRST.** It is the first run covering the whole batch |

**The three failures of 716 were register guards doing their job**, and every one was a declaration I owed for the H1-07
screen: `LedgerRowsAreAppendOnlyTest` requires every file naming a table at RUN TIME to be accounted for with a reason
(`CrossBorderRouteRateBook` names `CrossBorderRouteRate::TABLE`, a constant of another class); `SaudiRouteSurfaceTest`
requires every route added beyond main's 2,312 to be written out and declared (the four route-rate addresses).

> **The lesson, and it cost two CI runs: after touching `app/` or `routes/`, `tests/Unit/Ci` is NOT the whole set of
> register guards.** They live in `tests/Unit/Customer`, `tests/Unit/Architecture` and `tests/Feature/Storefront` as well.
> Run those four before pushing, not only `tests/Unit/Ci`.

---

## 5. Next, in order

1. **Read the new run on `e2ab6099` per job** and record it. Do not attribute it to anything added after it.
2. **156 CODED remain.** The pools are axis **I (38)** and axis **M (61)**; A 12, D 16, H 6, B/E/K 5 each. The ones worth
   reading first are those whose note already NAMES what is missing — that is where the last six came from, and each took
   one bounded test rather than a design.
3. **Waiting on the owner, listed so nobody re-asks:** E-01 (the source of the authoritative balance — suspended, a brief
   is in `docs/gcc/E-01-MARKET-BALANCE-READS.md`); `GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE` (section 3 above); the
   `sent_at`-before-the-attempt column on the abandoned-cart ledger, where a failed send is indistinguishable from a
   delivered one and separating them changes what a shipped report means.

## 6. The prohibitions, unchanged

No merge to `main`. No deployment. No production database — no read, no migration, no export. No market activated. No
real rate entered. No force push, no history rewrite. No secret in a commit. No security or financial guard weakened and
no CI failure hidden. G0 is **not** closed and the project is **not** launch-ready: both need the owner's gate evidence
and the owner's word.

Every figure in this handoff is from `count.php`; `php docs/gcc/tools/check_citations.php` reports `unresolved: 0`.
