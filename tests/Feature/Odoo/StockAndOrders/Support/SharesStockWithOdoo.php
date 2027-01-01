<?php

namespace Tests\Feature\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\SyncDirection;
use App\Models\OdooStockPlace;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\Scopes;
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
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsRemoteOrders;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsStockPools;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\Odoo\OpensOdooScopes;

/** A shop with a shelf of its own, an Odoo with a warehouse, and ten units of one product in both. */
trait SharesStockWithOdoo
{
    use BuildsOdooWorld;
    use BuildsRemoteOrders;
    use BuildsSalesChannelSchema;
    use BuildsStockPools;
    use CreatesChannelAccounts;
    use OpensOdooScopes;

    protected const PRODUCT = 50;

    protected const REMOTE_PRODUCT = 500;

    protected const STOCK = 8;

    protected const CUSTOMERS = 9;

    protected const DAMAGED = 10;

    protected OdooOfAWarehouse $odoo;

    protected OdooScope $scope;

    protected function prepareTheShop(): void
    {
        if (!Schema::hasTable('sales_channel_accounts')) {
            $this->buildSalesChannelSchema();
        }
        Schema::table('order_details', static function (Blueprint $table): void {
            $table->boolean('is_stock_decreased')->default(true);
        });
        (require database_path('migrations/2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo.php'))->up();
        (require database_path('migrations/2027_07_03_100100_name_the_payment_odoo_keeps_units_for.php'))->up();
        config(['sales_channels.enabled' => true, 'sales_channels.external_writes_enabled' => true]);
        Cache::flush();
        ChannelOperations::flush();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
    }

    protected function shareStockWithOdoo(): void
    {
        $this->prepareTheShop();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00 UTC'));
        $this->odoo = (new OdooOfAWarehouse(self::ODOO_HOST))->listen();
        $this->odoo->put('stock.location', ['usage' => 'view'], 7);
        $this->odoo->put('stock.location', ['usage' => 'internal', 'location_id' => 7], self::STOCK);
        $this->odoo->put('stock.location', ['usage' => 'customer'], self::CUSTOMERS);
        $this->odoo->put('stock.location', ['usage' => 'internal', 'location_id' => self::STOCK], self::DAMAGED);
        $this->odoo->put('stock.picking.type', ['name' => 'Receipts', 'return_picking_type_id' => 2], 1);
        $this->odoo->put('stock.picking.type', ['name' => 'Delivery Orders', 'return_picking_type_id' => 1], 2);
        $this->scope = $this->openOdooScope(account: $this->odooEngineConnection(transport: OdooTransport::Json2));
        $this->setOdooPolicy($this->scope, OdooDomain::Stock, SyncDirection::Both);

        $this->storeProduct(self::PRODUCT, provider: null, stock: 10);
        $this->tieProduct(self::PRODUCT, self::REMOTE_PRODUCT);
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 10);
    }

    protected function tieProduct(int $productId, int $remoteId, string $variant = '', ?OdooScope $scope = null): void
    {
        app(LinkBook::class)->tie($scope ?? $this->scope, Refs::product(id: $productId, variant: $variant), new RemoteRef(model: Refs::PRODUCT, id: $remoteId));
    }

    protected function openPlace(array $values = [], ?int $locationId = null): OdooStockPlace
    {
        $desk = app(StockPlaceDesk::class);
        $place = $desk->open($desk->save(locationId: $locationId ?? $this->ownLocation()->id, values: $values + $this->decided()));
        app(FiguresFromOdoo::class)->refresh(scope: app(Scopes::class)->byId($place->scope_id), place: $place);

        return $place;
    }

    protected function decided(): array
    {
        return [
            'scope_id' => $this->scope->id, 'remote_location_id' => self::STOCK, 'remote_unfit_location_id' => self::DAMAGED, 'remote_customer_location_id' => self::CUSTOMERS, 'remote_delivery_type_id' => 2, 'remote_receipt_type_id' => 1,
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
        $sale = $this->odoo->newSale(lines: [['product_id' => $product, 'product_uom_qty' => $units, 'price_unit' => 10]]);
        if ($of !== null) {
            app(LinkBook::class)->tie($scope ?? $this->scope, $of, new RemoteRef(model: Refs::SALE, id: $sale));
        }
        $this->odoo->confirmSale($sale);

        return [$sale, $this->odoo->pickingOf($sale)];
    }

    protected function hear(OdooStockPlace $place): array
    {
        return app(FiguresFromOdoo::class)->refresh(scope: app(Scopes::class)->byId($place->scope_id), place: $place);
    }

    protected function inTheStore(int $productId = self::PRODUCT): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('current_stock');
    }
}
