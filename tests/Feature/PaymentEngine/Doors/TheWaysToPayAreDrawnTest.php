<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Http\Middleware\EnsureStorefrontMaySell;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The pages themselves, drawn by the theme in a whole shop: what a customer reads, in Arabic and in English. */
class TheWaysToPayAreDrawnTest extends TestCase
{
    use OpensTheWholeShop;

    private const GATEWAY = 'zigzag_pay';

    private MadeUpEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheWholeShop();
        foreach (['AED' => 0.98, 'EGP' => 12.9, 'SYP' => 29.3] as $code => $rate) {
            DB::table('currencies')->insert(['name' => $code, 'code' => $code, 'symbol' => $code, 'exchange_rate' => $rate, 'status' => 1]);
        }
        $this->setting('language', [
            ['id' => 1, 'name' => 'english', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'Arabic', 'direction' => 'rtl', 'code' => 'sa', 'status' => 1, 'default' => false],
        ]);
        $this->setting('currency_model', 'multi_currency');
        $this->setting('digital_payment', ['status' => 1]);
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.AE.active' => true,
            'gcc.storefronts.countries.EG' => ['path' => 'eg', 'currency' => 'EGP', 'active' => true, 'name' => 'Egypt', 'timezone' => 'Africa/Cairo'],
            'gcc.storefronts.countries.SY' => ['path' => 'sy', 'currency' => 'SYP', 'active' => true, 'name' => 'Syria', 'timezone' => 'Asia/Damascus'],
        ]);
        clearWebConfigCacheKeys();
        $this->withoutMiddleware([EnsureStorefrontMaySell::class, VerifyCsrfToken::class]);

        $this->engine = (new MadeUpEngine())
            ->knows('cash', 'Cash', PaymentMethodKind::CASH_ON_DELIVERY)
            ->knows('stripe', 'Stripe', PaymentMethodKind::CARD)
            ->knows(self::GATEWAY, 'Zigzag', PaymentMethodKind::HOSTED_PAGE);
        foreach ([RoutesPayments::class, PaymentConnectors::class, PaymentAttempts::class] as $contract) {
            $this->app->instance($contract, $this->engine);
        }
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();

        parent::tearDown();
    }

    public static function shops(): array
    {
        return [
            'Egypt, in Arabic' => ['EG', 'sa', 'dir="rtl"'],
            'Syria, in Arabic' => ['SY', 'sa', 'dir="rtl"'],
            'the Emirates, in English' => ['AE', 'en', 'dir="ltr"'],
        ];
    }

    #[DataProvider('shops')]
    public function test_the_ways_stand_on_the_page_in_their_order_with_the_marked_one_open(string $market, string $language, string $direction): void
    {
        $this->engine->offers($market, self::GATEWAY)->offers($market, 'stripe', isDefault: true);

        $page = $this->payingIn($market, $language);

        $this->assertStringContainsString($direction, $page);
        $this->assertSame([self::GATEWAY, 'stripe'], $this->waysOn($page));
        $this->assertCount(2, $this->footOf($page));
        $this->assertStringNotContainsString(MadeUpEngine::THE_OWNERS_ACCOUNT, $page);
        $this->assertStringNotContainsString('a rule nobody outside may read', $page);
    }

    public function test_an_empty_answer_is_said_in_words(): void
    {
        $this->engine->offers('EG', 'stripe')->stopsOffering('EG');

        $page = $this->payingIn('EG', 'sa');

        $this->assertSame([], $this->waysOn($page));
        $this->assertSame([], $this->footOf($page));
        $this->assertStringContainsString(e(translate('payment_methods_are_not_available_at_this_time.')), $page);
    }

    public function test_an_undecided_payment_is_drawn_as_waiting(): void
    {
        $this->engine->offers('EG', 'stripe')->offers('SY', 'stripe');
        $payment = PaymentRequest::query()->create([
            'payer_id' => WholeShop::CUSTOMER_ID, 'payment_amount' => 250, 'currency_code' => 'EGP', 'payment_method' => 'stripe', 'is_paid' => 0,
            'attribute' => 'order', 'additional_data' => json_encode(['is_guest' => 0]),
        ]);
        $this->engine->holds($payment->id, PaymentState::SENT);
        $beside = $this->payingIn('SY', 'sa');
        $waiting = $this->get(route('payment-waiting', ['payment' => $payment->id, 'storefront' => 'EG']))->assertOk()->getContent();

        $this->assertStringContainsString('data-lk-pay-waits', $waiting);
        foreach ([$beside, $waiting] as $page) {
            $this->assertMatchesRegularExpression('/EGP\s*250\.00/u', html_entity_decode($page), 'in the money it was started in, whatever shop the customer is in now');
        }
        $this->assertSame(['stripe'], $this->waysOn($beside), 'the basket of the other shop may still be paid');
    }

    private function payingIn(string $market, string $language): string
    {
        DB::table('products')->update(['storefront_country' => $market]);
        $this->signIn();
        $address = DB::table('shipping_addresses')->where(['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 0])->value('id');

        return $this->withSession(['address_id' => $address, 'billing_address_id' => $address, 'local' => $language, 'direction' => $language === 'sa' ? 'rtl' : 'ltr'])
            ->get('/checkout-payment?storefront=' . $market)->assertOk()->getContent();
    }

    /** @return list<string> the ways the foot of the page names */
    private function footOf(string $page): array
    {
        preg_match('/<ul class="lk-foot__pay".*?<\/ul>/s', $page, $foot);
        preg_match_all('/<li[^>]*>(.*?)<\/li>/s', $foot[0] ?? '', $named);

        return array_map(static fn (string $one): string => trim(strip_tags($one)), $named[1]);
    }

    /** @return list<string> */
    private function waysOn(string $page): array
    {
        preg_match_all('/name="payment_method" value="([^"]+)"/', $page, $found);

        return $found[1];
    }

    private function setting(string $type, mixed $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => is_string($value) ? $value : json_encode($value)]);
    }
}
