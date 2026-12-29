<?php

namespace Mpdf {
    use Tests\Feature\Reports\TwoPapersAreWrittenAtTheSameMomentTest;

    /** The library's way to take a file out of its folder. While the test below says so, the paper beside it has taken the file a moment before. */
    function unlink(string $file): bool
    {
        if (TwoPapersAreWrittenAtTheSameMomentTest::$anotherPaperIsQuicker) {
            \unlink($file);
        }

        return \unlink($file);
    }
}

namespace Tests\Feature\Reports {
    use App\Services\Documents\Paper;
    use Illuminate\Support\Facades\File;
    use Mpdf\Config\ConfigVariables;
    use Mpdf\Output\Destination;
    use Tests\TestCase;

    /** The library of the papers cleared its folder after every paper and failed on a file that a second paper, written beside it, had just taken away. */
    final class TwoPapersAreWrittenAtTheSameMomentTest extends TestCase
    {
        public static bool $anotherPaperIsQuicker = false;

        private string $folder;

        protected function setUp(): void
        {
            parent::setUp();

            $this->folder = (new ConfigVariables())->getDefaults()['tempDir'] . '/mpdf';
            File::ensureDirectoryExists($this->folder);
        }

        protected function tearDown(): void
        {
            self::$anotherPaperIsQuicker = false;
            array_map(unlink(...), glob("{$this->folder}/_tempSVG-of-a-test-*") ?: []);

            parent::tearDown();
        }

        public function test_a_paper_does_not_clear_away_what_lies_in_the_folder_while_it_is_written(): void
        {
            $paper = Paper::sheet();
            $left = $this->leftBehind(name: 'two-hours-old', hours: 2);

            $paper->WriteHTML('<p>Invoice 100161</p>');

            $this->assertStringStartsWith('%PDF', $paper->Output('', Destination::STRING_RETURN));
            $this->assertFileExists($left);
        }

        public function test_the_shop_clears_what_is_older_than_an_hour(): void
        {
            [$old, $young] = [$this->leftBehind(name: 'two-hours-old', hours: 2), $this->leftBehind(name: 'of-this-moment', hours: 0)];

            Paper::sheet();

            $this->assertFileDoesNotExist($old);
            $this->assertFileExists($young);
        }

        public function test_a_file_that_the_paper_beside_it_has_taken_does_not_stop_a_paper(): void
        {
            $old = $this->leftBehind(name: 'two-hours-old', hours: 2);
            self::$anotherPaperIsQuicker = true;

            $paper = Paper::sheet();
            $paper->WriteHTML('<p>Invoice 100162</p>');

            $this->assertStringStartsWith('%PDF', $paper->Output('', Destination::STRING_RETURN));
            $this->assertFileDoesNotExist($old);
        }

        private function leftBehind(string $name, int $hours): string
        {
            $file = "{$this->folder}/_tempSVG-of-a-test-{$name}.svg";
            file_put_contents($file, '<svg xmlns="http://www.w3.org/2000/svg"/>');
            touch($file, time() - $hours * 3600);

            return $file;
        }
    }
}
