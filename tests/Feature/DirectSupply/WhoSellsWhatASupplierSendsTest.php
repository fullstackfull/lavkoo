<?php

namespace Tests\Feature\DirectSupply;

use App\Enums\DirectSupply\GoodsSource;
use App\Models\DirectOrder;
use App\Models\SupplySource;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\SourcesOfLines;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\SupplyAgreements;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\OperationalCosts\Data\LayerReceipt;
use App\Services\OperationalCosts\InventoryCostLayerService;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The agreement says whether the shop buys and sells or only mediates, by contract, channel and time; and one sale can come from three places. */
class WhoSellsWhatASupplierSendsTest extends DirectSupplyTestCase
{
    public function test_an_order_from_our_shelf_and_two_suppliers_takes_only_its_own_line_from_our_stock(): void
    {
        [$one, $two] = [$this->supplier('One'), $this->supplier('Two')];
        $this->agreement($one);
        $this->agreement($two);
        $location = $this->stockLocation();
        app(InventoryCostLayerService::class)->receive(new LayerReceipt(
            locationId: $location->id, productId: 50, quantity: 5, unitCost: Money::of(30), currency: 'SAR', receivedAt: CarbonImmutable::parse('2026-11-01'), sourceType: 'purchase_invoice', identity: 'x',
        ));
        $mapping = $this->channelSale('100');
        $this->addLine($mapping, 51, '80');
        $this->addLine($mapping, 52, '20', quantity: 2);
        DB::table('external_order_lines')->where('product_id', 50)->update(['inventory_location_id' => $location->id]);
        $sale = $this->sale($mapping);
        $sources = app(SourcesOfLines::class);
        $sources->say($sale, $sale->lines[0], GoodsSource::OwnWarehouse, null, adminId: 1);
        $sources->say($sale, $sale->lines[1], GoodsSource::SupplierDirect, $one->id, adminId: 1);
        $sources->say($sale, $sale->lines[2], GoodsSource::SupplierDirect, $two->id, adminId: 1);
        $orders = app(DirectOrders::class);
        foreach (range(1, 3) as $time) {
            $orders->prepare($sale, adminId: 1, unitCosts: ['channel_order_line:' . $sale->lines[1]->targetId => '40', 'channel_order_line:' . $sale->lines[2]->targetId => '6']);
        }

        $this->assertSame([[$one->id, '1.000000'], [$two->id, '2.000000']], DirectOrder::query()->with('lines')->orderBy('id')->get()->map(static fn (DirectOrder $order): array => [$order->supplier_id, $order->lines->sole()->quantity])->all());
        $this->assertSame(1, DB::table('inventory_cost_consumptions')->count());
        $this->assertSame([4, 1], [(int) DB::table('inventory_cost_layers')->sum('quantity_remaining'), DB::table('inventory_cost_layers')->count()]);
        $this->assertSame(['30.000000', '40.000000', '12.000000'], DB::table('operational_cost_entries')->where('is_effective', true)->orderBy('subject_id')->pluck('amount')->map(static fn ($amount): string => Money::of($amount)->toStorage())->all());
    }

    public function test_what_the_shop_only_mediates_is_no_purchase_and_leaves_its_commission(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier, ['role' => 'mediates', 'commission_percent' => '12.5', 'contract_ref' => 'M-7']);
        $mapping = $this->channelSale('100');
        $order = $this->requested($mapping, $supplier, unitCost: null);

        $this->assertSame(['mediates', '12.5000'], [$order->role, SupplySource::query()->sole()->commission_percent]);
        $this->assertSame(['12.50', 'estimated'], $this->marginOf($mapping));
        $bill = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60]]);
        $this->assertRefused('goods_were_only_mediated', fn () => app(SupplierBills::class)->divide($bill->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1));
        $this->assertNothingOfItLiesInOurStock();
    }

    public function test_the_agreement_that_says_most_answers_and_two_that_say_as_much_do_not(): void
    {
        $supplier = $this->supplier();
        $agreements = app(SupplyAgreements::class);
        $general = $this->agreement($supplier);
        $ofTrendyol = $this->agreement($supplier, ['sales_channel' => 'trendyol', 'role' => 'mediates', 'commission_percent' => 10]);
        $sale = $this->sale($this->channelSale('100'));
        $this->assertSame($ofTrendyol->id, $agreements->answering($sale, $supplier->id)->id);
        $this->assertSame($general->id, $agreements->answering($this->sale($this->channelSale('100', 'amazon')), $supplier->id)->id);

        $this->agreement($supplier, ['account_id' => $sale->accountId]);
        $this->assertRefused('two_agreements_answer', fn () => $agreements->answering($sale, $supplier->id));
    }

    public function test_an_agreement_speaks_only_in_its_days_once_another_person_approved_it_and_never_twice(): void
    {
        $supplier = $this->supplier();
        $agreements = app(SupplyAgreements::class);
        $sale = $this->sale($this->channelSale('100'));
        $draft = $agreements->draft(['supplier_id' => $supplier->id, 'role' => 'buys_and_sells', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-04'], adminId: 1);
        $this->assertNull($agreements->answering($sale, $supplier->id));
        DB::table('admins')->insert(['id' => 30, 'name' => 'Second', 'email' => 'third@example.test', 'status' => 1]);
        $this->assertRefused('another_person_approves', fn () => $agreements->approve($draft, adminId: 1));
        $agreements->approve($draft, adminId: 2);
        $this->assertNull($agreements->answering($sale, $supplier->id), 'It ended on the day before the sale.');

        $overlapping = $agreements->draft(['supplier_id' => $supplier->id, 'role' => 'mediates', 'commission_percent' => 5, 'starts_on' => '2026-11-04'], adminId: 1);
        $this->assertRefused('agreements_overlap', fn () => $agreements->approve($overlapping, adminId: 2));
        $next = $agreements->draft(['supplier_id' => $supplier->id, 'role' => 'mediates', 'commission_percent' => 5, 'starts_on' => '2026-11-05'], adminId: 1);
        $agreements->approve($next, adminId: 2);
        $this->assertSame($next->id, $agreements->answering($sale, $supplier->id)->id);
        $this->assertRefused('commission_missing', fn () => $agreements->draft(['supplier_id' => $supplier->id, 'role' => 'mediates', 'starts_on' => '2026-11-05'], adminId: 1));
    }

    public function test_the_supplier_of_a_seller_is_nobody_the_shop_buys_from(): void
    {
        $this->assertRefused('supplier_unknown', fn () => $this->agreement($this->supplier('Of a seller', sellerId: 9)));
    }

    public function test_odoo_sends_only_where_the_owner_allowed_it_and_then_the_shop_does_not(): void
    {
        $supplier = $this->supplier();
        $this->turn(off: [SupplySwitches::ODOO_SENDS]);
        $this->assertRefused('odoo_may_not_send', fn () => $this->agreement($supplier, ['request_sent_by' => 'odoo']));
        $this->turn(on: [SupplySwitches::ODOO_SENDS]);
        $this->agreement($supplier, ['request_sent_by' => 'odoo']);
        $this->assertRefused('odoo_sends_this', fn () => $this->requested($this->channelSale('100'), $supplier));
        $order = DirectOrder::query()->sole();
        $this->assertSame('waits_for_odoo', $order->state);
        $this->assertSame('sent', app(DirectOrders::class)->sentByOdoo($order, 'P00012')->state);
    }

    public function test_a_line_a_supplier_was_asked_for_is_not_given_to_another(): void
    {
        [$one, $two] = [$this->supplier('One'), $this->supplier('Two')];
        $this->agreement($one);
        $this->agreement($two);
        $mapping = $this->channelSale('100');
        $order = $this->requested($mapping, $one);
        $sale = $this->sale($mapping);
        $give = fn () => app(SourcesOfLines::class)->say($sale, $sale->lines[0], GoodsSource::SupplierDirect, $two->id, adminId: 1);
        $this->assertRefused('supplier_was_asked', $give);

        app(DirectOrders::class)->callOff($order, [], 'Out of stock there', supplierAgreed: true, adminId: 1);
        $give();
        $this->assertSame(2, app(DirectOrders::class)->prepare($sale, adminId: 1)->count());
        $this->assertSame([$two->id], DirectOrder::query()->whereNotNull('once_key')->pluck('supplier_id')->all());
    }
}
