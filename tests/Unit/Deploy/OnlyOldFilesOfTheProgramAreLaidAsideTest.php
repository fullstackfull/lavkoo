<?php

namespace Tests\Unit\Deploy;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** The two commands of docs/operations/release-steps.md that lay old files aside, run as they stand there: what belongs to the shop alone stays where it is. */
class OnlyOldFilesOfTheProgramAreLaidAsideTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const LIST = self::ROOT . '/docs/operations/old-files.sha256';

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir() . '/old-files-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->work);
        parent::tearDown();
    }

    public function test_the_list_names_files_the_program_no_longer_has_and_nothing_a_shop_owns(): void
    {
        $paths = array_map(static fn (string $line): string => substr($line, 66), file(self::LIST, FILE_IGNORE_NEW_LINES));

        $this->assertGreaterThan(100, count($paths));
        $this->assertSame([], array_filter($paths, static fn (string $path): bool => file_exists(self::ROOT . '/' . $path)));
        $this->assertSame([], preg_grep('~^(storage|public/storage|resources/lang|Modules|public/Modules|vendor)/|/(lang|uploads?)/|(^|/)\.|AuthKey|oauth-|\.(p8|p12|pem|pfx|key|crt)$~', $paths));
    }

    public function test_only_an_unchanged_old_file_goes_and_what_the_shop_alone_has_stays(): void
    {
        $goes = 'resources/views/old page.blade.php';
        $stays = [
            'app/ChangedHere.php' => 'the shop wrote into it',
            'app/StillInTheNewOne.php' => 'old',
            'resources/lang/iq/messages.php' => 'old',
            'public/json/admin/lang/iq.json' => 'old',
            'storage/app/public/banner/one.webp' => 'old',
            'public/storage/one.webp' => 'old',
            'public/uploads/one.webp' => 'old',
            'Modules/OfTheShop/a.php' => 'old',
            '.env' => 'old',
            'public/.well-known/assetlinks.json' => 'old',
            'public/Apple-AuthKey (copy).txt' => 'old',
            'app/a.p8' => 'old',
            'app/ItsOwn.php' => 'on no list',
        ];
        foreach ([$goes => 'old'] + $stays as $path => $content) {
            $this->write('shop/' . $path, $content);
        }
        $this->write('side/new/app/StillInTheNewOne.php', 'new');
        // Even a list that names them all, as a hand could write it, takes nothing of the shop.
        $listed = array_diff([$goes, ...array_keys($stays), 'app/not here.php'], ['app/ItsOwn.php']);
        $this->write('side/new/docs/operations/old-files.sha256', implode('', array_map(static fn (string $path): string => hash('sha256', 'old') . "  {$path}\n", $listed)));

        foreach ($this->commands() as $command) {
            $this->assertSame(0, ($run = new Process(['bash', '-c', $command], $this->work . '/shop', ['SIDE' => $this->work . '/side']))->run(), $run->getErrorOutput());
        }

        $this->assertStringNotContainsString('ItsOwn', $list = file_get_contents($this->work . '/side/lay-aside.txt'));
        $this->assertStringNotContainsString('ChangedHere', $list);
        $this->assertFileExists($this->work . '/side/gone/' . $goes);
        $this->assertFileDoesNotExist($this->work . '/shop/' . $goes);
        foreach ($stays as $path => $content) {
            $this->assertStringEqualsFile($this->work . '/shop/' . $path, $content);
        }
    }

    /** @return list<string> */
    private function commands(): array
    {
        preg_match_all('/^```bash\n(.*?)^```$/ms', file_get_contents(self::ROOT . '/docs/operations/release-steps.md'), $blocks);
        $commands = array_values(array_filter($blocks[1], static fn (string $block): bool => str_contains($block, 'lay-aside.txt')));
        $this->assertCount(2, $commands);

        return str_replace('less "$SIDE', 'cat "$SIDE', $commands);
    }

    private function write(string $path, string $content): void
    {
        (new Filesystem())->ensureDirectoryExists(dirname($this->work . '/' . $path));
        file_put_contents($this->work . '/' . $path, $content);
    }
}
