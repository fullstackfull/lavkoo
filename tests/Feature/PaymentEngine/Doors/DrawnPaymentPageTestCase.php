<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Http\Middleware\EnsureStorefrontMaySell;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A whole shop with Egypt, Syria and the Emirates open, whose payment page is drawn by the theme itself. */
abstract class DrawnPaymentPageTestCase extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheWholeShop();
        foreach (['AED' => 0.98, 'EGP' => 12.9, 'SYP' => 29.3] as $code => $rate) {
            DB::table('currencies')->insert(['name' => $code, 'code' => $code, 'symbol' => $code, 'exchange_rate' => $rate, 'status' => 1]);
        }
        $this->shopSays('language', [
            ['id' => 1, 'name' => 'english', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'Arabic', 'direction' => 'rtl', 'code' => 'sa', 'status' => 1, 'default' => false],
        ]);
        $this->shopSays('currency_model', 'multi_currency');
        $this->shopSays('digital_payment', ['status' => 1]);
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.AE.active' => true,
            'gcc.storefronts.countries.EG' => ['path' => 'eg', 'currency' => 'EGP', 'active' => true, 'name' => 'Egypt', 'timezone' => 'Africa/Cairo'],
            'gcc.storefronts.countries.SY' => ['path' => 'sy', 'currency' => 'SYP', 'active' => true, 'name' => 'Syria', 'timezone' => 'Asia/Damascus'],
        ]);
        clearWebConfigCacheKeys();
        $this->withoutMiddleware([EnsureStorefrontMaySell::class, VerifyCsrfToken::class]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();

        parent::tearDown();
    }

    protected function payingIn(string $market, string $language): string
    {
        DB::table('products')->update(['storefront_country' => $market]);
        $this->signIn();
        $address = DB::table('shipping_addresses')->where(['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 0])->value('id');

        return $this->withSession(['address_id' => $address, 'billing_address_id' => $address, 'local' => $language, 'direction' => $language === 'sa' ? 'rtl' : 'ltr'])
            ->get('/checkout-payment?storefront=' . $market)->assertOk()->getContent();
    }

    /** @return list<string> the ways the foot of the page names */
    protected function footOf(string $page): array
    {
        preg_match('/<ul class="lk-foot__pay".*?<\/ul>/s', $page, $foot);
        preg_match_all('/<li[^>]*>(.*?)<\/li>/s', $foot[0] ?? '', $named);

        return array_map(static fn (string $one): string => trim(strip_tags($one)), $named[1]);
    }

    /** @return list<string> */
    protected function waysOn(string $page): array
    {
        preg_match_all('/name="payment_method" value="([^"]+)"/', $page, $found);

        return $found[1];
    }

    protected function shopSays(string $type, mixed $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => is_string($value) ? $value : json_encode($value)]);
    }
}
