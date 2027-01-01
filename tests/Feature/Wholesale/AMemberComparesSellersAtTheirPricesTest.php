<?php

namespace Tests\Feature\Wholesale;

use App\Models\WholesaleGroup;
use App\Services\ProductCards\ProductCards;
use App\Services\Wholesale\WholesaleSettings;
use Illuminate\Support\Facades\DB;
use Tests\Support\SharesCards;
use Tests\Support\Wholesale\SellsWholesale;
use Tests\TestCase;

/** The price beside a seller is the one the reader pays there, and which seller stands first is decided by the price of everybody. */
class AMemberComparesSellersAtTheirPricesTest extends TestCase
{
    use SellsWholesale, SharesCards {
        SharesCards::asAdmin insteadof SellsWholesale;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOfCards();
        array_map(static fn (string $table): int => DB::table($table)->delete(), WholesaleSettings::TABLES);
        $this->switch(settings: [WholesaleSettings::STATUS => true]);
        $this->group = WholesaleGroup::query()->create(['name' => 'Pharmacies', 'is_active' => true, 'percent' => 0, 'minimum_order' => 0]);
        $this->allThree();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /**
     * @param array<string, string> $as
     * @return array<int, array{price: float|int, total: float|int, place: int}>
     */
    private function offers(array $as = []): array
    {
        $this->forgetWhoBuys();
        $answer = $this->flushHeaders()->withHeaders([ProductCards::HEADER => '1'] + $as)->getJson('/api/v1/products/details/lamp-' . self::OURS . '?guest_id=71')->assertOk();

        return collect($answer->json('card.offers'))
            ->mapWithKeys(static fn (array $offer, int $place): array => [$offer['product_id'] => ['price' => $offer['price'], 'total' => $offer['total'], 'place' => $place]])->all();
    }

    public function test_a_member_reads_the_price_of_their_group_and_the_order_of_the_sellers_stays(): void
    {
        $this->price(price: 60, productId: self::HOUSE);
        $everybody = $this->offers();
        $this->assertEquals(100, $everybody[self::HOUSE]['price'], 'a visitor never learns the price of a group');

        $this->signInAsMember();
        $member = $this->offers(as: ['Authorization' => 'Bearer the-token-the-app-of-this-customer-holds']);
        $this->assertEquals(['price' => 60, 'total' => 65], ['price' => $member[self::HOUSE]['price'], 'total' => $member[self::HOUSE]['total']]);
        $this->assertSame(array_column($everybody, 'place'), array_column($member, 'place'));
        $this->assertEquals($everybody[self::THEIRS], $member[self::THEIRS]);
    }
}
