<?php

namespace Tests\Feature\Notifications;

use App\Http\Controllers\Admin\Notification\NotificationController;
use App\Http\Requests\Admin\NotificationRequest;
use App\Models\Admin;
use App\Services\Notification\BroadcastMarkets;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FakesThePushService;

/**
 * I1-04: an admin broadcast that is for one market reaches that market and no other, and one that is for every market reaches each of them.
 *
 * A broadcast went to every customer the platform had, on one topic, and was listed in every app inbox -- which is right for one market and
 * wrong in both directions for six: a Saudi customer is shown a Kuwaiti promotion that does not apply to them and whose prices are in
 * another currency, and the Kuwaiti customer who should have seen it is not told it was meant for them.
 *
 * Three things are asserted, because a broadcast reaches a customer by two different routes and both have to agree:
 *   - the PUSH goes to the market's own topic and NOT to the platform-wide one, read off the request that reached FCM;
 *   - the app INBOX of another market does not list it, and the unread counter counts the same rows the list shows;
 *   - an employee restricted to Kuwait can target Kuwait and nothing else, whatever the form carries.
 *
 * What is NOT asserted: whether a device is reached. A device receives a market's topic only once its app build subscribes to that topic,
 * which is the customer app's half of this requirement (I1-04, in lavkooapp) and is not in this repository. What is asserted is the name the
 * server published to, which is the half that has to be right first.
 */
class BroadcastMarketTest extends ApiAddressTestCase
{
    use FakesThePushService;

    private const PLATFORM_WIDE_TOPIC = 'sixvalley';

    /** Whoever holds the default market's own topic and is not told through the platform-wide one. */
    private const THE_REST_OF_THE_DEFAULT_MARKET = "'sixvalley_SA' in topics && !('sixvalley' in topics)";

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.mode' => 'live']);
        $this->createOrderPipelineTables();
        $this->configureThePushService();
        $this->createTheBroadcastTables();
        $this->buildTheAdmins();
        ToastMagic::clear();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
        app(BroadcastMarkets::class)->flush();
        $this->signInAsAdmin(1);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_seens');
        Schema::dropIfExists(StaffCountryScope::TABLE);
        Schema::dropIfExists('admins');
        Schema::dropIfExists('admin_roles');
        app(BroadcastMarkets::class)->flush();

        parent::tearDown();
    }

    /** The first test of the switch: with storefronts off a broadcast names no market and goes where it has always gone. */
    public function test_while_storefronts_are_off_a_broadcast_names_no_market_and_goes_to_the_platform_wide_topic(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        app(BroadcastMarkets::class)->flush();

        $this->broadcast(title: 'Weekend sale', markets: ['KW']);

        $this->assertSame([self::PLATFORM_WIDE_TOPIC], $this->topicsPublished());
        $this->assertNull(DB::table('notifications')->value(BroadcastMarkets::COLUMN), 'a market was stored while storefronts are off');
    }

    public function test_a_broadcast_for_kuwait_is_published_to_kuwaits_topic_only(): void
    {
        $this->broadcast(title: 'Kuwaiti weekend sale', markets: ['KW']);

        $this->assertSame(['sixvalley_KW'], $this->topicsPublished(), 'the broadcast did not go to Kuwait\'s topic alone');
        $this->assertSame('["KW"]', DB::table('notifications')->value(BroadcastMarkets::COLUMN));
    }

    public function test_a_broadcast_for_two_markets_is_published_to_each_of_their_topics_and_to_no_platform_wide_one(): void
    {
        $this->broadcast(title: 'Gulf weekend sale', markets: ['KW', 'AE']);

        // In the order the markets are CONFIGURED, not the order the form listed them: the stored list and the topics published to are one
        // list, and a list whose order depends on which checkbox was ticked first is a list two readings of one broadcast can disagree on.
        // The second message leaves out who the first one told, so that a device on both topics is told once.
        $this->assertSame(['sixvalley_AE', "'sixvalley_KW' in topics && !('sixvalley_AE' in topics)"], $this->topicsPublished());
        $this->assertNotContains(self::PLATFORM_WIDE_TOPIC, $this->topicsPublished(), 'a broadcast for two markets also reached every device');
    }

    /**
     * A broadcast for every market goes to the platform-wide topic as it always has, and to the own topic of each market that may sell: a
     * device of a newer build holds only its market's. The Emirates and Kuwait are drafts here and are not told about offers.
     */
    public function test_a_broadcast_for_no_market_goes_to_the_platform_wide_topic_and_to_each_market_that_sells(): void
    {
        $this->broadcast(title: 'Platform news', markets: []);

        $this->assertSame([self::PLATFORM_WIDE_TOPIC, self::THE_REST_OF_THE_DEFAULT_MARKET], $this->topicsPublished());
        $this->assertNull(DB::table('notifications')->value(BroadcastMarkets::COLUMN));
    }

    /** The app inbox: the market's own broadcasts and the ones that name no market, and nothing else. */
    public function test_the_app_inbox_of_a_market_lists_its_own_broadcasts_and_the_unmarked_ones_only(): void
    {
        $this->storeBroadcast(title: 'Kuwaiti sale', markets: ['KW']);
        $this->storeBroadcast(title: 'Emirati sale', markets: ['AE']);
        $this->storeBroadcast(title: 'Platform news', markets: []);

        // Canonicalizing because the three rows carry one timestamp and `latest()` has nothing to order them by; what is asserted is WHICH
        // broadcasts each market is shown, which is the whole question.
        $this->assertEqualsCanonicalizing(['Platform news', 'Kuwaiti sale'], $this->inboxTitlesOf(market: 'KW'));
        $this->assertEqualsCanonicalizing(['Platform news', 'Emirati sale'], $this->inboxTitlesOf(market: 'AE'));
    }

    /** And the counter counts the same rows: a badge of three over a list of two is how a customer learns to ignore the badge. */
    public function test_the_unread_counter_counts_the_rows_the_list_shows(): void
    {
        $this->storeBroadcast(title: 'Kuwaiti sale', markets: ['KW']);
        $this->storeBroadcast(title: 'Emirati sale', markets: ['AE']);
        $this->storeBroadcast(title: 'Platform news', markets: []);

        $inbox = $this->inboxOf(market: 'KW');

        $this->assertSame(2, $inbox['total_size']);
        $this->assertSame(2, $inbox['new_notification']);
    }

    /** Resending repeats a message; it does not re-target it. */
    public function test_a_resend_goes_to_the_markets_the_broadcast_was_sent_with(): void
    {
        $this->broadcast(title: 'Kuwaiti sale', markets: ['KW']);
        $id = DB::table('notifications')->value('id');

        $response = app(NotificationController::class)->resendNotification(Request::create(uri: '/admin/notification/resend-notification', method: 'POST', parameters: ['id' => $id]));

        $this->assertTrue($response->getData(true)['success'], 'the resend did not reach the push');
        $this->assertSame(['sixvalley_KW', 'sixvalley_KW'], $this->topicsPublished());
    }

    public function test_an_employee_restricted_to_kuwait_is_offered_kuwait_only(): void
    {
        $this->restrictTo(admin: 2, countries: ['KW']);
        $this->signInAsAdmin(2);

        $this->assertSame(['KW'], app(BroadcastMarkets::class)->choices());
        $this->assertFalse(app(BroadcastMarkets::class)->mayChooseEveryMarket());
    }

    /** Whatever the form carries, a restricted employee's broadcast goes to their own markets: the field cannot widen their reach. */
    public function test_an_employee_restricted_to_kuwait_cannot_target_another_market_or_every_market(): void
    {
        $this->restrictTo(admin: 2, countries: ['KW']);
        $this->signInAsAdmin(2);

        $this->broadcast(title: 'Emirati sale by a Kuwaiti employee', markets: ['AE']);

        $this->assertSame(['sixvalley_KW'], $this->topicsPublished(), 'a restricted employee reached a market that is not theirs');
        $this->assertSame('["KW"]', DB::table('notifications')->value(BroadcastMarkets::COLUMN));
    }

    public function test_a_restricted_employee_who_chooses_nothing_reaches_their_own_markets_and_not_every_market(): void
    {
        $this->restrictTo(admin: 2, countries: ['KW']);
        $this->signInAsAdmin(2);

        $this->broadcast(title: 'No market chosen', markets: []);

        $this->assertSame(['sixvalley_KW'], $this->topicsPublished(), 'a restricted employee who chose nothing broadcast platform-wide');
    }

    /** An employee whose scope grants NO market reaches nobody, and an empty list means every market -- so they are refused instead. */
    public function test_an_employee_whose_scope_grants_no_market_may_not_broadcast(): void
    {
        $this->restrictTo(admin: 2, countries: ['ZZ']);
        $this->signInAsAdmin(2);

        $this->broadcast(title: 'Sent by nobody', markets: []);

        $this->assertSame([], $this->topicsPublished(), 'an employee with no market of their own broadcast to every device');
        $this->assertSame(0, DB::table('notifications')->count(), 'the broadcast was stored although it was refused');
    }

    /**
     * I1-07: a market that may not sell is not told about offers.
     *
     * A broadcast is classified `push`/`notification` = MARKETING by {@see \App\Services\Notification\NotificationTypeRegistry}, and
     * three of the four marketing types already asked {@see \App\Services\Storefront\StorefrontMarketingStop} before they went out. The
     * fourth was this one -- the widest-reaching message the platform sends was the one that did not ask, so a customer of a market that
     * cannot take an order was invited to place one.
     *
     * **Every case ABOVE this point is the switch-off control and is deliberately left alone.** The behaviour is behind
     * `gcc.notifications.broadcast_asks_the_marketing_stop`, off as it ships, so a Saudi installation broadcasts exactly as it does today;
     * `test_a_broadcast_for_kuwait_is_published_to_kuwaits_topic_only` is the paired measurement of that, on the same market the first case
     * below withholds.
     *
     * The three-way discriminator these cases turn on is one this fixture already had, measured rather than arranged: Saudi Arabia is the
     * default market and may sell; Kuwait and the Emirates are `active` in configuration but no lifecycle row exists in this light world, so
     * they read as DRAFT and may not sell; Oman is not served at all. So a filter that dropped every market would fail the Saudi case, and
     * one that dropped none would fail the Kuwaiti case -- which is what makes a green run here mean something.
     */
    public function test_a_broadcast_does_not_ask_the_marketing_stop_on_an_installation_that_never_turned_it_on(): void
    {
        $this->assertFalse(app(BroadcastMarkets::class)->asksTheMarketingStop(), 'the stop is asked where nothing switched it on');
    }

    /** The market that may not sell: nothing is published, the operator is told, and the broadcast is still THEIRS to read once it sells. */
    public function test_with_the_stop_on_a_market_that_may_not_sell_is_not_published_to(): void
    {
        $this->askTheMarketingStop();

        $this->broadcast(title: 'Kuwaiti weekend sale', markets: ['KW']);

        $this->assertSame([], $this->topicsPublished(), 'a market that may not sell was told about offers');
        // Only the push is withheld. The row is stored for the market it names, so the message is not lost and the operator is not left to
        // read "sent successfully" about a push that reached nobody.
        $this->assertSame('["KW"]', DB::table('notifications')->value(BroadcastMarkets::COLUMN));
        $this->assertContains('warning:' . translate('push_notification_failed'), $this->toastsQueued());
        $this->assertContains('Kuwaiti weekend sale', $this->inboxTitlesOf(market: 'KW'), 'the broadcast was withheld from the inbox too');
    }

    /** And the market that may sell is still published to, which is what stops this from being a filter that drops everything. */
    public function test_with_the_stop_on_the_market_that_may_sell_is_still_published_to(): void
    {
        $this->askTheMarketingStop();

        $this->broadcast(title: 'Saudi weekend sale', markets: ['SA']);

        $this->assertSame(['sixvalley_SA'], $this->topicsPublished(), 'the market that may sell was not published to');
        $this->assertNotContains('warning:' . translate('push_notification_failed'), $this->toastsQueued());
    }

    /**
     * The same two broadcasts while the old builds of the default market hold only the platform-wide topic: it is told through that one too,
     * a device that holds both is told once, and Kuwait, which is not the default market, gains nothing by it.
     */
    public function test_with_the_transition_on_the_default_markets_broadcast_goes_to_the_platform_wide_topic_too(): void
    {
        config(['gcc.notifications.default_market_also_on_the_platform_topic' => true]);
        $this->askTheMarketingStop();

        $this->broadcast(title: 'Saudi weekend sale', markets: ['SA']);
        $this->assertSame([self::PLATFORM_WIDE_TOPIC, self::THE_REST_OF_THE_DEFAULT_MARKET], $this->topicsPublished());

        $this->broadcast(title: 'Gulf weekend sale', markets: ['SA', 'KW']);
        $this->assertSame([self::PLATFORM_WIDE_TOPIC, self::THE_REST_OF_THE_DEFAULT_MARKET], array_slice($this->topicsPublished(), 2));

        $this->broadcast(title: 'Kuwaiti weekend sale', markets: ['KW']);
        $this->assertCount(4, $this->topicsPublished(), 'a market that may not sell was told about offers through the topic of another');
    }

    public function test_with_the_stop_on_a_broadcast_of_two_markets_reaches_only_the_one_that_may_sell(): void
    {
        $this->askTheMarketingStop();

        $this->broadcast(title: 'Gulf weekend sale', markets: ['SA', 'KW']);

        $this->assertSame(['sixvalley_SA'], $this->topicsPublished());
        // The STORED markets are every market the operator chose, unnarrowed: what a broadcast is for does not change because one of its
        // markets is paused for an afternoon, and the Kuwaiti customer still finds it in their inbox.
        $this->assertSame('["SA","KW"]', DB::table('notifications')->value(BroadcastMarkets::COLUMN));
    }

    /** The stop's second reason, which is not the same as the first: Oman is configured but the platform does not serve it. */
    public function test_with_the_stop_on_a_market_the_platform_does_not_serve_is_not_published_to(): void
    {
        $this->askTheMarketingStop();

        $this->broadcast(title: 'Omani weekend sale', markets: ['OM']);

        $this->assertSame([], $this->topicsPublished(), 'a market the platform does not serve was told about offers');
    }

    /**
     * An UNMARKED broadcast is not kept from every market because one of them is paused.
     *
     * The platform-wide topic belongs to the default market: it is what a customer app older than the market topics subscribes to, and that
     * app shows the default shop. So the stop asks about that market alone before it withholds this topic, and each other market is
     * answered for on its own.
     */
    public function test_with_the_stop_on_an_unmarked_broadcast_still_goes_to_the_platform_wide_topic(): void
    {
        $this->askTheMarketingStop();

        $this->broadcast(title: 'Platform news', markets: []);

        $this->assertSame([self::PLATFORM_WIDE_TOPIC, self::THE_REST_OF_THE_DEFAULT_MARKET], $this->topicsPublished());
    }

    /**
     * A resend asks the question afresh: a market that was selling when the broadcast first went out may be paused now.
     *
     * And nothing is counted as a resend, because the count is what a reader uses to tell how many times this message actually went out.
     */
    public function test_with_the_stop_on_a_resend_to_a_stopped_market_publishes_nothing_and_counts_nothing(): void
    {
        $this->storeBroadcast(title: 'Kuwaiti sale', markets: ['KW']);
        $this->askTheMarketingStop();
        $id = DB::table('notifications')->value('id');

        $response = app(NotificationController::class)->resendNotification(Request::create(uri: '/admin/notification/resend-notification', method: 'POST', parameters: ['id' => $id]));

        $this->assertFalse($response->getData(true)['success'], 'the resend reported a send that reached nobody');
        $this->assertSame([], $this->topicsPublished());
        $this->assertSame(0, (int) DB::table('notifications')->where('id', $id)->value('notification_count'), 'a resend that published nothing was counted');
    }

    /** A page chosen for the message goes with it, is named to Android as an offer, and is remembered for a resend and for the inbox. */
    public function test_a_broadcast_opens_the_page_that_was_chosen_for_it(): void
    {
        (require database_path('migrations/2027_05_05_100000_let_a_broadcast_lead_to_a_page.php'))->up();

        $this->broadcast(title: 'Kuwaiti sale', markets: ['KW'], leadsTo: ['leads_to' => 'collection', 'leads_to_one' => ['collection' => 'best_selling', 'url' => 'https://elsewhere.test']]);

        $message = $this->pushesSent()[0]['message'];
        $this->assertSame(url('/best-selling-products'), $message['data']['link']);
        $this->assertSame('offers', $message['android']['notification']['channel_id']);
        $this->assertSame(url('/best-selling-products'), $this->inboxOf(market: 'KW')['notification'][0]['link']);

        app(NotificationController::class)->resendNotification(Request::create(uri: '/admin/notification/resend-notification', method: 'POST', parameters: ['id' => DB::table('notifications')->value('id')]));
        $this->assertSame(url('/best-selling-products'), $this->pushesSent()[1]['message']['data']['link']);
    }

    public function test_a_broadcast_without_a_page_carries_no_link_with_the_column_and_without_it(): void
    {
        $this->broadcast(title: 'Before the migration', markets: ['KW'], leadsTo: ['leads_to' => 'cart']);
        (require database_path('migrations/2027_05_05_100000_let_a_broadcast_lead_to_a_page.php'))->up();
        $this->broadcast(title: 'After it', markets: ['KW']);

        foreach ($this->pushesSent() as $push) {
            $this->assertArrayNotHasKey('link', $push['message']['data']);
        }
        $this->assertCount(2, $this->pushesSent());
    }

    public function test_a_kind_without_the_one_that_is_meant_is_refused(): void
    {
        $request = NotificationRequest::create(uri: '/admin/notification/add', method: 'POST', parameters: ['title' => 'A', 'description' => 'B', 'leads_to' => 'product', 'leads_to_one' => ['product' => '']]);
        $request->setContainer(app())->setRedirector(app('redirect'));

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $request->validateResolved();
    }

    private function askTheMarketingStop(): void
    {
        config(['gcc.notifications.broadcast_asks_the_marketing_stop' => true]);
    }

    /** The toasts the admin screen queued, as `type:message`, so a send that reached nobody can be told from one that did. */
    private function toastsQueued(): array
    {
        return array_map(
            static fn (array $toast): string => $toast['type'] . ':' . $toast['message'],
            session('laravel-toaster-magic::messages', []),
        );
    }

    /**
     * @param list<string> $markets
     * @param array<string, mixed> $leadsTo
     */
    private function broadcast(string $title, array $markets, array $leadsTo = []): void
    {
        app(NotificationController::class)->add(NotificationRequest::create(
            uri: '/admin/notification/add',
            method: 'POST',
            parameters: ['title' => $title, 'description' => 'Ten per cent off', 'storefront_countries' => $markets] + $leadsTo,
        ));
    }

    /** One stored broadcast, as the admin screen would have written it, without sending anything. */
    private function storeBroadcast(string $title, array $markets): void
    {
        DB::table('notifications')->insert([
            'sent_to' => 'customer',
            'title' => $title,
            'description' => 'Ten per cent off',
            'status' => 1,
            BroadcastMarkets::COLUMN => $markets === [] ? null : json_encode($markets),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function inboxOf(string $market): array
    {
        return $this->withHeader(StorefrontResolver::HEADER, $market)
            ->getJson('/api/v1/notifications?limit=10&offset=1')
            ->assertOk()
            ->json();
    }

    /** @return list<string> */
    private function inboxTitlesOf(string $market): array
    {
        return array_map(static fn (array $row): string => (string) $row['title'], $this->inboxOf($market)['notification']);
    }

    /** @return list<string> the topic each message was published to, or the condition over several */
    private function topicsPublished(): array
    {
        return array_map(static fn ($push): string => $push['message']['topic'] ?? $push['message']['condition'], $this->pushesSent());
    }

    private function createTheBroadcastTables(): void
    {
        // Who the broadcast can be pushed to: `select "cm_firebase_token" from "sellers" where "status" = ? and
        // "cm_firebase_token" is not null`. The world this class inherits builds `sellers` without the column, and
        // SQLite answered the column's own NAME for every row rather than failing, so the recipient list was never
        // empty and never right -- the silent-column-read verdict named it here. Declared as
        // `2022_01_11_234310_add_firebase_toke_to_sellers_table` declares it, and asked for rather than added, because
        // the column is a shared fixture's business the moment one of them starts declaring it. It is NOT declared in
        // BuildsApiAddressSchema: five other fixtures and test cases add it to `sellers` with an unguarded
        // `Schema::table`, so a shared declaration is a duplicate-column error in every test that uses both.
        if (!Schema::hasColumn('sellers', 'cm_firebase_token')) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->string('cm_firebase_token')->nullable());
        }

        Schema::dropIfExists('notifications');
        Schema::create('notifications', static function (Blueprint $table): void {
            $table->id();
            // The defaults of the real migration, not nullable columns: a row the admin screen writes carries no `sent_to` of its own, and
            // production gives it `customer`, which is what puts an admin broadcast in the customer inbox at all.
            $table->string('sent_by')->default('system');
            $table->string('sent_to')->default('customer');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('notification_count')->default(0);
            $table->string('image')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        // The real migration, so the column is exactly what a server gets rather than a hand-written guess at it.
        (require database_path('migrations/2026_12_30_100000_add_markets_to_notifications_table.php'))->up();

        Schema::dropIfExists('notification_seens');
        Schema::create('notification_seens', static function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id')->nullable();
            $table->integer('notification_id')->nullable();
            $table->timestamps();
        });

        // The staff country scope is only enforced once the products carry a market, so the real migration runs here too.
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();

        Schema::dropIfExists(StaffCountryScope::TABLE);
        Schema::create(StaffCountryScope::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('country', 2);
            $table->timestamps();
        });
        StaffCountryScope::forgetTheSchema();
    }

    private function buildTheAdmins(): void
    {
        Schema::dropIfExists('admins');
        Schema::dropIfExists('admin_roles');
        Schema::create('admin_roles', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::create('admins', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('admin_role_id')->default(1);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        DB::table('admin_roles')->insert([
            ['id' => 1, 'name' => 'Master Admin', 'module_access' => null, 'status' => 1],
            ['id' => 2, 'name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1],
        ]);
        DB::table('admins')->insert([
            ['id' => 1, 'name' => 'Master', 'email' => 'master@example.test', 'admin_role_id' => 1],
            ['id' => 2, 'name' => 'Marketing', 'email' => 'marketing@example.test', 'admin_role_id' => 2],
        ]);
    }

    /** @param list<string> $countries */
    private function restrictTo(int $admin, array $countries): void
    {
        config(['gcc.staff.country_scopes' => true]);

        foreach ($countries as $country) {
            DB::table(StaffCountryScope::TABLE)->insert(['admin_id' => $admin, 'country' => $country, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function signInAsAdmin(int $admin): void
    {
        $this->actingAs(Admin::query()->findOrFail($admin), 'admin');
    }
}
