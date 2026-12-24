<?php

namespace Tests\Feature\Notifications;

use App\Http\Controllers\Admin\Notification\NotificationController;
use App\Http\Controllers\Admin\Settings\BusinessSettingsController;
use App\Http\Requests\Admin\NotificationRequest;
use App\Models\Product;
use App\Models\RestockProduct;
use App\Services\Notification\BroadcastMarkets;
use App\Services\Notification\NotificationAttemptLog;
use App\Services\ProductService;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Theme\ThemeSyncBeacon;
use App\Traits\PushNotificationTrait;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as Push;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Marketing\TwoShopsTestCase;
use Tests\Support\ReadsPushAudiences;
use Tests\Support\StopsAStorefront;

/**
 * i:113, "The topics Saudi apps already hold keep receiving messages."
 *
 * An installed app is on the topics its build names, and hears what is published to them and nothing else. So this drives every act that told
 * a phone something before the markets had topics, through the code that does it today, and asks of the messages that left the server which
 * phones they ring: a phone is written here as the topics it is on. The Emirati shop is the second one that sells; Kuwait is not open.
 *
 * What leaves the server is all that can be asked here. No message reaches Google's push service, and what a phone is on is its app's code.
 */
class TheTopicsInstalledAppsHoldKeepReceivingMessagesTest extends TwoShopsTestCase
{
    use ReadsPushAudiences;
    use StopsAStorefront;

    /**
     * Every topic this platform published to on 4 November 2026 (commit 34dce658), by the act that published it. FROZEN: apps installed since
     * then are on these names, the customer's, the seller's and the courier's, so a line may be added here and none may be changed or removed.
     *
     * @var array<string, list<string>>
     */
    private const PUBLISHED_AT_34DCE658 = [
        'an admin broadcast' => ['sixvalley'],
        'the same broadcast sent again' => ['sixvalley'],
        'the maintenance switches' => ['maintenance_mode_start_user_app', 'maintenance_mode_start_vendor', 'maintenance_mode_start_deliveryman'],
        'a product back in stock' => ['restock_7_product_restock_9_topic'],
        'a theme published' => ['theme_updates_user_app'],
        'the demo about to be reset' => ['demo_reset'],
    ];

    /** The phones of the shoppers, by the customer app on them, as the topics each is on. The one between two versions is on both. */
    private const PHONES = [
        'an old build' => ['sixvalley'],
        'a Saudi build' => ['sixvalley_SA'],
        'a Saudi build still on the old topic' => ['sixvalley', 'sixvalley_SA'],
        'an Emirati build' => ['sixvalley_AE'],
        'a Kuwaiti build' => ['sixvalley_KW'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.mode' => 'live']);
        $this->buildTheBroadcasts();
        app(BroadcastMarkets::class)->flush();
    }

    protected function tearDown(): void
    {
        app(BroadcastMarkets::class)->flush();
        app(NotificationAttemptLog::class)->forgetTheSchema();

        parent::tearDown();
    }

    public function test_every_topic_published_before_the_markets_had_their_own_is_still_published_by_the_same_act(): void
    {
        foreach ([false, true] as $storefrontsOn) {
            config(['gcc.storefronts.enabled' => $storefrontsOn]);

            foreach (self::PUBLISHED_AT_34DCE658 as $act => $topics) {
                $messages = $this->messagesOf(act: $act);

                foreach ($topics as $topic) {
                    $told = $this->timesTold($messages, [$topic]);
                    $this->assertSame(1, $told, "{$act}, storefronts " . ($storefrontsOn ? 'on' : 'off') . ": a device on {$topic}");
                }

                if (!$storefrontsOn) {
                    $this->assertSame($topics, array_column($messages, 'topic'), "{$act}: with one shop nothing else is published either");
                }
            }
        }
    }

    public function test_an_old_build_hears_its_own_shop_and_every_market_and_no_other_shop_and_no_phone_is_rung_twice(): void
    {
        config(['gcc.notifications.default_market_also_on_the_platform_topic' => true]);

        foreach ([
            'for Saudi Arabia' => [['SA'], ['an old build', 'a Saudi build', 'a Saudi build still on the old topic']],
            'for the Emirates' => [['AE'], ['an Emirati build']],
            'for both' => [['SA', 'AE'], ['an old build', 'a Saudi build', 'a Saudi build still on the old topic', 'an Emirati build']],
            // Kuwait is not open, so nobody there is told about offers yet.
            'for every market' => [[], ['an old build', 'a Saudi build', 'a Saudi build still on the old topic', 'an Emirati build']],
        ] as $broadcast => [$markets, $told]) {
            $this->assertSame($told, $this->phonesRungBy($this->messagesOfABroadcast(markets: $markets)), "a broadcast {$broadcast}");
        }

        config(['gcc.notifications.default_market_also_on_the_platform_topic' => false]);
        $asItShips = $this->messagesOfABroadcast(markets: ['SA']);
        $this->assertSame([['topic' => 'sixvalley_SA']], $this->addressesOf($asItShips), 'the transition is on although nobody switched it on');
    }

    /** A market that may not sell is not told about offers, and one that is stopped does not keep a broadcast from the others. */
    public function test_a_stopped_market_is_left_out_of_a_broadcast_to_every_market_and_only_it(): void
    {
        $this->pause(mode: StorefrontLifecycle::BROWSE_ONLY, country: 'AE');
        $this->assertSame(
            ['an old build', 'a Saudi build', 'a Saudi build still on the old topic'],
            $this->phonesRungBy($this->messagesOfABroadcast(markets: [])),
        );

        $this->lifecycle()->resume(country: 'AE', by: self::PERSON, reason: self::REASON);
        $this->pause(mode: StorefrontLifecycle::BROWSE_ONLY, country: 'SA');
        $this->assertSame(
            ['an old build', 'a Saudi build still on the old topic', 'an Emirati build'],
            $this->phonesRungBy($this->messagesOfABroadcast(markets: [])),
            'the old topic asks the marketing stop only once the operator has switched that on',
        );

        config(['gcc.notifications.broadcast_asks_the_marketing_stop' => true]);
        $this->assertSame(['an Emirati build'], $this->phonesRungBy($this->messagesOfABroadcast(markets: [])));
    }

    /** With storefronts off again there is one shop, the default one, and every phone that hears it is on the old topic. */
    public function test_a_saudi_broadcast_sent_again_after_storefronts_were_switched_off_reaches_the_old_topic_and_an_emirati_one_nobody(): void
    {
        $this->messagesOfABroadcast(markets: ['SA']);
        $this->messagesOfABroadcast(markets: ['AE']);
        [$saudi, $emirati] = DB::table('notifications')->orderBy('id')->pluck('id')->all();
        config(['gcc.storefronts.enabled' => false]);

        $messages = $this->messagesSentDuring(fn () => $this->assertTrue($this->sendsAgain(id: $saudi)));
        $this->assertSame([['topic' => 'sixvalley']], $this->addressesOf($messages));

        $messages = $this->messagesSentDuring(fn () => $this->assertFalse($this->sendsAgain(id: $emirati), 'the operator is told it went out'));
        $this->assertSame([], $messages);
    }

    /** The log names no device where none was written to, and tells two conditions apart. */
    public function test_a_message_to_a_condition_is_filed_as_one_and_not_as_a_device_without_an_address(): void
    {
        (require database_path('migrations/2026_12_31_200000_create_notification_send_attempts_table.php'))->up();
        app(NotificationAttemptLog::class)->forgetTheSchema();

        $messages = $this->addressesOf($this->messagesOfABroadcast(markets: []));

        $filed = DB::table(NotificationAttemptLog::TABLE)->orderBy('id')->get(['recipient_type', 'recipient_digest']);
        $this->assertSame(['topic', 'condition', 'condition'], $filed->pluck('recipient_type')->all());
        $this->assertSame(
            array_map(static fn (array $address): string => hash('sha256', strtolower(reset($address))), $messages),
            $filed->pluck('recipient_digest')->all(),
        );
    }

    // ---- the acts --------------------------------------------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> the messages one act sends */
    private function messagesOf(string $act): array
    {
        return $this->messagesSentDuring(fn () => match ($act) {
            'an admin broadcast' => $this->broadcast(markets: []),
            'the same broadcast sent again' => $this->assertTrue($this->sendsAgain(id: (int) DB::table('notifications')->max('id'))),
            'the maintenance switches' => $this->switchTheMaintenanceOn(),
            'a product back in stock' => $this->aProductIsBackInStock(),
            'a theme published' => (new ThemeSyncBeacon())->announce(revision: 7),
            'the demo about to be reset' => $this->theDemoIsAboutToBeReset(),
        });
    }

    /**
     * @param list<string> $markets
     * @return list<array<string, mixed>>
     */
    private function messagesOfABroadcast(array $markets): array
    {
        return $this->messagesSentDuring(fn () => $this->broadcast(markets: $markets));
    }

    /** @param list<string> $markets */
    private function broadcast(array $markets): void
    {
        app(NotificationController::class)->add(NotificationRequest::create(
            uri: '/admin/notification/add',
            method: 'POST',
            parameters: ['title' => 'Weekend sale', 'description' => 'Ten per cent off', 'storefront_countries' => $markets],
        ));
    }

    private function sendsAgain(int $id): bool
    {
        $request = Request::create(uri: '/admin/notification/resend-notification', method: 'POST', parameters: ['id' => $id]);

        return app(NotificationController::class)->resendNotification($request)->getData(true)['success'];
    }

    private function switchTheMaintenanceOn(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'business_mode'], ['value' => 'multi']);
        clearWebConfigCacheKeys();

        app(BusinessSettingsController::class)->updateSystemMode(Request::create(
            uri: '/admin/business-settings/maintenance-mode',
            method: 'POST',
            parameters: [
                'maintenance_mode' => 1, 'user_app' => 1, 'user_website' => 1, 'vendor_app' => 1, 'deliveryman_app' => 1, 'vendor_panel' => 1,
                'maintenance_duration' => 'until_change',
            ],
            server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
        ));
    }

    private function aProductIsBackInStock(): void
    {
        $restockRequest = (new RestockProduct())->forceFill(['id' => 7, 'product_id' => 9]);
        $restockRequest->setRelation(
            'product',
            (new Product())->forceFill(['id' => 9, 'name' => 'Paracetamol 500', 'slug' => 'paracetamol-500', 'thumbnail' => 'x.png']),
        );

        app(ProductService::class)->sendRestockProductNotification(restockRequest: $restockRequest, type: 'restocked');
    }

    /** The command that resets the demo empties the database, so its message is asked for the way that command asks for it. */
    private function theDemoIsAboutToBeReset(): void
    {
        $command = new class {
            use PushNotificationTrait;

            public function announce(): void
            {
                $this->demoResetNotification();
            }
        };
        $command->announce();
    }

    // ---- what left the server --------------------------------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> the messages that left the server while this ran, those to one device aside */
    private function messagesSentDuring(callable $act): array
    {
        $before = count($this->pushesSent());
        $act();
        $messages = array_map(static fn (Push $push): array => $push->data()['message'], array_slice($this->pushesSent(), $before));

        return array_values(array_filter($messages, static fn (array $message): bool => !isset($message['token'])));
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @return list<string> the phones these messages ring, after asking of a phone on every combination of topics that none is rung twice
     */
    private function phonesRungBy(array $messages): array
    {
        foreach ($this->everySetOf(topics: ['sixvalley', 'sixvalley_SA', 'sixvalley_AE', 'sixvalley_KW']) as $onTopics) {
            $this->assertLessThanOrEqual(1, $this->timesTold($messages, $onTopics), 'rung twice on ' . implode(' and ', $onTopics));
        }

        return array_keys(array_filter(self::PHONES, fn (array $onTopics): bool => $this->timesTold($messages, $onTopics) === 1));
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @return list<array<string, string>> the topic or the condition each is addressed to
     */
    private function addressesOf(array $messages): array
    {
        return array_map(static fn (array $message): array => array_intersect_key($message, ['topic' => true, 'condition' => true]), $messages);
    }

    private function buildTheBroadcasts(): void
    {
        // Who else a broadcast is pushed to: every approved seller's own device.
        if (!Schema::hasColumn('sellers', 'cm_firebase_token')) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->string('cm_firebase_token')->nullable());
        }

        Schema::create('notifications', static function (Blueprint $table): void {
            $table->id();
            $table->string('sent_by')->default('system');
            $table->string('sent_to')->default('customer');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('notification_count')->default(0);
            $table->string('image')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_30_100000_add_markets_to_notifications_table.php'))->up();
    }
}
