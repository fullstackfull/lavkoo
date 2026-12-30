<?php

namespace Tests\Feature\Notifications;

use App\Models\BusinessSetting;
use App\Services\Notification\NotificationAttemptLog;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakesThePushService;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The delivery code a rider asks for once more, and what a rider is told of the cash a shop took, leave through the shop's own push account. */
class APushThatDidNotLeaveIsNotSaidToHaveLeftTest extends TestCase
{
    use FakesThePushService;
    use OpensTheWholeShop;

    private const ORDER = WholeShop::CUSTOMERS_ORDER;

    private const CODE = '482913';

    private const UNSENT = 'the_code_could_not_be_sent_the_customer_finds_it_on_the_page_of_the_order';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class]);

        DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'out_for_delivery', 'verification_status' => 1, 'verification_code' => self::CODE, 'is_guest' => 0]);
        DB::table('users')->update(['cm_firebase_token' => 'the-telephone-of-a-customer']);
        BusinessSetting::query()->where('type', 'push_notification_key')->delete();
        DB::table(NotificationAttemptLog::TABLE)->delete();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_a_code_sent_once_more_reaches_the_customer_through_the_push_account_of_the_shop(): void
    {
        $this->configureThePushService(privateKey: $this->theThrowawayPrivateKey());

        $this->resend()->assertOk()->assertExactJson(['message' => 'successfully send verification code']);

        $code = $this->order()->verification_code;
        $this->assertNotSame(self::CODE, $code);
        $this->assertSame(0, (int) $this->order()->verification_status);
        [$push] = $this->pushesSent();
        $this->assertSame(self::FCM_SEND_URL, $push->url());
        $this->assertSame('the-telephone-of-a-customer', $push['message']['token']);
        $this->assertStringEndsWith(' ' . $code, $push['message']['notification']['body']);
        $this->assertSame([(string) self::ORDER, 'order'], [$push['message']['data']['order_id'], $push['message']['data']['type']]);
        $this->assertSame(NotificationAttemptLog::STATUS_SENT, DB::table(NotificationAttemptLog::TABLE)->sole()->status);
        $this->assertStringNotContainsString($code, DB::table(NotificationAttemptLog::TABLE)->get()->toJson());
    }

    /** Where one message about an order is sent once, a second code is another message and not the first one again. */
    public function test_a_second_code_is_not_taken_for_a_replay_of_the_first(): void
    {
        config(['gcc.notifications.idempotency' => true]);
        $this->configureThePushService(privateKey: $this->theThrowawayPrivateKey());

        $this->resend()->assertOk();
        $this->resend()->assertOk();

        $this->assertCount(2, $this->pushesSent());
        $this->assertStringEndsWith(' ' . $this->order()->verification_code, $this->pushesSent()[1]['message']['notification']['body']);
    }

    /** The code of an order is told by the market the order was sold in, whichever market the rider's app names. */
    public function test_the_push_says_which_market_the_order_is_of(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        DB::table('orders')->where('id', self::ORDER)->update(['storefront_country' => 'KW']);
        $this->configureThePushService(privateKey: $this->theThrowawayPrivateKey());

        $this->resend()->assertOk();

        $this->assertSame('KW', $this->pushesSent()[0]['message']['data']['storefront']);
    }

    /** @return array<string, array{callable}> */
    public static function whatKeepsAPushFromLeaving(): array
    {
        return [
            'the push service refuses it' => [static function (self $test): void {
                Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED']], 401)]);
                $test->configureThePushService(privateKey: $test->theThrowawayPrivateKey());
            }],
            'the push service is not reached' => [static function (self $test): void {
                Http::fake(['fcm.googleapis.com/*' => Http::failedConnection()]);
                $test->configureThePushService(privateKey: $test->theThrowawayPrivateKey());
            }],
            'the shop has no push account' => [static fn () => Http::fake()],
        ];
    }

    /** The rider is told, and a code the customer has is not taken from them for one that did not arrive. */
    #[DataProvider('whatKeepsAPushFromLeaving')]
    public function test_a_code_that_did_not_leave_is_not_said_to_have_left(callable $theAccount): void
    {
        $theAccount($this);

        $this->resend()->assertForbidden()->assertExactJson(['message' => translate(self::UNSENT)]);
        $this->assertSame([self::CODE, 1], [$this->order()->verification_code, (int) $this->order()->verification_status]);

        // An order without a code is given one all the same, for the page of the order.
        DB::table('orders')->where('id', self::ORDER)->update(['verification_code' => '0']);
        $this->resend()->assertForbidden()->assertExactJson(['message' => translate(self::UNSENT)]);
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $this->order()->verification_code);
    }

    public function test_a_rider_is_told_through_the_same_account_that_a_shop_took_their_cash(): void
    {
        $this->configureThePushService(privateKey: $this->theThrowawayPrivateKey());

        $this->takeCash()->assertOk();

        [$push] = $this->pushesSent();
        $this->assertSame([self::FCM_SEND_URL, 'the-telephone-of-a-rider'], [$push->url(), $push['message']['token']]);
        $this->assertSame(['The shop took your cash', 'notification'], [$push['message']['data']['body'], $push['message']['data']['type']]);
        $this->assertEquals(7, DB::table('deliveryman_wallets')->where('delivery_man_id', WholeShop::RIDER_ID)->value('cash_in_hand'));
    }

    /** The cash is in, so the shop is told that: what the rider reads is another matter. */
    #[DataProvider('whatKeepsAPushFromLeaving')]
    public function test_cash_is_taken_also_when_the_rider_cannot_be_told(callable $theAccount): void
    {
        $theAccount($this);

        $this->takeCash()->assertOk()->assertExactJson(['message' => translate('amount_receive_successfully!')]);

        $this->assertEquals(7, DB::table('deliveryman_wallets')->where('delivery_man_id', WholeShop::RIDER_ID)->value('cash_in_hand'));
    }

    private function takeCash(): TestResponse
    {
        DB::table('delivery_men')->where('id', WholeShop::RIDER_ID)->update(['seller_id' => WholeShop::SHOP_ID, 'fcm_token' => 'the-telephone-of-a-rider', 'app_language' => 'en']);
        DB::table('deliveryman_wallets')->updateOrInsert(['delivery_man_id' => WholeShop::RIDER_ID], ['cash_in_hand' => 12]);
        DB::table('notification_messages')->updateOrInsert(['key' => 'cash_collect_by_seller_message', 'user_type' => 'delivery_man'], ['message' => 'The shop took your cash', 'status' => 1]);

        return $this->withToken(WholeShop::SHOP_TOKEN)->postJson('/api/v3/seller/delivery-man/cash-receive', ['deliveryman_id' => WholeShop::RIDER_ID, 'amount' => 5]);
    }

    private function resend(): TestResponse
    {
        return $this->withToken(WholeShop::RIDER_TOKEN)->postJson('/api/v2/delivery-man/resend-verification-code', ['order_id' => self::ORDER]);
    }

    private function order(): object
    {
        return DB::table('orders')->find(self::ORDER);
    }
}
