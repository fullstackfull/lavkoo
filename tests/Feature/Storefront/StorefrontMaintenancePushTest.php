<?php

namespace Tests\Feature\Storefront;

use App\Events\MaintenanceModeNotificationEvent;
use App\Services\BusinessSettingService;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPushTopics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStorefrontDecisionTables;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\TestCase;

/**
 * K-11 and K-V4: a maintenance of ONE market is told to that market's sellers AND its customers, and to nobody else.
 *
 * The platform has had one seller topic and one customer topic since it had one market, and with six markets that is wrong in both
 * directions: a maintenance of Kuwait on a platform-wide topic tells every Saudi seller to stop working and every Saudi customer that the
 * shop is closed, and somebody who deals with both markets is told the same thing whichever one they are looking at. So a market gets
 * topics of its own and the messages go there.
 *
 * **BOTH AUDIENCES, 2026-12-04.** Until then only the sellers were told: a Kuwaiti seller received the notice while a Kuwaiti customer
 * received nothing, and `maintenance_mode_start_user_app_KW` -- a topic this platform builds in `StorefrontPushTopics` for exactly this --
 * had no publisher at all. The customer app's subscription to the per-market topic is the other half of this and lives in
 * `fullstackfull/lavkooapp`; the platform-wide `maintenance_mode_start_user_app`, which that app has always subscribed to at start-up, is
 * not replaced and not removed.
 *
 * It is sent on the EDGE only -- when maintenance begins and when it ends -- because a seller whose app is showing a maintenance screen has
 * to be let back in, and every other lifecycle change is not news about maintenance. Pausing a market that is already in maintenance into
 * another stop mode ENDS the maintenance even though the market is still stopped, and is told as such.
 *
 * The first test is the one that protects what exists: with storefronts off there is no market topic and nothing is sent, which is the
 * platform as it ships. The platform-wide topic is not replaced and not removed by any of this; it still carries what is true of the whole
 * platform, so an app build older than the market topics is not cut off.
 */
class StorefrontMaintenancePushTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsStorefrontDecisionTables;
    use BuildsStorefrontLegalDocuments;

    private const PERSON = 'The head of the Kuwait market';

    private const REASON = 'Decision of the launch meeting';

    private const REFERENCE = 'Minutes of the launch meeting, 2026-11-17';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        DB::table('audit_logs')->delete();
        DB::table('business_settings')->where('type', 'like', 'storefront_lifecycle_%')->delete();
        clearWebConfigCacheKeys();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        Event::fake([MaintenanceModeNotificationEvent::class]);
    }

    private function lifecycle(): StorefrontLifecycle
    {
        return app(StorefrontLifecycle::class);
    }

    /** A Kuwaiti storefront that is selling, which is where every test here starts. The prerequisites are the lifecycle test's own. */
    private function activeKuwait(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', activated: false);
        $this->approveNoTaxFor('KW');
        $this->lifecycle()->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);
        $this->lifecycle()->activate(country: 'KW', by: self::PERSON, reference: self::REFERENCE, reason: self::REASON);
    }

    /** @return list<array{topic: string, title: string}> what was told, in order */
    private function whatWasTold(): array
    {
        $told = [];

        foreach (Event::dispatched(MaintenanceModeNotificationEvent::class) as $dispatch) {
            $data = $dispatch[0]->data;
            $told[] = ['topic' => (string) $data['topic'], 'title' => (string) $data['title']];
        }

        return $told;
    }

    /** @return list<string> every topic told, in order, which is what a case about audiences needs rather than a count */
    private function everyTopicTold(): array
    {
        return array_map(static fn (array $told): string => $told['topic'], $this->whatWasTold());
    }

    /** The two topics one market's maintenance edge goes to: its sellers and its customers. */
    private function bothAudiencesOf(string $country): array
    {
        return [
            StorefrontPushTopics::sellerMaintenance(country: $country),
            StorefrontPushTopics::customerMaintenance(country: $country),
        ];
    }

    public function test_with_storefronts_off_nothing_is_sent_at_all(): void
    {
        $this->activeKuwait();
        config(['gcc.storefronts.enabled' => false]);

        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);

        Event::assertNotDispatched(MaintenanceModeNotificationEvent::class);
        $this->assertNull(StorefrontPushTopics::sellerMaintenance(country: 'KW'), 'there is no market seller topic to send to');
        $this->assertNull(StorefrontPushTopics::customerMaintenance(country: 'KW'), 'nor a market customer topic');
    }

    /**
     * A maintenance of one market is told to that market's sellers AND to that market's customers.
     *
     * Until 2026-12-04 only the sellers were told. A Kuwaiti seller received the notice and a Kuwaiti customer received nothing, while the
     * customer topic this platform builds for exactly that purpose had no publisher at all -- so the shop a customer was looking at went
     * into maintenance silently.
     */
    public function test_pausing_a_market_in_maintenance_tells_that_markets_sellers_and_its_customers(): void
    {
        $this->activeKuwait();

        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);

        $told = $this->whatWasTold();

        $this->assertSame(
            ['maintenance_mode_start_vendor_KW', 'maintenance_mode_start_user_app_KW'],
            $this->everyTopicTold(),
            'that market\'s two audiences, and no other market\'s',
        );
        $this->assertSame([translate('Maintenance_Mode_start'), translate('Maintenance_Mode_start')], array_column($told, 'title'));
    }

    /**
     * THE KEY THE CUSTOMER APP BRANCHES ON, and without it the whole customer half is a subscription that does nothing.
     *
     * `notification_helper.dart` in `fullstackfull/lavkooapp` acts on a maintenance push only inside
     * `if (message.data['type'] == 'maintenance_mode')`, so that string is a contract across the two repositories exactly as the topic
     * name is. A market's push that carried no `type`, or another one, would arrive on the right topic and be ignored by the app.
     *
     * The first half is driven: the event the lifecycle dispatches for a market carries it, through
     * `BusinessSettingService::getMaintenanceModeMessagesInfo(type: 'maintenance_mode')`.
     *
     * The second half -- that `MaintenanceModeNotificationListener` copies the key from the event into the FCM message's `data` -- is a
     * TEXT SCAN, and that is its limit, stated rather than waved away. `Event::fake()` in `setUp` records the dispatch instead of running
     * the listener, which is what lets every other case here read topics without a Firebase credential, and the listener sends over HTTP.
     * So the scan reads the listener's own source for the assignment. A listener that built the key some other way would pass it; a
     * listener that dropped the key altogether, which is the regression that would silence every market maintenance on every device, would
     * not.
     */
    public function test_the_push_carries_the_type_the_customer_app_branches_on(): void
    {
        $this->activeKuwait();

        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);

        $types = [];
        foreach (Event::dispatched(MaintenanceModeNotificationEvent::class) as $dispatch) {
            $types[] = $dispatch[0]->data['type'] ?? null;
        }

        $this->assertSame(
            ['maintenance_mode', 'maintenance_mode'],
            $types,
            'both audiences of the market, each carrying the type the customer app and the seller app branch on',
        );

        $listener = (string) file_get_contents(base_path('app/Listeners/MaintenanceModeNotificationListener.php'));

        $this->assertStringContainsString(
            '\'type\' => (string)$data[\'type\']',
            $listener,
            'the listener must copy the event\'s type into the FCM message data, or no device ever sees it',
        );
    }

    /** The customer topic is the platform-wide customer topic with the market appended, exactly as the seller one is. */
    public function test_the_customer_topic_of_a_market_is_the_platform_customer_topic_with_the_market_appended(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        $this->assertSame(StorefrontPushTopics::CUSTOMER_MAINTENANCE . '_KW', StorefrontPushTopics::customerMaintenance(country: 'KW'));
        $this->assertNotSame(
            StorefrontPushTopics::customerMaintenance(country: 'KW'),
            StorefrontPushTopics::sellerMaintenance(country: 'KW'),
            'the two audiences of one market are two topics; a device of one must not receive the other\'s message',
        );
    }

    /**
     * A push that cannot be sent to one audience still reaches the other.
     *
     * The sellers were told first and inside a single try: an exception on their topic returned before the customers were reached. Each
     * audience now has its own boundary, which is what makes "told the customers too" true on the day a push fails.
     */
    public function test_a_failure_telling_one_audience_still_tells_the_other(): void
    {
        $this->activeKuwait();

        // The throw has to come from the SENDER and not from a listener: `Event::fake()` in setUp records dispatches instead of running
        // listeners, so a throwing listener would never run and this case would pass whatever the code did.
        $sender = new class extends BusinessSettingService {
            /** @var list<string> */
            public array $reached = [];

            public function sendMaintenanceModeNotification($status, $topic): void
            {
                if ($topic === 'maintenance_mode_start_vendor_KW') {
                    throw new RuntimeException('the seller push could not be sent');
                }

                $this->reached[] = (string) $topic;
            }
        };

        $this->app->instance(BusinessSettingService::class, $sender);

        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);

        $this->assertSame(
            ['maintenance_mode_start_user_app_KW'],
            $sender->reached,
            'the seller push threw and the customers were never told, which is the failure this case exists for',
        );
    }

    public function test_resuming_tells_them_the_maintenance_has_ended(): void
    {
        $this->activeKuwait();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);
        $this->lifecycle()->resume(country: 'KW', by: self::PERSON, reason: self::REASON);

        $told = $this->whatWasTold();

        $this->assertSame(
            ['maintenance_mode_start_vendor_KW', 'maintenance_mode_start_user_app_KW', 'maintenance_mode_start_vendor_KW', 'maintenance_mode_start_user_app_KW'],
            $this->everyTopicTold(),
            'two edges, two audiences each: both are told it began and both are told it ended',
        );
        $this->assertSame(
            [translate('Maintenance_Mode_End'), translate('Maintenance_Mode_End')],
            array_slice(array_column($told, 'title'), 2),
            'the second edge says the maintenance has ended, to both',
        );
    }

    /**
     * A market already in maintenance, stopped another way, has its maintenance ENDED.
     *
     * The market is still stopped, so this is not "everything is fine again" -- but a seller whose app is showing a maintenance screen has to
     * be let back in to work, and the app learns that from this message and from nothing else.
     */
    public function test_moving_from_maintenance_to_another_stop_mode_ends_the_maintenance(): void
    {
        $this->activeKuwait();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::BROWSE_ONLY, by: self::PERSON, reason: self::REASON);

        $told = $this->whatWasTold();

        $this->assertCount(4, $told, 'two edges, and each tells the sellers and the customers');
        $this->assertSame(
            [translate('Maintenance_Mode_End'), translate('Maintenance_Mode_End')],
            array_slice(array_column($told, 'title'), 2),
        );
        $this->assertSame($this->bothAudiencesOf('KW'), array_slice($this->everyTopicTold(), 2));
    }

    /** A stop that is not a maintenance tells the sellers nothing: it is not news about maintenance. */
    public function test_a_stop_that_is_not_a_maintenance_tells_the_sellers_nothing(): void
    {
        $this->activeKuwait();

        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::BROWSE_ONLY, by: self::PERSON, reason: self::REASON);

        Event::assertNotDispatched(MaintenanceModeNotificationEvent::class);
    }

    /** Nor does becoming ready, or being activated: only the maintenance edge is told. */
    public function test_the_other_lifecycle_changes_tell_the_sellers_nothing(): void
    {
        $this->activeKuwait();

        Event::assertNotDispatched(MaintenanceModeNotificationEvent::class);
    }

    /** Pausing in maintenance twice tells them once: the second pause is not a new edge. */
    public function test_a_second_maintenance_pause_is_not_a_second_message(): void
    {
        $this->activeKuwait();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: 'The same again');

        $this->assertSame(
            $this->bothAudiencesOf('KW'),
            $this->everyTopicTold(),
            'one edge, told once to each audience: the second pause is not a new edge for either of them',
        );
    }

    /**
     * The config answer names WHICH markets are paused (K-V4).
     *
     * Both apps have only ever been told the platform's one maintenance switch, with no country in it, so a seller whose market was stopped
     * and a seller whose market was selling were told the same thing -- and a seller who works in both could not tell which of them stopped.
     * The per-market block is beside that one, keyed by country because `/api/v1/config` deliberately resolves no storefront of its own.
     */
    public function test_the_config_answer_names_which_markets_are_paused(): void
    {
        $this->activeKuwait();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON, message: 'Back on Sunday');

        $paused = $this->lifecycle()->apiPause();

        $this->assertSame(['KW'], array_keys($paused['storefront_pause']), 'the market that is stopped, and no other');
        $this->assertSame(
            ['country' => 'KW', 'state' => StorefrontLifecycle::PAUSED, 'mode' => StorefrontLifecycle::MAINTENANCE, 'message' => 'Back on Sunday', 'until' => null],
            $paused['storefront_pause']['KW'],
        );
    }

    /** The operator's own record of why a market was stopped, and who stopped it, is not sent to an app. */
    public function test_the_config_answer_carries_no_reason_no_person_and_no_reference(): void
    {
        $this->activeKuwait();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);

        $sent = $this->lifecycle()->apiPause()['storefront_pause']['KW'];

        $this->assertSame(['country', 'state', 'mode', 'message', 'until'], array_keys($sent));
        $this->assertStringNotContainsString(self::PERSON, (string) json_encode($sent));
        $this->assertStringNotContainsString(self::REASON, (string) json_encode($sent));
    }

    public function test_a_market_that_is_selling_is_not_in_the_map_and_a_quiet_platform_sends_no_key(): void
    {
        $this->activeKuwait();

        $this->assertSame([], $this->lifecycle()->apiPause(), 'nothing is paused, so there is no key to read');

        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::BROWSE_ONLY, by: self::PERSON, reason: self::REASON);

        $this->assertSame(['KW'], array_keys($this->lifecycle()->apiPause()['storefront_pause']), 'a stop that is not a maintenance is still a stop');
    }

    public function test_with_storefronts_off_the_config_answer_carries_no_pause_block_at_all(): void
    {
        $this->activeKuwait();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);
        config(['gcc.storefronts.enabled' => false]);

        $this->assertSame([], $this->lifecycle()->apiPause());
    }

    /** The topic name is built in one place, because the app subscribes to it and a mismatch is silent. */
    public function test_the_topic_of_a_market_is_the_platform_topic_with_the_market_appended(): void
    {
        $this->assertSame('maintenance_mode_start_vendor_KW', StorefrontPushTopics::sellerMaintenance(country: 'KW'));
        $this->assertSame('maintenance_mode_start_vendor_KW', StorefrontPushTopics::sellerMaintenance(country: ' kw '), 'in one case, trimmed');
        $this->assertSame('maintenance_mode_start_user_app_KW', StorefrontPushTopics::customerMaintenance(country: 'KW'));
        $this->assertNull(StorefrontPushTopics::sellerMaintenance(country: 'not-a-market'), 'a typo gets no topic rather than a topic named after it');
        $this->assertNull(StorefrontPushTopics::sellerMaintenance(country: null));
    }
}
