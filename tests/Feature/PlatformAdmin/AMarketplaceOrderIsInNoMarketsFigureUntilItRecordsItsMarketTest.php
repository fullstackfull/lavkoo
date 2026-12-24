<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\ExternalOrderMapping;
use App\Services\PlatformAdmin\PlatformReportService;
use App\Services\PlatformAdmin\PlatformWindow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\DispatchTestCase;
use Tests\Support\BuildsMarketplaceOrdersOfAMarket;

/**
 * The money a marketplace collected is in a market's figure only when the order says which market it is of, and the report says which of the two
 * holds (L-13).
 *
 * A marketplace order is written by the dispatcher and not by a checkout, and it records its market while
 * `gcc.sales_channels.dispatch.stamp_market` is on, which it is not as the platform ships. So a reader who holds a marketplace's own statement
 * beside the payments of a market has to be told why the two differ -- and the order must not be put in a market by a guess instead.
 *
 * The order here is placed by the real dispatcher, from a channel order the marketplace sent.
 */
class AMarketplaceOrderIsInNoMarketsFigureUntilItRecordsItsMarketTest extends DispatchTestCase
{
    use BuildsMarketplaceOrdersOfAMarket;

    private const MARKETS = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ordersHaveColumnsForWhoSoldThem();
        $this->marketsTradeInTheirOwnMoney();
        Schema::create('refund_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('order_id')->default(0);
            $table->string('status');
            $table->timestamps();
        });
    }

    public function test_an_order_that_records_no_market_is_in_no_markets_rows_and_the_report_says_so(): void
    {
        $order = $this->theOrderMadeOf(mapping: $this->placed());

        $this->assertNull($order->storefront_country, 'as the platform ships, the order records no market');
        foreach (self::MARKETS as $market) {
            $this->assertSame(
                ['by_method' => [], 'marketplace_orders_counted' => false, 'reason' => null],
                $this->paymentsOf(market: $market),
                "an order of no market was put in {$market}",
            );
        }
    }

    public function test_an_order_that_records_its_market_is_counted_there_and_in_no_other(): void
    {
        $this->marketplaceOrdersSayWhoSoldThem();

        $order = $this->theOrderMadeOf(mapping: $this->placedInKuwait());

        $this->assertSame(['KW', 'KWD', 'paid'], [$order->storefront_country, $order->currency_code, $order->payment_status]);
        $payments = $this->paymentsOf(market: 'KW');
        $this->assertTrue($payments['marketplace_orders_counted']);
        $this->assertCount(1, $payments['by_method']);
        $row = $payments['by_method'][0];
        $this->assertSame([config('sales_channels.dispatch.payment_method'), 'KWD', 1, 1, 0], [$row['method'], $row['currency'], $row['orders'], $row['paid_orders'], $row['unpaid_orders']]);
        $this->assertSame((float) $order->order_amount, (float) $row['paid'], 'what the marketplace collected for the order is what the market took by it');
        $this->assertGreaterThan(0.0, (float) $row['paid']);

        foreach (array_diff(self::MARKETS, ['KW']) as $market) {
            $this->assertSame([], $this->paymentsOf(market: $market)['by_method']);
        }
    }

    private function theOrderMadeOf(ExternalOrderMapping $mapping): object
    {
        return DB::table('orders')->where('id', $this->dispatcher()->dispatch($mapping)->internalOrderId)->sole();
    }

    /** @return array<string, mixed> */
    private function paymentsOf(string $market): array
    {
        return app(PlatformReportService::class)->build(market: $market, window: PlatformWindow::lastDays(days: 30))['payments'];
    }
}
