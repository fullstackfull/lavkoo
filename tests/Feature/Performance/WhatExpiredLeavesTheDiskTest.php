<?php

namespace Tests\Feature\Performance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The file store of Laravel deletes an expired answer only when it is asked for again, so the clock of the shop does it each night. */
class WhatExpiredLeavesTheDiskTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir() . '/cache-of-a-test-' . getmypid();
        config(['cache.stores.file.path' => $this->folder, 'cache.stores.limiter.path' => $this->folder . '/not-there']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_only_what_expired_is_taken_away(): void
    {
        $store = Cache::store('file');
        $store->put('short', 'a', 60);
        $store->put('long', 'b', 7200);
        $store->forever('always', 'c');
        foreach (File::allFiles($this->folder) as $file) {
            if (str_ends_with($file->getContents(), 's:1:"a";')) {
                file_put_contents($file->getPathname(), (time() - 5) . 's:1:"a";');
            }
        }

        $this->artisan('cache:forget-expired')->expectsOutput('Forgotten: 1.')->assertSuccessful();

        $this->assertCount(2, File::allFiles($this->folder));
        $this->assertSame(['b', 'c'], [$store->get('long'), $store->get('always')]);
    }
}
