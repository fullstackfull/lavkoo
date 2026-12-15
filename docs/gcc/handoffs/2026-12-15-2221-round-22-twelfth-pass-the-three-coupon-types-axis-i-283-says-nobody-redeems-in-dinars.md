# Handoff -- round 22, twelfth pass: the three coupon types axis-i:283 says nobody redeems in dinars

**Written** 2026-12-15, late evening UTC. **Repository** `fullstackfull/lavkoo`. **Branch**
`claude/r22-seven-keys-the-widest-family-left`.

## The last pushed SHA, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left --jq .object.sha
```

- **Branch head: `63d885af5b08cdd36b00850aaf10e29f3880738c`** -- read back from GitHub after the push and equal to the
  local head. The commit that lands this handoff is one further commit on the same branch, pushed straight after it and
  read back the same way; the command above gives whatever the branch points at now.
- **`main`: `d6ab662b8f709c93a2834729b406fd2e09ba1914`** (round 21, pull request 230, merged 2026-12-15). Unchanged.
- **Round 22 on top of main at that head: 21 commits, 167 files, +4,745 / -478**, before this handoff's own commit.
- **Draft pull request [231](https://github.com/fullstackfull/lavkoo/pull/231)** is open for the round: `draft: true`,
  `auto_merge: null`. **Round 22 has no merge approval of any kind** -- register section 0a's "Merge when green" was
  spent on round 21, and section 0b authorizes the draft pull request and nothing wider.

## What this pass did

`axis-i:283` is I1-12's storefront-coupon family. Its third criterion (I1-12.3) is that a coupon created for the Kuwaiti
storefront is stored, shown and redeemed in dinars with no Saudi conversion, and it carried one sentence of its own
limits: *"Only an amount coupon (discount_on_purchase) is redeemed; a percentage coupon with its cap, a free-delivery
coupon and a first-order coupon are not (I1-12.2)."* All three are closed here, as six cases -- sixteen data sets --
appended to `tests/Feature/Storefront/StorefrontCouponRedemptionTest`, the class the row already names, so no new test
file and no CI declaration moved.

| The type | The cases | What they pin |
|---|---|---|
| percentage, capped | `::test_the_cap_of_a_percentage_coupon_is_the_money_of_its_own_storefront`, `::test_a_cap_above_the_share_leaves_the_share_in_its_own_money`, `::test_a_checkout_writes_the_capped_discount_of_its_own_storefront_onto_the_order` | A tenth of the 30.000-dinar cart capped at 1.005 answers 1.005 -- not 3.000 (the uncapped share), not 0.268 (divided by the riyal's rate), not 3.769 (multiplied by it). A cap one step above the share gives the share back. The checkout writes the capped figure onto the order, which is `getGroupWiseCouponArray()` rather than the apply route's own reader |
| free delivery | `::test_a_free_delivery_coupon_waives_the_parcel_in_the_money_of_its_own_storefront`, `::test_a_checkout_writes_the_waived_parcel_of_its_own_storefront_onto_the_order` | Saudi Arabia waives the 25 its cart's shipping method quotes, Kuwait waives the 2.505 typed on the Kuwaiti product, and the platform-money 25 sits unread in the dinar cart. The order records what the parcel cost beside what the coupon took off it |
| first order | `::test_a_first_order_coupon_is_redeemed_in_the_money_of_its_own_storefront` | The amount stored for that market -- 1.505 dinars, 10.00 riyals -- to a customer with no order at all. `CouponCapAndBudgetTest` applies a Kuwaiti first-order coupon already, but sets no currency model, so a conversion could not have shown there |

**Measured, not assumed: the two markets price a parcel from DIFFERENT TABLES.** Off ONE stored `shipping_types` row of
`order_wise`, `ShippingType::where('seller_id', 0)->first()->shipping_type` answers `order_wise` inside the Saudi
storefront and `product_wise` inside the Kuwaiti one, because `StorefrontCurrency::shippingTypeInForce()` forces
`product_wise` for a market that trades in its own currency and owns no shipping methods. That is H1-14's design, and it
is what makes the two legs of the free-delivery cases different figures from different tables rather than one figure
twice.

**No application file changed.** Every bound was already in the code; what was missing was a case that fails when one is
taken out. Four mutations were measured, each reversed to a byte-identical file (`md5sum -c` on all three application
files after the final state): `CouponDiscount::of()` returning `$share` with no cap kills 6 cases,
`shippingTypeInForce()` returning `$stored` kills 4 -- the KUWAITI legs of the two parcel cases and no Saudi leg --
`getGroupWiseCouponArray()` adding `0` instead of the parcel kills the waived-parcel checkout's 4 alone, and dropping
`first_order` from the apply route's discount branch kills the first-order case's 2 alone.

## The checks, every one of them

| Check | Result |
|---|---|
| `php -l` on the test file after each apply | no syntax errors |
| The whole class, before the teeth and after them | `Tests: 58, Assertions: 576, PHPUnit Deprecations: 1.` -- 0 failures |
| Four teeth, one at a time | each kills its own cases BY NAME; all three application files `md5sum -c` OK after the final state |
| `tests/Unit/Ci tests/Unit/Localization`, BEFORE the commit | `Tests: 571, Assertions: 78248, PHPUnit Deprecations: 1.` -- 0 failures, 1 min 35 s |
| The four revision-based gates, AFTER the commit | all four exit 0 |
| `resources/lang` dirty count | 0 at every check |
| The branch ref read back from GitHub | equals the local head |
| `main` re-read from GitHub | `d6ab662b8f709c93a2834729b406fd2e09ba1914`, unchanged |

**The net.** The thirteen directories `php docs/gcc/tools/which_tests_name.php` named for the test file and the tracker
row -- `tests/Feature/Cart`, `Catalog`, `Concurrency`, `Currency`, `Loyalty`, `Reports`, `SalesChannels`, `Security`,
`Storefront`, `Wallet`, `tests/Unit/Architecture`, `Ci` and `Localization` -- ran together on the pushed head:

```
Tests: 16696, Assertions: 168690, PHPUnit Deprecations: 1, Skipped: 354.
```

**0 failures, 0 errors**, 1 h 18 min 51 s. The one deprecation is the repository-wide XML-schema notice every run reports;
the 354 skips are tests that declare an engine or a switch this SQLite run did not have.

## What is NOT done

- **Round 22 is not merged and has no merge approval.** Pull request 231 is a draft. Marking it ready for review,
  enabling auto-merge and merging it are three separate decisions and none has been made.
- **`axis-i:283` is still CODED**, on its unchanged reason: the vendor and seller coupon tools are not given the
  storefront's money, which is work in `docs/gcc/GCC-05-STOREFRONT-CURRENCY.md` rather than a test gap. The write-side
  NULL `customer_id` repair the row also names stays registered as the owner's question.
- **A fixture finding recorded in the helper's docblock, not widened into.** `BuildsSixStorefrontCheckoutWorld`'s own
  comment, *"a shipping method of 25"*, does not describe the cart it leaves behind: it sets neither the
  `shipping_method` setting nor a `shipping_types` row, and the first shipping read DELETES the `cart_shippings` row
  it inserts, so that world charges no parcel at all. The first version of this pass's cases was refused
  `Not_applicable_for_current_shipping_cost` on both storefronts because of it. It wants a card of its own.
- **Two observations carried forward from the pass before**, neither widened into: `CouponService::getCouponData` stamps
  no `storefront_country` and no `status`, with the defaults unverifiable because no migration in this repository
  creates `coupons`; and `FrontendBlogService::getCheckLocale()` runs `foreach (getWebConfig('language') as ...)` with
  no `is_iterable` guard, reachable through any `?locale=`.
- Still open from axis-i:384: the shop, auction and blog layouts render in no test, the invoice in none at all, and the
  customer app (`lavkooapp`) is untouched.

## A correction to card #325's own list, made by reading rather than by writing

The card classifies **axis-i 681** ("every change is permission-gated and audited") as *actionable, not yet taken*. Read
in full, it is not: the row's own text records **"THE FIRST THREE ARE CLOSED, 2026-12-02, round 12"**, and the five
cases that closed them are in the tree under the names the row gives --
`AdminStorefrontLifecycleScreenTest::test_an_admin_without_a_storefront_permission_cannot_pause_a_storefront`,
`::..._cannot_resume_a_storefront`, `::test_the_role_that_holds_the_permission_pauses_and_resumes_the_same_storefront`,
`::test_a_change_records_when_it_was_made_on_the_record_and_on_the_audit_line` and
`::test_every_step_records_what_it_moved_from_and_to_with_its_reason_and_its_person` (22 methods in the class). What
keeps 681 CODED is its fourth item, and that is **already the owner's and already registered**:
`GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE` in section 3 of `OWNER_DECISION_REGISTER.md` -- the console gate ships OFF
and stays OFF, with `CONSOLE_IDENTITY_AND_THE_AS_FLAG.md` as its examination. **No test can move that row.** Nothing was
changed here; this is a read, and the card's list is what needs correcting.

## The first executable next step

Card #325's next row with a real test gap: **axis-i 111** ("the topics Saudi apps already hold keep receiving
messages"). Read it in full first:

```bash
cd /home/user/lavkoo && php -r '$rows = file("docs/gcc/tracker/axis-i-marketing-policies-and-operations.md"); echo $rows[110];'
```

Round 17 already closed its app-constants half. Four items are left uncovered and the row names them: the delivery-man
app (whose repository this programme does not hold), app code beyond those constants, **the rendered browser page,
which is a text scan only**, and whether any device receives anything (the FCM call is faked). Only the third is
writable from here: `PushTopicNamesTest`'s blade check is `grep`, so a case that actually RENDERS the three pages and
asserts the topic list reaches the browser would close one of the four and leave the row honestly CODED on the rest.

Then the same discipline as every pass of this round: write the case that fails on today's code **before** any fix,
reverse each fix on its own to see its own case go red by name, commit, run the four revision-based gates **after** the
commit, push, read the ref back from GitHub, and run the directories `php docs/gcc/tools/which_tests_name.php` names.
After 111 the card holds axis-m's 9 and axis-d's 5.

**Rules that do not move:** do not add an asked spelling to `resources/lang`; do not force-push, reset hard or delete
earlier work; do not merge, deploy, touch production data or enable real payments; do not print secrets in a report;
and do not commit what `graphify update .` writes.
