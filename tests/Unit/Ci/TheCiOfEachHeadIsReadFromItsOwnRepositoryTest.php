<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\StandsInForGithub;

/**
 * What a table of CI says of a head is what GitHub has for that head, in the repository the table is about (`axis-m`: 1303).
 *
 * `docs/gcc/tools/build_ci_per_head.php` writes one table per repository and one for the heads a document named on a day. Three things a
 * reader has to be able to trust are held here, by running the tool against answers this test wrote:
 *
 *  - the titles and the heads are those of the repository asked for. Both app tables printed the backend's titles until 2026-12-22;
 *  - the deployment jobs, which are red by design, are counted apart from a job that did not pass. Counted together they made every head of
 *    the backend but one read NOT GREEN, and the seventy a reader has to look at could not be told from the rest;
 *  - a head on which a job failed, was cancelled, never finished or never ran is followed to where its commits went. One nobody can follow
 *    turns the tool red by name.
 *
 * The committed tables are then held to the same three. Whether they are current is `--check`'s to say, because only GitHub knows.
 */
class TheCiOfEachHeadIsReadFromItsOwnRepositoryTest extends TestCase
{
    use StandsInForGithub;

    private const TOOL = 'docs/gcc/tools/build_ci_per_head.php';

    private const FATES = 'docs/gcc/tools/data/what-became-of-a-red-head.json';

    private const BACKEND = 'fullstackfull/lavkoo';

    private const CUSTOMER_APP = 'fullstackfull/lavkooapp';

    private const TABLES = [
        self::BACKEND => 'docs/gcc/CI_PER_HEAD.md',
        self::CUSTOMER_APP => 'docs/gcc/CI_PER_HEAD_CUSTOMER_APP.md',
        'fullstackfull/lavkooappseller' => 'docs/gcc/CI_PER_HEAD_SELLER_APP.md',
        'the batch of 17 November' => 'docs/gcc/CI_OF_THE_BATCH_OF_2026-11-17.md',
    ];

    private const OVERLAY = 'Deployment overlay (artifact, deploys nothing)';

    private const ASKS_OF_A_DEPLOYMENT = 'What this change asks of a deployment';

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

    public function test_a_table_prints_the_titles_and_the_heads_of_the_repository_it_is_about(): void
    {
        $this->repositoryHas(self::CUSTOMER_APP, [
            $this->pull(2, 'the chooser', title: 'A country chooser'),
            $this->pull(1, 'the first screen', title: 'The first screen'),
        ]);
        $this->jobsOf(self::CUSTOMER_APP, 'the chooser', ['analyze-and-test' => 'success']);
        $this->jobsOf(self::CUSTOMER_APP, 'the first screen', ['analyze-and-test' => 'success']);

        $table = $this->tableOf(self::CUSTOMER_APP);

        foreach ([2 => ['the chooser', 'A country chooser'], 1 => ['the first screen', 'The first screen']] as $number => [$head, $title]) {
            $row = $this->rowOf($table, 1, (string) $number);

            $this->assertStringContainsString(self::CUSTOMER_APP . "/pull/{$number}/commits/" . sha1($head), $row[1]);
            $this->assertSame($title, end($row));
        }

        foreach ($this->askedOfGithub() as $question) {
            $this->assertStringStartsWith('api repos/' . self::CUSTOMER_APP . '/', $question, 'another repository was asked for this table');
        }
    }

    public function test_a_deployment_job_that_is_red_by_design_is_told_apart_from_a_job_that_did_not_pass(): void
    {
        $this->repositoryHas(self::BACKEND, [
            $this->pull(5, 'nothing red', state: 'open'),
            $this->pull(4, 'both deployment jobs', state: 'open'),
            $this->pull(3, 'a test and a deployment job', state: 'open'),
            $this->pull(2, 'cancelled', state: 'open'),
            $this->pull(1, 'never finished', state: 'open'),
        ]);
        $this->jobsOf(self::BACKEND, 'nothing red', ['Wallet tests, MySQL 8' => 'success', self::OVERLAY => 'skipped']);
        $this->jobsOf(self::BACKEND, 'both deployment jobs', [
            'Wallet tests, MySQL 8' => 'success',
            self::OVERLAY => 'failure',
            self::ASKS_OF_A_DEPLOYMENT => 'failure',
        ]);
        $this->jobsOf(self::BACKEND, 'a test and a deployment job', ['Wallet tests, MySQL 8' => 'failure', self::OVERLAY => 'failure']);
        $this->jobsOf(self::BACKEND, 'cancelled', ['Wallet tests, MySQL 8' => 'cancelled']);
        $this->jobsOf(self::BACKEND, 'never finished', ['Wallet tests, MySQL 8' => 'in_progress']);

        $table = $this->tableOf(self::BACKEND);

        $this->assertSame(
            [
                '5' => 'every job success or skipped',
                '4' => 'only the deployment jobs are red',
                '3' => 'NOT GREEN',
                '2' => 'NOT GREEN',
                '1' => 'NOT GREEN',
            ],
            array_column($this->rowsOf($table, 1), 2, 0),
        );
        $this->assertSame(
            [['3', 'failure'], ['2', 'cancelled'], ['1', 'in_progress']],
            array_map(static fn (array $row): array => [$row[0], $row[3]], $this->rowsOf($table, 2)),
            'the list of jobs that did not pass holds a deployment job, or leaves another one out',
        );
        $this->assertSame(['3', '2', '1'], array_column($this->rowsOf($table, 3), 0));
        $this->assertSame(
            [self::OVERLAY => '2', self::ASKS_OF_A_DEPLOYMENT => '1'],
            array_column($this->rowsOf($table, 4), 1, 0),
        );
    }

    public function test_a_head_whose_jobs_did_not_all_pass_is_followed_to_where_its_commits_went(): void
    {
        $written = (string) array_key_first(json_decode((string) file_get_contents($this->root() . '/' . self::FATES), true)['heads']);
        $this->repositoryHas(self::BACKEND, [
            $this->pull(7, 'still open', state: 'open'),
            $this->pull(6, 'merged', merged: '2026-12-06T09:00:00Z'),
            $this->pull(5, 'merged below another', merged: '2026-12-01T09:00:00Z', base: 'gcc/stack'),
            $this->pull(4, 'carried whole'),
            $this->pull(3, 'the very same tree'),
            $this->pull(2, $written),
            $this->pull(1, 'never ran'),
        ]);

        foreach (['still open', 'merged', 'merged below another', 'carried whole', 'the very same tree', $written] as $head) {
            $this->jobsOf(self::BACKEND, $head, ['Wallet tests, MySQL 8' => 'failure']);
        }

        $this->jobsOf(self::BACKEND, 'never ran', []);
        $this->commitsMissingFrom('main', ['merged below another' => 0, 'never ran' => 0]);
        $this->commitsMissingFrom('main', ['carried whole' => 2, 'the very same tree' => 2, $written => 2]);
        $this->commitsMissingFrom('merged', ['carried whole' => 0, 'the very same tree' => 1, $written => 1]);
        $this->treesAre(['merged' => 'one tree', 'the very same tree' => 'one tree', $written => 'another tree']);

        $fates = array_column($this->rowsOf($this->tableOf(self::BACKEND), 3), 3, 0);

        $this->assertStringContainsString('07cd1488', $fates['2'], 'what was written of a head GitHub cannot follow is not in the table');
        unset($fates['2']);
        $this->assertSame(
            [
                '7' => 'open: its next run answers for it',
                '6' => 'merged into main on 2026-12-06',
                '5' => 'closed, and every commit of it is in main',
                '4' => 'closed, and every commit of it is in pull request 6, merged into main on 2026-12-06',
                '3' => 'closed, and its whole tree is the tree of pull request 6, merged into main on 2026-12-06',
                '1' => 'closed, and every commit of it is in main',
            ],
            $fates,
        );
    }

    public function test_a_head_nobody_has_followed_is_named_and_turns_the_tool_red(): void
    {
        $this->repositoryHas(self::BACKEND, [$this->pull(2, 'left behind'), $this->pull(1, 'not answered for')]);
        $this->jobsOf(self::BACKEND, 'left behind', ['Wallet tests, MySQL 8' => 'failure']);
        $this->jobsOf(self::BACKEND, 'not answered for', ['Wallet tests, MySQL 8' => 'failure']);
        $this->commitsMissingFrom('main', ['left behind' => 1]);

        $run = $this->read(self::BACKEND);

        $this->assertSame(1, $run->getExitCode(), 'a red head nobody has followed left the tool green');

        foreach ([2 => 'left behind', 1 => 'not answered for'] as $number => $head) {
            $this->assertStringContainsString("lavkoo {$number} " . substr(sha1($head), 0, 8), $run->getErrorOutput());
            $this->assertSame('**nobody has said**', $this->rowOf($this->written(), 3, (string) $number)[3]);
        }
    }

    public function test_a_head_github_could_not_be_asked_about_is_not_a_head_no_job_ran_on(): void
    {
        $this->repositoryHas(self::BACKEND, [$this->pull(2, 'not answered for', state: 'open'), $this->pull(1, 'never ran', state: 'open')]);
        $this->jobsOf(self::BACKEND, 'never ran', []);

        $table = $this->tableOf(self::BACKEND);

        $this->assertSame(['2' => 'NOT READ', '1' => 'NO RUN'], array_column($this->rowsOf($table, 1), 2, 0));
        $this->assertSame([['1', 'no job ran']], array_map(static fn (array $row): array => [$row[0], $row[2]], $this->rowsOf($table, 3)));
    }

    public function test_a_question_github_refuses_in_passing_is_put_again(): void
    {
        $this->repositoryHas(self::BACKEND, [$this->pull(1, 'refused once', state: 'open')]);
        $this->jobsOf(self::BACKEND, 'refused once', ['Wallet tests, MySQL 8' => 'success']);
        $this->githubRefusesOnce('repos/' . self::BACKEND . '/commits/' . sha1('refused once') . '/check-runs?per_page=100&page=1');

        $this->assertSame('every job success or skipped', $this->rowOf($this->tableOf(self::BACKEND), 1, '1')[2]);
    }

    public function test_a_head_with_more_jobs_than_one_answer_holds_is_read_to_its_end(): void
    {
        $jobs = [];

        foreach (range(100, 249) as $number) {
            $jobs["job {$number}"] = 'success';
        }

        $this->repositoryHas(self::BACKEND, [$this->pull(1, 'many jobs', state: 'open')]);
        $this->jobsOf(self::BACKEND, 'many jobs', [...$jobs, 'job 249' => 'failure']);

        $row = $this->rowOf($this->tableOf(self::BACKEND), 1, '1');

        $this->assertSame('NOT GREEN', $row[2], 'the hundred and fiftieth job was not read');
        $this->assertStringContainsString('1 failure, 149 success', $row[3]);
    }

    public function test_what_a_job_answers_today_is_read_from_main_or_where_main_skips_it_from_the_last_pull_request_merged(): void
    {
        $this->repositoryHas(self::BACKEND, [
            $this->pull(4, 'open today', state: 'open'),
            $this->pull(3, 'opened after it and merged before it', merged: '2026-12-10T09:00:00Z'),
            $this->pull(2, 'merged last', merged: '2026-12-16T09:00:00Z'),
            $this->pull(1, 'long ago', merged: '2026-11-20T09:00:00Z'),
        ]);
        $this->jobsOf(self::BACKEND, 'main', [
            'Wallet tests, MySQL 8' => 'success',
            'Address tests, MySQL 8' => 'failure',
            'Tests, SQLite (PHP 8.3, the-rest)' => 'success',
            'Tests, SQLite (PHP 8.3, storefront-security-channels)' => 'success',
            'Catalog tests, MySQL 8 (A-M)' => 'success',
            'Catalog tests, MySQL 8 (N-Z)' => 'failure',
            'Saudi baseline expectations unchanged' => 'skipped',
            self::OVERLAY => 'failure',
        ]);
        $this->jobsOf(self::BACKEND, 'merged last', ['Saudi baseline expectations unchanged' => 'success', 'Wallet tests, MySQL 8' => 'failure']);
        $this->jobsOf(self::BACKEND, 'opened after it and merged before it', ['Saudi baseline expectations unchanged' => 'failure']);
        $this->jobsOf(self::BACKEND, 'open today', ['Wallet tests, MySQL 8' => 'success']);
        $this->jobsOf(self::BACKEND, 'long ago', [
            'Wallet tests, MySQL 8' => 'failure',
            'Address tests, MySQL 8' => 'failure',
            'Catalog tests, MySQL 8' => 'failure',
            'Tests, SQLite (PHP 8.3)' => 'failure',
            'Tests, SQLite (PHP 8.3, ${{ matrix.shard }})' => 'cancelled',
            'Saudi baseline expectations unchanged' => 'failure',
            'A job that was taken out' => 'failure',
        ]);

        $table = $this->tableOf(self::BACKEND);
        $today = array_column(array_filter($this->rowsOf($table, 2), static fn (array $row): bool => $row[0] === '1'), 4, 2);
        ksort($today);

        $this->assertSame(
            [
                'A job that was taken out' => 'no job of this name today',
                'Address tests, MySQL 8' => 'failure',
                'Catalog tests, MySQL 8' => 'success, failure, as 2 jobs',
                'Saudi baseline expectations unchanged' => 'success on pull request 2',
                'Tests, SQLite (PHP 8.3)' => 'success, as 2 jobs',
                'Tests, SQLite (PHP 8.3, ${{ matrix.shard }})' => 'success, as 2 jobs',
                'Wallet tests, MySQL 8' => 'success',
            ],
            $today,
        );
        $this->assertSame('4 of 7 pass', $this->rowOf($table, 3, '1')[4], 'a job split into one half that passes and one that does not is no pass');
        $this->assertSame('all 1 pass', $this->rowOf($table, 3, '2')[4]);
    }

    public function test_the_heads_a_document_named_are_read_as_it_named_them_and_beside_what_it_said(): void
    {
        $this->repositoryHas(self::CUSTOMER_APP, [
            $this->pull(2, 'where it was', title: 'The one that stayed', merged: '2026-11-20T09:00:00Z'),
            $this->pull(1, 'where it went', title: 'The one that moved', state: 'open'),
        ]);
        $this->jobsOf(self::CUSTOMER_APP, 'where it was', ['analyze-and-test' => 'failure']);
        $this->jobsOf(self::CUSTOMER_APP, 'when it was named', ['analyze-and-test' => 'success']);
        $this->githubAnswers([
            'repos/' . self::CUSTOMER_APP . '/commits/' . substr(sha1('where it was'), 0, 8) => ['sha' => sha1('where it was')],
            'repos/' . self::CUSTOMER_APP . '/commits/' . substr(sha1('when it was named'), 0, 8) => ['sha' => sha1('when it was named')],
        ]);
        $list = $this->aListOfHeads('Both are green.');

        $this->assertSame(0, $this->runBesideTheDesk([self::TOOL, "--heads={$list}", "--out={$this->desk}/table.md"])->getExitCode());

        $stayed = $this->rowOf($this->written(), 1, 'lavkooapp 2');
        $moved = $this->rowOf($this->written(), 1, 'lavkooapp 1');

        $this->assertSame(['the same', 'every job success or skipped', '**NOT GREEN**'], array_slice($stayed, 2, 3));
        $this->assertSame('merged into main on 2026-11-20', $this->rowOf($this->written(), 3, 'lavkooapp 2')[3]);
        $this->assertStringContainsString(sha1('when it was named'), $moved[1], 'the head that is there today was read for the one that was named');
        $this->assertSame(
            ['`' . substr(sha1('where it went'), 0, 8) . '`', 'every job success or skipped', 'the same'],
            array_slice($moved, 2, 3),
        );
        $this->assertStringContainsString(
            'The pull requests of **1** have moved since: lavkooapp 1 (`' . substr(sha1('when it was named'), 0, 8) . '`).',
            $this->written(),
        );
        $this->assertStringContainsString('GitHub answers today what that document said on **1** of them.', $this->written());
    }

    public function test_a_list_of_heads_that_quotes_words_its_document_does_not_hold_is_refused(): void
    {
        $list = $this->aListOfHeads('One of them is red.');

        $run = $this->runBesideTheDesk([self::TOOL, "--heads={$list}", "--out={$this->desk}/table.md"]);

        $this->assertSame(1, $run->getExitCode());
        $this->assertStringContainsString('One of them is red.', $run->getErrorOutput());
        $this->assertSame('', $this->written(), 'a record was written on words nobody said');
        $this->assertSame([], $this->askedOfGithub());
    }

    public function test_a_table_that_leaves_a_pull_request_out_or_names_a_head_it_has_left_is_stale(): void
    {
        $first = $this->pull(1, 'as it was', state: 'open');
        $this->repositoryHas(self::BACKEND, [$first]);
        $this->jobsOf(self::BACKEND, 'as it was', ['Wallet tests, MySQL 8' => 'success']);
        $this->tableOf(self::BACKEND);

        $this->assertSame(0, $this->read(self::BACKEND, '--check')->getExitCode(), 'a table that has just been written is called stale');

        $this->repositoryHas(self::BACKEND, [$this->pull(2, 'a new one', state: 'open'), $first]);
        $leftOut = $this->read(self::BACKEND, '--check');
        $this->assertSame([1, true], [$leftOut->getExitCode(), str_contains($leftOut->getErrorOutput(), '2 has no row')]);

        $this->repositoryHas(self::BACKEND, [$this->pull(1, 'as it is now', state: 'open')]);
        $moved = $this->read(self::BACKEND, '--check');
        $said = '1 has moved to ' . substr(sha1('as it is now'), 0, 8);
        $this->assertSame([1, true], [$moved->getExitCode(), str_contains($moved->getErrorOutput(), $said)]);
    }

    public function test_no_committed_app_table_prints_the_title_the_backend_has_for_that_number(): void
    {
        $titles = static fn (array $rows): array => array_map(static fn (array $row): string => (string) end($row), array_column($rows, null, 0));
        $backend = $titles($this->rowsOf($this->committed(self::BACKEND), 1));

        foreach ([self::CUSTOMER_APP, 'fullstackfull/lavkooappseller'] as $app) {
            $ofTheApp = $titles($this->rowsOf($this->committed($app), 1));

            $this->assertNotSame([], $ofTheApp);
            $this->assertNotContains('', $ofTheApp, "a pull request of {$app} has no title");
            $this->assertSame([], array_intersect_assoc($ofTheApp, $backend), "the table of {$app} prints titles of the backend");
        }
    }

    public function test_every_committed_table_follows_each_head_that_did_not_pass_and_counts_what_it_shows(): void
    {
        foreach (self::TABLES as $about => $path) {
            $table = $this->committed($about);
            $verdicts = $this->verdictsOf($table);
            $fates = array_column($this->rowsOf($table, 3), 3, 0);

            $this->assertSame(array_keys(array_intersect($verdicts, ['NOT GREEN', 'NO RUN'])), array_keys($fates), $path);
            $this->assertNotContains('**nobody has said**', $fates, "{$path} holds a red head nobody has followed");
            $this->assertNotContains('', $fates, $path);

            preg_match('/\*\*(\d+)\*\* are NOT GREEN .*?, \*\*(\d+)\*\* have no run at all, \*\*(\d+)\*\* could not be read/', $table, $said);
            $counts = array_count_values($verdicts);
            $this->assertSame(
                [$counts['NOT GREEN'] ?? 0, $counts['NO RUN'] ?? 0, $counts['NOT READ'] ?? 0],
                array_map(intval(...), array_slice($said, 1)),
                "{$path} opens with counts that are not those of its rows",
            );
            $this->assertNotContains(self::OVERLAY, array_column($this->rowsOf($table, 2), 2), $path);
            $this->assertNotContains(self::ASKS_OF_A_DEPLOYMENT, array_column($this->rowsOf($table, 2), 2), $path);
        }
    }

    public function test_the_jobs_called_red_by_design_are_the_ones_the_merge_gate_leaves_out(): void
    {
        $jobs = Yaml::parseFile($this->root() . '/.github/workflows/ci.yml')['jobs'];
        $leftOut = array_diff_key($jobs, array_flip($jobs['every-gate-passed']['needs']), ['every-gate-passed' => true]);
        $names = array_column($leftOut, 'name');
        sort($names);

        foreach (self::TABLES as $about => $path) {
            $redByDesign = array_column($this->rowsOf($this->committed($about), 4), 0);
            sort($redByDesign);

            $this->assertSame($names, $redByDesign, "{$path} excuses a job the merge gate asks for, or blames one it does not");
        }
    }

    /** @return array<string, mixed> a pull request as GitHub lists it */
    private function pull(
        int $number,
        string $head,
        string $title = 'Any change',
        ?string $merged = null,
        string $state = 'closed',
        string $base = 'main',
    ): array {
        return [
            'number' => $number,
            'title' => $title,
            'state' => $state,
            'merged_at' => $merged,
            'head' => ['sha' => $this->shaOf($head)],
            'base' => ['ref' => $base],
        ];
    }

    private function shaOf(string $head): string
    {
        return preg_match('/^[0-9a-f]{40}$/', $head) === 1 ? $head : sha1($head);
    }

    /** @param list<array<string, mixed>> $pulls newest first, as GitHub sends them */
    private function repositoryHas(string $repository, array $pulls): void
    {
        $this->githubAnswers([
            "repos/{$repository}/pulls?state=all&per_page=100&page=1" => $pulls,
            "repos/{$repository}/commits/main" => ['sha' => $this->shaOf('main')],
        ]);
    }

    /** @param array<string, string> $verdicts job => its conclusion, or its status while it has none */
    private function jobsOf(string $repository, string $head, array $verdicts): void
    {
        $runs = [];

        foreach ($verdicts as $job => $verdict) {
            $runs[] = $verdict === 'in_progress'
                ? ['name' => $job, 'status' => $verdict, 'conclusion' => null]
                : ['name' => $job, 'status' => 'completed', 'conclusion' => $verdict];
        }

        foreach (array_chunk($runs, 100) ?: [[]] as $index => $page) {
            $this->githubAnswers([
                "repos/{$repository}/commits/{$this->shaOf($head)}/check-runs?per_page=100&page=" . ($index + 1) => [
                    'total_count' => count($runs),
                    'check_runs' => $page,
                ],
            ]);
        }
    }

    /** @param array<string, int> $missing head => how many of its commits the other one does not hold */
    private function commitsMissingFrom(string $whole, array $missing): void
    {
        foreach ($missing as $head => $commits) {
            $this->githubAnswers([
                'repos/' . self::BACKEND . "/compare/{$this->shaOf($whole)}...{$this->shaOf($head)}?per_page=1&page=2" => ['ahead_by' => $commits],
            ]);
        }
    }

    /** @param array<string, string> $trees head => the tree it holds */
    private function treesAre(array $trees): void
    {
        foreach ($trees as $head => $tree) {
            $this->githubAnswers(['repos/' . self::BACKEND . "/git/commits/{$this->shaOf($head)}" => ['tree' => ['sha' => sha1($tree)]]]);
        }
    }

    /** A document that says «Both are green.» of two heads, and the list that quotes it with these words. */
    private function aListOfHeads(string $words): string
    {
        file_put_contents($this->desk . '/handoff.md', "# A day\n\nBoth are green.\n");
        file_put_contents($this->desk . '/heads.json', json_encode([
            'title' => 'the CI of a day, read again',
            'why' => 'A day is read again.',
            'named_by' => $this->desk . '/handoff.md',
            'record' => $this->desk . '/table.md',
            'statements' => [[
                'repository' => self::CUSTOMER_APP,
                'verdict' => 'every job success or skipped',
                'words' => $words,
                'heads' => ['2' => substr(sha1('where it was'), 0, 8), '1' => substr(sha1('when it was named'), 0, 8)],
            ]],
        ], JSON_THROW_ON_ERROR));

        return $this->desk . '/heads.json';
    }

    private function read(string $repository, string ...$more): Process
    {
        return $this->runBesideTheDesk([self::TOOL, "--repo={$repository}", "--out={$this->desk}/table.md", ...$more]);
    }

    /** The table of a repository, from a run that must succeed. */
    private function tableOf(string $repository): string
    {
        $run = $this->read($repository);

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());

        return $this->written();
    }

    private function written(): string
    {
        return is_file($this->desk . '/table.md') ? (string) file_get_contents($this->desk . '/table.md') : '';
    }

    private function committed(string $about): string
    {
        $path = $this->root() . '/' . self::TABLES[$about];

        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** @return array<int|string, string> how section 1 names a head => its verdict, which a record of named heads prints beside what was said */
    private function verdictsOf(string $table): array
    {
        $rows = $this->rowsOf($table, 1);

        return str_contains($table, '| the document said | GitHub says today |')
            ? array_map(static fn (array $row): string => $row[4] === 'the same' ? $row[3] : trim($row[4], '*'), array_column($rows, null, 0))
            : array_column($rows, 2, 0);
    }

    /** @return list<list<string>> the rows of the table under one numbered section, without its head */
    private function rowsOf(string $document, int $section): array
    {
        $this->assertSame(1, preg_match("/^## {$section}\\. .*?(?=^## |\\z)/ms", $document, $text), "the table has no section {$section}");
        preg_match_all('/^\| (.+) \|$/m', $text[0], $rows);

        return array_map(static fn (string $row): array => explode(' | ', $row), array_slice($rows[1], 1));
    }

    /** @return list<string> */
    private function rowOf(string $document, int $section, string $first): array
    {
        $rows = array_column($this->rowsOf($document, $section), null, 0);

        $this->assertArrayHasKey($first, $rows, "section {$section} has no row for {$first}");

        return $rows[$first];
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
