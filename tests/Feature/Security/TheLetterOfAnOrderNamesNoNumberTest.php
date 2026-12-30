<?php

namespace Tests\Feature\Security;

use App\Mail\OrderPlaced;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The letter of an order leads to that order and to no other, and its address carries no telephone number (MIS-09). */
final class TheLetterOfAnOrderNamesNoNumberTest extends TestCase
{
    use OpensTheWholeShop;

    private const PHONE = '+966500000005';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        Cache::flush();
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['phone' => self::PHONE]);
        DB::table('orders')->whereIn('id', [WholeShop::CUSTOMERS_ORDER, WholeShop::STRANGERS_ORDER])->update(['order_type' => 'default_type']);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_address_in_the_letter_carries_the_order_and_no_number_and_opens_it(): void
    {
        $address = $this->addressInTheLetter();

        parse_str((string) parse_url($address, PHP_URL_QUERY), $asked);
        $this->assertSame((string) WholeShop::CUSTOMERS_ORDER, $asked['order_id']);
        $this->assertArrayNotHasKey('phone_number', $asked);
        $this->assertStringNotContainsString(ltrim(self::PHONE, '+'), urldecode($address));
        $this->assertSame('email', $asked['utm_source'], 'the visit is still counted as one that came from the letter');

        $this->assertOpens(WholeShop::CUSTOMERS_ORDER, $this->get($address));
        $this->assertOpens(WholeShop::CUSTOMERS_ORDER, $this->get($address . '&fbclid=added-by-a-mail-program'));
    }

    public function test_it_opens_no_other_order_and_not_for_ever(): void
    {
        $address = $this->addressInTheLetter();

        $this->assertAsks($this->get(str_replace((string) WholeShop::CUSTOMERS_ORDER, (string) WholeShop::STRANGERS_ORDER, $address)));
        $this->assertAsks($this->get(preg_replace('/signature=\w+/', 'signature=' . str_repeat('a', 64), $address)));
        $this->assertAsks($this->get(preg_replace('/&?signature=\w+/', '', $address)));

        $this->travel(181)->days();
        $this->assertAsks($this->get($address));
    }

    /** Letters that are out already keep working, and so does the form. */
    public function test_the_number_of_the_order_and_the_telephone_number_still_open_it(): void
    {
        $this->assertOpens(WholeShop::CUSTOMERS_ORDER, $this->get('/track-order/result?' . http_build_query(['order_id' => WholeShop::CUSTOMERS_ORDER, 'phone_number' => self::PHONE])));
    }

    private function addressInTheLetter(): string
    {
        $letter = (new OrderPlaced(WholeShop::CUSTOMERS_ORDER))->render();
        $this->assertSame(1, preg_match('/href="([^"]*track-order\/result[^"]*)"/', $letter, $found));

        return html_entity_decode($found[1]);
    }

    private function assertOpens(int $order, TestResponse $answer): void
    {
        $answer->assertOk()->assertViewHas('orderDetails', static fn (object $shown): bool => (int) $shown->id === $order);
    }

    private function assertAsks(TestResponse $answer): void
    {
        $this->assertStringContainsString('/track-order', (string) $answer->assertRedirect()->headers->get('Location'));
        $this->assertStringNotContainsString('/result', (string) $answer->headers->get('Location'));
    }
}
