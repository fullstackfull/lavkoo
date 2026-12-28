<?php

namespace Tests\Unit\OperationalCosts;

use App\Http\Controllers\Admin\OperationalCosts\CostFormat;
use App\Services\OperationalCosts\Support\Money;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

class CostFormatTest extends TestCase
{
    use BuildsStorefrontMoneyWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontMoneyWorld();
    }

    protected function tearDown(): void
    {
        $this->dropStorefrontMoneyWorld();

        parent::tearDown();
    }

    public function test_an_amount_is_shown_with_its_currency_and_the_decimals_of_it(): void
    {
        $this->assertSame('12.50 SAR', CostFormat::amount('12.5', 'SAR'));
        $this->assertSame('12.50 SAR', CostFormat::amount(Money::of('12.499999')->plus('0.000001'), 'SAR'));
        $this->assertSame('1.255 KWD', CostFormat::amount('1.255', 'KWD'));
        $this->assertSame('1.01', CostFormat::amount('1.005'));
        $this->assertSame('-3.20 USD', CostFormat::amount('-3.2', 'USD'));
        $this->assertSame('19,314,300.30 SAR', CostFormat::amount('19314300.3', 'SAR'), 'A long figure is written in groups.');
        $this->assertSame('-1,250.125 KWD', CostFormat::amount('-1250.125', 'KWD'));
        $this->assertSame('0.00 SAR', CostFormat::amount(Money::zero(), 'SAR'), 'A zero that really is one is shown.');
    }

    public function test_an_amount_that_does_not_exist_is_a_dash_never_a_zero(): void
    {
        $this->assertSame('—', CostFormat::amount(null, 'SAR'));
        $this->assertSame('—', CostFormat::amount('', 'SAR'));
        $this->assertSame('—', CostFormat::percent(null));
        $this->assertSame('—', CostFormat::figure(null));
        $this->assertSame('—', CostFormat::figure(''));
    }

    public function test_a_percentage_and_a_rule_figure_are_shown_without_the_padding_of_storage(): void
    {
        $this->assertSame('45.45%', CostFormat::percent(Money::of('45.4545')));
        $this->assertSame('2.5', CostFormat::figure('2.500000'));
        $this->assertSame('100', CostFormat::figure('100.000000'));
        $this->assertSame('0.35', CostFormat::figure('0.350000'));
        $this->assertSame('0', CostFormat::figure('0.000000'));
        $this->assertSame('0.000001', CostFormat::figure('0.000001'));
    }
}
