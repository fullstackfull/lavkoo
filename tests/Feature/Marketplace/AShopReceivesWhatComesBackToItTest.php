<?php

namespace Tests\Feature\Marketplace;

use App\Models\ReturnShipment;
use App\Services\Marketplace\GoodsThatCameBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;

/** A shop that has only the web panel receives what a rider brought back on the page of the order. */
class AShopReceivesWhatComesBackToItTest extends ApiAddressTestCase
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use TeachesSqliteTheDateFunctionsOfMysql;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const PRODUCT = 1;

    private const SHOP = 1;

    private const ANOTHER_SHOP = 2;

    private object $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildOrderCurrencySurfaceWorld();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        foreach (['return_shipments', 'stock_movements'] as $table) {
            if (!Schema::hasTable($table)) {
                (require glob(database_path('*/*_create_' . $table . '_table.php'))[0])->up();
            }
        }

        $this->order = $this->placeOrderFrom(country: 'SA', productId: self::PRODUCT);
        $this->sellTheOrderToTheVendor(order: $this->order, vendorId: self::SHOP);
    }

    private function onItsWayBack(array $with = []): ReturnShipment
    {
        $line = DB::table('order_details')->where('order_id', $this->order->id)->first();

        return ReturnShipment::create($with + [
            'reference' => 'RMA-' . (ReturnShipment::count() + 1), 'order_id' => $this->order->id, 'order_details_id' => $line->id, 'product_id' => $line->product_id,
            'seller_id' => self::SHOP, 'qty' => 1, 'restock' => false, 'status' => ReturnShipment::STATUS_AUTHORIZED, 'created_by_type' => GoodsThatCameBack::OPENED_BY,
        ]);
    }

    private function shelf(): int
    {
        return (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock');
    }

    private function thePage(): string
    {
        return (string) $this->get(route('vendor.orders.details', ['id' => $this->order->id]))->assertOk()->getContent();
    }

    public function test_the_page_of_the_order_offers_the_place_to_receive_and_says_afterwards_where_the_goods_are(): void
    {
        $this->openTheVendorPanel(vendorId: self::SHOP);
        $this->assertStringNotContainsString('k-order__returning', $this->thePage());

        $return = $this->onItsWayBack();
        $door = route('vendor.orders.returned-goods.receive', $return->id);
        $page = $this->thePage();
        $this->assertStringContainsString('action="' . $door . '"', $page);
        $this->assertStringContainsString('With whoever carried it', html_entity_decode($page));
        $this->assertMatchesRegularExpression('/<select name="is_fit_for_sale"[^>]*required/', $page);

        $before = $this->shelf();
        $this->post($door)->assertRedirect();
        $this->assertTrue($return->fresh()->isOpen(), 'nothing is assumed of the goods');

        $this->post($door, ['is_fit_for_sale' => '1', 'note' => 'whole'])->assertRedirect();
        $this->assertSame([ReturnShipment::STATUS_RESTOCKED, 'whole', $before + 1], [$return->fresh()->status, $return->fresh()->note, $this->shelf()]);

        $this->post($door, ['is_fit_for_sale' => '1'])->assertRedirect();
        $this->assertSame($before + 1, $this->shelf(), 'goods come once');
        $this->assertStringNotContainsString($door, $this->thePage());
    }

    public function test_goods_that_may_not_be_sold_stay_off_the_shelf(): void
    {
        $return = $this->onItsWayBack();
        $before = $this->shelf();

        $this->openTheVendorPanel(vendorId: self::SHOP)->post(route('vendor.orders.returned-goods.receive', $return->id), ['is_fit_for_sale' => '0']);

        $this->assertSame([ReturnShipment::STATUS_RECEIVED, $before], [$return->fresh()->status, $this->shelf()]);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>}> what the return carries, and whose the order is */
    public static function returnsOfOthers(): array
    {
        return [
            'of another shop' => [['seller_id' => self::ANOTHER_SHOP], ['seller_id' => self::ANOTHER_SHOP]],
            'of the platform itself, under the same number' => [[], ['seller_is' => 'admin']],
            'of an order that is not the shops' => [[], ['seller_id' => self::ANOTHER_SHOP]],
        ];
    }

    #[DataProvider('returnsOfOthers')]
    public function test_a_shop_receives_nothing_of_anybody_else(array $return, array $order): void
    {
        $return = $this->onItsWayBack($return);
        DB::table('orders')->where('id', $this->order->id)->update($order);
        $before = $this->shelf();

        $this->openTheVendorPanel(vendorId: self::SHOP)->post(route('vendor.orders.returned-goods.receive', $return->id), ['is_fit_for_sale' => '1'])->assertRedirect();

        $this->assertTrue($return->fresh()->isOpen());
        $this->assertSame($before, $this->shelf());
    }
}
