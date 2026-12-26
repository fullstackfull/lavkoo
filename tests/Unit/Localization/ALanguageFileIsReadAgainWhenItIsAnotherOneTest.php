<?php

namespace Tests\Unit\Localization;

use Tests\TestCase;

/** The words of a language are kept for the process that reads them, and a file somebody wrote to since is read again. */
class ALanguageFileIsReadAgainWhenItIsAnotherOneTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = tempnam(sys_get_temp_dir(), 'words');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
        parent::tearDown();
    }

    public function test_a_file_written_to_is_read_again(): void
    {
        $this->write(word: 'one');
        $this->assertSame(['word' => 'one'], messagesOfLanguageFile(path: $this->path));

        $this->write(word: 'another');
        $this->assertSame(['word' => 'another'], messagesOfLanguageFile(path: $this->path));
    }

    public function test_a_file_replaced_by_one_of_the_same_length_and_the_same_second_is_read_again(): void
    {
        $this->write(word: 'one');
        messagesOfLanguageFile(path: $this->path);

        $written = filemtime($this->path);
        file_put_contents("$this->path.new", "<?php\nreturn ['word' => 'two'];");
        touch("$this->path.new", $written);
        rename("$this->path.new", $this->path);

        $this->assertSame(['word' => 'two'], messagesOfLanguageFile(path: $this->path));
    }

    public function test_a_file_nobody_wrote_to_is_not_read_twice(): void
    {
        file_put_contents($this->path, "<?php\nreturn ['times' => \$GLOBALS['timesTheWordsWereRead'] = (\$GLOBALS['timesTheWordsWereRead'] ?? 0) + 1];");

        $first = messagesOfLanguageFile(path: $this->path);

        $this->assertSame($first, messagesOfLanguageFile(path: $this->path));
    }

    private function write(string $word): void
    {
        file_put_contents($this->path, "<?php\nreturn ['word' => '$word'];");
    }
}
