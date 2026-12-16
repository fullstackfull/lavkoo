# Handoff -- round 22 is HELD at 1d12a02f on the owner's word

**Written** 2026-12-15 23:57 UTC. **Repository** `fullstackfull/lavkoo`. **Branch**
`claude/r22-seven-keys-the-widest-family-left`. **This is the round's closing handoff.**

## Read this first

Asked at the end of the twelfth pass whether to take the one writable item left in axis-i or stop the round, the owner
answered **"Hold round 22 here"**. A session that picks this branch up **does not start a thirteenth pass**. The round
is finished at twelve.

**What the hold is not.** It is not a merge approval. It is not permission to mark pull request 231 ready for review.
It
is not permission to enable auto-merge. Register section 0a's "Merge when green" was spent on round 21; section 0b
authorized ONE draft pull request and was spent opening 231. **Round 22 has no merge approval of any kind**, and
"hold" creates none. If the next instruction is to merge, that is a new decision and it has not been made yet.

## The last pushed SHA, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left --jq .object.sha
```

- **Branch head: `1d12a02fdef9e9b47bfa0f2ac51033e21e4b0b2d`** -- read back from GitHub and equal to the local head.
The
  commit that lands this handoff is one further commit on the same branch, pushed straight after it and read back the
  same way; the command above gives whatever the branch points at now.
- **`main`: `d6ab662b8f709c93a2834729b406fd2e09ba1914`** (round 21, pull request 230, merged 2026-12-15). Unchanged by
  this round and by this session.
- **Round 22 on top of main at that head: 22 commits, 168 files, +4,999 / -478**, before this handoff's own commit.
- **Draft pull request [231](https://github.com/fullstackfull/lavkoo/pull/231)**: `draft: true`, `auto_merge: null`,
  base `main`, body current to the twelfth net.
- Working tree clean. `resources/lang` untouched by every commit of the round (`language-files-unchanged` at exit 0 on
  each). The four committed `graphify-out/` files unchanged, 3,225 communities still named.

## The run on the held head

**[49662615789](https://github.com/fullstackfull/lavkoo/actions/runs/49662615789)** completed at 2026-12-15T23:51:59Z:
**62 jobs successful, 2 deliberately skipped, 1 failure**, and the one failure is `Deployment overlay (artifact,
deploys nothing)`. The four jobs that carry this round's new coupon cases all passed, on real engines rather than only
on the local SQLite net -- `Storefront tests, MySQL 8` and `Storefront tests, MariaDB 11.4.2`, where
`StorefrontCouponRedemptionTest` runs; `Fulfillment + security tests, MySQL 8`; and `Strict-mode staff scope and
platform tests, MariaDB 11.4.2`, where the two coupon-ownership classes ride by name. The run's overall conclusion
reads `failure` because of the overlay alone. **No tracker row was raised to MET on it**: that is citation work, which
needs each job read log by log, and the round is held.

The `Deployment overlay (artifact, deploys nothing)` job fails on every pull request by design -- it is
directory-based rather than change-based, it is not a test and it deploys nothing. Register section 0 row 12 records
it as not a CI defect, and pull request 231 carries one comment saying so, which is why no further comment was posted
when it fired again on this head.

## What round 22 contains, in one paragraph

A measuring instrument was wrong three times over, and each repair uncovered work the owner then decided on. The
spelling census was asking the wrong question twice, had never read the customer-facing storefront, and could not read
a
key written inside a conditional; **85 keys at 138 call sites** were repointed on three separate **"Move them all"**
answers, recorded row for row in register sections 2a, 2b and 2c, with **no spelling added to any language file**. One
runtime defect was found by the tests a tracker row asked for -- the blog's `?locale=` switch wrote the visitor's
language and left the text direction behind it. Then two coupon rows: `axis-i:259`'s four undriven routes were driven
and a fifth claim struck, and `axis-i:283`'s three unredeemed coupon types were redeemed in the storefront's own
money.
Neither coupon pass changed an application file, because every bound was already in the code.

## What is open, and whose it is

- **The merge decision for round 22.** The owner's.
- **Three register questions this round added or sharpened**, each with its options measured and none acted on:
  `CouponService::getCouponData` stamping no `storefront_country` and no `status`; the write-side NULL `customer_id`
  repair, with (a) and (b) set out and the backfill question named; and the three-decimal coupon form that loses its
  third decimal whenever `decimal_point_settings` is 2.
- **Three findings recorded deliberately without being widened into**, each wanting a card of its own:
  `FrontendBlogService::getCheckLocale()` runs `foreach (getWebConfig('language') as ...)` with no `is_iterable`
  guard,
  reachable through any `?locale=`; the `coupons` table's column defaults cannot be verified from this repository,
  because no migration here creates it; and `BuildsSixStorefrontCheckoutWorld`'s comment about "a shipping method of
  25"
  does not describe the cart it leaves behind, since the first shipping read deletes the row it inserts.
- **Card #325's remaining work**, if the card is ever resumed: `axis-i:111`'s rendered browser page, which
  `PushTopicNamesTest` reaches by text scan only, then axis-m's 9 rows and axis-d's 5. **`axis-i:681` is not a test
  gap** -- its first three items closed in round 12 and its fourth is the owner's registered console-state decision.
- Still open from axis-i:384: the shop, auction and blog layouts render in no test, the invoice in none at all, and
the
  customer app (`lavkooapp`) is untouched.

## The first executable next step

**There is no coding step.** The round is held. What a next session does first is read the owner's answer on the merge
question, and until there is one:

```bash
cd /home/user/lavkoo && git fetch origin main --quiet \
  && gh api repos/fullstackfull/lavkoo/pulls/231 --jq '"\(.state) draft=\(.draft) auto_merge=\(.auto_merge) head=\(.head.sha)"' \
  && gh api repos/fullstackfull/lavkoo/git/ref/heads/main --jq .object.sha
```

If the answer is to merge, it is a true merge commit onto `main` after a CI run on the merge-candidate head is read
job
by job -- never on an older head -- and the overlay job is the one expected red. If the answer is to resume instead,
`axis-i:111` is the row, under the discipline every pass of this round used: write the case that fails on today's code
**before** any fix, reverse each fix on its own to see its own case go red by name, commit, run the four
revision-based gates **after** the commit, push, read the ref back from GitHub, and run the directories
`php docs/gcc/tools/which_tests_name.php` names.

**Rules that do not move:** do not add an asked spelling to `resources/lang`; do not force-push, reset hard or delete
earlier work; do not merge, deploy, touch production data or enable real payments; do not print secrets in a report;
and do not commit what `graphify update .` writes.
