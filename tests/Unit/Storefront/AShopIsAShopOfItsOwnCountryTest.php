<?php

namespace Tests\Unit\Storefront;

use App\Services\Address\AddressCountry;
use App\Services\Approvals\SecondApprover;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Fulfillment\Support\SaudiPhone;
use App\Services\Marketing\MarketingConsent;
use App\Services\Platform\Policy;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\TestCase;

/**
 * The country of a shop is written once, in config/home.php. A shop of Iraq or of Syria used to be read as a Saudi one wherever nothing named a country: a number
 * typed without a code was refused, a courier was asked in riyals, and a row that named no market belonged to a country the shop never sold in.
 *
 * The configuration files are read again under the country of the shop, as a server of that shop reads them.
 */
class AShopIsAShopOfItsOwnCountryTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;

    /** @return array<string, array{string, string, string, string, string}> country, currency, a mobile as it is typed at home, the same with its code, a zone */
    public static function shops(): array
    {
        return [
            'Iraq' => ['IQ', 'IQD', '07701234567', '+964 770 123 4567', 'Asia/Baghdad'],
            'Syria' => ['SY', 'SYP', '0933123456', '+963933123456', 'Asia/Damascus'],
            'Kuwait' => ['KW', 'KWD', '50012345', '+965 5001 2345', 'Asia/Kuwait'],
            'Italy' => ['IT', 'EUR', '3331234567', '+39 333 123 4567', 'Europe/Rome'],
            'France' => ['FR', 'EUR', '0612345678', '+33 6 12 34 56 78', 'Europe/Paris'],
            'Saudi Arabia' => ['SA', 'SAR', '0501234567', '+966501234567', 'Asia/Riyadh'],
        ];
    }

    #[DataProvider('shops')]
    public function test_everything_that_names_no_country_is_of_the_shops_own(string $country, string $currency, string $typed, string $international, string $zone): void
    {
        $this->becomeAShopOf($country);

        $this->assertSame($country, HomeCountry::code());
        $this->assertSame($country, StorefrontResolver::fromConfig()->defaultCountry());
        $this->assertSame($currency, StorefrontResolver::fromConfig()->currencyOf($country));
        $this->assertSame($zone, config("gcc.storefronts.countries.{$country}.timezone"));
        $this->assertSame($currency, CurrencyCode::provider());
        $this->assertSame($currency, config('myfatoorah.currency'));
        $this->assertTrue(MarketingConsent::isMarket($country));
        $this->assertNotNull(MarketPhone::nationalNumberFor(country: null, raw: $typed), 'a number typed as people of the country type it is a number');
    }

    #[DataProvider('shops')]
    public function test_only_the_shops_own_country_is_open(string $country): void
    {
        $this->becomeAShopOf($country);

        $open = array_keys(array_filter(config('gcc.storefronts.countries'), static fn (array $entry): bool => $entry['active']));

        $this->assertSame([$country], $open);
    }

    #[DataProvider('shops')]
    public function test_a_number_proven_with_its_code_is_the_number_that_was_typed_without_it(string $country, string $currency, string $typed, string $international): void
    {
        $this->becomeAShopOf($country);

        $this->assertTrue(SaudiPhone::isSameNumber(first: $international, second: $typed));
        $this->assertTrue(SaudiPhone::isSameNumber(first: $typed, second: $international));
        $this->assertFalse(SaudiPhone::isSameNumber(first: $international, second: substr($typed, 0, -1) . '9'));
        $this->assertFalse(SaudiPhone::isSameNumber(first: '+49' . ltrim($typed, '0'), second: $typed), 'the same digits after another country\'s code are another telephone');
    }

    public function test_a_saudi_number_without_its_code_is_not_read_as_saudi_in_another_country(): void
    {
        $this->becomeAShopOf('IQ');

        $this->assertFalse(SaudiPhone::isSameNumber(first: '+966501234567', second: '0501234567'));
        $this->assertTrue(SaudiPhone::isSameNumber(first: '+966501234567', second: '00966501234567'));
    }

    public function test_an_address_knows_the_shops_own_country_however_it_is_spelled(): void
    {
        $this->becomeAShopOf('IQ');
        foreach (['IQ', 'Iraq', 'العراق', 'جمهورية العراق'] as $spelling) {
            $this->assertSame('IQ', AddressCountry::isoCode($spelling), $spelling);
        }

        $this->becomeAShopOf('SY');
        foreach (['SY', 'Syria', 'سوريا', 'سورية', 'Syrian Arab Republic'] as $spelling) {
            $this->assertSame('SY', AddressCountry::isoCode($spelling), $spelling);
        }

        $this->becomeAShopOf('IT');
        foreach (['IT', 'Italy', 'Italia', 'إيطاليا'] as $spelling) {
            $this->assertSame('IT', AddressCountry::isoCode($spelling), $spelling);
        }
    }

    #[DataProvider('shops')]
    public function test_the_sample_beside_an_empty_field_is_a_number_of_the_shops_own_country(string $country, string $currency, string $typed, string $international): void
    {
        $this->becomeAShopOf($country);
        $national = ltrim($typed, '0');

        $this->assertSame(HomeCountry::numberLike(), $national[0] . str_repeat('x', strlen($national) - 1));
        $this->assertStringStartsWith('+' . HomeCountry::diallingCode(), $international);
    }

    /** @return array<string, array{string, string}> */
    public static function theMoneyOfEachShop(): array
    {
        return ['Iraq' => ['IQ', 'IQD'], 'Syria' => ['SY', 'SYP'], 'Kuwait' => ['KW', 'KWD'], 'Italy' => ['IT', 'EUR'], 'France' => ['FR', 'EUR']];
    }

    /** The rules of the office ask for an amount in the shop's own money, and not in that of six countries it does not sell in. */
    #[DataProvider('theMoneyOfEachShop')]
    public function test_the_operating_rules_speak_of_the_shops_own_money(string $country, string $currency): void
    {
        $this->becomeAShopOf($country);

        $asked = array_filter(array_column(app(Policy::class)->shownIn('second_approver'), 'currency'));

        $this->assertSame([$currency], array_values($asked));
        $this->assertSame(0.0, app(SecondApprover::class)->refundAmount($currency));
        $this->assertArrayHasKey('second_approver_refund_amount_' . strtolower($currency), app(Policy::class)->rules('second_approver'));
        $this->assertArrayNotHasKey('second_approver_refund_amount_sar', app(Policy::class)->rules('second_approver'));
    }

    public function test_a_country_nobody_described_is_refused_when_the_configuration_is_read(): void
    {
        $this->nameTheCountry('ZZ');

        $this->expectExceptionMessage('config/home.php does not describe');

        require config_path('home.php');
    }
}
