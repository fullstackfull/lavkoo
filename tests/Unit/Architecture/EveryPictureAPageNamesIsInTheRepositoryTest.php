<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The buttons of the two app stores in the footer of a composed shop, the picture of the welcome mail and fourteen more were asked for under
 * names no file has, and a page with a broken picture answers 200 like any other. So every file a page names in full is looked for here.
 */
class EveryPictureAPageNamesIsInTheRepositoryTest extends TestCase
{
    private const NAMES_A_FILE = '/(?:dynamicAsset|theme_asset|[^\w]asset)\(\s*(?:path:\s*)?[\'"]([^\'"$?]+\.\w+)(?:\?[^\'"]*)?[\'"]\s*\)/';

    /** The arrow of the seller's advertisement, which only the demonstration mode draws, and a script of a page that nothing opens. */
    private const NOT_ASKED_FOR = ['public/assets/arrowww.png', 'public/assets/back-end/js/admin/product-add-colors-img.js'];

    public function test_every_file_a_page_names_is_there(): void
    {
        $root = dirname(__DIR__, 3);
        $named = $missing = [];
        foreach (['resources/views', 'resources/themes', 'Modules'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", RecursiveDirectoryIterator::SKIP_DOTS)) as $page) {
                if (!str_ends_with($page->getFilename(), '.blade.php')) {
                    continue;
                }
                preg_match_all(self::NAMES_A_FILE, (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($page->getPathname())), $found);
                foreach ($found[1] as $file) {
                    $named[$file] = true;
                    is_file("$root/$file") || in_array($file, self::NOT_ASKED_FOR, true) || $missing[$file][] = substr($page->getPathname(), strlen($root) + 1);
                }
            }
        }

        $this->assertGreaterThan(500, count($named));
        $this->assertSame([], $missing);
    }
}
