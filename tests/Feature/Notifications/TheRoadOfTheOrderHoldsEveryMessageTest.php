<?php

namespace Tests\Feature\Notifications;

use App\Services\Notification\RoadOfMessages;
use App\Services\PushNotificationService;
use App\Traits\PushNotificationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The screen of the push texts shows them as the road of an order: every message the server offers has its stop, once, with a name of its own. */
class TheRoadOfTheOrderHoldsEveryMessageTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function readers(): array
    {
        return ['the customer' => ['customer'], 'the shop' => ['seller'], 'the rider' => ['delivery_man']];
    }

    #[DataProvider('readers')]
    public function test_every_message_has_one_stop_with_its_own_name(string $userType): void
    {
        $offered = app(PushNotificationService::class)->getMessageKeyData(userType: $userType);
        $road = $this->roadOf(userType: $userType, keys: $offered);
        $stops = collect($road)->flatMap(static fn (array $chapter): array => $chapter['stops']);

        $this->assertEqualsCanonicalizing($offered, $stops->pluck('key')->all());
        $this->assertCount(count($offered), $stops->pluck('name')->unique(), 'two stops of one road carry the same name');
        $this->assertSame(['road', 'turns', 'beside'], array_keys($road));
    }

    public function test_a_message_nobody_placed_stands_beside_the_road_and_an_auction_in_its_own_chapter(): void
    {
        $road = $this->roadOf(userType: 'customer', keys: ['auction_won', 'a_message_of_tomorrow']);

        $this->assertSame(['auctions' => ['auction_won'], 'beside' => ['a_message_of_tomorrow']], collect($road)
            ->map(static fn (array $chapter): array => array_column($chapter['stops'], 'key'))->sortKeys()->all());
    }

    public function test_only_what_the_sender_fills_in_is_offered(): void
    {
        $road = app(RoadOfMessages::class);

        $this->assertArrayHasKey('{orderId}', $road->wordsOf('order_pending_message'));
        $this->assertArrayNotHasKey('{orderId}', $road->wordsOf('message_from_seller'));
        $this->assertSame([], $road->wordsOf('withdraw_request_status_message'));
    }

    public function test_the_moment_of_sending_is_written_in_arabic_for_the_shops_arabic(): void
    {
        app()->setLocale('sa');
        $sender = new class {
            use PushNotificationTrait;

            public function moment(): string
            {
                return $this->theMomentOfSending();
            }
        };

        $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $sender->moment());
    }

    /**
     * @param list<string> $keys
     * @return array<string, array<string, mixed>>
     */
    private function roadOf(string $userType, array $keys): array
    {
        return app(RoadOfMessages::class)->of(userType: $userType, messages: array_map(static fn (string $key): array => ['key' => $key], $keys));
    }
}
