# Handoff -- round 22 is merged into `main` as `07699b5a`

**Written** 2026-12-16 06:03 UTC. **Repository** `fullstackfull/lavkoo`. **This closes round 22.**

## Read this first

The hold of 2026-12-15 was answered. Asked whether to leave round 22 held or merge it, the owner answered **"Merge
round 22"**, and it is merged. Round 22 is over; **nothing is resumed by this answer**. A session picking this up does
not start round 23, and opening one asks the owner again.

## The last pushed SHAs, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/main --jq .object.sha
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-merge-record --jq .object.sha
```

- **`main`: `07699b5a6f98c1b9b2c8d34a5ba0d7929374abd0`** -- a TRUE merge commit, parents
  `d6ab662b8f709c93a2834729b406fd2e09ba1914` (the previous `main`) and `1f05b27726a6993a29e43d0846009dd7a803ed9c`
  (round 22's head), tree `7d23e1c1be25ea471013dfed3e78e0014ea0a56b`, which is byte for byte the branch's own tree.
  `git rev-list --count origin/main..1f05b277` is **0**.
- **Pull request [231](https://github.com/fullstackfull/lavkoo/pull/231)**: `state closed`, `merged true`,
  `merged_at 2026-12-16T05:59:52Z`, `merge_commit_sha 07699b5a`.
- **This handoff's own commit** is on `claude/r22-merge-record`, cut from the merge commit itself, because `main` is
  not a branch a session pushes to. The branch carries the merge record and nothing else. **Asked whether it should
  become a pull request, the owner answered on 2026-12-16: "Leave the branch".** So it stays as a pushed branch
  with no pull request, and a later session must not open one for it.

## The run the merge rested on, read job by job

[49679238590](https://github.com/fullstackfull/lavkoo/actions/runs/49679238590) on `1f05b277` -- the merge-candidate
head itself, never an older one. All 65 check runs were listed by name before the merge: **62 `success`, 2 deliberate
`skipped`, 1 `failure`**.

- The failure is `Deployment overlay (artifact, deploys nothing)`, which started 00:00:28Z and failed 00:00:43Z.
  Section 0 row 12 of the register records it as unable to go green on ANY pull request and not a CI defect; it is a
  release package built against the deployed server's baseline, not a test.
- The two skips, `The six release stage packages build, apply and roll back on a copy of the baseline` and
  `The storefront-flag ALTER on ${{ matrix.engine }} (measurement, migrates nothing)`, were both skipped at 00:00:26Z
  -- at dispatch, by their own conditions, before anything ran. Neither is a job that failed and was reported as
  skipped.
- Both Storefront engines are green: MySQL 8 at 01:47:38Z, MariaDB 11.4.2 at 01:31:44Z. That is where this round's
  sixteen new coupon data sets run.

Taking 231 out of draft was done immediately before the merge, because GitHub will not merge a draft at all, and for
no other purpose. **Auto-merge was never enabled.** The merge was one call naming one head, with `sha` pinned to
`1f05b277` so it would have been refused had the head moved.

## What round 22 contained

Twenty-three commits over twelve passes. A measuring instrument was wrong three times over, and each repair uncovered
work the owner then decided on. The spelling census was asking the wrong question twice, had never read the
customer-facing storefront, and could not read a key written inside a conditional; **85 keys at 138 call sites** were
repointed on three separate **"Move them all"** answers, recorded row for row in register sections 2a, 2b and 2c, with
**no spelling added to any language file**. One runtime defect came out of tests a tracker row had asked for: the
blog's `?locale=` switch wrote the visitor's language and left the text direction behind it. Then two coupon rows --
`axis-i:259`'s four undriven routes driven and a fifth claim struck, and `axis-i:283`'s capped percentage, free parcel
and first-order coupon each redeemed in the money of their own storefront. Neither coupon pass changed an application
file, because every bound was already in the code; what was missing was the test that proves it.

## What this merge does NOT do

It moves no criterion and raises **no tracker row to MET**. The citation work this round's green run would support was
left undone while the round was held and is still undone: it needs each job read log by log, and it is a round's work,
not a merge's. Nothing is deployed, no production data was touched, no market was activated, no seller app version
changed, and the pilot server still runs `698aa1e` of 2026-11-06. **G0 is open.**

## What is open, and whose it is

- **Whether development resumes at all.** The owner's. "Merge round 22" ended a round; it started none.
- **Three register questions** this round added or sharpened, each with its options measured and none acted on:
  `CouponService::getCouponData` stamping no `storefront_country` and no `status`; the write-side NULL `customer_id`
  repair, with (a) and (b) set out and the backfill question named; and the three-decimal coupon form that loses its
  third decimal whenever `decimal_point_settings` is 2.
- **Three findings recorded deliberately without being widened into**, each wanting a card of its own:
  `FrontendBlogService::getCheckLocale()` runs `foreach (getWebConfig('language') as ...)` with no `is_iterable` guard,
  reachable through any `?locale=`; the `coupons` table's column defaults cannot be verified from this repository,
  because no migration here creates it; and `BuildsSixStorefrontCheckoutWorld`'s comment about "a shipping method of
  25" does not describe the cart it leaves behind.
- **Card #325's remaining rows, if the card is ever resumed:** `axis-i:111`'s rendered browser page, which
  `PushTopicNamesTest` reaches by text scan only, then axis-m's 9 rows and axis-d's 5. **`axis-i:681` is not a test
  gap** -- its first three items closed in round 12 and its fourth is the owner's registered console-state decision.
- Still open from axis-i:384: the shop, auction and blog layouts render in no test, the invoice in none at all, and
  the customer app (`lavkooapp`) is untouched.

## The first executable next step

**There is no coding step, and no round is open.** What a next session does first is read the state and wait for the
owner's word on whether anything resumes:

```bash
cd /home/user/lavkoo && git fetch origin main --quiet \
  && gh api repos/fullstackfull/lavkoo/git/ref/heads/main --jq .object.sha \
  && gh api repos/fullstackfull/lavkoo/pulls/231 --jq '"\(.state) merged=\(.merged) merge_commit=\(.merge_commit_sha)"' \
  && sed -n '11,15p' docs/gcc/EXECUTION_STATE.md
```

**Rules that do not move:** do not add an asked spelling to `resources/lang`; do not force-push, reset hard or delete
earlier work; do not deploy, touch production data, advance `PILOT_BASELINE` or enable real payments; do not print
secrets in a report; do not commit what `graphify update .` writes; and do not merge or release anything else on the
strength of this answer, which names round 22 and nothing after it.
