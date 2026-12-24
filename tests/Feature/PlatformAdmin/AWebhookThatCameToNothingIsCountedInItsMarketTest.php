<?php

namespace Tests\Feature\PlatformAdmin;

use App\Enums\Fulfillment\EventOutcome;
use App\Models\PlatformAdminGrant;
use App\Models\SellerWebhookDelivery;
use App\Services\Fulfillment\ShipmentAccounts;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SeedsPlatformHealthData;
use Tests\Support\SeedsWebhookFailures;

/**
 * l:231, the webhook event: the events of a window that came to nothing, per market, and the alert they raise.
 *
 * Every row here is written by the part of the platform that handles it -- the processor of a courier's events, the address the payment gateway calls
 * and the dispatcher of a shop's own webhooks -- with only the outside world played. So what is pinned is not a list of words but the states those
 * parts really leave behind, and whose market each is in.
 */
class AWebhookThatCameToNothingIsCountedInItsMarketTest extends PlatformAdminTestCase
{
    use SeedsPlatformHealthData;
    use SeedsWebhookFailures;

    /** Orders of {@see SeedsPlatformHealthData::makeOrdersWithMarkets}, by the market each records. */
    private const SAUDI_ORDER = 901;

    private const KUWAITI_ORDER = 904;

    private const ORDER_OF_NO_MARKET = 905;

    private const NOTHING_FAILED = [
        'failed_events' => 0,
        'failed_carrier_events' => 0,
        'failed_payment_events' => 0,
        'failed_shop_deliveries' => 0,
        'failed_events_of_an_order' => 0,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 12:00:00');
        $this->createSalesChannelTables();
        $this->buildWebhookWorld();
        $this->makeOrdersWithMarkets();
        $this->grantShopMarkets();
    }

    public function test_an_event_the_courier_contradicts_is_a_failure_in_the_market_of_its_order(): void
    {
        $this->assertSame(EventOutcome::REJECTED_UNVERIFIED, $this->aCouriersEvent($this->aShipmentOf(self::KUWAITI_ORDER), courierConfirms: false));
        $this->assertSame(EventOutcome::REJECTED_UNVERIFIED, $this->aCouriersEvent($this->aShipmentOf(self::ORDER_OF_NO_MARKET), courierConfirms: false));

        $this->assertWebhooks(['KW' => ['failed_events' => 1, 'failed_carrier_events' => 1, 'failed_events_of_an_order' => 1]]);
        $this->assertUnattributed(['failed_events' => 1, 'failed_carrier_events' => 1, 'failed_events_of_an_order' => 1]);
    }

    public function test_an_event_that_failed_with_no_shipment_is_of_the_country_its_connection_names(): void
    {
        $this->assertSame(EventOutcome::FAILED, $this->anEventOfACourierTakenOutOfTheConfiguration(servesCountry: 'KW'));

        $this->assertWebhooks(['KW' => ['failed_events' => 1, 'failed_carrier_events' => 1]]);
        $this->assertUnattributed([]);
    }

    /** A carrier may have an account of each country beside the platform-wide one, and an event with no shipment is of the account it came in under. */
    public function test_an_event_with_no_shipment_is_of_the_country_whose_account_it_came_in_under(): void
    {
        (require database_path('migrations/2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php'))->up();
        $this->theCouriersConnectionServes('KW');
        $this->aCouriersEvent('TRD-NOBODY-KNOWS');
        $this->aCouriersEvent('TRD-NOBODY-KNOWS-EITHER');
        DB::table('provider_fulfillment_events')->where('external_reference', 'TRD-NOBODY-KNOWS')->update([ShipmentAccounts::COUNTRY_COLUMN => 'SA']);

        $this->travel(25)->hours();

        $this->assertWebhooks(array_fill_keys(['KW', 'SA'], ['failed_events' => 1, 'failed_carrier_events' => 1]));
    }

    /** An event may arrive before the reference it names is known, so it is tried again for a day; after that nothing takes it up any more. */
    public function test_an_event_no_shipment_was_found_for_is_a_failure_once_it_is_no_longer_tried_again(): void
    {
        $this->theCouriersConnectionServes('KW');
        $this->assertSame(EventOutcome::IGNORED_UNMATCHED, $this->aCouriersEvent('TRD-NOBODY-KNOWS'));

        $this->travel(23)->hours();
        $this->assertWebhooks([]);

        $this->travel(2)->hours();
        $this->assertWebhooks(['KW' => ['failed_events' => 1, 'failed_carrier_events' => 1]]);
    }

    /** A connection that names no country serves the default storefront's catalogue; whose event it was is a question that does not answer. */
    public function test_an_event_with_no_order_on_a_connection_that_names_no_country_is_in_no_market(): void
    {
        $this->theCouriersConnectionServes(null);
        $this->aCouriersEvent('TRD-NOBODY-KNOWS');
        $this->travel(25)->hours();

        $this->assertWebhooks([]);
        $this->assertUnattributed(['failed_events' => 1, 'failed_carrier_events' => 1]);
    }

    public function test_an_event_the_courier_could_not_be_asked_about_is_a_failure_once_it_is_no_longer_tried_again(): void
    {
        $this->assertSame(EventOutcome::RECEIVED, $this->aCouriersEvent($this->aShipmentOf(self::SAUDI_ORDER), courierConfirms: null));
        $this->assertWebhooks([]);

        $this->travel(25)->hours();
        $this->assertWebhooks(['SA' => ['failed_events' => 1, 'failed_carrier_events' => 1, 'failed_events_of_an_order' => 1]]);
    }

    public function test_an_event_that_was_applied_and_one_this_platform_asked_for_itself_are_no_failed_webhooks(): void
    {
        $this->assertSame(EventOutcome::APPLIED, $this->aCouriersEvent($this->aShipmentOf(self::SAUDI_ORDER)));
        $this->aCouriersEvent($this->aShipmentOf(self::KUWAITI_ORDER), courierConfirms: false);
        DB::table('provider_fulfillment_events')->where('outcome', EventOutcome::REJECTED_UNVERIFIED)->update(['source' => 'poll']);

        $this->travel(25)->hours();
        $this->assertWebhooks([]);
        $this->assertUnattributed([]);
    }

    public function test_a_payment_of_another_amount_than_the_one_asked_for_is_a_failure_in_the_storefront_it_was_started_in(): void
    {
        $this->assertSame('mismatch', $this->aPaymentEvent(id: 'pay-kw', about: ['storefront' => 'KW'], paid: '149.00'));
        $this->assertSame('mismatch', $this->aPaymentEvent(id: 'pay-nowhere', about: [], paid: '149.00'));

        $this->assertWebhooks(['KW' => ['failed_events' => 1, 'failed_payment_events' => 1]]);
        $this->assertUnattributed(['failed_events' => 1, 'failed_payment_events' => 1]);
    }

    /** The payment of what an edited order still owes names that order, and its market is the order's, whatever storefront the payer was in. */
    public function test_a_payment_that_was_verified_and_could_not_be_settled_is_a_failure_in_the_market_of_its_order(): void
    {
        $this->assertSame('settle_failed', $this->aPaymentEvent(
            id: 'due-kw',
            about: ['order_id' => self::KUWAITI_ORDER, 'storefront' => 'SA'],
            attribute: 'customer_order_edit_pay_due_amount',
            settles: false,
        ));

        $this->assertWebhooks(['KW' => ['failed_events' => 1, 'failed_payment_events' => 1, 'failed_events_of_an_order' => 1]]);
    }

    public function test_a_payment_that_was_settled_and_one_that_is_not_ours_are_no_failures(): void
    {
        $this->assertSame('settled', $this->aPaymentEvent(id: 'pay-sa', about: ['storefront' => 'SA'], attribute: 'add_funds_to_wallet'));

        $unknown = $this->webhookPayload('a-payment-of-another-installation', paymentId: 'PAY-X', invoiceId: 'INV-X', eventReference: 'EV-X');
        $this->postJson('/api/myfatoorah/webhook', $unknown, ['MyFatoorah-Signature' => $this->signatureFor($unknown)])->assertOk();
        $this->assertSame('no_attempt', DB::table('myfatoorah_webhook_events')->where('external_identifier', 'a-payment-of-another-installation')->value('process_result'));

        $this->assertWebhooks([]);
        $this->assertUnattributed([]);
    }

    public function test_an_event_a_shop_never_accepted_is_a_failure_in_the_market_of_the_shop(): void
    {
        $this->assertSame(SellerWebhookDelivery::STATUS_FAILED, $this->anEventForAShop(shop: self::KUWAITI_SHOP));
        $this->assertSame(SellerWebhookDelivery::STATUS_FAILED, $this->anEventForAShop(shop: self::UNSCOPED_SHOP));
        $this->assertSame(SellerWebhookDelivery::STATUS_DELIVERED, $this->anEventForAShop(shop: self::SAUDI_SHOP, serverAnswers: 200));

        $this->assertWebhooks(['KW' => ['failed_events' => 1, 'failed_shop_deliveries' => 1]]);
        $this->assertUnattributed(['failed_events' => 1, 'failed_shop_deliveries' => 1]);
    }

    /** Nothing ever closes such a row, so the figure is about the window it was asked for and not about everything since the platform opened. */
    public function test_the_figure_is_about_the_window(): void
    {
        $this->aCouriersEvent($this->aShipmentOf(self::SAUDI_ORDER), courierConfirms: false);
        $this->aPaymentEvent(id: 'pay-sa', about: ['storefront' => 'SA'], paid: '149.00');
        $this->anEventForAShop(shop: self::SAUDI_SHOP);

        $this->assertWebhooks(['SA' => [
            'failed_events' => 3, 'failed_carrier_events' => 1, 'failed_payment_events' => 1, 'failed_shop_deliveries' => 1, 'failed_events_of_an_order' => 1,
        ]]);

        $this->travel(40)->days();
        $this->assertWebhooks([]);
    }

    /** @return array<string, array{0: int, 1: ?string}> */
    public static function severities(): array
    {
        return ['one is information' => [1, 'info'], 'at the warning count' => [2, 'warning'], 'at the critical count' => [3, 'critical'], 'none' => [0, null]];
    }

    /** The eighth signal has a code of its own and two counts of its own, and an event of no market raises an alert in none. */
    #[DataProvider('severities')]
    public function test_the_failures_of_a_market_raise_one_alert_at_the_configured_counts(int $failures, ?string $severity): void
    {
        config(['gcc.platform_admin.alerts.health.webhooks_failing_warning_count' => 2, 'gcc.platform_admin.alerts.health.webhooks_failing_critical_count' => 3]);
        for ($number = 1; $number <= $failures; $number++) {
            $this->aPaymentEvent(id: "pay-{$number}", about: ['storefront' => 'KW'], paid: '149.00');
        }
        $this->aPaymentEvent(id: 'pay-nowhere', about: [], paid: '149.00');

        $raised = $this->webhookAlerts(['alerts', PlatformAdminGrant::CAPABILITY_HEALTH]);

        $this->assertSame($severity === null ? [] : [['KW', $severity, $failures]], array_map(static fn (array $alert): array => [$alert['market'], $alert['severity'], $alert['count']], $raised));
        if ($severity === 'info') {
            $this->assertSame('1 webhook event in KW has failed.', $raised[0]['message']);
        }
        if ($severity === 'critical') {
            $this->assertSame('3 webhook events in KW have failed.', $raised[0]['message']);
        }
    }

    public function test_an_operator_without_the_health_capability_gets_no_alert_of_a_webhook(): void
    {
        $this->aPaymentEvent(id: 'pay-kw', about: ['storefront' => 'KW'], paid: '149.00');

        $this->assertSame([], $this->webhookAlerts(['alerts']));
    }

    /** Each part arrived with a table of its own, and one that is not there has nothing to report: the answer reads zero and does not fail. */
    public function test_without_the_tables_of_the_three_parts_there_are_no_failures(): void
    {
        $this->aPaymentEvent(id: 'pay-kw', about: ['storefront' => 'KW'], paid: '149.00');
        foreach (['provider_fulfillment_events', 'myfatoorah_webhook_events', 'seller_webhook_deliveries'] as $table) {
            DB::connection()->getSchemaBuilder()->drop($table);
        }

        $this->assertWebhooks([]);
    }

    /** @param array<string, array<string, int>> $failed the figures that are not zero, by market */
    private function assertWebhooks(array $failed): void
    {
        $markets = $this->healthAnswer('data.markets');

        foreach ($markets as $market) {
            $this->assertSame(array_merge(self::NOTHING_FAILED, $failed[$market['market']] ?? []), $market['integrations']['webhooks'], $market['market']);
        }
        $this->assertCount(6, $markets, 'each of the six markets says its own figure');
    }

    /** @param array<string, int> $failed */
    private function assertUnattributed(array $failed): void
    {
        $this->assertSame(array_merge(self::NOTHING_FAILED, $failed), $this->healthAnswer('data.unattributed.integrations.webhooks'), 'an event of no market is counted apart');
    }

    private function healthAnswer(string $member): mixed
    {
        return $this->getJson(self::PREFIX . '/health', $this->bearer($this->tokenHolding([PlatformAdminGrant::CAPABILITY_HEALTH])))->assertOk()->json($member);
    }

    /**
     * @param list<string> $capabilities
     *
     * @return list<array<string, mixed>>
     */
    private function webhookAlerts(array $capabilities): array
    {
        $alerts = $this->getJson(self::PREFIX . '/alerts', $this->bearer($this->tokenHolding($capabilities)))->assertOk()->json('data');

        return array_values(array_filter($alerts, static fn (array $alert): bool => $alert['code'] === 'webhooks_failing'));
    }

    /** @param list<string> $capabilities */
    private function tokenHolding(array $capabilities): string
    {
        return $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode($capabilities)]));
    }
}
