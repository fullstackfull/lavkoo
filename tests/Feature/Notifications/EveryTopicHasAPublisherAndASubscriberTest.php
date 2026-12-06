<?php

namespace Tests\Feature\Notifications;

use App\Services\PlatformAdmin\PlatformAdminTopics;
use Tests\TestCase;

/**
 * I-06: the push-topic inventory names every send AND subscribe site, across the backend and both apps.
 *
 * `PushTopicNamesTest` pins the backend half in four ways and says plainly, in its own docblock, what it does not see: "the apps. The
 * customer app, the seller app and the delivery-man app subscribe to their topics in their own code; no test here (or anywhere in this
 * repository) reads that code, so a topic renamed on that side is not seen by this test." That is the half this file is for.
 *
 * A topic is a rendezvous, and either end can be empty without anybody being told. A topic the backend publishes to that no app subscribes
 * to is a message sent into nothing. A topic an app subscribes to that the backend never publishes to is a channel that will never carry
 * anything -- a feature that looks wired and is not. **Neither shows up as an error anywhere**: FCM accepts a publish to a topic with no
 * subscribers, and a subscribe to a topic with no publisher, and reports success for both.
 *
 * So both directions are asked here, and every exemption names the fact that earns it:
 *
 *   - **`lavkoo_seller`** is subscribed by every seller device (`lavkooappseller lib/notification/seller_push_topics.dart`,
 *     `platformWide`) and this backend publishes to it nowhere. Known, and recorded where it is relevant rather than here:
 *     `app/Services/Storefront/StorefrontPushTopics.php` says whether it should be deleted is the owner's **Q-44**. The exemption is
 *     checked, not asserted -- the citation has to still be in that file.
 *   - **`maintenance_mode_start_deliveryman`** is published to and the app that would hear it is the delivery-man app, which is not one of
 *     these three repositories (a standing coverage gap, not a finding). What CAN be checked is that nothing in THIS repository subscribes
 *     to it, so the exemption is not hiding a browser page that does.
 *   - **`demo_reset`** is published before the demo database is wiped. No app in the pinned contract below and no page of this repository
 *     subscribes to it. It is upstream behaviour kept for the demo build, and it moves no customer's data.
 *
 * **The app side is a pinned contract, not a scan**, exactly as `DigitalFileRoutesTheAppsHoldTest` pins the file routes the apps hold: a
 * test in this repository cannot read another repository's source. Each entry names the app, the file in it, and the literal. The agreement
 * is one-directional on purpose -- this file is the backend's record of what it believes the apps subscribe to, and each app's own suite
 * pins its end. If the two ever disagree, a message goes nowhere and nobody is told, which is the whole reason for writing it down twice.
 *
 * The per-market variants (`sixvalley_KW`, `maintenance_mode_start_vendor_KW`, ...) are NOT listed here one by one: both sides build them
 * from one rule, and that the rules agree is pinned by `StorefrontMaintenancePushTest` ("the topic of a market is the platform topic with
 * the market appended"). Here only the platform-wide names are matched end to end.
 */
class EveryTopicHasAPublisherAndASubscriberTest extends TestCase
{
    /** @var list<string> the topics this backend publishes to, read against the inventory `PushTopicNamesTest` keeps */
    private const PUBLISHED = [
        'sixvalley',
        'maintenance_mode_start_user_app',
        'maintenance_mode_start_vendor',
        'maintenance_mode_start_deliveryman',
        'theme_updates_user_app',
        'demo_reset',
        'restock_{id}_product_restock_{product_id}_topic',
    ];

    /**
     * What each app subscribes to, as its own source writes it: the app, the file, the constant and the string that constant holds.
     *
     * @var list<array{app: string, file: string, through: string, topic: string}>
     */
    private const WHAT_EACH_APP_SUBSCRIBES_TO = [
        ['app' => 'lavkooapp', 'file' => 'lib/push_notification/storefront_topics.dart', 'through' => 'AppConstants.topic', 'topic' => 'sixvalley'],
        ['app' => 'lavkooapp', 'file' => 'lib/push_notification/storefront_topics.dart', 'through' => 'AppConstants.demoTopic', 'topic' => 'sixvalley'],
        ['app' => 'lavkooapp', 'file' => 'lib/features/splash/controllers/splash_controller.dart', 'through' => 'AppConstants.maintenanceModeTopic', 'topic' => 'maintenance_mode_start_user_app'],
        ['app' => 'lavkooapp', 'file' => 'lib/features/splash/controllers/splash_controller.dart', 'through' => 'AppConstants.themeUpdatesTopic', 'topic' => 'theme_updates_user_app'],
        ['app' => 'lavkooapp', 'file' => 'lib/features/restock/controllers/restock_controller.dart', 'through' => 'item.fcmTopic', 'topic' => 'restock_{id}_product_restock_{product_id}_topic'],
        ['app' => 'lavkooappseller', 'file' => 'lib/notification/seller_push_topics.dart', 'through' => 'AppConstants.topic', 'topic' => 'lavkoo_seller'],
        ['app' => 'lavkooappseller', 'file' => 'lib/notification/seller_push_topics.dart', 'through' => 'AppConstants.maintenanceModeTopic', 'topic' => 'maintenance_mode_start_vendor'],
    ];

    /** @var array<string, string> a topic an app subscribes to that this backend publishes to nowhere, with where that is recorded */
    private const SILENT_BY_RECORD = [
        'lavkoo_seller' => 'app/Services/Storefront/StorefrontPushTopics.php',
    ];

    /** @var array<string, string> a topic this backend publishes to that nothing here or in the pinned contract hears, with why */
    private const UNHEARD_BY_RECORD = [
        'maintenance_mode_start_deliveryman' => 'the delivery-man app is not one of these three repositories, so its subscription cannot be read from here',
        'demo_reset' => 'published before the demo database is wiped; upstream behaviour kept for the demo build, and it moves no customer data',
    ];

    /** The citation that has to still be in the file `SILENT_BY_RECORD` names, so the exemption cannot outlive its reason. */
    private const THE_OWNER_QUESTION = 'Q-44';

    /** The backend's own list of what a browser is subscribed to, which is the third subscriber beside the two apps. */
    private const BROWSER_SUBSCRIPTION_LIST = 'app/Utils/settings.php';

    private function sourceOf(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    /** @return list<string> */
    private function topicsOfTheInventory(): array
    {
        $names = array_column(PushTopicNamesTest::TOPICS, 'name');
        sort($names);

        return array_values(array_unique($names));
    }

    /** @return list<string> */
    private function whatTheBrowserSubscribesTo(): array
    {
        preg_match_all(
            '/\$topics\s*=\s*\[(?<list>[^\]]*)\]/',
            $this->sourceOf(self::BROWSER_SUBSCRIPTION_LIST),
            $lists,
        );

        $names = [];

        foreach ($lists['list'] as $list) {
            preg_match_all('/([\'"])(?<name>[\w.~%-]+)\1/', $list, $written);
            $names = [...$names, ...$written['name']];
        }

        return array_values(array_unique($names));
    }

    public function test_the_inventory_and_this_files_published_list_are_the_same_set(): void
    {
        $published = self::PUBLISHED;
        sort($published);

        $this->assertSame(
            $this->topicsOfTheInventory(),
            $published,
            'a topic has been added to or removed from the inventory in PushTopicNamesTest and this file has not been told. Classify it '
            . 'here: say who publishes to it and who subscribes, or record why one end is empty. An inventory and a reconciliation that '
            . 'disagree are worse than either alone.',
        );
    }

    public function test_every_topic_an_app_subscribes_to_has_a_publisher_or_a_recorded_reason(): void
    {
        $withoutAPublisher = [];

        foreach (self::WHAT_EACH_APP_SUBSCRIBES_TO as $subscription) {
            if (in_array($subscription['topic'], self::PUBLISHED, true)) {
                continue;
            }

            if (array_key_exists($subscription['topic'], self::SILENT_BY_RECORD)) {
                $record = self::SILENT_BY_RECORD[$subscription['topic']];

                $this->assertStringContainsString(
                    self::THE_OWNER_QUESTION,
                    $this->sourceOf($record),
                    $record . ' no longer names ' . self::THE_OWNER_QUESTION . ', so the exemption of ' . $subscription['topic']
                    . ' has lost the record that justified it: either the question was answered -- act on the answer -- or the citation '
                    . 'was moved, and this list has to point at wherever it went.',
                );

                continue;
            }

            $withoutAPublisher[] = $subscription['app'] . ' subscribes to ' . $subscription['topic']
                . ' (' . $subscription['through'] . ' in ' . $subscription['file'] . ') and nothing publishes to it';
        }

        $this->assertSame(
            [],
            $withoutAPublisher,
            'an app is subscribed to a topic this backend never publishes to. The app will wait for a message that is never sent and no '
            . 'error is raised at either end, so decide which it is: a publisher that was renamed or removed here, or a channel the app '
            . 'should stop subscribing to.',
        );
    }

    public function test_every_topic_the_backend_publishes_to_has_a_subscriber_or_a_recorded_reason(): void
    {
        $subscribedByAnApp = array_column(self::WHAT_EACH_APP_SUBSCRIBES_TO, 'topic');
        $subscribedByABrowser = $this->whatTheBrowserSubscribesTo();
        $unheard = [];

        foreach (self::PUBLISHED as $topic) {
            if (in_array($topic, $subscribedByAnApp, true) || in_array($topic, $subscribedByABrowser, true)) {
                continue;
            }

            if (array_key_exists($topic, self::UNHEARD_BY_RECORD)) {
                $this->assertNotContains(
                    $topic,
                    $subscribedByABrowser,
                    $topic . ' is exempted as heard by nothing in this repository, and ' . self::BROWSER_SUBSCRIPTION_LIST
                    . ' now subscribes a browser to it. The exemption is wrong: remove it and say who hears this topic.',
                );

                continue;
            }

            $unheard[] = $topic;
        }

        $this->assertSame(
            [],
            $unheard,
            'this backend publishes to a topic that neither app nor browser subscribes to. The message goes nowhere and FCM reports '
            . 'success, so decide which it is: a subscriber that was renamed on the app side, or a publish that should stop.',
        );
    }

    /**
     * Why an admin topic can never be delivered to a seller's or a customer's device: every one of them begins with a prefix no app topic
     * has.
     *
     * `PlatformAdminTopics::NOT_OURS` names four topics an admin topic may not equal, and its own test proves none does. That list is a
     * belt; this is the braces, and it is the stronger of the two because it holds for a topic nobody has thought of yet. A device
     * subscribed to anything beginning with the admin prefix would receive what the console sends its operators.
     */
    public function test_no_topic_an_app_subscribes_to_could_be_mistaken_for_an_admin_topic(): void
    {
        $collisions = [];

        foreach (self::WHAT_EACH_APP_SUBSCRIBES_TO as $subscription) {
            if (str_starts_with($subscription['topic'], PlatformAdminTopics::PREFIX)) {
                $collisions[] = $subscription['app'] . ' subscribes to ' . $subscription['topic'];
            }
        }

        $this->assertNotSame('', PlatformAdminTopics::PREFIX, 'an empty admin prefix would make the check below pass for every name');
        $this->assertSame(
            [],
            $collisions,
            'an app subscribes to a topic beginning with the platform-admin prefix. That device would receive what the console sends its '
            . 'operators: change the name on the app side, do not widen the prefix.',
        );
    }
}
