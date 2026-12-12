<?php

namespace Tests\Feature\Catalogue;

use App\Http\Controllers\Web\ProductListController;
use App\Models\Product;
use App\Services\Catalogue\RatingFilter;
use App\Utils\ProductManager;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;
use Traversable;
use TypeError;

/**
 * A star filter is a whole number of stars or it is no filter, and it is applied to the catalogue rather than to one page of it.
 *
 * `?ratings=` was the last stock-and-catalogue line of `which_posted_figures_no_rule_set_names.php` outside the coupon family, and
 * reading it found a filter nothing can set and nobody has ever used: no storefront form, no theme partial, no API route and neither
 * Flutter app sends that name. It is a GET parameter all the same, so any visitor could append it to a URL, and its two readers were
 * wrong in a different way each.
 *
 * `ProductManager::getProductListData()` had `->when($request['ratings'] != null, fn ($query) => $query->whereHas('rating', fn ($query)
 * => $query))` -- a closure that reads the posted star and filters on nothing. So `?ratings=3` on any list screen dropped every product
 * with no review and kept a one-star product beside a five-star one: not a crash, a wrong answer, which is why nothing pointed at it.
 *
 * `Web\ProductListController::getFlashDealsView()` had the other reader, and it ran AFTER `->paginate(20)`:
 *
 *     $products = $productListData->paginate(20)->appends($data);
 *     if ($request['ratings'] != null) {
 *         $products = $products->map(function ($product) use ($request) {
 *             $product->rating = $product->rating->pluck('average')[0];
 *             return $product;
 *         });
 *         $products = $products->where('rating', '>=', $request['ratings'])
 *             ->where('rating', '<', $request['ratings'] + 1)
 *             ->paginate(20)->appends($data);
 *     }
 *
 * Three things were wrong with it, and this class measures all three rather than asserting them from memory:
 *
 *   - `$product->rating->pluck('average')[0]` on a product with no reviews is `ErrorException: Undefined array key 0`, which is a 500.
 *     One reviewless product anywhere in the first page was enough.
 *   - `$request['ratings'] + 1` on a word is `TypeError: Unsupported operand types: string + int`, which is the same 500 one line down.
 *   - `map()` on a paginator answers a plain `Collection`, so the filter only ever saw the twenty products of the page already fetched,
 *     and the re-pagination (`AppServiceProvider` gives `Collection` a `paginate` macro, so this did NOT throw) counted the total from
 *     that page alone. A filtered second page was empty whatever the catalogue held.
 *
 * `App\Services\Catalogue\RatingFilter` is the one reader now, on the model of `PriceFilter` from the same round, and the filter is
 * applied where the no-op closure was -- in the query, before anything is paginated. What a star MEANS is taken from the dead block
 * itself, `rating >= N and rating < N + 1`, so a three-star filter is everything from three up to but not including four. Anything that
 * is not one of the five whole stars is no filter at all, which is what both call sites already did with an absent one.
 *
 * Not in this scope, and measured here so the next reader has it: the facet the flash-deals screen computes beside this filter,
 * `getProductsRatingOneToFiveAsArray()`, is handed the LIST'S ROWS and counts them correctly, at no cost in queries -- and nothing
 * renders it. Neither `$ratings` nor `$selectedRatings` is read by any theme in the repository, and there is no rating-filter partial
 * among the thirteen under `resources/themes/default/web-views/products/partials/`. So it is a dead DISPLAY beside a live filter, not a
 * wrong figure, and the two cases below say which of those it is rather than leaving a reader to assume.
 *
 * **This paragraph said the opposite until 2026-12-12, and the correction is a measurement rather than a re-reading.** It claimed the
 * facet "is handed the query BUILDER rather than its rows", that a `foreach` over a builder "iterates its public properties, of which
 * there are none", and that therefore "all five facet counts ... are always 0". All three are wrong. `getProductListData()` ends in
 * `$productListData->get()` for this screen -- `data_from` is empty on a flash-deals URL, so the long if/elseif chain falls through --
 * so the facet receives an `Eloquent\Collection`; `Product` eager-loads `rating` by default, so reading it costs no query; and an
 * Eloquent builder is not `Traversable` and has exactly ONE public property, `pendingAttributes`, so a `foreach` over one runs the body
 * once on an array rather than not at all. The old assertion passed because it handed the facet a builder of its own making, which is
 * not what the screen hands it; what was wrong was the prose a reader would have taken as measured.
 */
class ARatingFilterIsAWholeNumberOfStarsTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    /** Product 1 of the seeded catalogue, given the average each test needs. */
    private const VISIBLE_PRODUCT = 1;

    /** Product 3, the other product a customer may see, so a band can be asserted to hold one and not the other. */
    private const OTHER_VISIBLE_PRODUCT = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * @return array<string, array{mixed, int|null}> what the URL carried, and the star the reader answers
     */
    public static function theValuesAUrlCanCarry(): array
    {
        return [
            'a word' => ['banana', null],
            'a figure with a word stuck to it' => ['3abc', null],
            'nothing at all' => ['', null],
            'absent' => [null, null],
            'an array' => [['3'], null],
            'one star' => ['1', 1],
            'three stars' => ['3', 3],
            'five stars' => ['5', 5],
            'three stars as a number' => [3, 3],
            'three stars with a zero in front' => ['03', 3],
            'three stars with a decimal point' => ['3.0', 3],
            'half a star' => ['2.5', null],
            'no stars, which the facet never offered' => ['0', null],
            'six stars' => ['6', null],
            'below zero' => ['-3', null],
            'ten, which a word in scientific notation reaches' => ['1e1', null],
        ];
    }

    #[DataProvider('theValuesAUrlCanCarry')]
    public function test_the_reader_answers_one_of_the_five_stars_or_nothing(mixed $carried, ?int $expected): void
    {
        $this->assertSame($expected, RatingFilter::starsAskedFor($carried));
    }

    /**
     * @return array<string, array{list<int>, int, bool}> the ratings a product collected, the star asked for, and whether it is in that band
     */
    public static function theBandsAnAverageFallsIn(): array
    {
        return [
            'an average of 3.5 is in the three-star band' => [[3, 4], 3, true],
            'an average of 3.5 is not in the four-star band' => [[3, 4], 4, false],
            'an exact three is in the three-star band' => [[3, 3], 3, true],
            'an exact four is not in the three-star band' => [[4, 4], 3, false],
            'an average of 2.67 is in the two-star band' => [[3, 3, 2], 2, true],
            'five stars are in the five-star band' => [[5, 5], 5, true],
            'one star is in the one-star band' => [[1], 1, true],
        ];
    }

    #[DataProvider('theBandsAnAverageFallsIn')]
    public function test_a_star_selects_the_products_whose_average_sits_in_its_band(array $ratings, int $stars, bool $selected): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: $ratings);

        $this->assertSame(
            $selected,
            in_array(self::VISIBLE_PRODUCT, $this->productsRated($stars), true),
            'an average of ' . array_sum($ratings) / count($ratings) . " read as outside the {$stars}-star band",
        );
    }

    public function test_a_review_nobody_has_published_is_not_counted(): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: [5, 5], status: 0);

        $this->assertSame([], $this->productsRated(5), 'an unpublished review counted towards a product\'s stars');
    }

    public function test_a_review_of_the_courier_is_not_counted_as_a_review_of_the_product(): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: [5, 5], deliveryManId: 7);

        $this->assertSame([], $this->productsRated(5), 'a delivery review counted towards the product it was delivered with');
    }

    public function test_the_clause_the_list_query_applies_keeps_only_the_products_of_that_band(): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: [3, 4]);
        $this->reviewsFor(product: self::OTHER_VISIBLE_PRODUCT, ratings: [5, 5]);

        $threeStars = Product::query()->whereIn('products.id', RatingFilter::productsRated(stars: 3))->pluck('id')->all();
        $fiveStars = Product::query()->whereIn('products.id', RatingFilter::productsRated(stars: 5))->pluck('id')->all();

        $this->assertSame([self::VISIBLE_PRODUCT], $threeStars);
        $this->assertSame([self::OTHER_VISIBLE_PRODUCT], $fiveStars);
    }

    /**
     * @return array<string, array{string|null, list<int>}> what the URL carried, and the products the list query answers in its own order
     */
    public static function theStarsAUrlCanAskTheCatalogueFor(): array
    {
        return [
            'the band one product is in' => ['3', [self::VISIBLE_PRODUCT]],
            'the band the other product is in' => ['5', [self::OTHER_VISIBLE_PRODUCT]],
            'a band neither is in' => ['1', []],
            'a word, which is no filter at all' => ['banana', [self::OTHER_VISIBLE_PRODUCT, self::VISIBLE_PRODUCT]],
            'no stars, which the facet never offered' => ['0', [self::OTHER_VISIBLE_PRODUCT, self::VISIBLE_PRODUCT]],
            'nothing asked for' => [null, [self::OTHER_VISIBLE_PRODUCT, self::VISIBLE_PRODUCT]],
        ];
    }

    /**
     * The clause where the no-op closure was, driven through the list query every storefront screen builds from. Both of the catalogue's
     * visible products carry reviews, so the old closure answered both of them for every star: this is the measurement that separates a
     * filter by stars from a filter by "has been reviewed at all".
     *
     * @param list<int> $expected
     */
    #[DataProvider('theStarsAUrlCanAskTheCatalogueFor')]
    public function test_the_list_query_answers_the_products_of_that_band_and_nothing_else(?string $asked, array $expected): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: [3, 4]);
        $this->reviewsFor(product: self::OTHER_VISIBLE_PRODUCT, ratings: [5]);

        $request = Request::create('/', 'GET', $asked === null ? [] : ['ratings' => $asked]);
        $answered = ProductManager::getProductListData(request: $request, type: 'flash-deals')->pluck('id')->all();

        $this->assertSame($expected, array_map(static fn (mixed $id): int => (int) $id, $answered));
    }

    public function test_a_product_with_no_reviews_is_in_no_band_rather_than_in_all_of_them(): void
    {
        foreach ([1, 2, 3, 4, 5] as $stars) {
            $this->assertSame([], $this->productsRated($stars), "a catalogue with no reviews answered the {$stars}-star band");
        }
    }

    /** The one way the old closure could filter: it kept every product that had any review at all, whatever the star asked for. */
    public function test_the_filter_no_longer_means_has_been_reviewed_at_all(): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: [1]);
        $this->reviewsFor(product: self::OTHER_VISIBLE_PRODUCT, ratings: [5]);

        $this->assertSame([self::OTHER_VISIBLE_PRODUCT], $this->productsRated(5), 'a one-star product answered a five-star filter');
    }

    public function test_the_two_readers_of_a_posted_star_are_the_one_judge(): void
    {
        $listQuery = (string) file_get_contents(base_path('app/Utils/ProductManager.php'));
        $flashDeals = (string) file_get_contents(base_path('app/Http/Controllers/Web/ProductListController.php'));

        $this->assertStringContainsString('RatingFilter::starsAskedFor', $listQuery, 'the list query no longer reads the star through the judge');
        $this->assertStringNotContainsString("whereHas('rating', function (\$query) use (\$request) {", $listQuery, 'the closure that filtered on nothing is back');
        $this->assertStringNotContainsString("\$request['ratings']", $flashDeals, 'the flash-deals screen reads a posted star again, after pagination');
        $this->assertStringNotContainsString('->paginate(20)->appends($data);', substr($flashDeals, (int) strpos($flashDeals, 'getFlashDealsView'), 1200) . '', 'a second pagination inside the flash-deals screen');
    }

    /**
     * The three facts the defect rested on. Two were 500s and the third was a wrong answer, and a reader of the register should not have
     * to take any of them on trust -- especially the third, which is the opposite of what reading `Collection::paginate()` suggests.
     */
    public function test_the_block_that_was_removed_was_two_crashes_and_a_single_page_filter(): void
    {
        $noReviews = new Collection([]);
        try {
            $noReviews->pluck('average')[0];
            $this->fail('a product with no reviews did not raise, so the first 500 is not what was measured');
        } catch (\Throwable $raised) {
            $this->assertStringContainsString('Undefined array key 0', $raised->getMessage());
        }

        try {
            'banana' + 1;
            $this->fail('a word plus one did not raise, so the second 500 is not what was measured');
        } catch (TypeError $raised) {
            $this->assertStringContainsString('Unsupported operand types: string + int', $raised->getMessage());
        }

        $paginated = new LengthAwarePaginator([(object) ['id' => 1]], 40, 20, 1);
        $mapped = $paginated->map(static fn (object $row): object => $row);
        $this->assertInstanceOf(Collection::class, $mapped, 'map() on a paginator answered a paginator, so the filter saw every page');
        $this->assertSame(1, $mapped->paginate(20)->total(), 'the re-paginated total was not the page\'s own count, so the third fact is not what was measured');
    }

    /**
     * Measured, not fixed: the facet beside the filter is given the LIST'S ROWS, counts the five bands correctly, and costs no query --
     * and no theme shows the answer.
     *
     * The three things that make it free and right, each read here rather than assumed: `getProductListData()` hands back an
     * `Eloquent\Collection` (its if/elseif chain falls through to `->get()` whenever `data_from` is empty, which it is on a flash-deals
     * URL); `Product` eager-loads the `rating` relation by default, so `$product->rating[0]['average']` is already in memory; and the
     * bands are the same `>= N and < N + 1` the filter uses, so a 5 lands in `rating_5` and a 1 in `rating_1`.
     *
     * What is dead is the DISPLAY. Nothing reads `$ratings` or `$selectedRatings`, here or in any theme, and there is no rating-filter
     * partial to read them -- so the five counts are computed on every render of this screen and thrown away.
     */
    public function test_the_star_facet_beside_the_filter_counts_the_bands_of_the_rows_it_is_given_and_nothing_shows_them(): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: [5, 5]);
        $this->reviewsFor(product: self::OTHER_VISIBLE_PRODUCT, ratings: [1]);

        $rows = ProductManager::getProductListData(request: Request::create('/products', 'GET'), type: 'all');
        $this->assertInstanceOf(Collection::class, $rows, 'the screen is handed something other than rows, so this is not the facet\'s own input');
        $this->assertTrue($rows->first()->relationLoaded('rating'), 'the rating relation is not loaded, so reading it in the facet would be one query per product');

        $screen = (new ReflectionClass(ProductListController::class))->newInstanceWithoutConstructor();
        DB::enableQueryLog();
        $counts = $screen->getProductsRatingOneToFiveAsArray($rows);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(
            ['rating_1' => 1, 'rating_2' => 0, 'rating_3' => 0, 'rating_4' => 0, 'rating_5' => 1],
            $counts,
            'the facet does not count the bands of the rows it is given',
        );
        $this->assertSame([], $queries, 'the facet asked the database something, so it is lazy-loading a relation per product');
        $this->assertSame(
            0,
            substr_count((string) file_get_contents(base_path('resources/themes/default/web-views/products/flash-deals.blade.php')), 'rating'),
            'a theme reads the star facet now, so whether its figures are shown is no longer a question this case can answer',
        );
    }

    /**
     * And the reading that made the old record wrong, kept as a measurement of its own: handed a BUILDER instead of rows, the facet
     * answers five zeros.
     *
     * This is what a future change would do to the screen by making the list lazy again -- `->get()` moved behind the pagination, say --
     * and the answer would be five zeros with nothing raised and nothing logged. An Eloquent builder is not `Traversable`, so PHP
     * iterates its public properties: there is exactly one, `pendingAttributes`, and it is an array, so the loop body runs ONCE on
     * something with no `rating` and every `isset()` is false.
     */
    public function test_handed_a_builder_instead_of_rows_the_facet_answers_five_zeros(): void
    {
        $this->reviewsFor(product: self::VISIBLE_PRODUCT, ratings: [5, 5]);
        $this->reviewsFor(product: self::OTHER_VISIBLE_PRODUCT, ratings: [1]);

        $builder = Product::query();
        $this->assertNotInstanceOf(Traversable::class, $builder, 'a builder is traversable now, so the one-public-property reading below is not why the counts are zero');
        $this->assertSame(
            ['pendingAttributes'],
            array_map(
                static fn (ReflectionProperty $property): string => $property->getName(),
                (new ReflectionClass($builder))->getProperties(ReflectionProperty::IS_PUBLIC),
            ),
            'an Eloquent builder exposes a different set of public properties now, so what a foreach over one visits has changed',
        );

        $screen = (new ReflectionClass(ProductListController::class))->newInstanceWithoutConstructor();

        $this->assertSame(
            ['rating_1' => 0, 'rating_2' => 0, 'rating_3' => 0, 'rating_4' => 0, 'rating_5' => 0],
            $screen->getProductsRatingOneToFiveAsArray($builder),
            'a builder handed to the facet counted something, so the screen could not silently lose its figures this way',
        );
    }

    /** @param list<int> $ratings */
    private function reviewsFor(int $product, array $ratings, int $status = 1, ?int $deliveryManId = null): void
    {
        $rows = [];
        foreach ($ratings as $rating) {
            $rows[] = [
                'product_id' => $product,
                'customer_id' => 1,
                'delivery_man_id' => $deliveryManId,
                'rating' => $rating,
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('reviews')->insert($rows);
    }

    /** @return list<int> */
    private function productsRated(int $stars): array
    {
        return array_map(
            static fn (mixed $id): int => (int) $id,
            RatingFilter::productsRated(stars: $stars)->pluck('product_id')->all(),
        );
    }
}
