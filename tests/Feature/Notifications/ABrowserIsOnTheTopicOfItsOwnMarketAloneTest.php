<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Feature\Marketing\TwoShopsTestCase;

/**
 * The browser's half of the marketing topics: it is on the topic of the market it is shown and on no other, and, while marketing needs
 * consent, only for as long as the person at it may be sent marketing pushes by that market.
 *
 * A page prints the topics its browser is to join and joins them one by one, and that is what happens here: the script of the page is rendered
 * for a shop, its list is read out of it, and each topic is posted to the real address. What stands in for Google is an object that keeps
 * which browser is on which topic, so what is asserted is what a browser is on in the end and not what it was asked.
 */
class ABrowserIsOnTheTopicOfItsOwnMarketAloneTest extends TwoShopsTestCase
{
    private const MAINTENANCE = 'maintenance_mode_start_user_app';

    /** The push service, with the browsers that are on each topic and every call that was made to it. */
    private object $pushService;

    protected function setUp(): void
    {
        parent::setUp();

        View::addLocation(resource_path('themes/default'));
        Schema::table('users', static fn (Blueprint $table) => $table->string('cm_firebase_token_web')->nullable());
        $webApp = json_encode(['apiKey' => 'web-key', 'projectId' => 'lavkoo-test']);
        DB::table('business_settings')->insert(['type' => 'fcm_credentials', 'value' => $webApp]);
        clearWebConfigCacheKeys();
        $this->app->instance('firebase.messaging', $this->pushService = $this->aPushService());
    }

    public function test_a_browser_is_on_its_own_markets_topic_alone_and_is_taken_off_the_one_it_joined_before_markets_had_any(): void
    {
        config(['marketing.consent.enabled' => false]);
        $this->pushService->joined['browser'] = ['sixvalley', self::MAINTENANCE];

        $this->opensAPage(shop: 'AE');
        $this->assertSame([self::MAINTENANCE, 'sixvalley_AE'], $this->topicsOf('browser'));

        $calls = $this->pushService->leaveCalls;
        $this->opensAPage(shop: 'AE');
        $this->assertSame($calls, $this->pushService->leaveCalls, 'the next page asked the push service for what it had answered');

        $this->opensAPage(shop: 'SA');
        $this->assertSame([self::MAINTENANCE, 'sixvalley_SA'], $this->topicsOf('browser'), 'the market it came from still writes to it');

        // A panel belongs to no shop, and a visit there leaves the browser as it was.
        $this->assertSame([self::MAINTENANCE], $this->topicsAPagePrints(shop: null));
        $this->opensAPage(shop: null);
        $this->assertSame([self::MAINTENANCE, 'sixvalley_SA'], $this->topicsOf('browser'));

        // A page that was open when storefronts were switched on still names the old topic.
        $this->pushService->joined['another browser'] = ['sixvalley'];
        $this->joins(topic: 'sixvalley', browser: 'another browser', status: 403);
        $this->joins(topic: self::MAINTENANCE, browser: 'another browser');
        $this->assertSame([self::MAINTENANCE], $this->topicsOf('another browser'));
    }

    public function test_a_topic_the_push_service_does_not_confirm_it_left_is_asked_for_again_and_a_restock_topic_is_never_touched(): void
    {
        config(['marketing.consent.enabled' => false]);
        $this->pushService->joined['browser'] = ['sixvalley', 'restock_7_product_restock_9_topic'];
        $this->pushService->doesNotConfirm = ['sixvalley'];
        session()->put('customer_fcm_topic', ['restock_7_product_restock_9_topic']);

        $this->opensAPage(shop: 'AE');
        $this->assertContains('sixvalley', $this->topicsOf('browser'));

        $this->pushService->doesNotConfirm = [];
        $this->pushService->leaveCalls = [];
        $this->opensAPage(shop: 'AE');
        $this->assertSame([['sixvalley']], $this->pushService->leaveCalls);
        $this->assertSame([self::MAINTENANCE, 'restock_7_product_restock_9_topic', 'sixvalley_AE'], $this->topicsOf('browser'));
    }

    public function test_while_marketing_needs_consent_a_browser_is_on_its_markets_topic_only_while_its_person_agrees(): void
    {
        $this->setMarketPolicy(market: 'AE', policy: MarketingConsent::POLICY_OPT_OUT);
        $customer = $this->aCustomerWhoLivesIn('AE');
        $this->pushService->joined['browser'] = ['sixvalley', 'sixvalley_SA'];

        // Nobody has agreed at the Saudi shop, where people have to: neither a stranger nor somebody who was not asked, or agreed to e-mail.
        $this->opensAPage(shop: 'SA');
        $this->assertSame([self::MAINTENANCE], $this->topicsOf('browser'));
        $this->joins(topic: 'sixvalley_SA', status: 403);
        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->opensAPage(shop: 'SA', customer: $customer);
        $this->assertSame([self::MAINTENANCE], $this->topicsOf('browser'));
        $this->assertSame('browser', $customer->refresh()->cm_firebase_token_web, 'where the messages about their own orders go was not kept');

        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_PUSH]);
        $this->opensAPage(shop: 'SA', customer: $customer);
        $this->assertSame([self::MAINTENANCE, 'sixvalley_SA'], $this->topicsOf('browser'));

        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: []);
        $this->opensAPage(shop: 'SA', customer: $customer);
        $this->assertSame([self::MAINTENANCE], $this->topicsOf('browser'), 'the shop still writes to a browser whose person took the yes back');

        // The Emirati shop writes until it is told not to, by a person it can tell apart from a stranger.
        $this->opensAPage(shop: 'AE');
        $this->assertSame([self::MAINTENANCE, 'sixvalley_AE'], $this->topicsOf('browser'));
        $this->answersOnTheAccountPage(customer: $customer, shop: 'AE', ticked: []);
        $this->opensAPage(shop: 'AE', customer: $customer);
        $this->assertSame([self::MAINTENANCE], $this->topicsOf('browser'));
    }

    /** One shop that asks for consent has one marketing topic, the platform-wide one, and the same rule holds for it. */
    public function test_on_a_platform_of_one_shop_the_platform_wide_topic_is_the_one_that_needs_the_consent(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->pushService->joined['browser'] = ['sixvalley'];

        $this->opensAPage(shop: null, customer: $customer);
        $this->assertSame([self::MAINTENANCE], $this->topicsOf('browser'));

        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_PUSH]);
        $this->opensAPage(shop: null, customer: $customer);
        $this->assertSame([self::MAINTENANCE, 'sixvalley'], $this->topicsOf('browser'));
    }

    public function test_with_both_switches_off_a_browser_joins_what_it_always_joined_and_nothing_is_asked_of_anybody(): void
    {
        config(['gcc.storefronts.enabled' => false, 'marketing.consent.enabled' => false]);
        $this->pushService->joined['browser'] = ['sixvalley_AE'];
        // Every page has read the shop's settings before it comes to its topics; whether consent is asked for is one of them.
        getWebConfig(name: 'company_name');
        DB::enableQueryLog();

        $this->assertSame(['sixvalley', self::MAINTENANCE], getFCMTopicListToSubscribe());
        $this->assertSame([], DB::getQueryLog(), 'the list of a page reads the database');

        $this->opensAPage(shop: null);
        $this->assertSame([self::MAINTENANCE, 'sixvalley', 'sixvalley_AE'], $this->topicsOf('browser'));

        // Whatever topic it asks for is the one it joins.
        $this->joins(topic: 'sixvalley_KW');
        $this->assertSame([self::MAINTENANCE, 'sixvalley', 'sixvalley_AE', 'sixvalley_KW'], $this->topicsOf('browser'));
        $this->assertSame([], $this->pushService->leaveCalls);
    }

    // ---- the browser -----------------------------------------------------------------------------------------------------------------

    /** Opens a page of this shop, or one of no shop, and joins what it prints in the order it prints it, as its script does. */
    private function opensAPage(?string $shop, ?User $customer = null): void
    {
        foreach ($this->topicsAPagePrints(shop: $shop, customer: $customer) as $topic) {
            $this->joins(topic: $topic, customer: $customer);
        }
    }

    /** @return list<string> the topics the script of the page hands to the browser */
    private function topicsAPagePrints(?string $shop, ?User $customer = null): array
    {
        $this->signIn(customer: $customer);
        $render = static fn (): string => view('layouts.front-end.partials._firebase-script')->render();
        $page = $shop === null ? $render() : $this->servedBy(shop: $shop, callback: $render);

        $this->assertSame(1, preg_match('/const topics = (\[.*?\]);/', $page, $printed), 'the page names no topics for its browser');

        return json_decode($printed[1], true, 2, JSON_THROW_ON_ERROR);
    }

    private function joins(string $topic, string $browser = 'browser', ?User $customer = null, int $status = 200): void
    {
        $this->signIn(customer: $customer);
        $this->serveNobody();
        $this->postJson(route('system.subscribeToTopic'), ['token' => $browser, 'topic' => $topic])->assertStatus($status);
    }

    private function signIn(?User $customer): void
    {
        $this->app['auth']->forgetGuards();
        if ($customer !== null) {
            $this->actingAs($customer, 'customer');
        }
    }

    /** @return list<string> the topics this browser is on, in the order of the alphabet */
    private function topicsOf(string $browser): array
    {
        $topics = $this->pushService->joined[$browser] ?? [];
        sort($topics);

        return $topics;
    }

    private function aPushService(): object
    {
        return new class {
            /** @var array<string, list<string>> browser => the topics it is on */
            public array $joined = [];

            /** @var list<list<string>> the topics of every call that takes a browser off some */
            public array $leaveCalls = [];

            /** @var list<string> topics it answers with an error when a browser is to be taken off them */
            public array $doesNotConfirm = [];

            public function subscribeToTopic(string $topic, string $token): array
            {
                $this->joined[$token] = array_values(array_unique([...$this->joined[$token] ?? [], $topic]));

                return [$topic => [$token => 'OK']];
            }

            public function unsubscribeFromTopics(array $topics, string $token): array
            {
                $this->leaveCalls[] = $topics;
                $left = array_diff($topics, $this->doesNotConfirm);
                $this->joined[$token] = array_values(array_diff($this->joined[$token] ?? [], $left));

                return array_combine($topics, array_map(
                    static fn (string $topic): array => [$token => in_array($topic, $left, true) ? 'OK' : 'INTERNAL'],
                    $topics,
                ));
            }
        };
    }
}
