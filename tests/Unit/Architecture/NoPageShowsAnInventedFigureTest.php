<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * A page of the panels, the Seller Center or the shop prints the figures of the shop and none that somebody typed into the template: the report of
 * wallet bonuses listed $ 687.93 five times for years, and looked like a report.
 *
 * It finds an amount of dollars and the dummy text of a design kit that stand in a template as words of the page. A figure written without a currency
 * is not found.
 */
final class NoPageShowsAnInventedFigureTest extends TestCase
{
    private const PAGES = ['resources/views', 'resources/themes', 'Modules/*/resources/views'];

    /** The samples of the design kit itself, on a page of their own for whoever builds pages. */
    private const DESIGN_KIT = ['layouts/admin/components', 'layouts/admin/component-snippets'];

    /** The drawings of the auction add-on, which is not in this repository: nothing here serves them. */
    private const OF_THE_ABSENT_ADD_ON = ['auction'];

    private const INVENTED = '~\$\s?\d[\d,]*(\.\d+)?|lorem ipsum|john doe|jane doe~i';

    private const NOT_WORDS_OF_THE_PAGE = ['~\{\{--.*?--\}\}~s', '~<!--.*?-->~s', '~@php\s*\(.*$~m', '~@php\b.*?@endphp~s', '~<script\b.*?</script>~s', '~<style\b.*?</style>~s', '~\{!!.*?!!\}~s', '~\{\{.*?\}\}~s'];

    public function test_no_template_holds_an_amount_or_a_dummy_text(): void
    {
        $root = dirname(__DIR__, 3);
        $folders = array_merge(...array_map(static fn (string $folder): array => glob("{$root}/{$folder}", GLOB_ONLYDIR) ?: [], self::PAGES));
        $invented = [];
        foreach (Finder::create()->files()->in($folders)->name('*.blade.php')->notPath([...self::DESIGN_KIT, ...self::OF_THE_ABSENT_ADD_ON]) as $page) {
            $words = strip_tags((string) preg_replace(self::NOT_WORDS_OF_THE_PAGE, ' ', $page->getContents()));
            if (preg_match_all(self::INVENTED, $words, $found)) {
                $invented[substr($page->getPathname(), strlen($root) + 1)] = array_values(array_unique($found[0]));
            }
        }
        ksort($invented);

        $this->assertSame([], $invented);
    }
}
