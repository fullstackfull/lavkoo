<?php

namespace Tests\Feature\DirectSupply;

use App\Enums\DirectSupply\GoodsSource;
use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\DirectOrder;
use App\Models\OperationalCostEntry;
use App\Models\OperationalCostInvoice;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\SupplierBill;
use App\Models\SupplierBillShare;
use App\Services\DirectSupply\DirectDeliveries;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\MarginOfLines;
use App\Services\DirectSupply\SourcesOfLines;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\Fulfillment\Support\CurrencyRateSource;
use App\Services\OperationalCosts\Data\LayerReceipt;
use App\Services\OperationalCosts\InventoryCostLayerService;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeCurrencyRates;

/** 100 sold, 60 bought, 5 shipping, 10 to the marketplace and 4 to the creator leave 21, with each of them told once and not one unit in our stock. */
class WhatALineOfADirectSaleLeavesTest extends DirectSupplyTestCase
{
    public function test_a_hundred_less_sixty_five_ten_and_four_leaves_twenty_one(): void
    {
        (require collect(glob(database_path('migrations/*.php')))->first(static fn (string $file): bool => str_contains((string) file_get_contents($file), "Schema::create('profile_commission_lines'")))->up();
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('100');
        $sale->forceFill(['order_id' => 77])->save();
        DB::table('orders')->insert(['id' => 77, 'order_status' => 'delivered', 'payment_status' => 'paid', 'order_amount' => 100, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->recordCost(CostState::Actual, '10', CostComponent::MarketplaceCommission, with: ['subjectType' => 'channel_order', 'subjectId' => $sale->id, 'mappingId' => $sale->id, 'channel' => 'trendyol']);
        ProfileCommissionLine::query()->create([
            'order_id' => 77, 'order_details_id' => 1, 'profile_id' => 5, 'product_id' => 50, 'qty' => 1, 'rule_id' => 1, 'terms' => [], 'base_amount' => 100, 'amount' => 4, 'currency' => 'SAR',
            'is_trial' => false, 'status' => ProfileCommissionLine::APPROVED, 'judged_at' => now(),
        ]);

        $order = $this->requested($sale, $supplier);
        $this->assertSame([CostState::Estimated, '60.000000'], [$this->goods($sale)->state, $this->goods($sale)->amount], 'Until the bill comes the cost is an estimate, and no bill is made up for it.');
        $this->assertSame(0, OperationalCostInvoice::query()->count());
        $this->assertSame(['26.00', 'estimated'], $this->marginOf($sale));

        $deliveries = app(DirectDeliveries::class);
        $deliveries->tell($order->lines->sole(), DirectDeliveries::SHIPPED, '1', 'parcel-1', 'person', adminId: 1, trackingNumber: 'T-1');
        $deliveries->tell($order->lines->sole(), DirectDeliveries::DELIVERED, '1', 'parcel-1', 'person', adminId: 1);

        $bill = $this->bill($supplier, [['kind' => 'goods', 'quantity' => 1, 'unit_price' => 60], ['kind' => 'shipping', 'quantity' => 1, 'amount' => 5]]);
        [$goods, $shipping] = $bill->items()->orderBy('line_no')->get()->all();
        $bills = app(SupplierBills::class);
        $bills->divide($goods, [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->divideByCost($shipping, [$order->lines->sole()->id], adminId: 1);
        $bills->approve($bill, adminId: 1);
        $bills->approve($bill->fresh(), adminId: 1);

        $this->assertSame(['21.00', 'final'], $this->marginOf($sale));
        $margin = array_values(app(MarginOfLines::class)->of($this->sale($sale)))[0];
        $this->assertSame(['60.00', '5.00', '10.00', '4.00'], array_map(static fn (string $cost): string => $margin->cost($cost)->toDisplay(), ['supplier_cost', 'shipping', 'marketplace_commission', MarginOfLines::CREATOR]));
        $this->assertSame(1, OperationalCostInvoice::query()->count(), 'One bill of the supplier.');
        $this->assertSame(3, OperationalCostEntry::query()->where('is_effective', true)->where('external_order_mapping_id', $sale->id)->count(), 'The goods, the shipping and the commission: each once.');
        $this->assertNothingOfItLiesInOurStock();
    }

    public function test_the_same_thing_ten_times_is_one_thing(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('100');
        $order = $this->requested($sale, $supplier);
        $bill = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60]]);
        foreach (range(1, 10) as $time) {
            app(DirectOrders::class)->prepare($this->sale($sale), adminId: 1);
            app(DirectOrders::class)->sent($order, supplierNumber: null, adminId: 1);
            app(DirectDeliveries::class)->tell($order->lines->sole(), DirectDeliveries::SHIPPED, '1', 'parcel-1', 'person', adminId: 1);
            $this->assertSame($bill->id, $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60]])->id);
            $this->refresh($sale);
        }
        app(SupplierBills::class)->divide($bill->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        foreach (range(1, 10) as $time) {
            app(SupplierBills::class)->approve($bill->fresh(), adminId: 1);
            $this->refresh($sale);
        }

        $this->assertSame([1, 1, 1, 1], [DirectOrder::query()->count(), DB::table('direct_deliveries')->count(), OperationalCostInvoice::query()->count(), SupplierBillShare::query()->count()]);
        $this->assertSame([CostState::Actual, '60.000000'], [$this->goods($sale)->state, $this->goods($sale)->amount]);
        $this->assertSame(['40.00', 'final'], $this->marginOf($sale));
    }

    public function test_a_bill_for_part_of_the_units_leaves_the_rest_an_estimate(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('300');
        DB::table('external_order_lines')->update(['quantity' => 3]);
        $order = $this->requested($sale, $supplier, unitCost: '60');
        $this->assertSame('180.000000', $this->goods($sale)->amount);

        $bills = app(SupplierBills::class);
        $first = $this->bill($supplier, [['quantity' => 2, 'unit_price' => 62]], 'B-1');
        $bills->divide($first->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '2']], adminId: 1);
        $bills->approve($first, adminId: 1);
        $this->assertSame([CostState::Estimated, '184.000000'], [$this->goods($sale)->state, $this->goods($sale)->amount], 'Two at 62 from the bill, one at 60 still expected.');

        $second = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 63]], 'B-2');
        $bills->divide($second->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->approve($second, adminId: 1);
        $this->assertSame([CostState::Actual, '187.000000'], [$this->goods($sale)->state, $this->goods($sale)->amount]);

        $third = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 64]], 'B-3');
        $this->assertRefused('more_billed_than_ordered', fn () => $bills->divide($third->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1));
    }

    public function test_a_cost_nobody_said_is_unknown_and_not_nothing(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('100');
        $this->requested($sale, $supplier, unitCost: null);

        $this->assertSame([CostState::Missing, null, 'supplier_cost_unknown'], [$this->goods($sale)->state, $this->goods($sale)->amount, $this->goods($sale)->missing_reason]);
        $this->assertSame([null, 'unknown'], $this->marginOf($sale));
    }

    public function test_dinars_with_three_decimals_keep_the_last_of_them_and_the_rate_of_their_day(): void
    {
        $this->app->bind(CurrencyRateSource::class, fn () => new FakeCurrencyRates(['USD' => 1.0, 'SAR' => 3.75, 'KWD' => 0.3]));
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('100');
        $order = $this->requested($sale, $supplier, unitCost: '4.125', currency: 'KWD');
        $bill = $this->bill($supplier, [['quantity' => 1, 'unit_price' => '4.127']], with: ['currency' => 'KWD']);
        app(SupplierBills::class)->divide($bill->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        app(SupplierBills::class)->approve($bill, adminId: 1);

        $this->assertSame(['4.127000', 'KWD', '51.587500'], [$this->goods($sale)->amount, $this->goods($sale)->currency, $this->goods($sale)->base_amount]);

        $this->app->bind(CurrencyRateSource::class, fn () => new FakeCurrencyRates(['USD' => 1.0, 'SAR' => 3.75, 'KWD' => 0.5]));
        $this->refresh($sale);
        $this->assertSame('51.587500', $this->goods($sale)->base_amount, 'A later rate changes nothing that was booked.');
    }

    public function test_tax_nobody_decided_about_keeps_the_cost_from_being_final(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('100');
        $order = $this->requested($sale, $supplier);
        $bill = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60, 'tax_amount' => 9]]);
        $bills = app(SupplierBills::class);
        $bills->divide($bill->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->approve($bill, adminId: 1);
        $this->assertSame([CostState::Estimated, '60.000000'], [$this->goods($sale)->state, $this->goods($sale)->amount]);

        $kept = SupplierBill::query()->sole();
        $bills->decideTax($kept, SupplierBills::TAX_IS_A_COST, adminId: 1);
        $this->assertSame([CostState::Actual, '69.000000'], [$this->goods($sale)->state, $this->goods($sale)->amount]);
        $bills->decideTax($kept, SupplierBills::TAX_NOT_A_COST, adminId: 1);
        $this->assertSame([CostState::Actual, '60.000000'], [$this->goods($sale)->state, $this->goods($sale)->amount]);
    }

    public function test_a_shop_that_never_turned_it_on_asks_nothing_and_writes_nothing(): void
    {
        DB::table('business_settings')->whereIn('type', SupplySwitches::ALL)->delete();
        clearWebConfigCacheKeys();
        $sale = $this->channelSale('100');
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });
        $this->refresh($sale);

        $this->assertSame([], array_values(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'suppl') || str_contains($sql, 'direct_'))));
        $this->assertSame(0, DB::table('supply_sources')->count());
    }

    public function test_turned_off_again_a_line_that_was_given_to_a_supplier_keeps_their_cost(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('100');
        $this->requested($sale, $supplier);
        $this->turn(off: [SupplySwitches::SOURCES]);
        $this->refresh($sale);

        $this->assertSame(1, OperationalCostEntry::query()->where('is_effective', true)->whereIn('cost_component', ['cogs', 'supplier_cost'])->count(), 'Not a second cost from our own stock beside the supplier\'s.');
        $this->assertFalse(SupplySwitches::isOn(SupplySwitches::BILLS), 'Nothing of it is on without its ground.');
    }

    public function test_a_line_costed_from_our_stock_gives_it_back_when_a_supplier_sends_it(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $sale = $this->channelSale('100');
        $location = $this->stockLocation();
        app(InventoryCostLayerService::class)->receive(new LayerReceipt(
            locationId: $location->id, productId: 50, quantity: 5, unitCost: Money::of(30), currency: 'SAR', receivedAt: CarbonImmutable::parse('2026-11-01'), sourceType: 'purchase_invoice', identity: 'x',
        ));
        DB::table('external_order_lines')->update(['inventory_location_id' => $location->id]);
        $this->refresh($sale);
        $this->requested($sale, $supplier);

        $this->assertSame(5, (int) DB::table('inventory_cost_layers')->sum('quantity_remaining'));
        $this->assertSame('60.000000', $this->goods($sale)->amount);
        $this->assertSame(['40.00', 'estimated'], $this->marginOf($sale));
    }
}
