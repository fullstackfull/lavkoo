<?php

namespace Tests\Feature\Catalogue;

use App\Models\ProductCollection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The app draws a card's stars from the `rating` of the product. The latest products and the lists beside them carry it; the products a
 * merchant picked by hand, `/api/v1/products/by-ids`, came without, so the same product had its stars in one rail and none in the next.
 * So did the products of a collection, `/api/v1/products/theme-collection`, which was a 500 besides where it pins or boosts one.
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
        Schema::dropIfExists('product_collections');
        Schema::dropIfExists('product_metrics');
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

    public static function collections(): array
    {
        return [
            'ranked by its order alone' => [null, [self::NOT_REVIEWED, self::REVIEWED]],
            'with a product pinned to the top' => [['pins' => [['id' => self::REVIEWED, 'position' => 1]]], [self::REVIEWED, self::NOT_REVIEWED]],
            'with a product boosted' => [['boosts' => [['kind' => 'product', 'id' => self::REVIEWED, 'weight' => 5]]], [self::REVIEWED, self::NOT_REVIEWED]],
        ];
    }

    #[DataProvider('collections')]
    public function test_the_products_of_a_collection_carry_the_rating_the_other_lists_give_them(?array $merchandising, array $order): void
    {
        $this->buildCollectionTables();
        $collection = ProductCollection::create(['name' => 'Lamps', 'slug' => 'lamps', 'status' => true, 'rules' => [], 'sort_by' => 'newest', 'merchandising' => $merchandising]);

        $ratings = $this->ratingsOf("/api/v1/products/theme-collection?guest_id=1&limit=10&id={$collection->id}");
        $latest = $this->ratingsOf('/api/v1/products/latest?guest_id=1&limit=10&offset=1');

        $this->assertSame($order, array_keys($ratings));
        $this->assertSame([], $ratings[self::NOT_REVIEWED]);
        $this->assertSame(4.5, (float) $ratings[self::REVIEWED][0]['average']);
        $this->assertSame($latest[self::REVIEWED], $ratings[self::REVIEWED]);
    }

    /** No migration of the repository creates these two tables, so these are the columns the model and the resolver name. */
    private function buildCollectionTables(): void
    {
        Schema::dropIfExists('product_collections');
        Schema::dropIfExists('product_metrics');
        Schema::create('product_collections', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->boolean('status')->default(true);
            $table->json('rules')->nullable();
            $table->string('sort_by')->nullable();
            $table->json('merchandising')->nullable();
            $table->timestamps();
        });
        Schema::create('product_metrics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->decimal('rating', 4, 2)->default(0);
        });
    }

    private function ratingsOf(string $address): array
    {
        return collect($this->getJson($address)->assertOk()->json('products'))
            ->mapWithKeys(fn (array $product): array => [$product['id'] => $product['rating'] ?? null])
            ->all();
    }
}
