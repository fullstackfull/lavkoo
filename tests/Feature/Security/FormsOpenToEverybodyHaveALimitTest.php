<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Identity\OneTimeCodeBlock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** What anybody can send without signing in is taken a number of times a minute and then no more, and looking an order up tells nothing beside the order (SEC-15). */
final class FormsOpenToEverybodyHaveALimitTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, string, int}> */
    public static function forms(): array
    {
        return [
            'a letter to the shop' => ['POST', '/contact/store', 10],
            'a letter to the shop from the app' => ['POST', '/api/v1/contact-us', 10],
            'the newsletter' => ['POST', '/subscription', 10],
            'a ticket' => ['POST', '/ticket-submit', 10],
            'a coupon' => ['POST', '/coupon/apply', 30],
            'an order looked up on the website' => ['GET', '/track-order/result', 30],
            'an order looked up in the app' => ['POST', '/api/v1/order/track-order', 30],
            'registering' => ['POST', '/customer/auth/sign-up', 15],
            'a code' => ['POST', '/customer/auth/verify', 15],
            'a forgotten password' => ['POST', '/customer/auth/forgot-password', 15],
            'a code for it' => ['POST', '/customer/auth/verify-recover-password', 15],
            'a new password' => ['POST', '/customer/auth/reset-password', 15],
        ];
    }

    #[DataProvider('forms')]
    public function test_a_form_is_taken_a_number_of_times_a_minute(string $method, string $address, int $times): void
    {
        foreach (range(1, $times) as $time) {
            $this->assertNotSame(429, $this->json($method, $address)->getStatusCode(), "the request number $time");
        }

        $this->json($method, $address)->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->assertNotSame(429, $this->json($method, $address)->getStatusCode());
    }

    public function test_opening_the_pages_of_an_account_is_not_counted(): void
    {
        foreach (range(1, 20) as $ignored) {
            $this->assertNotSame(429, $this->get('/customer/auth/recover-password')->getStatusCode());
        }
    }

    public function test_an_order_that_is_not_found_is_answered_with_one_sentence_whatever_was_wrong(): void
    {
        DB::table('users')->where('id', WholeShop::STRANGER_ID)->update(['phone' => '+966500000006']);
        $asks = fn (mixed $order, mixed $phone): string => (string) $this->postJson('/api/v1/order/track-order', ['order_id' => $order, 'phone_number' => $phone])->assertForbidden()->getContent();

        $this->assertCount(1, array_unique([
            'a number nobody has' => $asks(WholeShop::CUSTOMERS_ORDER, '+966599999999'),
            'the number of somebody else' => $asks(WholeShop::CUSTOMERS_ORDER, '+966500000006'),
            'an order that does not exist' => $asks(999999999, '+966500000006'),
            'no number' => $asks(WholeShop::CUSTOMERS_ORDER, null),
        ]));
    }

    public function test_a_shop_that_has_set_no_length_blocks_wrong_codes_for_ten_minutes_and_one_that_has_keeps_its_own(): void
    {
        DB::table('business_settings')->where('type', 'temporary_block_time')->delete();
        Cache::flush();
        $this->assertSame(600, app(OneTimeCodeBlock::class)->blockLength());

        DB::table('business_settings')->insert(['type' => 'temporary_block_time', 'value' => '45']);
        Cache::flush();
        $this->assertSame(45, app(OneTimeCodeBlock::class)->blockLength());
    }
}
