<?php

namespace Tests\Feature\SellersSupervised;

use App\Models\CommissionRule;
use App\Models\Seller;
use App\Services\Marketplace\CommissionEngine;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;

/** What the platform takes of a sale cannot be changed without a line that says who did it, when, what stood before and what stands now. */
class AChangeOfACommissionIsWrittenDownTest extends SupervisedSellersTestCase
{
    private const RULE = ['label' => 'All', 'scope_type' => 'global', 'rate_type' => 'percentage', 'percentage' => 12, 'priority' => 10, 'is_active' => 1];

    public function test_every_change_of_a_rule_leaves_its_line(): void
    {
        $this->asTheOwner()->post('/admin/marketplace/commission-rules', self::RULE)->assertRedirect();
        $rule = CommissionRule::query()->sole();
        $this->put("/admin/marketplace/commission-rules/{$rule->id}", ['percentage' => 15] + self::RULE)->assertRedirect();
        $this->post("/admin/marketplace/commission-rules/{$rule->id}/toggle")->assertRedirect();
        $this->delete("/admin/marketplace/commission-rules/{$rule->id}")->assertRedirect();

        $this->assertCount(1, $this->trailOf('commission.rule_created'));
        [$rate, $switch] = $this->trailOf('commission.rule_updated')->all();
        $this->assertEquals([1, ['percentage' => 12], ['percentage' => 15]], [$rate->by, $rate->before, $rate->after]);
        $this->assertNotNull($rate->at);
        $this->assertEquals([['is_active' => 1], ['is_active' => 0]], [$switch->before, $switch->after]);
        $this->assertEquals(15, $this->trailOf('commission.rule_deleted')->sole()->before['percentage']);
    }

    /** @return array<string, array{string}> */
    public static function doorsOfTheRate(): array
    {
        return ['the settings of the seller' => ['/admin/vendors/update_setting/' . WholeShop::SHOP_ID], 'the older address' => ['/admin/vendors/sales-commission-update/' . WholeShop::SHOP_ID]];
    }

    #[DataProvider('doorsOfTheRate')]
    public function test_the_rate_of_one_seller_is_written_down_and_stays_between_nothing_and_everything(string $door): void
    {
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['sales_commission_percentage' => null]);
        $rate = static fn (): ?float => Seller::query()->findOrFail(WholeShop::SHOP_ID)->sales_commission_percentage;

        foreach ([-5, 101, 'much', ''] as $impossible) {
            $this->asTheOwner()->post($door, ['commission_status' => 1, 'commission' => $impossible])->assertSessionHasErrors('commission');
        }
        $this->assertNull($rate());
        $this->assertCount(0, $this->trailOf('commission.seller_rate_updated'));

        $this->post($door, ['commission_status' => 1, 'commission' => 7.5])->assertSessionHasNoErrors();
        $this->post($door, ['commission_status' => 1, 'commission' => 7.5])->assertSessionHasNoErrors();
        $this->assertEquals(7.5, $rate());
        $this->post($door, ['commission_status' => 0, 'commission' => ''])->assertSessionHasNoErrors();
        $this->assertNull($rate());

        [$set, $taken] = $this->trailOf('commission.seller_rate_updated')->all();
        $this->assertEquals([1, ['percentage' => null], ['percentage' => 7.5]], [$set->by, $set->before, $set->after]);
        $this->assertEquals([['percentage' => 7.5], ['percentage' => null]], [$taken->before, $taken->after]);
    }

    public function test_a_rate_below_nothing_that_was_kept_long_ago_pays_no_seller_more_than_the_sale(): void
    {
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['sales_commission_percentage' => -20]);

        $worked = app(CommissionEngine::class)->calculate(['seller_id' => WholeShop::SHOP_ID, 'seller_is' => 'seller'], 100);

        $this->assertEquals([0, 100], [$worked['commission_amount'], $worked['seller_net_amount']]);
    }
}
