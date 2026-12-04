<?php

namespace Tests\Feature\Notifications;

use App\Services\Storefront\StorefrontPushTopics;
use Tests\TestCase;

/**
 * **THE MISMATCH THIS FILE IS NAMED FOR WAS REPAIRED ON 2026-12-04, AND THIS FILE NOW PINS THE AGREEMENT.** The name is kept because six
 * documents and tracker cards cite it; what it guards has changed from an inequality to an equality.
 *
 * What it was: the server published a market's push to `sixvalley_KW` and the customer app subscribed to `sixvalley_kw`. An FCM topic
 * name is matched against `[a-zA-Z0-9-_.~%]+`, which admits both spellings, and nothing folds the case, so a Kuwaiti broadcast was
 * accepted by the gateway, delivered to a topic with no subscribers, and reported as sent -- a failure that looks exactly like a success.
 * Neither side noticed because each repository pinned its OWN spelling: `BroadcastMarketTest` the server's upper case, the customer app's
 * "Kuwait hears Kuwait" the app's lower case, both green for ever and apart.
 *
 * **Which side moved, and why not the one the document recommended.** `docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md` recommended lower-casing
 * `StorefrontPushTopics::ofMarket()` and called it one line. It is not. `ofMarket()` serves THREE families, and two of the three pairs
 * agree today in upper case:
 *
 *   - `maintenance_mode_start_vendor_XX`: this server publishes `..._KW`, and the SELLER app subscribes to `..._KW`, because
 *     `SellerPushTopics.maintenanceOf()` appends `MarketScope.countryCode`, which is `'SA'`. Pinned on both sides -- here in
 *     `StorefrontMaintenancePushTest`, there in `seller_push_topics_test.dart`. **Lower-casing `ofMarket()` would have broken it.**
 *   - `maintenance_mode_start_user_app_XX`: published here, subscribed by nobody -- the customer app takes no market maintenance topic.
 *     A missing app half, not a case question.
 *   - `sixvalley_XX`: the one that disagreed.
 *
 * The suffix is an ISO 3166 code, upper case everywhere else the platform writes one -- this `strtoupper`, the seller app's
 * `MarketScope.countryCode`, and the customer app's own `StorefrontCountry.code`, which `tryParse` trims and upper-cases whatever the
 * server answered in. So the app's `.toLowerCase()` was the single deviation, and it is what moved, in `lavkooapp` PR 23.
 *
 * Still latent on both sides: `gcc.storefronts.enabled` ships off, so no market topic is published or subscribed today. That is why the
 * repair cost no migration in either direction, and it is part of what is pinned below.
 */
class MarketPushTopicCaseMismatchTest extends TestCase
{
    /**
     * What the customer app subscribes to, read from its source rather than remembered:
     * `lavkooapp/lib/push_notification/storefront_topics.dart` builds
     * `'${AppConstants.topic}_${storefront.code.trim().toUpperCase()}'`.
     */
    private const WHAT_THE_APP_SUBSCRIBES_TO = 'sixvalley_KW';

    /** The app's own rule, so that a change on the app side is noticed here and not only in the other repository. */
    private const THE_APPS_RULE = 'toUpperCase()';

    private const THE_APPS_TOPIC_BUILDER = '/lavkooapp/lib/push_notification/storefront_topics.dart';

    protected function setUp(): void
    {
        parent::setUp();
        config(['gcc.storefronts.enabled' => true]);
    }

    public function test_the_server_publishes_every_markets_topic_in_upper_case(): void
    {
        $this->assertSame('sixvalley_KW', StorefrontPushTopics::customerMarketing('kw'));
        $this->assertSame('sixvalley_KW', StorefrontPushTopics::customerMarketing('KW'));
        $this->assertSame('maintenance_mode_start_user_app_KW', StorefrontPushTopics::customerMaintenance('kw'));
        $this->assertSame('maintenance_mode_start_vendor_KW', StorefrontPushTopics::sellerMaintenance('kw'));
    }

    public function test_the_two_sides_now_name_the_same_topic_which_is_the_repair(): void
    {
        $this->assertSame(
            self::WHAT_THE_APP_SUBSCRIBES_TO,
            StorefrontPushTopics::customerMarketing('KW'),
            'The server and the customer app must name the SAME market topic. If this is red, one side has moved again: read '
            . 'docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md, and do not simply change the constant above to match -- a disagreement here '
            . 'means a market broadcast reaches nobody and nothing reports it.',
        );
    }

    /**
     * The seller pair is asserted here as well, beside the one that broke, because it is the reason the repair went to the app: a reader
     * who lower-cases `ofMarket()` to "finish the job" reddens this.
     */
    public function test_the_seller_pair_agrees_in_the_same_case_and_lower_casing_the_builder_would_break_it(): void
    {
        $this->assertSame('maintenance_mode_start_vendor_KW', StorefrontPushTopics::sellerMaintenance('KW'));
        $this->assertSame(
            'maintenance_mode_start_vendor_KW',
            StorefrontPushTopics::sellerMaintenance(' kw '),
            'the seller app subscribes to the upper-case form (seller_push_topics_test.dart), so the server must publish it',
        );
    }

    public function test_a_code_that_is_not_a_market_gets_no_topic_at_all(): void
    {
        $this->assertNull(StorefrontPushTopics::customerMarketing('KWT'), 'a typo must not become a topic nothing publishes to');
        $this->assertNull(StorefrontPushTopics::customerMarketing(''));
        $this->assertNull(StorefrontPushTopics::customerMarketing(null));
    }

    public function test_no_market_topic_exists_while_storefronts_are_off(): void
    {
        config(['gcc.storefronts.enabled' => false]);

        $this->assertNull(StorefrontPushTopics::customerMarketing('KW'), 'nothing is published while the flag is off: that is part of what is pinned');
        $this->assertNull(StorefrontPushTopics::sellerMaintenance('KW'));
    }

    public function test_the_app_upper_cases_its_suffix_where_its_checkout_can_be_read(): void
    {
        $builder = $this->theAppsBuilderBesideThisRepository();

        if ($builder === null) {
            $this->markTestSkipped('the customer app is not checked out beside this repository, so its half is read from its source only where it is present (in CI it is not)');
        }

        $source = (string) file_get_contents($builder);

        $this->assertStringContainsString(
            self::THE_APPS_RULE,
            $source,
            'the customer app no longer upper-cases the market code when it builds its topic, so WHAT_THE_APP_SUBSCRIBES_TO above is out of date',
        );
        $this->assertStringNotContainsString(
            'storefront.code.trim().toLowerCase()',
            $source,
            'the lower-casing that caused the mismatch is back in the customer app',
        );
    }

    /**
     * Where the customer app's topic builder is, if it is checked out beside this repository, or null.
     *
     * The parent is SEARCHED rather than counted. This read was written as `dirname(base_path(), 2)`, which is two levels above the Laravel
     * root -- `/home` for a checkout at `/home/user/lavkoo` -- so it resolved to nothing and the case it guards had never once run, in CI
     * or anywhere else. A session that checks the three repositories out side by side is the only place this half CAN be read, so it is
     * worth finding rather than assuming a depth.
     */
    private function theAppsBuilderBesideThisRepository(): ?string
    {
        foreach ([dirname(base_path()), dirname(base_path(), 2)] as $parent) {
            $builder = $parent . self::THE_APPS_TOPIC_BUILDER;

            if (is_file($builder)) {
                return $builder;
            }
        }

        return null;
    }
}
