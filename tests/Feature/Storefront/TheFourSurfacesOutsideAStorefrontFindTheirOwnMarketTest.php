<?php

namespace Tests\Feature\Storefront;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\OrderStatusHistory;
use App\Models\ProviderFulfillment;
use App\Models\User;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\TorodTestCase;
use Tests\Support\ActivatesStorefront;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsApiAddressSchema;
use Tests\Support\BuildsCourierWebhookWorld;
use Tests\Support\BuildsDispatchWorld;
use Tests\Support\BuildsMarketplaceOrdersOfAMarket;
use Tests\Support\BuildsPosSaleWorld;
use Tests\Support\RunsTheProviderEventsAWorkerWouldRun;

/**
 * A1-13, the whole sentence: *Fulfillment and Delivery Syria webhooks, the POS and the marketplace order materializer resolve their storefront from
 * their account or order.*
 *
 * No storefront serves any of the four. A fulfilment provider and the courier report every country's parcels to one address, a till sells from a panel
 * or from the seller app, and a marketplace order has no request of a buyer behind it. Each is driven here the way the outside world drives it, in one
 * store and one process, first for Kuwait and then for Saudi Arabia, so that what one of them left behind would be seen in the next.
 *
 * The two webhooks work on an order that exists, so they are asked which market was in force while they wrote, as a listener of the row is told it. The
 * till and the marketplace make a new order, so they are asked what that order says about who sold it: its market, its money and its company. A
 * marketplace order that is refused answers with the reasons.
 */
class TheFourSurfacesOutsideAStorefrontFindTheirOwnMarketTest extends TorodTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;
    use BuildsApiAddressSchema;
    use BuildsCourierWebhookWorld;
    use BuildsDispatchWorld;
    use BuildsMarketplaceOrdersOfAMarket;
    use BuildsPosSaleWorld;
    use RunsTheProviderEventsAWorkerWouldRun;

    private const SELLER = 5;

    private const SELLER_TOKEN = 'the-token-of-the-seller-whose-till-it-is-01234567';

    private const KUWAIT = ['market' => 'KW', 'currency' => 'KWD', 'rate' => 1.0, 'company' => 'Lavkoo KW'];

    private const SAUDI_ARABIA = ['market' => 'SA', 'currency' => 'SAR', 'rate' => 1.0, 'company' => 'Lavkoo SA'];

    private const NOBODY = ['market' => null, 'currency' => null, 'rate' => null, 'company' => null];

    private User $customer;

    /** @var list<?string> the market in force when a row somebody listens to was written */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheOneStoreAllFourWorkIn();
        OrderStatusHistory::created(fn () => $this->told[] = $this->marketInForce());
        ProviderFulfillment::updated(fn (ProviderFulfillment $shipment) => $shipment->wasChanged('status') && $this->told[] = $this->marketInForce());
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    public function test_each_of_the_four_finds_the_market_of_its_own_account_or_order(): void
    {
        $this->theMarketsTradeAndSell();
        config(['gcc.storefronts.queues.market_from_record' => true, 'gcc.sales_channels.dispatch.stamp_market' => true]);

        $this->assertSame([
            'a fulfilment provider reports' => ['KW' => 'KW', 'SA' => 'SA'],
            'the courier reports' => ['KW' => 'KW', 'SA' => 'SA'],
            'a till sells' => ['KW' => self::KUWAIT, 'SA' => self::SAUDI_ARABIA],
            'a marketplace has sold' => ['KW' => self::KUWAIT, 'SA' => self::SAUDI_ARABIA],
        ], $this->whatEachOfTheFourAnswers());
        $this->assertNull($this->marketInForce(), 'and none of them leaves its market behind');
    }

    /** @return array<string, array{0: bool, 1: array<string, array<string, mixed>>}> */
    public static function statesWithTheirSwitchesOff(): array
    {
        $boundToNone = ['KW' => null, 'SA' => null];
        $refusedOrUnmarked = ['KW' => ['destination_not_supported', 'currency_not_supported'], 'SA' => self::NOBODY];

        return [
            'as the platform ships' => [false, [
                'a fulfilment provider reports' => $boundToNone,
                'the courier reports' => $boundToNone,
                'a till sells' => ['KW' => self::NOBODY, 'SA' => self::NOBODY],
                'a marketplace has sold' => $refusedOrUnmarked,
            ]],
            'the markets trade, the record and the account are not asked' => [true, [
                'a fulfilment provider reports' => $boundToNone,
                'the courier reports' => $boundToNone,
                'a till sells' => ['KW' => self::KUWAIT, 'SA' => self::SAUDI_ARABIA],
                'a marketplace has sold' => $refusedOrUnmarked,
            ]],
        ];
    }

    /** @param array<string, array<string, mixed>> $answers what the four answered before either switch existed */
    #[DataProvider('statesWithTheirSwitchesOff')]
    public function test_with_their_switches_off_the_four_answer_as_they_always_have(bool $theMarketsTrade, array $answers): void
    {
        $theMarketsTrade && $this->theMarketsTradeAndSell();
        config(['gcc.storefronts.queues.market_from_record' => false, 'gcc.sales_channels.dispatch.stamp_market' => false]);

        $this->assertSame($answers, $this->whatEachOfTheFourAnswers());
    }

    /** @return array<string, array<string, mixed>> what each surface answered, by surface and then by market */
    private function whatEachOfTheFourAnswers(): array
    {
        $answers = [];
        foreach (['KW' => 100, 'SA' => 200] as $market => $orderId) {
            $answers['a fulfilment provider reports'][$market] = $this->toldWhile(fn () => $this->aProviderReportsOnAShipmentOf(market: $market, orderId: $orderId));
            $answers['the courier reports'][$market] = $this->toldWhile(fn () => $this->theCourierReportsOnTheOrder(orderId: $orderId));
            $answers['a till sells'][$market] = $this->whatTheOrderSays($this->aTillSellsGoodsOf(market: $market));
            $answers['a marketplace has sold'][$market] = $this->aMarketplaceHasSoldThroughAnAccountOf(market: $market);
        }

        return $answers;
    }

    /** The provider's side of a shipment of an order sold in this market: its report comes in at the real route and a worker applies it. */
    private function aProviderReportsOnAShipmentOf(string $market, int $orderId): void
    {
        $this->torodFulfillment(orderOverrides: [OrderStorefrontSnapshot::COLUMN => $market], orderId: $orderId)
            ->forceFill(['status' => FulfillmentStatus::Submitted, 'provider_reference' => 'O00150304' . $orderId, 'submitted_at' => now()])->save();
        $this->told = [];

        $report = $this->lastmilePayload('OUT_FOR_DELIVERY', barcode: 'KSA100422577' . $orderId, extra: ['invoiceNumber' => $orderId . '-TP1']);
        $this->postJson(self::PROVIDER_WEBHOOK, $report)->assertOk()->assertJsonPath('status', 'accepted');
        $this->aWorkerRunsWhatTheWebhookQueued();
    }

    private function theCourierReportsOnTheOrder(int $orderId): void
    {
        $this->postJson(self::COURIER_ADDRESS, $this->courierReport(reference: (string) $orderId), $this->courierHeaders())
            ->assertOk()->assertJsonPath('order_id', $orderId);
    }

    /** The seller app's till, through its own route: one unit of the seller's goods, paid in cash. */
    private function aTillSellsGoodsOf(string $market): int
    {
        DB::table('products')->whereIn('id', [1, 2])->update([StorefrontCatalog::COLUMN => $market]);
        $line = ['id' => 1, 'quantity' => 1, 'variant' => null, 'variation' => [], 'price' => 30, 'discounted_price' => 30, 'discount' => 0, 'applied_tax_amount' => 0];

        return (int) $this->postJson('/api/v3/seller/pos/place-order', [
            'customer_id' => $this->customer->id, 'cart' => [$line], 'modified_cart' => [$line], 'fulfillment' => 'instant', 'payment_method' => 'cash', 'paid_amount' => 30,
        ], ['Authorization' => 'Bearer ' . self::SELLER_TOKEN])->assertOk()->json('order_id');
    }

    /** @return array<string, mixed>|list<string> what the order it was made into says, or why none was made */
    private function aMarketplaceHasSoldThroughAnAccountOf(string $market): array
    {
        $outcome = $this->dispatcher()->dispatch($market === 'KW' ? $this->placedInKuwait() : $this->placedInSaudiArabia());

        return $outcome->internalOrderId === null ? $outcome->blockers : $this->whatTheOrderSays($outcome->internalOrderId);
    }

    /** What a listener was told while the work was done, which has to have been told exactly once. */
    private function toldWhile(Closure $work): ?string
    {
        $this->told = [];
        $work();
        $this->assertCount(1, $this->told, 'one row somebody listens to is written by one report');

        return $this->told[0];
    }

    private function marketInForce(): ?string
    {
        return app()->bound(StorefrontContext::class) ? StorefrontContext::current()->country : null;
    }

    /** Kuwait open and able to sell beside Saudi Arabia, each in its own money and by its own company. */
    private function theMarketsTradeAndSell(): void
    {
        $this->marketsTradeInTheirOwnMoney();
        $this->turnLegalEntitiesOn();
        $this->registerEntity('SA');
        $this->registerEntity('KW');
        config(['gcc.storefronts.legal.grandfathered' => ['SA', 'KW']]);
        $this->approveNoTaxFor('KW');
        $this->activateStorefrontFor('KW');
        StorefrontCatalog::flush();
    }

    /**
     * One database in which a provider's shipment, a courier's parcel, a till's sale and a marketplace's order all stand. A till writes more of an order
     * than the fulfilment tests declare, so the orders and their lines are the checkout's own tables; the till comes last, because the tax set-up it
     * reads is kept in the cache the others empty.
     */
    private function buildTheOneStoreAllFourWorkIn(): void
    {
        Schema::drop('order_details');
        Schema::drop('orders');
        $this->createApiStoreTables();
        Schema::table('orders', static fn (Blueprint $table) => $table->string('third_party_delivery_tracking_id')->nullable());
        Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());

        $this->prepareDispatchWorld();
        $this->ordersHaveColumnsForWhoSoldThem();

        $this->buildTheTablesOnlyTheCourierWebhookWrites();
        $this->switchTheCourierIntegrationOn();

        DB::table('currencies')->delete();
        DB::table('sellers')->insert(['id' => self::SELLER, 'f_name' => 'Pharmacy', 'status' => 'approved', 'auth_token' => self::SELLER_TOKEN]);
        $this->customer = $this->buildPosSaleWorld(sellerId: self::SELLER);
    }
}
