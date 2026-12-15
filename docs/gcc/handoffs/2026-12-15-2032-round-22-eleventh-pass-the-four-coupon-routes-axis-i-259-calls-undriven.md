# Handoff -- round 22, eleventh pass: the four coupon routes axis-i:259 calls undriven

**Written** 2026-12-15, late evening UTC. **Repository** `fullstackfull/lavkoo`. **Branch**
`claude/r22-seven-keys-the-widest-family-left`.

## The last pushed SHA, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left --jq .object.sha
```

- **Branch head: `c65ff809b7e87aa430d3845358a60cc900d396f8`** -- read back from GitHub after the push and equal to the
  local head. The commit that lands this handoff is one further commit on the same branch, pushed straight after it and
  read back the same way; the command above gives whatever the branch points at now.
- **`main`: `d6ab662b8f709c93a2834729b406fd2e09ba1914`** (round 21, pull request 230, merged 2026-12-15). Unchanged.
- **Round 22 on top of main at that head: 19 commits, 165 files, +4,324 / -474**, before this handoff's own commit.
- **Draft pull request [231](https://github.com/fullstackfull/lavkoo/pull/231)** is open for the round: `draft: true`,
  `auto_merge: null`. **Round 22 has no merge approval of any kind** -- register section 0a's "Merge when green" was
  spent on round 21, and section 0b authorizes the draft pull request and nothing wider.

## What this pass did

`axis-i:259` carries a sentence listing five routes as driven by nothing: *"creating a coupon (panel add, app store),
the panel export and the app's check-coupon and customers routes have no test"*. Read route by route:

| | |
|---|---|
| STRUCK | `customers` already has a test, and has had one since round 18's customers-served-only work: `tests/Feature/Security/SellerCustomerLookupsStayWithTheShopTest` drives `GET api/v3/seller/coupon/customers` with the switch off, with it on, and from another shop's token |
| CLOSED | the app's `store`, the same store read back through the list, the app's `check-coupon`, the panel's `add` and the panel's `export` -- six cases appended to `SellerAppCouponOwnershipTest` and `VendorPanelCouponOwnershipTest`, the two classes the row already names |
| UNCHANGED | the row stays CODED, because its hold is the owner's ruling on what *"views only their own"* means (register section 2) and no test can supply one |

**No application file changed.** Every bound was already in the code; what was missing was a case that fails when one is
taken out. Six mutations were measured and each was reversed to a byte-identical file (`md5sum -c` after every one):
`store` taking the posted `seller_id` kills 1 case, `store` writing `seller_id = 0` kills 2, `store` taking the posted
`coupon_bearer` kills 1, check-coupon dropping the ownership half of its own line kills 1, `getCouponData` taking the
posted `seller_id` kills 1, and `exportList` dropping its `vendorId` filter kills 1.

## The checks, every one of them

| Check | Result |
|---|---|
| `php -l` on both test files | no syntax errors |
| Both ownership classes, before the teeth | `Tests: 93, Assertions: 401, PHPUnit Deprecations: 1.` -- 0 failures |
| Six teeth, one at a time | each kills its own case BY NAME; all three application files `md5sum -c` OK after each |
| The four revision-based gates, AFTER the commit | all four exit 0 |
| `resources/lang` dirty count | 0 at every check |
| The branch ref read back from GitHub | equals the local head |
| `main` re-read from GitHub | `d6ab662b8f709c93a2834729b406fd2e09ba1914`, unchanged |

**The net.** The thirteen directories `php docs/gcc/tools/which_tests_name.php` named for the two test files and the
tracker row -- `tests/Feature/Cart`, `Catalog`, `Concurrency`, `Currency`, `Loyalty`, `Reports`, `SalesChannels`,
`Security`, `Storefront`, `Wallet`, `tests/Unit/Architecture`, `Ci` and `Localization` -- ran together on the pushed
head:

```
Tests: 16680, Assertions: 168510, PHPUnit Deprecations: 1, Skipped: 354.
```

**0 failures, 0 errors**, 1 h 20 min 16 s. The one deprecation is the repository-wide XML-schema notice every run
reports; the 354 skips are tests that declare an engine or a switch this SQLite run did not have.

## What is NOT done

- **Round 22 is not merged and has no merge approval.** Pull request 231 is a draft. Marking it ready for review,
  enabling auto-merge and merging it are three separate decisions and none has been made.
- **`axis-i:259` is still CODED** and stays so until the owner rules on what *"views only their own"* means. Two limits
  of its evidence remain: only the shop owner's token is built (neither a seller staff token nor an API key), and the
  shared world's tables are inferred from the models and migrations rather than from `installation/backup/database.sql`,
  which is not in this repository.
- **An observation recorded, not widened into.** `CouponService::getCouponData` never calls
  `CouponCountry::attributesOfNewCoupon` where the admin's `getAddData` does, so a vendor-added coupon gets no
  `storefront_country`; and the panel writes no `status` where v3 writes `1`. What the columns default to cannot be
  verified from this repository, because no migration creates the `coupons` table here. It wants a card of its own.
- **A finding recorded, not widened into.** `FrontendBlogService::getCheckLocale()` runs
  `foreach (getWebConfig('language') as ...)` with no `is_iterable` guard -- the fatal `getDefaultLanguage()` carries a
  guard against, reachable through any `?locale=` on a fresh or partly configured install. It wants a card of its own,
  with a reproducer written first.
- Still open from axis-i:384: the shop, auction and blog layouts render in no test, the invoice in none at all, and the
  customer app (`lavkooapp`) is untouched.

## The first executable next step

Card #325's next row: **axis-i 283**. Read it in full first:

```bash
cd /home/user/lavkoo && php -r '$rows = file("docs/gcc/tracker/axis-i-marketing-policies-and-operations.md"); echo $rows[282];'
```

Then the same discipline as every pass of this round: write the case that fails on today's code **before** any fix,
reverse each fix on its own to see its own case go red by name, commit, run the four revision-based gates **after** the
commit, push, read the ref back from GitHub, and run the directories `php docs/gcc/tools/which_tests_name.php` names.
After 283 the card still holds axis-i 681 and 111's citation half, then axis-m's 9 and axis-d's 5.

**Rules that do not move:** do not add an asked spelling to `resources/lang`; do not force-push, reset hard or delete
earlier work; do not merge, deploy, touch production data or enable real payments; do not print secrets in a report;
and do not commit what `graphify update .` writes.
