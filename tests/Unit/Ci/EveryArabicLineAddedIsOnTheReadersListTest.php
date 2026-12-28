<?php

namespace Tests\Unit\Ci;

use ArabicReviewGuard\WhatAChangeAddsInArabic;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

require_once dirname(__DIR__, 3) . '/scripts/ci/arabic-review-guard.php';

/**
 * The check that no Arabic text reaches the repository without the native reader being given it (M1-13, R5).
 *
 * The gap it closes was measured, not imagined: on 2026-12-08 the reader's list held the 247 lines of the thirteen pull requests
 * frozen before round 14's merge and the 71 lines of one open pull request -- and **120 Arabic lines that rounds 15, 16 and 17 had
 * merged into `main` were on no list at all**, 88 of them not anywhere in the file. The list is generated from what UNMERGED work
 * adds, so the day work merges its lines leave the list: the gate was emptying itself, exactly as it did once before for the
 * thirteen. A list that cannot be kept complete by hand is kept complete by this.
 *
 * Since 2026-12-14 the script asks a SECOND question, and these cases cover it too: every Arabic line the BASE already holds is filed in
 * the list as text that has landed, above the open-pull-requests heading. The first question is satisfied by a line appearing anywhere in
 * the file, so merged text passed it while sitting under a heading calling the work unmerged -- all 38 lines round 19's merge put on
 * `main` were filed under "This branch's unpushed work, read from the working tree", which the next regeneration deletes.
 *
 * Every case drives the real script through real git in a throwaway repository, because what it has to get right is the diff.
 */
class EveryArabicLineAddedIsOnTheReadersListTest extends TestCase
{
    private const GUARD = __DIR__ . '/../../../scripts/ci/arabic-review-guard.php';

    /** Three words of Arabic, written as code points so this file's own bytes are not a line the guard would have to know about. */
    private const REVIEWED = "\u{0645}\u{0631}\u{062d}\u{0628}\u{064b}\u{0627} \u{0628}\u{0627}\u{0644}\u{0633}\u{0648}\u{0642}";

    private const UNREVIEWED = "\u{0643}\u{0644}\u{0645}\u{0629} \u{062c}\u{062f}\u{064a}\u{062f}\u{0629} \u{062a}\u{0645}\u{0627}\u{0645}\u{064b}\u{0627}";

    /** @var array<string, string|false> */
    private array $environment = [];

    private string $repo;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        if ((new Process(['git', '--version']))->run() !== 0) {
            $this->markTestSkipped('git is not available.');
        }

        foreach (['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1'] as $name => $value) {
            $this->environment[$name] = getenv($name);
            putenv("{$name}={$value}");
        }

        $this->repo = sys_get_temp_dir() . '/arabic-guard-test-' . bin2hex(random_bytes(4));
        mkdir($this->repo, 0755, true);
        $this->git(['init', '-q', '-b', 'main']);
        foreach ([['user.email', 'test@example.test'], ['user.name', 'Test'], ['commit.gpgsign', 'false'], ['core.hooksPath', '/dev/null']] as [$key, $value]) {
            $this->git(['config', $key, $value]);
        }
        $this->commit([
            'README.md' => "# Project\n",
            'docs/list.md' => "# the reader's list\n",
            'resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n];\n",
        ], 'base');
        // The list states the range its merged part covers, as the real one does, and the range has to name a commit THIS repository has.
        $this->commit(['docs/list.md' => $this->listSaying($this->revision(), $this->rowTheReaderHas())], 'the list states the range it covers');
        $this->base = $this->revision();
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->repo]))->run();
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
        parent::tearDown();
    }

    public function test_an_arabic_line_added_to_the_language_files_that_the_list_does_not_hold_is_refused(): void
    {
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n    'fresh' => '" . self::UNREVIEWED . "',\n];\n"], 'a new word');

        $run = $this->runGuard();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $this->assertStringContainsString('resources/lang/sa/new-messages.php:4', $run->getOutput());
        $this->assertStringContainsString('fresh', $run->getOutput());
        // The text itself is printed: this is words for reading, not a secret, and a reader told only where it is cannot add it.
        $this->assertStringContainsString(self::UNREVIEWED, $run->getOutput());
    }

    public function test_the_same_line_passes_once_the_list_holds_its_text(): void
    {
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n    'greeting' => '" . self::REVIEWED . "',\n];\n"], 'a word the reader has');

        $run = $this->runGuard();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
    }

    public function test_arabic_hard_coded_outside_the_language_files_is_refused_too(): void
    {
        // The tool that writes the list reads `resources/lang` alone. A string in a view or a seeder is the one nobody would list.
        $this->commit([
            'resources/views/web-views/banner.blade.php' => "<h1>" . self::UNREVIEWED . "</h1>\n",
            'database/seeders/WordSeeder.php' => "<?php\n\$title = '" . self::UNREVIEWED . "';\n",
            'Modules/AI/Resources/lang/sa/ai.php' => "<?php\nreturn ['hint' => '" . self::UNREVIEWED . "'];\n",
        ], 'arabic outside resources/lang');

        $run = $this->runGuard();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        foreach (['resources/views/web-views/banner.blade.php', 'database/seeders/WordSeeder.php', 'Modules/AI/Resources/lang/sa/ai.php'] as $path) {
            $this->assertStringContainsString($path, $run->getOutput());
        }
    }

    public function test_the_places_whose_arabic_is_not_the_platforms_words_are_left_alone(): void
    {
        // A document quotes a string to discuss it and a test asserts one; neither is a word a customer reads, and the list itself is a document.
        $this->commit([
            'docs/gcc/audits/finding.md' => "The screen says " . self::UNREVIEWED . " today.\n",
            'tests/Feature/Storefront/WordTest.php' => "<?php\n// asserts '" . self::UNREVIEWED . "'\n",
            'public/js/built.js' => "var t='" . self::UNREVIEWED . "';\n",
        ], 'arabic in a document, a test and a built file');

        $run = $this->runGuard();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
    }

    public function test_a_document_too_big_to_read_does_not_hide_a_new_word_beside_it(): void
    {
        $this->commit([
            'docs/pictures/screen.svg' => str_repeat("a picture of a screen\n", 400_000),
            'resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n    'fresh' => '" . self::UNREVIEWED . "',\n];\n",
        ], 'a big document and a new word');

        $run = $this->runGuard();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $this->assertStringContainsString('fresh', $run->getOutput());
    }

    public function test_one_file_of_the_platform_too_big_to_read_still_stops_the_check(): void
    {
        $this->commit(['resources/views/big.blade.php' => str_repeat("a line of a page of the platform\n", 300_000)], 'more than the check may read');

        $run = $this->runGuard();

        $this->assertSame(2, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $this->assertStringContainsString('too large to read', $run->getOutput() . $run->getErrorOutput());
    }

    public function test_a_change_of_many_files_is_read_to_its_last_line_however_big_it_is(): void
    {
        $page = str_repeat("a line of a page of the platform\n", 120_000);
        $this->commit([
            'resources/views/a.blade.php' => $page, 'resources/views/b.blade.php' => $page, 'resources/views/c.blade.php' => $page . self::UNREVIEWED . "\n",
        ], 'three pages drawn anew');

        $run = $this->runGuard();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $this->assertStringContainsString('resources/views/c.blade.php:120001', $run->getOutput());
    }

    public function test_a_line_taken_away_is_not_a_line_added(): void
    {
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n    'gone' => '" . self::UNREVIEWED . "',\n];\n"], 'add it');
        // The merged part's range starts where the word already is, so the second question has nothing to say about it and what this
        // case measures is the first question alone: a `-` line carrying Arabic is a line taken away and not a line added.
        $this->commit(['docs/list.md' => $this->listSaying($this->revision(), $this->rowTheReaderHas())], 'the list covers the word already');
        $this->base = $this->revision();
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n];\n"], 'take it away again');

        $run = $this->runGuard();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
    }

    public function test_a_change_that_adds_no_arabic_passes(): void
    {
        $this->commit(['app/Services/Thing.php' => "<?php\nclass Thing { public const NAME = 'Thing'; }\n"], 'english only');

        $run = $this->runGuard();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
    }

    public function test_a_pipe_inside_the_text_is_recognised_through_the_markdown_escape_the_list_writes(): void
    {
        $withPipe = self::REVIEWED . ' | ' . self::REVIEWED;
        $this->commit([
            'docs/list.md' => $this->listSaying($this->base, "| `x` | `piped` | " . str_replace('|', '\\|', $withPipe) . " |\n"),
        ], 'the list escapes the pipe');
        $this->base = $this->revision();
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'piped' => '" . $withPipe . "',\n];\n"], 'the source file does not');

        $run = $this->runGuard();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
    }

    public function test_a_missing_or_wordless_list_stops_the_check_instead_of_passing_everything(): void
    {
        // The hole this closes: a check against a list it could not read would report every change clean, which is worse than no check.
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn ['fresh' => '" . self::UNREVIEWED . "'];\n"], 'a new word');

        $missing = $this->runGuard(['--list=' . $this->repo . '/docs/nowhere.md']);
        $this->assertSame(2, $missing->getExitCode(), $missing->getOutput());
        $this->assertStringContainsString('missing or holds no Arabic', $missing->getErrorOutput());

        file_put_contents($this->repo . '/docs/empty.md', "# a list with no words on it\n");
        $wordless = $this->runGuard(['--list=' . $this->repo . '/docs/empty.md']);
        $this->assertSame(2, $wordless->getExitCode(), $wordless->getOutput());
    }

    public function test_the_check_is_in_force_in_ci_and_reads_the_list_the_repository_keeps(): void
    {
        // A guard no job runs is decoration, and a guard pointed at another file would pass while this one went stale.
        $workflow = (string) file_get_contents(dirname(__DIR__, 3) . '/.github/workflows/ci.yml');

        $this->assertStringContainsString('scripts/ci/arabic-review-guard.php', $workflow);
        $this->assertFileExists(dirname(__DIR__, 3) . '/docs/gcc/ARABIC_TEXT_FOR_REVIEW.md');
        $this->assertMatchesRegularExpression(
            '/[\x{0600}-\x{06FF}]/u',
            (string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/ARABIC_TEXT_FOR_REVIEW.md'),
            "the reader's list holds no Arabic, so the guard in CI would refuse to run",
        );
    }

    public function test_a_line_number_comes_from_the_hunk_header_and_not_from_counting_the_file(): void
    {
        // Driven straight at the parser, because the arithmetic is where a report that names the wrong line would come from: with
        // `--unified=0` an added line sits at the hunk's own start, and the second hunk of a long file is nowhere near the first.
        $diff = implode("\n", [
            'diff --git a/resources/lang/sa/new-messages.php b/resources/lang/sa/new-messages.php',
            '+++ b/resources/lang/sa/new-messages.php',
            '@@ -40,0 +41,2 @@',
            "+    'one' => '" . self::UNREVIEWED . "',",
            "+    'two' => '" . self::REVIEWED . "',",
            '@@ -900,0 +902 @@',
            "+    'three' => '" . self::UNREVIEWED . "',",
        ]);

        $findings = (new WhatAChangeAddsInArabic($this->repo, $this->repo . '/docs/list.md'))->unreviewedIn($diff);

        $this->assertSame([41, 902], array_column($findings, 'line'));
        $this->assertSame(['one', 'three'], array_column($findings, 'key'));
    }

    public function test_a_line_the_base_already_holds_is_refused_while_the_list_files_it_as_work_that_has_not_landed(): void
    {
        // The whole of the second question. Nothing is added by this change at all: the word is already in the base, which is what
        // "live text" means, and the list carries it only below the open-pull-requests heading -- so the first question passes it,
        // because that question asks whether the text appears anywhere, and the next regeneration of the list deletes the row.
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n    'landed' => '" . self::UNREVIEWED . "',\n];\n"], 'the word merges');
        $this->commit([
            'docs/list.md' => $this->listSaying($this->base, $this->rowTheReaderHas(), "| `resources/lang/sa/new-messages.php` | `landed` | " . self::UNREVIEWED . " |\n"),
        ], 'and is filed as an open pull request');
        $this->base = $this->revision();

        $run = $this->runGuard();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $this->assertStringContainsString('filed in the', $run->getOutput());
        $this->assertStringContainsString('has not landed', $run->getOutput());
        $this->assertStringContainsString('landed', $run->getOutput());
        $this->assertStringContainsString(self::UNREVIEWED, $run->getOutput());
        // And it says what to run, with the range the list itself states, because a reader told only that it is wrong cannot fix it.
        $this->assertStringContainsString('--merged', $run->getOutput());
    }

    public function test_the_same_line_passes_once_the_merged_part_holds_it(): void
    {
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn [\n    'kept' => 'Kept',\n    'landed' => '" . self::UNREVIEWED . "',\n];\n"], 'the word merges');
        $this->commit([
            'docs/list.md' => $this->listSaying(
                $this->base,
                $this->rowTheReaderHas() . "| `resources/lang/sa/new-messages.php` | `landed` | " . self::UNREVIEWED . " |\n",
            ),
        ], 'and the merged part is regenerated to hold it');
        $this->base = $this->revision();

        $run = $this->runGuard();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
    }

    public function test_a_list_that_states_no_range_or_no_open_section_stops_the_check(): void
    {
        // Same stance as a missing list: a check that cannot read where a line is filed would pass every change, which is worse than none.
        $this->commit(['resources/lang/sa/new-messages.php' => "<?php\nreturn ['kept' => 'Kept'];\n"], 'nothing in Arabic');

        file_put_contents($this->repo . '/docs/no-range.md', "# a list\n\n## Open pull requests\n\n| `x` | `k` | " . self::REVIEWED . " |\n");
        $noRange = $this->runGuard(['--list=' . $this->repo . '/docs/no-range.md']);
        $this->assertSame(2, $noRange->getExitCode(), $noRange->getOutput());
        $this->assertStringContainsString('where a line is filed cannot be read', $noRange->getErrorOutput());

        file_put_contents($this->repo . '/docs/no-open.md', "# a list\n\nGenerated by `x --merged " . $this->base . "..HEAD <checkout>`.\n\n| `x` | `k` | " . self::REVIEWED . " |\n");
        $noOpen = $this->runGuard(['--list=' . $this->repo . '/docs/no-open.md']);
        $this->assertSame(2, $noOpen->getExitCode(), $noOpen->getOutput());
    }

    /** The row the fixture list holds above the open-pull-requests heading: text that has landed, where landed text belongs. */
    private function rowTheReaderHas(): string
    {
        return '| `resources/lang/sa/x.php` | `greeting` | ' . self::REVIEWED . " |\n";
    }

    /**
     * The fixture list in the shape the guard reads: a merged part that states the range it was generated from, then the heading of
     * the open-pull-requests part. What is above that heading has landed; what is below it is work that has not.
     */
    private function listSaying(string $mergedFrom, string $landed, string $open = ''): string
    {
        return "# the reader's list\n\n## Merged since that freeze, and regenerated from the range\n\n"
            . "Generated by `docs/gcc/tools/list_arabic_strings.py --merged {$mergedFrom}..HEAD <checkout>`.\n\n"
            . "| File | Key | Text |\n|---|---|---|\n" . $landed
            . "\n## Open pull requests\n\n| File | Key | Text |\n|---|---|---|\n" . $open;
    }

    /** @param list<string> $arguments */
    private function runGuard(array $arguments = []): Process
    {
        $process = new Process(['php', self::GUARD, '--root=' . $this->repo, '--base=' . $this->base, ...($arguments === [] ? ['--list=' . $this->repo . '/docs/list.md'] : $arguments)]);
        $process->run();

        return $process;
    }

    /** @param array<string, string> $files */
    private function commit(array $files, string $message): void
    {
        foreach ($files as $path => $content) {
            if (!is_dir(dirname($this->repo . '/' . $path))) {
                mkdir(dirname($this->repo . '/' . $path), 0755, true);
            }
            file_put_contents($this->repo . '/' . $path, $content);
        }
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', $message]);
    }

    private function revision(): string
    {
        $process = new Process(['git', '-C', $this->repo, 'rev-parse', 'HEAD']);
        $process->mustRun();

        return trim($process->getOutput());
    }

    /** @param list<string> $arguments */
    private function git(array $arguments): void
    {
        (new Process(['git', '-C', $this->repo, ...$arguments]))->mustRun();
    }
}
