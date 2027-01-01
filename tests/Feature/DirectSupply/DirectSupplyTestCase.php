<?php

namespace Tests\Feature\DirectSupply;

use App\Enums\DirectSupply\GoodsSource;
use App\Enums\OperationalCosts\CostComponent;
use App\Models\BusinessSetting;
use App\Models\DirectOrder;
use App\Models\ExternalOrderLine;
use App\Models\ExternalOrderMapping;
use App\Models\OperationalCostEntry;
use App\Models\OperationalCostInvoice;
use App\Models\Supplier;
use App\Models\SupplyAgreement;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\MarginOfLines;
use App\Services\DirectSupply\SourcesOfLines;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\SupplyAgreements;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\Fulfillment\Support\CurrencyRateSource;
use App\Services\OperationalCosts\Sales\SaleCostService;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleDocumentReader;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsPlatformProcurementSchema;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\CreatesOperationalCostData;
use Tests\Support\FakeCurrencyRates;
use Tests\TestCase;

/** A shop with suppliers who send goods straight to customers, and all the switches of it on. Every figure is made up by hand and worked out on paper. */
abstract class DirectSupplyTestCase extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsPlatformProcurementSchema;
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;
    use CreatesOperationalCostData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        $this->buildPlatformProcurementSchema();
        $this->buildAuditLogTable();
        (require database_path('migrations/2027_07_05_100000_create_goods_sent_by_the_supplier.php'))->up();
        $this->app->bind(CurrencyRateSource::class, fn () => new FakeCurrencyRates());
        config(['operational_costs.base_currency' => 'SAR', 'fulfillment.currency' => 'SAR', 'operational_costs.enabled' => true]);
        Http::preventStrayRequests();
        $this->turn(on: SupplySwitches::ALL);
    }

    /** @param list<string> $on @param list<string> $off */
    protected function turn(array $on = [], array $off = []): void
    {
        foreach ([...array_fill_keys($on, '1'), ...array_fill_keys($off, '0')] as $switch => $value) {
            BusinessSetting::updateOrCreate(['type' => $switch], ['value' => $value]);
        }
        clearWebConfigCacheKeys();
    }

    /** @param array<string, mixed> $with */
    protected function agreement(Supplier $supplier, array $with = []): SupplyAgreement
    {
        $agreements = app(SupplyAgreements::class);

        return $agreements->approve($agreements->draft($with + ['supplier_id' => $supplier->id, 'role' => 'buys_and_sells', 'starts_on' => '2026-01-01'], adminId: 1), adminId: 2);
    }

    protected function sale(ExternalOrderMapping $mapping): SaleDocument
    {
        return app(SaleDocumentReader::class)->forChannelOrder(mappingId: $mapping->id);
    }

    protected function addLine(ExternalOrderMapping $mapping, int $productId, string $total, int $quantity = 1): ExternalOrderLine
    {
        return ExternalOrderLine::create([
            'mapping_id' => $mapping->id, 'external_line_id' => 'X' . $mapping->id . '-' . $productId, 'sku' => 'SKU-' . $productId, 'product_id' => $productId, 'quantity' => $quantity,
            'quantity_cancelled' => 0, 'line_total' => $total, 'discount_total' => '0', 'tax_total' => '0', 'currency' => 'SAR', 'status' => 'open',
        ]);
    }

    /** The one line of a sale, given to a supplier, asked for and sent. */
    protected function requested(ExternalOrderMapping $mapping, Supplier $supplier, ?string $unitCost = '60', ?string $currency = null): DirectOrder
    {
        $sale = $this->sale($mapping);
        $costs = [];
        foreach ($sale->lines as $line) {
            app(SourcesOfLines::class)->say($sale, $line, GoodsSource::SupplierDirect, $supplier->id, adminId: 1);
            $costs[$line->targetType . ':' . $line->targetId] = $unitCost;
        }
        $order = app(DirectOrders::class)->prepare($sale, adminId: 1, unitCosts: $costs, currency: $currency)->sole();

        return app(DirectOrders::class)->sent($order, supplierNumber: 'SUP-' . $order->id, adminId: 1)->load('lines');
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $with
     */
    protected function bill(Supplier $supplier, array $items, string $number = 'B-1', array $with = []): OperationalCostInvoice
    {
        return app(SupplierBills::class)->receive($with + ['supplier_id' => $supplier->id, 'invoice_number' => $number, 'invoice_date' => '2026-11-20', 'currency' => 'SAR'], $items, adminId: 1)->invoice;
    }

    protected function goods(ExternalOrderMapping $mapping): OperationalCostEntry
    {
        return OperationalCostEntry::query()->where('external_order_mapping_id', $mapping->id)->where('cost_component', CostComponent::SupplierCost->value)->where('is_effective', true)->sole();
    }

    protected function refresh(ExternalOrderMapping $mapping): void
    {
        app(SaleCostService::class)->refresh($this->sale($mapping));
    }

    /** @return array{0: ?string, 1: string} what the first line of a sale left over, and how sure that is */
    protected function marginOf(ExternalOrderMapping $mapping): array
    {
        $margin = array_values(app(MarginOfLines::class)->of($this->sale($mapping)))[0];

        return [$margin->margin()?->toDisplay(), $margin->state()];
    }

    protected function assertRefused(string $why, Closure $work): void
    {
        try {
            $work();
            $this->fail("It was not refused; '{$why}' was expected.");
        } catch (SupplyRefusal $refusal) {
            $this->assertSame($why, $refusal->why);
        }
    }

    protected function assertNothingOfItLiesInOurStock(): void
    {
        foreach (['inventory_cost_layers', 'inventory_cost_consumptions', 'stock_movements', 'purchase_orders', 'purchase_order_items', 'warehouse_stock'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "Goods a supplier sent straight to the customer left a row in {$table}.");
        }
    }
}
