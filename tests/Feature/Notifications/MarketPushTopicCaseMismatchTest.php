<?php

namespace Tests\Feature\Notifications;

use App\Services\Storefront\StorefrontPushTopics;
use Tests\TestCase;

/**
 * TODAY'S BEHAVIOUR, PINNED, NOT ENDORSED: the server publishes a market's push to `sixvalley_KW` and the customer app subscribes to
 * `sixvalley_kw`, so the two name different topics (`docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md`).
 *
 * An FCM topic name is matched against `[a-zA-Z0-9-_.~%]+`, which admits both spellings, and nothing folds the case. So a Kuwaiti
 * broadcast is accepted by the gateway, delivered to a topic with no subscribers, and reported as sent: the failure looks exactly like a
 * success, which is why it is worth a test of its own rather than a line in a document.
 *
 * Why neither side noticed: each repository pins its OWN spelling and nothing compares them. `BroadcastMarketTest` asserts the server's
 * upper-case name, and the customer app's "Kuwait hears Kuwait" asserts the app's lower-case one. Both are green, for ever, apart.
 *
 * It is latent: `gcc.storefronts.enabled` ships off on both sides, so no market topic is published or subscribed today. It must be settled
 * before that flag goes on anywhere.
 *
 * **When this test goes red because the two now agree, that is the repair, not a regression.** Replace the inequality with the equality
 * and the document's recommendation becomes the pin: the server lower-cases its suffix, because it is the publisher, it needs no app
 * release, and `StorefrontPushTopics::CUSTOMER_MARKETING` is already lower case.
 */
class MarketPushTopicCaseMismatchTest extends TestCase
{
    /**
     * What the customer app subscribes to, read from its source rather than remembered:
     * `lavkooapp/lib/push_notification/storefront_topics.dart:37` builds
     * `'${AppConstants.topic}_${storefront.code.trim().toLowerCase()}'`.
     */
    private const WHAT_THE_APP_SUBSCRIBES_TO = 'sixvalley_kw';

    /** The app's own rule, so that a change on the app side is noticed here and not only in the other repository. */
    private const THE_APPS_RULE = 'toLowerCase()';

    private const THE_APPS_TOPIC_BUILDER = '/lavkooapp/lib/push_notification/storefront_topics.dart';

    protected function setUp(): void
    {
        parent::setUp();
        config(['gcc.storefronts.enabled' => true]);
    }

    public function test_the_server_publishes_a_markets_marketing_push_in_upper_case(): void
    {
        $this->assertSame('sixvalley_KW', StorefrontPushTopics::customerMarketing('kw'));
        $this->assertSame('sixvalley_KW', StorefrontPushTopics::customerMarketing('KW'));
        $this->assertSame('maintenance_mode_start_user_app_KW', StorefrontPushTopics::customerMaintenance('kw'));
        $this->assertSame('maintenance_mode_start_vendor_KW', StorefrontPushTopics::sellerMaintenance('kw'));
    }

    public function test_the_two_sides_name_different_topics_which_is_the_defect(): void
    {
        $this->assertNotSame(
            self::WHAT_THE_APP_SUBSCRIBES_TO,
            StorefrontPushTopics::customerMarketing('KW'),
            'The server and the customer app now name the SAME market topic. That is the repair this pin was waiting for: replace this '
            . 'inequality with an equality, and record in docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md which side moved.',
        );
        $this->assertSame(
            strtolower((string) StorefrontPushTopics::customerMarketing('KW')),
            self::WHAT_THE_APP_SUBSCRIBES_TO,
            'the two differ by MORE than the case of the market code now, so neither this pin nor the document describes the mismatch any more',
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

        $this->assertNull(StorefrontPushTopics::customerMarketing('KW'), 'the mismatch is latent only because the flag ships off: that is part of what is pinned');
        $this->assertNull(StorefrontPushTopics::sellerMaintenance('KW'));
    }

    public function test_the_app_still_lower_cases_its_suffix_where_its_checkout_can_be_read(): void
    {
        $builder = dirname(base_path(), 2) . self::THE_APPS_TOPIC_BUILDER;

        if (!is_file($builder)) {
            $this->markTestSkipped('the customer app is not checked out beside this repository, so its half is read from its source only where it is present (in CI it is not)');
        }

        $source = (string) file_get_contents($builder);

        $this->assertStringContainsString(
            self::THE_APPS_RULE,
            $source,
            'the customer app no longer lower-cases the market code when it builds its topic, so WHAT_THE_APP_SUBSCRIBES_TO above is out of date',
        );
    }
}
