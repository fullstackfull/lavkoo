<?php

namespace Tests\Feature\Wallet;

use App\Services\Customer\WalletMinorUnit;
use App\Services\Customer\WalletOrderDebit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A shop of Kuwait that sells nowhere else writes and charges thousandths of a dinar: an order of 2.724 takes 2.724 out of the wallet, and gives 2.724 back. */
class AShopOfOneCountryCountsItsWalletInItsOwnMoneyTest extends TestCase
{
    /** @return array<string, array{0: string, 1: float}> */
    public static function theMoneyOfTheShop(): array
    {
        return ['the riyal' => ['SAR', 2.72], 'the Kuwaiti dinar' => ['KWD', 2.724], 'the Bahraini dinar' => ['BHD', 2.724]];
    }

    #[DataProvider('theMoneyOfTheShop')]
    public function test_an_order_takes_out_of_the_wallet_what_the_money_of_the_country_can_say(string $currency, float $debit): void
    {
        config(['home.currency' => $currency, 'gcc.storefronts.enabled' => false, WalletOrderDebit::MARKET_MINOR_UNIT_SWITCH => false]);

        $this->assertSame($debit, WalletOrderDebit::forOrderAmount(2.724)->amountInUsd());
        $this->assertSame($debit, WalletOrderDebit::asTheCheckoutOf(order: ['id' => 1], orderAmountInUsd: 2.724)->amountInUsd(), 'what is given back is what was taken');
        $this->assertTrue(WalletOrderDebit::forOrderAmount(2.724)->isCoveredBy($debit));
        $this->assertFalse(WalletOrderDebit::forOrderAmount(2.724)->isCoveredBy($debit - 0.01));
    }

    public function test_another_market_of_that_shop_still_counts_at_two_until_its_own_switch_is_on(): void
    {
        config(['home.currency' => 'KWD', WalletOrderDebit::MARKET_MINOR_UNIT_SWITCH => false]);
        $sold = ['storefront_country' => 'OM', 'currency_code' => 'OMR'];
        $this->assertSame(2.72, WalletOrderDebit::asTheCheckoutOf(order: $sold, orderAmountInUsd: 2.724)->amountInUsd());

        config([WalletOrderDebit::MARKET_MINOR_UNIT_SWITCH => true]);
        $this->assertSame(2.724, WalletOrderDebit::asTheCheckoutOf(order: $sold, orderAmountInUsd: 2.724)->amountInUsd());
    }

    public function test_a_credit_is_stored_as_it_came(): void
    {
        config(['home.currency' => 'KWD', WalletMinorUnit::CREDITS_SWITCH => false]);

        $this->assertSame(2.7245, WalletMinorUnit::credited(2.7245));
    }
}
