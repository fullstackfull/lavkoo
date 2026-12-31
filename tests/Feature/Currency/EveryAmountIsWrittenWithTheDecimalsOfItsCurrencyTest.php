<?php

namespace Tests\Feature\Currency;

use App\Models\ShippingMethod;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

/** An amount is written with the decimals of its own currency, wherever it is written and whatever number the operator typed (F-045, the owner's decision 1 of 2026-12-26). */
final class EveryAmountIsWrittenWithTheDecimalsOfItsCurrencyTest extends TestCase
{
    use BuildsStorefrontMoneyWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontMoneyWorld();
        foreach (['EGP' => 48.5, 'SYP' => 13000, 'JOD' => 0.709, 'JPY' => 150, 'LVK' => 2] as $code => $rate) {
            DB::table('currencies')->insert(['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => $rate, 'status' => 1]);
        }
        Cache::forget('active_currency_list');
    }

    protected function tearDown(): void
    {
        $this->dropStorefrontMoneyWorld();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function currencies(): array
    {
        return [
            'the riyal' => ['SAR', '1,234.50 SAR'],
            'the dirham' => ['AED', '1,234.50 AED'],
            'the Qatari riyal' => ['QAR', '1,234.50 QAR'],
            'the Egyptian pound' => ['EGP', '1,234.50 EGP'],
            'the Syrian pound' => ['SYP', '1,234.50 SYP'],
            'the Kuwaiti dinar' => ['KWD', '1,234.500 KWD'],
            'the Bahraini dinar' => ['BHD', '1,234.500 BHD'],
            'the Omani rial' => ['OMR', '1,234.500 OMR'],
            'one the standard gives three' => ['JOD', '1,234.500 JOD'],
            'one the standard gives none' => ['JPY', '1,235 JPY'],
            'small letters' => ['kwd', '1,234.500 KWD'],
        ];
    }

    #[DataProvider('currencies')]
    public function test_the_definition_of_a_currency_says_how_many_decimals_it_is_written_with(string $code, string $written): void
    {
        foreach ([0, 2, 3, 4] as $typed) {
            $this->theOperatorTyped($typed);

            $this->assertSame($written, amountWithCode(amount: 1234.5, currencyCode: strtoupper($code)), "while the operator's number is {$typed}");
        }
    }

    /** The one currency whose decimals cannot be looked up is written with the number the operator typed. */
    public function test_a_currency_nothing_defines_is_written_with_the_number_the_operator_typed(): void
    {
        foreach ([0 => '1,235', 2 => '1,234.50', 3 => '1,234.500'] as $typed => $written) {
            $this->theOperatorTyped($typed);

            $this->assertSame($written, amountWithoutCode(amount: 1234.5, currencyCode: 'LVK'));
        }
    }

    /** A market added from the panel says how many decimals its currency has, and that is asked before the standard. */
    public function test_what_the_register_says_of_a_currency_comes_first(): void
    {
        config(['gcc.storefronts.currency.decimals' => ['SYP' => 0, 'KWD' => 3]]);

        $this->assertSame('1,235', amountWithoutCode(amount: 1234.5, currencyCode: 'SYP'));
    }

    /** The platform's money on the panels and the website, whatever number was typed: 13.99 is never 14. */
    public function test_the_money_of_the_platform_is_written_by_its_definition_on_both_sides(): void
    {
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.currency.enabled' => false]);
        $this->setTheSetting('currency_model', 'single_currency');

        foreach ([0, 1, 2, 3] as $typed) {
            $this->theOperatorTyped($typed);

            $this->assertSame(['13.99SAR', '13.99SAR', 13.99, '0.01'], [
                setCurrencySymbol(amount: usdToDefaultCurrency(amount: 13.99), currencyCode: getCurrencyCode()),
                webCurrencyConverter(amount: 13.99),
                usdToDefaultCurrencyForEditing(amount: 13.99),
                smallestUnitOfTheDefaultCurrency(),
            ], "while the operator's number is {$typed}");
        }
    }

    /** The same figure of the same product in two markets. */
    public function test_the_money_of_a_market_is_written_by_its_definition(): void
    {
        $written = static fn (): array => [
            webCurrencyConverter(amount: 1.255),
            setCurrencySymbol(amount: usdToDefaultCurrency(amount: 1.255), currencyCode: getCurrencyCode()),
            usdToDefaultCurrencyForEditing(amount: 1.255),
            smallestUnitOfTheDefaultCurrency(),
            amountForAFile(amount: 1234.5),
        ];

        $this->assertSame(['1.255KD', '1.255KD', 1.255, '0.001', '1234.500'], $this->inStorefront('KW', $written));
        $this->assertSame(['1.26AED', '1.25AED', 1.25, '0.01', '1234.50'], $this->inStorefront('AE', $written));
    }

    /** Where the platform converts, a visitor who picked the dinar reads dinars to the fils, and one who picked the riyal reads halalas. */
    public function test_the_currency_a_visitor_picked_is_written_by_its_own_definition(): void
    {
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.currency.enabled' => false]);

        loadCurrency();

        foreach (['KWD' => '3.791', 'SAR' => '46.31', 'BHD' => '4.644', 'USD' => '12.35'] as $code => $figure) {
            session(['currency_code' => $code, 'currency_symbol' => $code, 'currency_exchange_rate' => self::MONEY_CURRENCIES[$code]['rate']]);

            $this->assertSame($figure . $code, webCurrencyConverter(amount: 12.35));
            $this->assertSame((float) $figure, (float) usdToAnotherCurrencyConverter(currencyCode: $code, amount: 12.35), 'a gateway is asked for the figure the visitor read');
        }
    }

    /** Writing an amount never changes it: what goes back into a form is what was stored. */
    public function test_an_amount_of_three_decimals_survives_the_form_it_is_shown_in(): void
    {
        $this->inStorefront('KW', function (): void {
            foreach ([1.255, 0.001, 50.505, 4.35, 1234.567] as $stored) {
                $this->assertSame($stored, currencyConverter(amount: usdToDefaultCurrencyForEditing(amount: $stored)));
            }
        });
    }

    /** The price of a way of sending stands in the form of the shop as its customers read it, so saving the form unchanged changes nothing. */
    public function test_the_price_of_a_way_of_sending_survives_the_form_of_the_shop(): void
    {
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.currency.enabled' => false]);
        $this->setTheSetting('system_default_currency', DB::table('currencies')->where('code', 'SAR')->value('id'));
        $stored = 12.0;

        $method = (new ShippingMethod())->forceFill(['title' => 'By hand', 'duration' => '2 days', 'cost' => $stored])->setRelation('translations', new Collection());
        $form = view('vendor-views.shipping-method._fields', ['method' => $method, 'errors' => new ViewErrorBag()])->render();
        preg_match('/name="cost"[^>]*value="([^"]*)"/', $form, $shown);

        $this->assertSame(45.0, (float) $shown[1]);
        $this->assertEqualsWithDelta($stored, currencyConverter(amount: (float) $shown[1]), 0.0000001);
    }

    /**
     * A page that has not been told its market takes the smallest coin of any money the platform sells in: a box that steps in halalas refuses the fils of a
     * dinar before the server is asked.
     */
    public function test_a_box_of_no_market_takes_the_smallest_coin_of_every_market(): void
    {
        $this->assertSame('0.001', smallestUnitOfTheDefaultCurrency());
        $this->assertSame('0.01', $this->inStorefront('AE', static fn (): string => smallestUnitOfTheDefaultCurrency()));

        config(['gcc.storefronts.currency.enabled' => false]);

        $this->assertSame('0.01', smallestUnitOfTheDefaultCurrency());
    }

    /** What is counted and charged is not what is written: the smallest coin of a currency is asked of the same place as before. */
    public function test_the_smallest_coin_an_amount_is_counted_in_does_not_move(): void
    {
        $currencies = app(StorefrontCurrency::class);

        $this->assertSame([2, 3, 2, 2], array_map($currencies->decimalsOf(...), ['SAR', 'KWD', 'EGP', 'JPY']));
    }

    private function theOperatorTyped(int $decimals): void
    {
        $this->setTheSetting('decimal_point_settings', (string) $decimals);
    }

    private function setTheSetting(string $type, string $value): void
    {
        DB::table('business_settings')->where('type', $type)->update(['value' => $value]);
        clearWebConfigCacheKeys();
    }
}
