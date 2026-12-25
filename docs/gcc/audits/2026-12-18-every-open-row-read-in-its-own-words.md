# Every open row read in its own words (2026-12-18 and 2026-12-19)

The completion directive asked that no criterion be called impossible to work on because an earlier report had filed it so. The 182 criteria that were not MET on those two days were read
one by one, and this is what the reading found. It stood on [the dashboard](../FINAL_COMPLETION_DASHBOARD.md) until 2026-12-24 and was moved here as it was, with the figures of its own days; a
sentence that names a later day was added on that day. **It says what was true then.** What waits today is in [`WHAT-WAITS-ON-SOMEONE-ELSE.md`](../WHAT-WAITS-ON-SOMEONE-ELSE.md).

The four lists of the directive: A is remaining development, B is verification and testing, C is decisions of the owner, D is launch and operations.

## 1. What each list held

**Read list A before trusting it.** `nothing of the kinds above` means the criterion's sentence names no blocker, which is the honest
answer and not a claim that the work is waiting to be typed. The directive asks that these be re-audited rather than assumed closed,
and that re-audit is finished for all 182 that were open that day: what every axis of it found is the last paragraph of this section.

**List B was re-audited criterion by criterion on 2026-12-18, and it read 19.** The directive asks that a criterion not be assumed
non-executable because an earlier report classified it so, and reading all 19 moved seven of them. Twelve say in their own words that
a switch ships off or a migration has not run, and stay. List B was 13 after it. Four name an answer only the owner can give -- an
architectural key (`a:211`), a report's layout (`d:145`), what a refund owes after a rate change (`d:241`), and what counts as a large
refund with who may be a second approver (`g:297`). One needs a second market with a shelf in a real installation (`m:757`), which is
the deployed install. One needed a legal reading nobody has given (`m:1015`; the examination is written since 2026-12-23). The seventh, `d:143`, said it stays CODED because the
per-row decimal places are "still read from the platform setting at print time", which "no run can close" -- and reading the CODE showed
that sentence was false when it was written, and that the run the row itself cites had already run green on the three tests that
disprove it. It was corrected and raised to MET, which is why the criteria not MET were 182 that day and not 186. No criterion of list B
turned out to have code left in it, and the blocked list's `closable by code` table was empty again that day.

**List D was read the same way the next day, and it read 28.** One row was standing on a reason already answered: `m:979` said it
stayed CODED on "ten undecided scopes, which no run can decide", and the register it is read from had FOUR of those the day that was
written, not ten, and has had none since the day after, when `8fcf0495` decided all four. It was raised to MET, which is why list D was
47 after it. One row was in the class by a phrase that is not its blocker: `i:659` matched `real database` inside a parenthetical saying how a
FIXTURE was rendered, while its own verdict waits on a device run, and it is filed as a device now. Six (`e:28`, `e:48`, `e:49`,
`e:375`, `e:438`, `j:426`; `e:375` is MET since 2026-12-22) stay where they are and genuinely need a disposable copy of the real database -- and each ALSO waits first on
the owner listing a market, or on E-01 or E-07, so the blocked list now names them for the one consolidated owner-decision report. (Since
2026-12-23 those six are built or MET: a behaviour that ships off is proved by its own test, and listing a market is no longer what any of them waits on.) The
other twenty are correctly filed, and two of them had a CODE half their own text named: `m:998` and `m:1152` say "there is neither a
guard nor a record", and the guard was this repository's to write while only the administrator can supply the record. **That guard was
written the same day.** `docs/gcc/migration-run-paths.json` and `tests/Unit/Ci/NothingRunsAMigrationButThePathsThisRegisterNamesTest`
(9 tests, 3,859 assertions) now re-measure on every run what had been read off the refs once: no workflow, deployment script or composer
hook runs a migration, every database CI talks to is a service container on `127.0.0.1`, and no workflow names a secret at all. The part
a reading of the workflows alone gets wrong is in the register: the application itself ships SEVEN paths that can run one -- the
optimization screen posted with `optimize_type=migrate`, the software update that migrates after an uploaded zip is extracted over the
tree, the add-on publish whose `migrate` sits in a silent `catch`, the trait those call, two installer paths on route files
`RouteServiceProvider` does not load, and `database:refresh`, whose refusal must stay in front of its wipe. So the criterion is a
property of what an administrator does, not of what the code forbids. `m:998` went MISSING to CODED; neither row can be MET, because no
test can supply the record of what ran on the live server.

**The twelve list B left in place were read the next day, and none of them moves.** Each names a switch that ships off in
`config/gcc.php` or a table that starts empty, and nine were confirmed on the switch itself. What the reading found was in the rows'
reasons. `d:637` stood on two and one is retired: its "neither test has been executed on a real engine" is false, because
`GatewayReturnIsConfirmedWithTheGatewayTest` and `APaidPaymentNobodyReturnedFromIsSettledTest` both ran green in run 49193607120, jobs
151334396071 and 151334396122, and its "a draft on main" half is stale -- the verification service, its state object, the Paymob inquiry
and both test files are on `origin/main`. `d:238` and `d:553` looked like a CODE half each behind the dormancy; **one was, and one was
this page's own error.** `d:238` was real -- 2 of the 6 money paths that return money asked what was PAID -- and was taken the next day:
the two cancellations are one rule, and it now asks `RefundPayout` for the share of the original payment, so **4 of 6**, with the teeth
proved by reverting the service and watching three of eight cases go red. The last two are the "return amount" screens, which convert
nothing at all, so there is no rate in them to take out. `d:553` was NOT real: this page said the gateway refund path still reads the one
platform settings row, which that row had already struck out itself -- "what the row still waits on is therefore not the refund". It
waited on a real engine and on settlement, and the engine half is retired too, by the same run 49193607120 whose `Payment tests` jobs run
`tests/Feature/MyFatoorah` against bytes identical to `origin/main`. It stays CODED on settlement alone. So list B was to be read as 13 with
one row of list A inside it, and read this page as a thing that can be wrong about a row by quoting the oldest sentence the row holds.
`e:415` named a record error this repository could fix: it said a stated test count "is false for one of two
counts", and it was false for BOTH. Asking PHPUnit for the count of every `ClassName (N)` claim written under `docs/` found 25 stale
counts in ten documents, **every one an undercount**, by 1 to 115 -- no test was removed, the documents were written before more were
added. Twelve were corrected in the seven documents that speak in the present tense, thirteen left in three that say they record a day,
and `EveryTestCountADocumentStatesIsThePhpunitCountTest` (5 tests, 353 assertions) now re-measures all of it -- asking PHPUnit, not
counting `public function test_`, because a `#[DataProvider]` method is as many cases as the provider has rows.

**And list A itself was read one by one, 2026-12-18, which took it from 23 to 11.** The 17 criteria the
blocked list filed under `nothing of the kinds above` were counted here as REMAINING DEVELOPMENT, and that class says only that no
pattern recognised the blocker -- never that there is work. Thirteen of the seventeen are not development. Nine are a question only
the owner can answer: who owns a promotion's market (`a:234`), whether an Amazon listing gets a row per marketplace rather than one
per account (`h:484`), whether report 10's test packages B14 to B17 and A14 are approved (`m:1193`, decided on 2026-12-22 under the
delegation: the one axis that was missing is written, and the packages are packages of tests and not axes), which branch each authorization
covers (`m:1387`), whether a pull request is opened for the hotfix line so its tip can get a run at all (`m:287`, which needed none: its whole suite is green on both engines since 2026-12-24), and four criterion
restatements where the behaviour was chosen deliberately and the wording was never updated (`i:137`, `i:683`, `m:963`, `m:24`), which
took that family in the register from five to nine. One needs the cast of `live_values` changed to `encrypted:array`, which rewrites
every credential already stored (`g:341`, decided and built otherwise on 2026-12-22). Two needed a reading this track may not give: a class a machine cannot check is right
(`m:949`, whose ORDER git answers since 2026-12-23) and 118 rows of another account's report, which the collaboration rule says is not overwritten (`m:1090`; what they leave out stands beside the report since 2026-12-23). Each was filed
with the criterion's own sentence as its evidence, and each owner question went into the register, so the consolidated report still
maps every waiting criterion to a question somebody wrote down. **Of the four rows left in the class, three have real code in them**
-- a two-market product world no fixture builds (`b:52`), a push channel with no per-customer recipient and an SMS channel with no
marketing sender (`i:181`, `i:184`) -- and all three are noted as ALSO waiting on an answer. The one piece of pure code the reading
turned up was taken the same day: `m:949` stayed CODED on "no CI step rejects a pull request whose boxes are all empty", and now one
does. `scripts/ci/pull-request-declares-its-reuse-class.php` reads the six reuse classes out of the template itself, requires exactly
one ticked and requires the field that says where the class was recorded to carry an answer, and the `reuse-class-declared` job runs it
on every pull request, with the body passed through `env:` because a body interpolated into a `run:` line is a script injection into
this repository's own CI. The row stayed CODED because a body can be typed; since 2026-12-23 a second step reads the order out of git.

**Then the seven rows of `one of the two app repositories` were read the same way, which took list A from 11 to 5.** That
class is the other half of list A, and it says only that the criterion's sentence names an app repository -- never that the work is
in one. Six of the seven were not. Four are an answer only the owner can give: branch protection on the apps, which is a
repository-admin action nobody here can take (`m:376`); two verifier passes a container restart lost (`m:1303`), which this reading
took for passes nobody could run again. Neither is written off, decided on 2026-12-22: GitHub still answers for every head of that
batch, so the CI pass is finished; the completeness pass over the rows that were not MET at one commit is finished as well, and its
answers are `docs/gcc/tools/data/completeness-pass.json`; whether "requests that leave" means the paths that START
a sale, where five do leave and each was chosen deliberately (`i:660`); and whether the seller app follows a storefront theme at all, which
is risk R-117 (`k:413`), settled and built on 2026-12-23: it follows none. One needs production's own schema: 70 of the 166 tables the code names are
created by no migration, and the baseline dump is in no ref, so that reading said the shape cannot be built here (`b:214`); on 2026-12-24 the world of a test was served instead, and the pair runs.
One was filed as a device (`d:382`) and is MET since 2026-12-22: its sentence asks for none. **The seventh is real code and stays** -- `i:285`, the
vendor and seller coupon tools, which are still not given the storefront's money, and that work is in THIS repository. Each
reclassification is anchored on a sentence quoted from the criterion itself and recorded in a tracker note, and each owner question
went into the register, which is why the restatements family there is ten rows and not nine.

**And the seventh was then written, the same day, which is what took list A from 5 to 4.** `i:285`'s last clause --
the vendor and seller coupon tools not being given the storefront's money -- was measured before it was believed: a shop granted
Kuwait alone, typing a minimum purchase of 10.505 dinars and a discount of 1.505, had both figures stored divided by the RIYAL's
rate of 3.75 and the coupon stamped as the default storefront's, on BOTH seller surfaces -- so the market it was typed for would
never have offered it and Saudi Arabia would have offered it at a Saudi reading of a Kuwaiti figure. The fix is the admin's own two
seams asked a different question: a third `money.market:seller-coupon` value on `ScopeMoneyToMarket`, which takes the market from
the seller for a new coupon and from the coupon itself for an edit, and a `newCouponAttributes()` beside the product stamp
`SellerMarketScope` already had. Nine cases, both surfaces, with the dormancy of a shop that holds no market pinned and each half of
the fix reverted on its own to see which cases it holds up. That row is now CODED waiting on a run rather than filed against an app
repository, so what remained in list A was the four `nothing of the kinds above` rows alone.

**Every one of the 182 had been read in its own words that day, and the last 127 of them on 2026-12-18.** The directive asks that no
MISSING or CODED criterion be called non-executable because an earlier report classified it so. The classes above were read class by
class; the axes are the partition that cannot double-count, and all thirteen are now read -- e (19), i (23), l (7) and b (6) in the
days before, then c (2), f (3), g (6), j (5), a (12), h (11), k (12), d (19) and m (57) today, which is 55 + 127 = 182.
**No application code that this track may write was found in any of them.** Four rows read as though work remained and were checked
against the code rather than against their own prose. `a:230`'s 107 unclassified model tables were the platform dump's, which
`installation/backup/database.sql` holds and no ref does; since 2026-12-23 each has a written owner, read from the code that uses it.
`k:206`'s four seller reads that asked no market were a question about what a figure MEANS; it was decided on 2026-12-23, the figure
and the name beside it are of the markets the caller holds, and none is left. `d:145`'s "only the courier-cash one is done" is the
oldest sentence in a row whose later entries record all four surfaces built and measured through real routes. And `d:238`'s two
unwired money paths credit `edit_return_amount` raw, with no conversion in them to take out -- whether an order edit's return is a
share of the original payment is the owner's question, which is the class that row is in.

## 2. Two measurements of the same days

**The tracker's `(10) Next coding task` field is not the backlog, and 213 of its entries are stale. Measured 2026-12-18.**
Each of the 359 requirement cards carries a `(10) Next coding task` line, and the directive asks for the real number of
remaining programming work rather than the number of MISSING criteria -- so that field is the obvious place to look, and it does not
answer. 40 of the 359 read Done, None or Nothing. The other 319 read as work. They are not 319 open pieces of
work: **213 of them sit on a card whose every criterion is already MET and proven**, which is the state 247 of the 359
cards are in. The field was written once, during Discovery, and was never refreshed as rounds 14 to 23 merged -- 79 of those 213 name a
pull request number or a `gcc/` or `wt/` branch, 48 distinct pull request numbers between them, and all three repositories have zero
open pull requests (`docs/gcc/pull-request-landscape.json`), so what those 79 ask for cannot be started as written. The remaining 106
open fields sit on the 112 cards that still hold a CODED or MISSING criterion, which is to say they belong to the 182
criteria of section 1 -- every one of which has now been read in its own words, with no application code this track may write in any of
them. **So the honest count of remaining programming work is the one section 1 gives, not 319.** The field is left as written, because
what each entry recorded was true on the day it was written and the criteria beneath it are the half that has been maintained.

**Both apps reach only endpoints this backend serves. Measured 2026-12-18.** The directive asks that the two apps' core
functionality be checked, and the one part of it that can be measured without a device is the contract. The apps compose **166 full
API paths** between them -- 70 in `lavkooapp` and 96 in `lavkooappseller` -- read out of the `AppConstants` strings together with the
call sites that interpolate them, with a commented-out call and a local cache key excluded by name. **Every one of the 166 resolves to
a route this backend registers**, against `tests/Fixtures/routes-on-main.txt`, the 2,400-line route surface
`Tests\Feature\Storefront\SaudiRouteSurfaceTest` holds this tree to. Nothing was found that the backend does not answer, in either
app. The version halves of the same question are settled too: `app/Traits/UpdateClass.php` seeds all three app floors at `14.1`, the
customer app declares `16.2.1` and the seller app `16.2.2`, and each app's own comparison returns "no update required" against that
floor, which `test/release_version_test.dart` and `test/app_version_gate_test.dart` pin.

Separately, this is where that reading found its one gap and where the gap now stands. The Super Admin API serves **23 distinct paths**
under `api/platform-admin/v1` -- 25 registrations, because `devices` and `sessions` each answer two verbs -- and on 2026-12-18 the seller
app's `lib/features/platform_admin` shell called eleven of them, leaving twelve served and called by nothing. **It calls all 23 today.**
Measured again on 2026-12-19 against `routes/rest_api/platform_admin.php`: 21 literal paths in the shell's repository layer, plus
`sessions/$id` and `devices/$id`, which it builds by interpolation. The twelve were closed one at a time between `e37c213` and `8074e71`
on the app's own branch -- the orders, returns, inventory, sellers, logistics, configuration, reports, alert-devices, export and
seller-name screens, each against a backend half that was already served and already tested, and `auth/step-up`, which the export flow
needs. So **no served Super Admin route is unreachable from the app**, and what axis L still holds is not an app-caller gap.
