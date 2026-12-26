<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** Four "learn more" links of the panel opened the blog of the company the platform's first template was bought from. What they explained is said on the page. */
final class NoPageSendsAnOperatorToTheMakerOfTheTemplateTest extends TestCase
{
    /** The installer only runs before there is a shop. */
    private const NOT_READ = ['views/installation/'];

    public function test_no_page_links_to_its_site(): void
    {
        $resources = dirname(__DIR__, 3) . '/resources';
        $found = [];
        foreach (Finder::create()->files()->in(["$resources/views", "$resources/themes"])->name('*.blade.php')->contains('6amtech.com') as $page) {
            $path = substr($page->getPathname(), strlen($resources) + 1);
            if (array_filter(self::NOT_READ, static fn (string $folder): bool => str_starts_with($path, $folder)) === []) {
                $found[] = $path;
            }
        }

        $this->assertSame([], $found);
    }
}
