<?php

namespace Tests\Feature\Settings;

use App\Services\Coupon\CouponDiscount;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Loyalty\PointsRecordedOnTheLines;
use App\Services\Money\MoneyRules;
use App\Services\Platform\Policy;
use App\Services\Pos\HowATillCountsASale;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Utils\Helpers;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** How an amount is counted was a line of the server's environment. The owner decides it in the panel, and until then the installation or the shop's own default does. */
class TheMoneyRulesAreTheOwnersTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operatingRule(key: 'language', value: []);
    }

    /** @return array<string, array{string, callable(): bool}> each rule, and what the code that counts by it answers */
    public static function rules(): array
    {
        return [
            'the wallet' => [MoneyRules::WHOLE_AMOUNTS_REACH_THE_WALLET, static fn (): bool => HowAStoredFigureReachesTheWallet::reading() === HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED],
            'the till' => [MoneyRules::TILLS_ROUND_AS_THE_CHECKOUT, static fn (): bool => HowATillCountsASale::reading() === HowATillCountsASale::AS_THE_CHECKOUT_DOES],
            'the coupon' => [MoneyRules::COUPONS_ARE_JUDGED_BY_THEIR_DISCOUNT, static fn (): bool => CouponDiscount::isJudgedByItsShare()],
            'the points' => [MoneyRules::POINTS_ARE_TAKEN_BACK_AS_GIVEN, static fn (): bool => PointsRecordedOnTheLines::areInForce()],
            'the wallet at a till' => [MoneyRules::A_WALLET_SALE_IS_OWED_TO_THE_SHOP, static fn (): bool => MoneyRules::isOn(rule: MoneyRules::A_WALLET_SALE_IS_OWED_TO_THE_SHOP)],
        ];
    }

    #[DataProvider('rules')]
    public function test_the_code_counts_as_the_owner_decided(string $rule, callable $isCountedSo): void
    {
        $this->assertFalse($isCountedSo());

        foreach ([true, false] as $decided) {
            $this->operatingRule(key: $rule, value: $decided);
            $this->assertSame($decided, $isCountedSo());
        }
    }

    #[DataProvider('rules')]
    public function test_until_the_owner_decides_the_shops_own_default_stands_and_the_page_shows_it(string $rule, callable $isCountedSo): void
    {
        config(['home.money_rules' => [$rule]]);

        $this->assertTrue($isCountedSo());
        $this->assertSame([true, true], [app(Policy::class)->get($rule), app(Policy::class)->shownIn(group: 'money')[$rule]['default']]);

        $this->operatingRule(key: $rule, value: false);
        $this->assertFalse($isCountedSo());
    }

    /** An installation that switched a rule on in its environment keeps it, and its owner may still switch it off. */
    #[DataProvider('rules')]
    public function test_what_the_environment_switched_on_is_on_until_the_owner_says_otherwise(string $rule, callable $isCountedSo): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED, HowATillCountsASale::SETTING => HowATillCountsASale::AS_THE_CHECKOUT_DOES,
            'gcc.coupons.percentage_of_the_eligible_total' => true, PointsRecordedOnTheLines::SETTING => true, AWalletSaleAtAShopsTill::SETTING => true]);

        $this->assertTrue($isCountedSo());
        $this->operatingRule(key: $rule, value: false);
        $this->assertFalse($isCountedSo());
    }

    /** Switched off, the wallet goes back to what ships and not to the oldest reading of all. */
    public function test_the_edits_of_an_order_keep_their_reading_whatever_the_owner_decides(): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED]);
        $this->operatingRule(key: MoneyRules::WHOLE_AMOUNTS_REACH_THE_WALLET, value: false);

        $this->assertSame(HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED, HowAStoredFigureReachesTheWallet::reading());
    }

    public function test_the_commission_of_a_shop_of_kuwait_keeps_its_fils_where_the_owner_wants_them(): void
    {
        $this->becomeAShopOf(country: 'KW');
        $decimals = new ReflectionMethod(Helpers::class, 'commissionDecimals');

        $this->assertSame(2, $decimals->invoke(null));
        $this->operatingRule(key: MoneyRules::COMMISSION_IS_COUNTED_TO_THE_COIN, value: true);
        $this->assertSame(3, $decimals->invoke(null));
    }
}
