<?php

namespace Tests\Feature\Notifications;

use App\Http\Controllers\FirebaseController;
use App\Http\Requests\Request;
use Tests\Feature\Address\ApiAddressTestCase;

/** A shop whose Firebase account was never typed in: a browser that offers its token is told no, and nothing falls over. */
class AShopWithoutAPushAccountStillAnswersItsBrowsersTest extends ApiAddressTestCase
{
    public function test_a_browser_is_refused_and_not_answered_with_an_error(): void
    {
        $this->assertEmpty(getWebConfig(name: 'push_notification_key'));

        $this->postJson('/system/subscribe-to-topic', ['token' => 'a-browser', 'topic' => 'sixvalley'])->assertUnauthorized();
    }

    public function test_a_shop_may_keep_the_token_of_its_browser(): void
    {
        $this->assertSame(200, app(FirebaseController::class)->saveSellerWebToken(new Request(['token' => 'a-browser']))->getStatusCode());
    }
}
