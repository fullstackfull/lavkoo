<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\PlatformWriteScanner;
use Tests\TestCase;

/**
 * A1-09: no code derives a storefront, a market or a country from `seller_id` or `shop_id`.
 *
 * `docs/gcc/DECISIONS.md` bans it in words and the ban had no check, which is the one kind of rule that rots silently: the two columns
 * are the obvious hook for a country on a platform that has only ever sold in one, every table already has them, and on a single-market
 * installation the wrong answer and the right one are the same value. The day a second market opens, a Kuwaiti seller's Saudi row --
 * or a Saudi seller's Kuwaiti one -- becomes a figure in the wrong country's books, and nothing in the figures looks wrong.
 *
 * The scan asks the question in the four shapes the mistake actually takes: a market-ish key written from one of the two columns, a
 * market-ish variable assigned from one, a market column filtered by one, and a market property set from one. It reads code and not
 * comments, so the ban may be DISCUSSED in a docblock -- which it is, in several places -- without failing.
 *
 * What it cannot see is stated rather than implied: a value laundered through a variable with an unrelated name, a helper called with
 * a seller id whose own body does the deriving, or a join written in raw SQL. A lint is not a proof of absence. It is a tripwire on
 * the spellings a person reaching for the easy hook would reach with, and the alternative -- the ban existing only in a document --
 * is what this replaces.
 *
 * MEASURED on 2026-11-30: 3,144 files of `app/`, `Modules/` and `routes/` scanned, ZERO offenders -- so the ban holds today, and
 * without the self-test beside it a clean result would be indistinguishable from a broken pattern. The self-test earned its place at
 * once: it caught that the filter pattern matched only `->where(` and not `Model::where(`, which is how half the application spells
 * it. TEETH on the real tree: one line deriving a market from `seller_id`, added to a storefront service and taken away again, turns
 * the scan red.
 */
class NoCountryFromSellerOrShopTest extends TestCase
{
    /** The words that mean "which market", as this repository spells them in columns, keys and variables. */
    private const A_MARKET = 'storefront_country|storefront_code|storefront|market|country_code|country';

    /** The two columns the decision forbids as a market key. They keep their own meanings: who sells, and from which shop. */
    private const AN_OWNER = 'seller_id|shop_id';

    private const DIRECTORIES = ['app', 'Modules', 'routes'];

    /** @return array<string, string> why a line would be refused, by the pattern that finds it */
    private function patterns(): array
    {
        return [
            'a market key is written from a seller or a shop' => '/[\'"](?:' . self::A_MARKET . ')[\'"]\s*=>\s*[^,;\]]{0,120}?\b(?:' . self::AN_OWNER . ')\b/i',
            'a market value is assigned from a seller or a shop' => '/\$[A-Za-z_]*(?:storefront|market|country)[A-Za-z_]*\s*=\s*[^;]{0,120}?\b(?:' . self::AN_OWNER . ')\b/i',
            'a market column is filtered by a seller or a shop' => '/(?:->|::)where[A-Za-z]*\(\s*[\'"](?:' . self::A_MARKET . ')[\'"]\s*,[^;]{0,120}?\b(?:' . self::AN_OWNER . ')\b/i',
            'a market property is set from a seller or a shop' => '/->(?:storefront_country|storefront_code|market|country_code|country)\s*=(?!=)[^;]{0,120}?\b(?:' . self::AN_OWNER . ')\b/i',
        ];
    }

    public function test_no_file_of_the_application_derives_a_market_from_a_seller_or_a_shop(): void
    {
        $offenders = [];

        foreach ($this->sources() as $relative => $source) {
            $reasons = $this->reasonsToRefuse($source);

            if ($reasons !== []) {
                $offenders[$relative] = $reasons;
            }
        }

        $this->assertSame([], $offenders, 'These files read who SELLS a thing as WHERE it is sold. The two are separate concepts (DECISIONS.md): a market is products.storefront_country and the services that read it, never seller_id or shop_id.');
    }

    /**
     * The scan is proved discriminating, in both directions, because a scan that matches nothing passes exactly as quietly as a
     * repository that is clean -- and this one does match nothing today, so without this test there would be no way to tell the two
     * apart.
     */
    public function test_the_scan_catches_each_shape_of_the_mistake_and_leaves_the_innocent_alone(): void
    {
        $caught = [
            'a market key is written from a seller or a shop' => "<?php\nOrder::create(['storefront_country' => \$product->seller_id]);\n",
            'a market value is assigned from a seller or a shop' => "<?php\n\$storefrontOfTheOrder = \$order->shop_id;\n",
            'a market column is filtered by a seller or a shop' => "<?php\nProduct::where('storefront_country', \$shop->seller_id)->get();\n",
            'a market property is set from a seller or a shop' => "<?php\n\$order->storefront_country = \$cart->seller_id;\n",
        ];

        foreach ($caught as $why => $source) {
            $this->assertSame([$why], $this->reasonsToRefuse($source), "the scan does not catch: {$why}");
        }

        foreach ([
            'the two columns used for what they mean' => "<?php\n\$order->seller_id = \$cart->seller_id;\nProduct::where('shop_id', \$shop->id)->get();\n",
            'a market read from the one place that holds it' => "<?php\n\$market = \$product->storefront_country;\nProduct::where('storefront_country', \$market)->get();\n",
            'both concepts in one statement, each from its own source' => "<?php\nOrder::create(['seller_id' => \$cart->seller_id, 'storefront_country' => \$market]);\n",
            'the ban discussed in a comment' => "<?php\n// The market is never \$product->seller_id: \$storefront = \$row->shop_id would be the bug.\n/** 'storefront_country' => \$seller_id is forbidden. */\n",
        ] as $why => $source) {
            $this->assertSame([], $this->reasonsToRefuse($source), "the scan wrongly refuses: {$why}");
        }
    }

    public function test_the_scan_is_reading_the_application_it_claims_to(): void
    {
        $sources = $this->sources();

        $this->assertGreaterThan(2000, count($sources), 'the file list is too short to be this application\'s');
        $this->assertArrayHasKey('app/Services/Storefront/StorefrontMarketRows.php', $sources, 'the written rule for an unmarked row is under the scan');
        $this->assertArrayHasKey('app/Utils/OrderManager.php', $sources, 'the order writer is under the scan');
        $this->assertArrayHasKey('routes/web/routes.php', $sources, 'the routes are under the scan');

        $namesBothConcepts = array_filter(
            $sources,
            static fn (string $source): bool => str_contains($source, 'seller_id') && str_contains($source, 'storefront_country'),
        );
        $this->assertNotEmpty($namesBothConcepts, 'no file names both concepts, so a clean result would prove nothing: the scan would be watching a tree where the mistake is not even possible');
    }

    /**
     * Why a file's source is refused, in words; nothing when it is clean.
     *
     * @return list<string>
     */
    private function reasonsToRefuse(string $source): array
    {
        $code = PlatformWriteScanner::codeOf($source);
        $reasons = [];

        foreach ($this->patterns() as $why => $pattern) {
            if (preg_match($pattern, $code) === 1) {
                $reasons[] = $why;
            }
        }

        return $reasons;
    }

    /** @return array<string, string> every PHP file of the application, by path relative to the root */
    private function sources(): array
    {
        $sources = [];

        foreach (self::DIRECTORIES as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $sources[str_replace(base_path() . '/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $sources;
    }
}
