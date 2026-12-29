<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Goods are called in the language of who reads the panel, on the pages of a shop as on those of the platform. A shop that works in Arabic read the English name its goods were first
 * written in on its orders, its lists and its reports, while its customers read the Arabic one.
 */
final class ThePanelsCallGoodsAsTheirReaderDoesTest extends TestCase
{
    use BuildsCodeScopeCatalog, BuildsProductCatalog, RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->addStorefrontCountryColumn();
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Saudi riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => 1]);
        DB::table('business_settings')->insert([['type' => 'system_default_currency', 'value' => '1'], ['type' => 'decimal_point_settings', 'value' => '2'], ['type' => 'currency_symbol_position', 'value' => 'left']]);
        DB::table('shops')->insert(['id' => 1, 'author_type' => 'admin', 'name' => 'In-house']);
        Cache::flush();
        $this->insertProduct(id: 1, name: 'Rose cream');
        DB::table('translations')->insert(['translationable_type' => Product::class, 'translationable_id' => 1, 'locale' => 'sa', 'key' => 'name', 'value' => 'كريم الورد']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> a view, and the variable that carries its goods */
    public static function lists(): array
    {
        return [
            'what a shop adds to an order' => ['vendor-views.order.partials._search-product', 'products'],
            'what a shop puts on clearance' => ['vendor-views.promotion.clearance-sale.partials._search-product', 'products'],
            'what the reviews of a shop are about' => ['vendor-views.partials._search-product', 'products'],
            'what the platform adds to an order' => ['admin-views.order.partials._search-product', 'products'],
            'what the platform puts on clearance' => ['admin-views.deal.clearance-sale.partials._search-product', 'products'],
            'what the platform offers' => ['admin-views.partials._search-product', 'products'],
        ];
    }

    #[DataProvider('lists')]
    public function test_a_list_is_in_the_language_of_its_reader(string $view, string $variable): void
    {
        foreach (['sa' => ['كريم الورد', 'Rose cream'], 'en' => ['Rose cream', 'كريم الورد']] as $language => [$isCalled, $isNotCalled]) {
            $this->withSession(['local' => $language]);
            $list = view($view, [$variable => Product::withoutGlobalScopes()->get(), 'orderId' => 7, 'order' => (new Order())->forceFill(['id' => 7]), 'clearanceConfig' => null])->render();

            self::assertStringContainsString($isCalled, $list);
            self::assertStringNotContainsString($isNotCalled, $list);
        }
    }

    public function test_the_receipt_of_an_order_keeps_the_name_that_was_sold_where_the_product_is_gone(): void
    {
        $this->withSession(['local' => 'sa']);
        $sold = static fn (?Product $still): OrderDetail => (new OrderDetail())->forceFill(['qty' => 1, 'price' => 10, 'discount' => 0, 'product_details' => json_encode(['name' => 'Rose cream'])])
            ->setRelation('productAllStatus', $still);
        $order = (new Order())->forceFill(['id' => 7, 'payment_status' => 'paid'])->setRelation('details', collect([$sold(Product::withoutGlobalScopes()->first()), $sold(null)]));
        $lines = preg_replace('/^.*?(<ul class="k-packs__lines">.*?<\/ul>).*$/s', '$1', file_get_contents(resource_path('views/vendor-views/order/partials/details/_receipt.blade.php')));

        $receipt = Blade::render($lines, ['order' => $order]);

        preg_match_all('/<li>\s*<span><bdi>(.*?)<\/bdi>/', $receipt, $names);
        self::assertSame(['كريم الورد', 'Rose cream'], $names[1]);
    }
}
