<?php

namespace Tests\Feature\Notifications;

use App\Http\Controllers\FirebaseController;
use App\Http\Requests\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;

/** A shop whose Firebase account was never typed in: a browser that offers its token is told no, and nothing falls over. */
class AShopWithoutAPushAccountStillAnswersItsBrowsersTest extends ApiAddressTestCase
{
    public function test_a_browser_is_refused_and_not_answered_with_an_error(): void
    {
        $this->assertEmpty(getWebConfig(name: 'push_notification_key'));

        $this->postJson('/system/subscribe-to-topic', ['token' => 'a-browser', 'topic' => 'sixvalley'])->assertUnauthorized();
    }

    public function test_what_the_push_service_said_is_kept_in_the_log_and_not_told(): void
    {
        Exceptions::fake();
        app()->bind('firebase.messaging', static fn () => throw new RuntimeException('no key at /srv/shop/firebase.json'));

        $answer = $this->postJson('/system/subscribe-to-topic', ['token' => 'a-browser', 'topic' => 'sixvalley'])->assertStatus(503);

        $this->assertSame(['message'], array_keys($answer->json()));
        $this->assertStringNotContainsString('firebase.json', $answer->getContent());
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_shop_with_a_broken_key_still_keeps_the_token_of_its_browser(): void
    {
        app()->bind('firebase.messaging', static fn () => throw new RuntimeException('no key'));

        $this->test_a_shop_may_keep_the_token_of_its_browser();
    }

    public function test_a_shop_may_keep_the_token_of_its_browser(): void
    {
        $this->assertSame(200, app(FirebaseController::class)->saveSellerWebToken(new Request(['token' => 'a-browser']))->getStatusCode());
    }

    /** A key with a missing half opened no message service, and took down with it whatever asked for one: this address, and the list of the routes of the application. */
    #[TestWith([['type' => 'service_account']])]
    #[TestWith([['status' => 0]])]
    public function test_a_key_filled_in_by_half_is_no_key(array $key): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'push_notification_key'], ['value' => json_encode($key)]);
        Cache::flush();

        $this->postJson('/system/subscribe-to-topic', ['token' => 'a-browser', 'topic' => 'sixvalley'])->assertUnauthorized();
    }
}
