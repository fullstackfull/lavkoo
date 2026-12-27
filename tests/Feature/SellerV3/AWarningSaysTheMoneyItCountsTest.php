<?php

namespace Tests\Feature\SellerV3;

use App\Models\SellerInsight;
use App\Services\SellerIntelligence\InsightMoney;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

/** The figure beside a warning of a shop of two markets named no currency, so 757.20 dirhams read as riyals, and riyals and dirhams were shown as one sum. */
class AWarningSaysTheMoneyItCountsTest extends TestCase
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

    /** @return array<string, array{list<string|null>, string|null}> */
    public static function rowsOfAWarning(): array
    {
        return [
            'one market' => [['AE'], 'AED'],
            'several rows of one market' => [['KW', 'KW'], 'KWD'],
            'two markets' => [['SA', 'AE'], null],
        ];
    }

    /** @param list<string|null> $markets */
    #[DataProvider('rowsOfAWarning')]
    public function test_the_currency_is_that_of_the_rows_and_none_where_they_trade_in_several(array $markets, ?string $currency): void
    {
        $rows = array_map(static fn (string $market): object => (object) ['storefront_country' => $market], $markets);

        $this->assertSame($currency, app(InsightMoney::class)->currencyOf(rows: $rows));
    }

    public function test_a_sum_over_several_currencies_is_not_shown_as_an_amount(): void
    {
        $one = new SellerInsight(['impact' => 757.2, 'metadata' => ['impact_currency' => 'AED']]);
        $several = new SellerInsight(['impact' => 900.0, 'metadata' => ['impact_currency' => null]]);
        $writtenBefore = new SellerInsight(['impact' => 50.0, 'metadata' => ['stock' => 0]]);

        $this->assertSame([757.2, 'AED'], [$one->impactInOneCurrency(), $one->impactCurrency()]);
        $this->assertSame([null, null], [$several->impactInOneCurrency(), $several->impactCurrency()]);
        $this->assertSame([50.0, null], [$writtenBefore->impactInOneCurrency(), $writtenBefore->impactCurrency()]);
    }
}
