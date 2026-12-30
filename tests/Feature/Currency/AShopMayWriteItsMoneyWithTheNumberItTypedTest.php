<?php

namespace Tests\Feature\Currency;

use App\Services\Storefront\StorefrontCurrency;
use App\Utils\BackEndHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

/**
 * A shop that shows whole dinars today goes on showing them. The standard gives the Iraqi dinar three decimals and the Syrian pound two, and a shop whose
 * `config/home.php` says so writes both with the number typed in its panel. What an amount IS does not follow it: a field that is saved again holds its decimals.
 */
final class AShopMayWriteItsMoneyWithTheNumberItTypedTest extends TestCase
{
    use BuildsStorefrontMoneyWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontMoneyWorld();
        foreach (['IQD' => 1310, 'SYP' => 13000] as $code => $rate) {
            DB::table('currencies')->insert(['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => $rate, 'status' => 1]);
        }
        Cache::forget('active_currency_list');
        config(['home.writes_decimals_as_typed' => true, 'gcc.storefronts.currency.enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->dropStorefrontMoneyWorld();

        parent::tearDown();
    }

    /** @return array<string, array{int, string, string}> */
    public static function numbersAnOperatorTypes(): array
    {
        return [
            'none, as a shop of dinars or pounds does' => [0, '1,235 IQD', '1,235 SYP'],
            'two' => [2, '1,234.50 IQD', '1,234.50 SYP'],
            'three' => [3, '1,234.500 IQD', '1,234.500 SYP'],
        ];
    }

    #[DataProvider('numbersAnOperatorTypes')]
    public function test_an_amount_is_written_with_the_number_typed_in_the_panel(int $typed, string $dinars, string $pounds): void
    {
        $this->theShopSellsInDinarsAndWrites($typed);

        $this->assertSame($dinars, amountWithCode(amount: 1234.5, currencyCode: 'IQD'));
        $this->assertSame($pounds, amountWithCode(amount: 1234.5, currencyCode: 'SYP'));
        $this->assertSame($typed, moneyDecimals());
        $this->assertSame($typed, defaultCurrencyDecimalPoints());
        $this->assertSame($typed, app(StorefrontCurrency::class)->apiDecimals()['currency_decimals']['IQD'], 'the customer app writes what the website writes');
    }

    public function test_a_field_that_is_saved_again_keeps_the_decimals_the_list_does_not_show(): void
    {
        $this->theShopSellsInDinarsAndWrites(0);

        $this->assertSame(2.75, usdToDefaultCurrencyForEditing(amount: 2.75));
        $this->assertSame(2.75, BackEndHelper::usd_to_currency(2.75));
        $this->assertGreaterThanOrEqual(2, app(StorefrontCurrency::class)->finestDecimals());
        $this->assertLessThanOrEqual(0.01, (float) smallestUnitOfTheDefaultCurrency(), 'a browser would refuse 2.75 in a field that goes up by whole units');
    }

    public function test_a_shop_that_does_not_ask_for_it_writes_each_currency_with_its_own_decimals(): void
    {
        config(['home.writes_decimals_as_typed' => false]);
        $this->theShopSellsInDinarsAndWrites(0);

        $this->assertSame('1,234.500 IQD', amountWithCode(amount: 1234.5, currencyCode: 'IQD'));
        $this->assertSame('1,234.50 SYP', amountWithCode(amount: 1234.5, currencyCode: 'SYP'));
    }

    public function test_a_country_that_trades_in_its_own_currency_is_written_with_the_decimals_of_that_currency(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true]);
        $this->theShopSellsInDinarsAndWrites(0);

        $this->assertSame('1,235 IQD', amountWithCode(amount: 1234.5, currencyCode: 'IQD'), 'the money of the shop itself');
        $this->assertSame('1,234.500 KWD', amountWithCode(amount: 1234.5, currencyCode: 'KWD'), 'the money of a country beside it');
    }

    private function theShopSellsInDinarsAndWrites(int $typed): void
    {
        foreach (['decimal_point_settings' => $typed, 'system_default_currency' => DB::table('currencies')->where('code', 'IQD')->value('id'), 'currency_model' => 'single_currency'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => (string) $value]);
        }
        Cache::flush();
        $this->app->forgetInstance(StorefrontCurrency::class);
        clearWebConfigCacheKeys();
    }
}
