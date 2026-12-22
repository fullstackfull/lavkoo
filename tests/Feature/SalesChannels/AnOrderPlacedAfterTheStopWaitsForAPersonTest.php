<?php

namespace Tests\Feature\SalesChannels;

use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Enums\SalesChannels\DispatchState;
use App\Enums\SalesChannels\FulfillmentMode;
use App\Models\ChannelAttentionReview;
use App\Models\ChannelOrderDispatch;
use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\AuditLogger;
use App\Services\SalesChannels\Attention\AttentionActions;
use App\Services\SalesChannels\Attention\AttentionCollector;
use App\Services\SalesChannels\Attention\AttentionItem;
use App\Services\SalesChannels\Attention\AttentionRegistry;
use App\Services\SalesChannels\Attention\AttentionSource;
use App\Services\SalesChannels\Dispatch\DispatchGate;
use App\Services\SalesChannels\Dispatch\DispatchOutcome;
use App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop;
use App\Services\SalesChannels\Routing\DynamicFulfillmentRoutingEngine;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelOperations;
use App\Services\SalesChannels\Support\ChannelSettings;
use App\Services\SalesChannels\Sync\ChannelOrderIngestor;
use App\Services\Storefront\StorefrontLifecycle;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActivatesStorefront;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\Fixtures\AmazonFixtures;
use Tests\Support\Fixtures\TrendyolFixtures;

/**
 * A marketplace order whose buyer ordered after our market had stopped waits for a person (I2-09, GCC-12), where the setting says so.
 *
 * A marketplace goes on selling what it last knew of us, so a stopped market goes on receiving orders. One placed before the stop is an
 * obligation and is dispatched. One placed after it is imported and reserved like any other and then stands in the list of what needs a
 * person, with its market, the time of the stop and the time the buyer ordered, until somebody lets it through, it is cancelled at the
 * marketplace, or the market sells again. `dispatched_as_today`, which is how the setting ships, asks nobody.
 *
 * Every service is the real one, from the import to the internal order, and every marketplace is a fake: a request that no answer was
 * prepared for fails the test. noon publishes no street and no telephone of a buyer, so an order of noon's that may go on ends at that, after
 * its buyer was read; what is proved for it is that the stop no longer stands in its way.
 */
class AnOrderPlacedAfterTheStopWaitsForAPersonTest extends DispatchTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;
    use BuildsStorefrontLegalDocuments;

    private const MARKET = 'SA';

    private const ANOTHER_MARKET = 'KW';

    private const BOUGHT_BEFORE = self::PURCHASED_AT;

    /** Further from the order above than any marketplace's clock is doubted. */
    private const STOPPED_AT = '2026-11-10 18:00:00';

    private const BOUGHT_AFTER = '2026-11-10 19:00:00';

    private const FOUND_LATE = '2026-11-10 20:00:00';

    private const PERSON = 'The head of the operations team';

    private const WHY = 'The goods are here and the company may finish this one';

    private const ADMIN = 7;

    /** An order number of each marketplace, and the number of its package where the marketplace has one. */
    private const NUMBERS = [
        'amazon' => ['171-0000001-0000001', ''],
        'trendyol' => ['10234567890', '3012345678'],
        'noon' => ['NO-1', ''],
    ];

    private const BUYER_AS_NOON_GIVES_IT = [
        'first_name' => 'Test', 'last_name' => 'Buyer', 'city' => 'Riyadh', 'administrative_division' => 'Riyadh Region',
    ];

    /** @var array<string, SalesChannelAccount> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        ChannelOperations::flush();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        AuditLogger::forget();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: StorefrontLifecycle::settingName(country: ''));
        $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists('audit_logs'));
        $this->theMarketplacesAnswer();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.default_country' => self::MARKET,
            'gcc.storefronts.countries' => [
                self::MARKET => ['path' => 'sa', 'currency' => 'SAR', 'active' => true],
                'KW' => ['path' => 'kw', 'currency' => 'KWD', 'active' => true],
            ],
            OrderPlacedAfterTheStop::SETTING => OrderPlacedAfterTheStop::HELD_FOR_A_PERSON,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function marketplaces(): array
    {
        return ['Amazon' => ['amazon'], 'Trendyol' => ['trendyol'], 'noon' => ['noon']];
    }

    // ---- the hold, the release and the resume, at each marketplace ---------------------------------------------------

    #[DataProvider('marketplaces')]
    public function test_an_order_placed_after_the_stop_is_imported_and_reserved_and_waits_for_a_person(string $channel): void
    {
        $this->stopTheMarket();
        $order = $this->ordered($channel, self::BOUGHT_AFTER);

        $this->assertIsHeld($order);
        $this->assertSame(2, $this->figures()[1], 'its units are promised, so nobody else is sold them');

        [$waiting] = $this->waiting();
        $this->assertSame([$order->external_order_id, 'new', $order->account_id], [$waiting->reference, $waiting->state, $waiting->accountId]);
        $this->assertSame([self::MARKET, self::STOPPED_AT, self::BOUGHT_AFTER], $this->factsOf($waiting));
        $this->assertSame(1, app(AttentionCollector::class)->summary()['by_source'][OrderPlacedAfterTheStop::ATTENTION_SOURCE]);
    }

    #[DataProvider('marketplaces')]
    public function test_an_order_placed_before_the_stop_is_dispatched_while_its_market_is_stopped(string $channel): void
    {
        $this->stopTheMarket();
        $order = $this->ordered($channel, self::BOUGHT_BEFORE, foundAt: self::FOUND_LATE);

        $this->assertSame([], $this->waiting());
        $this->assertGoesOn($order);
    }

    /** @return array<string, array{string}> the two stops the default storefront is never given */
    public static function stopsOfAnotherMarket(): array
    {
        return ['maintenance' => [StorefrontLifecycle::MAINTENANCE], 'redirect' => [StorefrontLifecycle::REDIRECT]];
    }

    /** The rule is about the market an account sells in and about its stopping, not about the default storefront and one way to stop. */
    #[DataProvider('stopsOfAnotherMarket')]
    public function test_another_market_that_stopped_in_another_way_holds_its_own_orders_and_no_other_markets(string $mode): void
    {
        $this->openAnotherMarket();
        $kuwaits = $this->accountOf('trendyol');
        $kuwaits->forceFill(['settings' => [ChannelSettings::MARKET => self::ANOTHER_MARKET] + (array) $kuwaits->settings])->save();
        $this->stopTheMarket(country: self::ANOTHER_MARKET, mode: $mode);

        $before = $this->ordered('trendyol', self::BOUGHT_BEFORE, foundAt: self::FOUND_LATE);
        $after = $this->ordered('trendyol', self::BOUGHT_AFTER, number: $this->anotherNumberOf('trendyol'));
        $saudi = $this->ordered('amazon', self::BOUGHT_AFTER);

        $this->assertIsHeld($after);
        [$waiting] = $this->waiting();
        $this->assertSame([$after->external_order_id, 1], [$waiting->reference, count($this->waiting())]);
        $this->assertSame([self::ANOTHER_MARKET, self::STOPPED_AT, self::BOUGHT_AFTER], $this->factsOf($waiting));
        $this->assertGoesOn($before);
        $this->assertGoesOn($saudi);
    }

    #[DataProvider('marketplaces')]
    public function test_a_person_lets_one_order_through_and_that_one_alone_goes_on(string $channel): void
    {
        $this->stopTheMarket();
        $chosen = $this->ordered($channel, self::BOUGHT_AFTER);
        $other = $this->ordered($channel, self::BOUGHT_AFTER, number: $this->anotherNumberOf($channel));

        $this->assertSame(['ok' => true, 'refusal' => null], $this->release($chosen));
        $this->assertSame([0, 0], [DB::table('orders')->count(), $this->buyersRead()], 'letting an order through sends and makes nothing by itself');

        $this->assertGoesOn($chosen);
        $this->assertIsHeld($other);
        $this->assertSame([$other->external_order_id], array_column($this->waiting(), 'reference'));
    }

    #[DataProvider('marketplaces')]
    public function test_when_the_market_sells_again_the_held_orders_go_on_without_anyone(string $channel): void
    {
        $this->stopTheMarket();
        $order = $this->ordered($channel, self::BOUGHT_AFTER);
        $this->assertIsHeld($order);

        $this->resumeTheMarket();

        $this->assertSame([], $this->waiting());
        $this->assertGoesOn($order);
        $this->assertSame(0, ChannelAttentionReview::count(), 'nobody had to let it through');
    }

    // ---- the readings of the setting, and the platform without storefronts -------------------------------------------

    #[DataProvider('marketplaces')]
    public function test_as_the_setting_ships_an_order_placed_after_the_stop_is_dispatched_like_any_other(string $channel): void
    {
        config([OrderPlacedAfterTheStop::SETTING => $this->theShippedReading()]);
        $this->stopTheMarket();
        $order = $this->ordered($channel, self::BOUGHT_AFTER);

        $this->assertNull(app(AttentionRegistry::class)->find(OrderPlacedAfterTheStop::ATTENTION_SOURCE), 'and the list has no such source');
        $this->assertGoesOn($order);
    }

    /** @return array<string, array{mixed}> */
    public static function readingsNobodyDefined(): array
    {
        return [
            'nothing' => [null],
            'empty' => [''],
            'a switch' => [true],
            'the word in capitals' => ['HELD_FOR_A_PERSON'],
            'another word' => ['held'],
        ];
    }

    #[DataProvider('readingsNobodyDefined')]
    public function test_a_reading_nobody_defined_is_what_the_platform_does_today(mixed $reading): void
    {
        config([OrderPlacedAfterTheStop::SETTING => $reading]);
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);

        $this->assertNull(app(AttentionRegistry::class)->find(OrderPlacedAfterTheStop::ATTENTION_SOURCE));
        $this->assertGoesOn($order);
    }

    #[DataProvider('marketplaces')]
    public function test_without_storefronts_there_is_no_market_to_stop_and_nothing_is_held(string $channel): void
    {
        $this->stopTheMarket();
        config(['gcc.storefronts.enabled' => false]);
        $order = $this->ordered($channel, self::BOUGHT_AFTER);

        $this->assertSame([], $this->waiting());
        $this->assertGoesOn($order);
    }

    public function test_the_shipped_reading_asks_the_database_nothing_about_an_order(): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER)->load('account');
        config([OrderPlacedAfterTheStop::SETTING => $this->theShippedReading()]);
        $rule = app(OrderPlacedAfterTheStop::class);

        DB::enableQueryLog();
        $held = $rule->holds($order);

        $this->assertSame([false, []], [$held, DB::getQueryLog()]);
    }

    public function test_an_account_that_names_no_market_is_not_stopped(): void
    {
        $this->account->forceFill(['settings' => ['storefront_code' => ''] + (array) $this->account->settings])->save();
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);

        $this->assertSame([], $this->waiting());
        $this->assertGoesOn($order);
    }

    // ---- an order a webhook announces ---------------------------------------------------------------------------------

    public function test_an_order_a_webhook_announces_while_the_market_is_stopped_is_received_and_held_like_an_imported_one(): void
    {
        app(ChannelCredentialStore::class)->save($this->account, ['webhook_api_key' => 'webhook-key-555']);
        $this->stopTheMarket();
        $boughtAt = CarbonImmutable::parse(self::BOUGHT_AFTER);
        $this->travelTo($boughtAt->addMinutes(5));

        $this->postJson('/api/sales-channel-webhooks/' . $this->account->id, TrendyolFixtures::package([
            'orderDate' => $boughtAt->getTimestampMs() + (int) config('sales_channels.trendyol.order_date_offset_milliseconds'),
            'whoPays' => 1,
            'lines' => [TrendyolFixtures::line(['barcode' => 'SKU-1'])],
        ]), ['x-api-key' => 'webhook-key-555'])->assertOk()->assertJsonPath('counts.applied', 1);

        $order = ExternalOrderMapping::sole();
        app(DynamicFulfillmentRoutingEngine::class)->route($order);
        $this->assertSame(2, $this->figures()[1], 'its units are promised');
        $this->assertSame([self::MARKET, self::STOPPED_AT, self::BOUGHT_AFTER], $this->factsOf($this->waiting()[0]));
        $this->assertIsHeld($order);
    }

    // ---- the scheduled run --------------------------------------------------------------------------------------------

    public function test_the_scheduled_run_passes_a_held_order_by_and_it_takes_the_place_of_none_that_may_go(): void
    {
        $this->dispatchesByItself();
        $this->stopTheMarket();
        $held = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $mayGo = $this->ordered('trendyol', self::BOUGHT_BEFORE, foundAt: self::FOUND_LATE, number: $this->anotherNumberOf('trendyol'));

        $this->artisan('channels:dispatch', ['--limit' => 1])->expectsOutputToContain('materialized 1')->assertSuccessful();
        $this->artisan('channels:dispatch')->expectsOutputToContain('No order is waiting')->assertSuccessful();

        $this->assertSame([null, 1], [$held->refresh()->order_id, DB::table('orders')->count()]);
        $this->assertNotNull($mayGo->refresh()->order_id);
    }

    public function test_the_scheduled_run_carries_the_order_a_person_let_through_and_the_rest_when_the_market_sells_again(): void
    {
        $this->dispatchesByItself();
        $this->stopTheMarket();
        $chosen = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $other = $this->ordered('trendyol', self::BOUGHT_AFTER, number: $this->anotherNumberOf('trendyol'));

        $this->release($chosen);
        $this->artisan('channels:dispatch')->expectsOutputToContain('materialized 1')->assertSuccessful();
        $this->assertNotNull($chosen->refresh()->order_id);
        $this->assertNull($other->refresh()->order_id);

        $this->resumeTheMarket();
        $this->artisan('channels:dispatch')->expectsOutputToContain('materialized 1')->assertSuccessful();
        $this->assertNotNull($other->refresh()->order_id);
    }

    public function test_as_the_setting_ships_the_scheduled_run_dispatches_every_open_order_of_a_stopped_market(): void
    {
        config([OrderPlacedAfterTheStop::SETTING => $this->theShippedReading()]);
        $this->dispatchesByItself();
        $this->stopTheMarket();
        $this->ordered('trendyol', self::BOUGHT_AFTER);
        $this->ordered('trendyol', self::BOUGHT_BEFORE, foundAt: self::FOUND_LATE, number: $this->anotherNumberOf('trendyol'));

        $this->artisan('channels:dispatch')->expectsOutputToContain('materialized 2')->assertSuccessful();
    }

    // ---- what is not known holds the order ----------------------------------------------------------------------------

    /** @return array<string, array{Closure}> each leaves the Saudi market stopped without anybody having recorded since when */
    public static function stopsWithoutABeginning(): array
    {
        return [
            'a pause recorded before the record kept its stops' => [static fn (self $test) => $test->recordThePauseTheWayItUsedToBe()],
            'a market nobody ever opened' => [static fn (self $test) => config(['gcc.storefronts.default_country' => 'KW'])],
            'a market opened long before the order, that lost something it needs to sell' => [static function (self $test): void {
                $test->travelTo(CarbonImmutable::parse(self::BOUGHT_BEFORE)->subMonth());
                $test->activateStorefrontFor(self::MARKET);
                $test->travelTo(CarbonImmutable::parse(self::STOPPED_AT));
                config(['gcc.storefronts.default_country' => 'KW']);
            }],
        ];
    }

    #[DataProvider('stopsWithoutABeginning')]
    public function test_a_stop_without_a_known_beginning_holds_every_order_that_has_no_shipment(Closure $stop): void
    {
        $known = $this->ordered('trendyol', self::BOUGHT_BEFORE);
        $this->travelTo(CarbonImmutable::parse(self::STOPPED_AT));
        $stop($this);

        $this->assertIsHeld($known);
        [$waiting] = $this->waiting();
        $this->assertSame([self::MARKET, null, self::BOUGHT_BEFORE], $this->factsOf($waiting), 'and the list says that nobody recorded it');
    }

    public function test_an_order_without_a_time_is_judged_by_when_we_first_imported_it(): void
    {
        $knownBefore = $this->ordered('trendyol', null, foundAt: self::BOUGHT_BEFORE);
        $this->stopTheMarket();
        $foundAfter = $this->ordered('trendyol', null, foundAt: self::FOUND_LATE, number: $this->anotherNumberOf('trendyol'));

        $this->assertIsHeld($foundAfter);
        [$waiting] = $this->waiting();
        $this->assertSame([self::MARKET, self::STOPPED_AT, null], $this->factsOf($waiting));
        $this->assertGoesOn($knownBefore);
    }

    /** Our own clock is the one that is believed: whatever time the marketplace gives, an order we already had cannot have been placed later. */
    public function test_an_order_we_had_before_the_stop_was_placed_before_it_whatever_its_marketplace_says(): void
    {
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER, foundAt: self::BOUGHT_BEFORE);
        $this->stopTheMarket();
        $this->travelTo(CarbonImmutable::parse(self::FOUND_LATE));

        $this->assertSame([], $this->waiting());
        $this->assertGoesOn($order);
    }

    /** @return array<string, array{string, string, string}> the marketplace, the platform's time zone, and how long before the stop is still doubted */
    public static function clocksOfTheMarketplaces(): array
    {
        return [
            'Amazon names the zone' => ['amazon', 'Asia/Riyadh', '5 minutes'],
            'Trendyol shifts its time by three hours' => ['trendyol', 'Asia/Riyadh', '3 hours 5 minutes'],
            'noon, read in the zone of the shop' => ['noon', 'Asia/Riyadh', '3 hours 5 minutes'],
            'noon, where the shop keeps UTC' => ['noon', 'UTC', '5 minutes'],
        ];
    }

    #[DataProvider('clocksOfTheMarketplaces')]
    public function test_a_marketplaces_clock_is_believed_only_beyond_what_it_may_be_wrong_by(string $channel, string $zone, string $doubt): void
    {
        $this->inTheZone($zone, function () use ($channel, $doubt): void {
            $this->stopTheMarket();
            $edge = CarbonImmutable::parse(self::STOPPED_AT)->sub($doubt);
            $justBefore = $edge->subSecond()->toDateTimeString();
            $doubted = $this->ordered($channel, $edge->toDateTimeString(), foundAt: self::FOUND_LATE);
            $before = $this->ordered($channel, $justBefore, foundAt: self::FOUND_LATE, number: $this->anotherNumberOf($channel));

            $this->assertIsHeld($doubted);
            $this->assertGoesOn($before);
        });
    }

    // ---- several stops ------------------------------------------------------------------------------------------------

    public function test_an_order_placed_during_an_earlier_stop_is_held_again_and_one_placed_while_the_market_sold_is_not(): void
    {
        $this->stopTheMarket();
        $duringTheFirst = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $this->resumeTheMarket('2026-11-11 09:00:00');
        $betweenThem = $this->ordered('trendyol', '2026-11-11 14:00:00', foundAt: '2026-11-12 19:00:00', number: $this->anotherNumberOf('trendyol'));
        $this->stopTheMarket('2026-11-12 18:00:00');
        $this->travelTo(CarbonImmutable::parse('2026-11-12 20:00:00'));

        $this->assertIsHeld($duringTheFirst);
        [$waiting] = $this->waiting();
        $this->assertSame([self::MARKET, self::STOPPED_AT, self::BOUGHT_AFTER], $this->factsOf($waiting), 'it names the stop the order came after');
        $this->assertGoesOn($betweenThem);
    }

    public function test_an_order_a_person_let_through_is_not_held_by_a_later_stop(): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $this->release($order);
        $this->resumeTheMarket('2026-11-11 09:00:00');
        $this->stopTheMarket('2026-11-12 18:00:00');

        $this->assertGoesOn($order);
    }

    // ---- an order and its packages ------------------------------------------------------------------------------------

    public function test_a_package_cut_from_an_order_we_had_before_the_stop_goes_on_with_it(): void
    {
        $this->ordered('trendyol', null, foundAt: self::BOUGHT_BEFORE);
        $this->stopTheMarket();
        $cutLater = $this->ordered('trendyol', null, foundAt: self::FOUND_LATE, package: '3012345699');

        $this->assertSame([], $this->waiting());
        $this->assertGoesOn($cutLater);
    }

    public function test_letting_one_package_through_lets_its_order_through_and_no_other_order_of_that_number(): void
    {
        $this->stopTheMarket();
        $package = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $sibling = $this->ordered('trendyol', self::BOUGHT_AFTER, package: '3012345699');
        $sameNumberElsewhere = $this->ordered('amazon', self::BOUGHT_AFTER, number: $package->external_order_id);
        $this->assertCount(3, $this->waiting());

        $this->assertTrue($this->release($package)['ok']);

        $this->assertSame([$sameNumberElsewhere->account_id], array_column($this->waiting(), 'accountId'));
        $this->assertGoesOn($sibling);
        $this->assertIsHeld($sameNumberElsewhere);
    }

    // ---- what is not ours to hold -------------------------------------------------------------------------------------

    public function test_an_order_cancelled_at_the_marketplace_leaves_the_list_and_gives_its_units_back(): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $this->ordered('trendyol', self::BOUGHT_AFTER, foundAt: self::FOUND_LATE, status: ChannelOrderStatus::Cancelled);

        $this->assertSame([[], 0], [$this->waiting(), $this->figures()[1]]);
        $blockers = $this->dispatcher()->dispatch($order->refresh())->blockers;
        $this->assertContains('order_not_open', $blockers);
        $this->assertNotContains(OrderPlacedAfterTheStop::BLOCKER, $blockers, 'there is nothing left to decide about it');
    }

    /** @return array<string, array{Closure}> each makes the order below one the application would not turn into a shipment anyway */
    public static function ordersWeWouldNotShip(): array
    {
        return [
            'the marketplace ships it' => [self::theOrderBecomes(['fulfillment_mode' => FulfillmentMode::Fba->value])],
            'nobody knows who ships it' => [self::theOrderBecomes(['fulfillment_mode' => FulfillmentMode::Unknown->value])],
            'it has an order of ours already' => [self::theOrderBecomes(['order_id' => 100001])],
            'the reference of its shipment is known' => [self::theOrderBecomes(['shipment_reference' => 'O-1'])],
            'a shipment is linked to it' => [self::theOrderBecomes(['shipment_link_state' => ExternalOrderMapping::LINK_LINKED])],
            'a person has to settle which shipment is its' => [self::theOrderBecomes(['shipment_link_state' => ExternalOrderMapping::LINK_NEEDS_REVIEW])],
            'its shipment is claimed by another order as well' => [self::theOrderBecomes(['shipment_link_state' => ExternalOrderMapping::LINK_CONFLICT])],
            'the provider makes the shipments of its account' => [static fn (self $test) => $test->account
                ->forceFill(['settings' => ['shipment_creation' => 'provider_direct'] + (array) $test->account->settings])->save()],
            'no order is dispatched at all' => [static fn (self $test) => config(['sales_channels.managed_dispatch_enabled' => false])],
        ];
    }

    #[DataProvider('ordersWeWouldNotShip')]
    public function test_an_order_the_application_would_not_ship_is_not_held(Closure $notOurs): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $this->assertCount(1, $this->waiting());

        $notOurs($this, $order);

        $this->assertSame([], $this->waiting());
        $verdict = app(DispatchGate::class)->evaluate($order->refresh());
        $this->assertFalse($verdict->open());
        $this->assertNotContains(OrderPlacedAfterTheStop::BLOCKER, $verdict->blockers, 'what stands in its way is named, and it is not the stop');
    }

    // ---- the decision of a person -------------------------------------------------------------------------------------

    public function test_a_release_says_who_and_why_and_its_line_is_filed_under_the_market(): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);

        $this->assertTrue($this->release($order, note: '  ' . self::WHY . '  ')['ok']);

        $review = ChannelAttentionReview::sole();
        $this->assertSame([
            'source' => OrderPlacedAfterTheStop::ATTENTION_SOURCE,
            'source_row_id' => $order->id,
            'reference' => $order->external_order_id,
            'observed_state' => 'new',
            'reviewed_by' => self::ADMIN,
            'outcome' => ChannelAttentionReview::LET_THROUGH,
            'note' => self::WHY,
            'alert_state' => ChannelAttentionReview::CLOSED,
        ], $review->only(['source', 'source_row_id', 'reference', 'observed_state', 'reviewed_by', 'outcome', 'note', 'alert_state']));
        $this->assertSame(now()->toDateTimeString(), $review->reviewed_at->toDateTimeString());

        $line = DB::table('audit_logs')->where('action', 'sales_channel.attention_released')->sole();
        $said = json_decode((string) $line->context, true);
        $atTheTimeOf = static fn (string $fact): string => CarbonImmutable::parse($said[$fact])->toDateTimeString();
        $this->assertSame([self::MARKET, (string) $order->id], [$line->storefront_country, (string) $line->subject_id]);
        $this->assertSame([self::MARKET, self::WHY], [$said['market'], $said['why']]);
        $this->assertSame([self::ADMIN, $order->external_order_id], [$said['by'], $said['reference']]);
        $this->assertSame([self::STOPPED_AT, self::BOUGHT_AFTER], [$atTheTimeOf('stopped_since'), $atTheTimeOf('ordered_at')]);
    }

    /** @return array<string, array{string, Closure}> the refusal, and what is wrong with the attempt */
    public static function releasesThatAreRefused(): array
    {
        return [
            'nobody says why' => ['attention_a_release_needs_a_reason',
                static fn (self $test, ExternalOrderMapping $order): array => $test->release($order, note: "  \n")],
            'nobody says who' => ['attention_review_needs_a_named_person',
                static fn (self $test, ExternalOrderMapping $order): array => $test->release($order, by: 0)],
            'there is nowhere to record it' => ['attention_reviews_table_not_migrated', static function (self $test, ExternalOrderMapping $order): array {
                Schema::drop('channel_attention_reviews');

                return $test->release($order);
            }],
            'the trail cannot be written' => ['attention_review_could_not_be_recorded', static function (self $test, ExternalOrderMapping $order): array {
                Schema::table('audit_logs', static fn (Blueprint $table) => $table->dropColumn('action'));

                return $test->release($order);
            }],
        ];
    }

    #[DataProvider('releasesThatAreRefused')]
    public function test_a_release_that_would_not_stand_in_the_record_leaves_the_order_held(string $refusal, Closure $attempt): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);

        $this->assertSame(['ok' => false, 'refusal' => $refusal], $attempt($this, $order));

        $this->assertIsHeld($order);
        $this->assertCount(1, $this->waiting());
        $this->assertSame(0, Schema::hasTable('channel_attention_reviews') ? ChannelAttentionReview::count() : 0);
    }

    /** @return array<string, array{Closure}> each takes the held order out of a person's hands before they press the button */
    public static function ordersNoLongerHeld(): array
    {
        return [
            'somebody let it through' => [static fn (self $test, ExternalOrderMapping $order) => $test->release($order)],
            'the marketplace cancelled it' => [self::theOrderBecomes(['status' => ChannelOrderStatus::Cancelled->value])],
            'its market sells again' => [static fn (self $test) => $test->resumeTheMarket()],
        ];
    }

    #[DataProvider('ordersNoLongerHeld')]
    public function test_there_is_nothing_to_let_through_once_the_order_is_no_longer_held(Closure $meanwhile): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $meanwhile($this, $order);
        $recorded = ChannelAttentionReview::count();

        $this->assertSame(['ok' => false, 'refusal' => 'attention_this_order_is_no_longer_held'], $this->release($order, by: 11));
        $this->assertSame($recorded, ChannelAttentionReview::count());
    }

    public function test_an_order_placed_before_the_stop_cannot_be_let_through_because_it_was_never_held(): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_BEFORE, foundAt: self::FOUND_LATE);

        $this->assertSame('attention_this_order_is_no_longer_held', $this->release($order)['refusal']);
        $this->assertSame(0, ChannelAttentionReview::count());
    }

    /** Letting an order through is the only thing to do about it here, and it is done to nothing else: any other row's outcome is unknown. */
    public function test_a_held_order_is_let_through_and_no_other_row_ever_is(): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $actions = app(AttentionActions::class);
        $notAllowed = ['ok' => false, 'refusal' => 'attention_action_not_allowed_for_this_source'];

        $source = OrderPlacedAfterTheStop::ATTENTION_SOURCE;
        $this->assertSame($notAllowed, $actions->putBack($source, $order->id, self::ADMIN, self::WHY));
        $this->assertSame($notAllowed, $actions->review($source, $order->id, self::ADMIN, ChannelAttentionReview::NO_LONGER_RELEVANT, self::WHY));

        foreach (app(AttentionRegistry::class)->declared() as $source) {
            $isTheOne = $source->key === OrderPlacedAfterTheStop::ATTENTION_SOURCE;
            $this->assertSame($isTheOne, $source->allows(AttentionSource::RELEASE), $source->key);
            if (!$isTheOne) {
                $this->assertSame($notAllowed, $actions->release($source->key, $order->id, self::ADMIN, self::WHY), $source->key);
            }
        }
    }

    // ---- a stop while an order is on its way through ------------------------------------------------------------------

    public function test_a_stop_that_comes_while_the_buyer_is_read_is_seen_before_the_shipment_is_made(): void
    {
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $this->resumeTheMarket('2026-11-11 09:00:00');
        $this->theMarketplacesAnswer(meanwhile: fn () => $this->stopTheMarket('2026-11-11 09:00:01'));

        $outcome = $this->dispatcher()->dispatch($order->refresh());

        $this->assertSame([DispatchOutcome::BLOCKED, OrderPlacedAfterTheStop::BLOCKER], [$outcome->state, $outcome->reason]);
        $this->assertSame(0, DB::table('orders')->count());
    }

    /** @return array<string, array{Closure}> each lets the held order go on */
    public static function waysOutOfTheHold(): array
    {
        return [
            'a person lets it through' => [static fn (self $test, ExternalOrderMapping $order) => $test->assertTrue($test->release($order)['ok'])],
            'its market sells again' => [static fn (self $test) => $test->resumeTheMarket('2026-11-11 12:00:00')],
        ];
    }

    /** To hold an order is a decision about it and no failure of its own: it is not counted, or the last attempt would be spent on the hold. */
    #[DataProvider('waysOutOfTheHold')]
    public function test_an_order_held_on_its_last_attempt_is_still_carried_by_the_scheduled_run(Closure $letItGoOn): void
    {
        $this->dispatchesByItself();
        $this->stopTheMarket();
        $order = $this->ordered('trendyol', self::BOUGHT_AFTER);
        $this->resumeTheMarket('2026-11-11 09:00:00');
        $failedSoFar = (int) config('sales_channels.dispatch.max_attempts') - 1;
        ChannelOrderDispatch::create([
            'mapping_id' => $order->id, 'account_id' => $order->account_id, 'state' => DispatchState::Blocked->value,
            'reason_code' => 'recipient_read_failed', 'attempts' => $failedSoFar,
        ]);
        $this->theMarketplacesAnswer(meanwhile: fn () => $this->stopTheMarket('2026-11-11 09:00:01'));

        $this->artisan('channels:dispatch')->expectsOutputToContain('blocked 1')->assertSuccessful();

        $row = ChannelOrderDispatch::sole();
        $this->assertSame([OrderPlacedAfterTheStop::BLOCKER, $failedSoFar, null], [$row->reason_code, $row->attempts, $row->claim_token]);
        $this->assertCount(1, $this->waiting());

        $this->theMarketplacesAnswer();
        $letItGoOn($this, $order);

        $this->artisan('channels:dispatch')->expectsOutputToContain('materialized 1')->assertSuccessful();
        $this->assertNotNull($order->refresh()->order_id);
    }

    public function test_any_other_refusal_found_after_the_buyer_was_read_counts_as_an_attempt(): void
    {
        $order = $this->ordered('trendyol', self::BOUGHT_BEFORE);
        $this->theMarketplacesAnswer(meanwhile: fn () => self::theOrderBecomes(['status' => ChannelOrderStatus::Cancelled->value])($this, $order));

        $this->dispatcher()->dispatch($order);

        $row = ChannelOrderDispatch::sole();
        $this->assertSame(['order_not_open', 1], [$row->reason_code, $row->attempts]);
    }

    // ---- helpers ------------------------------------------------------------------------------------------------------

    private function stopTheMarket(string $at = self::STOPPED_AT, string $country = self::MARKET, string $mode = StorefrontLifecycle::BROWSE_ONLY): void
    {
        $this->travelTo(CarbonImmutable::parse($at));
        app(StorefrontLifecycle::class)
            ->pause(country: $country, mode: $mode, by: self::PERSON, reason: 'Decision of the operations meeting');
    }

    /** Opened by the steps a person takes, long before any order here, so that its record says since when it sold. */
    private function openAnotherMarket(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::BOUGHT_BEFORE)->subMonth());
        $this->buildStorefrontLegalDocumentsTable();
        $this->publishRequiredLegalDocuments(country: self::ANOTHER_MARKET, activated: false);
        $this->approveNoTaxFor(self::ANOTHER_MARKET);
        $storefronts = app(StorefrontLifecycle::class);
        $storefronts->markReady(country: self::ANOTHER_MARKET, by: self::PERSON, reason: 'Decision of the launch meeting');
        $storefronts->activate(country: self::ANOTHER_MARKET, by: self::PERSON, reference: 'Minutes of the launch meeting', reason: 'Decision of the launch meeting');
    }

    private function resumeTheMarket(string $at = '2026-11-11 09:00:00'): void
    {
        $this->travelTo(CarbonImmutable::parse($at));
        app(StorefrontLifecycle::class)->resume(country: self::MARKET, by: self::PERSON, reason: 'The company may sell again');
    }

    /** A paused storefront as its record was written before it said when each stop began. */
    private function recordThePauseTheWayItUsedToBe(): void
    {
        $record = ['state' => StorefrontLifecycle::PAUSED, 'mode' => StorefrontLifecycle::BROWSE_ONLY, 'changed_at' => now()->toIso8601String()];
        DB::table('business_settings')->updateOrInsert(['type' => StorefrontLifecycle::settingName(self::MARKET)], ['value' => json_encode($record)]);
        clearWebConfigCacheKeys();
    }

    /** What an installation runs with until somebody chooses: the default of the configuration, which is also the word `.env.example` carries. */
    private function theShippedReading(): mixed
    {
        $shipped = data_get(require config_path('gcc.php'), 'sales_channels.dispatch.an_order_placed_after_the_stop');
        $this->assertSame(OrderPlacedAfterTheStop::DISPATCHED_AS_TODAY, $shipped, 'or GCC_CHANNEL_ORDER_PLACED_AFTER_THE_STOP is set to another word in this shell');

        return $shipped;
    }

    /** @param array<string, mixed> $attributes */
    private static function theOrderBecomes(array $attributes): Closure
    {
        return static fn (self $test, ExternalOrderMapping $order): bool => $order->forceFill($attributes)->save();
    }

    private function dispatchesByItself(): void
    {
        $this->account->forceFill(['settings' => ['dispatch_mode' => 'auto'] + (array) $this->account->settings])->save();
    }

    /** An order as its marketplace sends it: bought at one time and found by our import at another, five minutes later unless the case says so. */
    private function ordered(
        string $channel,
        ?string $boughtAt,
        ?string $foundAt = null,
        ?string $number = null,
        ?string $package = null,
        ChannelOrderStatus $status = ChannelOrderStatus::New,
    ): ExternalOrderMapping {
        $this->travelTo($foundAt === null ? CarbonImmutable::parse($boughtAt)->addMinutes(5) : CarbonImmutable::parse($foundAt));
        [$itsNumber, $itsPackage] = self::NUMBERS[$channel];
        $number ??= $itsNumber;
        $package ??= $itsPackage === '' || $number === $itsNumber ? $itsPackage : '30' . substr($number, -8);
        $this->placedOrders[$package] = $number;

        $lines = [$this->remoteLine('44000000000001', 'SKU-1', null, 2, '200')];
        $order = $this->remoteOrder($number, $package, $status, $lines, now()->toDateTimeString(), [
            'purchasedAt' => $boughtAt === null ? null : CarbonImmutable::parse($boughtAt),
            'fulfillmentMode' => FulfillmentMode::MerchantManaged,
            'paymentMethod' => 'CreditCard',
            'isCod' => false,
        ]);
        $mapping = app(ChannelOrderIngestor::class)->ingest($this->accountOf($channel), $order)->mapping;
        app(DynamicFulfillmentRoutingEngine::class)->route($mapping->refresh());

        return $mapping->refresh();
    }

    private function anotherNumberOf(string $channel): string
    {
        return ['amazon' => '171-0000002-0000002', 'trendyol' => '10234567891', 'noon' => 'NO-2'][$channel];
    }

    /** The account of a marketplace, opened and approved the way the dispatch world opens Trendyol's. */
    private function accountOf(string $channel): SalesChannelAccount
    {
        return $this->accounts[$channel] ??= match ($channel) {
            'trendyol' => $this->account,
            'amazon' => $this->openedForDispatch($this->amazonAccount()),
            'noon' => $this->openedForDispatch($this->noonAccount()),
        };
    }

    private function openedForDispatch(SalesChannelAccount $account): SalesChannelAccount
    {
        $account->forceFill([
            'settings' => ['shipment_creation' => 'app'] + (array) $account->settings,
            'capability_approvals' => ['buyer_data_transfer' => ['by' => 1, 'reason' => 'owner approved']] + (array) $account->capability_approvals,
        ])->save();
        SalesChannelProductMapping::create([
            'account_id' => $account->id, 'product_id' => 10, 'listing_key' => 'SKU-1', 'external_sku' => 'SKU-1', 'status' => 'mapped',
            'stock_location_id' => $this->torodLocation->id,
        ]);

        return $account->fresh();
    }

    /** The three marketplaces, asked for the buyer of an order. Whatever else is asked of them fails the test. */
    private function theMarketplacesAnswer(?Closure $meanwhile = null): void
    {
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($meanwhile) {
            $url = $request->url();
            if ($this->readsABuyer($request) && $meanwhile !== null) {
                $meanwhile();
            }

            return match (true) {
                str_contains($url, 'api.amazon.com/auth/o2/token') => Http::response(['access_token' => 'Atza|token', 'expires_in' => 3600]),
                str_contains($url, 'noon.partners/identity/') => Http::response('', 200, ['Set-Cookie' => 'noon_session=abc123; Path=/']),
                str_contains($url, '/orders/2026-01-01/orders/') => Http::response(
                    ['order' => AmazonFixtures::order(basename((string) strtok($url, '?')), 'MERCHANT')],
                ),
                str_contains($url, '/customer-details/get') => Http::response(self::BUYER_AS_NOON_GIVES_IT),
                str_contains($url, '/v2/orders') => Http::response($this->trendyolPackage((string) $request->data()['shipmentPackageIds'])),
                default => null,
            };
        });
    }

    /** @return array<string, mixed> the page of one package, as Trendyol answers it */
    private function trendyolPackage(string $package): array
    {
        return TrendyolFixtures::stream([TrendyolFixtures::package([
            'shipmentPackageId' => (int) $package, 'shipmentNumber' => (int) $package, 'orderNumber' => $this->placedOrders[$package],
        ])]);
    }

    private function readsABuyer(Request $request): bool
    {
        return preg_match('#/orders/2026-01-01/orders/|/customer-details/get|/v2/orders#', $request->url()) === 1;
    }

    private function buyersRead(): int
    {
        return Http::recorded(fn (Request $request): bool => $this->readsABuyer($request))->count();
    }

    /** @return array{ok: bool, refusal: ?string} */
    private function release(ExternalOrderMapping $order, string $note = self::WHY, int $by = self::ADMIN): array
    {
        return app(AttentionActions::class)->release(sourceKey: OrderPlacedAfterTheStop::ATTENTION_SOURCE, id: $order->id, adminId: $by, note: $note);
    }

    /** @return list<AttentionItem> */
    private function waiting(): array
    {
        return app(AttentionCollector::class)->items(OrderPlacedAfterTheStop::ATTENTION_SOURCE);
    }

    /** @return array{?string, ?string, ?string} the market, the time of the stop and the time the buyer ordered, as the list gives them */
    private function factsOf(AttentionItem $item): array
    {
        $this->assertSame(['market', 'stopped_since', 'ordered_at'], array_keys($item->facts));

        return [$item->facts['market'], $item->facts['stopped_since']?->toDateTimeString(), $item->facts['ordered_at']?->toDateTimeString()];
    }

    private function assertIsHeld(ExternalOrderMapping $order): void
    {
        $soFar = [DB::table('orders')->count(), $this->buyersRead()];

        $outcome = $this->dispatcher()->dispatch($order->refresh(), adminId: self::ADMIN);

        $this->assertSame([DispatchOutcome::BLOCKED, [OrderPlacedAfterTheStop::BLOCKER]], [$outcome->state, $outcome->blockers]);
        $this->assertSame($soFar, [DB::table('orders')->count(), $this->buyersRead()], 'no order was made and nothing was read about the buyer');
        $this->assertSame(0, ChannelOrderDispatch::where('mapping_id', $order->id)->count(), 'nor was an attempt claimed');
    }

    private function assertGoesOn(ExternalOrderMapping $order): void
    {
        $readSoFar = $this->buyersRead();

        $outcome = $this->dispatcher()->dispatch($order->refresh());

        $this->assertSame($readSoFar + 1, $this->buyersRead(), 'its buyer is read, which no held order comes to: ' . json_encode($outcome->blockers));
        if ($order->sales_channel === 'noon') {
            $this->assertSame([DispatchOutcome::BLOCKED, 'recipient_incomplete'], [$outcome->state, $outcome->reason], 'noon gives no street');

            return;
        }
        $this->assertSame(DispatchOutcome::MATERIALIZED, $outcome->state, (string) $outcome->reason);
        $this->assertSame($outcome->internalOrderId, $order->refresh()->order_id);
    }

    private function inTheZone(string $zone, Closure $work): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set($zone);
        try {
            $work();
        } finally {
            date_default_timezone_set($original);
        }
    }
}
