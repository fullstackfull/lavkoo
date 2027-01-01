<?php

namespace Tests\Support\Concurrency;

use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Models\OperationalCostInvoice;
use App\Models\OperationalCostInvoiceItem;
use App\Models\SupplierMoney;
use App\Services\DirectSupply\DirectDeliveries;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\Fulfillment\Support\CurrencyRateSource;
use App\Services\OperationalCosts\Sales\SaleDocumentReader;
use Tests\Support\FakeCurrencyRates;

/** What a worker process does for the tests of goods a supplier sends: the real services, against the database the test built. A refusal is an answer and is returned as its word. */
final class DirectSupplyOperations
{
    /** @param array<string, mixed> $args */
    public static function prepare(array $args): string
    {
        return self::answer(static fn (): string => app(DirectOrders::class)->prepare(app(SaleDocumentReader::class)->forChannelOrder(mappingId: (int) $args['mapping_id']), adminId: 1, unitCosts: $args['unit_costs'])
            ->map(static fn (DirectOrder $order): int => $order->id)->join(','));
    }

    /** @param array<string, mixed> $args */
    public static function divide(array $args): string
    {
        return self::answer(static function () use ($args): string {
            app(SupplierBills::class)->divide(OperationalCostInvoiceItem::query()->findOrFail($args['item_id']), [['line_id' => (int) $args['line_id'], 'quantity' => $args['quantity']]], adminId: 1);

            return 'divided';
        });
    }

    /** @param array<string, mixed> $args */
    public static function approve(array $args): string
    {
        return self::answer(static fn (): string => (string) app(SupplierBills::class)->approve(OperationalCostInvoice::query()->findOrFail($args['invoice_id']), adminId: 1));
    }

    /** @param array<string, mixed> $args */
    public static function spend(array $args): string
    {
        return self::answer(static function () use ($args): string {
            app(SupplierAccounts::class)->use(SupplierMoney::query()->findOrFail($args['money_id']), OperationalCostInvoice::query()->findOrFail($args['invoice_id']), (string) $args['amount'], now()->toDateString(), (string) $args['reference'], adminId: 1);

            return 'used';
        });
    }

    /** @param array<string, mixed> $args */
    public static function deliver(array $args): string
    {
        return self::answer(static function () use ($args): string {
            app(DirectDeliveries::class)->tell(DirectOrderLine::query()->findOrFail($args['line_id']), DirectDeliveries::SHIPPED, (string) $args['quantity'], (string) $args['reference'], 'person', adminId: 1);

            return 'told';
        });
    }

    private static function answer(callable $work): string
    {
        config(['operational_costs.enabled' => true, 'operational_costs.base_currency' => 'SAR', 'fulfillment.currency' => 'SAR']);
        app()->bind(CurrencyRateSource::class, static fn (): FakeCurrencyRates => new FakeCurrencyRates());
        try {
            return $work();
        } catch (SupplyRefusal $refusal) {
            return $refusal->why;
        }
    }
}
