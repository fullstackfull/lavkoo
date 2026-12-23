<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\StandsInForGithub;

/**
 * A job proves a test class only where it ran every case of it (`axis-m`: 1303).
 *
 * `docs/gcc/tools/map_tests_to_ci_jobs.php` writes down which job of a CI run executed each test class the tracker names, and the tracker
 * cites those jobs as proof. A skipped case leaves its job green, and the tool used to look at the colour alone: it credited
 * `AuditCitationsResolveTest` with three jobs in which twelve of its thirteen cases had not run. Here the tool reads logs this test wrote, in
 * the words a runner prints them in, and what it may say of each class is held. The committed map is held to the same rule.
 */
class ATestIsNotCreditedWithAJobThatSkippedItTest extends TestCase
{
    use StandsInForGithub;

    private const TOOL = 'docs/gcc/tools/map_tests_to_ci_jobs.php';

    private const MAP = 'docs/gcc/tests-to-ci-jobs.json';

    private const REPOSITORY = 'repos/fullstackfull/lavkoo';

    /** Three classes the tracker names, one in each place a job of the workflow treats differently. */
    private const CITATIONS = 'tests/Unit/Ci/AuditCitationsResolveTest.php';

    private const OVERLAY = 'tests/Unit/Deploy/OverlayDeploymentTest.php';

    private const ATOMIC = 'tests/Feature/Security/AtomicFileTest.php';

    private const SQLITE = 'timeout --signal=TERM --kill-after=60 6600 vendor/bin/phpunit --display-skipped';

    private const ENGINE = 'timeout --signal=TERM --kill-after=60 6600 vendor/bin/phpunit -c phpunit.mysql.xml';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheDesk();
    }

    protected function tearDown(): void
    {
        $this->closeTheDesk();
        parent::tearDown();
    }

    public function test_a_job_is_credited_with_the_classes_it_ran_whole_and_not_with_one_it_skipped_a_case_of(): void
    {
        $map = $this->mapOf([
            'Tests, SQLite (PHP 8.3, the-rest)' => $this->log([
                self::SQLITE . ' --exclude-filter "$SHARD_PATTERN"' => ['Unit\Ci\AuditCitationsResolveTest::test_it_follows_a_citation'],
            ]),
            'Tests that read the whole history' => $this->log([self::SQLITE . ' ' . self::CITATIONS => []]),
        ]);

        $citations = $map['classes']['AuditCitationsResolveTest'];

        $this->assertSame(['Tests that read the whole history'], array_column($citations['jobs'], 'name'));
        $this->assertSame(
            ['Tests, SQLite (PHP 8.3, the-rest)' => ['test_it_follows_a_citation']],
            array_column($citations['jobs_that_skipped_a_case_of_it'], 'skipped', 'name'),
        );
        $this->assertSame(['Tests, SQLite (PHP 8.3, the-rest)'], array_column($map['classes']['OverlayDeploymentTest']['jobs'], 'name'));
        $this->assertSame([], $map['cases_that_ran_in_no_job_that_was_read'], 'a case another job ran is called unproved');
    }

    public function test_each_job_answers_for_what_its_log_says_it_was_given_and_for_nothing_else(): void
    {
        $map = $this->mapOf([
            'Tests, SQLite (PHP 8.3, storefront-security-channels)' => $this->log([self::SQLITE . ' --filter "$SHARD_PATTERN"' => []]),
            'Tests, SQLite (PHP 8.3, the-rest)' => $this->log([self::SQLITE . ' --exclude-filter "$SHARD_PATTERN"' => []]),
            'Fulfillment + security tests, MySQL 8' => $this->log([
                self::ENGINE . ' tests/Unit/Deploy tests/Feature/Security --display-skipped' => [],
            ]),
            'Sales-channel and cost tests, MySQL 8.0 (Ad)' => $this->log([self::ENGINE . ' tests/Unit --filter "/Ad/" --display-skipped' => []]),
            'PHP syntax (8.3)' => "2026-12-01T00:00:00.0000000Z No syntax errors detected\n",
        ]);

        $this->assertSame(
            [
                'AtomicFileTest' => ['Tests, SQLite (PHP 8.3, storefront-security-channels)', 'Fulfillment + security tests, MySQL 8'],
                'AuditCitationsResolveTest' => ['Tests, SQLite (PHP 8.3, the-rest)'],
                'OverlayDeploymentTest' => ['Tests, SQLite (PHP 8.3, the-rest)', 'Fulfillment + security tests, MySQL 8'],
            ],
            array_map(static fn (array $class): array => array_column($class['jobs'], 'name'), $map['classes']),
        );
        $this->assertSame(
            ['Sales-channel and cost tests, MySQL 8.0 (Ad)'],
            $map['jobs_that_credit_nothing_because_a_filter_of_their_own_decided_what_they_ran'],
        );
    }

    /** One directory in two jobs, the classes of one name in the first and every other class in the second. */
    public function test_a_job_that_picks_classes_by_the_beginning_of_their_name_answers_for_those_and_no_other(): void
    {
        $pattern = "'/^Tests.Feature.Security.At/'";
        $map = $this->mapOf([
            'One half' => $this->log([self::ENGINE . ' tests/Unit/Deploy tests/Feature/Security --filter ' . $pattern . ' --display-skipped' => []]),
            'The other half' => $this->log([self::ENGINE . ' tests/Unit/Deploy tests/Feature/Security --exclude-filter ' . $pattern . ' --display-skipped' => []]),
        ]);

        $jobsOf = static fn (string $class): array => array_column($map['classes'][$class]['jobs'] ?? [], 'name');
        $this->assertSame([['One half'], ['The other half']], [$jobsOf('AtomicFileTest'), $jobsOf('OverlayDeploymentTest')]);
        $this->assertSame([], $map['jobs_that_credit_nothing_because_a_filter_of_their_own_decided_what_they_ran']);
    }

    public function test_a_command_the_workflow_writes_over_several_lines_credits_the_files_it_lists_and_no_other(): void
    {
        $command = $this->commandOfTheJobWithTheHistory();
        preg_match_all('#tests/\S+\.php#', $command, $listed);

        $this->assertStringContainsString("\\\n", $command, 'the workflow no longer writes this command over several lines');
        $this->assertContains(self::CITATIONS, $listed[0]);

        $map = $this->mapOf(
            ['Tests that read the whole history' => $this->log([$command => []])],
            files: [...$listed[0], self::OVERLAY, self::ATOMIC],
        );
        $credited = array_keys(array_filter($map['classes'], static fn (array $class): bool => $class['jobs'] !== []));

        $this->assertEqualsCanonicalizing(
            array_intersect(array_map(static fn (string $file): string => basename($file, '.php'), $listed[0]), array_keys($map['classes'])),
            $credited,
            'the job is credited with a class its command does not list, or is not credited with one that it does',
        );
        $this->assertSame([], $map['classes']['AtomicFileTest']['jobs']);
        $this->assertSame([], $map['jobs_that_credit_nothing_because_their_log_does_not_say_what_they_ran_and_skipped']);
    }

    public function test_a_case_that_a_second_call_of_the_same_job_ran_is_not_left_out(): void
    {
        $asRoot = 'sudo -E env "PATH=$PATH" timeout --signal=TERM --kill-after=60 600 vendor/bin/phpunit --display-skipped tests/Unit/Deploy';
        $map = $this->mapOf([
            'Tests, SQLite (PHP 8.3, the-rest)' => $this->log([
                self::SQLITE . ' --exclude-filter "$SHARD_PATTERN"' => [
                    'Unit\Deploy\OverlayDeploymentTest::test_ownership_needs_root',
                    'Unit\Deploy\OverlayDeploymentTest::test_nobody_can_run_this',
                    'Unit\Ci\AuditCitationsResolveTest::test_it_follows_a_citation',
                ],
                $asRoot => [
                    'Unit\Deploy\OverlayDeploymentTest::test_nobody_can_run_this',
                    'Unit\Deploy\OverlayDeploymentTest::test_root_may_read_everything',
                ],
            ]),
        ]);

        $this->assertSame(
            [
                'AuditCitationsResolveTest' => ['test_it_follows_a_citation'],
                'OverlayDeploymentTest' => ['test_nobody_can_run_this'],
            ],
            $map['cases_that_ran_in_no_job_that_was_read'],
            'a case left out is one that every call given its class skipped',
        );
    }

    public function test_a_job_whose_log_does_not_say_what_it_skipped_credits_nothing_and_is_named(): void
    {
        $whole = $this->log([self::SQLITE . ' tests/Unit' => ['Unit\Ci\AuditCitationsResolveTest::test_it_follows_a_citation']]);
        $shard = $this->log([self::SQLITE . ' --filter "$SHARD_PATTERN"' => []]);
        $map = $this->mapOf([
            'counts more than it lists' => str_replace('Skipped: 1.', 'Skipped: 2.', $whole),
            'was cut before its result' => (string) preg_replace('/^.*Tests: 9.*\n/m', '', $whole),
            'has no log' => null,
            'a shard with no pattern' => (string) preg_replace('/^.*SHARD_PATTERN: .*\n/m', '', $shard),
            'names no path' => $this->log([self::SQLITE . ' "$PATHS"' => []]),
            'says it all' => $this->log([self::SQLITE . ' tests/Unit' => []]),
        ]);

        $this->assertSame(['says it all'], array_column($map['classes']['AuditCitationsResolveTest']['jobs'], 'name'));
        $this->assertSame([], $map['classes']['AtomicFileTest']['jobs']);
        $this->assertSame(
            ['counts more than it lists', 'was cut before its result', 'has no log', 'a shard with no pattern', 'names no path'],
            $map['jobs_that_credit_nothing_because_their_log_does_not_say_what_they_ran_and_skipped'],
        );
    }

    public function test_a_class_is_not_credited_with_a_run_whose_head_does_not_hold_it(): void
    {
        $map = $this->mapOf(
            ['Tests, SQLite (PHP 8.3, the-rest)' => $this->log([self::SQLITE . ' tests/Unit' => []])],
            files: [self::OVERLAY],
        );

        $this->assertSame(['OverlayDeploymentTest'], array_keys($map['classes']));
        $this->assertContains('AuditCitationsResolveTest', $map['names_whose_file_is_not_at_that_head']);
    }

    public function test_the_committed_map_credits_no_class_with_a_job_that_left_out_a_case_of_it(): void
    {
        $map = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/' . self::MAP), true, flags: JSON_THROW_ON_ERROR);
        $both = [];
        $ranNowhere = [];

        foreach ($map['classes'] as $class => $read) {
            $inPart = $read['jobs_that_skipped_a_case_of_it'] ?? [];
            $both = [...$both, ...array_intersect(array_column($read['jobs'], 'id'), array_column($inPart, 'id'))];

            $this->assertNotContains([], array_column($inPart, 'skipped'), "{$class}: a job stands apart and is not said to have skipped any of it");

            if ($read['jobs'] === [] && $inPart !== []) {
                $ranNowhere[$class] = array_values(array_intersect(...array_column($inPart, 'skipped')));
            }
        }

        $this->assertNotSame([], array_column($map['classes'], 'jobs_that_skipped_a_case_of_it'), 'the map was read without the skips');
        $this->assertSame([], $both, 'a job is credited with a class it skipped a case of');
        $this->assertSame(array_filter($ranNowhere), $map['cases_that_ran_in_no_job_that_was_read']);
    }

    /**
     * What the tool makes of a run with these jobs, whose head holds these files.
     *
     * @param array<string, string|null> $logs job => what its log says, or null when GitHub no longer has it
     * @param list<string> $files
     *
     * @return array<string, mixed>
     */
    private function mapOf(array $logs, array $files = [self::CITATIONS, self::OVERLAY, self::ATOMIC]): array
    {
        $jobs = [];

        foreach (array_keys($logs) as $index => $name) {
            $jobs[] = ['id' => $index + 1, 'name' => $name, 'conclusion' => 'success'];
        }

        $this->githubAnswers([
            self::REPOSITORY . '/actions/runs/77' => ['head_sha' => sha1('the head'), 'conclusion' => 'success'],
            self::REPOSITORY . '/actions/runs/77/jobs?per_page=100' => ['jobs' => $jobs],
            self::REPOSITORY . '/git/trees/' . sha1('the head') . ':tests?recursive=1' => [
                'truncated' => false,
                'tree' => array_map(static fn (string $file): array => ['path' => substr($file, strlen('tests/'))], $files),
            ],
        ]);

        foreach (array_filter(array_values($logs)) as $index => $log) {
            $this->githubAnswers([self::REPOSITORY . '/actions/jobs/' . ($index + 1) . '/logs' => $log]);
        }

        $run = $this->runBesideTheDesk([self::TOOL, '--run=77']);

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());

        return json_decode($run->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** The command of that job that lists the citation checker among its files, up to where the step asks how it ended. */
    private function commandOfTheJobWithTheHistory(): string
    {
        $steps = Yaml::parseFile(dirname(__DIR__, 3) . '/.github/workflows/ci.yml')['jobs']['history-and-app-repositories']['steps'];
        $scripts = preg_grep('#vendor/bin/phpunit.*' . preg_quote(self::CITATIONS, '#') . '#s', array_column($steps, 'run')) ?: [];

        $this->assertCount(1, $scripts);
        $this->assertSame(1, preg_match('#^timeout .*?(?= \|\| status=)#ms', (string) reset($scripts), $command));

        return $command[0];
    }

    /**
     * The log of a job as a runner prints it: a time before every line, and its commands in colour, line by line.
     *
     * @param array<string, list<string>> $calls a call of PHPUnit => the cases it skipped, below `Tests\`
     */
    private function log(array $calls): string
    {
        $lines = ['  SHARD_PATTERN: /^Tests.Feature.(Storefront|Security|SalesChannels)/'];

        foreach ($calls as $command => $skipped) {
            foreach (explode("\n", "{$command} || status=\$?") as $line) {
                $lines[] = "\e[36;1m{$line}\e[0m";
            }

            if ($skipped !== []) {
                $lines[] = 'There ' . (count($skipped) === 1 ? 'was 1 skipped test:' : 'were ' . count($skipped) . ' skipped tests:');

                foreach ($skipped as $index => $case) {
                    array_push($lines, '', ($index + 1) . ") Tests\\{$case}", 'this needs what this job does not have');
                }
            }

            $lines[] = $skipped === []
                ? 'OK (9 tests, 21 assertions)'
                : 'Tests: 9, Assertions: 21, PHPUnit Deprecations: 1, Skipped: ' . count($skipped) . '.';
        }

        $lines[] = "\e[36;1m# vendor/bin/phpunit wrote what this last step keeps\e[0m";

        return implode('', array_map(static fn (string $line): string => "2026-12-01T00:00:00.0000000Z {$line}\n", $lines));
    }
}
