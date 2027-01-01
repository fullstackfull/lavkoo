<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Markets\CustomerEmail;
use App\Services\Markets\CustomerEmailRule;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;

/** Where the market asks for an e-mail address the page and the app's answer ask for it, and nobody whose address is known is asked. */
class TheEmailOfTheCustomerIsAskedForWhereOnePaysTest extends DrawnPaymentPageTestCase
{
    private const FIELD = '/<input type="email"[^>]*name="customer_email"[^>]*required/';

    public static function languages(): array
    {
        return ['Arabic' => ['sa', 'بريدك الإلكتروني'], 'English' => ['en', 'Your email address']];
    }

    #[DataProvider('languages')]
    public function test_a_customer_without_one_writes_it_on_the_page(string $language, string $label): void
    {
        $this->theMarketSays(CustomerEmail::ALWAYS);
        $this->nobodyKnowsTheirEmail();

        $page = $this->payingIn('EG', $language);

        $this->assertMatchesRegularExpression(self::FIELD, $page);
        $this->assertStringContainsString($label, $page);
        $this->assertStringContainsString('data-lk-email="*"', $page);
    }

    public function test_an_address_that_is_known_is_read_and_not_asked_for(): void
    {
        $this->theMarketSays(CustomerEmail::ALWAYS);
        $this->nobodyKnowsTheirEmail();
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['email' => 'mariam@example.com']);

        $page = $this->payingIn('EG', 'sa');

        $this->assertDoesNotMatchRegularExpression(self::FIELD, $page);
        $this->assertStringContainsString('<bdi dir="ltr">mariam@example.com</bdi>', $page);
    }

    public function test_a_market_that_asks_for_none_has_the_page_it_had(): void
    {
        $this->nobodyKnowsTheirEmail();
        $undecided = $this->payingIn('EG', 'sa');
        $this->theMarketSays(CustomerEmail::NOT_REQUIRED);

        foreach ([$undecided, $this->payingIn('EG', 'sa')] as $page) {
            $this->assertStringNotContainsString('data-lk-email=', $page);
        }
    }

    public function test_the_app_reads_the_rule_in_the_answer_and_finds_the_address_of_that_answer_in_the_config(): void
    {
        $this->nobodyKnowsTheirEmail();
        $asked = fn (): mixed => $this->getJson('/api/v1/payment-options?for=wallet&guest_id=1', ['X-Storefront' => 'EG'])->assertOk()->json('customer_email');

        $this->assertNull($asked());
        $this->theMarketSays(CustomerEmail::ALWAYS);
        $this->assertSame(['for_every_way' => true, 'gateways' => [], 'known' => null], $asked());
        $this->theMarketSays(CustomerEmail::WHEN_THE_WAY_TO_PAY_NEEDS_IT);
        $this->assertSame(['for_every_way' => false, 'gateways' => CustomerEmailRule::GATEWAYS_THAT_NEED_IT, 'known' => null], $asked());
    }

    private function theMarketSays(CustomerEmail $rule): void
    {
        $this->shopSays(CustomerEmailRule::SETTING, ['EG' => $rule->value]);
        clearWebConfigCacheKeys();
    }

    private function nobodyKnowsTheirEmail(): void
    {
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['email' => '']);
        DB::table('shipping_addresses')->update(['email' => null]);
    }
}
