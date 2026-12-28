<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The list of shops answers what it offers to ask: a word, what the shops sell, and an order. What is not one of these changes nothing. */
class TheStreetOfShopsIsNarrowedTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        DB::table('shops')->where('id', WholeShop::SHOP_ID)->update(['name' => 'Zaatar and more']);
        DB::table('shops')->where('id', WholeShop::OTHER_SHOP_ID)->update(['name' => 'Almond and more']);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_shops_are_narrowed_by_a_word_and_by_what_they_sell(): void
    {
        DB::table('brands')->insert(['id' => 7, 'name' => 'Only here', 'slug' => 'only-here', 'status' => 1]);
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['brand_id' => 7, 'category_ids' => json_encode([['id' => '9', 'position' => 1]]), 'category_id' => 9]);

        $this->assertEqualsCanonicalizing(['shop-21', 'shop-22'], $this->shops('/vendors'));
        $this->assertSame(['shop-22'], $this->shops('/vendors?shop_name=Almond'));
        $this->assertSame(['shop-21'], $this->shops('/vendors?brand_id=7'));
        $this->assertSame(['shop-21'], $this->shops('/vendors?category_id=9'));
        $this->assertSame([], $this->shops('/vendors?brand_id=987654'));
    }

    public function test_the_shops_stand_in_the_order_that_was_asked_for_and_an_odd_question_changes_nothing(): void
    {
        $this->assertSame(['shop-22', 'shop-21'], $this->shops('/vendors?order_by=asc'));
        $this->assertSame(['shop-21', 'shop-22'], $this->shops('/vendors?order_by=desc'));
        $this->assertEqualsCanonicalizing(['shop-21', 'shop-22'], $this->shops('/vendors?order_by[]=asc&brand_id[]=5&category_id[]=5'));
    }

    public function test_a_shop_that_is_shut_says_so_on_the_street_and_at_its_own_door(): void
    {
        foreach (['/vendors', '/vendor-shop/shop-21'] as $address) {
            $this->assertStringNotContainsString('is-shut', (string) $this->get($address)->assertOk()->getContent(), $address);
        }

        DB::table('shops')->where('id', WholeShop::SHOP_ID)->update(['temporary_close' => 1]);

        foreach (['/vendors', '/vendor-shop/shop-21'] as $address) {
            $this->assertSame(1, substr_count((string) $this->get($address)->assertOk()->getContent(), 'is-shut'), $address);
        }
    }

    /** @return list<string> */
    private function shops(string $address): array
    {
        $listed = collect($this->get($address)->assertOk()->viewData('vendorsList')->items())->pluck('slug')->all();

        return array_values(array_intersect($listed, ['shop-21', 'shop-22']));
    }
}
