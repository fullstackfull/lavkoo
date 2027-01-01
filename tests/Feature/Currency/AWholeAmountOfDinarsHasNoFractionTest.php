<?php

namespace Tests\Feature\Currency;

use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

/** 25,000 Iraqi dinars are read as "25,000" (the owner's word of 2027-01-01). Only the writing follows it: what is counted, kept and charged has its three decimals. */
final class AWholeAmountOfDinarsHasNoFractionTest extends TestCase
{
    use BuildsStorefrontMoneyWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontMoneyWorld();
        DB::table('currencies')->insert(['name' => 'Iraqi Dinar', 'symbol' => 'د.ع', 'code' => 'IQD', 'exchange_rate' => 1310, 'status' => 1]);
        Cache::forget('active_currency_list');
    }

    protected function tearDown(): void
    {
        $this->dropStorefrontMoneyWorld();

        parent::tearDown();
    }

    public function test_a_whole_amount_is_written_whole_and_a_fraction_is_never_hidden(): void
    {
        $this->assertSame('25,000 IQD', amountWithCode(amount: 25000, currencyCode: 'IQD'));
        $this->assertSame('0 IQD', amountWithCode(amount: 0, currencyCode: 'IQD'));
        $this->assertSame('-5,000 IQD', amountWithCode(amount: '-5000.000', currencyCode: 'IQD'));
        $this->assertSame('24,999.500 IQD', amountWithCode(amount: 24999.5, currencyCode: 'IQD'));
        $this->assertSame('25,000 IQD', amountWithCode(amount: 24999.99999, currencyCode: 'IQD'), 'the crumb of a sum of floats is no fraction');
    }

    public function test_an_order_of_iraq_is_written_whole_with_its_sign(): void
    {
        $order = ['currency_code' => 'IQD', 'currency_rate' => 1];

        $this->assertStringContainsString('30,000', orderMoney(order: $order, amount: 30000));
        $this->assertStringNotContainsString('.000', orderMoney(order: $order, amount: 30000));
        $this->assertStringContainsString('30,000.250', orderMoney(order: $order, amount: 30000.25));
        $this->assertStringNotContainsString('.000', orderMoneyAbbreviated(order: $order, amount: 750));
    }

    public function test_what_is_counted_keeps_three_decimals_and_the_gate_of_the_market_is_not_moved(): void
    {
        $currencies = app(StorefrontCurrency::class);

        $this->assertSame(3, $currencies->decimalsOf('KWD'));
        $this->assertSame(3, $currencies->decimalsWrittenIn('IQD'));
        $this->assertTrue($currencies->showsEnoughDecimalsFor('IQD'));
    }

    public function test_every_other_currency_keeps_its_decimals(): void
    {
        $this->assertSame('25.000 KWD', amountWithCode(amount: 25, currencyCode: 'KWD'));
        $this->assertSame('25.00 SAR', amountWithCode(amount: 25, currencyCode: 'SAR'));
    }

    public function test_a_shop_that_types_its_number_keeps_it(): void
    {
        config(['home.writes_decimals_as_typed' => true, 'gcc.storefronts.currency.enabled' => false]);
        DB::table('business_settings')->updateOrInsert(['type' => 'decimal_point_settings'], ['value' => '2']);
        Cache::flush();

        $this->assertSame('25,000.00 IQD', amountWithCode(amount: 25000, currencyCode: 'IQD'));
    }

    public function test_the_list_is_the_shops_to_change(): void
    {
        config(['gcc.storefronts.currency.written_whole' => []]);

        $this->assertSame('25,000.000 IQD', amountWithCode(amount: 25000, currencyCode: 'IQD'));
    }
}
