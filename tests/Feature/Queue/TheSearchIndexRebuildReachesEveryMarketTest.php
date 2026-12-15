<?php

namespace Tests\Feature\Queue;

use App\Jobs\RebuildProductSearchIndex;
use App\Models\Product;
use App\Models\ProductSearchIndex;
use App\Services\Search\ProductSearchIndexer;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\TestCase;

/**
 * M-504's last clause, for the first of the classes that declare `no market of its own`: `RebuildProductSearchIndex`.
 *
 * `EveryQueuedClassDeclaresItsMarketTest` proves the WIRING -- that this job's queue middleware binds no market. It says nothing about
 * whether the job is RIGHT not to, and the declaration's reason is prose: "Rebuilds the index of every product of every country ...
 * Binding the dispatcher's market would narrow the rebuild and leave the index half built." M-504 has been held at CODED by exactly that:
 * the four classes are "DECLARED to need none, not proved to".
 *
 * The proof has two halves and needs both. ONE market is put in force -- which is what `ServeInItsStorefront` does for the 22 classes that
 * do carry a market -- and the rebuild is shown to reach the other market's products anyway. On its own that is worth nothing, because a
 * market bound in a world where nothing narrows looks identical from outside: so the CONTROL asks a query that does consult
 * `StorefrontCatalog` in the same world, and it answers one product while the rebuild answered two.
 */
class TheSearchIndexRebuildReachesEveryMarketTest extends TestCase
{
    use BuildsStorefrontCatalog;

    private const SAUDI_PRODUCT = 9001;

    private const KUWAITI_PRODUCT = 9002;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();
        $this->buildProductRelationTables();
        $this->runStorefrontCountryMigration();

        // `details` is what the rebuild selects alongside the name, and the shared builder does not carry it. The index table comes from
        // the installation dump rather than a migration, so it is built with the columns the model names, as StorefrontSearchIndexTest does.
        Schema::table('products', fn ($table) => $table->longText('details')->nullable());
        Schema::dropIfExists('product_search_index');
        Schema::create('product_search_index', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('locale', 20);
            $table->string('name_normalized')->nullable();
            $table->text('text_normalized')->nullable();
            $table->timestamps();
        });

        foreach ([self::SAUDI_PRODUCT => 'SA', self::KUWAITI_PRODUCT => 'KW'] as $id => $country) {
            $this->insertCatalogProduct(id: $id, name: "Vitamin tablet of {$country}", country: $country);
            DB::table('products')->where('id', $id)->update(['details' => "Sold in {$country}"]);
        }

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        StorefrontCatalog::flush();
    }

    protected function tearDown(): void
    {
        app()->forgetInstance(StorefrontContext::class);

        parent::tearDown();
    }

    /** The market the queue middleware puts in force for a class that carries one, bound here by hand for a class that does not. */
    private function theKuwaitiMarketIsInForce(): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: 'KW'));
    }

    /** @return list<int> */
    private function idsIn(iterable $ids): array
    {
        return array_values(array_map(static fn ($id): int => (int) $id, iterator_to_array($ids, false)));
    }

    public function test_the_rebuild_reaches_every_markets_products_while_one_market_is_in_force(): void
    {
        $this->theKuwaitiMarketIsInForce();

        $indexed = (new RebuildProductSearchIndex())->handle(app(ProductSearchIndexer::class));

        $this->assertSame(
            [self::SAUDI_PRODUCT, self::KUWAITI_PRODUCT],
            $this->idsIn(ProductSearchIndex::query()->distinct()->orderBy('product_id')->pluck('product_id')),
            'the rebuild left the index half built: it indexed only the market that happened to be in force',
        );
    }

    /**
     * The control, and without it the case above proves nothing: the market bound there really IS in force, and a query that consults
     * `StorefrontCatalog` in the same world answers ONE product. So the rebuild reaches both because it does not ask, not because there
     * was nothing to narrow.
     */
    public function test_the_bound_market_would_have_narrowed_a_query_that_asked(): void
    {
        $this->theKuwaitiMarketIsInForce();

        $this->assertSame('KW', StorefrontCatalog::country(), 'nothing is bound, so the case above binds nothing either');
        $this->assertSame(
            [self::KUWAITI_PRODUCT],
            $this->idsIn(StorefrontCatalog::restrict(Product::query())->orderBy('id')->pluck('id')),
            'the bound market narrows nothing here, so a rebuild reaching both products says nothing about whether it binds one',
        );
    }

    /** And the index really was empty before, so the case above is not reading rows somebody else wrote. */
    public function test_the_index_starts_empty_so_the_rebuild_is_what_filled_it(): void
    {
        $this->assertSame(0, ProductSearchIndex::query()->count());
    }
}
