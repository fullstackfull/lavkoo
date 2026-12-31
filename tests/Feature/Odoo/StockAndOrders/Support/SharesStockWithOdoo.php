<?php

namespace Tests\Feature\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooStockPlace;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Stock\FiguresFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaceDesk;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\SalesChannels\Support\ChannelOperations;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsRemoteOrders;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsStockPools;
use Tests\Support\CreatesChannelAccounts;

/** A shop with a shelf of its own, an Odoo with a warehouse, and ten units of one product in both. */
trait SharesStockWithOdoo
{
    use BuildsRemoteOrders;
    use BuildsSalesChannelSchema;
    use BuildsStockPools;
    use CreatesChannelAccounts;

    protected const PRODUCT = 50;

    protected const REMOTE_PRODUCT = 500;

    protected const STOCK = 8;

    protected const CUSTOMERS = 9;

    protected const DAMAGED = 10;

    protected OdooInMemory $odoo;

    protected OdooScope $scope;

    protected function shareStockWithOdoo(): void
    {
        $this->buildSalesChannelSchema();
        Schema::table('order_details', static function (Blueprint $table): void {
            $table->boolean('is_stock_decreased')->default(true);
        });
        (require database_path('migrations/2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo.php'))->up();
        config(['sales_channels.enabled' => true, 'sales_channels.external_writes_enabled' => true]);
        Http::preventStrayRequests();
        Cache::flush();
        ChannelOperations::flush();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00 UTC'));

        $this->odoo = (new OdooInMemory())->bind();
        $this->scope = $this->odoo->scopes[1] = new OdooScope(id: 1, installation: 'shop-a', accountId: 3, database: 'books', companyId: 1);
        $this->odoo->directions = [OdooDomain::Stock->value => SyncDirection::Both];
        $this->odoo->add('stock.location', ['usage' => 'view', 'location_id' => false], 7);
        $this->odoo->add('stock.location', ['usage' => 'internal', 'location_id' => 7], self::STOCK);
        $this->odoo->add('stock.location', ['usage' => 'customer', 'location_id' => false], self::CUSTOMERS);
        $this->odoo->add('stock.location', ['usage' => 'internal', 'location_id' => self::STOCK], self::DAMAGED);

        $this->storeProduct(self::PRODUCT, provider: null, stock: 10);
        $this->tieProduct(self::PRODUCT, self::REMOTE_PRODUCT);
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 10);
    }

    protected function tieProduct(int $productId, int $remoteId, string $variant = '', ?OdooScope $scope = null): void
    {
        $this->odoo->tie($scope ?? $this->scope, Refs::product(id: $productId, variant: $variant), new RemoteRef(model: Refs::PRODUCT, id: $remoteId));
    }

    protected function openPlace(array $values = [], ?int $locationId = null): OdooStockPlace
    {
        $desk = app(StockPlaceDesk::class);
        $place = $desk->open($desk->save(locationId: $locationId ?? $this->ownLocation()->id, values: $values + $this->decided()));
        app(FiguresFromOdoo::class)->refresh(scope: $this->odoo->scopes[$place->scope_id], place: $place);

        return $place;
    }

    protected function decided(): array
    {
        return [
            'scope_id' => 1, 'remote_location_id' => self::STOCK, 'remote_unfit_location_id' => self::DAMAGED, 'remote_customer_location_id' => self::CUSTOMERS, 'remote_delivery_type_id' => 2, 'remote_receipt_type_id' => 1,
            'balance_owner' => KeptBy::Odoo, 'hold_owner' => KeptBy::Odoo, 'shipping_owner' => KeptBy::Odoo, 'receiving_owner' => KeptBy::Odoo, 'sharing' => StockSharing::OwnLocation, 'longest_age_minutes' => 60,
        ];
    }

    /** An order as the store leaves it behind: its line, and its units off the store's number. */
    protected function sell(int $orderId, int $units, int $productId = self::PRODUCT, string $variant = ''): int
    {
        DB::table('orders')->insert(['id' => $orderId, 'customer_id' => 1, 'order_status' => 'confirmed', 'payment_status' => 'paid', 'order_amount' => 10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_details')->insert(['order_id' => $orderId, 'product_id' => $productId, 'qty' => $units, 'price' => 10, 'variant' => $variant, 'is_stock_decreased' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('products')->where('id', $productId)->decrement('current_stock', $units);

        return $orderId;
    }

    /** The same order in Odoo, confirmed there. @return array{0: int, 1: int} the sale and its delivery */
    protected function sellInOdoo(int $units, ?LocalRef $of = null, int $product = self::REMOTE_PRODUCT, ?OdooScope $scope = null): array
    {
        $sale = $this->odoo->add('sale.order', ['state' => 'draft', 'name' => 'S1', 'locked' => false]);
        $this->odoo->add('sale.order.line', ['order_id' => $sale, 'product_id' => $product, 'product_uom_qty' => $units, 'price_unit' => 10]);
        if ($of !== null) {
            $this->odoo->tie($scope ?? $this->scope, $of, new RemoteRef(model: Refs::SALE, id: $sale));
        }

        return [$sale, $this->odoo->confirmSale(saleId: $sale, from: self::STOCK, to: self::CUSTOMERS)];
    }

    protected function hear(OdooStockPlace $place): array
    {
        return app(FiguresFromOdoo::class)->refresh(scope: $this->odoo->scopes[$place->scope_id], place: $place);
    }

    protected function inTheStore(int $productId = self::PRODUCT): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('current_stock');
    }
}
