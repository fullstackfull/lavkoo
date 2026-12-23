<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The gate of `m:949`, driven on real git histories: a feature's class stands before its code, and git says so.
 */
class AFeatureIsClassifiedBeforeItsCodeTest extends TestCase
{
    private const GATE = 'scripts/ci/a-feature-is-classified-before-its-code.php';

    private const PAGE = 'docs/gcc/FEATURE_CLASSES.md';

    private string $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = sys_get_temp_dir() . '/feature-classes-' . bin2hex(random_bytes(6));
        mkdir($this->repository);
        $this->git('init', '-q', '-b', 'main');
        $this->git('config', 'user.name', 'Test');
        $this->git('config', 'user.email', 'test@example.test');
        $this->commit([self::PAGE => $this->page('F-001', 'Extend Existing')]);
        $this->git('checkout', '-q', '-b', 'work');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->repository));

        parent::tearDown();
    }

    public function test_a_class_on_the_base_branch_passes(): void
    {
        $this->commit(['app/One.php' => 'one']);

        $this->assertPasses('F-001', 'on the base branch before this change began');
    }

    public function test_a_class_written_in_an_older_commit_of_the_branch_passes(): void
    {
        $this->commit([self::PAGE => $this->page('F-001', 'Extend Existing') . $this->row('F-002', 'New Capability Required')]);
        $this->commit(['app/Two.php' => 'two']);
        $this->commit(['config/two.php' => 'two']);

        $this->assertPasses("F-001,\nF-002", 'before every commit of its code');
    }

    public function test_a_class_written_after_the_code_or_with_it_is_refused(): void
    {
        $classified = [self::PAGE => $this->page('F-001', 'Extend Existing') . $this->row('F-002', 'New Capability Required')];

        $this->commit(['app/Two.php' => 'two']);
        $this->commit($classified);
        $this->assertRefused('F-002', 'touches code without that commit before it');

        $this->git('checkout', '-q', '-B', 'work', 'main');
        $this->commit($classified + ['app/Two.php' => 'two']);
        $this->assertRefused('F-002', 'touches code without that commit before it');
    }

    public function test_code_of_a_side_branch_that_never_saw_the_class_is_refused(): void
    {
        $this->git('checkout', '-q', '-b', 'side');
        $this->commit(['app/Two.php' => 'two']);
        $this->git('checkout', '-q', 'work');
        $this->commit([self::PAGE => $this->page('F-001', 'Extend Existing') . $this->row('F-002', 'New Capability Required')]);
        $this->git('merge', '-q', '--no-edit', 'side');

        $this->assertRefused('F-002', 'touches code without that commit before it');
    }

    public function test_a_typed_date_does_not_put_a_class_first(): void
    {
        $this->commit(['app/Two.php' => 'two']);
        $this->commit([self::PAGE => $this->page('F-001', 'Extend Existing') . $this->row('F-002', 'New Capability Required')], date: '2020-01-01T00:00:00Z');

        $this->assertRefused('F-002 (classified on 2020-01-01)', 'touches code without that commit before it');
    }

    public function test_a_feature_without_a_row_and_an_unsettled_class_are_refused(): void
    {
        $this->commit([self::PAGE => $this->page('F-001', 'Extend Existing') . $this->row('F-002', 'Unknown / Requires Verification')]);
        $this->commit(['app/Two.php' => 'two']);

        $this->assertRefused('F-009', 'F-009 has no row');
        $this->assertRefused('F-002', 'not a class anything can be built on');
    }

    #[DataProvider('silences')]
    public function test_silence_is_refused(string $answer): void
    {
        $this->commit(['app/One.php' => 'one']);

        $this->assertRefused($answer, 'names no row of');
    }

    /** @return iterable<string, array{string}> */
    public static function silences(): iterable
    {
        yield 'empty' => [''];
        yield 'the comment of the template' => ['<!-- such as F-001 -->'];
        yield 'words' => ['A few small things'];
    }

    public function test_a_body_without_the_field_is_refused(): void
    {
        $this->commit(['app/One.php' => 'one']);

        [$code, $output] = $this->gate("## What this changes\n\nF-001");

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('does not carry', $output);
    }

    public function test_no_feature_is_an_answer_until_the_change_creates_a_table(): void
    {
        $this->commit(['app/One.php' => 'one']);
        $this->assertPasses('No feature in this change', 'no feature in this change');

        $this->commit(['database/migrations/2027_01_01_000000_create_things.php' => "<?php\nSchema::create('things', fn () => null);\n"]);
        $this->assertRefused('No feature in this change', "Schema::create('things'");
    }

    public function test_a_change_that_touches_no_code_is_not_asked(): void
    {
        $this->commit(['docs/a.md' => 'a', 'tests/ATest.php' => 'a']);

        $this->assertPasses('', 'no commit of this change touches code');
    }

    public function test_work_begun_before_the_page_is_not_judged_and_the_gate_says_so(): void
    {
        $this->git('checkout', '-q', '--orphan', 'older');
        $this->git('rm', '-q', '-r', '--cached', '.');
        unlink($this->repository . '/' . self::PAGE);
        $this->commit(['README.md' => 'older']);
        $this->git('branch', '-f', 'main', 'older');
        $this->git('checkout', '-q', '-B', 'work');
        $this->commit([self::PAGE => $this->page('F-001', 'Extend Existing'), 'app/One.php' => 'one']);

        $this->assertPasses('', 'began before the rule');
    }

    public function test_a_shallow_clone_never_passes(): void
    {
        $this->commit(['app/One.php' => 'one']);
        $shallow = $this->repository . '/shallow';
        exec('git clone -q --depth=1 --branch work ' . escapeshellarg('file://' . $this->repository) . ' ' . escapeshellarg($shallow) . ' 2>&1');

        [$code, $output] = $this->gate($this->body('F-001'), repository: $shallow, base: 'HEAD', head: 'HEAD');

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('shallow', $output);
    }

    public function test_the_workflow_runs_it_with_the_history_and_hands_the_body_over_as_a_value(): void
    {
        $job = Yaml::parseFile($this->root() . '/.github/workflows/ci.yml')['jobs']['reuse-class-declared'];
        $steps = array_values(array_filter($job['steps'], static fn (array $step): bool => str_contains($step['run'] ?? '', self::GATE)));

        $this->assertCount(1, $steps);
        $this->assertSame(0, $job['steps'][0]['with']['fetch-depth'] ?? null);
        $this->assertStringNotContainsString('${{', $steps[0]['run'], 'text of a pull request must never reach the shell');
        $this->assertSame(['PR_BODY', 'BASE', 'HEAD'], array_keys($steps[0]['env']));
        $this->assertArrayNotHasKey('continue-on-error', $steps[0]);
    }

    public function test_the_template_asks_for_the_field_and_every_row_of_the_page_carries_one_of_the_six_classes(): void
    {
        $this->assertStringContainsString('**Features of this change:**', (string) file_get_contents($this->root() . '/.github/PULL_REQUEST_TEMPLATE.md'));

        $page = (string) file_get_contents($this->root() . '/' . self::PAGE);
        preg_match_all('/^\| (F-\d{3}) \| ([^|]+) \| ([^|]+) \| ([^|]+) \| ([^|]+) \|$/m', $page, $rows, PREG_SET_ORDER);
        $this->assertCount(substr_count($page, "\n| F-"), $rows, 'a row the gate cannot read');
        $this->assertSame(array_unique(array_column($rows, 1)), array_column($rows, 1), 'an id names one feature for ever');

        $classes = (string) file_get_contents($this->root() . '/docs/gcc/REUSE_CLASSIFICATION.md');
        foreach ($rows as [, $id, , $class, $criteria]) {
            $this->assertStringContainsString("| **{$class}** |", $classes, "{$id} carries a class that is not one of the six");
            $this->assertMatchesRegularExpression('/^`[a-m]:\d+`(, `[a-m]:\d+`)*$/', $criteria, "{$id} names no criterion");
        }
    }

    private function assertPasses(string $answer, string $saying): void
    {
        [$code, $output] = $this->gate($this->body($answer));

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString($saying, $output);
    }

    private function assertRefused(string $answer, string $saying): void
    {
        [$code, $output] = $this->gate($this->body($answer));

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString($saying, $output);
    }

    private function body(string $answer): string
    {
        return "**Where the class was recorded, and when:**\nhere\n\n**Features of this change:**\n{$answer}\n\n## What this changes\n\nF-001 is only talked about here.\n";
    }

    /** @return array{int, string} */
    private function gate(string $body, ?string $repository = null, string $base = 'main', string $head = 'work'): array
    {
        $process = proc_open(
            [PHP_BINARY, $this->root() . '/' . self::GATE, '--base=' . $base, '--head=' . $head, '--repository=' . ($repository ?? $this->repository)],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            env_vars: ['PR_BODY' => $body] + getenv(),
        );
        $output = (string) stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }

    private function page(string $id, string $class): string
    {
        return "| Id | Feature | Class | Criterion | Why |\n|---|---|---|---|---|\n" . $this->row($id, $class);
    }

    private function row(string $id, string $class): string
    {
        return "| {$id} | A feature | {$class} | `a:1` | Because |\n";
    }

    /** @param array<string, string> $files */
    private function commit(array $files, ?string $date = null): void
    {
        foreach ($files as $path => $content) {
            @mkdir(dirname($this->repository . '/' . $path), recursive: true);
            file_put_contents($this->repository . '/' . $path, $content);
        }
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', 'a step', ...($date === null ? [] : ['--date=' . $date]));
    }

    private function git(string ...$arguments): void
    {
        exec(implode(' ', array_map('escapeshellarg', ['git', '-C', $this->repository, '-c', 'commit.gpgsign=false', ...$arguments])) . ' 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
