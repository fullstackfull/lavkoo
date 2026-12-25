<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\SectionDataResolver;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Security\VendorPanelTestCase;

/** "Leave empty to show the highest-rated shops" is what the studio says beside the choice of shops, however few of them the section has room for. */
class TheShopsAThemeShowsAreTheBestRatedTest extends VendorPanelTestCase
{
    public function test_a_section_with_room_for_one_shop_shows_the_best_rated_and_not_the_first(): void
    {
        foreach ([[self::SELLER, 2], [self::OTHER_SELLER, 5]] as [$seller, $rating]) {
            $product = DB::table('products')->where(['added_by' => 'seller', 'user_id' => $seller])->value('id');
            $this->assertNotNull($product, "seller {$seller} has no product in this world");
            DB::table('reviews')->insert(['product_id' => $product, 'customer_id' => 1, 'rating' => $rating, 'status' => 1, 'comment' => '', 'created_at' => now(), 'updated_at' => now()]);
        }

        $shown = app(SectionDataResolver::class)->vendors(limit: 1);

        $this->assertSame([self::OTHER_SELLER], $shown->pluck('seller_id')->map(intval(...))->all());
        $this->assertCount(2, app(SectionDataResolver::class)->vendors(limit: 24)->whereIn('seller_id', [self::SELLER, self::OTHER_SELLER]));
    }
}
