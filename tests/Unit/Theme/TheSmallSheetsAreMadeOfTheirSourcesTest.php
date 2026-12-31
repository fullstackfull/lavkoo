<?php

namespace Tests\Unit\Theme;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/** The shop is served small copies of its older sheets and scripts. A change to a source that was not built would never reach a page. */
class TheSmallSheetsAreMadeOfTheirSourcesTest extends TestCase
{
    private const HOW = 'run `bash scripts/build-front.sh` and commit what it writes';

    private const SOURCES = [
        'css/first-base.min.css' => ['public/assets/front-end/css/theme.css', 'public/assets/front-end/css/master.css', 'resources/assets/front/first.json'],
        'css/rest-base.min.css' => ['public/assets/front-end/css/theme.css', 'public/assets/front-end/css/master.css'],
        'css/first-look.min.css' => ['public/assets/front-end/css/home.css', 'public/assets/front-end/css/responsive1.css', 'public/assets/front-end/css/style.css', 'resources/assets/front/first.json'],
        'css/rest-look.min.css' => ['public/assets/front-end/css/home.css', 'public/assets/front-end/css/responsive1.css', 'public/assets/front-end/css/style.css'],
        'css/first-custom.min.css' => ['public/assets/front-end/css/custom.css', 'resources/assets/front/first.json'],
        'css/rest-custom.min.css' => ['public/assets/front-end/css/custom.css'],
        'js/custom.min.js' => ['public/assets/front-end/js/custom.js'],
        'js/theme.min.js' => ['public/assets/front-end/js/theme.js'],
        'js/sweet_alert.min.js' => ['public/assets/front-end/js/sweet_alert.js'],
        'js/account-order-details.min.js' => ['public/assets/front-end/js/account-order-details.js'],
        'js/toastr.min.js' => ['public/assets/back-end/js/toastr.js'],
        'plugin/swiper/swiper-bundle.min.js' => ['resources/assets/front-end/plugin/swiper/swiper-bundle.min.js'],
    ];

    public static function copies(): iterable
    {
        foreach (self::SOURCES as $copy => $sources) {
            yield $copy => [$copy, $sources];
        }
    }

    #[DataProvider('copies')]
    public function test_a_small_copy_was_made_of_what_its_sources_hold_now(string $copy, array $sources): void
    {
        $said = implode(', ', array_map(static fn (string $source): string => basename($source) . ' ' . substr(sha1_file(base_path($source)), 0, 12), $sources));

        $this->assertStringStartsWith("/* {$said} */\n", (string) file_get_contents(public_path("assets/front-end/{$copy}")), self::HOW);
    }

    public function test_a_page_waits_for_little_of_the_older_sheets(): void
    {
        $waited = array_sum(array_map(static fn (string $group): int => filesize(public_path("assets/front-end/css/first-{$group}.min.css")), ['base', 'look', 'custom']));

        $this->assertLessThan(60 * 1024, $waited);
    }

    public function test_no_page_of_the_shop_asks_for_the_large_ones(): void
    {
        $asks = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('themes/default'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('~front-end/css/(?:theme|style|home|responsive1|custom|master)\.css|front-end/js/(?:sweet_alert|custom|theme)\.js~', (string) file_get_contents($file->getPathname())) === 1 && !str_contains($file->getPathname(), '/auction/')) {
                $asks[] = $file->getPathname();
            }
        }

        $this->assertSame([], $asks);
    }
}
