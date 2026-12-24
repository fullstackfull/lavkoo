<?php

namespace Tests\Unit\Marketplace;

use App\Services\Marketplace\SellerMoney;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * To how many decimals a seller's money is shown and kept, and that one class decides it (d:146).
 *
 * Shown, an amount has the decimals of its currency and never fewer than two. Kept, a riyal has the four the books have always had, and a dinar is in whole
 * coins, because half a fils in a ledger is what no two screens then round alike.
 */
class ASellersMoneyIsRoundedByItsCurrencyTest extends TestCase
{
    /** A line of a seller service that rounds something to two decimals by itself. */
    private const ROUNDS_TO_TWO = '/\b(?:round|number_format)\(.*,\s*2\s*[,)]/';

    /** The lines that may, by service: what they round is no money of a seller's account, or is read back by a model that cuts it to two decimals. */
    private const ROUNDS_SOMETHING_ELSE = [
        'FeeSimulatorService' => 1,     // the rate a commission comes to, which is a percentage
        'PurchaseOrderService' => 4,    // what a seller pays a supplier: its models read two decimals and it names no currency
        'SellerScorecardService' => 1,  // an average of stars
        'ShippingRateService' => 1,     // the price of a shipping zone: its model reads two decimals and it names no currency
        'SlaService' => 1,              // hours
    ];

    /** @return iterable<string, array{?string, float, float, float}> the currency, 12.34565 as it is shown and as it is kept, and how far apart two sums may be */
    public static function currencies(): iterable
    {
        yield 'riyals' => ['SAR', 12.35, 12.3457, 0.01];
        yield 'dirhams' => ['AED', 12.35, 12.3457, 0.01];
        yield 'riyals of Qatar' => ['QAR', 12.35, 12.3457, 0.01];
        yield 'dinars of Kuwait' => ['KWD', 12.346, 12.346, 0.0005];
        yield 'dinars of Bahrain' => ['BHD', 12.346, 12.346, 0.0005];
        yield 'riyals of Oman' => ['OMR', 12.346, 12.346, 0.0005];
        yield 'a code written by hand' => [' kwd ', 12.346, 12.346, 0.0005];
        yield 'a currency of no coins, as this platform has always printed one' => ['JPY', 12.35, 12.3457, 0.01];
        yield 'a row that names no currency' => [null, 12.35, 12.3457, 0.01];
    }

    #[DataProvider('currencies')]
    public function test_an_amount_has_the_decimals_of_its_currency(?string $currency, float $shown, float $kept, float $slack): void
    {
        config(['gcc.storefronts.currency.decimals.JPY' => 0]);
        $money = app(SellerMoney::class);

        $this->assertSame(
            [$shown, $kept, $slack],
            [$money->shown(amount: 12.34565, currency: $currency), $money->kept(amount: 12.34565, currency: $currency), $money->slackOf(currency: $currency)],
        );
    }

    /** A half goes up, as it does wherever this platform rounds money, and showing what the books keep changes nothing in dinars. */
    public function test_showing_a_kept_amount_changes_no_dinar(): void
    {
        $money = app(SellerMoney::class);

        foreach (range(5, 20005, 10) as $halfFils) {
            $kept = $money->kept(amount: $halfFils / 10000, currency: 'KWD');

            $this->assertSame([(float) (($halfFils + 5) / 10000), $kept], [$kept, $money->shown(amount: $kept, currency: 'KWD')]);
        }
    }

    public function test_no_other_service_of_the_sellers_cuts_money_to_two_decimals(): void
    {
        $found = [];
        foreach (glob(app_path('Services/Marketplace/{*,*/*}.php'), GLOB_BRACE) as $file) {
            $found[basename($file, '.php')] = count(preg_grep(self::ROUNDS_TO_TWO, file($file)));
        }

        $this->assertSame(self::ROUNDS_SOMETHING_ELSE, array_filter($found), 'ask SellerMoney how an amount is rounded, or say here what it is that is not one');
    }
}
