<?php

namespace Tests\Feature\CustomerApi;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\VendorPanelTestCase;

/**
 * `/api/v1/seller` finds a shop by its slug, the platform's own shop included.
 *
 * An address that named no shop was answered with a 500: the old `seller_id=0` of the platform's shop, a slug that was changed since the
 * app kept it, or the word `null` the app sends for a shop it was given no slug of. The app says nothing on a 404 and shows its customer
 * a server error on a 500.
 */
class AnAddressThatNamesNoShopIsNotFoundTest extends VendorPanelTestCase
{
    private const SLUG_OF_THE_PLATFORM = 'the-platform';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('sellers', fn (Blueprint $table) => $table->decimal('minimum_order_amount', 24, 2)->default(0));
        DB::table('shops')->where('id', self::IN_HOUSE_SHOP)->update(['author_type' => 'admin', 'slug' => self::SLUG_OF_THE_PLATFORM]);
    }

    public static function addressesThatNameNoShop(): array
    {
        return [
            'the platform\'s shop by the number of its seller' => ['?seller_id=0'],
            'a slug no shop has' => ['?slug=a-shop-that-closed'],
            'the word the app sends for no slug' => ['?slug=null'],
            'nothing at all' => [''],
        ];
    }

    #[DataProvider('addressesThatNameNoShop')]
    public function test_an_address_that_names_no_shop_is_not_found(string $query): void
    {
        $this->getJson('/api/v1/seller' . $query)
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'shop-001');
    }

    public function test_the_platforms_shop_and_a_sellers_are_answered_by_their_slugs(): void
    {
        $this->getJson('/api/v1/seller?slug=' . self::SLUG_OF_THE_PLATFORM)
            ->assertOk()
            ->assertJsonPath('seller', null)
            ->assertJsonPath('total_product', 1);
        $this->getJson('/api/v1/seller?slug=shop-' . self::SELLERS_SHOP)
            ->assertOk()
            ->assertJsonPath('seller.id', self::SELLER)
            ->assertJsonPath('total_product', 1);
    }
}
