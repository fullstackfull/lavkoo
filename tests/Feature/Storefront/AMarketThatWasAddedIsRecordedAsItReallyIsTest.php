<?php

namespace Tests\Feature\Storefront;

use App\Contracts\Repositories\MarketRepositoryInterface;
use App\Enums\GlobalConstant;
use App\Models\Market;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Identity\CustomerPhone;
use App\Services\Markets\MarketHistory;
use App\Services\Markets\MarketIsNotInForce;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Markets\WorldCurrency;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Payments\PaymentReturnsToItsStorefront;
use App\Services\Storefront\PaymentStorefront;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontMarketingStop;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\TestCase;

/** What is true of a country outside the platform -- its coin, its telephone numbers, its code -- is what is recorded of it, and what is not known is refused and not guessed. */
class AMarketThatWasAddedIsRecordedAsItReallyIsTest extends TestCase
{
    use BuildsTheRegisterOfMarkets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true]);
    }

    /** @return array<string, array{string, ?int}> */
    public static function currencies(): array
    {
        return [
            'the pound of Egypt' => ['EGP', 2],
            'the dinar of Jordan' => ['JOD', 3],
            'the dinar of Iraq, which ICU writes with none' => ['IQD', 3],
            'the pound of Syria, which ICU writes with none' => ['SYP', 2],
            'the yen' => ['JPY', 0],
            'the guilder of Curaçao, which an older ICU does not know' => ['XCG', 2],
            'three letters that are no currency' => ['ZZZ', null],
        ];
    }

    #[DataProvider('currencies')]
    public function test_the_decimals_of_a_currency_are_its_own(string $code, ?int $decimals): void
    {
        $this->assertSame($decimals, WorldCurrency::decimalsOf($code));
    }

    public function test_the_currencies_the_platform_trades_in_have_the_decimals_the_configuration_names(): void
    {
        $named = (array) config('gcc.storefronts.currency.decimals');

        foreach (array_unique(array_column((array) config('gcc.storefronts.countries'), 'currency')) as $currency) {
            $this->assertSame((int) ($named[$currency] ?? 2), WorldCurrency::decimalsOf($currency), $currency);
        }
    }

    /** A dinar kept with two decimals would be sent to a gateway in hundredths, and the gateway would take a tenth of the price. */
    public function test_a_market_is_not_kept_with_another_count_of_decimals_than_its_currency_has(): void
    {
        $this->assertRefused('JOD has 3 decimals', fn () => $this->addMarket([...$this->jordan(), 'decimals' => 2]));
        $this->assertRefused('EGP has 2 decimals', fn () => $this->addMarket([...$this->egypt(), 'decimals' => 3]));
        $this->assertRefused('JPY has 0 decimals', fn () => $this->addMarket([...$this->egypt(), 'code' => 'JP', 'country' => 'JP', 'path' => 'jp', 'currency' => 'JPY']));
        $this->assertRefused('ZZZ is not the code of a currency', fn () => $this->addMarket([...$this->egypt(), 'currency' => 'ZZZ']));

        $this->assertSame(0, Market::query()->count());
    }

    public function test_a_row_typed_into_the_database_with_other_decimals_is_not_laid(): void
    {
        $this->addMarket($this->jordan());
        DB::table('markets')->where('code', 'JO')->update(['decimals' => 2]);

        app(MarketRegister::class)->applyToConfig();

        $this->assertArrayNotHasKey('JO', config('gcc.storefronts.countries'));
    }

    public function test_the_words_and_the_languages_of_other_settings_are_no_history_of_a_market(): void
    {
        DB::table('business_settings')->insert([
            ['type' => 'about_us', 'value' => '{"status":1}'],
            ['type' => 'google_tag_manager_id', 'value' => ''],
            ['type' => 'pnc_language', 'value' => '["en","in"]'],
        ]);

        foreach (['US' => ['USD', '1'], 'ID' => ['IDR', '62'], 'IN' => ['INR', '91']] as $code => [$currency, $dialling]) {
            $this->addMarket($this->marketOf(code: $code, currency: $currency, dialling: $dialling));
            $this->assertSame([], app(MarketHistory::class)->of($code));
            app(MarketRegisterWriter::class)->delete(code: $code, by: self::REGISTRAR, reason: 'Added by mistake');
        }

        $this->assertSame(0, Market::query()->count());
    }

    public function test_a_setting_that_is_about_the_market_is_its_history_still(): void
    {
        $this->addMarket($this->marketOf(code: 'US', currency: 'USD', dialling: '1'));
        DB::table('business_settings')->insert([['type' => 'storefront_money_us', 'value' => '{}'], ['type' => 'where_something_is_offered', 'value' => '["SA","US"]']]);

        $this->assertSame(['business_settings' => 2], app(MarketHistory::class)->of('US'));
    }

    public function test_a_number_that_begins_like_its_dialling_code_is_a_number(): void
    {
        $this->addMarket($this->marketOf(code: 'IN', currency: 'INR', dialling: '91'));

        foreach (['9123456789', '09123456789', '+91 91234 56789', '00919123456789', '919123456789'] as $written) {
            $this->assertSame('9123456789', MarketPhone::nationalNumberFor('IN', $written), $written);
            $this->assertSame('+919123456789', CustomerPhone::canonical($written, servedMarket: 'IN'), $written);
        }
        $this->assertNull(MarketPhone::nationalNumberFor('IN', '+9123456789'), 'a number that says it carries a code is not whole without it');
    }

    /** The mobile numbers of Egypt begin with the code of America, and are ten digits long as the American ones are. */
    public function test_a_number_typed_in_one_market_is_not_taken_for_one_of_another(): void
    {
        $this->addMarket($this->egypt());
        $this->addMarket($this->marketOf(code: 'US', currency: 'USD', dialling: '1'));

        $this->assertSame('+201012345678', CustomerPhone::canonical('1012345678', servedMarket: 'EG'));
        $this->assertSame('+201012345678', CustomerPhone::canonical('01012345678', servedMarket: 'EG'));
        $this->assertSame('+12025550123', CustomerPhone::canonical('+1 202 555 0123', servedMarket: 'EG'));
    }

    public function test_the_numbers_of_the_six_are_read_as_they_were(): void
    {
        $this->addMarket($this->egypt());

        $this->assertNull(MarketPhone::nationalNumberFor('KW', '96512345'));
        $this->assertSame('0551234567', MarketPhone::nationalNumberFor('SA', '966551234567'));
        $this->assertSame('SA', CustomerPhone::marketOf('00966551234567', servedMarket: 'KW'));
    }

    public function test_two_countries_that_were_given_one_dialling_code_may_both_be_markets(): void
    {
        $this->addMarket($this->marketOf(code: 'US', currency: 'USD', dialling: '1'));
        $this->addMarket($this->marketOf(code: 'CA', currency: 'CAD', dialling: '1'));

        foreach (['US', 'CA'] as $served) {
            $this->assertSame('+14165550123', CustomerPhone::canonical('4165550123', servedMarket: $served));
            $this->assertSame('+14165550123', CustomerPhone::canonical('+1 416 555 0123', servedMarket: $served));
        }
    }

    public function test_a_dialling_code_is_shared_by_nobody_else_and_only_where_the_numbers_are_as_long(): void
    {
        $this->addMarket($this->marketOf(code: 'US', currency: 'USD', dialling: '1'));

        $this->assertRefused('the code of US', fn () => $this->addMarket($this->marketOf(code: 'MX', currency: 'MXN', dialling: '1')));
        $this->assertRefused('the code of US', fn () => $this->addMarket($this->marketOf(code: 'CA', currency: 'CAD', dialling: '1', length: 9)));
    }

    public function test_a_country_the_list_of_the_platform_had_forgotten_can_be_a_market(): void
    {
        foreach (['RS', 'ME', 'SS', 'CW', 'SX', 'BQ', 'BL', 'MF'] as $code) {
            $this->assertArrayHasKey($code, array_column(GlobalConstant::COUNTRIES, 'name', 'code'));
        }
        $this->addMarket($this->marketOf(code: 'RS', currency: 'RSD', dialling: '381'));

        $this->assertSame('RSD', StorefrontResolver::fromConfig()->currencyOf('RS'));
    }

    public function test_the_money_of_a_market_is_refused_and_not_counted_in_riyals_while_the_register_is_off(): void
    {
        $this->addMarket($this->egypt());
        $this->addMarket($this->jordan());
        $payment = ['additional_data' => json_encode([PaymentStorefront::KEY => 'EG'])];

        config([MarketRegister::SWITCH => false]);
        app(MarketRegister::class)->applyToConfig();

        $this->assertNotInForce(fn () => StorefrontResolver::fromConfig()->contextOfRecordedCountry('EG'));
        $this->assertNotInForce(fn () => PaymentStorefront::ofThePayment(payment: $payment, callback: fn () => $this->fail('the payment was finished in riyals')));
        $this->assertNotInForce(fn () => app(StorefrontCurrency::class)->withinOrder(order: ['storefront_country' => 'EG'], callback: fn () => $this->fail('the order was counted in riyals')));
        $this->assertSame(3, app(StorefrontCurrency::class)->decimalsOf('JOD'), 'a dinar that was sold is still a thousand parts');

        $this->assertSame('EG', app(PaymentReturnsToItsStorefront::class)->countryOf($payment), 'which shop it was is known, whatever the register says');
        $this->assertTrue(app(StorefrontMarketingStop::class)->skips(channel: NotificationTypeRegistry::EMAIL, type: NotificationTypeRegistry::ABANDONED_CART_REMINDER, country: 'EG'));
    }

    public function test_the_money_of_a_market_is_refused_when_the_register_cannot_be_read(): void
    {
        $this->addMarket($this->egypt());
        $this->mock(MarketRepositoryInterface::class, static function (MockInterface $register): void {
            $register->shouldReceive('tableExists')->andReturnTrue();
            $register->shouldReceive('all', 'ofCode', 'anyTradesIn')->andThrow(new QueryException('testing', 'select * from markets', [], new RuntimeException('The register does not answer')));
        });
        $this->app->forgetInstance(MarketRegister::class);

        foreach ([true, false] as $isOn) {
            config([MarketRegister::SWITCH => $isOn]);
            app(MarketRegister::class)->applyToConfig();

            $this->assertArrayNotHasKey('EG', config('gcc.storefronts.countries'));
            $this->assertNotInForce(fn () => StorefrontResolver::fromConfig()->contextOfRecordedCountry('EG'));
            $this->assertSame(3, app(StorefrontCurrency::class)->decimalsOf('JOD'));
        }
    }

    /** An entry of the configuration that was deleted is what it was: nothing of the register was ever there. */
    public function test_a_storefront_the_register_never_held_is_answered_as_before_while_it_is_off(): void
    {
        config([MarketRegister::SWITCH => false]);
        $this->assertSame('SAR', StorefrontResolver::fromConfig()->contextOfRecordedCountry('LB')->currency);
        $this->assertSame(2, app(StorefrontCurrency::class)->decimalsOf('TND'));

        Schema::drop('markets');
        $this->assertSame('SAR', StorefrontResolver::fromConfig()->contextOfRecordedCountry('LB')->currency);
        $this->assertSame(2, app(StorefrontCurrency::class)->decimalsOf('TND'));
    }

    /** @return array<string, mixed> */
    private function marketOf(string $code, string $currency, string $dialling, int $length = 10): array
    {
        return [
            ...$this->egypt(), 'code' => $code, 'country' => $code, 'path' => strtolower($code), 'currency' => $currency, 'name' => "Market {$code}", 'names' => null,
            'phone' => ['country_code' => $dialling, 'national_length' => $length, 'trunk_zero' => false, 'pattern' => null], 'postal_code_pattern' => null,
        ];
    }

    private function assertRefused(string $because, callable $act): void
    {
        try {
            $act();
        } catch (InvalidArgumentException $refusal) {
            $this->assertStringContainsString($because, $refusal->getMessage());

            return;
        }

        $this->fail("Nothing was refused with \"{$because}\".");
    }

    private function assertNotInForce(callable $act): void
    {
        try {
            $act();
        } catch (MarketIsNotInForce $refusal) {
            $this->assertStringContainsString('EG', $refusal->getMessage());

            return;
        }

        $this->fail('The market was answered for although nothing says what its money is.');
    }
}
