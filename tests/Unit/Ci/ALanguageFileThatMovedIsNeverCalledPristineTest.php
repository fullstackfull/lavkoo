<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * A tracked language file that has been written to is never answered as pristine.
 *
 * `Tests\Support\LanguageFiles` holds a copy of every tracked `new-messages.php` and puts it back after every test, and 196 test
 * classes depend on it. Reading 3.8MB after each of twenty-two thousand tests is not affordable, so it asks a file's SIZE and
 * MODIFICATION TIME first and reads the bytes only for a file one of those says has moved.
 *
 * That pair cannot prove content, and the cost of believing it was paid: a write that leaves the byte count alone and lands in the
 * same whole second as the mark moves NEITHER number, because `filemtime()` has no finer resolution. The file then counted as
 * pristine while it held something else, the restore skipped it, and the NEXT test to arm the digest guard was failed for a
 * difference it had not made. Measured 2026-12-09 on `tests/Feature/Security`: one failure in 4,853 tests, in
 * `SocialLoginConfirmationTest`, which passes alone and writes no language key at all.
 *
 * Each case asks a CHILD PHP PROCESS, because the class holds its copy in a static property taken once per process: a case running
 * inside this suite would be answered about the real working tree, which it must not write to.
 */
class ALanguageFileThatMovedIsNeverCalledPristineTest extends TestCase
{
    private const FILE = 'resources/lang/en/new-messages.php';

    private const PRISTINE = "<?php\n\nreturn [\n\t'known_key' => 'Known key',\n];\n";

    /** The same number of bytes as {@see self::PRISTINE}, and not the same bytes: one letter moved inside a value. */
    private const SAME_SIZE = "<?php\n\nreturn [\n\t'known_key' => 'Knows key',\n];\n";

    private const WITH_A_NEW_KEY = "<?php\n\nreturn [\n\t'known_key' => 'Known key',\n\t'invented' => 'Invented',\n];\n";

    private string $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tree = sys_get_temp_dir() . '/language-file-pristine-' . bin2hex(random_bytes(6));
        mkdir($this->tree . '/resources/lang/en', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->tree]))->run();

        parent::tearDown();
    }

    public function test_a_write_that_leaves_the_byte_count_alone_is_still_a_write(): void
    {
        $this->assertSame(
            [$this->tree . '/' . self::FILE => []],
            $this->whatMovedAfterWriting(self::SAME_SIZE),
            'a file of the same size, written in the same second as the mark, moved: the two facts the fast path cannot see',
        );
    }

    public function test_a_write_that_adds_a_key_names_the_key_it_added(): void
    {
        $this->assertSame(
            [$this->tree . '/' . self::FILE => ['invented']],
            $this->whatMovedAfterWriting(self::WITH_A_NEW_KEY),
            'a key a test invented is named, so the guard can report it rather than a dirty tree',
        );
    }

    public function test_a_file_nobody_wrote_to_is_answered_without_being_read(): void
    {
        $this->assertSame(
            [],
            $this->whatMovedAfterWriting(null),
            'the common answer is still none, and still reached without reading the bytes',
        );
    }

    public function test_the_restore_puts_back_the_copy_that_was_taken(): void
    {
        $answer = $this->ask(self::SAME_SIZE, restore: true);

        $this->assertSame([], $answer['moved_after_restore'], 'nothing is left moved once the restore has run');
        $this->assertSame(self::PRISTINE, $answer['text_after_restore'], 'and the text on disk is the copy that was taken');
    }

    /** @return array<string, list<string>> */
    private function whatMovedAfterWriting(?string $text): array
    {
        return $this->ask($text, restore: false)['moved'];
    }

    /**
     * @return array{moved: array<string, list<string>>, moved_after_restore: array<string, list<string>>, text_after_restore: string}
     */
    private function ask(?string $text, bool $restore): array
    {
        $file = $this->tree . '/' . self::FILE;
        file_put_contents($file, self::PRISTINE);

        $script = $this->tree . '/ask.php';
        file_put_contents($script, $this->childScript());

        $repository = dirname(__DIR__, 3);

        $process = new Process(
            ['php', '-d', 'opcache.enable_cli=0', $script, $repository, $this->tree, $text ?? '', $restore ? 'restore' : 'leave'],
            $repository,
        );
        $process->mustRun();

        /** @var array{moved: array<string, list<string>>, moved_after_restore: array<string, list<string>>, text_after_restore: string} $answer */
        $answer = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        return $answer;
    }

    /**
     * The child takes the copy, writes IMMEDIATELY -- the same second as the mark, which is the condition being reproduced -- and
     * answers the two questions the restore and the blaming guard each ask.
     */
    private function childScript(): string
    {
        return <<<'PHP'
            <?php

            // The repository is given rather than derived: this script sits in the fixture tree, not in the repository.
            require $argv[1] . '/vendor/autoload.php';

            use Tests\Support\LanguageFiles;

            [$tree, $text, $thenWhat] = [$argv[2], $argv[3], $argv[4]];
            $file = $tree . '/resources/lang/en/new-messages.php';

            LanguageFiles::remember($tree);

            if ($text !== '') {
                file_put_contents($file, $text);
            }

            $moved = LanguageFiles::filesThatMoved();

            if ($thenWhat === 'restore') {
                LanguageFiles::restore();
            }

            echo json_encode([
                'moved' => $moved,
                'moved_after_restore' => LanguageFiles::filesThatMoved(),
                'text_after_restore' => (string) file_get_contents($file),
            ], JSON_THROW_ON_ERROR);
            PHP;
    }
}
