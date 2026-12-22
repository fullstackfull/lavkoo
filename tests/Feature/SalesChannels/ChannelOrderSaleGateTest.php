<?php

namespace Tests\Feature\SalesChannels;

use App\Exceptions\StorefrontNotSellableException;
use App\Services\SalesChannels\Dispatch\DispatchOutcome;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontSellingGate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * I2-09.1, M2-06: an order a marketplace has already sold is not the start of a sale of ours, so it is taken in outside the storefront's own sale gate.
 * {@see \App\Services\Checkout\OrderCreatorRegister} declares it, and this class holds the dispatch to it.
 *
 * What a stop of its market does to one depends on when its buyer ordered. One placed before the stop is an obligation and is processed to the end. One placed after it is neither shipped nor
 * refused by itself but held for a person, behind `gcc.sales_channels.dispatch.an_order_placed_after_the_stop`. That ships off and nothing here sets it, so the second case below is the
 * platform as it ships; {@see AnOrderPlacedAfterTheStopWaitsForAPersonTest} drives the other reading.
 */
class ChannelOrderSaleGateTest extends DispatchTestCase
{
    private function openStorefronts(): void
    {
        config(['gcc.storefronts.enabled' => true]);
    }

    private function stopTheDefaultStorefront(CarbonInterface $at): void
    {
        $this->travelTo($at);
        app(StorefrontLifecycle::class)->pause(country: 'SA', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the operations team', reason: 'Decision of the operations meeting');
        $this->beforeApplicationDestroyed(static fn () => DB::table('business_settings')->where('type', StorefrontLifecycle::settingName(country: 'SA'))->delete());
    }

    public function test_a_channel_order_is_made_into_an_internal_order_with_storefronts_on_and_the_storefront_selling(): void
    {
        $this->openStorefronts();
        $mapping = $this->placed();

        $this->assertTrue(app(StorefrontSellingGate::class)->maySell(country: 'SA', currencyCode: 'SAR'));
        $outcome = $this->dispatcher()->dispatch($mapping);

        $this->assertSame(DispatchOutcome::MATERIALIZED, $outcome->state);
        $this->assertSame([1, $outcome->internalOrderId], [DB::table('orders')->count(), $mapping->refresh()->order_id]);
    }

    /** The sale gate refuses a new sale of the stopped storefront; it is not asked about an order that is already sold, whose internal order is made all the same. */
    #[DataProvider('whenTheStorefrontWasStopped')]
    public function test_current_behaviour_a_channel_order_is_still_made_into_an_internal_order_while_the_storefront_may_not_sell(int $minutesAfterThePurchase): void
    {
        $this->openStorefronts();
        $mapping = $this->placed();
        $this->stopTheDefaultStorefront(at: CarbonImmutable::parse(self::PURCHASED_AT)->addMinutes($minutesAfterThePurchase));

        $this->assertFalse(app(StorefrontSellingGate::class)->maySell(country: 'SA', currencyCode: 'SAR'));
        $this->assertThrows(
            static fn () => app(StorefrontSellingGate::class)->assertMaySell(StorefrontContext::current()),
            StorefrontNotSellableException::class,
        );

        $outcome = $this->dispatcher()->dispatch($mapping);

        $this->assertSame(DispatchOutcome::MATERIALIZED, $outcome->state);
        $this->assertSame(1, DB::table('orders')->count());
        $order = DB::table('orders')->where('id', $outcome->internalOrderId)->first();
        $this->assertSame(['10234567890', 'confirmed', 'paid'], [$order->transaction_ref, $order->order_status, $order->payment_status]);
        $this->assertSame($outcome->internalOrderId, $mapping->refresh()->order_id);
    }

    public static function whenTheStorefrontWasStopped(): array
    {
        return [
            'an hour after the buyer ordered' => [60],
            'an hour before the buyer ordered, as it ships' => [-60],
        ];
    }
}
