<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class APageThatGrewTooHeavyIsSaidTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private ?string $shop = null;

    protected function tearDown(): void
    {
        if ($this->shop !== null) {
            (new Process(['rm', '-r', $this->shop]))->mustRun();
        }
        parent::tearDown();
    }

    public function test_no_page_and_no_ready_made_theme_is_heavier_than_it_may_be(): void
    {
        $answer = $this->ask();

        $this->assertSame(0, $answer->getExitCode(), implode("\n", preg_grep('/^(TOO MUCH|page-weights|\d)/', explode("\n", $answer->getOutput() . $answer->getErrorOutput()))));
    }

    /** What a page gets by way of its layout, of a part of a part and of its family of sheets counts like what it names itself. */
    public function test_whatever_makes_a_page_heavier_is_found(): void
    {
        $this->shop = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(6));
        $this->write('resources/themes/default/web-views/home.blade.php', "@extends('layouts.app')\n@include('web-views._part', ['of' => fn () => 1])\n<x-lk.area name=\"home\" script />");
        $this->write('resources/themes/default/layouts/app.blade.php', '<link rel="stylesheet" href="{{ theme_asset(path: \'public/look.css\') }}">');
        $this->write('resources/themes/default/web-views/_part.blade.php', '<x-lk.window /> {{-- <script src="{{ dynamicAsset(path: \'public/gone.js\') }}"></script> --}}');
        $this->write('resources/views/components/lk/window.blade.php', '<script src="{{ dynamicAsset(path: \'public/window.js\') }}" defer></script>');
        $files = ['public/look.css' => 'css', 'public/window.js' => 'js', 'public/assets/lavkoo/css/areas/home.css' => 'css', 'public/assets/lavkoo/js/areas/home.js' => 'js'];
        foreach (array_keys($files) as $file) {
            $this->write($file, str_repeat('a', 1000));
        }
        $this->write('budgets.json', json_encode(['pages' => ['home' => ['view' => 'web-views.home', 'css' => 2000, 'js' => 2000]]]));
        $this->assertSame(0, $this->askShop()->getExitCode(), $this->askShop()->getOutput() . $this->askShop()->getErrorOutput());

        foreach (array_keys($files) as $file) {
            $this->write($file, str_repeat('a', 1001));
            $this->assertSame(1, $this->askShop()->getExitCode(), $file);
            $this->write($file, str_repeat('a', 1000));
        }

        unlink("{$this->shop}/public/window.js");
        $this->assertSame(2, $this->askShop()->getExitCode(), 'a page that names a file which is not there was not weighed');
        $this->assertSame(2, $this->ask('--budgets=/nowhere.json')->getExitCode());
    }

    private function askShop(): Process
    {
        return $this->ask("--root={$this->shop}", "--budgets={$this->shop}/budgets.json");
    }

    private function ask(string ...$options): Process
    {
        $process = new Process([PHP_BINARY, 'scripts/ci/page-weights.php', ...$options], self::ROOT);
        $process->run();

        return $process;
    }

    private function write(string $file, string $text): void
    {
        @mkdir(dirname("{$this->shop}/{$file}"), 0o777, true);
        file_put_contents("{$this->shop}/{$file}", $text);
    }
}
