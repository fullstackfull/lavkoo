<?php

namespace Tests\Feature\Catalogue;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The app draws a card's stars from the `rating` of the product. The latest products and the lists beside them carry it; the products a
 * merchant picked by hand, `/api/v1/products/by-ids`, came without, so the same product had its stars in one rail and none in the next.
 */
class PickedProductsCarryTheirRatingTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    private const REVIEWED = 1;

    private const NOT_REVIEWED = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
        Cache::flush();
        DB::table('reviews')->insert([
            ['product_id' => self::REVIEWED, 'customer_id' => 1, 'comment' => 'Great', 'rating' => 5, 'status' => 1],
            ['product_id' => self::REVIEWED, 'customer_id' => 2, 'comment' => 'Good', 'rating' => 4, 'status' => 1],
            ['product_id' => self::REVIEWED, 'customer_id' => 3, 'comment' => 'Not approved', 'rating' => 1, 'status' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_picked_products_carry_the_rating_the_other_lists_give_them(): void
    {
        $picked = $this->ratingsOf('/api/v1/products/by-ids?guest_id=1&ids=' . self::NOT_REVIEWED . ',' . self::REVIEWED);
        $latest = $this->ratingsOf('/api/v1/products/latest?guest_id=1&limit=10&offset=1');

        $this->assertSame([self::NOT_REVIEWED, self::REVIEWED], array_keys($picked));
        $this->assertSame([], $picked[self::NOT_REVIEWED]);
        $this->assertSame(4.5, (float) $picked[self::REVIEWED][0]['average']);
        $this->assertSame($latest[self::REVIEWED], $picked[self::REVIEWED]);
    }

    private function ratingsOf(string $address): array
    {
        return collect($this->getJson($address)->assertOk()->json('products'))
            ->mapWithKeys(fn (array $product): array => [$product['id'] => $product['rating'] ?? null])
            ->all();
    }
}
