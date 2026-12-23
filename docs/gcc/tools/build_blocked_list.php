<?php

/**
 * Builds `docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md`: of every criterion in the tracker that is not MET, which ones a session can still close
 * by writing code, and which ones wait on somebody or something outside this repository -- a finance or product decision of the owner's, a
 * human reviewer, a device or an app store, a staging environment, production data, a switch that ships off, or source an add-on holds.
 *
 * The owner asked for this list in the round-23 instruction, point 8: "اعزل المتطلبات التي تنتظر قرارات مالية أو مراجعات بشرية أو أجهزة أو
 * Staging في قائمة واضحة ومختصرة" -- isolate what waits on financial decisions, human reviews, devices or staging, in a clear, short list.
 *
 * Why generated and not written: a hand-written list of 190-odd rows is stale the day after it is written, and the project has been through
 * that twice already -- `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` was written against 130 CODED / 89 MISSING and three merges later described
 * a world that no longer existed. This reads the criteria where they are, every time it runs, and classifies each by WHAT ITS OWN TEXT
 * SAYS it waits on. A reader who doubts a verdict can open the line and read the sentence the pattern matched.
 *
 * The classes are tried IN ORDER and the first match wins, because a criterion often names two blockers and the list must say the one that
 * has to move first. A dormant switch is behind an owner decision (turning it on is the owner's), so `owner decision` is tried before
 * `dormant switch`; absent add-on source is tried before either, because no decision reaches code that is not here.
 *
 * Three limits, stated rather than left to be assumed:
 *  - It reads the criterion's own sentence, so a criterion that states no blocker lands in `nothing of the kinds above`, which is the
 *    honest answer and not a claim that it is actionable. Those are listed in full so the next session reads them rather than re-deriving
 *    which they are.
 *  - A row whose text is STALE is classified by the stale text. Correcting the text is the fix, not teaching this tool the exception.
 *  - It counts CRITERIA, not requirements. One requirement can hold several, so these figures do not add up to a requirement count.
 *
 * Read-only on everything except the list itself. `tests/Unit/Ci/TheBlockedListIsWhatItsToolProducesTest` runs it in `--check` mode.
 *
 * Usage: php docs/gcc/tools/build_blocked_list.php [--check|--closable-by-code]
 *   --check             write nothing, exit 1 when the committed list is not what this would write
 *   --closable-by-code  print the CLOSABLE_BY_CODE table as JSON, for the guard to read exactly
 *   --of-class=<name>   print the criteria of one class as JSON, for a generator that writes about that class alone
 *   --read-rather-than-matched  print the READ_RATHER_THAN_MATCHED table as JSON, for the same reason
 *   --also-waits-on-an-owner-decision  print the rows whose class is right and whose first dependency is a decision
 *   --emptied-on        print the day a reading emptied that table, or nothing while it still has entries
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';

const LIST_PATH = REPOSITORY_ROOT . '/docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md';

/**
 * What a criterion can be waiting on, tried in this order. Each pattern is matched against the criterion's whole line.
 *
 * Every phrase here was taken off a criterion that names that blocker in those words; none is a guess about how one might be phrased.
 *
 * **2026-12-17: the unread group was 33, and 16 of them were unread only because no pattern carried their words.** Opening all 33 showed
 * every one already carries a dated measurement -- they are not criteria nobody has read, they are criteria whose blocker sentence this
 * tool could not parse. Sixteen phrases were taken off those sentences and added above, and the group fell 33 -> 17 with exactly 16 rows
 * moving: production 21 -> 26, the owner's 76 -> 81, human reviewer 8 -> 11, device 2 -> 5, and the other five classes unchanged. Then
 * correcting `k:319`'s stale text (below) moved one more row out of the group by itself, so the published figures are 16 unread and 27
 * production. The 16 that remain (a:234, b:52, g:341, h:484, i:137, i:181, i:184, i:187, i:683, m:24, m:287, m:949, m:963, m:1090,
 * m:1193, m:1387) name no blocker of these kinds in any words, which is now a read answer rather than an unread one.
 *
 * **Two of the sixteen phrases had to be narrowed, and the reason is the limit above.** A first draft used `the owner decides`, which
 * caught `d:145` on "whatever the owner decides about one wallet versus a wallet per market" -- an aside saying a decision does NOT
 * govern that row -- so it was narrowed to `the owner decides to accept`, the words m:452 actually uses. A first draft used `no device
 * run`, which caught `i:660` inside a superseded preamble its own row then strikes out, so it was narrowed to `no device run)`, which
 * matches only where the phrase closes the evidence. Both rows kept the class they had. A pattern that reads a hypothetical or a struck
 * preamble as a blocker is worse than no pattern: it moves a row and gives a reader a reason that is not the row's.
 *
 * **2026-12-17, a tenth class, and nine rows left remaining development because of it.** Nine criteria ask for something ABOUT a set of open
 * pull requests -- which pairs conflict and over which files, the order to merge them bottom-up, the bases of each stack, the CI state read
 * per head. All three repositories now have zero open pull requests (`docs/gcc/pull-request-landscape.json`, measured 2026-12-17), so those
 * answers have no subject and no code, decision, host or device would give them one. They had been classed `one of the two app repositories`,
 * because their sentences name the three repositories while asking about pull requests across them, which counted them as work left to do:
 * that class fell 16 -> 7 and the new one holds the 9, with the totals unchanged at 186. The pattern is the phrase those rounds wrote on the
 * rows themselves, so the tool still reads what each criterion says it waits on. `AnOpenPullRequestCountIsStatedAsOfADateTest` ties the class
 * to the record: the day a pull request is opened, the class is wrong and that test says so.
 *
 * Two rows were corrected rather than classified, per the stale-text rule above: `m:712` said the seller job was red on the gate test,
 * which run 50167059414 on `fa520736` disproves, and `k:319` named a 2026-11-12 audit's UNKNOWN where the seeded row is now recorded.
 */
const CLASSES = [
    'a CI run reading a test already written' => '/(?:mark|row|flip|criterion) (?:stays |is |remains )?[A-Z]*\\s*(?:only )?(?:until|waits on) a run|until a run reads this test|the mark waits on a run|a flip follows a run and not an argument/i',
    'the source of an add-on this repository does not hold' => '/NOT IN THIS REPOSITORY|is not in this repository|the auction module is not|add-on in a checkout|Modules\\\\Auction/i',
    'production data, or a schema only the deployed install has' => '/disposable copy|real database|production (database|data|schema)|backfill|the platform dump|needs the production schema|installation\/backup|reading of production|what production runs|typed at a shell on the server|isolated copy|restored copy|read the live server/i',
    'a decision that is the owner\'s' => '/owner\'s (decision|call|question|authoris|authoriz|acceptance|separate|word)|OWNER-RESERVED|open (financial |owner )?decision|the owner must|the owner has not ruled|owner decision|owner acceptance|Q-\d+|waits on a decision|is the owner\'s|D18|finance decision|blocked on finance|feature decision|money (rule|decision)s? reserved|reserved to the owner|accepted by the owner|the owner decides to accept|a decision, not a|main (is )?unprotected|no review was requested|no CODEOWNERS/i',
    'a human reviewer (legal, accounting, translation)' => '/legal review|lawyer|accountant|auditor|human review|native[- ](?:\w+[- ])?(?:reader|speaker)|professional translat|finance review|read by someone|the annex produced|the authors of stages|the absence of a vendor document/i',
    'a device, an app store or a signed build' => '/physical device|handset|on a real (device|phone)|App Store|Play Store|store review|signed build|release build|on a device or (an )?emulator|no device run\)|a device run confirms/i',
    'a staging or pilot environment' => '/staging|pilot (server|environment)|rehears/i',
    // Tried BEFORE the app-repository class, which these rows matched only because their sentences name the three repositories while asking
    // about pull requests ACROSS them. Nine criteria ask for the conflicts among open pull requests, their merge order, the bases of a stack
    // or the CI state of 99 open heads; `docs/gcc/pull-request-landscape.json` counts zero open pull requests across all three repositories,
    // and the rows themselves say so in these words. No work closes them, so filing them as remaining development overstated what is left.
    // **EMPTY since 2026-12-19, and left declared on purpose.** All nine rows were moved into the owner class by
    // `READ_RATHER_THAN_MATCHED` the day pull request 233 was opened for review, because this class asserts a world is gone and
    // `docs/gcc/pull-request-landscape.json` then counted one open -- which `AnOpenPullRequestCountIsStatedAsOfADateTest` fails on, and
    // rightly: a document may not say a world has vanished while it exists. What the nine actually ask about is a SET of open pull
    // requests -- pairs that conflict, bases that stack, a topological merge order, the CI state of 99 open heads -- and one pull request
    // based on `main` is none of those. So the honest filing is not a renamed class but the ruling the rows now wait on: whether they are
    // WITHDRAWN from the count with the reason recorded, or restated to the current world. That is the owner's, and the register asks it.
    // The pattern stays so that a future row written in these words still lands here rather than in `nothing of the kinds above`.
    'a set of open pull requests that no longer exists' => '/THE WORLD THIS DESCRIBES NO LONGER EXISTS/',
    'one of the two app repositories' => '/lavkooapp|Flutter|the (customer|seller) app repositor/i',
    'a switch that ships off, or a migration not run' => '/ships (off|empty|EMPTY|dormant)|SHIPS OFF|switch (is |ships )?off|dormant|not (yet )?migrated|unapplied migration|until its migrations run|off by default/i',
];

const UNCLASSIFIED = 'nothing of the kinds above';

/**
 * The criteria whose class was READ rather than matched, as `axis:line` => [the class, the sentence of the criterion that decides it].
 *
 * **Why a table and not more patterns, 2026-12-18.** The classes above are tried against a criterion's WHOLE line, and these lines run to
 * twelve thousand characters because every round appends what it measured. The first phrase that matches is therefore often a phrase from
 * a test description rather than from the sentence that says why the row is not MET -- `ChannelOrderLandsInItsMarketTest, 7 cases: dormant
 * with the switch off` is a list of cases, not a blocker. Two mechanical rules were tried and MEASURED before this table was written:
 * classifying from the text after the row's last verdict marker (`CODED and not MET`, `WHY NOT MET`, `WHAT REMAINS`, six more) moved three
 * rows and not one of the seven below, because a verdict is not always written after a marker; and refusing a match that sits inside a
 * negated mention (`it cannot be built dormant`, `no dormant switch makes it safe`) caught two of the seven and sent both to
 * `nothing of the kinds above`, which says a legal question is remaining development. Neither rule is in the tool: a rule that moves rows
 * nobody has read is worse than a table of rows somebody has.
 *
 * So each entry below is a reading, and carries the criterion's own sentence as its evidence. `TheBlockedListIsWhatItsToolProducesTest`
 * holds the table to that: the criterion must still be CODED or MISSING, the sentence must still be in it verbatim, and the pattern-only
 * class must still DIFFER from the one here -- an entry that has become unnecessary fails until it is removed.
 *
 * **The six, read on 2026-12-18 when list B -- the 19 criteria the dashboard filed as verification rather than development -- was
 * re-audited criterion by criterion.** Twelve of the 19 say in their own words that a switch ships off or a migration has not run, and
 * stay. These six do not:
 *  - `a:211`, `d:145`, `d:241` and `g:297` each name an answer only the owner can give -- an architectural key, a report's layout, what a
 *    refund owes after a rate change, and what counts as a large refund plus who may be a second approver.
 *  - `m:757` needs a second market with a shelf in a real installation, which is the deployed install and not a switch.
 *  - `m:1015` needs a legal reading nobody has given, and says a dormant switch cannot stand in for one.
 *
 * `d:143` was the seventh, and it is not here: the reading that put it here found its standing reason refuted by the run the row itself
 * cites, so the ROW was corrected and raised to MET instead. The table below records that in full. A criterion whose text is wrong is
 * corrected; only a criterion whose text is right and whose first matching phrase is not its blocker belongs in this table.
 *
 * **2026-12-18, the second reading: list D's 28 rows, one by one.** The 19 of list B had been read the same way the day before, so the
 * rows filed as waiting on `production data, or a schema only the deployed install has` were read next. The reading found ONE row whose
 * matched phrase is not a blocker at all: `i:659` matched `real database` inside a parenthetical that says how a FIXTURE was rendered
 * (`rendered by tests/Feature/CustomerApi/AnswerShapesTest in this repository against a real database and engine`), while the row's own
 * verdict says what it waits on -- the splash pumped or a device run -- so it is filed here as a device. It found ONE row standing on a
 * reason already answered: `m:979`, raised to MET, whose "ten undecided scopes" were four when the sentence was written and have been zero
 * since the day after. It found SIX rows (`e:28`, `e:48`, `e:49`, `e:375`, `e:438`, `j:426`) whose production dependency is real but
 * second: each waits first on the owner listing a market, or on E-01/E-07, and each says so in its own words. They are NOT moved, because
 * a disposable copy of the real database is genuinely among what they need and this table is for a phrase that is not a blocker, not for
 * a blocker that is one of two. The consolidated owner-decision report is where they have to appear, and `buildList()` names them for it.
 * The other twenty are correctly filed, and two of them -- `m:998` and `m:1152` -- had a CODE half their own text named: "there is
 * neither a guard nor a record, which is what the criterion asks". The guard was this repository's to write; the record is the
 * administrator's. That is the finding this reading was for, and the guard was written the same day:
 * `tests/Unit/Ci/NothingRunsAMigrationButThePathsThisRegisterNamesTest` over `docs/gcc/migration-run-paths.json` now re-measures on
 * every run that no workflow, deployment script or composer hook runs a migration, that every database CI talks to is a service
 * container on `127.0.0.1`, and that the SEVEN application paths which can run one are each named with what triggers it -- three
 * behind the admin panel, one they call, two on route files `RouteServiceProvider` does not load, and `database:refresh`, whose
 * refusal must stay in front of its wipe. `m:998` went MISSING to CODED on it. Both rows STAY in this table: what a guard cannot
 * supply is the record of what an administrator typed on the live server, which is exactly the production dependency filed here.
 *
 * **2026-12-18, the third reading: the twelve of `a switch that ships off, or a migration not run`, one by one.** The class list B's
 * reading had left in place was the one still unread, so it was read the same way. NONE of the twelve moves: each names a switch that
 * ships off in `config/gcc.php` or a table that starts empty, and nine of them were confirmed on the switch itself -- `a:62` and `a:430`
 * on `gcc.storefronts.lifecycle.opens_a_market`, `f:71` on `gcc.theme.publish_per_channel`, `g:298` on `gcc.staff.country_scopes`,
 * `h:751`, `h:752` and `h:753` on `gcc.sales_channels.taxonomy_mapping.enabled`, `m:758` on
 * `gcc.sales_channels.dispatch.stamp_market`, and `e:415` on `gcc.storefronts.legal_entities.enabled`. What the reading found instead
 * was in the rows' REASONS, which is where the last two readings found their work too:
 *  - `d:637` stood on two reasons and one is retired. Its "neither test has been executed on a real engine" is now false:
 *    `GatewayReturnIsConfirmedWithTheGatewayTest` and `APaidPaymentNobodyReturnedFromIsSettledTest` both ran green in run 49193607120,
 *    jobs 151334396071 (MySQL 8) and 151334396122 (MariaDB 11.4.2), and its "a draft on main" half is stale -- the verification service,
 *    its state object, the Paymob inquiry and both test files are on `origin/main`. The row stays CODED on its surviving reason, which is
 *    that the switch ships off.
 *  - `d:238` and `d:553` each looked, from the reading, like a CODE half behind the dormancy. ONE WAS, ONE WAS THIS PARAGRAPH'S OWN
 *    ERROR, and both were taken the next day.
 *    `d:238` was real: it said 2 of the 6 money paths that return money ask what was PAID rather than converting again at today's
 *    rate. The two cancellations were among the four that did not, and they are one rule, so they were wired --
 *    `WhenACancellationRefundsTheWallet::amountFor` asks `RefundPayout` for the share of the original payment and falls back to the
 *    old conversion when it answers null. 4 of 6 now, driven by `ACancellationGivesBackTheOriginalPaymentTest`, whose teeth were
 *    proved by reverting the service and watching three of its eight cases go red. The remaining two are the "return amount"
 *    screens, which credit `edit_return_amount` raw with NO conversion of any kind -- there is no rate to take out of them, and
 *    whether an order edit's return is a share of the original payment is the owner's question.
 *    `d:553` was NOT real, and the mistake was mine: this paragraph said "the gateway refund path still reads the one platform
 *    settings row", which the row itself had already struck out in its own words -- "**WHAT THE ROW STILL WAITS ON IS THEREFORE NOT
 *    THE REFUND**". I read a sentence the card quotes as history and reported it as the card's finding. What the row actually waited
 *    on was (a) a real engine and (b) settlement, and (a) is now retired too: run 49193607120's `Payment tests` jobs on MySQL 8 and
 *    MariaDB 11.4.2 both ran `tests/Feature/MyFatoorah` green, and that run's head is byte-identical to `origin/main` over the test
 *    and both production classes. It stays CODED on (b) alone.
 *    The reading's own lesson stands and is now paid for twice: both rows are remaining development inside a row the dashboard
 *    counts as verification, which is the thing a class name hides -- and a row's own corrections are part of its text, which is the
 *    thing a reading hides when it quotes the oldest sentence it finds.
 *  - `e:415` named a record error that was this repository's to fix. It said a stated test count "is false for one of two counts". It was
 *    false for BOTH. Asking PHPUnit itself for the count of every `ClassName (N)` claim written anywhere under `docs/` found 25 stale
 *    counts in ten documents, every single one an UNDERCOUNT by between 1 and 115: no test was ever removed, the documents were written
 *    before more were added. Twelve were corrected in the seven documents that speak in the present tense; thirteen were left where they
 *    stand, in three documents that say in their own words that they record a day. `EveryTestCountADocumentStatesIsThePhpunitCountTest`
 *    now re-measures all of it on every run, and pins that the counting is PHPUnit's own: the first census counted
 *    `public function test_` and was wrong, because a `#[DataProvider]` method is as many cases as the provider has rows.
 *
 * **2026-12-18, the fourth reading: the 85 of `a decision that is the owner's`, against the register the owner answers from.** The
 * consolidated report the completion directive asks for has to hold EVERY criterion that hangs off a decision, so the question put to
 * this class was not "is it blocked" but "where does the owner read it". Measured first: `OWNER_DECISION_REGISTER.md` names 7 of the
 * 85 by id and 78 by no id at all. Named nowhere is NOT not-covered -- most of the 78 are answered by a question the register already
 * asks and simply never cites -- so each was read against the PHRASE that put it in this class, printed with its context. Three rows
 * turned out not to belong here, and each is a phrase matched inside a citation or inside an ANSWERED decision rather than inside a
 * blocker:
 *  - `i:436` is not blocked by anything. It asks that the four channel questions be WRITTEN for the owner, and all four are, in a
 *    report that is on `origin/main` byte for byte. The card's blockers field says "The docs branch is not in main", which is true of
 *    the handoffs and false of the report this criterion cites; `Q-04` in that citation is what the class matched. Raised CODED -> MET
 *    behind `TheChannelsOpenQuestionsAreWrittenForTheOwnerTest`, so it leaves this list by being met rather than by being reclassified.
 *  - `m:946` matched `owner decision` inside the gloss "(owner decision) in place of a class", which describes what the Discovery-01
 *    matrix CONTAINS. What the row waits on is a classification sweep -- 'every' is not shown because 286 coverage gaps are counted
 *    against 252 classified rows -- and that is nobody's decision, so it is read into `nothing of the kinds above`.
 *    **Its SENTENCE was repointed on 2026-12-18 (R25-T) and its class was not.** The sentence read here was "so 'every' is not shown, and
 *    the file is on no other branch", and the second half of that is false: both cited documents are on `origin/main`. A reading has to
 *    rest on a sentence that is true of the row today, or the next session inherits the false half as the reason, so it now rests on the
 *    follow-up's figure being a dated one. The class is unchanged, the row is still CODED, and what moved is only which sentence of the
 *    criterion the table points at.
 *  - `k:318` matched `owner's decision` inside "Corrected under the owner's decision of 2026-11-23", a decision that was GIVEN and
 *    acted on: the seller app ships 16.2.2+7 and pins the seeded floor. What is left is whether an operator has since moved
 *    production's `seller_app_version_control` off that 14.1, which is a production read, so it is read into that class instead.
 *  - `m:949` was unclassified while the template only ASKED for a reuse class and nothing enforced an answer, which was code work and is
 *    now done (R25-P): a CI job refuses a pull request that leaves the question unanswered. What is left cannot be done by a machine --
 *    whether the class DECLARED is the right one, and whether it truly came before the design -- so it was read into a human reviewer's.
 *    Since 2026-12-23 the ORDER is read out of the git history, so it waits for a CI run.
 *
 * **2026-12-18, the fifth reading: the seven of `one of the two app repositories`, which is list A of the final dashboard.** List A is
 * REMAINING DEVELOPMENT, so a row filed here reads as app code somebody still has to write, and the question put to each of the seven
 * was whether that is what it is. **One of them was.** `i:285` is the Kuwaiti coupon in dinars, and its own words say what is left:
 * "the vendor and seller coupon tools are still not given the storefront's money" -- which is work in THIS repository, not an app's.
 * The other six are not app work at all, and each is read into the class its own sentence names:
 *  - `m:376` and `m:1303` name no app. Setting branch protection is a repository-admin action. The two verifier passes a container
 *    restart lost were filed here as the owner's question, because this reading believed the row, which says neither can be run again.
 *    **That was false, read 2026-12-22**: the sixth reading below says why, and where the row is filed now.
 *  - `b:214`'s two halves are each built and tested; what the row waits on is proving them against each other end to end on one running
 *    pair, and its own words say why that cannot happen here: 70 of the 166 tables the code names are created by no migration and the
 *    baseline dump is in no ref.
 *  - `d:382` was filed as a device because nothing had run on one. It left on 2026-12-22, raised to MET: its sentence asks for no device.
 *  - `i:660` is a wording question whose measurement is already taken: on the narrow reading the clause is true and proven, on the
 *    literal one it is false AND contradicts a criterion this tracker holds as MET. It is the tenth row of the register's
 *    restatements table.
 *  - `k:413` is one line to repoint once risk R-117 -- whether the seller app follows a storefront theme at all -- is answered.
 * Branch coding in both app repositories is authorised, so none of the six is waiting on that authorisation. The list's app class is
 * 7 rows lighter and reads 5, which is what list A measures.
 *
 * **2026-12-22, the sixth reading: four rows of the owner class on which nobody owes an answer any more.** Each asked for a ruling that
 * the owner's delegation of 2026-12-20 covers, the rulings are in `DECISIONS.md`, and what was built on them is in this repository:
 *  - `m:427` offered two ways to close, and the ruling is the second: the feature list is the matrix of report 04 with the annex rows it
 *    condenses, the list decision 37 had already accepted for `m:946`. Every row of it carries one of the six classes in
 *    `docs/gcc/REUSE_CLASSIFICATION_REGISTER.md`.
 *  - `m:1193` wanted one axis nobody had written. It is A15 of `docs/gcc/THREAT_MODEL.md`.
 *  - `m:1259` was filed by the `Q-01` inside "Q-01..Q-46", which is a list of ids and not a blocker. Its criterion asks what one register
 *    SHOWS, and `docs/gcc/OPEN_QUESTIONS.md` now shows each question's answer, or what is open.
 *  - `m:1303` said that neither lost pass could be run again. GitHub still answers for every head of that batch, the ones that have moved
 *    included, and `docs/gcc/CI_OF_THE_BATCH_OF_2026-11-17.md` is that pass finished. The other is one reading of the rows that were
 *    not MET at one commit, and `docs/gcc/tools/data/completeness-pass.json` holds its answers.
 * All four wait on a run that reads their tests and on nothing else, so that is where they are filed. The sentence each entry
 * quotes is the one that said what was missing: when the row is rewritten, its entry goes with it.
 */
/*
 * FIVE ENTRIES WENT FROM THIS TABLE ON 2026-12-20, AND THEY WENT BECAUSE THEY WERE DEAD, NOT BECAUSE THE READING WAS WRONG.
 *
 * `i:137`, `i:660`, `i:683`, `m:24` and `m:963` each carried a reading of "a decision that is the owner's", and each was right: every
 * one waited on a wording ruling and on nothing else. The owner gave those rulings on 2026-12-19 (decision 37 of the closure report,
 * recorded in `DECISIONS.md`), the eleven criteria were restated, and all eleven then went to MET -- and a MET criterion is not on the
 * blocked list at all, so an entry for one is a reading of a row this tool never sees. `TheBlockedListIsWhatItsToolProducesTest` says
 * exactly that, by name, which is how all five were found rather than left to rot.
 *
 * The lesson, for whoever adds the next entry: an entry here outlives the criterion it reads. When a row leaves CODED or MISSING its
 * entry has to go with it, and leaving a dead one in place is how a tool starts describing a world that is not there.
 */
const READ_RATHER_THAN_MATCHED = [
    'e:350' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:351' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:352' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:353' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:415' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'a:211' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'b:404' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'a:234' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'a:302' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'b:29' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'b:52' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'b:363' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:146' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:812' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:257' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:305' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:331' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'e:395' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'm:666' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'b:214' => [
        'production data, or a schema only the deployed install has',
        'it cannot be built from this repository alone: 70 of the 166 tables the code names are created by no migration and the'
        . ' baseline dump is in no ref',
    ],
    'c:350' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'c:353' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:144' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:145' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:238' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:241' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'g:297' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'g:298' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:140' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:553' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'd:614' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'f:71' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'g:254' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'h:105' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'g:255' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:261' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:282' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:332' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:357' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'k:206' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'k:207' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'k:208' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'g:341' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'l:231' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'l:252' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'l:329' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'l:330' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'g:342' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'h:484' => ["a decision that is the owner's", 'is one decision the owner has to make'],
    'i:181' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:184' => ['a CI run reading a test already written', 'What is left is a CI run reading that test.'],
    'm:430' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'h:715' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'a:737' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:386' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:659' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:857' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'm:451' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:588' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:856' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:858' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:860' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:862' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'k:318' => [
        'production data, or a schema only the deployed install has',
        'That is a production read, which the charter reserves to the owner',
    ],
    'k:451' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'k:391' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'k:413' => [
        "a decision that is the owner's",
        'What remains is one line to repoint once risk R-117 (whether the seller app follows a storefront theme at all) is answered'
        . ' and GCC-07 lands',
    ],
    'm:618' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'm:287' => ["a decision that is the owner's", "which is a release decision and not this branch's"],
    'm:376' => [
        "a decision that is the owner's",
        "Setting protection is a repository-admin action and the owner's",
    ],
    'm:427' => [
        'a CI run reading a test already written',
        'What is left is a CI run reading that test.',
    ],
    'm:757' => ['production data, or a schema only the deployed install has', 'no second market has a shelf in any real installation'],
    'm:883' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'm:949' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'm:1014' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'i:861' => ["a decision that is the owner's", 'The periods are for the owner to give, after a legal reading per country, and none is recorded'],
    'm:1015' => ['a human reviewer (legal, accounting, translation)', 'a legal reading nobody has given'],
    'm:1090' => [
        'a human reviewer (legal, accounting, translation)',
        "closing it is a pass over those reports with the author's agreement",
    ],
    'm:452' => ["a decision that is the owner's", 'His answer on DR-7 and on DR-8 would settle it'],
    'm:1193' => ['a CI run reading a test already written', 'What is left is a CI run reading those tests.'],
    'm:1259' => ['a CI run reading a test already written', 'What is left is a CI run reading `OpenQuestionsRegisterIsCurrentTest`.'],
    'm:1303' => ['a CI run reading a test already written', 'What is left is a CI run reading that test.'],
    'm:1387' => [
        "a decision that is the owner's",
        'the charter and the D-01B authorization name no branch of their own',
    ],
];

/**
 * Rows whose class above is RIGHT and which wait first on a decision of the owner's all the same, as `axis:line` => the sentence of the
 * criterion that says so.
 *
 * These are not corrections and nothing is reclassified by them. Six criteria of `production data, or a schema only the deployed install
 * has` genuinely need a disposable copy of the real database -- the GCC-15 backfill is rehearsed on one -- and they ALSO need the owner
 * to list a market, or to settle E-01 or E-07, before the rehearsal has a subject. `READ_RATHER_THAN_MATCHED` is for a phrase that is not
 * a blocker; this is for a blocker that is one of two, and the difference matters because the class answers "what has to move first" while
 * the consolidated owner-decision report has to hold EVERY criterion that hangs off a decision, wherever the list files it. The list names
 * them so that report can pick them up, and `TheBlockedListIsWhatItsToolProducesTest` holds each to its own sentence: the day a row stops
 * saying this, the entry fails rather than quietly standing.
 */
const ALSO_WAITS_ON_AN_OWNER_DECISION = [
    'e:28' => "neither of which a run touches: `writes_for` ships EMPTY, and listing a market needs the backfill rehearsed on a disposable copy of the real database, which is the owner's separate authorisation",
    'e:48' => "`writes_for` ships EMPTY, and listing a market needs the backfill rehearsal, which is the owner's separate authorisation. No CI job has read this head yet",
    'e:49' => "listing a market is the owner",
    'e:438' => "which is the owner's separate authorisation",
    'j:426' => "the thing to put to the owner is E-07, not a branch",
    'k:318' => 'That is a production read, which the charter reserves to the owner',
];

/** How much of a criterion's headline the list prints, so it stays readable at a glance. */
const HEADLINE_LIMIT = 150;

/**
 * The criteria whose own text names NO blocker of the kinds above and which a reading showed to be CLOSABLE BY CODE, with what each needs.
 *
 * This is the one hand-held table in the tool, and it is here rather than in prose because the honest answer to "which of the unclassified
 * ones are actionable" cannot be read off a pattern: it took opening each criterion, reading what it claims, and checking the tree for the
 * thing it says is missing. Each entry below was read that way on 2026-12-16 against this branch. A criterion leaves this table when it is
 * MET, which the guard enforces: an entry naming a criterion that is no longer CODED or MISSING fails.
 *
 * Everything NOT in this table and not matched by a class above is unread, not actionable. The list says so rather than implying either.
 *
 * **Seven left it on 2026-12-16, in the round that read it**: `i:432`, `i:587`, `m:25` and `m:1342` first, then `m:405`, `m:947` and
 * `m:1385`. Their guards are written, so none of them is work a session could close by writing code, which is the table's whole question.
 *
 * **2026-12-17, AND THE ROUND-23 NOTE WAS WRONG ABOUT FOUR OF THE SEVEN.** Each of those rows then said "the mark waits on a run", so the
 * classifier filed all seven under "a CI run reading a test already written" and that class grew from one criterion to eight. The run came
 * -- 49889156771, job 153855254434, green -- and reading the seven rows one by one showed the sentence was true of four of them only.
 * `i:432`, `m:25`, `m:405` and `m:1342` are now MET on it. `i:587` names three places and one of them is pull request 38's body, which is
 * not in the tree, so NO run can ever read it; `m:947` says in its own words that no CI step rejects a template with empty boxes, and
 * `m:1385` that the charter names no branch, so the commits it covers cannot be identified from history -- three things a run cannot
 * settle, filed as "waiting on a run" because the row said so. The rows were corrected, and the class is back to 0. The lesson is about
 * this tool and not about those rows: it reads what a criterion SAYS it waits on, which is exactly as reliable as the sentence, and a
 * sentence written in the hope of a run reads the same as one written after reading what the run could prove.
 *
 * **2026-12-18: AN ENTRY WENT IN AND CAME OUT THE SAME DAY, and the reason is worth more than the entry was.** The reading of list B put
 * `d:143` here, on the row's own words: "STAYS CODED on the FOURTH reason alone, which no run can close: the per-row decimal places are
 * still read from the platform setting at print time". Reading the CODE rather than the row showed that sentence is FALSE.
 * `StorefrontCurrency::orderSettingOf()` has answered an order's decimals from the currency since 2026-11-22 (`2e60a574`) -- three where
 * ISO 4217 names three (KWD, BHD, OMR), and otherwise null, so the operator's own `decimal_point_settings` deliberately stands, because
 * forcing two would drop the third decimal off a riyal shop set to three. Three tests of `OrderCurrencyOnEverySurfaceTest` prove it, one of
 * them named for the dinar case, and ALL THREE RAN GREEN IN THE RUN THE ROW ITSELF CITES: jobs 147879738210 and 147879737974 of run
 * 48179846798 on `05e728af`, the storefront shard on PHP 8.3 and 8.2. The row had been carrying a reason its own citation had already
 * refuted, which is why reading the code is part of reading a row, and why an entry here is a claim about the tree and not about a sentence.
 *
 * **From 2026-12-18 to 2026-12-22 the table was empty, and that was a finding and not an oversight.** Of the criteria whose own text names
 * no blocker of the kinds above, a reading found none left that a session could close by writing code. The day a reading finds one, it
 * goes here with what it needs.
 *
 * **On 2026-12-22 `m:1303` was here for a day** and left it when its completeness pass was finished. **On 2026-12-23 `i:859` came in**: it
 * is one of the four criteria written for legal findings no criterion carried.
 */
const CLOSABLE_BY_CODE = [
    'i:859' => 'a credit note for a refund on an invoiced order, numbered in the series of the company that sold it',
];

/**
 * The day a reading found NOTHING left in the table above, declared rather than left to be inferred from an empty array.
 *
 * `tests/Unit/Ci/TheBlockedListIsWhatItsToolProducesTest` requires this to be set when the table is empty and to be empty when it is not.
 * That is its own message's instruction -- "if every one of them really is closed, say so in the tool rather than emptying the table" --
 * and it is the difference that matters: a table emptied by accident, or by an id drifting, still fails, while one emptied by a reading
 * passes with a date a reader can check against the round that did the reading. It was '2026-12-18' until `m:1303` came back.
 * The reading of 2026-12-22 is the completeness pass itself: every row that needs code has a package, and none is a reading left over.
 */
const NOTHING_LEFT_TO_CLOSE_BY_CODE = '';

/**
 * Every criterion of the tracker that is not MET, as `axis-file.md:line` => the criterion's whole line.
 *
 * @return array<string, string>
 */
function unmetCriteria(): array
{
    $criteria = [];

    foreach (glob(REPOSITORY_ROOT . '/docs/gcc/tracker/axis-*.md') as $file) {
        foreach (file($file) as $index => $line) {
            if (preg_match('/^\s*- \[(CODED|MISSING)\]/', $line)) {
                $criteria[basename($file) . ':' . ($index + 1)] = $line;
            }
        }
    }

    return $criteria;
}

/** Which class a criterion's own words put it in, the reading first where one was recorded. */
function classOf(string $where, string $criterion): string
{
    return READ_RATHER_THAN_MATCHED[shortIdOf($where)][0] ?? patternClassOf($criterion);
}

/** Which class the patterns alone put a criterion in, which the guard compares against every reading above. */
function patternClassOf(string $criterion): string
{
    foreach (CLASSES as $name => $pattern) {
        if (preg_match($pattern, $criterion)) {
            return $name;
        }
    }

    return UNCLASSIFIED;
}

/**
 * The short name a criterion carries after its state marker, for a reader who does not want to open the file.
 *
 * The evidence a criterion carries is a parenthetical that closes at the end of its line, so the headline is everything before the `(` that
 * opens it, found by balancing back from the end. Cutting at the FIRST `(` instead would lose most of a headline that carries a
 * parenthetical of its own -- `Every channel (e-mail, SMS, OTP, WhatsApp, push, in-app) has its account, templates, ...` came out as
 * `Every channel`, which named nothing.
 */
function headlineOf(string $criterion): string
{
    if (!preg_match('/^\s*- \[(?:CODED|MISSING)\]\s*(.*)$/', $criterion, $matches)) {
        return '';
    }

    $headline = rtrim($matches[1]);

    if (str_ends_with($headline, ')')) {
        $depth = 0;

        for ($at = strlen($headline) - 1; $at >= 0; $at--) {
            $depth += match ($headline[$at]) { ')' => 1, '(' => -1, default => 0 };

            if ($depth === 0) {
                $headline = substr($headline, 0, $at);
                break;
            }
        }
    } else {
        $headline = strstr($headline, '(', before_needle: true) ?: $headline;
    }

    $headline = trim(preg_replace('/\s+/', ' ', $headline));

    // The list is meant to be read at a glance, and a few criteria state their whole case in the headline. Cut at a word, not mid-word.
    return strlen($headline) <= HEADLINE_LIMIT ? $headline : rtrim(substr($headline, 0, strrpos(substr($headline, 0, HEADLINE_LIMIT + 1), ' ') ?: HEADLINE_LIMIT), ' .,;:') . ' ...';
}

function buildList(): string
{
    $byClass = array_fill_keys([...array_keys(CLASSES), UNCLASSIFIED], []);

    foreach (unmetCriteria() as $where => $criterion) {
        $byClass[classOf($where, $criterion)][$where] = headlineOf($criterion);
    }

    $total = array_sum(array_map('count', $byClass));

    $out = "# What waits on someone else\n\n";
    $out .= "Generated by `php docs/gcc/tools/build_blocked_list.php`. Do not edit this file by hand: a guard test fails when it is not\n";
    $out .= "what that tool produces. To change a verdict, correct the criterion it is read from, or the tool's patterns.\n\n";
    $out .= "Every criterion of `docs/gcc/tracker/axis-*.md` that is not MET, classified by what **its own text** says it waits on. The\n";
    $out .= "classes are tried in order and the first match wins, so a criterion naming two blockers is filed under the one that has to\n";
    $out .= "move first. These are CRITERIA, not requirements: one requirement can hold several.\n\n";
    $out .= sprintf(
        "%d of them are classified by a READING of the criterion rather than by a pattern, because the first phrase matching anywhere in a\n"
        . "twelve-thousand-character line is often a phrase from a test description and not from the sentence that says why the row is not\n"
        . "MET. Each carries that sentence as its evidence in the tool, and a guard holds it to it.\n\n",
        count(READ_RATHER_THAN_MATCHED),
    );
    $out .= sprintf(
        "%d more are filed under a class that IS right and wait first on a decision of the owner's all the same -- %s. Each says so in\n"
        . "its own words, carries that sentence in the tool, and belongs in the one consolidated owner-decision report as well as here.\n\n",
        count(ALSO_WAITS_ON_AN_OWNER_DECISION),
        implode(', ', array_map(static fn (string $id): string => '`' . $id . '`', array_keys(ALSO_WAITS_ON_AN_OWNER_DECISION))),
    );
    $out .= sprintf("**%d criteria are not MET.**\n\n", $total);

    $out .= "| what it waits on | criteria |\n|---|---|\n";

    foreach ($byClass as $name => $members) {
        $out .= sprintf("| %s | %d |\n", $name, count($members));
    }

    $out .= sprintf("| **total** | **%d** |\n", $total);

    $out .= closableSection($byClass[UNCLASSIFIED]);
    $out .= registerHealth();

    foreach ($byClass as $name => $members) {
        if ($members === []) {
            continue;
        }

        $out .= sprintf("\n## %s — %d\n\n", $name, count($members));

        foreach ($members as $where => $headline) {
            $out .= sprintf("- `%s` — %s\n", $where, $headline);
        }
    }

    return $out;
}

/**
 * The part of the list a session acts on: of the criteria that name no blocker, the ones a reading found closable by code.
 *
 * @param array<string, string> $unclassified the members of the unclassified class, as `axis-file.md:line` => headline
 */
function closableSection(array $unclassified): string
{
    $unread = array_diff(array_map(shortIdOf(...), array_keys($unclassified)), array_keys(CLOSABLE_BY_CODE));

    $out = sprintf("\n## Of those, closable by code — %d\n\n", count(CLOSABLE_BY_CODE));
    $out .= 'Read one by one rather than matched by a pattern. ' . match (true) {
        $unclassified === [] => "`nothing of the kinds above` is now EMPTY: the last four rows were read on 2026-12-19 and each named a"
            . " ruling of the\nowner's, so each is filed under that class and none is offered here as code.\n\n",
        $unread === [] => "This is the whole of `nothing of the kinds above`, so no row of that\nclass is unread.\n\n",
        default => "The rest of `nothing of the kinds above` is UNREAD, which is not the same\nas actionable.\n\n",
    };

    foreach (CLOSABLE_BY_CODE as $id => $needs) {
        [$letter, $line] = explode(':', $id);
        $where = axisFileOf($letter) . ':' . $line;
        $out .= sprintf("- `%s` — %s\n  - needs: %s\n", $where, $unclassified[$where] ?? '(no longer unclassified)', $needs);
    }

    return $out;
}

/** The `axis:line` a tracker location shortens to, which is how both hand-held tables below name a criterion. */
function shortIdOf(string $where): string
{
    [$file, $line] = explode(':', $where);

    preg_match('/^axis-([a-m])-/', $file, $matches);

    return ($matches[1] ?? '?') . ':' . $line;
}

/** The axis file a one-letter axis names. */
function axisFileOf(string $letter): string
{
    foreach (glob(REPOSITORY_ROOT . '/docs/gcc/tracker/axis-*.md') as $file) {
        if (str_starts_with(basename($file), "axis-{$letter}-")) {
            return basename($file);
        }
    }

    return "axis-{$letter}-?.md";
}

/**
 * Whether the owner's own register still points at open work.
 *
 * `OWNER_DECISION_REGISTER.md` cites criteria as `<axis letter>:<line>`, and a line number moves whenever a criterion is inserted above it.
 * So the register can come to name a criterion that is MET, or no criterion at all, while reading as though the decision still unblocks it.
 * That is measured here rather than asserted, because the register is the document the owner reads to answer these questions.
 */
function registerHealth(): string
{
    $state = [];

    foreach (glob(REPOSITORY_ROOT . '/docs/gcc/tracker/axis-*.md') as $file) {
        preg_match('/axis-([a-m])-/', basename($file), $matches);

        foreach (file($file) as $index => $line) {
            if (preg_match('/^\s*- \[(MET|CODED|MISSING)\]/', $line, $found)) {
                $state[$matches[1] . ':' . ($index + 1)] = $found[1];
            }
        }
    }

    preg_match_all('/`([a-m]):(\d{1,4})`/', (string) file_get_contents(REPOSITORY_ROOT . '/docs/gcc/OWNER_DECISION_REGISTER.md'), $hits);

    $cited = array_values(array_unique(array_map(static fn (string $a, string $b): string => "{$a}:{$b}", $hits[1], $hits[2])));
    sort($cited);

    $open = $met = $neither = [];

    foreach ($cited as $id) {
        match (true) {
            !isset($state[$id]) => $neither[] = $id,
            $state[$id] === 'MET' => $met[] = $id,
            default => $open[] = $id,
        };
    }

    $out = "\n## The owner's register, measured against the tracker\n\n";
    $out .= sprintf(
        "`OWNER_DECISION_REGISTER.md` cites **%d** criterion ids. **%d** name a criterion that is still open, **%d** name one that is now\n"
        . "MET, and **%d** name no criterion line at all.\n\n"
        . "This measurement used to read 130 ids, 56 open, 37 MET and 37 naming no criterion, and the note beside it said the last two groups\n"
        . "were \"not wrong decisions -- the questions may well still be open\". **That diagnosis was wrong, and was corrected on 2026-12-18.**\n"
        . "The ids had not been answered; the CRITERIA HAD MOVED UNDER THEM. A citation here is a LINE in an axis card, and inserting a\n"
        . "criterion above shifts every reference below it silently. Recovering each of the 603 references in `docs/gcc` from the commit that\n"
        . "introduced it measured 253 still naming their criterion, 175 naming ANOTHER one and 150 naming none. The dangerous group was the\n"
        . "first: the point-of-sale row cited `m:615`, which was that criterion when written and is now a MET criterion about legal texts three\n"
        . "lines away, so a reader following the register's own pointer for an open decision read \"answered\".\n\n"
        . "The live documents were repointed from that recovered intent and are now pinned in `docs/gcc/criterion-references.json`, which\n"
        . "`docs/gcc/tools/build_criterion_reference_register.php` keeps in step and\n"
        . "`tests/Unit/Ci/EveryCriterionReferenceNamesTheCriterionItWasWrittenForTest` fails on. What is left in the two groups is small and\n"
        . "deliberate: `m:308`, `m:374` and `m:1298` are QUOTED by two rows as the examples of what a stale id pointed at, so repointing them\n"
        . "would make the sentence say the correct id is the prose bullet; and `a:779`, `g:299` and `m:996` are rows whose CRITERION is met\n"
        . "while the DECISION is not -- what a large refund is, whether deleting an account must weigh orders, the engine not yet measured.\n"
        . "The 155 references in the dated records under `audits/` and the one handoff are left exactly as written: each says what was true on\n"
        . "its date.\n\n",
        count($cited),
        count($open),
        count($met),
        count($neither),
    );

    if ($met !== []) {
        $out .= sprintf("- names a criterion now MET: %s\n", implode(' ', array_map(static fn (string $i): string => "`{$i}`", $met)));
    }

    if ($neither !== []) {
        $out .= sprintf("- names no criterion line: %s\n", implode(' ', array_map(static fn (string $i): string => "`{$i}`", $neither)));
    }

    return $out;
}

if (in_array('--emptied-on', $argv, true)) {
    // Printed as declared, NOT derived from whether the table is empty: the guard's job is to make the two agree, and a flag computed
    // from the table could never disagree with it.
    echo NOTHING_LEFT_TO_CLOSE_BY_CODE, "\n";

    exit(0);
}

if (in_array('--read-rather-than-matched', $argv, true)) {
    // For the guard, for the same reason: a table read out of this file's source is not the table the tool applied. Each entry carries the
    // class the PATTERNS alone would give, worked out here rather than in the guard, so that the two cannot hold different patterns.
    $criteria = unmetCriteria();
    $table = [];

    foreach (READ_RATHER_THAN_MATCHED as $id => [$read, $sentence]) {
        $where = array_key_first(array_filter(
            $criteria,
            static fn (string $location): bool => shortIdOf($location) === $id,
            ARRAY_FILTER_USE_KEY,
        ) ?: ['' => '']);

        $table[$id] = [
            'read' => $read,
            'sentence' => $sentence,
            'pattern_class' => $where === '' ? null : patternClassOf($criteria[$where]),
        ];
    }

    echo json_encode($table, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";

    exit(0);
}

if (in_array('--also-waits-on-an-owner-decision', $argv, true)) {
    // For the guard, with the class the row is ACTUALLY filed under, so an entry cannot sit on a row the owner class already holds: that
    // would make the note redundant rather than true, and the guard says so.
    $criteria = unmetCriteria();
    $table = [];

    foreach (ALSO_WAITS_ON_AN_OWNER_DECISION as $id => $sentence) {
        $where = array_key_first(array_filter(
            $criteria,
            static fn (string $location): bool => shortIdOf($location) === $id,
            ARRAY_FILTER_USE_KEY,
        ) ?: ['' => '']);

        $table[$id] = [
            'sentence' => $sentence,
            'class' => $where === '' ? null : classOf($where, $criteria[$where]),
        ];
    }

    echo json_encode($table, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";

    exit(0);
}

foreach ($argv as $argument) {
    if (!str_starts_with($argument, '--of-class=')) {
        continue;
    }

    // For another generator that writes about ONE of these classes, so that it holds no second copy of the patterns: a copy would be
    // free to disagree with this file, and the row it then wrote about would be a row this list does not hold. Prints the criteria of
    // the named class as `axis-file.md:line` => headline, in this list's own order, and exits 1 on a class name that is not declared.
    $name = substr($argument, strlen('--of-class='));

    if (!array_key_exists($name, CLASSES) && $name !== UNCLASSIFIED) {
        fwrite(STDERR, "no such class: {$name}\n");

        exit(1);
    }

    $ofClass = [];

    foreach (unmetCriteria() as $where => $criterion) {
        if (classOf($where, $criterion) === $name) {
            $ofClass[$where] = headlineOf($criterion);
        }
    }

    echo json_encode($ofClass, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

    exit(0);
}

if (in_array('--closable-by-code', $argv, true)) {
    // For the guard, which must read this table exactly rather than parse it out of this file's source.
    echo json_encode(CLOSABLE_BY_CODE, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";

    exit(0);
}

$list = buildList();

if (in_array('--check', $argv, true)) {
    $committed = is_file(LIST_PATH) ? file_get_contents(LIST_PATH) : '';

    exit($committed === $list ? 0 : 1);
}

file_put_contents(LIST_PATH, $list);

printf("wrote %s (%d lines)\n", 'docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md', substr_count($list, "\n"));
