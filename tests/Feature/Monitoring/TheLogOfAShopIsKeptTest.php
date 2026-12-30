<?php

namespace Tests\Feature\Monitoring;

use App\Logging\KeepTheLogByDay;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use ReflectionClass;
use Tests\TestCase;

/** What the shop wrote into its log is there when somebody looks for it: a visit empties nothing, and a day is put aside, not thrown away. */
class TheLogOfAShopIsKeptTest extends TestCase
{
    private string $directory;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = storage_path();
        $this->directory = sys_get_temp_dir() . '/log-of-a-shop-' . bin2hex(random_bytes(6));
        File::makeDirectory($this->directory . '/logs', recursive: true);
        $this->app->useStoragePath($this->directory);
        config(['logging.channels.single.path' => $this->log()]);
        Log::forgetChannel('single');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->storage);
        File::deleteDirectory($this->directory);
        Log::forgetChannel('single');
        parent::tearDown();
    }

    public function test_a_visit_from_outside_leaves_the_log_as_it_is(): void
    {
        file_put_contents($this->log(), "a courier refused order 100\n");
        File::makeDirectory($this->directory . '/debugbar');
        file_put_contents($this->directory . '/debugbar/a.json', '{}');
        $provider = new AppServiceProvider($this->app);

        foreach ((new ReflectionClass($provider))->getMethods() as $method) {
            if (str_contains($method->getName(), 'DebugBar')) {
                $method->invoke($provider);
            }
        }

        $this->assertSame("a courier refused order 100\n", file_get_contents($this->log()));
        $this->assertFileDoesNotExist($this->directory . '/debugbar/a.json');
    }

    public function test_the_first_line_of_a_new_day_puts_the_day_before_aside(): void
    {
        file_put_contents($this->log(), "yesterday\n");
        touch($this->log(), strtotime('yesterday noon'));

        Log::channel('single')->error('today');

        $this->assertSame("yesterday\n", file_get_contents($this->aside('yesterday')));
        $this->assertStringContainsString('today', file_get_contents($this->log()));
        $this->assertStringNotContainsString('yesterday', file_get_contents($this->log()));
    }

    /** The clock of a server may run as root and the website as somebody else: the file of the new day stays the website's. */
    public function test_the_file_of_a_new_day_belongs_to_the_one_who_had_the_file_of_the_day_before(): void
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            $this->markTestSkipped('Only root can write into the log of somebody else.');
        }

        file_put_contents($this->log(), "yesterday\n");
        chmod($this->log(), 0640);
        foreach ([$this->directory, $this->directory . '/logs', $this->log()] as $path) {
            chown($path, 65534);
            chgrp($path, 65534);
        }
        touch($this->log(), strtotime('yesterday noon'));

        Log::channel('single')->error('today');

        clearstatcache();
        $this->assertSame("yesterday\n", file_get_contents($this->aside('yesterday')));
        $this->assertSame([65534, 65534, 0640], [fileowner($this->log()), filegroup($this->log()), fileperms($this->log()) & 0777]);
        $this->assertStringContainsString('today', file_get_contents($this->log()));
        $this->assertSame([0, 0], [posix_geteuid(), posix_getegid()]);
    }

    public function test_the_file_of_a_new_day_keeps_its_rights_and_is_open_to_the_writing_of_no_stranger(): void
    {
        foreach ([[0660, 0660], [0666, 0664]] as [$had, $has]) {
            file_put_contents($this->log(), "yesterday\n");
            chmod($this->log(), $had);
            touch($this->log(), strtotime('yesterday noon'));

            (new KeepTheLogByDay())->putAside(path: $this->log(), days: 14);

            clearstatcache();
            $this->assertSame($has, fileperms($this->log()) & 0777);
            unlink($this->aside('yesterday'));
        }
    }

    public function test_a_line_of_the_same_day_goes_on_in_the_same_file(): void
    {
        file_put_contents($this->log(), "this morning\n");

        Log::channel('single')->error('this evening');

        $this->assertStringStartsWith("this morning\n", file_get_contents($this->log()));
        $this->assertSame([$this->log()], glob($this->directory . '/logs/*.log'));
    }

    public function test_days_older_than_the_lifetime_are_removed_and_nothing_else(): void
    {
        foreach (['-20 days', '-13 days'] as $day) {
            file_put_contents($this->aside($day), $day);
        }
        file_put_contents($this->directory . '/logs/worker.log', 'of the worker');
        file_put_contents($this->log(), "yesterday\n");
        touch($this->log(), strtotime('yesterday noon'));

        (new KeepTheLogByDay())->putAside(path: $this->log(), days: 14);

        $this->assertFileDoesNotExist($this->aside('-20 days'));
        $this->assertFileExists($this->aside('-13 days'));
        $this->assertFileExists($this->aside('yesterday'));
        $this->assertFileExists($this->directory . '/logs/worker.log');
    }

    public function test_a_day_that_was_put_aside_already_is_not_written_over(): void
    {
        file_put_contents($this->aside('yesterday'), 'put aside before');
        file_put_contents($this->log(), 'came later');
        touch($this->log(), strtotime('yesterday noon'));

        (new KeepTheLogByDay())->putAside(path: $this->log(), days: 14);

        $this->assertSame('put aside before', file_get_contents($this->aside('yesterday')));
        $this->assertSame('came later', file_get_contents($this->log()));
    }

    private function log(): string
    {
        return $this->directory . '/logs/laravel.log';
    }

    private function aside(string $day): string
    {
        return $this->directory . '/logs/laravel-' . date('Y-m-d', strtotime($day)) . '.log';
    }
}
