<?php

namespace Tests\Feature\Theme;

use App\Models\Product;
use App\Services\Commerce\CollectionResolver;
use App\Services\Theme\SectionDataResolver;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** A card of the app shows the average it is sent. A shelf that sends how many reviews there are and not their average is drawn as "0.0 (2)", which nobody ever gave. */
class AShelfOfTheThemeCarriesItsStarsTest extends TestCase
{
    use BuildsProductCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->seedCatalog();
        DB::table('reviews')->insert([
            ['product_id' => 1, 'status' => 1, 'rating' => 5],
            ['product_id' => 1, 'status' => 1, 'rating' => 4],
            ['product_id' => 1, 'status' => 0, 'rating' => 1],
        ]);
    }

    /** @return array<string, array{string, class-string, string}> */
    public static function shelves(): array
    {
        return [
            'a shelf of the website' => ['/api/v1/products/theme-shelf?source=best_selling&limit=5&guest_id=1', SectionDataResolver::class, 'productsFrom'],
            'a promotion' => ['/api/v1/products/theme-shelf?source=clearance_sale&limit=5&guest_id=1', SectionDataResolver::class, 'productsOfPromotion'],
            'a collection' => ['/api/v1/products/theme-collection?id=3&limit=5&guest_id=1', CollectionResolver::class, 'resolve'],
        ];
    }

    #[DataProvider('shelves')]
    public function test_the_average_of_the_approved_reviews_travels_with_their_number(string $address, string $reader, string $question): void
    {
        $answers = Mockery::mock($reader)->makePartial();
        $answers->shouldReceive($question)->once()->andReturn(Product::query()->withoutGlobalScopes()->whereIn('id', [1, 3])->orderBy('id')->get());
        $this->app->instance($reader, $answers);

        [$reviewed, $unknown] = $this->getJson($address)->assertOk()->json('products');

        $this->assertSame(2, (int) $reviewed['reviews_count']);
        $this->assertSame(4.5, (float) $reviewed['reviews_avg_rating']);
        $this->assertSame(4.5, (float) $reviewed['rating'][0]['average']);
        $this->assertSame([], $unknown['rating']);
    }
}
