<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * THE SHARE IMAGE AND THE DEAL ID, READ OUT OF SETTINGS THAT ANSWER NULL WHEN THEIR ROW IS NOT THERE.
 *
 * The favicon that `TheFaviconLineOfEveryShellReadsASettingThatMayHaveNoRowTest` closed was one setting of a family.
 * `AppServiceProvider::boot()` builds the `$web_config` every view is handed out of `getWebConfig()` calls, most of them with no default,
 * and `getWebConfig()` ends `$config = isset($data) ? shapeWebConfigValue($name, $data) : null`. A `business_settings` table without the
 * row -- a fresh or partly configured install -- therefore gives every view a null, and `['path']` on null raises E_WARNING, which this
 * application's error handler turns into an ErrorException. The `View::composer('*')` that follows hands the array back untouched unless
 * `StorefrontBrand` or `StorefrontPageMeta` has something to say, which is never while storefronts are off, so the null arrives as is.
 *
 * `'web_logo' => getWebConfig(name: 'company_web_logo')` is the one with the most reads: TWENTY, every one of them unguarded, and seventeen
 * of those are lines 6 and 10 of nine pages a shopper actually visits -- the product page, the category and brand lists, the flash-deals
 * list, the cart, both order-tracking pages, the digital download page and the seller list. They are the `og:image` and `twitter:card` of
 * each page's `@push('css_or_js')` block, with no condition around them at all, so on an install whose logo row is absent every one of those
 * nine pages is a 500 rather than a page with no share image.
 *
 * `'flash_deals'` is the second: seventeen reads of `['id']`, of which FIFTEEN are already guarded -- nine by `?? 0`, four by the parent read
 * bare in the same expression, two by an enclosing `@if ($web_config['flash_deals'] && count(...) > 0)` in the two footers. The two that are
 * not are both on the flash-deals page itself, which takes its own `$deal` from the controller's query while this key comes from the cache
 * boot filled, so the page can be serving a deal the key does not know about. The guard here is `?? 0`, which is the form its own fifteen
 * twins use, and not `?? ''`.
 *
 * WHAT THE CENSUS SEES, which is the reason this class covers two settings and not every key of the array: a read counts as guarded when
 * `??` follows it, when `empty(`/`isset(` opens immediately before it, when the same read sits inside `isset(...)`/`empty(...)` earlier in
 * the same expression or on the line above (the `isset($x['a']['b']) && $x['a']['b']` form, whose second read is only ever reached through
 * the `&&`), when the parent is read bare earlier on the line (the `$x['a'] ? $x['a']['b'] : null` form), or when a Blade condition still
 * open at that line names the parent. Four of those five forms were added only after each in turn turned up in this tree and was mistaken
 * for a defect -- the first count of this family was 51 reads, and 29 of those were sound code. What the census still does NOT see is a
 * guard that lives in the file that INCLUDES the one being read: `_flash-deal.blade.php` is guarded that way, from `home.blade.php`, and it
 * is only absent from this class's lists because all of its own reads happen to carry the parent on their line as well. A census over every
 * key of `$web_config` needs the include graph first, and claiming one without it would report sound files.
 */
final class TheHeadOfEveryStorefrontPageIndexesSettingsThatMayHaveNoRowTest extends TestCase
{
    /** The share image, as every one of the twenty reads spells it. */
    private const SHARE_IMAGE = "\$web_config['web_logo']['path']";

    /** The deal id, as all seventeen of its reads spell it. */
    private const DEAL_ID = "\$web_config['flash_deals']['id']";

    /** Every file that reads the share image, and how many times. Relative to `resources/`. */
    private const PAGES = [
        'themes/default/web-views/products/view.blade.php' => 2,
        'themes/default/web-views/products/categories.blade.php' => 2,
        'themes/default/web-views/products/brands.blade.php' => 2,
        'themes/default/web-views/products/flash-deals.blade.php' => 2,
        'themes/default/web-views/cart/cart-list.blade.php' => 2,
        'themes/default/web-views/order/tracking.blade.php' => 2,
        'themes/default/web-views/order/tracking-page.blade.php' => 2,
        'themes/default/web-views/order/digital-product-download.blade.php' => 1,
        'themes/default/web-views/seller-view/sellers.blade.php' => 2,
        'themes/default/web-views/partials/_robotsMetaContentData.blade.php' => 3,
    ];

    /** The one page whose deal-id reads are not guarded by anything else. */
    private const DEAL_PAGE = 'themes/default/web-views/products/flash-deals.blade.php';

    /** @return array<string, array{0: string}> */
    public static function everyPageThatReadsTheShareImage(): array
    {
        $cases = [];

        foreach (array_keys(self::PAGES) as $page) {
            $cases[$page] = [$page];
        }

        return $cases;
    }

    /**
     * Every read of one setting under `resources/`, each with the guards that cover it.
     *
     * @return list<array{file: string, line: int, source: string, guards: list<string>}>
     */
    private function everyReadOf(string $read, string $key): array
    {
        $found = [];
        $root = resource_path();
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.blade.php')) {
                continue;
            }

            $lines = file((string) $file) ?: [];
            $open = [];

            foreach ($lines as $index => $source) {
                foreach ($this->offsetsOf($read, $source) as $offset) {
                    $found[] = [
                        'file' => ltrim(str_replace($root, '', (string) $file), '/'),
                        'line' => $index + 1,
                        'source' => $source,
                        'guards' => $this->guardsOver(
                            read: $read,
                            key: $key,
                            before: substr($source, 0, $offset),
                            after: substr($source, $offset + strlen($read)),
                            above: $lines[$index - 1] ?? '',
                            open: $open,
                        ),
                    ];
                }

                $this->trackConditions($source, $open);
            }
        }

        return $found;
    }

    /** @return list<int> */
    private function offsetsOf(string $needle, string $haystack): array
    {
        $offsets = [];
        $from = 0;

        while (($at = strpos($haystack, $needle, $from)) !== false) {
            $offsets[] = $at;
            $from = $at + strlen($needle);
        }

        return $offsets;
    }

    /**
     * @param list<string> $open the Blade conditions still open at this line
     * @return list<string> the guards that cover this read, empty when it is bare
     */
    private function guardsOver(string $read, string $key, string $before, string $after, string $above, array $open): array
    {
        $quoted = preg_quote($read, '/');
        $guards = [];

        if (str_starts_with(ltrim($after), '??')) {
            $guards[] = 'coalesced';
        }

        if (preg_match('/\b(isset|empty)\($/', rtrim($before))) {
            $guards[] = 'wrapped';
        }

        if (preg_match('/\b(isset|empty)\(\s*' . $quoted . '\s*\)/', $before)) {
            $guards[] = 'tested earlier in the expression';
        }

        if (preg_match('/\b(isset|empty)\(\s*' . $quoted . '\s*\)/', $above)) {
            $guards[] = 'tested on the line above';
        }

        if (preg_match("/\\\$web_config\\['" . preg_quote($key, '/') . "'\\](?!\s*\[)/", $before)) {
            $guards[] = 'parent read bare on the line';
        }

        foreach ($open as $condition) {
            if (str_contains($condition, "'" . $key . "'")) {
                $guards[] = 'an open condition names the key';
                break;
            }
        }

        return $guards;
    }

    /** @param list<string> $open mutated in place: the conditions still open after this line */
    private function trackConditions(string $source, array &$open): void
    {
        if (preg_match_all('/@(if|elseif|unless|isset|empty|foreach|forelse)\s*\(/', $source, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $index => [$directive, $offset]) {
                // `@elseif` closes the branch before it and opens another, so it replaces the top rather than stacking on it.
                if ($matches[1][$index][0] === 'elseif' && $open !== []) {
                    array_pop($open);
                }

                $open[] = $this->balancedConditionAt($source, $offset + strlen($directive));
            }
        }

        $closed = preg_match_all('/@end(if|unless|isset|empty|foreach|forelse)\b/', $source);
        $open = array_slice($open, 0, max(0, count($open) - $closed));
    }

    private function balancedConditionAt(string $source, int $from): string
    {
        $depth = 1;
        $at = $from;

        while ($at < strlen($source) && $depth > 0) {
            $depth += match ($source[$at]) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            $at++;
        }

        return substr($source, $from, $at - $from - 1);
    }

    /** The lines of one file that read the share image. */
    private function shareImageLinesOf(string $page): array
    {
        $path = resource_path($page);

        $this->assertFileExists($path, $page . ' is one of the files this class renders, and it is no longer in the tree');

        $lines = array_values(array_filter(file($path) ?: [], static fn(string $line): bool => str_contains($line, self::SHARE_IMAGE)));

        $this->assertCount(
            self::PAGES[$page],
            $lines,
            $page . ' no longer reads the share image ' . self::PAGES[$page] . ' time(s): re-count this class\'s list before trusting it',
        );

        return $lines;
    }

    // ---- the censuses ------------------------------------------------------------------------------------------------------------

    public function test_every_read_of_the_share_image_guards_the_setting_that_may_have_no_row(): void
    {
        $bare = [];

        foreach ($this->everyReadOf(read: self::SHARE_IMAGE, key: 'web_logo') as $read) {
            if ($read['guards'] === []) {
                $bare[] = $read['file'] . ':' . $read['line'];
            }
        }

        $this->assertSame(
            [],
            $bare,
            "these reads index \$web_config['web_logo'] with nothing guarding it, and getWebConfig() answers null for a setting whose row "
            . 'is absent, so each is a 500 and not a page with no share image: ' . implode(', ', $bare),
        );
    }

    public function test_every_read_of_the_deal_id_guards_the_setting_that_may_have_no_row(): void
    {
        $bare = [];

        foreach ($this->everyReadOf(read: self::DEAL_ID, key: 'flash_deals') as $read) {
            if ($read['guards'] === []) {
                $bare[] = $read['file'] . ':' . $read['line'];
            }
        }

        $this->assertSame(
            [],
            $bare,
            "these reads index \$web_config['flash_deals'] with nothing guarding it, and the key is null whenever no deal is running: "
            . implode(', ', $bare),
        );
    }

    public function test_the_census_reads_every_file_this_class_renders(): void
    {
        $counted = [];

        foreach ($this->everyReadOf(read: self::SHARE_IMAGE, key: 'web_logo') as $read) {
            $counted[$read['file']] = ($counted[$read['file']] ?? 0) + 1;
        }

        foreach (self::PAGES as $page => $reads) {
            $this->assertSame(
                $reads,
                $counted[$page] ?? 0,
                $page . ' reads the share image a different number of times than this class says, so one of the two is stale',
            );
        }

        $this->assertSame(
            array_sum(self::PAGES),
            array_sum($counted),
            'the tree reads the share image somewhere this class does not list: ' . implode(', ', array_keys($counted)),
        );
    }

    // ---- the lines themselves, rendered -------------------------------------------------------------------------------------------

    #[DataProvider('everyPageThatReadsTheShareImage')]
    public function test_each_real_share_image_line_renders_rather_than_raising_when_the_setting_has_no_row(string $page): void
    {
        foreach ($this->shareImageLinesOf($page) as $line) {
            $rendered = Blade::render($line, ['web_config' => ['web_logo' => null]]);

            $this->assertStringNotContainsString(
                'web_logo',
                $rendered,
                $page . ' rendered its own source rather than the value, so this case proved nothing',
            );
            $this->assertStringContainsString(
                'content=""',
                $rendered,
                $page . ' wrote something other than an empty share image for an install that has no logo: ' . trim($rendered),
            );
        }
    }

    #[DataProvider('everyPageThatReadsTheShareImage')]
    public function test_the_share_image_still_reaches_a_page_when_its_row_is_there(string $page): void
    {
        $path = 'https://example.test/storage/company/web-logo.png';

        foreach ($this->shareImageLinesOf($page) as $line) {
            $rendered = Blade::render($line, ['web_config' => ['web_logo' => ['path' => $path]]]);

            $this->assertStringContainsString(
                $path,
                $rendered,
                $page . ' no longer writes the share image of an install that has one, so the guard swallowed the feature',
            );
        }
    }

    public function test_the_deal_pages_own_lines_render_rather_than_raising_when_no_deal_is_running(): void
    {
        foreach ($this->dealPagesLines() as $line) {
            $rendered = Blade::render($line, ['web_config' => ['flash_deals' => null]]);

            // Not `flash_deals`: the input's own name attribute is `flash_deals_id`, so the source marker has to be the variable.
            $this->assertStringNotContainsString(
                '$web_config',
                $rendered,
                'the deal page rendered its own source rather than the value, so this case proved nothing: ' . trim($rendered),
            );
            $this->assertStringContainsString(
                '"0"',
                $rendered,
                'the deal page wrote something other than the 0 its fifteen guarded twins write: ' . trim($rendered),
            );
        }
    }

    public function test_the_deal_id_still_reaches_the_page_when_a_deal_is_running(): void
    {
        foreach ($this->dealPagesLines() as $line) {
            $rendered = Blade::render($line, ['web_config' => ['flash_deals' => ['id' => 4321]]]);

            $this->assertStringContainsString(
                '4321',
                $rendered,
                'the deal page no longer writes the id of a deal that is running, so the guard swallowed the feature',
            );
        }
    }

    /** The deal page's two lines that read the id, taken out of the real file. */
    private function dealPagesLines(): array
    {
        $path = resource_path(self::DEAL_PAGE);

        $this->assertFileExists($path, self::DEAL_PAGE . ' is what these cases render, and it is no longer in the tree');

        $lines = array_values(array_filter(file($path) ?: [], static fn(string $line): bool => str_contains($line, self::DEAL_ID)));

        $this->assertCount(2, $lines, self::DEAL_PAGE . ' no longer reads the deal id exactly twice: re-read it before trusting this class');

        return $lines;
    }
}
