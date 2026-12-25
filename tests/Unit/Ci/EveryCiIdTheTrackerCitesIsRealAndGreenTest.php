<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Every run and job id the tracker cites is one GitHub has, and a red one is never cited as if it had passed.
 *
 * 1,574 criteria are marked MET and most rest on a sentence of the form "MET on run N, job M". Nothing checked those ids. A transposed
 * digit, a job of a run that was cancelled before it started, a job that went red -- each reads exactly like proof. The owner's standing
 * instruction is that results are never invented, and until this the instruction had no instrument: an id is cheap to write and was
 * impossible to refute without opening a browser.
 *
 * `docs/gcc/tools/collect_cited_ci_ids.php` asks GitHub what each one is and records the answer in `docs/gcc/cited-ci-ids.json`. It needs
 * the network, so it runs by hand; these cases read the record and the tracker.
 *
 * The first reading found: **307 ids cited, runs and jobs over the three repositories, none of them unknown to GitHub** -- and
 * **15 lines citing a run that had concluded `failure` or `cancelled` without saying so**. Fourteen were job-accurate (the cited jobs had
 * passed inside a run that failed elsewhere, usually on the red-by-design deployment overlay) and are now corrected to name the run's own
 * conclusion. The fifteenth was the seller app's version gate, cited as "green on main's run 43229610276" where the job that runs those
 * tests had failed; its log shows all seven cases passing and a different case of the same subject failing, which is what the row now
 * says.
 *
 * Four numbers of the shape of an id were not ids at all -- three were digit runs inside commit shas (`6d5a9bd3afea669619490b08...`) and
 * one an order group id a test asserts. They are why the collector's pattern excludes letters, dots, hyphens and underscores on both
 * sides rather than only digits. The one that survives that rule is excused BY NAME in the tool, with a reason, because a number GitHub
 * does not know is otherwise indistinguishable from an invented one.
 */
class EveryCiIdTheTrackerCitesIsRealAndGreenTest extends TestCase
{
    private const RECORD = 'docs/gcc/cited-ci-ids.json';

    private const TOOL = 'docs/gcc/tools/collect_cited_ci_ids.php';

    private const TRACKER = 'docs/gcc/tracker';

    /**
     * 307 on 2026-12-09, 320 on 2026-12-13: the thirteen added are run 49019096874 and the twelve jobs of it that the seven
     * criteria raised to MET on the branch's first completed green run cite one by one.
     *
     * 321 later the same day: run 49053974875, whose `Catalog tests, MySQL 8` job named two columns the seller fixture never
     * declared. It is recorded `cancelled` -- the next push cancelled the rest of it -- and the line that cites it says what
     * the job reported before that, which is what ::test_a_cited_run_or_job_that_did_not_pass_says_so_on_the_line_that_cites_it
     * asks of a citation that is not green. A red job is evidence like any other as long as the card says it was red.
     *
     * 322, the same day again: run 49072485470, the run on the head pull request 228 merged, recorded `failure` with nine failing
     * jobs -- the two deployment jobs that are red by design and seven required test jobs, all seven on the one stock-census
     * assertion. The line citing it says it failed and what failed in it, which is the whole of what this guard asks.
     *
     * 335 on 2026-12-14: run 49193607120 and six of its jobs. The run is this branch's first completed green one, and the pass that
     * cited it corrected twenty-six lines that still said no CI run had read their head. The run itself is cited on seven axis files
     * and the six jobs on three of them -- two concurrency jobs for the reminder that survives a killed run, and the two engine pairs
     * that ran the seller API's market-bound census and its driven half.
     *
     * 339 on 2026-12-17: run 49889156771 and three of its jobs, the run round 23 merged on. The RUN is recorded `failure` and every
     * line citing it says so and says what failed -- the two deployment-overlay jobs that are red by design, and seventeen test jobs
     * a Docker Hub outage stopped on attempt 1 before any test in them ran, all green on a re-run. The three jobs are green and are
     * the real-engine jobs `.github/workflows/ci.yml` names the directories in: 153855254434 for `tests/Unit/Ci`, and 153855257449
     * with 153855256976 for `tests/Feature/Storefront`. They are what five criteria were raised to MET on.
     */
    /**
     * 341 on 2026-12-17: the two runs that prove the app-version decision was carried out, both recorded `success` --
     * lavkooappseller 50167059414 on fa520736 (16.2.2+7) and lavkooapp 50168171344 on 24422d69 (16.2.1+49). Each was read per
     * job and per step before it was cited, and each is the only run of its repository on that head.
     *
     * 350 on 2026-12-17: nine added, none removed, by the pass that answered eleven "no CI run" claims with runs that had already
     * happened. Six are jobs of backend run 49193607120, the branch's first completed green run -- 151334303878, 151334304029,
     * 151334395496, 151334396017, 151334396267 and 151334396268 -- cited one per class by the criteria whose stale claim they answer.
     * Two are the jobs whose expanded-reporter logs were read case by case: lavkooappseller 154704958690, which printed 2,216 distinct
     * case names over 137 files, and lavkooapp 154735963971, which printed the charter step's two. The ninth is lavkooapp run
     * 50175941898 itself, green on df0e5e5e. All nine are recorded `success`.
     *
     * 352 on 2026-12-18: two added, none removed, by the third reading of the blocked list's `a switch that ships off, or a migration
     * not run` class. Both are jobs of backend run 49193607120 -- 151334396071 (Payment tests, MySQL 8) and 151334396122 (Payment tests,
     * MariaDB 11.4.2) -- cited by axis-d:637, whose second reason was that its two gateway-verification tests had never been executed on
     * a real engine. They had: both jobs are recorded `success`, and the five ids that criterion now carries were each read per job
     * before the note was written. No conclusion of the 350 already held changed between the two collections.
     *
     * 353 on 2026-12-18: one added, none removed. Backend run 49930026615 is `main`'s own run of `1684e835`, recorded `success` -- 60
     * jobs success and 5 skipped of 65, finished 2026-12-17 00:48Z -- and it is cited by axis-m:368 because that card said `main is red`
     * on a test repaired long ago. It is the citation for the first precondition of the protection rule, that main must be green before
     * a required check exists. No conclusion of the 352 already held changed.
     *
     * 354 and 355 on 2026-12-17, written down here late: lavkooapp run 50182388820 and its `storefront-header` job 154758401387,
     * both `success`, both cited by axis-m. The pass that added each raised the constant and left this list alone, which is the one
     * thing a reader of the list cannot catch -- the constant and the record agreed, so every case passed.
     *
     * 362 on 2026-12-21: six added, none removed. They are run 50713690716 -- the branch's second fully concluded run, recorded
     * `failure` because the two deployment-overlay jobs are red by design and are its only two failures of 67 -- and five of its jobs:
     * the Payment and Wallet pairs on MySQL 8 and MariaDB 11.4.2 that open financial decision 4's criterion was raised to MET on, and
     * the strict-mode money job. Every line citing the run says the run itself did not pass and why, which is what
     * ::test_a_cited_run_or_job_that_did_not_pass_says_so_on_the_line_that_cites_it asks.
     *
     * 356 on 2026-12-18: one added, none removed. lavkooappseller run 50373357401 is that repository's own `main` run of `60b3efb4`,
     * the commit the owner-approved app-version merge produced, recorded `success` -- all five jobs green, `build-android` among them,
     * read per job before it was cited. It is cited by axis-k:318 and axis-k:413, where the proof of the version fix rested until now on
     * the merged tree being byte for byte the tree an earlier branch run went green on. It no longer has to. No conclusion of the 355
     * already held changed between the two collections.
     *
     * 366 on 2026-12-22: four added, none removed, and the four are a correction this guard itself forced. axis-m:949 said its
     * classification gate "has never run on a real event"; it has, four times, on pull request 233's heads. A first draft cited the four
     * RUNS -- 50925060472, 50925410862, 50931656614, 50932025496 -- and this guard refused them, rightly: three of the four runs were
     * CANCELLED by the next push, and a cancelled run is not proof of anything. What was measured was one JOB of each run, "The pull
     * request says which reuse class it works on", and those four job ids (157203030600, 157204604743, 157225525565, 157226873127) are
     * each recorded `success`. They are what the criterion now cites. No conclusion of the 362 already held changed between the two
     * collections.
     */
    // 2026-12-22: 366 -> 371. Five ids joined when axis-i:285 was raised to MET on the branch's first SETTLED run: the four green jobs
     // that read its three tests (157297956016, 157297956017, 157297956087, 157297956303) and run 50953227333 itself, whose own
     // conclusion is `failure` and is cited as such, because the two by-design deployment jobs fail on every pull request here.
     // 2026-12-22, later: 371 -> 390. Nineteen ids joined and none left when axis-e:375, axis-l:332, axis-h:213, axis-d:382 and axis-d:360
    // were raised to MET: thirteen jobs of runs 51020544869 and 51138791200 of this repository, three jobs of run 51149338439 of the
    // customer app, and the three runs themselves. Every one of the sixteen jobs is recorded `success`. The two runs of this repository
    // are cited beside their jobs and are not proof by themselves: the two by-design deployment jobs make them conclude `failure`.
    // 2026-12-22, last: 390 -> 395. axis-m:281 names the four jobs that read the newer heads of the hotfix line (134602504342, 134602504271,
    // 134602504178, 134602504192) and axis-m:1172 the run that tested the merge order (44277028272). All five are recorded `success`.
    // 2026-12-23: 395 -> 402. axis-d:383 and axis-i:636 were raised to MET on run 51167876264: its six green jobs that read the tests of
    // the tills and of the marketplaces, and the run itself, whose own conclusion is `failure` and is cited as such.
    // 2026-12-23, later: 402 -> 427. Twenty rows were raised to MET on run 51243994489: twenty-four of its jobs, each recorded `success`,
    // and the run itself, whose own conclusion is `failure` for the deployment job that is red by design.
    // 2026-12-23, last: 427 -> 464. Eighteen rows were raised to MET on runs 51243993905 and 51243992393: thirty-five of their jobs, each
    // recorded `success`, and the two runs, cited as `failure` and `cancelled`. No line leans on a job that failed.
    // 2026-12-23, night: 464 -> 502. Twenty rows were raised to MET on runs 51319148638 and 51319149165 and, for two of them, on run
    // 51424990237 of the seller app: thirty-five jobs, each recorded `success`, and the three runs, the first two cited as `failure` and
    // `cancelled`. The one job of theirs that was stopped at its bound is not cited.
    // 2026-12-24: 502 -> 542. Sixty-one rows were raised to MET on run 51545597767, on run 51556422708 for the two walks on a phone and
    // on run 51506228194 for the hotfix tip: 37 jobs, each recorded `success`, and the three runs, cited as `failure`, `cancelled` and
    // `cancelled`. The one job of theirs that failed on a defect is named on each line and proves none.
    // 2026-12-24, evening: 542 -> 548. axis-a:466 was raised to MET on run 51609508166 of `main` itself, after every branch was merged: the
    // run, recorded `success` as a whole, and the five of its jobs that read the tests of that row.
    // 2026-12-24, night: 548 -> 561. Six rows were raised to MET on run 51656321208 of pull request 263: twelve of its jobs, each recorded
    // `success`, and the run itself, cited as `failure` for the two jobs of it that speak of a deployment and test nothing.
    private const IDS_COLLECTED = 561;

    private const REPOSITORIES = ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'];

    /**
     * How this tracker says a run or a job did not pass. A citation of a red id has to carry one of these on its own line, so that a
     * reader of the line learns it from the line. `red` alone is not on the list and must not be: it is inside `recorded`, `required`,
     * `credited` and `considered`, and with it the rule passed 14 lines that said nothing.
     */
    private const SAYS_IT_DID_NOT_PASS = [
        'fail', 'cancel', 'timed out', 'timeout', 'red by design', 'red-by-design', 'went red', 'was red', 'is red', 'not green',
        'overlay', 'turned red', 'the red', 'queued',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, mixed> */
    private function record(): array
    {
        $path = $this->repositoryRoot() . '/' . self::RECORD;

        $this->assertFileExists($path, self::RECORD . ' is what GitHub answered about every cited id');

        $record = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($record, self::RECORD . ' does not parse as JSON');

        return $record;
    }

    /**
     * The collector's own id pattern, read out of the collector, so this guard cannot drift from the tool that fills the record. A copy
     * of the regular expression here would be a second thing to keep true, and the first time they disagreed the answer would be silence.
     */
    private function idPattern(): string
    {
        $tool = (string) file_get_contents($this->repositoryRoot() . '/' . self::TOOL);
        $found = preg_match("/^const ID = '(.+)';$/m", $tool, $matches) === 1;

        $this->assertTrue($found, self::TOOL . " no longer declares `const ID = '...'`, which this guard reads its pattern from");

        return $matches[1];
    }

    /** @return array<string, list<array{file: string, line: int, text: string}>> id => every tracker line citing it */
    private function citations(): array
    {
        $pattern = $this->idPattern();
        $cited = [];

        foreach (glob($this->repositoryRoot() . '/' . self::TRACKER . '/*.md') ?: [] as $file) {
            foreach (file($file) ?: [] as $index => $text) {
                if (preg_match_all($pattern, $text, $found) < 1) {
                    continue;
                }

                foreach ($found[0] as $id) {
                    $cited[$id][] = ['file' => basename((string) $file), 'line' => $index + 1, 'text' => (string) $text];
                }
            }
        }

        return $cited;
    }

    public function test_every_id_the_tracker_cites_is_in_the_record_and_github_has_it(): void
    {
        $record = $this->record();
        $excused = (array) $record['not_a_ci_id'];
        $missing = [];

        foreach ($this->citations() as $id => $where) {
            if (isset($record['ids'][$id]) || isset($excused[$id])) {
                continue;
            }

            $missing[] = $id . ' (' . $where[0]['file'] . ':' . $where[0]['line'] . ')';
        }

        $this->assertSame(
            [],
            $missing,
            'the tracker cites CI ids the record does not hold, so nothing says whether they exist: re-collect with '
                . self::TOOL . ' --since=' . self::RECORD . ' -- ' . implode(', ', $missing),
        );

        $this->assertSame(
            [],
            (array) $record['not_found'],
            'ids are cited that GitHub does not have, as a run or a job, in any of the three repositories: '
                . implode(', ', (array) $record['not_found']),
        );
    }

    public function test_a_number_that_is_not_a_ci_id_is_excused_by_name_with_a_reason(): void
    {
        $record = $this->record();
        $cited = $this->citations();

        foreach ((array) $record['not_a_ci_id'] as $id => $excuse) {
            $this->assertArrayHasKey(
                (string) $id,
                $cited,
                "{$id} is excused as not a CI id and the tracker no longer cites it: take the excuse out of " . self::TOOL,
            );
            $this->assertGreaterThan(
                60,
                strlen((string) $excuse['reason']),
                "{$id} is excused without a reason long enough to be one; a number GitHub does not know is otherwise "
                    . 'indistinguishable from an invented id',
            );
        }
    }

    public function test_a_cited_run_or_job_that_did_not_pass_says_so_on_the_line_that_cites_it(): void
    {
        $record = $this->record();
        $citations = $this->citations();
        $silent = [];

        foreach ((array) $record['not_green'] as $id => $what) {
            foreach ($citations[(string) $id] ?? [] as $where) {
                $line = strtolower($where['text']);
                $says = array_filter(
                    self::SAYS_IT_DID_NOT_PASS,
                    static fn (string $word): bool => str_contains($line, $word),
                );

                if ($says === []) {
                    $silent[] = $where['file'] . ':' . $where['line'] . ' cites ' . $id . ' (' . $what['conclusion'] . ')';
                }
            }
        }

        $this->assertSame(
            [],
            $silent,
            "a criterion cites a run or job that did not pass, on a line that does not say so, which reads as proof:\n  "
                . implode("\n  ", $silent),
        );
    }

    public function test_the_record_still_holds_what_was_collected(): void
    {
        $record = $this->record();

        $this->assertSame(self::IDS_COLLECTED, $record['ids_cited'], 'the number of cited ids moved; re-collect the record');
        $this->assertCount(self::IDS_COLLECTED, (array) $record['ids'], 'the record holds fewer ids than its own count says');

        foreach ((array) $record['ids'] as $id => $answer) {
            $this->assertContains(
                $answer['kind'],
                ['run', 'job'],
                "{$id} is recorded as neither a run nor a job, and there is no third thing a citation can be",
            );
            $this->assertContains(
                $answer['repository'],
                self::REPOSITORIES,
                "{$id} is recorded against {$answer['repository']}, which is not one of this programme's three repositories",
            );
            $this->assertNotSame('', $answer['name'], "{$id} is recorded without the name of the run or job it is");
        }
    }

    /**
     * A job cited as evidence has to have finished. A RUN may still be running -- that is the ordinary case of a round reading its own
     * run while the slowest engine jobs are still going -- but then it is evidence only THROUGH its finished jobs, so the line that cites
     * it has to cite one of them too. Without that rule a card could cite a run that was two minutes old and call it proof.
     */
    public function test_an_unfinished_run_is_cited_only_beside_a_finished_green_job_of_its_own(): void
    {
        $record = $this->record();
        $citations = $this->citations();
        $jobsOfRun = [];

        foreach ((array) $record['ids'] as $id => $answer) {
            if ($answer['kind'] === 'job' && ($answer['conclusion'] ?? '') === 'success') {
                $jobsOfRun[(string) ($answer['run'] ?? '')][(string) $id] = true;
            }
        }

        foreach ((array) $record['ids'] as $id => $answer) {
            if ($answer['status'] === 'completed') {
                continue;
            }

            $this->assertSame(
                'run',
                $answer['kind'],
                "{$id} is a JOB that had not finished when it was cited, which is not evidence of anything",
            );

            foreach ($citations[(string) $id] ?? [] as $where) {
                $green = array_filter(
                    array_keys($jobsOfRun[(string) $id] ?? []),
                    static fn (string $job): bool => str_contains($where['text'], $job),
                );

                $this->assertNotSame(
                    [],
                    $green,
                    "{$where['file']}:{$where['line']} cites run {$id}, which has not finished, and names no finished green job of it: "
                        . 'an unfinished run is evidence only through the jobs of it that passed',
                );
            }
        }
    }
}
