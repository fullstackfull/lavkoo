<?php

namespace Tests\Feature\Security;

use App\Models\Currency;
use App\Models\Product;
use App\Services\Catalog\WhatSavingDoes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The foot of the product form says what becomes of the product after saving, and the card at its side is asked its price. */
class AShopIsToldWhatSavingAProductDoesTest extends VendorPanelTestCase
{
    private const LOOKED_AT_CATEGORY = 7;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::hasTable('category_governance') || Schema::create('category_governance', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->boolean('requires_moderation')->default(false);
            $table->timestamps();
        });
        DB::table('category_governance')->insert([
            ['category_id' => self::LOOKED_AT_CATEGORY, 'requires_moderation' => 1],
            ['category_id' => 8, 'requires_moderation' => 0],
        ]);
    }

    public function test_a_new_product_is_looked_at_or_kept_aside_as_the_platform_has_set_it(): void
    {
        $this->setting(name: 'new_product_approval', value: 1);
        $this->assertSame(['state' => WhatSavingDoes::LOOKED_AT, 'alsoLookedAt' => [], 'deliveryWaits' => false], $this->saving(product: null));

        $this->setting(name: 'new_product_approval', value: 0);
        $this->assertSame(['state' => WhatSavingDoes::KEPT_ASIDE, 'alsoLookedAt' => [self::LOOKED_AT_CATEGORY], 'deliveryWaits' => false], $this->saving(product: null));
    }

    public function test_a_changed_product_stays_waits_or_goes_back_by_what_was_decided_about_it(): void
    {
        $this->setting(name: 'product_wise_shipping_cost_approval', value: 1);

        foreach ([
            WhatSavingDoes::AT_ONCE => ['request_status' => 1, 'status' => 1],
            WhatSavingDoes::KEPT_ASIDE => ['request_status' => 1, 'status' => 0],
            WhatSavingDoes::STILL_WAITS => ['request_status' => 0, 'status' => 0],
            WhatSavingDoes::GOES_BACK => ['request_status' => 2, 'status' => 0],
        ] as $state => $kept) {
            $product = (new Product())->forceFill($kept + ['product_type' => 'physical']);
            $this->assertSame(['state' => $state, 'alsoLookedAt' => [], 'deliveryWaits' => true], $this->saving(product: $product));
        }
        $this->assertFalse($this->saving(product: (new Product())->forceFill(['request_status' => 1, 'status' => 1, 'product_type' => 'digital']))['deliveryWaits']);
    }

    public function test_the_price_of_the_card_is_told_to_a_shop_that_is_signed_in(): void
    {
        $this->withSession(['system_default_currency_info' => (new Currency())->forceFill(['code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]), 'currency_code' => 'SAR', 'currency_symbol' => 'SAR', 'currency_exchange_rate' => 1, 'usd' => 1]);
        $address = route('vendor.products.price-as-met', ['unit_price' => 100, 'discount' => 10, 'discount_type' => 'percent']);

        $this->assertNotSame(200, $this->getJson($address)->getStatusCode());
        $this->signInAs(self::SELLER)->getJson($address)->assertOk()->assertJsonStructure(['price', 'before', 'off', 'sign']);
        $this->getJson(route('vendor.products.price-as-met', ['unit_price' => -1, 'discount_type' => 'gift']))->assertJsonMissing(['price']);
    }

    /** @return array{state: string, alsoLookedAt: list<int>, deliveryWaits: bool} */
    private function saving(?Product $product): array
    {
        return app(WhatSavingDoes::class)->of(product: $product);
    }

    private function setting(string $name, int $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $name], ['value' => (string) $value]);
        cache()->flush();
    }
}
