<?php

namespace Tests\Feature\SalesChannels;

use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Enums\SalesChannels\ChannelWriteSide;
use App\Enums\SalesChannels\IntegrationCapability;
use App\Models\AmazonFeedSubmission;
use App\Models\ChannelListingDraft;
use App\Models\ChannelPackageSplit;
use App\Models\ChannelReturnDecision;
use App\Models\ChannelShipmentSend;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelApiLog;
use App\Models\SalesChannelProductMapping;
use App\Services\AuditLogger;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Amazon\AmazonConnector;
use App\Services\SalesChannels\Amazon\AmazonFeedSubmitter;
use App\Services\SalesChannels\Amazon\AmazonListingsFeed;
use App\Services\SalesChannels\Data\PublishUpdate;
use App\Services\SalesChannels\Data\ShipmentConfirmation;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use App\Services\SalesChannels\Noon\NoonConnector;
use App\Services\SalesChannels\Noon\NoonProductGroups;
use App\Services\SalesChannels\Returns\ChannelReturnDecisions;
use App\Services\SalesChannels\Shipments\ChannelPackageSplits;
use App\Services\SalesChannels\Shipments\ChannelShipmentNotifier;
use App\Services\SalesChannels\Shipments\ExternalShipmentLinker;
use App\Services\SalesChannels\Shipments\PackageSplitPlan;
use App\Services\SalesChannels\Support\ChannelAccountMarketStop;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelHttp;
use App\Services\SalesChannels\Support\ChannelOperations;
use App\Services\SalesChannels\Support\UncalledOperations;
use App\Services\SalesChannels\Sync\ChannelOrderIngestor;
use App\Services\SalesChannels\Trendyol\TrendyolConnector;
use App\Services\SalesChannels\Trendyol\TrendyolWebhookManager;
use App\Services\Storefront\StorefrontLifecycle;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsRemoteOrders;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\Fixtures\AmazonFixtures;
use Tests\Support\Fixtures\TrendyolFixtures;
use Tests\TestCase;

/**
 * A stopped market finishes the marketplace orders it already has, and changes nothing it offers for sale.
 *
 * What the owner decided: orders placed before a stop keep being processed, sales-channel obligations included (I2-09); a pause preserves prior
 * orders, payments, refunds and webhook processing (GCC-12); what already exists is completed even when a market takes no new orders (A1-02).
 * So a shipment is confirmed, a package picked and split, a waybill added, a line that cannot be supplied reported and a buyer's return decided
 * while the market is stopped, with the very request that would have left the day before. A price, a quantity, a listing, a group or a barcode is
 * not sent at all.
 *
 * Every service here is the real one and every marketplace is a fake: a request that no answer was prepared for fails the test.
 */
class AStoppedMarketFinishesItsChannelOrdersTest extends TestCase
{
    use BuildsRemoteOrders;
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;

    private const AMAZON_ORDER = '171-0000001-0000001';

    private const AMAZON_LINE = '44000000000001';

    private const TRENDYOL_ORDER = '10234567890';

    private const TRENDYOL_PACKAGE = '3012345678';

    private const NOON_ORDER = 'NO-1';

    private const NOON_UNIT = 'I-1';

    private const NOON_WAYBILL = ['courier' => 'noon', 'awb_nr' => 'AWB-9'];

    private const NOON_SHIPMENT = [
        'fbpi_order_nr' => self::NOON_ORDER,
        'awbs' => [self::NOON_WAYBILL],
        'items' => [['mp_item_nr' => self::NOON_UNIT, 'partner_sku' => 'SKU-1']],
    ];

    private const AMAZON_UPLOAD = 'https://amazon-feeds.s3.example.test/upload?sig=abc';

    /** What noon says when it is asked for a shipment: it holds none until one was created. */
    private bool $noonHoldsTheShipment = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        $this->buildAuditLogTheMarketIsNamedIn();
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->answerOfTheMarketplace($request));
        Sleep::fake();
        Cache::flush();
        ChannelOperations::flush();
        $this->travelTo(CarbonImmutable::parse('2026-11-14 12:00:00 UTC'));

        config([
            'sales_channels.enabled' => true,
            'sales_channels.external_writes_enabled' => true,
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.default_country' => 'SA',
            'gcc.storefronts.countries' => [
                'SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => true],
                'KW' => ['path' => 'kw', 'currency' => 'KWD', 'active' => true],
            ],
        ]);
    }

    // ---- the services of each marketplace ----------------------------------------------------------------------------

    /** @return array<string, array{string, list<string>, Closure}> the channel, the writes the work makes in order, and the work */
    public static function workOnAnOrderAlreadyPlaced(): array
    {
        return [
            'Amazon: the parcel left' => ['amazon', ['amazon.order_confirm_shipment'],
                static fn (self $test, SalesChannelAccount $account) => app(AmazonConnector::class)
                    ->confirmShipment($account, self::parcelOf(self::AMAZON_ORDER, package: '1', carrier: 'SMSA', line: self::AMAZON_LINE))],
            'Trendyol: the package is being picked and has a tracking number' => ['trendyol', ['trendyol.orders_picking', 'trendyol.orders_tracking'],
                static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
                    ->confirmShipment($account, self::parcelOf(self::TRENDYOL_ORDER, self::TRENDYOL_PACKAGE, carrier: 'smsa', line: '4400000001'))],
            'Trendyol: a package is cut by its lines' => ['trendyol', ['trendyol.package_split'], self::split(PackageSplitPlan::ofLines([11, 12]))],
            'Trendyol: a package is cut into groups of lines' => ['trendyol', ['trendyol.package_multi_split'],
                self::split(PackageSplitPlan::ofGroups([[11], [12]]))],
            'Trendyol: a package is cut by quantity' => ['trendyol', ['trendyol.package_quantity_split'],
                self::split(PackageSplitPlan::ofLineQuantities([11 => [2, 1]]))],
            'Trendyol: a package is cut into described packages' => ['trendyol', ['trendyol.package_split_packages'],
                self::split(PackageSplitPlan::ofPackageDetails([[11 => 2], [11 => 1]]))],
            'Trendyol: a return is accepted' => ['trendyol', ['trendyol.claims_approve'],
                static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
                    ->approveReturnItems($account, 'CLAIM-1', ['ITEM-A', 'ITEM-B'])],
            'Trendyol: a return is refused' => ['trendyol', ['trendyol.claims_reject'],
                static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
                    ->rejectReturnItems($account, 'CLAIM-1', ['ITEM-A'], 51, 'the seal is broken')],
            'Trendyol: the address its orders are announced to' => ['trendyol', array_fill(0, 4, 'trendyol.webhooks_write'),
                static function (self $test, SalesChannelAccount $account): void {
                    $webhooks = app(TrendyolWebhookManager::class);
                    $webhooks->register($account, 'https://shop.example.test/api/sales-channel-webhooks/' . $account->id);
                    $webhooks->activate($account, 'hook-1');
                    $webhooks->deactivate($account, 'hook-1');
                    $webhooks->delete($account, 'hook-1');
                }],
            'noon: the units are shipped' => ['noon', ['noon.shipment_create'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)
                    ->createShipment($account, self::NOON_ORDER, [self::NOON_UNIT], [self::NOON_WAYBILL])],
            'noon: a shipment is called off' => ['noon', ['noon.shipment_cancel'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)->cancelShipment($account, 'PK-ABC')],
            'noon: a waybill joins a shipment' => ['noon', ['noon.shipment_awbs_add'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)
                    ->addWaybills($account, 'PK-ABC', [self::NOON_WAYBILL])],
            'noon: its own waybill numbers are asked for' => ['noon', ['noon.noon_logistics_awbs_get'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)->noonWaybills($account, 2)],
            'noon: a unit cannot be supplied' => ['noon', ['noon.fbpi_order_update'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)
                    ->cannotSupply($account, self::NOON_ORDER, [self::NOON_UNIT])],
        ];
    }

    /** @return array<string, array{string, list<string>, Closure}> the same three, for what is offered for sale */
    public static function changesToWhatIsOffered(): array
    {
        return [
            'Amazon: a price' => ['amazon', ['amazon.listings_validate', 'amazon.listings_patch_price'],
                static fn (self $test, SalesChannelAccount $account) => app(AmazonConnector::class)
                    ->publishPrices($account, [$test->update($account, price: '49.95')])],
            'Amazon: a quantity' => ['amazon', ['amazon.listings_validate', 'amazon.listings_patch_quantity'],
                static fn (self $test, SalesChannelAccount $account) => app(AmazonConnector::class)
                    ->publishStock($account, [$test->update($account, quantity: 20)])],
            'Amazon: a new listing' => ['amazon', ['amazon.listings_put'],
                static fn (self $test, SalesChannelAccount $account) => app(AmazonConnector::class)
                    ->createListing($account, $test->draft($account, 'COSMETICS'), ['item_name' => [['value' => 'Vitamin C 500mg']]])],
            'Amazon: the words of a listing' => ['amazon', ['amazon.listings_patch_content'],
                static fn (self $test, SalesChannelAccount $account) => app(AmazonConnector::class)
                    ->updateListing($account, $test->draft($account, 'COSMETICS'), ['item_name' => [['value' => 'Vitamin C 500mg']]])],
            'Amazon: the document of a feed of offers' => ['amazon', ['amazon.feeds_create_document'],
                static fn (self $test, SalesChannelAccount $account) => app(AmazonFeedSubmitter::class)
                    ->createDocument($account, $test->feedAt(AmazonFeedSubmission::PENDING, $account))],
            'Amazon: the offers of a feed' => ['amazon', ['amazon.feeds_upload'],
                static fn (self $test, SalesChannelAccount $account) => app(AmazonFeedSubmitter::class)
                    ->upload($account, $test->feedAt(AmazonFeedSubmission::DOCUMENT_CREATED, $account), self::feedOfOffers(), self::AMAZON_UPLOAD)],
            'Amazon: a feed of offers is queued' => ['amazon', ['amazon.feeds_create'],
                static fn (self $test, SalesChannelAccount $account) => $test->queueTheFeedOf($account)],
            'Trendyol: a price' => ['trendyol', ['trendyol.price_inventory_update'],
                static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
                    ->publishPrices($account, [$test->update($account, price: '49.95')])],
            'Trendyol: a quantity' => ['trendyol', ['trendyol.price_inventory_update'],
                static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
                    ->publishStock($account, [$test->update($account, quantity: 20)])],
            'Trendyol: a new product' => ['trendyol', ['trendyol.products_create'],
                static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
                    ->createListing($account, $test->draft($account, '1234'), ['title' => 'Vitamin C 500mg'])],
            'Trendyol: the words of a product' => ['trendyol', ['trendyol.products_update'],
                static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
                    ->updateListing($account, $test->draft($account, '1234'), ['title' => 'Vitamin C 1000mg'])],
            'noon: a quantity' => ['noon', ['noon.stock_update'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)
                    ->publishStock($account, [$test->update($account, quantity: 20)])],
            'noon: a price' => ['noon', ['noon.pricing_upsert'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)
                    ->publishPrices($account, [$test->update($account, price: '49.95')])],
            'noon: a new product' => ['noon', ['noon.product_upsert'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)
                    ->createListing($account, $test->draft($account, 'vitamins'), ['item_name' => 'Vitamin C 500mg'])],
            'noon: the words of a product' => ['noon', ['noon.product_upsert'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)
                    ->updateListing($account, $test->draft($account, 'vitamins'), ['item_name' => 'Vitamin C 1000mg'])],
            'noon: the barcodes of products' => ['noon', ['noon.barcode_map'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonConnector::class)->mapBarcodes($account, ['SKU-1' => '6281000000017'])],
            'noon: a group of products' => ['noon', ['noon.product_group_upsert'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonProductGroups::class)
                    ->create($account, 'PANADOL-500', ['colour_name'], ['P-1', 'P-2'], category: 'vitamins')],
            'noon: a group is taken apart' => ['noon', ['noon.product_group_delete'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonProductGroups::class)->delete($account, 'PANADOL-500')],
            'noon: the codes of products' => ['noon', ['noon.sku_batch_map'],
                static fn (self $test, SalesChannelAccount $account) => app(NoonProductGroups::class)->mapSkus($account, ['SKU-1' => 'N-1'])],
        ];
    }

    #[DataProvider('workOnAnOrderAlreadyPlaced')]
    public function test_a_stopped_market_sends_for_a_placed_order_the_request_it_sent_before_the_stop(string $channel, array $writes, Closure $work): void
    {
        $account = $this->accountOf($channel);
        $beforeTheStop = $this->sentBy($work, $account);
        $this->assertSame($writes, $beforeTheStop['writes'], 'the case has to drive the writes it says it drives');

        $this->stopTheMarket();
        $this->assertTrue(app(ChannelAccountMarketStop::class)->isStopped($account), 'the stop has to reach this account');
        $duringTheStop = $this->sentBy($work, $account);

        $this->assertSame($beforeTheStop, $duringTheStop, 'nothing about a placed order changes because its market takes no new ones');
    }

    #[DataProvider('changesToWhatIsOffered')]
    public function test_a_stopped_market_sends_nothing_that_changes_what_it_offers(string $channel, array $writes, Closure $work): void
    {
        $account = $this->accountOf($channel);
        $this->assertSame($writes, $this->sentBy($work, $account)['writes'], 'the case has to drive the writes it says it drives');

        $this->stopTheMarket();
        $sentSoFar = $this->requestsExceptSignIns();
        try {
            $this->sentBy($work, $account);
            $this->fail('A stopped market changed what it offers for sale.');
        } catch (ChannelUnavailableException $refused) {
            $this->assertSame(ChannelUnavailableException::MARKET_STOPPED, $refused->reason);
        }

        $this->assertSame($sentSoFar, $this->requestsExceptSignIns(), 'and nothing left for the marketplace');
    }

    /**
     * A write that a service begins to make without a case here would be on a side no request of it was compared for. Odoo's is not a marketplace's:
     * its account names no market.
     */
    public function test_every_write_a_service_makes_to_a_marketplace_is_driven_by_one_of_the_two_lists(): void
    {
        $driven = array_merge(...array_column(self::workOnAnOrderAlreadyPlaced(), 1), ...array_column(self::changesToWhatIsOffered(), 1));
        $made = array_filter(
            array_diff(ChannelOperations::operationsOfKind(ChannelOperations::WRITE), UncalledOperations::names()),
            static fn (string $operation): bool => ChannelOperations::switchesOf($operation) === ChannelOperations::SWITCHES_SALES_CHANNELS,
        );

        $this->assertEqualsCanonicalizing(array_values($made), array_values(array_unique($driven)));
    }

    // ---- the door, for every registered write ------------------------------------------------------------------------

    /** @return array<string, array{Closure}> each stops the Saudi market in one way */
    public static function waysAMarketIsStopped(): array
    {
        return [
            'paused by a person' => [static fn (self $test) => $test->stopTheMarket()],
            'never opened for sale' => [static fn (self $test) => config(['gcc.storefronts.default_country' => 'KW'])],
        ];
    }

    #[DataProvider('waysAMarketIsStopped')]
    public function test_however_a_market_is_stopped_exactly_the_writes_that_finish_an_order_pass_the_door(Closure $stop): void
    {
        $account = $this->accountWithEverythingOn();
        $stop($this);

        $passed = $refused = [];
        foreach (ChannelOperations::operationsOfKind(ChannelOperations::WRITE) as $operation) {
            try {
                $this->sendAtTheDoor($account, $operation);
                $passed[] = $operation;
            } catch (ChannelUnavailableException $exception) {
                $this->assertSame(ChannelUnavailableException::MARKET_STOPPED, $exception->reason, $operation);
                $refused[] = $operation;
            }
        }

        $this->assertSame($this->writesOf(ChannelWriteSide::FinishesAPlacedOrder), $passed);
        $this->assertSame($this->writesOf(ChannelWriteSide::ChangesWhatIsOffered), $refused);
        $this->assertNotSame([], $passed);
        $this->assertNotSame([], $refused);
        Http::assertSentCount(count($passed));
    }

    public function test_while_storefronts_are_off_no_write_is_held_by_a_stop(): void
    {
        $account = $this->accountWithEverythingOn();
        $this->stopTheMarket();
        config(['gcc.storefronts.enabled' => false]);

        $writes = ChannelOperations::operationsOfKind(ChannelOperations::WRITE);
        foreach ($writes as $operation) {
            $this->sendAtTheDoor($account, $operation);
        }

        Http::assertSentCount(count($writes));
    }

    // ---- every other gate --------------------------------------------------------------------------------------------

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string}> the host's switches, the account's own, and the refusal */
    public static function theOtherGates(): array
    {
        return [
            'the integration is off' => [['sales_channels.enabled' => false], [], ChannelUnavailableException::GLOBAL_OFF],
            'this host writes nothing' => [['sales_channels.external_writes_enabled' => false], [], ChannelUnavailableException::WRITES_OFF_ENVIRONMENT],
            'the account is off' => [[], ['enabled' => false], ChannelUnavailableException::ACCOUNT_OFF],
            'the account writes nothing' => [[], ['write_enabled' => false], ChannelUnavailableException::WRITES_OFF_ACCOUNT],
            'the capability is off' => [[], ['capabilities' => ['connection_test']], ChannelUnavailableException::CAPABILITY_OFF],
            'nobody approved it' => [[], ['capability_approvals' => []], ChannelUnavailableException::NOT_APPROVED],
        ];
    }

    #[DataProvider('theOtherGates')]
    public function test_the_other_gates_hold_the_work_on_a_placed_order_as_they_did(array $host, array $account, string $reason): void
    {
        $amazon = $this->accountOf('amazon');
        $this->stopTheMarket();
        config($host);
        $amazon->forceFill($account)->save();

        try {
            $this->sentBy(self::workOnAnOrderAlreadyPlaced()['Amazon: the parcel left'][2], $amazon);
            $this->fail('A gate that is shut let a write through.');
        } catch (ChannelUnavailableException $refused) {
            $this->assertSame($reason, $refused->reason);
        }

        $this->assertSame([], $this->requestsExceptSignIns());
    }

    public function test_an_account_that_rehearses_sends_nothing_for_a_placed_order_either(): void
    {
        $amazon = $this->accountOf('amazon');
        $amazon->forceFill(['dry_run' => true])->save();
        $this->stopTheMarket();

        app(ChannelHttp::class)
            ->send($amazon->fresh(), 'amazon.order_confirm_shipment', 'POST', 'https://channel.example/confirm', json: [], scope: 'fulfillment_dispatch');

        Http::assertNothingSent();
        $this->assertTrue((bool) SalesChannelApiLog::where('operation', 'amazon.order_confirm_shipment')->sole()->dry_run);
    }

    public function test_reading_who_the_buyer_is_still_needs_its_own_switch_and_its_own_approval(): void
    {
        $account = $this->accountWithEverythingOn();
        $this->stopTheMarket();
        $read = fn () => app(ChannelHttp::class)->send($account, 'trendyol.order_recipient', 'GET', 'https://channel.example/recipient');

        config(['sales_channels.buyer_data_transfer_enabled' => false]);
        $this->assertSame(ChannelUnavailableException::BUYER_DATA_OFF, $this->refusalOf($read));

        config(['sales_channels.buyer_data_transfer_enabled' => true]);
        $read();
        Http::assertSentCount(1);

        $withoutTheOne = array_diff_key($account->capability_approvals, [ChannelOperations::SCOPE_BUYER_DATA_TRANSFER => true]);
        $account->forceFill(['capability_approvals' => $withoutTheOne])->save();
        $this->assertSame(ChannelUnavailableException::NOT_APPROVED, $this->refusalOf($read));
    }

    // ---- what a stop had held back -----------------------------------------------------------------------------------

    /** The row a stop left behind says so in its failure code, and it is due like any other: the next pass sends it, the market still being stopped. */
    public function test_a_decision_on_a_return_that_a_stop_had_held_back_is_sent(): void
    {
        $account = $this->accountOf('trendyol');
        app(ChannelReturnDecisions::class)->decide($account, 'CLAIM-1', ['ITEM-A'], ChannelReturnDecision::APPROVE, adminId: 1);
        ChannelReturnDecision::query()->update(['attempts' => 3, 'failure_code' => ChannelUnavailableException::MARKET_STOPPED]);
        $this->stopTheMarket();

        $stats = app(ChannelReturnDecisions::class)->send($account);

        $this->assertSame([1, null], [$stats['done'], $stats['stopped']]);
        $this->assertSame(ChannelReturnDecision::DONE, ChannelReturnDecision::sole()->state);
    }

    public function test_a_split_that_a_stop_had_held_back_is_sent(): void
    {
        $account = $this->accountOf('trendyol');
        $plan = PackageSplitPlan::ofLines([11]);
        ChannelPackageSplit::create([
            'account_id' => $account->id, 'channel' => 'trendyol', 'external_order_id' => self::TRENDYOL_ORDER, 'package_id' => self::TRENDYOL_PACKAGE,
            'kind' => $plan->kind, 'plan' => $plan->body(),
            'state' => ChannelPackageSplit::PENDING, 'failure_code' => ChannelUnavailableException::MARKET_STOPPED,
        ]);
        $this->stopTheMarket();

        $stats = app(ChannelPackageSplits::class)->run($account);

        $this->assertSame([1, null], [$stats['sent'], $stats['stopped']]);
        $this->assertNotNull(ChannelPackageSplit::sole()->sent_at);
    }

    public function test_a_noon_shipment_that_a_stop_had_held_back_is_sent(): void
    {
        $account = $this->accountOf('noon');
        $noon = app(NoonConnector::class);
        ChannelShipmentSend::create([
            'account_id' => $account->id, 'channel' => 'noon', 'external_order_id' => self::NOON_ORDER,
            'reference' => $noon->shipmentNumberFor(self::NOON_ORDER, [self::NOON_UNIT]),
            'state' => ChannelShipmentSend::NOT_SENT, 'reason_code' => ChannelUnavailableException::MARKET_STOPPED,
        ]);
        $this->stopTheMarket();

        $result = $noon->createShipment($account, self::NOON_ORDER, [self::NOON_UNIT], [self::NOON_WAYBILL]);

        $this->assertTrue($result['confirmed'], (string) $result['reason']);
        $this->assertSame(ChannelShipmentSend::CONFIRMED, ChannelShipmentSend::sole()->state);
    }

    /** A refused confirmation is written down nowhere, so nothing has to be put back: the sweep asks every linked shipment again on each pass. */
    public function test_a_shipment_the_marketplace_was_not_told_about_is_reported_by_the_next_sweep(): void
    {
        $account = $this->accountOf('amazon');
        $order = $this->remoteOrder(self::AMAZON_ORDER, '', ChannelOrderStatus::New, [$this->remoteLine(self::AMAZON_LINE, 'SKU-1', null, 2, '200')]);
        $mapping = app(ChannelOrderIngestor::class)->ingest($account, $order)->mapping;
        $mapping->forceFill(['shipped_at' => now()])->save();
        app(ExternalShipmentLinker::class)->link($mapping->refresh(), 'torod_point', 'TOR-5', 1, trackingNumber: 'TRK-5', carrier: 'SMSA Express');
        $this->stopTheMarket();

        $stats = app(ChannelShipmentNotifier::class)->notifyDue($account);

        $this->assertSame(1, $stats['sent']);
        $this->assertCount(1, $this->requestsExceptSignIns());
        $this->assertStringContainsString('/shipmentConfirmation', $this->requestsExceptSignIns()[0][1]);
    }

    // ---- fixtures ----------------------------------------------------------------------------------------------------

    private static function parcelOf(string $order, string $package, string $carrier, string $line): ShipmentConfirmation
    {
        return new ShipmentConfirmation($order, $package, $carrier, 'SMSA Express', 'TRK-9', CarbonImmutable::parse('2026-11-13T09:30:00Z'), [$line => 2]);
    }

    private static function split(PackageSplitPlan $plan): Closure
    {
        return static fn (self $test, SalesChannelAccount $account) => app(TrendyolConnector::class)
            ->splitShipmentPackage($account, self::TRENDYOL_PACKAGE, $plan);
    }

    private static function feedOfOffers(): AmazonListingsFeed
    {
        $quantity = ['fulfillment_channel_code' => 'DEFAULT', 'quantity' => 7];

        return AmazonListingsFeed::ofPatches('A1SELLER', ['SKU-1' => [
            'product_type' => 'COSMETICS',
            'patches' => [['op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [$quantity]]],
        ]]);
    }

    private function feedAt(string $state, SalesChannelAccount $account): AmazonFeedSubmission
    {
        return AmazonFeedSubmission::create([
            'account_id' => $account->id, 'submission_key' => 'batch-1', 'state' => $state, 'message_map' => [1 => 'SKU-1'], 'message_count' => 1,
            'feed_document_id' => $state === AmazonFeedSubmission::PENDING ? null : 'doc-1',
            'document_expires_at' => now()->addDay(), 'upload_url_expires_at' => now()->addMinutes(4),
            'claim_token' => AmazonFeedSubmission::newClaimToken(), 'lease_until' => now()->addMinutes(10),
        ]);
    }

    /**
     * The submitter lifts its own fence when a gate refuses and keeps the gate's reason on the row; it is raised here, so that every case is refused
     * the same way.
     */
    private function queueTheFeedOf(SalesChannelAccount $account): void
    {
        $feed = $this->feedAt(AmazonFeedSubmission::UPLOADED, $account);
        if (!app(AmazonFeedSubmitter::class)->submit($account, $feed, [AmazonFixtures::MARKETPLACE])['ok']) {
            throw new ChannelUnavailableException(Str::after((string) $feed->fresh()->failure_code, ':'), 'The feed was not queued.');
        }
    }

    private function update(SalesChannelAccount $account, ?int $quantity = null, ?string $price = null): PublishUpdate
    {
        $mapping = SalesChannelProductMapping::create([
            'account_id' => $account->id, 'listing_key' => 'SKU-1', 'external_sku' => 'SKU-1', 'status' => 'mapped', 'product_id' => 5,
            'snapshot' => ['product_type' => 'COSMETICS'],
        ]);

        return new PublishUpdate($mapping->id, 'SKU-1', 'SKU-1', '6281000000017', $quantity, $price === null ? null : Money::of($price), null, 'SAR');
    }

    private function draft(SalesChannelAccount $account, string $productType): ChannelListingDraft
    {
        return ChannelListingDraft::create([
            'account_id' => $account->id, 'sales_channel' => $account->channel, 'product_id' => 70, 'variant_key' => '',
            'state' => ChannelListingDraft::VALIDATED, 'product_type' => $productType,
            'payload' => [
                'sku' => '6281000000017', 'title' => 'Vitamin C 500mg', 'size' => '500mg', 'brand' => 'Acme Pharma',
                'images' => ['https://cdn.example.test/a.jpg'], 'attributes' => ['item_name' => 'Vitamin C 500mg'],
            ],
        ]);
    }

    private function accountOf(string $channel): SalesChannelAccount
    {
        $account = match ($channel) {
            'amazon' => $this->amazonAccount(),
            'trendyol' => $this->trendyolAccount(sellerId: TrendyolFixtures::SELLER),
            'noon' => $this->noonAccount(),
        };
        $this->withEverythingApproved($account);
        if ($channel === 'trendyol') {
            app(ChannelCredentialStore::class)->save($account, ['webhook_api_key' => 'webhook-key-555']);
        }

        return $account->fresh();
    }

    private function accountWithEverythingOn(): SalesChannelAccount
    {
        config(['odoo.enabled' => true, 'odoo.external_writes_enabled' => true, 'sales_channels.buyer_data_transfer_enabled' => true]);

        return $this->withEverythingApproved($this->trendyolAccount(capabilities: array_column(IntegrationCapability::cases(), 'value')));
    }

    private function withEverythingApproved(SalesChannelAccount $account): SalesChannelAccount
    {
        $scopes = array_merge(...array_map(ChannelOperations::scopes(...), ChannelOperations::operationsOfKind(ChannelOperations::WRITE)));
        $account->forceFill(['capability_approvals' => array_fill_keys([...$scopes, ChannelOperations::SCOPE_BUYER_DATA_TRANSFER], ['by' => 1])])->save();

        return $account->fresh();
    }

    private function sendAtTheDoor(SalesChannelAccount $account, string $operation): void
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            if (ChannelOperations::methodAllowed($operation, $method)) {
                app(ChannelHttp::class)->send(
                    $account,
                    $operation,
                    $method,
                    'https://channel.example/' . $operation,
                    json: ['any' => 'body'],
                    query: ChannelOperations::requiredQuery($operation),
                );

                return;
            }
        }
        $this->fail("{$operation} can be sent with no method this test knows.");
    }

    /** @return list<string> */
    private function writesOf(ChannelWriteSide $side): array
    {
        return array_values(array_filter(
            ChannelOperations::operationsOfKind(ChannelOperations::WRITE),
            static fn (string $operation): bool => ChannelOperations::sideOf($operation) === $side,
        ));
    }

    private function stopTheMarket(): void
    {
        app(StorefrontLifecycle::class)
            ->pause(country: 'SA', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the operations team', reason: 'Decision of the meeting');
        $itsRecord = StorefrontLifecycle::settingName(country: 'SA');
        $this->beforeApplicationDestroyed(static fn () => DB::table('business_settings')->where('type', $itsRecord)->delete());
    }

    /**
     * What one piece of work sends, and the registered writes it made. What it wrote here is taken back, so that the same work can be asked for a
     * second time.
     *
     * @return array{requests: list<array{string, string, mixed}>, writes: list<string>}
     */
    private function sentBy(Closure $work, SalesChannelAccount $account): array
    {
        $alreadySent = count($this->requestsExceptSignIns());
        $this->noonHoldsTheShipment = false;
        DB::beginTransaction();
        try {
            $work($this, $account->fresh());

            return [
                'requests' => array_slice($this->requestsExceptSignIns(), $alreadySent),
                'writes' => array_values(array_intersect(
                    SalesChannelApiLog::orderBy('id')->pluck('operation')->all(),
                    ChannelOperations::operationsOfKind(ChannelOperations::WRITE),
                )),
            ];
        } finally {
            DB::rollBack();
            Cache::flush();
        }
    }

    /** @return list<array{string, string, mixed}> method, address and body of everything that left, a sign-in apart */
    private function requestsExceptSignIns(): array
    {
        $signsIn = static fn (Request $request): bool => str_contains($request->url(), '/auth/o2/token') || str_ends_with($request->url(), '/api/login');

        return Http::recorded(static fn (Request $request): bool => !$signsIn($request))
            ->values()
            // A multipart body carries a boundary made up for each request; its fields are what was said.
            ->map(static fn (array $pair): array => [$pair[0]->method(), $pair[0]->url(), $pair[0]->isMultipart() ? $pair[0]->data() : $pair[0]->body()])
            ->all();
    }

    private function refusalOf(Closure $call): ?string
    {
        try {
            $call();
        } catch (ChannelUnavailableException $refused) {
            return $refused->reason;
        }

        return null;
    }

    private function answerOfTheMarketplace(Request $request): mixed
    {
        $url = $request->url();
        if (str_contains($url, '/shipment/create')) {
            $this->noonHoldsTheShipment = true;
        }

        return match (true) {
            str_contains($url, '/auth/o2/token') => Http::response(['access_token' => 'Atza|token', 'expires_in' => 3600]),
            str_contains($url, '/identity/public/v1/api/login') => Http::response('', 200, ['Set-Cookie' => 'noon_session=abc123; Path=/']),
            str_contains($url, '/shipmentConfirmation') => Http::response('', 204),
            str_contains($url, 'mode=VALIDATION_PREVIEW') => Http::response(['sku' => 'SKU-1', 'status' => 'VALID', 'issues' => []]),
            str_contains($url, '/listings/2021-08-01/items') => Http::response(['sku' => 'SKU-1', 'status' => 'ACCEPTED', 'submissionId' => 'sub-1']),
            str_contains($url, '/feeds/2021-06-30/documents') => Http::response(['feedDocumentId' => 'doc-1', 'url' => self::AMAZON_UPLOAD]),
            str_contains($url, '/feeds/2021-06-30/feeds') => Http::response(['feedId' => 'feed-1']),
            str_contains($url, '/v2/orders') => Http::response(TrendyolFixtures::stream([TrendyolFixtures::package(['whoPays' => 1])])),
            str_contains($url, '/webhooks') => Http::response(['id' => 'hook-1']),
            str_contains($url, '/shipment/get') => $this->noonHoldsTheShipment ? Http::response(self::NOON_SHIPMENT) : Http::response([], 404),
            str_contains($url, '/noon-logistics-awbs/get') => Http::response(['awb_nrs' => ['A1', 'A2']]),
            str_contains($url, 'apigw.trendyol.com') => Http::response(['batchRequestId' => 'batch-1']),
            $url === self::AMAZON_UPLOAD, Str::startsWith($url, ['https://noon-api-gateway.noon.partners/', 'https://channel.example/'])
                => Http::response(['status' => ['status_id' => 0]]),
            default => $this->fail('No answer was prepared for ' . $request->method() . ' ' . $url),
        };
    }

    private function buildAuditLogTheMarketIsNamedIn(): void
    {
        if (!Schema::hasTable('audit_logs')) {
            (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
            AuditLogger::forget();
        }
    }
}
