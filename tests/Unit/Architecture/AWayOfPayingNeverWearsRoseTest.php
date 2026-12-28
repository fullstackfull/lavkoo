<?php

namespace Tests\Unit\Architecture;

use App\Enums\SliceOfAWayOfPaying;
use PHPUnit\Framework\TestCase;

/** Rose says that something went back, failed or is deleted. A wallet or a transfer did none of it, and it has the same colour on every page. */
class AWayOfPayingNeverWearsRoseTest extends TestCase
{
    private const PAGES = ['report/partials/_how-it-was-paid', 'transaction/partials/_ledger-stage'];

    private const ROSE = 3;

    public function test_only_what_went_back_is_rose_and_no_two_ways_share_a_colour(): void
    {
        $this->assertSame(['return_amount'], array_keys(SliceOfAWayOfPaying::OF, self::ROSE, true));
        $this->assertSame(array_values(SliceOfAWayOfPaying::OF), array_values(array_unique(SliceOfAWayOfPaying::OF)));
    }

    public function test_the_pages_that_draw_the_ways_take_their_colours_from_the_one_list(): void
    {
        foreach (self::PAGES as $page) {
            $this->assertStringContainsString('SliceOfAWayOfPaying::OF', file_get_contents(dirname(__DIR__, 3) . "/resources/views/admin-views/{$page}.blade.php"), $page);
        }
    }
}
