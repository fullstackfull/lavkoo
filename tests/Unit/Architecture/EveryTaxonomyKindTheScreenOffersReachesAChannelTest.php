<?php

namespace Tests\Unit\Architecture;

use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

/**
 * A kind of taxonomy mapping an operator can record must reach a channel (H2-08, H2-09, H2-10).
 *
 * `ChannelTaxonomyMap` answers three questions -- what our category, our brand and our category's product type are called on a channel --
 * and the admin screen offers one option per kind, driven off `KINDS`. An operator records a row, the screen says it was saved, and from
 * then on the row is either read when a draft is built or it is read by nothing at all. The second is indistinguishable from the first on
 * the screen, which is what makes it worth a test rather than a reading: the one way to see it is to ask who calls the reader.
 *
 * The rule is derived and not listed: a kind's reader is `<kind>For` in camel case, which is how the three are already named, and a reader
 * is live when some file of `app/` outside the map itself calls it.
 *
 * Two things this deliberately does not do. It does not assert WHICH file calls a reader -- that is `ListingDraftService`'s business, and
 * pinning it here would redden on a refactor that moved the call and changed nothing. And it does not assert that a kind is SENT: a draft
 * can hold a field the publisher withholds, which is a different question with its own tests.
 */
class EveryTaxonomyKindTheScreenOffersReachesAChannelTest extends TestCase
{
    private const MAP = 'app/Services/SalesChannels/Listings/ChannelTaxonomyMap.php';

    /** Where a reader may be called from. The map's own file is excluded: a reader that only calls itself reaches nothing. */
    private const APPLICATION = ['app', 'Modules'];

    public function test_every_kind_the_screen_offers_has_a_reader_the_application_calls(): void
    {
        foreach (ChannelTaxonomyMap::KINDS as $kind) {
            $reader = Str::camel($kind) . 'For';

            $this->assertTrue(
                method_exists(ChannelTaxonomyMap::class, $reader),
                "the screen offers the `{$kind}` kind and the map declares no `{$reader}()` to read it with",
            );

            $this->assertNotSame(
                [],
                $this->callsOf($reader),
                "the screen offers the `{$kind}` kind, an operator can record a row of it, and NOTHING in the application calls "
                . "`{$reader}()`. The row reaches no channel and the screen says it was saved. Either give the kind a reader that a "
                . 'draft calls, or stop `ChannelTaxonomyMap::KINDS` offering it',
            );
        }
    }

    /** A reader the map declares and nothing offers is the same fault from the other side: dead code behind a public name. */
    public function test_the_map_declares_no_reader_for_a_kind_it_does_not_offer(): void
    {
        $offered = array_map(static fn (string $kind): string => Str::camel($kind) . 'For', ChannelTaxonomyMap::KINDS);

        foreach (get_class_methods(ChannelTaxonomyMap::class) as $method) {
            if (!str_ends_with($method, 'For')) {
                continue;
            }

            $this->assertContains(
                $method,
                $offered,
                "`ChannelTaxonomyMap::{$method}()` reads a kind the screen does not offer, so no operator can record a row for it to "
                . 'read. Remove it, or offer the kind',
            );
        }
    }

    /**
     * Every call of a method by this name in the application, as `file:line`, the map's own file excluded.
     *
     * @return list<string>
     */
    private function callsOf(string $method): array
    {
        $calls = [];

        foreach (self::APPLICATION as $tree) {
            $directory = new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/' . $tree);

            foreach (new \RecursiveIteratorIterator($directory) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $path = str_replace(dirname(__DIR__, 3) . '/', '', $file->getPathname());

                if ($path === self::MAP) {
                    continue;
                }

                foreach (file($file->getPathname()) ?: [] as $index => $line) {
                    if (preg_match('/->\s*' . preg_quote($method, '/') . '\s*\(/', $line)) {
                        $calls[] = $path . ':' . ($index + 1);
                    }
                }
            }
        }

        return $calls;
    }
}
