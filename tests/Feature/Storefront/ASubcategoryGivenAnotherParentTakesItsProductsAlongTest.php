<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\DB;
use Tests\Support\OpensOneOfEachPage;
use Tests\TestCase;

/** The page of a category moves it under another one, and its products go along: in their column and in the list they carry, on every engine. */
class ASubcategoryGivenAnotherParentTakesItsProductsAlongTest extends TestCase
{
    use OpensOneOfEachPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTheShopOfOneOfEach();
    }

    protected function tearDown(): void
    {
        $this->tearDownTheShopOfOneOfEach();

        parent::tearDown();
    }

    public function test_its_products_are_found_under_the_new_parent_and_the_others_stay(): void
    {
        DB::table('categories')->insert(['id' => 20, 'parent_id' => 0, 'name' => 'Garden', 'slug' => 'garden', 'position' => 0, 'home_status' => 1, 'priority' => 0]);
        $list = json_encode([['id' => '10', 'position' => 1], ['id' => '11', 'position' => 2]]);
        $moved = $this->productUnder(subCategory: 11, list: $list);
        $noList = $this->productUnder(subCategory: 11, list: '');
        $other = $this->productUnder(subCategory: 999, list: $list);

        $this->sentByThePanel(address: '/admin/category/update', data: [
            'id' => 11, 'name' => ['Desk lamps'], 'lang' => ['en'], 'priority' => 0, 'position' => 1, 'parent_id' => 20,
        ]);

        $this->assertSame(20, (int) DB::table('categories')->where('id', 11)->value('parent_id'));
        $this->assertSame([20, [['id' => '20', 'position' => 1], ['id' => '11', 'position' => 2]]], $this->placeOf($moved));
        $this->assertSame([20, null], $this->placeOf($noList));
        $this->assertSame('', DB::table('products')->where('id', $noList)->value('category_ids'));
        $this->assertSame([10, [['id' => '10', 'position' => 1], ['id' => '11', 'position' => 2]]], $this->placeOf($other));
    }

    private function productUnder(int $subCategory, string $list): int
    {
        $row = (array) DB::table('products')->orderBy('id')->first();
        $id = (int) DB::table('products')->max('id') + 1;
        DB::table('products')->insert(['id' => $id, 'slug' => "lamp-{$id}", 'code' => "L{$id}", 'category_id' => 10, 'sub_category_id' => $subCategory, 'category_ids' => $list] + $row);

        return $id;
    }

    /** @return array{0: int, 1: ?array<int, array<string, mixed>>} */
    private function placeOf(int $product): array
    {
        $row = DB::table('products')->find($product);

        return [(int) $row->category_id, json_decode($row->category_ids, associative: true)];
    }
}
