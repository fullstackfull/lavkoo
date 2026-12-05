# Handoff — 2026-11-29, for the next Claude account

Supersedes `HANDOFF-2026-11-28-NEXT-ACCOUNT.md`. Read `docs/gcc/EXECUTION_STATE.md` next; its round-4 section has
the detail and the lessons, and the lessons are a list of mistakes already paid for.

## Where everything is

| Repository | Branch | SHA | State |
|---|---|---|---|
| `fullstackfull/lavkoo` | `gcc/development` | `0aed6891` | round 4 merged and pushed, plus round 5's re-measurement pass |
| `fullstackfull/lavkooapp` | `gcc/r3-customer-app` | `a19c522` | 1,099 passed / 108 skipped, run after the merge |
| `fullstackfull/lavkooappseller` | `gcc/r3-seller-app` | `eaa18b9` | 1,997 passed / 2 skipped, run after the merge |

Round 5's Track M (`wt/m`) and Track K/L/J (`wt/klj`, `wt/klj-app`, `wt/klj-seller`) were STILL RUNNING when this was
written. **Before you do anything else, run `docs/gcc/tools/worktree-tips.sh`** — it lists every worktree holding
commits `gcc/development` does not, and those two will be on it.

**Figures (`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` — never type a number it can print):
1,609 in code of 1,758 (92%) · 1,192 proven (68%) · 149 missing.**

The denominator is 1,758 and not 1,754: four criteria were split because one line held a provable half and an
unprovable one. That is the honest record, not a moved goalpost.

## The container is EMPTY when it starts. Do not pay for this twice.

No `vendor/`, no database server, no Flutter. The set-up is saved as the setup script of a personal cloud
environment named **LAVKOO GCC**, attached to all three repositories; a session started on it has the packages and
the dependencies already. By hand it is:

    apt-get update && apt-get install -y --no-install-recommends mariadb-server php8.3-bcmath strace
    mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
    /usr/sbin/mariadbd --user=mysql --datadir=/var/lib/mysql &
    cd lavkoo && cp .env.example .env && composer install --no-interaction --prefer-dist --no-progress

Run `composer install` TWICE. GitHub's zipball API answers 403 or times out through the session proxy, so composer
clones every package from source and one transient timeout aborts the whole install — which is what happened here.
Flutter 3.47.0 (the version both app CIs pin) is a separate 1.5 GB download, deliberately not in the script:

    curl -fL -o /tmp/f.tar.xz https://storage.googleapis.com/flutter_infra_release/releases/stable/linux/flutter_linux_3.47.0-stable.tar.xz
    tar -xJf /tmp/f.tar.xz -C /home/user && git config --global --add safe.directory /home/user/flutter

## THE INTEGRATION GATE IS FINISHED, and the failure has a name

`scripts/ci/gate-in-chunks.sh` ran the whole suite as ten chunks: **22,430 tests, 904,163 assertions, 66.6 minutes,
every chunk's own phpunit exit code recorded.** 22,430 is exactly what `--list-tests` counts, so nothing was skipped.
The one `F` the previous account could never name:

    AdminSalesChannelsHygieneTest::test_the_transports_refusals_are_the_exceptions_own_list
    a ChannelUnavailableException reason has no words on the listing screen: ['marketplace_ambiguous']

Fixed, and a worse second instance found behind it: being in `ListingLabels::CHANNEL_REFUSALS` does not give a code
words — `ChannelLabels::FAMILIES` does, and the hygiene test never read it, so `market_stopped` had been printing as
a bare code for several commits too. Three hand-kept lists have to agree and only two pairs were guarded.

**Correct the previous handoff's arithmetic rather than inheriting it.** It said 14,644 tests with the failure near
11,505. This tree has 22,430, so 14,644 was a subset run and that index pointed nowhere.

## Run the gate like this

    EXPECT_DB_DRIVER=sqlite scripts/ci/gate-in-chunks.sh                       # the whole suite, ten chunks

    EXPECT_DB_DRIVER=mysql DB_CONNECTION=mysql DB_SOCKET=/run/mysqld/mysqld.sock \
    DB_DATABASE=pharmacy_testing DB_USERNAME=root DB_PASSWORD= \
    scripts/ci/gate-in-chunks.sh --chunks scripts/ci/gate-chunks-real-engine.txt --partial --config phpunit.mysql.xml

**`--config phpunit.mysql.xml` is not optional for the second one.** `phpunit.xml` pins SQLite with `<server>`
entries that OVERRIDE the environment, so without it the real-engine gate is a SQLite run wearing the engine's name.
**`DB_SOCKET`, not `DB_HOST`:** `root` over TCP answers 1698 here and only the socket authenticates; a run given
`DB_HOST=127.0.0.1` errors every test and reads exactly like broken code. Two tracks each lost time to that.

The real-engine list has NOT been run yet. It is the largest single piece of evidence still missing, because **125
concurrency tests skip on SQLite** — in-memory SQLite is private to one process and its grammar compiles
`lockForUpdate` to nothing, so the wallet race, the coupon atomicity race and the channel-dispatch race are unproven
by any green SQLite gate.

## What the gate is for: five green branches do not make a green merge

Both rounds' cross-track failures were invisible to every branch by construction:

- `SaudiLiteralsAllowListTest` went red on a `SAR` literal one track added, because that guard reads the WHOLE
  platform's code. Naming it in the allow-list is the wrong fix: the list's second assertion exists to say the count
  of Saudi defaults must not GROW. The literal was a duplicate of a default `config/operational_costs.php` already
  holds, so it was removed.
- Two route guards went red because another track's new routes were undeclared — and declaring them enrolled those
  routes in a database-failure case that then exposed a hole in the case itself: its arming matched only
  `insert|update`, and the new route REMOVES a row, so the armed failure never fired and the case would have passed
  while proving nothing.
- A refund dormancy pin that hashes the payout's SQL went red on a centralising helper. Its author's own measurement
  found the change touched **twelve** sites; the pin covered one.

So: merge everything, freeze, run the gate once, then dispatch CI once. In that order.

## Decisions waiting on the owner — nothing else waits on these

1. **The wallet race fix shape.** Root-caused to `Helpers::sales_commission_before_order()` (`app/Utils/Helpers.php`),
   which re-reads the carts table inside the order transaction and indexes `[0]` unguarded. Four options costed with
   a recommendation in `docs/gcc/WALLET-RACE-COMMISSION-FIX-RECOMMENDATION.md` — option C, refuse inside the
   transaction beside the coupon check, using the `OrderRefused` mechanism already built. Reproducer committed.
2. **Two credential write paths cannot complete.** `PaymentMethodController::update()` (payment gateways) and
   `SMSModuleController::update()` both hand an ARRAY to `SettingRepository::updateOrInsert()`, which goes
   `AuditedBuilder::updateOrInsert()` → `toBase()` and bypasses the model's `array` cast, so the array is bound raw
   and the write dies. Reproduced directly: array fails, `json_encode`d succeeds. `UpdateClass` (the installer)
   encodes first, which is why the install path works and the admin-edit path does not. Pre-existing. The fix is one
   line at each site plus a round-trip test; credentials are the owner's.
3. **The MyFatoorah initiation half truncates a dinar.** `PaymentInitiationService::start()` rounds to two decimals
   before the gateway is told, so 10.234 KWD is charged as 10.230 — and the shortfall is INVISIBLE because both
   amount checks go through `MyFatoorah\Money`, which works in whole halalas: 10.234 and 10.23 are both 1023 and the
   order is released as fully paid. Bounded today only by `myfatoorah.currency` shipping `SAR`. Cannot be fixed
   alone: initiation and `Money` are one financial change.
4. **`Analytics::currency()` stamps the currency MODEL, not a currency** — `single_currency` truncated to
   `single_c`. No reader existed before K-04.2's, which degrades a non-ISO value to the base currency, so no figure
   moves; fixing the writer changes stored values and leaves old rows mislabelled.
5. **`ShippingZone::matchesCountry()` does not normalise** and receives the address book's English NAME. Nothing has
   broken because every test in `ShippingZoneRateTest` stored `SA`. The day H1-08's cross-border table is written, a
   zone naming `KW` matches no Kuwaiti address. Fixing it makes a zone named `SA` start matching addresses it does
   not match today — it moves a charge on a live Saudi shop. Pinned, not fixed.
6. **A closed account can orphan an order.** `holdsMoneyOrHistory()` weighs the two ledgers and nothing else,
   `orders.customer_id` has no foreign key, and the in-flight check only refuses while an order is on its way.
7. `gcc.payments.amount_in_the_currencys_minor_unit` release; E-02's account opener (InnoDB deadlock both ways);
   G-16's encryption at rest; G-12's entity dimension (`legal_entities.country` is UNIQUE, so an entity scope selects
   the same rows as a country scope — a restatement is recommended); and the rest of
   `docs/gcc/tracker/owner-decisions.md`.

**The three-decimal payment question is ANSWERED and was never a platform defect.**
`payment_requests.payment_amount` is `DECIMAL(40,20)` in this repository's migrations. The `DECIMAL(24,2)` in every
earlier note was the TEST HARNESS's own column, so every three-decimal test measured a column four fils narrower
than production and a tracker entry recorded the harness's truncation as a platform defect. The fixture now reads
the scale out of the migration. What is open is one production FACT: whether `2026_05_07_000001` has run live.

## What is left, measured

149 missing. **Card-level, 125 sit on cards naming an open owner decision or an outside dependency and 24 on cards
naming neither** — but that 24 is a FLOOR, not the figure: the measure counts a whole card as blocked when one of
its criteria is, and M2-09 is the worked example (four criteria under open cross-border decisions, at least two of
them plainly codeable). The tracks' own per-criterion triage is higher. Either way the direction is not in doubt:
**most of what remains waits on the owner or an outside party, not on engineering.** The owner's decision list, not
capacity, is the binding constraint now.

**Re-measuring beats building.** Round 5's re-measurement track wrote no runtime code at all and moved 4 criteria,
corrected 16 stale texts and confirmed 51 of 66 blocked — and five of those texts contradicted a MET criterion on
their own card. Across both rounds, more than twenty records said something did not exist when it did, and two
criteria reached MET on work already finished and tested. Re-measure before you code.

## Things that will cost you a session if you do not know them

- **A worktree is not the coordinator's to reset until its track has handed back.** I reset one onto the merged tip
  while it was still working and silently discarded six commits. `git status` says CLEAN in that situation, because
  a clean tree at a branch's new position is byte-identical to one at its old position, and `git diff` shows nothing
  either — a discarded commit is invisible to both. `docs/gcc/tools/worktree-tips.sh` is the check; run it before
  resetting, before merging, and after merging against every SHA a track reported. A track that has reported once
  may still be working.
- **`$?` after a backgrounded or wrapped command is the wrapper's.** `echo "exit: $?"` on the very next line.
- **phpunit exits 0 for a path that does not exist**, and prints its failure list only at the END.
- **A fixture narrower than production lies as badly as one wider.** Build a dump-table fixture from the platform's
  own migration, not from a typed-in shape.
- **A count in a test's NAME is checked by nothing.** One said "sixteen" while the registry held fourteen.
- **Resolve a count conflict by running the code.** Two tracks edited the same two `assertCount` figures; base 10/4,
  one added 1+1, the other 2, the branches said 11/5 and 12/4 and the truth was 13/5 — in neither branch.
- **Confirm a teeth-check mutation landed** (print the occurrence count) before calling a test toothless.
- `.env.example` names 15 of the 101 `GCC_*` switches the config reads. It changes no behaviour — the only two that
  default on are the owner-approved C-16 till gate and MFA-required — but it is not the register it reads as.

## Forbidden without the owner's approval (unchanged)

Merging to `main`; production deploy; production data access or real balance migration; activating any country or
market; changing a financial control in production; weakening a security or financial guard; force push or history
rewrite; changing either app's version without verified release evidence.
