<?php

namespace Tests\Feature\Reports;

use App\Services\Documents\Paper;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Output\Destination;
use Tests\TestCase;

/** The library of the papers cleared its folder after every paper and failed on a file that a second paper, written beside it, had just taken away. */
final class TwoPapersAreWrittenAtTheSameMomentTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = (new ConfigVariables())->getDefaults()['tempDir'] . '/mpdf';
        File::ensureDirectoryExists($this->folder);
    }

    protected function tearDown(): void
    {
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

    public function test_the_shop_clears_what_is_older_than_an_hour_and_minds_no_file_that_is_gone(): void
    {
        [$old, $young] = [$this->leftBehind(name: 'two-hours-old', hours: 2), $this->leftBehind(name: 'of-this-moment', hours: 0)];
        File::partialMock()->shouldReceive('glob')->once()->andReturn(["{$this->folder}/_tempSVG-taken-by-another-paper.svg", $old, $young]);

        Paper::sheet();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($young);
    }

    private function leftBehind(string $name, int $hours): string
    {
        $file = "{$this->folder}/_tempSVG-of-a-test-{$name}.svg";
        file_put_contents($file, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        touch($file, time() - $hours * 3600);

        return $file;
    }
}
