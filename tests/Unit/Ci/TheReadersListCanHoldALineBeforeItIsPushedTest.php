<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * A line can reach the native reader's list in the commit that adds it, before that commit is pushed (M1-13, R5).
 *
 * The circle this closes was paid for twice. `scripts/ci/arabic-review-guard.php` refuses a change that adds an Arabic line
 * `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` does not hold, and the list's third part is generated from the REMOTE's pull request refs --
 * so a line could not be listed until it was pushed, and could not be pushed until it was listed. Two passes wrote a section into the
 * list by hand to get out of it, and the second of those sections put a fourteenth `## PR` heading above the open-pull-requests
 * heading, where `AppArabicStringsAreOnTheReaderListTest` counts the thirteen that are frozen: the workaround turned another guard red.
 *
 * `--head <number>=<revision>` reads one pull request's head from a local revision instead. Both halves of the claim are driven here,
 * on a repository built for the purpose: the line IS listed from a local revision, and what a local revision lists is exactly what the
 * ordinary run reproduces once the push lands -- otherwise the commit would hold a list its own pull request later contradicts.
 *
 * The Arabic is written as code points so that this file's own bytes carry none, as the guard's own test does.
 */
class TheReadersListCanHoldALineBeforeItIsPushedTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/list_arabic_strings.py';

    /** The line the branch adds, which no reader has been given. */
    private const UNPUSHED = "\u{0643}\u{0644}\u{0645}\u{0629} \u{0644}\u{0645} \u{062a}\u{064f}\u{062f}\u{0641}\u{0639}";

    /** A line the baseline already has, which must not be listed whichever way the head is read. */
    private const ALREADY_LIVE = "\u{0645}\u{0631}\u{062d}\u{0628}\u{064b}\u{0627}";

    private string $repo = '';

    protected function setUp(): void
    {
        parent::setUp();

        if ((new Process(['python3', '--version']))->run() !== 0) {
            $this->markTestSkipped('python3 is not available.');
        }

        $this->repo = sys_get_temp_dir() . '/arabic-unpushed-' . bin2hex(random_bytes(4));
        mkdir($this->repo . '/resources/lang/sa', 0755, true);
        $this->git(['init', '-q', '-b', 'main']);
        foreach ([['user.email', 'test@example.test'], ['user.name', 'Test'], ['commit.gpgsign', 'false'], ['core.hooksPath', '/dev/null']] as [$key, $value]) {
            $this->git(['config', $key, $value]);
        }

        $this->write("<?php\nreturn [\n    'already_live' => '" . self::ALREADY_LIVE . "',\n];\n");
        $this->commit('the baseline');
        // The baseline is what `origin/main` points at, as it does in a clone; nothing here reaches a network.
        $this->git(['update-ref', 'refs/remotes/origin/main', 'refs/heads/main']);

        $this->write("<?php\nreturn [\n    'already_live' => '" . self::ALREADY_LIVE . "',\n    'not_pushed_yet' => '" . self::UNPUSHED . "',\n];\n");
        $this->commit('a word the reader has not been given');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->repo]))->run();
        parent::tearDown();
    }

    public function test_a_head_that_has_no_remote_ref_is_listed_from_a_local_revision(): void
    {
        $listed = $this->tool(['--head', '7=main']);

        $this->assertStringContainsString('## PR 7', $listed, 'the pull request the local revision was given is not a section of the list');
        $this->assertStringContainsString('`not_pushed_yet`', $listed, 'the line the branch adds was not listed, so the gate would refuse the push that would list it');
        $this->assertStringContainsString(self::UNPUSHED, $listed, 'the text itself is missing, and a reader given only a key cannot read it');
        $this->assertStringContainsString('1 line in 1 pull request.', $listed);
        $this->assertStringContainsString('read from `main`', $listed, 'the list does not say that this head was read from a local revision');
        $this->assertStringNotContainsString('`already_live`', $listed, 'a line the baseline already has was listed as an addition');
    }

    public function test_without_it_the_line_is_on_no_list_at_all(): void
    {
        // The circle itself: an ordinary run reads `refs/remotes/pull/*`, and an unpushed commit has no such ref.
        $listed = $this->tool();

        $this->assertStringContainsString('0 lines in 0 pull requests.', $listed);
        $this->assertStringNotContainsString('not_pushed_yet', $listed);
    }

    public function test_what_a_local_revision_lists_is_what_the_push_reproduces(): void
    {
        $fromTheRevision = $this->rowsOf($this->tool(['--head', '7=main']));

        // The push lands: the same commit is now reachable as the pull request's remote ref, and the ordinary run reads it.
        $this->git(['update-ref', 'refs/remotes/pull/7', 'refs/heads/main']);
        $fromTheRef = $this->rowsOf($this->tool());

        $this->assertNotEmpty($fromTheRevision);
        $this->assertSame($fromTheRevision, $fromTheRef, 'the rows change when the push lands, so the commit would carry a list its own pull request contradicts');
    }

    /**
     * The table rows of the output, which are what a reader reads; the preamble differs by design, since it says where the head was read.
     *
     * @return list<string>
     */
    private function rowsOf(string $listed): array
    {
        return array_values(array_filter(
            explode("\n", $listed),
            static fn (string $line): bool => str_starts_with($line, '| `resources/lang'),
        ));
    }

    /** @param list<string> $arguments */
    private function tool(array $arguments = []): string
    {
        $process = new Process(['python3', '-I', dirname(__DIR__, 3) . '/' . self::TOOL, $this->repo, '--no-fetch', ...$arguments]);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        return $process->getOutput();
    }

    private function write(string $contents): void
    {
        file_put_contents($this->repo . '/resources/lang/sa/new-messages.php', $contents);
    }

    private function commit(string $message): void
    {
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', $message]);
    }

    /** @param list<string> $arguments */
    private function git(array $arguments): void
    {
        (new Process(['git', '-C', $this->repo, ...$arguments], null, ['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1']))->mustRun();
    }
}
