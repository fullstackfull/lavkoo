<?php

namespace Tests\Unit\Architecture;

use App\Traits\UpdateClass;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use Tests\TestCase;

/**
 * "Update the database" in the settings of the environment runs the steps of every old version again. The one of 14.1 empties the folder the
 * default theme once stood in, and the page a customer reaches from the unsubscribe link of a message stands in that folder today.
 */
class ADatabaseUpdateKeepsThePagesOfThePlatformTest extends TestCase
{
    public function test_the_pages_of_today_stay_and_the_theme_of_before_goes(): void
    {
        $views = sys_get_temp_dir() . '/views-' . uniqid();
        File::copyDirectory(resource_path('views/web-views'), "$views/web-views");
        $today = $this->pagesIn($views);
        foreach (['web-views/home.blade.php', 'web-views/products/view.blade.php', 'customer-view/auth/login.blade.php', 'layouts/front-end/app.blade.php', 'home.blade.php', 'welcome.blade.php'] as $old) {
            File::ensureDirectoryExists(dirname("$views/$old"));
            File::put("$views/$old", 'the theme of before 14.1');
        }

        $update = new class {
            use UpdateClass;
        };
        (new ReflectionMethod($update, 'removeTheThemeOfBefore141'))->invoke($update, $views);

        $this->assertNotSame([], $today);
        $this->assertSame($today, $this->pagesIn($views));
        File::deleteDirectory($views);
    }

    /** @return list<string> */
    private function pagesIn(string $folder): array
    {
        return array_map(static fn ($file): string => $file->getRelativePathname(), File::allFiles($folder));
    }
}
