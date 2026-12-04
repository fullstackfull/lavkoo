<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * The EDIT half of K-04's criterion: a product edited from the seller app is still saved in the market it belongs to, and never in
 * the table default.
 *
 * `SellerAppProductMarketTest` asserts the ADD half, where the market is chosen. Editing is the half that was called a design
 * no-op and left as a claim: an edit names no market, so the product is meant to keep its own. A no-op is exactly the kind of
 * thing that stops being one without anybody noticing, and there are two ways for it to go wrong, neither of them loud. The
 * `products.storefront_country` column defaults to `SA`, so an update that rebuilt the row rather than changing it would move
 * every Emirates and Kuwaiti product of every shop into Saudi Arabia, silently, on the next edit of a price. And the market is a
 * field a client can send: `storefront` is what `SellerMarketScope` reads from a request body, so an edit that merged the body
 * into the row would let a seller move a product between markets through a screen that is not about markets at all.
 *
 * Driven over the real `PUT /api/v3/seller/products/update/{id}` with a real bearer token, so `seller_api_auth`, `seller_market`
 * and `seller_can:products.manage` all run. What is asserted is the row the real update left behind.
 */
class SellerAppProductEditKeepsItsMarketTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    /** What the products column gives a row that nobody chose a market for. */
    private const TABLE_DEFAULT = 'SA';

    private const PRODUCT = 9001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheDigitalCatalogueTables();
        $this->giveProductsTheColumnsOnlyTheEditWrites();
    }

    /**
     * The two SEO columns `updateProduct` writes and `add_new` does not, so the shared world does not carry them. Added here
     * rather than in the shared trait, which other tests of the add path read.
     */
    private function giveProductsTheColumnsOnlyTheEditWrites(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('meta_title')->nullable();
            $table->text('meta_description')->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_an_edit_leaves_the_product_in_the_market_it_belongs_to(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: 'AE', stock: 5, unitPrice: 10);

        $edited = $this->editTheProduct(['unit_price' => 12]);

        $this->assertNotSame(403, $edited->status(), 'a seller editing a product in their own market is not refused');
        $this->assertSame(
            12.0,
            $this->priceOfTheProduct(),
            'the edit went through: without this the market assertions below would hold of a product nothing had touched',
        );
        $this->assertSame('AE', $this->marketOfTheProduct(), 'the edit leaves the product where it was');
        $this->assertNotSame(self::TABLE_DEFAULT, $this->marketOfTheProduct(), 'and does not move it into the table default');
    }

    public function test_the_market_named_in_the_body_of_an_edit_moves_nothing(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');
        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: 'AE', stock: 5, unitPrice: 10);

        $this->editTheProduct(['unit_price' => 12, 'storefront' => 'KW', 'storefront_country' => 'KW']);

        $this->assertSame(12.0, $this->priceOfTheProduct(), 'the edit went through, so the market assertion is not vacuous');
        $this->assertSame(
            'AE',
            $this->marketOfTheProduct(),
            'a market named in the body of an edit moves no product: the edit screen is not where a market is chosen',
        );
    }

    public function test_the_market_named_in_the_header_of_an_edit_moves_nothing(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');
        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: 'AE', stock: 5, unitPrice: 10);

        $this->editTheProduct(['unit_price' => 12], market: 'KW');

        $this->assertSame(12.0, $this->priceOfTheProduct(), 'the edit went through, so the market assertion is not vacuous');
        $this->assertSame(
            'AE',
            $this->marketOfTheProduct(),
            'the header says which market the app is working in, not which market a product is moved to',
        );
    }

    public function test_an_edit_of_a_product_outside_the_grant_changes_nothing_at_all(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: self::UNGRANTED_MARKET, stock: 5, unitPrice: 10);

        $refused = $this->editTheProduct(['unit_price' => 12]);

        // 404 and not 403: the header named no market, so nothing is refused at the gate -- the product is narrowed out of the
        // seller's own rows by `seller_market`, which is how a row outside the grant is meant to disappear rather than announce
        // that it exists.
        $this->assertSame(404, $refused->status(), 'a product of a market the token was not granted is not editable');
        $this->assertSame('product', $refused->json('errors.0.code'), 'and the row is not found rather than reported');
        $this->assertSame(self::UNGRANTED_MARKET, $this->marketOfTheProduct(), 'and the row it could not edit is untouched');
        $this->assertSame(10.0, $this->priceOfTheProduct(), 'including its price');
    }

    /**
     * The teeth of the four cases above, and the guard that keeps them meaningful. They assert that the market did not move,
     * which is what a route that merely never writes the column answers -- and what a route that wrote the RIGHT market would
     * answer too, so on its own it does not say which of the two is true. This reads the statements the edit ran and asserts the
     * column is in none of them: the edit does not decide a product's market, it leaves it alone. Add
     * `storefront_country` to `updateProduct`'s write for any reason and this case is the one that says so.
     */
    public function test_an_edit_names_the_market_column_in_no_statement_it_runs(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');
        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: 'AE', stock: 5, unitPrice: 10);

        $written = [];
        DB::listen(function ($query) use (&$written): void {
            if (stripos($query->sql, 'update') === 0 && stripos($query->sql, 'storefront_country') !== false) {
                $written[] = $query->sql;
            }
        });

        $this->editTheProduct(['unit_price' => 12, 'storefront' => 'KW']);

        $this->assertSame(12.0, $this->priceOfTheProduct(), 'the edit went through, so there were statements to read');
        $this->assertSame([], $written, 'no statement of the edit writes the market column');
    }

    public function test_the_switch_being_off_edits_exactly_what_it_always_edited(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->insertSellerProduct(id: self::PRODUCT, sellerId: self::SELLER, market: 'AE', stock: 5, unitPrice: 10);

        $edited = $this->editTheProduct(['unit_price' => 12]);

        $this->assertNotSame(403, $edited->status(), 'a grant nobody reads refuses nothing');
        $this->assertSame(12.0, $this->priceOfTheProduct(), 'the edit went through, exactly as it did before markets existed');
        $this->assertSame('AE', $this->marketOfTheProduct(), 'and a grant nobody reads moves no product');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function editTheProduct(array $overrides = [], ?string $market = null): \Illuminate\Testing\TestResponse
    {
        // The edit screen posts its images as records and not as names, which is the shape `updateProduct` decodes.
        $body = $this->addProductBody($overrides + [
            'code' => 'CODE' . self::PRODUCT,
            'images' => json_encode([['image_name' => 'product.webp', 'storage' => 'public']]),
        ]);

        $headers = [
            'Authorization' => 'Bearer ' . self::SELLER_TOKEN,
            'Accept' => 'application/json',
        ];

        if ($market !== null) {
            $headers[StorefrontResolver::HEADER] = $market;
        }

        return $this->withHeaders($headers)->json('put', '/api/v3/seller/products/update/' . self::PRODUCT, $body);
    }

    private function marketOfTheProduct(): ?string
    {
        $market = DB::table('products')->where('id', self::PRODUCT)->value('storefront_country');

        return $market === null ? null : (string) $market;
    }

    /** Read as a float, because the two engines print a decimal column differently and the figure is what matters. */
    private function priceOfTheProduct(): ?float
    {
        $price = DB::table('products')->where('id', self::PRODUCT)->value('unit_price');

        return $price === null ? null : (float) $price;
    }
}
