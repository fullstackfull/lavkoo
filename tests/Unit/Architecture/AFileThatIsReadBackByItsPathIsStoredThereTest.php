<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The panel's storage choice moves `filesystems.default` to `public` or `s3` on every request, so a file stored without naming its disk lands
 * somewhere other than the `storage/app/...` path its reader opens. An uploaded sitemap, an add-on and an update were each lost that way.
 */
class AFileThatIsReadBackByItsPathIsStoredThereTest extends TestCase
{
    public function test_every_stored_upload_names_the_disk_it_goes_to(): void
    {
        $root = dirname(__DIR__, 3);
        $withoutADisk = [];
        $found = 0;
        foreach ((new Finder())->files()->name('*.php')->in([$root . '/app', $root . '/Modules'])->contains('storeAs(') as $file) {
            preg_match_all('/->storeAs\(([^;]*)\);/', $file->getContents(), $calls);
            foreach ($calls[1] as $arguments) {
                $found++;
                if (substr_count($arguments, ',') < 2) {
                    $withoutADisk[] = $file->getRelativePathname() . ': ' . $arguments;
                }
            }
        }

        $this->assertGreaterThanOrEqual(3, $found);
        $this->assertSame([], $withoutADisk);
    }
}
