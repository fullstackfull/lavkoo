<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Models\BusinessSetting;
use App\Services\Fulfillment\SellerParcels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\OwnGoods\OwnGoodsTestCase;

/** A parcel the shop books itself keeps its goods in the book of the parcels; its seller reads their own lines of it all the same. */
class ASellerReadsTheParcelsOfTheShopsOwnGoodsTest extends OwnGoodsTestCase
{
    private const SELLER = 7;

    private const ANOTHER_SELLER = 8;

    public function test_only_their_own_lines_are_told_and_never_the_price_or_the_rule(): void
    {
        $order = $this->orderOf([1 => [2, 50], 2 => [1, 30]]);
        DB::table('orders')->where('id', $order->id)->update(['seller_is' => 'seller', 'seller_id' => self::SELLER]);
        DB::table('order_details')->where('order_id', $order->id)->where('product_id', 1)->update(['seller_id' => self::SELLER]);
        DB::table('order_details')->where('order_id', $order->id)->where('product_id', 2)->update(['seller_id' => self::ANOTHER_SELLER]);
        $this->direct($order, $this->carrierAccount(), [1 => 2, 2 => 1]);
        BusinessSetting::query()->updateOrInsert(['type' => SellerParcels::SETTING], ['value' => 1]);
        Cache::flush();

        $told = app(SellerParcels::class)->ofOrder(orderId: (int) $order->id, sellerId: self::SELLER);

        $this->assertCount(1, $told);
        $this->assertSame([2], array_column($told[0]['items'], 'quantity'));
        foreach (['21.5', 'made up', 'rule:1', self::SWIFT] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, json_encode($told));
        }
    }
}
