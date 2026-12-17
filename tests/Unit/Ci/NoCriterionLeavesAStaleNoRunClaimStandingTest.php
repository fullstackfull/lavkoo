<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * A row that says no CI run has read its head says it until a run has, and then it is a false sentence nobody noticed.
 *
 * This tracker's evidence rule is that a criterion moves on a run and not on an argument, so dozens of rows carry a clause of the form
 * "green locally; CI has not run this head". The clause is honest when it is written and becomes a lie the moment a run reads the head --
 * silently, because nothing re-reads it. Measured on 2026-12-14 over the thirteen axis files: **forty such claims, fourteen of them
 * already answered later on their own line and twenty-six left standing against a run that had read every class they name**.
 *
 * `docs/gcc/tools/map_tests_to_ci_jobs.php --run=<id>` asks GitHub which job of a run executed each test class the tracker names and
 * writes `docs/gcc/tests-to-ci-jobs.json`. It needs the network, so it runs by hand, like the collector beside it; this guard reads the
 * record and the tracker and never calls out.
 *
 * ## Why the rule is narrower than "the phrase is present"
 *
 * The obvious rule -- no tracker line may contain the phrase -- cries wolf, which this repository has paid for before. Fourteen of the
 * forty are a HISTORICAL sentence the same line goes on to answer ("No CI job has read this head. **THE CI CLAUSE IS CLOSED, ...**"),
 * and deleting those would delete the record of when the clause was open. So a claim passes when the text AFTER it on that line either
 * cites a CI id or says in words that a run has since read it, and fails only when nothing after it does and the record shows every
 * class the line names ran green in the recorded run.
 *
 * A line that names no test class at all is not measured by the record and is registered by name instead: there are two, and both are
 * the customer app's own Flutter CI, which a run of this repository cannot speak to.
 *
 * ## 2026-12-17: the phrase list was half the family, and the half it missed is where a false sentence stood for eight days
 *
 * `axis-m:1388` said the two Dart charter cases "have had **no CI run**: GitHub has refused this account since 2026-12-09". Both app
 * repositories ran green that same day, so the sentence was false -- and this guard did not see it, because the claim was spelled
 * `have had no CI run` and every phrase in CLAIMS was a form of "no CI run HAS READ". Reading all 32 occurrences of the bare words
 * `no CI run` in the tracker gave 15 more claim shapes, and they are now listed above: the group went 15 claims to 30, of which five
 * were stale against the record (`axis-a:227`, `axis-g:212`, `axis-m:121`, `axis-m:830`, `axis-m:1388`) and two named no class at all.
 *
 * **The bare phrase was tried first and rejected, and the reason is worth keeping.** Matching `no CI run` outright found 53 claims,
 * and among them `axis-m:333`'s "the criterion still stays CODED on the OTHER clause, which no CI run can close". That is the OPPOSITE
 * of a claim awaiting a run: it says a run is not the kind of thing that could answer it (the seeder has to run on a staging host).
 * Flagging it would have pushed a reader to cite a run against a sentence that correctly says no run applies, which is how a guard
 * teaches people to write around it. So the list holds the shapes that assert a run HAS NOT YET HAPPENED, and not the shapes that say
 * a run is beside the point.
 *
 * Two of the five stale ones also carried a second false sentence that had nothing to do with CI, found only because the claim brought
 * a reader to the line: `axis-m:121` said `AppModeTest exists only on the hotfix tree` (it is in this tree and green in the record's
 * run) and that pull requests 44, 45, 57 and 60 need a combined tree (they are closed, and the combined tree is `main`).
 */
class NoCriterionLeavesAStaleNoRunClaimStandingTest extends TestCase
{
    private const RECORD = 'docs/gcc/tests-to-ci-jobs.json';

    private const TOOL = 'docs/gcc/tools/map_tests_to_ci_jobs.php';

    private const TRACKER = 'docs/gcc/tracker';

    /** How this tracker says no run has read something yet. */
    private const CLAIMS = [
        'CI has not run this head',
        'no CI run has read',
        'No CI run has read',
        'no CI job has read',
        'No CI job has read',
        'no CI run has yet read',
        'no CI run of this head exists to cite',
        'no CI run of this head can be cited',
        'no CI run of this branch has been read',
        'no CI run of this branch has not been read',
        'no CI run on this worktree',
        'no CI run cites this file yet',
        'no CI run of it has been read',
        'no CI run of either is in the data pack',
        'no CI run has read either file yet',
        'no CI run of either app has yet caught',
        'no CI run has been read with',
        'have had **no CI run**',
        'has had no CI run',
        'and no CI run.',
    ];

    /**
     * How a line answers its own claim without naming an id. A claim followed by one of these is a record of its own moment and not a
     * standing assertion, which is why this guard reads what comes after a claim rather than whether the claim is there.
     */
    private const SAYS_A_RUN_HAS_SINCE_READ_IT = [
        'has now read', 'now a ci fact', 'is now false', 'ci clause is closed', 'has now been read',
    ];

    /**
     * A claim no run of THIS repository can answer, by file and line, with what would answer it.
     *
     * Keyed by the claim's place so a line that moves is noticed rather than silently re-excused.
     *
     * @var array<string, string>
     */
    /**
     * The key is `file:line`, which is how a claim is named everywhere in this guard -- and it MOVES whenever anything above that
     * line changes. It was `:194` until 2026-12-17, when the axis headers became generated and gained two lines each; the entry
     * is the same claim, re-keyed. If this case fails with 'there is no claim there any more', look for the claim's sentence
     * (`storefront_payment_methods_test.dart`) and re-key rather than deleting: the reason below has not stopped being true.
     */
    private const ANSWERED_BY_ANOTHER_REPOSITORYS_CI = [
        'axis-j-flutter-customer-app.md:196' => 'The criterion is proved by `storefront_payment_methods_test.dart` and four Flutter '
            . 'classes beside it on `lavkooapp` `wt/klj-app` `a8e5023`, so it names no PHP test class at all and a run of this '
            . 'repository reads none of it. The run that answers it is the customer app\'s own.',
        'axis-j-flutter-customer-app.md:267' => 'The claim is PAST TENSE -- the criterion "had rested on a diff of two files with no '
            . 'test and no CI run" before it was driven -- and what answers it is `temporary_token_is_sent_once_and_only_when_given_test'
            . '.dart` in its own named CI step on `lavkooapp` `gcc/r3-customer-app` `fe93cdb`, in both settings of the storefronts flag. '
            . 'That is a Dart file in another repository, so it names no PHP class and no run of this repository reads it or the step.',
    ];

    /**
     * 30 on 2026-12-17, from 15 on 2026-12-14. The pass that wrote this guard found FORTY claims of the shapes it then knew: fourteen
     * already answered later on their own line, which stay and are counted here; twenty-six left standing against a run that had read
     * every class they name, which were corrected in place -- their sentence is now in the past tense with the run named, so it is no
     * longer a claim and that count did not hold it; and one that no run of this repository can answer.
     *
     * The 15 added on 2026-12-17 are the claims the fifteen new phrase shapes above reach. They are not new sentences: they were in the
     * tracker all along, in spellings the list did not carry. Five were stale and are answered on their own lines now, two are in the
     * register, and the rest were already answered where they stand. A new claim is fine -- it is how this tracker records an unread
     * head -- but it has to be counted here, so the next refresh of the record is asked about it.
     */
    private const CLAIMS_IN_THE_TRACKER = 30;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, mixed> */
    private function record(): array
    {
        $path = $this->repositoryRoot() . '/' . self::RECORD;

        $this->assertFileExists($path, self::RECORD . ' is which job of a run executed each test class the tracker names');

        $record = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($record, self::RECORD . ' does not parse as JSON');

        return $record;
    }

    /**
     * Every claim in the tracker: where it is, what the line names, and whether the line answers it.
     *
     * @return list<array{where: string, line: string, after: string, classes: list<string>}>
     */
    private function claims(): array
    {
        $pattern = '/' . implode('|', array_map(static fn (string $claim): string => preg_quote($claim, '/'), self::CLAIMS)) . '/';
        $claims = [];

        foreach (glob($this->repositoryRoot() . '/' . self::TRACKER . '/axis-*.md') ?: [] as $file) {
            foreach (file($file) ?: [] as $index => $text) {
                if (preg_match_all($pattern, $text, $found, PREG_OFFSET_CAPTURE) < 1) {
                    continue;
                }

                preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)\b/', $text, $named);

                foreach ($found[0] as $hit) {
                    $claims[] = [
                        'where' => basename((string) $file) . ':' . ($index + 1),
                        'line' => (string) $text,
                        'after' => substr((string) $text, (int) $hit[1] + strlen((string) $hit[0])),
                        'classes' => array_values(array_unique($named[1])),
                    ];
                }
            }
        }

        return $claims;
    }

    /** Whether the text after a claim answers it, by an id or in words. */
    private function isAnswered(string $after): bool
    {
        if (preg_match('/(?<![0-9A-Za-z_-])(?<![0-9][.])[1-9][0-9]{8,11}(?![0-9A-Za-z_-])(?![.][0-9])/', $after) === 1) {
            return true;
        }

        foreach (self::SAYS_A_RUN_HAS_SINCE_READ_IT as $words) {
            if (str_contains(strtolower($after), $words)) {
                return true;
            }
        }

        return false;
    }

    public function test_no_criterion_leaves_a_no_run_claim_standing_that_the_record_refutes(): void
    {
        $record = $this->record();
        $mapped = (array) $record['classes'];
        $stale = [];

        foreach ($this->claims() as $claim) {
            if ($this->isAnswered($claim['after']) || isset(self::ANSWERED_BY_ANOTHER_REPOSITORYS_CI[$claim['where']])) {
                continue;
            }

            $green = array_filter(
                $claim['classes'],
                static function (string $class) use ($mapped): bool {
                    $jobs = (array) ($mapped[$class]['jobs'] ?? []);

                    return $jobs !== [] && array_filter(
                        $jobs,
                        static fn (array $job): bool => ($job['conclusion'] ?? '') !== 'success',
                    ) === [];
                },
            );

            if ($claim['classes'] !== [] && count($green) === count($claim['classes'])) {
                $stale[] = $claim['where'] . ' (' . implode(', ', $claim['classes']) . ')';
            }
        }

        $this->assertSame(
            [],
            $stale,
            "a criterion still says no CI run has read its head, and run {$record['run']} read every class it names:\n  "
                . implode("\n  ", $stale)
                . "\nCite the run on the line, or re-collect the record with " . self::TOOL . ' --run=<a newer run>.',
        );
    }

    public function test_a_claim_no_run_of_this_repository_can_answer_is_registered_with_its_reason(): void
    {
        $where = array_column($this->claims(), 'where');

        foreach (self::ANSWERED_BY_ANOTHER_REPOSITORYS_CI as $place => $reason) {
            $this->assertContains(
                $place,
                $where,
                "{$place} is excused as a claim this repository's CI cannot answer and there is no claim there any more: take the "
                    . 'entry out, or move it to where the claim went',
            );
            $this->assertGreaterThan(
                80,
                strlen($reason),
                "{$place} is excused without a reason long enough to be one; a claim nothing can refute is otherwise "
                    . 'indistinguishable from one nobody checked',
            );
        }

        $unmeasurable = [];

        foreach ($this->claims() as $claim) {
            if ($this->isAnswered($claim['after']) || $claim['classes'] !== []) {
                continue;
            }

            if (!isset(self::ANSWERED_BY_ANOTHER_REPOSITORYS_CI[$claim['where']])) {
                $unmeasurable[] = $claim['where'];
            }
        }

        $this->assertSame(
            [],
            $unmeasurable,
            'a criterion says no CI run has read its head, names no test class, and is in no register: the record can measure '
                . 'nothing about it, so whatever would answer it has to be written down rather than left for a reader to work out -- '
                . implode(', ', $unmeasurable),
        );
    }

    public function test_the_record_names_a_completed_run_that_passed(): void
    {
        $record = $this->record();

        $this->assertMatchesRegularExpression('/^[1-9][0-9]{8,11}$/', (string) $record['run'], 'the record names no run id');
        $this->assertSame(
            'success',
            $record['run_conclusion'],
            'the record was collected from a run that did not pass, so "the record shows a green read" would not mean that: '
                . 're-collect it from a run that did',
        );
        $this->assertContains(
            $record['repository'],
            ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'],
            'the record is against a repository that is not one of this programme\'s three',
        );
        $this->assertNotSame([], (array) $record['classes'], 'the record maps no class at all');
    }

    public function test_every_class_the_record_maps_is_a_file_in_the_tree(): void
    {
        $missing = [];

        foreach ((array) $this->record()['classes'] as $class => $what) {
            if (!is_file($this->repositoryRoot() . '/' . $what['file'])) {
                $missing[] = $class . ' -> ' . $what['file'];
            }
        }

        $this->assertSame(
            [],
            $missing,
            'the record maps classes to files that are no longer in the tree, so what it says about them is about a tree nobody has: '
                . implode(', ', $missing),
        );
    }

    public function test_the_claims_are_counted_so_a_new_one_is_noticed(): void
    {
        $this->assertCount(
            self::CLAIMS_IN_THE_TRACKER,
            $this->claims(),
            'the number of "no CI run has read this" claims moved. A new one is fine -- it is how this tracker records an unread '
                . 'head -- but it has to be counted here, so that the next refresh of the record is asked about it.',
        );
    }
}
