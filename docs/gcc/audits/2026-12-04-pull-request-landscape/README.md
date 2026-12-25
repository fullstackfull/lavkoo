# The pull-request landscape the tracker cites no longer exists, and the work it cites is on the head anyway

Measured 2026-12-04 against `origin/gcc/r13-integration` = `efc3b23e`, `origin/main` = `ce536e2a`,
`origin/gcc/r13-tracker` = `de8dcb62`, by the GitHub REST API and `git`. Nothing was merged, pushed to
another branch, closed or reopened to produce it; every figure below is a read.

**Read this as of its date.** Every figure here is of 2026-12-04 and the heading of section 1 is of that day too. A count of
2026-12-17 gives **zero** open pull requests across the three repositories -- `fullstackfull/lavkoo` 232 ever / 88 merged / 144
closed unmerged / 0 open, `lavkooapp` 35 / 7 / 28 / 0, `lavkooappseller` 29 / 18 / 11 / 0 -- recorded in
`docs/gcc/pull-request-landscape.json`. The one pull request section 1 counts was
[#171](https://github.com/fullstackfull/lavkoo/pull/171), closed unmerged on 2026-12-06. Nothing else below changes: this is a
record of a reading, and the figures of a reading do not get rewritten.

**Re-measured 2026-12-19: ONE open**, `fullstackfull/lavkoo` 233 ever with pull request 233 open -- the review request this
programme opened for its own branch at the owner's instruction of that date. It is based on `main`, it is stacked on nothing and
it has no sibling, so the conflicts, stacked bases and topological merge order the nine criteria of section 3 ask about still
have no subject; what those rows now wait on is the owner's ruling, which
[`OWNER_DECISION_REGISTER.md`](../../OWNER_DECISION_REGISTER.md) asks.

**Re-measured 2026-12-24: NONE open** in the three repositories, 262 / 36 / 30 ever. The thirty of the server from 233 to 262, each based on
the one before it, and the last of each app were merged that day on the owner's word, in the order of their numbers and without a conflict.

**Why this was measured.** 41 of the 134 CODED acceptance criteria cite a pull request as the place their
evidence lives -- "PR 164 (draft, base main, head 7509c94c)" and 54 others like it -- and a triage of those
criteria has to know whether that evidence is reachable. It is not reachable the way the citations say, and
it is reachable another way. Both halves matter, and the second is the one that stops work being redone.

## 1. One open pull request across three repositories

| Repository | pull requests ever | merged | closed without merging | **open now** |
| --- | ---: | ---: | ---: | ---: |
| `fullstackfull/lavkoo` | 171 | 78 | 92 | **1** |
| `fullstackfull/lavkooapp` | 22 | 2 | 20 | **0** |
| `fullstackfull/lavkooappseller` | 22 | 13 | 9 | **0** |

The one open pull request is
[#171](https://github.com/fullstackfull/lavkoo/pull/171) -- "Round 13: CI 717 and 718 read per job, their
failures fixed at the root, and I2-16's four undriven flows closed" -- draft, base `main`, head `efc3b23e`,
934 commits, 1,494 changed files, `mergeable: true`, `mergeable_state: unstable` (its CI is still running).
It is the round-13 integration branch itself.

**So `docs/gcc/MERGE_ORDER.md` describes a world that is gone.** It was generated on 2026-11-18 from "88
pull requests, 3828 pairs, 126 of which conflict textually", lists 98 pull request numbers, orders them by
the depth of their base, and names 27 root conflicts for the owner to settle in order. Sixteen days later
one open pull request was left, with no pair to conflict with. The same is true of the open-pull-request
columns of `PR_LEDGER.md`, `INTEGRATION_PR_STATE.md`, `MERGE_ORDER_BRANCHES.md` and `OWNER_PR_GUIDE.md`.
Those documents are not wrong about the past and are kept; what is wrong is reading them as the present,
which is what a reader arriving at the tracker's citations does.

## 2. The branches are still there, and they are copies rather than pending work

`fullstackfull/lavkoo` has 213 remote branches. Every head SHA of all 92 closed-unmerged pull requests is
still fetchable, so nothing was deleted. Two instruments disagree about whether that work landed, and the
disagreement is the finding:

| Instrument | Answer | What it actually measures |
| --- | --- | --- |
| Ancestry (`git merge-base --is-ancestor`) | 89 of 92 heads are an ancestor of **neither** `main` nor the integration branch | whether the commits are in the graph |
| Patch identity (`git cherry`, scoped to each pull request's own commits past its own base) | 88 of 92 have own commits with **no** patch-equivalent, and not one has a single commit found | whether the same diff is in the graph |
| File content (`git ls-tree` on the integration head) | **834 of 834** files added by those pull requests are present on the integration head. Zero absent | whether the work is in the tree |

The three answers are consistent once stated properly: **the work was re-applied, not transplanted.** A
file that is byte-identical on the head arrived there by a different commit, whose diff differs because the
code around it had moved, so neither ancestry nor patch identity can see it, and both report "not merged".

For the 55 pull requests the CODED criteria actually cite: 645 added files, **0 absent**, 410 byte-identical
with the pull request's head and 235 present but changed since -- developed further, not dropped. Section 4
is the per-pull-request table.

Worked example, checkable in two commands. Pull request 164 (`gcc/p1-order-notifications-per-storefront`,
closed without merging, head `7509c94c`) is cited by three CODED criteria, axis I lines 129, 135 and 138. Its
four added files on `efc3b23e`: `app/Services/Storefront/OrderNotificationContext.php` (evolved),
`tests/Feature/Storefront/OrderNotificationStorefrontTest.php` (byte-identical),
`OrderNotificationTestCase.php` (evolved), `OrderNotificationTodayTest.php` (evolved). The two test files run
on the head today: **33 tests, 112 assertions, green.**

## 3. What this does and does not license

**Does.** The sentence "the evidence is on an unmerged draft pull request" is no longer a reason for any of
those 41 criteria to stay CODED, and nobody should rebuild any of that work or try to merge those 92
branches: merging them would re-apply changes the tree already holds, against code that has moved under
them. The citations are stale in FORM -- they name a draft pull request that is closed and a SHA that is on
no live branch -- while being accurate in SUBSTANCE about where the code is.

**Does not.** A file being present is not a criterion being proved, and this changes no classification by
itself. Three of those 41 were read to the end as a check (axis I 129, 135, 138, whose tests are green on the
head) and **all three are correctly CODED**: 129 needs a per-storefront notification profile (I1-01) and
per-country templates (I1-03), which exist in no branch at all; 135 pins a measured case where its own words
"exactly as today" are false; 138 cannot cover "cash collect" because `CashCollectEvent` carries no order.
Those are missing features and stated facts, not missing tests. Nothing here is an approval to merge
anything, least of all into `main`.

## 4. The pull requests the CODED criteria cite

"on head" counts the files the pull request ADDED that exist on `efc3b23e`; "identical" and "evolved" split
those by whether the blob still matches the pull request's head. Modifications to existing files are not
covered by this test -- section 2's patch-identity row is why no cheap instrument covers them, and it is the
stated limit of this audit.

| PR | state | added | on head | identical | evolved | CODED rows citing it | branch |
| ---: | --- | ---: | ---: | ---: | ---: | --- | --- |
| [1](https://github.com/fullstackfull/lavkoo/pull/1) | merged | 2 | 2 | 2 | 0 | M:50 | `gcc/p0-saudi-baseline-ci` |
| [4](https://github.com/fullstackfull/lavkoo/pull/4) | merged | 2 | 2 | 1 | 1 | A:429 | `gcc/p0-coupon-minimum-boundary` |
| [5](https://github.com/fullstackfull/lavkoo/pull/5) | merged | 1 | 1 | 1 | 0 | A:429,D:376 | `gcc/p0-missing-message-keys` |
| [7](https://github.com/fullstackfull/lavkoo/pull/7) | merged | 2 | 2 | 2 | 0 | A:429 | `gcc/p0-paymera-callback-security` |
| [9](https://github.com/fullstackfull/lavkoo/pull/9) | merged | 7 | 7 | 1 | 6 | M:50 | `gcc/p0-wallet-concurrency-lock` |
| [10](https://github.com/fullstackfull/lavkoo/pull/10) | closed, not merged | 7 | 7 | 3 | 4 | M:943 | `gcc/p0-loyalty-balance-lock` |
| [15](https://github.com/fullstackfull/lavkoo/pull/15) | closed, not merged | 8 | 8 | 2 | 6 | A:429 | `gcc/p0-loyalty-refund-characterization` |
| [17](https://github.com/fullstackfull/lavkoo/pull/17) | merged | 5 | 5 | 1 | 4 | K:411 | `gcc/p0-rma-receive-idempotency` |
| [19](https://github.com/fullstackfull/lavkoo/pull/19) | closed, not merged | 4 | 4 | 1 | 3 | I:383 | `gcc/p1-storefront-middleware-alias` |
| [20](https://github.com/fullstackfull/lavkoo/pull/20) | merged | 1 | 1 | 0 | 1 | A:429,J:409 | `gcc/p0-seller-order-scoping` |
| [24](https://github.com/fullstackfull/lavkoo/pull/24) | merged | 1 | 1 | 0 | 1 | M:663 | `gcc/p0-stock-holds-characterization` |
| [38](https://github.com/fullstackfull/lavkoo/pull/38) | closed, not merged | 5 | 5 | 1 | 4 | I:581,M:1011 | `gcc/p1-storefront-legal-readiness` |
| [43](https://github.com/fullstackfull/lavkoo/pull/43) | closed, not merged | 4 | 4 | 0 | 4 | M:978 | `gcc/p1-legal-acceptance-receipts` |
| [47](https://github.com/fullstackfull/lavkoo/pull/47) | closed, not merged | 10 | 10 | 5 | 5 | A:228,M:978 | `gcc/p1-country-owned-products` |
| [62](https://github.com/fullstackfull/lavkoo/pull/62) | merged | 8 | 8 | 8 | 0 | M:1011 | `gcc/security-customer-password-reset` |
| [71](https://github.com/fullstackfull/lavkoo/pull/71) | closed, not merged | 40 | 40 | 15 | 25 | I:580 | `gcc/p1-platform-admin-api` |
| [74](https://github.com/fullstackfull/lavkoo/pull/74) | closed, not merged | 37 | 37 | 23 | 14 | M:978 | `gcc/p1-staff-country-scopes` |
| [75](https://github.com/fullstackfull/lavkoo/pull/75) | merged | 2 | 2 | 2 | 0 | M:1167 | `gcc/release/security-integration` |
| [81](https://github.com/fullstackfull/lavkoo/pull/81) | closed, not merged | 2 | 2 | 2 | 0 | M:285 | `gcc/release/security-hotfix-ci` |
| [83](https://github.com/fullstackfull/lavkoo/pull/83) | merged | 40 | 40 | 30 | 10 | M:1125,M:1167,M:978 | `gcc/release/gcc-integration-ci` |
| [86](https://github.com/fullstackfull/lavkoo/pull/86) | closed, not merged | 2 | 2 | 2 | 0 | M:285 | `gcc/release/security-hotfix-ci-mariadb` |
| [87](https://github.com/fullstackfull/lavkoo/pull/87) | closed, not merged | 34 | 34 | 19 | 15 | D:801,M:978 | `gcc/p1-storefront-currency` |
| [89](https://github.com/fullstackfull/lavkoo/pull/89) | merged | 1 | 1 | 1 | 0 | I:279,I:282,I:787 | `gcc/p0-coupon-use-count-strict-sql` |
| [90](https://github.com/fullstackfull/lavkoo/pull/90) | closed, not merged | 24 | 24 | 17 | 7 | E:113,E:390,M:978 | `gcc/p1-legal-entity-registry` |
| [96](https://github.com/fullstackfull/lavkoo/pull/96) | closed, not merged | 4 | 4 | 2 | 2 | I:279,I:282 | `gcc/p1-storefront-six-country-isolation` |
| [101](https://github.com/fullstackfull/lavkoo/pull/101) | closed, not merged | 5 | 5 | 3 | 2 | D:234,D:237,M:978 | `gcc/p1-refund-records-order-money` |
| [105](https://github.com/fullstackfull/lavkoo/pull/105) | closed, not merged | 9 | 9 | 8 | 1 | I:582 | `gcc/p1-storefront-legal-review` |
| [107](https://github.com/fullstackfull/lavkoo/pull/107) | closed, not merged | 13 | 13 | 10 | 3 | M:978 | `gcc/p1-storefront-theme-isolation` |
| [108](https://github.com/fullstackfull/lavkoo/pull/108) | closed, not merged | 11 | 11 | 8 | 3 | A:429 | `gcc/p1-seller-market-contract` |
| [109](https://github.com/fullstackfull/lavkoo/pull/109) | closed, not merged | 18 | 18 | 12 | 6 | E:113,E:117,M:978 | `gcc/p1-wallet-ledger-attribution` |
| [111](https://github.com/fullstackfull/lavkoo/pull/111) | closed, not merged | 10 | 10 | 4 | 6 | A:428,I:159,I:628,I:629,I:675,I:719,I:787 | `gcc/p1-storefront-lifecycle` |
| [112](https://github.com/fullstackfull/lavkoo/pull/112) | closed, not merged | 16 | 16 | 12 | 4 | J:409 | `gcc/p1-theme-publish-per-storefront` |
| [115](https://github.com/fullstackfull/lavkoo/pull/115) | closed, not merged | 25 | 25 | 16 | 9 | A:428,I:675 | `gcc/p1-storefront-admin-screens` |
| [116](https://github.com/fullstackfull/lavkoo/pull/116) | merged | 3 | 3 | 2 | 1 | I:258 | `gcc/p1-security-coupon-ownership` |
| [117](https://github.com/fullstackfull/lavkoo/pull/117) | closed, not merged | 5 | 5 | 5 | 0 | I:628,I:629 | `gcc/p1-order-writers-gate-list` |
| [119](https://github.com/fullstackfull/lavkoo/pull/119) | closed, not merged | 3 | 3 | 2 | 1 | I:719 | `gcc/p1-stop-mode-pins` |
| [120](https://github.com/fullstackfull/lavkoo/pull/120) | closed, not merged | 4 | 4 | 3 | 1 | I:258,I:279 | `gcc/p1-coupon-behaviour-pins` |
| [121](https://github.com/fullstackfull/lavkoo/pull/121) | closed, not merged | 5 | 5 | 4 | 1 | I:580 | `gcc/p1-legal-store-pins` |
| [122](https://github.com/fullstackfull/lavkoo/pull/122) | merged | 7 | 7 | 3 | 4 | I:111,I:207,I:383 | `gcc/p1-legacy-behaviour-pins` |
| [123](https://github.com/fullstackfull/lavkoo/pull/123) | closed, not merged | 2 | 2 | 1 | 1 | I:159 | `gcc/p1-notification-stop-pins` |
| [125](https://github.com/fullstackfull/lavkoo/pull/125) | closed, not merged | 8 | 8 | 7 | 1 | I:160 | `gcc/p1-marketing-stop-registry` |
| [128](https://github.com/fullstackfull/lavkoo/pull/128) | closed, not merged | 26 | 26 | 17 | 9 | M:978 | `gcc/p1-market-wallet-loyalty-accounts` |
| [144](https://github.com/fullstackfull/lavkoo/pull/144) | closed, not merged | 2 | 2 | 0 | 2 | D:53 | `gcc/p1-pos-one-selling-company` |
| [146](https://github.com/fullstackfull/lavkoo/pull/146) | closed, not merged | 11 | 11 | 10 | 1 | B:269 | `gcc/p1-catalogue-visible-per-storefront` |
| [147](https://github.com/fullstackfull/lavkoo/pull/147) | closed, not merged | 8 | 8 | 5 | 3 | D:142 | `gcc/p1-storefront-money-and-seo` |
| [148](https://github.com/fullstackfull/lavkoo/pull/148) | closed, not merged | 26 | 26 | 18 | 8 | B:124 | `gcc/p1-product-identity-per-country` |
| [150](https://github.com/fullstackfull/lavkoo/pull/150) | closed, not merged | 28 | 28 | 23 | 5 | K:204 | `gcc/p1-seller-market-scopes` |
| [152](https://github.com/fullstackfull/lavkoo/pull/152) | merged | 40 | 40 | 27 | 13 | D:545,D:629 | `gcc/core-payment-accounts` |
| [153](https://github.com/fullstackfull/lavkoo/pull/153) | merged | 30 | 30 | 15 | 15 | D:140,D:142 | `gcc/p1-order-currency-on-every-surface` |
| [154](https://github.com/fullstackfull/lavkoo/pull/154) | merged | 40 | 40 | 27 | 13 | D:234,D:237,D:545 | `gcc/p1-refund-through-original-account` |
| [163](https://github.com/fullstackfull/lavkoo/pull/163) | merged | 22 | 22 | 15 | 7 | A:732,A:735,I:178,I:181,I:184 | `gcc/p1-marketing-consent-and-unsubscribe` |
| [164](https://github.com/fullstackfull/lavkoo/pull/164) | closed, not merged | 4 | 4 | 1 | 3 | I:129,I:135,I:138 | `gcc/p1-order-notifications-per-storefront` |
| [166](https://github.com/fullstackfull/lavkoo/pull/166) | closed, not merged | 3 | 3 | 3 | 0 | D:545 | `gcc/p1-platform-address-stops-confirming-company-payments` |
| [167](https://github.com/fullstackfull/lavkoo/pull/167) | closed, not merged | 5 | 5 | 5 | 0 | D:801 | `gcc/p1-payment-refuses-a-currency-it-cannot-take` |
| [168](https://github.com/fullstackfull/lavkoo/pull/168) | closed, not merged | 3 | 3 | 3 | 0 | E:255 | `gcc/p1-till-charges-the-server-total` |

## 2026-12-08 — the list, so the measurement can be repeated

This report measured **834 of 834** files added by the closed-unmerged pull requests as present on the integration head, and recorded the
figure without the list. `docs/gcc/tools/collect_closed_pull_request_files.php` now collects it and
`docs/gcc/closed-pull-request-files.json` holds it: **144 closed-unmerged pull requests, 125 of which added a file, 1,303 distinct paths,
every one in the tree and not empty** on `245102a3`. `tests/Unit/Ci/NoWorkOfAClosedPullRequestHasLeftTheTreeTest` reads it in every CI job,
so a recovered file that leaves the tree is a red run rather than a thing nobody looks at again. A path deliberately removed since goes in
`absent` with its reason, where the guard requires it to stay absent.
